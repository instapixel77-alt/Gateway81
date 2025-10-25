<?php
/**
 * payments.php - SilverPay API
 * Processa pagamentos via PIX seguindo o padrão do webhook
 * Inclui: taxas custom, antifraude, limites diários/semanais/mensais
 */

/**
 * Função para registrar logs em um arquivo
 */
function logToFile($message) {
    $logFile = __DIR__ . '/payment_debug.log';
    $timestamp = date('Y-m-d H:i:s');
    file_put_contents($logFile, "[$timestamp] $message" . PHP_EOL, FILE_APPEND);
}

/**
 * Função para carregar as variáveis do arquivo .env
 */
function loadEnv($file) {
    logToFile("Iniciando carregamento do arquivo .env");
    if (!file_exists($file)) {
        logToFile("ERRO: Arquivo .env não encontrado em: " . $file);
        http_response_code(500);
        die(json_encode(['statusCode' => 500, 'message' => 'Erro: Arquivo .env não encontrado!']));
    }
    $lines = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        if (strpos(trim($line), '#') === 0) {
            continue;
        }
        list($key, $value) = explode('=', $line, 2);
        $key = trim($key);
        $value = trim($value);
        putenv("$key=$value");
        $_ENV[$key] = $value;
    }
    logToFile("Arquivo .env carregado com sucesso.");
}

/**
 * Função para conectar ao banco de dados
 */
function connectDb() {
    $dbHost = getenv('DB_HOST');
    $dbName = getenv('DB_NAME');
    $dbUser = getenv('DB_USER');
    $dbPass = getenv('DB_PASS');

    try {
        logToFile("Tentando conectar ao banco de dados...");
        $mysqli = new mysqli($dbHost, $dbUser, $dbPass, $dbName);
        if ($mysqli->connect_error) {
            throw new Exception("Falha na conexão: " . $mysqli->connect_error);
        }
        logToFile("Conexão com o banco de dados estabelecida.");
        return $mysqli;
    } catch (Exception $e) {
        logToFile("ERRO: Falha na conexão com o banco de dados: " . $e->getMessage());
        http_response_code(500);
        die(json_encode(['statusCode' => 500, 'message' => 'Erro ao conectar ao banco de dados.']));
    }
}

/**
 * Função para obter token de autenticação do BSPay
 */
function getBsPayToken() {
    logToFile("Iniciando obtenção do token BSPay...");
    $BSPAY_URL = getenv('BSPAY_URL');
    $BSPAY_CLIENT_ID = getenv('BSPAY_CLIENT_ID');
    $BSPAY_CLIENT_SECRET = getenv('BSPAY_CLIENT_SECRET');

    $authorization = 'Basic ' . base64_encode("$BSPAY_CLIENT_ID:$BSPAY_CLIENT_SECRET");

    $ch = curl_init();
    curl_setopt($ch, CURLOPT_IPRESOLVE, CURL_IPRESOLVE_V4);
    curl_setopt($ch, CURLOPT_URL, $BSPAY_URL . 'oauth/token');
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Authorization: ' . $authorization,
        'Content-Type: application/x-www-form-urlencoded'
    ]);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query(['grant_type' => 'client_credentials']));
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
    
    $response = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    logToFile("Resposta do token BSPay (HTTP $http_code): $response");

    if ($http_code !== 200) {
        logToFile("ERRO: Falha ao obter token BSPay. HTTP: $http_code");
        throw new Exception("Erro ao obter token de autenticação");
    }

    $data = json_decode($response, true);
    if (!isset($data['access_token'])) {
        logToFile("ERRO: Token não retornado na resposta do BSPay");
        throw new Exception("Token de acesso não encontrado");
    }

    logToFile("Token BSPay obtido com sucesso");
    return $data['access_token'];
}

/**
 * Função para processar pagamento PIX via BSPay
 */
function processPixPayment($accessToken, $payload) {
    logToFile("Iniciando processamento do pagamento PIX...");
    $BSPAY_URL = getenv('BSPAY_URL');
    
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_IPRESOLVE, CURL_IPRESOLVE_V4);
    curl_setopt($ch, CURLOPT_URL, $BSPAY_URL . 'pix/payment');
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Authorization: Bearer ' . $accessToken,
        'Content-Type: application/json'
    ]);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
    
    $response = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    logToFile("Resposta do pagamento BSPay (HTTP $http_code): $response");
    
    $responseData = json_decode($response, true);
    if (!$responseData) {
        logToFile("ERRO: Resposta inválida do BSPay");
        throw new Exception("Resposta inválida do provedor de pagamento");
    }
    
    return $responseData;
}

/**
 * Função para gerar external_id único
 */
function generateExternalId() {
    $id = bin2hex(random_bytes(16));
    $randomPart = substr(str_shuffle('abcdefghijklmnopqrstuvwxyz0123456789'), 0, 6);
    return 'e' . substr($id, 0, 26) . $randomPart;
}

/**
 * Função para gerar end2end_id único
 */
function generateEnd2EndId() {
    $prefix = 'E';
    $datePart = date('YmdHis');
    $randomPart = substr(str_shuffle('ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789'), 0, 8);
    return $prefix . $datePart . $randomPart;
}

/**
 * Função para validar dados de entrada
 */
function validateInput($data) {
    $errors = [];
    
    if (empty($data['client_id'])) {
        $errors[] = 'client_id é obrigatório';
    }
    
    if (empty($data['client_secret'])) {
        $errors[] = 'client_secret é obrigatório';
    }
    
    if (empty($data['nome'])) {
        $errors[] = 'nome é obrigatório';
    }
    
    if (empty($data['cpf'])) {
        $errors[] = 'cpf é obrigatório';
    }
    
    if (empty($data['chave_pix'])) {
        $errors[] = 'chave_pix é obrigatória';
    }
    
    if (!isset($data['valor']) || $data['valor'] <= 0) {
        $errors[] = 'valor deve ser maior que zero';
    }
    
    return $errors;
}

/**
 * Função para validar credenciais do cliente
 */
function validateClientCredentials($mysqli, $clientId, $clientSecret) {
    logToFile("Validando credenciais do cliente: $clientId");
    $stmt = $mysqli->prepare("SELECT user_id FROM users_integration_keys WHERE client_id = ? AND client_secret = ? LIMIT 1");
    $stmt->bind_param("ss", $clientId, $clientSecret);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $userData = $result->fetch_assoc();
    if (!$userData) {
        logToFile("ERRO: Credenciais inválidas para client_id: $clientId");
        return null;
    }
    
    logToFile("Credenciais validadas com sucesso para usuário: {$userData['user_id']}");
    return $userData['user_id'];
}

/**
 * Função para verificar configurações do usuário com antifraude e limites
 */
function getUserConfiguration($mysqli, $userId) {
    logToFile("Verificando configurações do usuário: $userId");
    $stmt = $mysqli->prepare("SELECT cash_in_active, cash_out_active, balance, tax_cashout_custom, tax_fixa_custom, anti_fraude_min_custom, withdraw_limit_daily_custom, withdraw_limit_weekly_custom, withdraw_limit_monthly_custom, last_withdraw_date, daily_withdraw_amount, weekly_withdraw_amount, monthly_withdraw_amount FROM users WHERE id = ? LIMIT 1");
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $userConfig = $result->fetch_assoc();
    if (!$userConfig) {
        logToFile("ERRO: Usuário não encontrado: $userId");
        return null;
    }
    
    if ($userConfig['cash_in_active'] != 1) {
        logToFile("ERRO: Cash-in desativado para usuário: $userId");
        throw new Exception("Entre em contato com o suporte");
    }
    
    if ($userConfig['cash_out_active'] != 1) {
        logToFile("ERRO: Cash-out desativado para usuário: $userId");
        throw new Exception("Saques desativados. Entre em contato com o suporte.");
    }
    
    logToFile("Configurações do usuário validadas. Saldo atual: {$userConfig['balance']}");
    return $userConfig;
}

/**
 * Função para calcular taxas customizadas
 */
function calculateCustomFees($mysqli, $userConfig, $valor) {
    logToFile("Calculando taxas customizadas para valor: $valor");
    
    // Obter configurações globais
    $result = $mysqli->query("SELECT tax_min, tax_cashout FROM config WHERE id = 0 LIMIT 1");
    $config = $result->fetch_assoc();
    
    if (!$config) {
        logToFile("ERRO: Configuração de taxas não encontrada");
        throw new Exception("Configuração de taxas não encontrada");
    }
    
    $default_tax_min = $config['tax_min'];
    $default_tax_cashout = $config['tax_cashout'];
    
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
    logToFile("Taxa calculada: $taxaCalculada | Valor total: $valorTotal");
    
    return ['taxa' => $taxaCalculada, 'total' => $valorTotal];
}

/**
 * Função para verificar sistema antifraude
 */
function checkAntiFraud($mysqli, $userId, $userConfig, $valor) {
    logToFile("Verificando sistema antifraude para valor: $valor");
    
    // Obter configuração global de antifraude
    $result = $mysqli->query("SELECT anti_fraude_min FROM config WHERE id = 0 LIMIT 1");
    $config = $result->fetch_assoc();
    $global_anti_fraude_min = $config['anti_fraude_min'];
    
    // Determinar valor de antifraude aplicado
    $anti_fraude_min_aplicado = ($userConfig['anti_fraude_min_custom'] !== null) ? floatval($userConfig['anti_fraude_min_custom']) : floatval($global_anti_fraude_min);
    
    if ($valor >= $anti_fraude_min_aplicado) {
        // Desativar cash_out do usuário
        $stmt = $mysqli->prepare("UPDATE users SET cash_out_active = 0 WHERE id = ?");
        $stmt->bind_param("i", $userId);
        $stmt->execute();
        
        logToFile("ANTIFRAUDE ATIVADO: Saque de R$ $valor >= R$ $anti_fraude_min_aplicado. Cash-out desativado para o usuário $userId.");
        throw new Exception("Transação suspeita detectada. Saques foram temporariamente desativados. Por favor, entre em contato com o suporte.");
    }
    
    logToFile("Verificação antifraude passou. Valor R$ $valor < R$ $anti_fraude_min_aplicado");
}

/**
 * Função para verificar limites de saque
 */
function checkWithdrawLimits($mysqli, $userConfig, $valor) {
    logToFile("Verificando limites de saque para valor: $valor");
    
    // Obter configurações globais de limite
    $result = $mysqli->query("SELECT withdraw_limit_daily, withdraw_limit_weekly, withdraw_limit_monthly FROM config WHERE id = 0 LIMIT 1");
    $config = $result->fetch_assoc();
    
    $global_daily_limit = $config['withdraw_limit_daily'];
    $global_weekly_limit = $config['withdraw_limit_weekly'];
    $global_monthly_limit = $config['withdraw_limit_monthly'];
    
    // Determinar limites aplicados
    $daily_limit_aplicado = ($userConfig['withdraw_limit_daily_custom'] !== null && $userConfig['withdraw_limit_daily_custom'] !== '') ? floatval($userConfig['withdraw_limit_daily_custom']) : floatval($global_daily_limit);
    $weekly_limit_aplicado = ($userConfig['withdraw_limit_weekly_custom'] !== null && $userConfig['withdraw_limit_weekly_custom'] !== '') ? floatval($userConfig['withdraw_limit_weekly_custom']) : floatval($global_weekly_limit);
    $monthly_limit_aplicado = ($userConfig['withdraw_limit_monthly_custom'] !== null && $userConfig['withdraw_limit_monthly_custom'] !== '') ? floatval($userConfig['withdraw_limit_monthly_custom']) : floatval($global_monthly_limit);
    
    $today = new DateTime();
    $lastWithdrawDate = $userConfig['last_withdraw_date'] ? new DateTime($userConfig['last_withdraw_date']) : null;
    
    // Resetar contadores se necessário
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

    // Verificar limites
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
    
    return [
        'new_daily_amount' => $new_daily_amount,
        'new_weekly_amount' => $new_weekly_amount,
        'new_monthly_amount' => $new_monthly_amount
    ];
}

/**
 * Função principal para processar pagamento
 */
function processPayment() {
    loadEnv(__DIR__ . '/../../.env');
    logToFile("Processamento de pagamento iniciado");

    // Verificar método HTTP
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        logToFile("ERRO: Método HTTP inválido: {$_SERVER['REQUEST_METHOD']}");
        http_response_code(405);
        die(json_encode(['statusCode' => 405, 'message' => 'Método não permitido']));
    }

    logToFile("Dados recebidos: " . json_encode($_POST));

    // Preparar dados de entrada
    $inputData = [
        'client_id' => $_POST['client_id'] ?? '',
        'client_secret' => $_POST['client_secret'] ?? '',
        'nome' => $_POST['nome'] ?? '',
        'cpf' => $_POST['cpf'] ?? '',
        'chave_pix' => $_POST['chave_pix'] ?? '',
        'valor' => isset($_POST['valor']) ? floatval(str_replace(',', '.', $_POST['valor'])) : 0.00,
        'descricao' => $_POST['descricao'] ?? '',
        'urlnoty' => $_POST['urlnoty'] ?? ''
    ];

    // Validar dados de entrada
    $validationErrors = validateInput($inputData);
    if (!empty($validationErrors)) {
        logToFile("ERRO: Dados de entrada inválidos: " . implode(', ', $validationErrors));
        http_response_code(400);
        die(json_encode(['statusCode' => 400, 'message' => implode(', ', $validationErrors)]));
    }

    $mysqli = connectDb();
    $mysqli->begin_transaction();
    logToFile("Transação de banco de dados iniciada");

    try {
        // Validar credenciais
        $userId = validateClientCredentials($mysqli, $inputData['client_id'], $inputData['client_secret']);
        if (!$userId) {
            $mysqli->rollback();
            http_response_code(401);
            die(json_encode(['statusCode' => 401, 'message' => 'Credenciais inválidas']));
        }

        // Verificar configurações do usuário
        $userConfig = getUserConfiguration($mysqli, $userId);
        if (!$userConfig) {
            $mysqli->rollback();
            http_response_code(404);
            die(json_encode(['statusCode' => 404, 'message' => 'Usuário não encontrado']));
        }

        // Verificar sistema antifraude
        checkAntiFraud($mysqli, $userId, $userConfig, $inputData['valor']);

        // Verificar limites de saque
        $withdrawLimits = checkWithdrawLimits($mysqli, $userConfig, $inputData['valor']);

        // Calcular taxas customizadas
        $fees = calculateCustomFees($mysqli, $userConfig, $inputData['valor']);
        
        // Verificar saldo suficiente
        if ($userConfig['balance'] < $fees['total']) {
            $mysqli->rollback();
            logToFile("ERRO: Saldo insuficiente. Necessário: {$fees['total']} | Disponível: {$userConfig['balance']}");
            http_response_code(400);
            die(json_encode(['statusCode' => 400, 'message' => 'Saldo insuficiente para cobrir valor e taxas.']));
        }

        // Atualizar saldo e contadores de limite
        $newBalance = $userConfig['balance'] - $fees['total'];
        $today_date_str = date('Y-m-d');
        
        $stmt = $mysqli->prepare("UPDATE users SET balance = ?, last_withdraw_date = ?, daily_withdraw_amount = ?, weekly_withdraw_amount = ?, monthly_withdraw_amount = ? WHERE id = ?");
        $stmt->bind_param("dsdddi", $newBalance, $today_date_str, $withdrawLimits['new_daily_amount'], $withdrawLimits['new_weekly_amount'], $withdrawLimits['new_monthly_amount'], $userId);
        $stmt->execute();
        logToFile("Saldo do usuário e contadores de limite atualizados.");

        // Gerar IDs únicos
        $externalId = generateExternalId();
        $end2endId = generateEnd2EndId();
        
        logToFile("IDs gerados - External ID: $externalId | End2End ID: $end2endId");

        // Inserir transação como PENDING
        $stmt = $mysqli->prepare("INSERT INTO transactions (id, end2end, external_id, amount, created_at, status, type, user_id, descricao, nome, document, tax, postback_url) VALUES (?, ?, ?, ?, NOW(), 'PENDING', 'WITHDRAW', ?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("sssdiissss", $externalId, $end2endId, $externalId, $inputData['valor'], $userId, $inputData['descricao'], $inputData['nome'], $inputData['chave_pix'], $fees['taxa'], $inputData['urlnoty']);
        $stmt->execute();
        logToFile("Transação 'PENDING' inserida no banco de dados.");
        logToFile("URL de notificação personalizada salva: " . $inputData['urlnoty']);

        // Preparar payload para BSPay
        $APP_URL = getenv('APP_URL');
        $bsPayPayload = [
            'amount' => $inputData['valor'],
            'external_id' => $externalId,
            'description' => $inputData['descricao'],
            'creditParty' => [
                'name' => $inputData['nome'],
                'keyType' => 'CPF',
                'key' => $inputData['chave_pix'],
                'taxId' => $inputData['cpf']
            ],
            'postbackUrl' => !empty($inputData['urlnoty']) ? $inputData['urlnoty'] : $APP_URL . "/libs/bspay/webhook"
        ];

        logToFile("Payload preparado para BSPay: " . json_encode($bsPayPayload));

        // Obter token e processar pagamento
        $accessToken = getBsPayToken();
        $pixResponse = processPixPayment($accessToken, $bsPayPayload);

        logToFile("Resposta final do PIX: " . print_r($pixResponse, true));

        // Verificar resposta do BSPay
        if (isset($pixResponse['statusCode']) && $pixResponse['statusCode'] == 200) {
            // Atualizar status para PAID
            $stmt = $mysqli->prepare("UPDATE transactions SET status = 'PAID' WHERE external_id = ?");
            $stmt->bind_param("s", $externalId);
            $stmt->execute();
            logToFile("Status da transação $externalId atualizado para PAID");
            
            $mysqli->commit();
            logToFile("Pagamento PIX processado com sucesso. Transação MySQL 'committed'.");
            
            // Retornar resposta
            $responseWithTransactionId = $pixResponse;
            $responseWithTransactionId['transactionId'] = $externalId;
            $responseWithTransactionId['external_id'] = $externalId;
            $responseWithTransactionId['status'] = 'PAID';
            
            http_response_code(200);
            echo json_encode($responseWithTransactionId);
            exit(); // FORÇA PARADA AQUI
            
        } else {
            // Falha no pagamento
            $stmt = $mysqli->prepare("UPDATE transactions SET status = 'FAILED' WHERE external_id = ?");
            $stmt->bind_param("s", $externalId);
            $stmt->execute();
            logToFile("Status da transação $externalId atualizado para FAILED");
            
            $mysqli->rollback();
            logToFile("Falha no pagamento PIX. Transação MySQL 'rolled back'. Saldo estornado.");
            http_response_code(400);
            echo json_encode(['statusCode' => 400, 'message' => 'Erro ao processar o pagamento PIX. O valor foi estornado.', 'debug' => $pixResponse]);
            exit(); // FORÇA PARADA AQUI
        }

    } catch (Exception $e) {
        $mysqli->rollback();
        logToFile("ERRO FATAL: Exceção no processamento. Transação 'rolled back'. Mensagem: " . $e->getMessage());
        http_response_code(500);
        die(json_encode(['statusCode' => 500, 'message' => 'Erro interno ao processar o saque: ' . $e->getMessage() . '. O valor será estornado para sua carteira.']));
    } finally {
        if ($mysqli) {
            $mysqli->close();
        }
    }
}

// Executar o processamento do pagamento
processPayment();
?>