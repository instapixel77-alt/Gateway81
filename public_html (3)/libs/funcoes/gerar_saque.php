<?php
session_start();

/**
 * Função para registrar logs em um arquivo
 */
function logToFile($message) {
    $logFile = __DIR__ . '/saque_debug.log';
    $timestamp = date('Y-m-d H:i:s');
    file_put_contents($logFile, "[$timestamp] $message" . PHP_EOL, FILE_APPEND);
}

/**
 * Função para carregar variáveis do arquivo .env
 */
function loadEnv() {
    $envFilePath = __DIR__ . '/../../.env';
    logToFile("Tentando carregar .env de: $envFilePath");

    if (!file_exists($envFilePath)) {
        logToFile("ERRO: Arquivo .env não encontrado.");
        http_response_code(500);
        echo json_encode([
            "statusCode" => 500,
            "message" => "Arquivo .env não encontrado."
        ]);
        exit;
    }

    $envVariables = parse_ini_file($envFilePath);

    foreach ($envVariables as $key => $value) {
        putenv("$key=$value");
    }
    logToFile(".env carregado com sucesso.");
}

/**
 * Função para gerar IDs únicos
 */
function generateId() {
    $id = bin2hex(random_bytes(16));
    $randomPart = substr(str_shuffle('abcdefghijklmnopqrstuvwxyz0123456789'), 0, 6);
    return 'e' . substr($id, 0, 26) . $randomPart;
}

/**
 * Função para gerar um end2end
 */
function generateEnd2End() {
    $prefix = 'E';
    $datePart = date('YmdHis');
    $randomPart = substr(str_shuffle('ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789'), 0, 8);
    return $prefix . $datePart . $randomPart;
}

/**
 * Função para retornar respostas em JSON
 */
function jsonResponse($statusCode, $message, $debugInfo = null) {
    logToFile("Retornando resposta JSON: Status $statusCode, Mensagem: $message");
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

/**
 * Função para obter token do BSPAY
 */
function getBsPayToken($url, $clientId, $clientSecret) {
    logToFile("Iniciando a obtenção do token BSPAY...");
    $authorization = 'Basic ' . base64_encode($clientId . ':' . $clientSecret);

    $ch = curl_init();
    
    curl_setopt($ch, CURLOPT_IPRESOLVE, CURL_IPRESOLVE_V4);
    
    curl_setopt($ch, CURLOPT_URL, $url . 'oauth/token');
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Authorization: ' . $authorization,
        'Content-Type: application/x-www-form-urlencoded',
    ]);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query(['grant_type' => 'client_credentials']));

    $response = curl_exec($ch);

    if (curl_errno($ch)) {
        $error = curl_error($ch);
        curl_close($ch);
        logToFile("ERRO cURL na obtenção do token: $error");
        jsonResponse(500, "Erro cURL ao obter token de acesso: " . $error);
    }

    $responseData = json_decode($response, true);
    curl_close($ch);
    logToFile("Resposta da API de token: " . print_r($responseData, true));

    if (!isset($responseData['access_token'])) {
        logToFile("ERRO: Token de acesso não encontrado na resposta.");
        jsonResponse(500, "Erro ao obter token de acesso. Verifique as credenciais da BSPAY.");
    }

    logToFile("Token BSPAY obtido com sucesso.");
    return $responseData['access_token'];
}

/**
 * Função para processar pagamento via PIX
 */
function processPixPayment($url, $accessToken, $payload) {
    logToFile("Iniciando processamento de pagamento PIX. Payload: " . json_encode($payload));
    $ch = curl_init();
    
    curl_setopt($ch, CURLOPT_IPRESOLVE, CURL_IPRESOLVE_V4);
    
    curl_setopt($ch, CURLOPT_URL, $url . 'pix/payment');
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Authorization: Bearer ' . $accessToken,
        'Content-Type: application/json'
    ]);

    $response = curl_exec($ch);
    logToFile("Resposta da API PIX: " . $response);
    curl_close($ch);

    return json_decode($response, true);
}

loadEnv();

$BSPAY_URL = getenv('BSPAY_URL');
$BSPAY_CLIENT_ID = getenv('BSPAY_CLIENT_ID');
$BSPAY_CLIENT_SECRET = getenv('BSPAY_CLIENT_SECRET');
$APP_URL = getenv('APP_URL');

logToFile("Configurações de ambiente carregadas.");

$dbHost = getenv('DB_HOST');
$dbUser = getenv('DB_USER');
$dbPass = getenv('DB_PASS');
$dbName = getenv('DB_NAME');

if (!$dbHost || !$dbUser || !$dbPass || !$dbName) {
    logToFile("ERRO: Variáveis de ambiente do banco de dados não configuradas.");
    jsonResponse(500, "Erro de configuração do sistema.");
}

$mysqli = new mysqli($dbHost, $dbUser, $dbPass, $dbName);

if ($mysqli->connect_error) {
    logToFile("ERRO de conexão com o banco de dados: " . $mysqli->connect_error);
    jsonResponse(500, "Falha na conexão com o banco de dados: " . $mysqli->connect_error);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    logToFile("ERRO: Método da requisição não é POST.");
    jsonResponse(405, "Método não permitido.");
}

$nome = $_POST['nome'] ?? '';
$cpf = $_POST['cpf'] ?? '';
$chave_pix = $_POST['chave_pix'] ?? '';
$valor = isset($_POST['valor']) ? str_replace(',', '.', $_POST['valor']) : 0.00;
$descricao = $_POST['descricao'] ?? '';
$pin = $_POST['pin'] ?? '';

logToFile("Dados recebidos - Nome: $nome, CPF: $cpf, Valor: $valor, Chave PIX: $chave_pix");

if (empty($nome) || empty($chave_pix) || !isset($_POST['valor']) || empty($pin)) {
    logToFile("ERRO: Campos obrigatórios faltando.");
    jsonResponse(400, "Dados inválidos. Verifique todos os campos obrigatórios.");
}

try {
    if (!is_numeric($valor) || $valor <= 0) {
        throw new Exception("Valor do saque inválido. Insira um valor numérico maior que zero.");
    }
    
    $userId = $_SESSION['user_id'] ?? null;
    if (!$userId) {
        throw new Exception("Usuário não autenticado.");
    }

    $stmt = $mysqli->prepare("SELECT cash_in_active, cash_out_active, pin, balance, tax_cashout_custom, tax_fixa_custom, anti_fraude_min_custom, withdraw_limit_daily_custom, withdraw_limit_weekly_custom, withdraw_limit_monthly_custom, last_withdraw_date, daily_withdraw_amount, weekly_withdraw_amount, monthly_withdraw_amount FROM users WHERE id = ? LIMIT 1");
    if (!$stmt) {
        throw new Exception("Erro ao preparar consulta de usuário: " . $mysqli->error);
    }
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows === 0) {
        throw new Exception("Usuário não encontrado.");
    }

    $userConfig = $result->fetch_assoc();
    logToFile("Configurações do usuário obtidas: " . print_r($userConfig, true));

    if ($userConfig['cash_out_active'] != 1) {
        throw new Exception("Saques desativados. Entre em contato com o suporte.");
    }
    
    if ($userConfig['cash_in_active'] != 1) {
        throw new Exception("Entre em contato com o suporte.");
    }

    if (empty($userConfig['pin']) || $userConfig['pin'] !== $pin) {
        throw new Exception("PIN incorreto.");
    }

    $balance = $userConfig['balance'];
    $valor = floatval($valor);

    $result = $mysqli->query("SELECT tax_min, tax_cashout, anti_fraude_min, withdraw_limit_daily, withdraw_limit_weekly, withdraw_limit_monthly FROM config WHERE id = 0 LIMIT 1");
    if ($result->num_rows === 0) {
        throw new Exception("Configuração de taxas e limites não encontrada.");
    }

    $config = $result->fetch_assoc();
    $default_tax_min = $config['tax_min'];
    $default_tax_cashout = $config['tax_cashout'];
    $global_anti_fraude_min = $config['anti_fraude_min'];
    
    $global_daily_limit = $config['withdraw_limit_daily'];
    $global_weekly_limit = $config['withdraw_limit_weekly'];
    $global_monthly_limit = $config['withdraw_limit_monthly'];

    // Lógica de Antifraude
    $anti_fraude_min_aplicado = ($userConfig['anti_fraude_min_custom'] !== null) ? floatval($userConfig['anti_fraude_min_custom']) : floatval($global_anti_fraude_min);

    if ($valor >= $anti_fraude_min_aplicado) {
        $mysqli->begin_transaction();
        try {
            $stmtAntiFraude = $mysqli->prepare("UPDATE users SET cash_out_active = 0 WHERE id = ?");
            $stmtAntiFraude->bind_param("i", $userId);
            $stmtAntiFraude->execute();
            $mysqli->commit();
            logToFile("Aviso de Antifraude: Saque de R$ $valor >= R$ $anti_fraude_min_aplicado. Saque desativado para o usuário.");
        } catch (Exception $e) {
            $mysqli->rollback();
            logToFile("Erro ao desativar cash_out devido a antifraude: " . $e->getMessage());
        }
        throw new Exception("Transação suspeita detectada. Saques foram temporariamente desativados. Por favor, entre em contato com o suporte.");
    }
    
    // Lógica de Limites de Saque
    $today = new DateTime();
    $lastWithdrawDate = $userConfig['last_withdraw_date'] ? new DateTime($userConfig['last_withdraw_date']) : null;

    $daily_limit_aplicado = ($userConfig['withdraw_limit_daily_custom'] !== null && $userConfig['withdraw_limit_daily_custom'] !== '') ? floatval($userConfig['withdraw_limit_daily_custom']) : floatval($global_daily_limit);
    $weekly_limit_aplicado = ($userConfig['withdraw_limit_weekly_custom'] !== null && $userConfig['withdraw_limit_weekly_custom'] !== '') ? floatval($userConfig['withdraw_limit_weekly_custom']) : floatval($global_weekly_limit);
    $monthly_limit_aplicado = ($userConfig['withdraw_limit_monthly_custom'] !== null && $userConfig['withdraw_limit_monthly_custom'] !== '') ? floatval($userConfig['withdraw_limit_monthly_custom']) : floatval($global_monthly_limit);

    // Resetar contadores se a data for diferente
    $daily_amount = floatval($userConfig['daily_withdraw_amount']);
    if ($lastWithdrawDate === null || $lastWithdrawDate->format('Y-m-d') !== $today->format('Y-m-d')) {
        $daily_amount = 0;
    }

    $weekly_amount = floatval($userConfig['weekly_withdraw_amount']);
    if ($lastWithdrawDate === null || $lastWithdrawDate->format('W') !== $today->format('W') || $lastWithdrawDate->format('Y') !== $today->format('Y')) {
        $weekly_amount = 0;
    }

    $monthly_amount = floatval($userConfig['monthly_withdraw_amount']);
    if ($lastWithdrawDate === null || $lastWithdrawDate->format('m-Y') !== $today->format('m-Y')) {
        $monthly_amount = 0;
    }
    
    $new_daily_amount = $daily_amount + $valor;
    $new_weekly_amount = $weekly_amount + $valor;
    $new_monthly_amount = $monthly_amount + $valor;

    if ($daily_limit_aplicado > 0 && $new_daily_amount > $daily_limit_aplicado) {
        throw new Exception("O valor do saque excede o limite diário de R$ " . number_format($daily_limit_aplicado, 2, ',', '.') . ".");
    }
    if ($weekly_limit_aplicado > 0 && $new_weekly_amount > $weekly_limit_aplicado) {
        throw new Exception("O valor do saque excede o limite semanal de R$ " . number_format($weekly_limit_aplicado, 2, ',', '.') . ".");
    }
    if ($monthly_limit_aplicado > 0 && $new_monthly_amount > $monthly_limit_aplicado) {
        throw new Exception("O valor do saque excede o limite mensal de R$ " . number_format($monthly_limit_aplicado, 2, ',', '.') . ".");
    }

    logToFile("Limites de saque verificados. Diário: R$ $new_daily_amount / R$ $daily_limit_aplicado, Semanal: R$ $new_weekly_amount / R$ $weekly_limit_aplicado, Mensal: R$ $new_monthly_amount / R$ $monthly_limit_aplicado");
    
    // Inicia a transação principal
    $mysqli->begin_transaction();

    // LÓGICA DE CÁLCULO DE TAXAS ATUALIZADA
    $taxaCalculada = 0;
    
    // 1. Prioriza a taxa de cashout customizada
    if (isset($userConfig['tax_cashout_custom']) && $userConfig['tax_cashout_custom'] !== null && $userConfig['tax_cashout_custom'] !== '') {
        $taxaPercentualAplicada = floatval($userConfig['tax_cashout_custom']);
        $taxaCalculada += ($valor * $taxaPercentualAplicada) / 100;
        logToFile("Taxa percentual customizada aplicada: $taxaPercentualAplicada%");
    } else {
        // Usa a taxa de cashout global
        $taxaPercentualAplicada = floatval($default_tax_cashout);
        $taxaCalculada += ($valor * $taxaPercentualAplicada) / 100;
        logToFile("Taxa percentual padrão aplicada: $taxaPercentualAplicada%");
    }

    // 2. Prioriza a taxa fixa customizada
    if (isset($userConfig['tax_fixa_custom']) && $userConfig['tax_fixa_custom'] !== null && $userConfig['tax_fixa_custom'] !== '') {
        $taxaFixaAplicada = floatval($userConfig['tax_fixa_custom']);
        $taxaCalculada += $taxaFixaAplicada;
        logToFile("Taxa fixa customizada aplicada: R$ $taxaFixaAplicada");
    } else {
        // Se a taxa calculada for menor que a taxa mínima global, usa a mínima.
        $taxaCalculada = max($taxaCalculada, floatval($default_tax_min));
        logToFile("Valor mínimo padrão aplicado: R$ $default_tax_min");
    }

    $valorTotal = $valor + $taxaCalculada;
    logToFile("Valores calculados: Valor saque: $valor, Taxa: $taxaCalculada, Valor Total: $valorTotal, Saldo do usuário: $balance");
    
    if ($balance < $valorTotal) {
        throw new Exception("Saldo insuficiente para cobrir valor e taxas.");
    }

    $newBalance = $balance - $valorTotal;
    $today_date_str = $today->format('Y-m-d');
    
    $stmtUpdateBalance = $mysqli->prepare("UPDATE users SET balance = ?, last_withdraw_date = ?, daily_withdraw_amount = ?, weekly_withdraw_amount = ?, monthly_withdraw_amount = ? WHERE id = ?");
    $stmtUpdateBalance->bind_param("dsdddi", $newBalance, $today_date_str, $new_daily_amount, $new_weekly_amount, $new_monthly_amount, $userId);
    $stmtUpdateBalance->execute();
    logToFile("Saldo do usuário e contadores de limite atualizados temporariamente.");

    $externalId = generateId();
    $end2end = generateEnd2End();

    $stmtInsertTransaction = $mysqli->prepare("INSERT INTO transactions (id, end2end, external_id, amount, created_at, status, type, user_id, descricao, nome, document, tax) VALUES (?, ?, ?, ?, NOW(), 'PENDING', 'WITHDRAW', ?, ?, ?, ?, ?)");
    $stmtInsertTransaction->bind_param("sssdissss", $externalId, $end2end, $externalId, $valor, $userId, $descricao, $nome, $chave_pix, $taxaCalculada);
    $stmtInsertTransaction->execute();
    logToFile("Transação 'PENDING' inserida no banco de dados.");

    $accessToken = getBsPayToken($BSPAY_URL, $BSPAY_CLIENT_ID, $BSPAY_CLIENT_SECRET);
    
    $payload = [
        'amount' => $valor,
        'external_id' => $externalId,
        'description' => $descricao,
        'creditParty' => [
            'name' => $nome,
            'keyType' => 'CPF',
            'key' => $chave_pix,
            'taxId' => $cpf
        ],
        'postbackUrl' => $APP_URL . "/libs/bspay/webhook"
    ];
    
    $responsePix = processPixPayment($BSPAY_URL, $accessToken, $payload);
    logToFile("Resposta final do PIX: " . print_r($responsePix, true));

    if (isset($responsePix['statusCode']) && $responsePix['statusCode'] == 200) {
        $mysqli->commit();
        logToFile("Pagamento PIX processado com sucesso. Transação MySQL 'committed'.");
        jsonResponse(200, $responsePix['message']);
    } else {
        $mysqli->rollback();
        logToFile("Falha no pagamento PIX. Transação MySQL 'rolled back'. Saldo estornado.");
        jsonResponse(400, "Erro ao processar o pagamento PIX. O valor foi estornado.", $responsePix);
    }
} catch (Exception $e) {
    if ($mysqli) {
        $mysqli->rollback();
        logToFile("Exceção capturada. Transação MySQL 'rolled back'. Mensagem: " . $e->getMessage());
    }
    jsonResponse(500, "Erro interno ao processar o saque: " . $e->getMessage() . ". O valor será estornado para sua carteira.");
} finally {
    if ($mysqli) {
        $mysqli->close();
    }
}
?>