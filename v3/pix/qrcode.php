<?php

// Função para registrar logs
function logMessage($message) {
    $logFile = __DIR__ . '/app.log';
    $timestamp = date('Y-m-d H:i:s');
    $logMessage = "[$timestamp] $message" . PHP_EOL;
    file_put_contents($logFile, $logMessage, FILE_APPEND);
}

logMessage("Iniciando o script BsPay.");

// Carregar variáveis de ambiente
function loadEnv() {
    $envFilePath = __DIR__ . '/../../.env'; 

    if (!file_exists($envFilePath)) {
        logMessage("Arquivo .env não encontrado.");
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

    logMessage("Variáveis de ambiente carregadas com sucesso.");
}

loadEnv();

// Verificar método HTTP
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    logMessage("Método de requisição não permitido. Método utilizado: " . $_SERVER['REQUEST_METHOD']);
    http_response_code(405);
    echo json_encode([
        "statusCode" => 405,
        "message" => "Método não permitido. Utilize POST."
    ]);
    exit;
}

logMessage("Requisição POST recebida.");

// Obter variáveis de ambiente
$BSPAY_URL = getenv('BSPAY_URL');
$BSPAY_CLIENT_ID = getenv('BSPAY_CLIENT_ID');
$BSPAY_CLIENT_SECRET = getenv('BSPAY_CLIENT_SECRET');
$APP_URL = getenv('APP_URL');

logMessage("Variáveis de ambiente obtidas: BSPAY_URL=$BSPAY_URL, APP_URL=$APP_URL");

// Conexão com o banco de dados
$mysqli = new mysqli(getenv('DB_HOST'), getenv('DB_USER'), getenv('DB_PASS'), getenv('DB_NAME'));

if ($mysqli->connect_error) {
    logMessage("Falha na conexão com o banco de dados: " . $mysqli->connect_error);
    http_response_code(500);
    echo json_encode([
        "statusCode" => 500,
        "message" => "Falha na conexão com o banco de dados: " . $mysqli->connect_error
    ]);
    exit;
}

logMessage("Conexão com o banco de dados estabelecida com sucesso.");

// Obter dados da requisição
$nome = isset($_POST['nome']) ? trim($_POST['nome']) : '';
$cpf = isset($_POST['cpf']) ? preg_replace('/[^0-9]/', '', $_POST['cpf']) : '';
$valor = isset($_POST['valor']) ? floatval($_POST['valor']) : 0;
$descricao = isset($_POST['descricao']) ? trim($_POST['descricao']) : '';
$urlnoty = isset($_POST['urlnoty']) ? trim($_POST['urlnoty']) : '';

$client_id = isset($_POST['client_id']) ? trim($_POST['client_id']) : '';
$client_secret = isset($_POST['client_secret']) ? trim($_POST['client_secret']) : '';

// Validações iniciais
if (empty($client_id) || empty($client_secret)) {
    logMessage("client_id e client_secret são obrigatórios.");
    http_response_code(400);
    echo json_encode([
        "statusCode" => 400,
        "message" => "client_id e client_secret são obrigatórios."
    ]);
    exit;
}

logMessage("client_id e client_secret recebidos: client_id=$client_id");

// Verificar credenciais no banco de dados
$stmt = $mysqli->prepare("SELECT user_id, access_token FROM users_integration_keys WHERE client_id = ? AND client_secret = ? LIMIT 1");
$stmt->bind_param("ss", $client_id, $client_secret);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows == 0) {
    logMessage("client_id ou client_secret inválidos.");
    http_response_code(401);
    echo json_encode([
        "statusCode" => 401,
        "message" => "client_id ou client_secret inválidos."
    ]);
    exit;
}

logMessage("client_id e client_secret validados com sucesso.");

$userData = $result->fetch_assoc();
$userId = $userData['user_id'];
$access_token = $userData['access_token'];

logMessage("Dados do usuário obtidos: user_id=$userId");

// Validar valor
if ($valor <= 0) {
    logMessage("Valor inválido: $valor");
    http_response_code(400);
    echo json_encode([
        "statusCode" => 400,
        "message" => "Valor inválido."
    ]);
    exit;
}

logMessage("Valor validado: $valor");

// Verificar se cash-in está ativo para o usuário
$stmt = $mysqli->prepare("SELECT cash_in_active FROM users WHERE id = ? LIMIT 1");
$stmt->bind_param("i", $userId);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows > 0) {
    $userConfig = $result->fetch_assoc();

    if ($userConfig['cash_in_active'] != 1) {
        logMessage("Cash-in não está ativo para o usuário: $userId");
        http_response_code(403);
        echo json_encode([
            "statusCode" => 403,
            "message" => "Entre em contato com o suporte."
        ]);
        exit;
    }
} else {
    logMessage("Usuário não encontrado: $userId");
    http_response_code(404);
    echo json_encode([
        "statusCode" => 404,
        "message" => "Usuário não encontrado."
    ]);
    exit;
}

logMessage("Cash-in ativo para o usuário: $userId");

// Obter configurações de taxas E LIMITE DE CASH-IN
$result = $mysqli->query("SELECT tax_min, tax_cashin, tax_cashout, limite_cashin_custom FROM config WHERE id = 0 LIMIT 1");
if ($result->num_rows > 0) {
    $config = $result->fetch_assoc();
    $tax_min = $config['tax_min'];
    $tax_cashin = $config['tax_cashin'];
    $limite_cashin_custom = isset($config['limite_cashin_custom']) ? floatval($config['limite_cashin_custom']) : 0;
} else {
    logMessage("Configuração não encontrada na tabela config.");
    http_response_code(500);
    echo json_encode([
        "statusCode" => 500,
        "message" => "Configuração não encontrada na tabela config."
    ]);
    exit;
}

logMessage("Configurações obtidas: tax_min=$tax_min, tax_cashin=$tax_cashin, limite_cashin_custom=$limite_cashin_custom");

// VALIDAR SE O VALOR EXCEDE O LIMITE CUSTOMIZADO
if ($limite_cashin_custom > 0 && $valor > $limite_cashin_custom) {
    logMessage("Valor solicitado ($valor) excede o limite permitido ($limite_cashin_custom)");
    http_response_code(400);
    echo json_encode([
        "statusCode" => 400,
        "message" => "O valor máximo permitido para depósito é R$ " . number_format($limite_cashin_custom, 2, ',', '.')
    ]);
    exit;
}

logMessage("Valor aprovado dentro do limite permitido.");

// Calcular taxa
$taxaCalculada = ($valor * $tax_cashin) / 100;
if ($taxaCalculada < $tax_min) {
    $taxaCalculada = $tax_min;
}

logMessage("Taxa calculada: $taxaCalculada");

// Obter token de acesso da BsPay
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

if (curl_errno($ch)) {
    logMessage("Erro cURL ao obter token: " . curl_error($ch));
    http_response_code(500);
    echo json_encode(["statusCode" => 500, "message" => "Erro ao conectar com a BsPay: " . curl_error($ch)]);
    exit;
}

$responseData = json_decode($response, true);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);

logMessage("Resposta da API ao gerar token (HTTP $httpCode): " . json_encode($responseData, JSON_PRETTY_PRINT));

if ($httpCode !== 200 || !isset($responseData['access_token'])) {
    logMessage("Erro ao obter token de acesso.");
    http_response_code(500);
    echo json_encode(["statusCode" => 500, "message" => "Erro ao obter token de acesso da BsPay"]);
    exit;
}

$accessToken = $responseData['access_token'];
logMessage("Token de acesso obtido com sucesso");

// Gerar um external_id local para usar caso a API não retorne
$externalIdLocal = uniqid();

// Gerar QR Code PIX
$payload = [
    'amount' => number_format($valor, 2, '.', ''),
    'external_id' => $externalIdLocal,
    'payerQuestion' => $descricao ?: 'Depósito via PIX',
    'payer' => [
        'name' => $nome ?: 'Cliente',
        'document' => $cpf ?: '',
        'email' => '',
    ],
    'postbackUrl' => $APP_URL . "/libs/bspay/webhook"
];

logMessage("Payload para gerar QR Code: " . json_encode($payload, JSON_PRETTY_PRINT));

$curl = curl_init();
curl_setopt_array($curl, [
    CURLOPT_URL => $BSPAY_URL . 'pix/qrcode',
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_CUSTOMREQUEST => 'POST',
    CURLOPT_POSTFIELDS => json_encode($payload),
    CURLOPT_HTTPHEADER => [
        'Authorization: Bearer ' . $accessToken,
        'Content-Type: application/json'
    ],
]);

$response = curl_exec($curl);
$httpCode = curl_getinfo($curl, CURLINFO_HTTP_CODE);

if (curl_errno($curl)) {
    logMessage("Erro ao gerar QR Code: " . curl_error($curl));
    http_response_code(500);
    echo json_encode(["statusCode" => 500, "message" => "Erro ao gerar QR Code: " . curl_error($curl)]);
    exit;
}

$responsePix = json_decode($response, true);
logMessage("Resposta da API ao gerar QR Code (HTTP $httpCode): " . json_encode($responsePix, JSON_PRETTY_PRINT));

// Verificar resposta da BsPay
if (!isset($responsePix['qrcode']) || !isset($responsePix['transactionId'])) {
    logMessage("Resposta inválida da API BsPay");
    http_response_code(500);
    echo json_encode([
        "statusCode" => 500,
        "message" => "Resposta inválida da API BsPay",
        "api_response" => $responsePix
    ]);
    exit;
}

// Determinar o external_id a ser usado
$externalId = isset($responsePix['external_id']) && $responsePix['external_id'] !== null 
    ? $responsePix['external_id'] 
    : $externalIdLocal;

// Gerar IDs únicos para a transação
function generateId() {
    $id = bin2hex(random_bytes(16));
    $randomPart = substr(str_shuffle('abcdefghijklmnopqrstuvwxyz0123456789'), 0, 6);
    return 'e' . substr($id, 0, 26) . $randomPart;
}

function generateEnd2End() {
    $prefix = 'E';
    $datePart = date('YmdHis');
    $randomPart = substr(str_shuffle('ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789'), 0, 8);
    return $prefix . $datePart . $randomPart;
}

$id = generateId();
$end2end = generateEnd2End();
logMessage("IDs únicos gerados: id=$id, end2end=$end2end");

// Usar external_id como reference_code
$reference_code = $externalId;
logMessage("Definindo reference_code como: $reference_code");

// Salvar transação no banco de dados
$stmt = $mysqli->prepare("INSERT INTO transactions (id, end2end, external_id, amount, created_at, status, type, user_id, descricao, nome, document, tax, postback_url) VALUES (?, ?, ?, ?, NOW(), 'PENDING', 'DEPOSIT', ?, ?, ?, ?, ?, ?)");
$stmt->bind_param("sssdisssss", $id, $end2end, $externalId, $valor, $userId, $descricao, $nome, $cpf, $taxaCalculada, $urlnoty);

if (!$stmt->execute()) {
    logMessage("Erro ao salvar transação: " . $stmt->error);
    http_response_code(500);
    echo json_encode([
        "statusCode" => 500,
        "message" => "Erro ao salvar transação: " . $stmt->error
    ]);
    exit;
}

logMessage("Transação salva com sucesso. ID: $id");

// Gerar URL de checkout
$sid = urlencode($responsePix['transactionId']);
$cid = urlencode($responsePix['calendar']['dueDate']);
$amount = urlencode("R$" . number_format($responsePix['amount'], 2, ',', '.'));
$checkout_qrcode = urlencode($responsePix['qrcode']);
$checkout_url = "https://meusiteaqui.com/checkout-page/v3.html?sid={$sid}&cid={$cid}&amount={$amount}&qrcode={$checkout_qrcode}";

// Preparar resposta
$responseData = [
    "statusCode" => 200,
    "message" => "QR Code gerado com sucesso",
    "qrcode" => $responsePix['qrcode'],
    "transactionId" => $responsePix['transactionId'],
    "amount" => $responsePix['amount'],
    "checkout_url" => $checkout_url,
    "external_id" => $externalId,
    "dueDate" => $responsePix['calendar']['dueDate'],
    "reference_code" => $reference_code
];

logMessage("Resposta final: " . json_encode($responseData, JSON_PRETTY_PRINT));

// Enviar resposta
header('Content-Type: application/json');
echo json_encode($responseData, JSON_UNESCAPED_SLASHES);

// Fechar conexões
$stmt->close();
curl_close($ch);
curl_close($curl);
$mysqli->close();

logMessage("Script BsPay finalizado com sucesso.");
?>