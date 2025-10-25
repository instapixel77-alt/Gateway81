<?php
session_start();

/**
 * Função para registrar logs das transações
 */
function logTransaction($userId, $action, $details) {
    $logFile = __DIR__ . '/logs_depositos.txt';
    
    $logData = [
        'timestamp' => date('Y-m-d H:i:s'),
        'user_id' => $userId,
        'action' => $action,
        'details' => $details
    ];
    
    $logEntry = json_encode($logData) . PHP_EOL;
    
    file_put_contents($logFile, $logEntry, FILE_APPEND);
}

/**
 * Função para carregar variáveis do arquivo .env
 */
function loadEnv()
{
    $envFilePath = __DIR__ . '/../../.env';

    if (!file_exists($envFilePath)) {
        logTransaction('system', 'ENV_FILE_MISSING', 'Arquivo .env não encontrado em: ' . $envFilePath);
        http_response_code(500);
        echo json_encode([
            "statusCode" => 500,
            "message" => "Arquivo .env não encontrado. Contate o suporte da SilverPay."
        ]);
        exit;
    }

    $envVariables = parse_ini_file($envFilePath);

    foreach ($envVariables as $key => $value) {
        putenv("$key=$value");
    }
}

/**
 * Função para gerar IDs únicos (para transações)
 */
function generateId()
{
    $id = bin2hex(random_bytes(16));
    $randomPart = substr(str_shuffle('abcdefghijklmnopqrstuvwxyz0123456789'), 0, 6);
    return 'e' . substr($id, 0, 26) . $randomPart;
}

/**
 * Função para gerar um end2end no formato "E10573521202412071524aP3EdcJV8eP"
 */
function generateEnd2End()
{
    $prefix = 'E';
    $datePart = date('YmdHis');
    $randomPart = substr(str_shuffle('ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789'), 0, 8);
    return $prefix . $datePart . $randomPart;
}

/**
 * Função para retornar respostas em JSON
 */
function jsonResponse($statusCode, $message, $debugInfo = null)
{
    http_response_code($statusCode);
    $response = [
        "statusCode" => $statusCode,
        "message" => $message
    ];
    if ($debugInfo !== null) {
        $response["debug"] = $debugInfo;
    }
    echo json_encode($response);
    exit;
}

loadEnv();

$BSPAY_URL = getenv('BSPAY_URL');
$BSPAY_CLIENT_ID = getenv('BSPAY_CLIENT_ID');
$BSPAY_CLIENT_SECRET = getenv('BSPAY_CLIENT_SECRET');
$APP_URL = getenv('APP_URL');

// Configuração do banco de dados
$mysqli = new mysqli(getenv('DB_HOST'), getenv('DB_USER'), getenv('DB_PASS'), getenv('DB_NAME'));

if ($mysqli->connect_error) {
    logTransaction('system', 'DB_CONNECTION_ERROR', $mysqli->connect_error);
    jsonResponse(500, "Falha na conexão com o banco de dados da SilverPay: " . $mysqli->connect_error);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    logTransaction('system', 'CASHIN_FULL_POST_DATA_RECEIVED', $_POST);

    $nome = isset($_POST['nome']) ? $_POST['nome'] : null;
    $cpf = isset($_POST['cpf']) ? $_POST['cpf'] : null;
    $valor_solicitado = isset($_POST['valor']) ? str_replace(',', '.', $_POST['valor']) : 0.00;
    $descricao = isset($_POST['descricao']) ? $_POST['descricao'] : null;

    if (empty($nome) || empty($cpf) || !isset($_POST['valor']) || !is_numeric($valor_solicitado) || $valor_solicitado <= 0) {
        logTransaction('system', 'CASHIN_MISSING_OR_INVALID_INPUT', [
            'nome' => $nome,
            'cpf' => $cpf,
            'valor_solicitado' => $valor_solicitado
        ]);
        jsonResponse(400, "Dados inválidos inseridos. Verifique Nome, CPF e Valor na SilverPay.", [
            'missing_fields' => [
                'nome' => empty($nome),
                'cpf' => empty($cpf),
                'valor' => !isset($_POST['valor']),
                'valor_numeric_or_positive' => (!is_numeric($valor_solicitado) || $valor_solicitado <= 0)
            ]
        ]);
    }

    $userId = $_SESSION['user_id'] ?? null;

    if (!$userId) {
        logTransaction('system', 'CASHIN_UNAUTHENTICATED_USER', 'Tentativa de depósito sem autenticação.');
        jsonResponse(401, "Usuário não autenticado para depósito na SilverPay.");
    }

    $mysqli->begin_transaction();

    try {
        // Inclui as taxas customizadas na busca
        $stmt = $mysqli->prepare("SELECT cash_in_active, tax_cashin_custom, tax_fixa_custom, email FROM users WHERE id = ? LIMIT 1 FOR UPDATE");
        if (!$stmt) {
            throw new Exception("Erro interno ao preparar consulta de usuário para depósito na SilverPay: " . $mysqli->error);
        }
        $stmt->bind_param("i", $userId);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows > 0) {
            $userConfig = $result->fetch_assoc();

            if ($userConfig['cash_in_active'] != 1) {
                throw new Exception("Depósito desativado para este usuário na SilverPay. Entre em contato com o suporte.");
            }
        } else {
            throw new Exception("Usuário não encontrado na SilverPay para depósito.");
        }

        $userEmail = $userConfig['email'] ?? null;

        // Buscar configurações globais incluindo o limite customizado de cash-in
        $result = $mysqli->query("SELECT tax_min, tax_cashin, limite_cashin_custom FROM config WHERE id = 0 LIMIT 1");
        if (!$result) {
            throw new Exception("Erro interno ao buscar configurações de taxas globais da SilverPay: " . $mysqli->error);
        }
        if ($result->num_rows > 0) {
            $config = $result->fetch_assoc();
            $default_tax_min = $config['tax_min'];
            $default_tax_cashin = $config['tax_cashin'];
            $limite_cashin_custom = isset($config['limite_cashin_custom']) ? floatval($config['limite_cashin_custom']) : 0;
        } else {
            throw new Exception("Configuração de taxas globais não encontrada na SilverPay. Contate o suporte.");
        }

        // VALIDAR SE O VALOR EXCEDE O LIMITE CUSTOMIZADO
        if ($limite_cashin_custom > 0 && $valor_solicitado > $limite_cashin_custom) {
            logTransaction($userId, 'CASHIN_LIMIT_EXCEEDED', [
                'valor_solicitado' => $valor_solicitado,
                'limite_permitido' => $limite_cashin_custom
            ]);
            throw new Exception("O valor máximo permitido para depósito é R$ " . number_format($limite_cashin_custom, 2, ',', '.'));
        }

        logTransaction($userId, 'CASHIN_LIMIT_CHECK_PASSED', [
            'valor_solicitado' => $valor_solicitado,
            'limite_configurado' => $limite_cashin_custom
        ]);

        $taxaCalculada = 0;
        $taxaPercentualAplicada = 0;
        $taxaFixaAplicada = 0;

        // Lógica de cálculo da taxa customizada
        if ((isset($userConfig['tax_cashin_custom']) && $userConfig['tax_cashin_custom'] !== null) ||
            (isset($userConfig['tax_fixa_custom']) && $userConfig['tax_fixa_custom'] !== null)) {
            
            if (isset($userConfig['tax_cashin_custom']) && $userConfig['tax_cashin_custom'] !== null) {
                $taxaPercentualAplicada = $userConfig['tax_cashin_custom'];
                $taxaCalculada += ($valor_solicitado * $taxaPercentualAplicada) / 100;
            }

            if (isset($userConfig['tax_fixa_custom']) && $userConfig['tax_fixa_custom'] !== null) {
                $taxaFixaAplicada = $userConfig['tax_fixa_custom'];
                $taxaCalculada += $taxaFixaAplicada;
            }

        } else {
            $taxaPercentualAplicada = $default_tax_cashin;
            $taxaCalculada = max(($valor_solicitado * $taxaPercentualAplicada) / 100, $default_tax_min);
        }

        $valor_para_gateway = floatval($valor_solicitado);

        // Gerar o token de acesso via cURL
        $authorization = 'Basic ' . base64_encode($BSPAY_CLIENT_ID . ':' . $BSPAY_CLIENT_SECRET);

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $BSPAY_URL . 'oauth/token');
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Authorization: ' . $authorization,
            'Content-Type: application/x-www-form-urlencoded',
        ]);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query(['grant_type' => 'client_credentials']));

        $response = curl_exec($ch);
        $responseData = json_decode($response, true);
        curl_close($ch);

        if (!isset($responseData['access_token'])) {
            throw new Exception("Erro ao obter token de acesso: " . ($responseData['error'] ?? 'Erro desconhecido.'));
        }
        $accessToken = $responseData['access_token'];

        $externalId = uniqid();

        $payload = [
            'amount' => $valor_para_gateway,
            'external_id' => $externalId,
            'payerQuestion' => $descricao,
            'payer' => [
                'name' => $nome,
                'document' => $cpf,
                'email' => "",
            ],
            'postbackUrl' => $APP_URL . "/libs/bspay/webhook"
        ];

        $curl = curl_init();
        curl_setopt_array($curl, array(
            CURLOPT_URL => $BSPAY_URL . 'pix/qrcode',
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => 'POST',
            CURLOPT_POSTFIELDS => json_encode($payload),
            CURLOPT_HTTPHEADER => array(
                'Authorization: Bearer ' . $accessToken,
                'Content-Type: application/json'
            ),
        ));

        $response = curl_exec($curl);
        $responsePix = json_decode($response, true);
        curl_close($curl);

        if (!isset($responsePix['qrcode'])) {
            throw new Exception("Erro ao obter QR Code da SilverPay: " . ($responsePix['message'] ?? 'Resposta inesperada.'));
        }
        $qrcode = $responsePix['qrcode'];

        $id = generateId();
        $end2end = generateEnd2End();

        $stmt = $mysqli->prepare("INSERT INTO transactions (id, end2end, external_id, amount, created_at, status, type, user_id, descricao, nome, document, tax) VALUES (?, ?, ?, ?, NOW(), 'PENDING', 'DEPOSIT', ?, ?, ?, ?, ?)");
        if (!$stmt) {
            throw new Exception("Erro interno ao preparar salvamento da transação na SilverPay: " . $mysqli->error);
        }
        $stmt->bind_param("sssdissss", $id, $end2end, $externalId, $valor_solicitado, $userId, $descricao, $nome, $cpf, $taxaCalculada);

        if ($stmt->execute()) {
            $mysqli->commit();

            logTransaction($userId, 'CASHIN_TRANSACTION_INITIATED_SUCCESS', [
                'transaction_id' => $id,
                'external_id_bspay' => $externalId,
                'amount_solicited' => $valor_solicitado,
                'tax_calculated' => $taxaCalculada,
                'status_set' => 'PENDING',
            ]);
            
            http_response_code(200);
            echo $qrcode;
        } else {
            $mysqli->rollback();
            logTransaction($userId, 'CASHIN_TRANSACTION_SAVE_ERROR', $stmt->error);
            throw new Exception("Erro ao salvar transação de depósito na SilverPay: " . $stmt->error);
        }

        $stmt->close();
    } catch (Exception $e) {
        if ($mysqli) {
            $mysqli->rollback();
        }
        logTransaction($userId, 'CASHIN_PROCESS_ERROR', $e->getMessage());
        jsonResponse(500, "Erro interno ao gerar o PIX na SilverPay: " . $e->getMessage());
    } finally {
        if ($mysqli) {
            $mysqli->close();
        }
    }
} else {
    logTransaction('system', 'CASHIN_INVALID_METHOD', 'Método não permitido: ' . $_SERVER['REQUEST_METHOD']);
    jsonResponse(405, "Método não permitido para SilverPay.");
}