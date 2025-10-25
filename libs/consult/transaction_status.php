<?php
session_start();

// Função para carregar as variáveis do arquivo .env
function loadEnv($file) {
    if (!file_exists($file)) {
        throw new Exception("Arquivo .env não encontrado!");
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
}

// Carregar as variáveis do arquivo .env
try {
    loadEnv('../../.env');  // Caminho do arquivo .env
} catch (Exception $e) {
    error_log('[BsPay] Erro ao carregar o arquivo .env: ' . $e->getMessage(), 0);
    die(json_encode(['status' => 'error', 'message' => 'Erro ao carregar configurações.']));
}

// Função para conectar ao banco de dados
function connectDb() {
    // Obtendo as variáveis de ambiente para a conexão com o banco
    $dbHost = getenv('DB_HOST');
    $dbName = getenv('DB_NAME');
    $dbUser = getenv('DB_USER');
    $dbPass = getenv('DB_PASS');

    try {
        // Conexão PDO com o banco de dados
        $pdo = new PDO("mysql:host=$dbHost;dbname=$dbName", $dbUser, $dbPass);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        return $pdo;
    } catch (PDOException $e) {
        error_log('[BsPay] Erro ao conectar ao banco de dados: ' . $e->getMessage(), 0);
        die(json_encode(['status' => 'error', 'message' => 'Erro ao conectar ao banco de dados.']));
    }
}

header('Content-Type: application/json');

// Função para salvar logs em um arquivo .txt
function saveRequestToFile($data, $filename = 'request_log.txt') {
    $logData = "Data/Hora: " . date('Y-m-d H:i:s') . "\n";
    $logData .= "Dados da Requisição:\n" . print_r($data, true) . "\n";
    $logData .= "----------------------------------------\n";
    file_put_contents($filename, $logData, FILE_APPEND);
}

// Receber o ID da transação via GET ou POST
$transactionId = $_REQUEST['id'] ?? null;

// Log inicial
saveRequestToFile(['transactionId' => $transactionId], 'request_log.txt');
error_log('[BsPay] Iniciando consulta de status da transação', 0);

if (!$transactionId) {
    error_log('[BsPay] ID da transação não fornecido', 0);
    echo json_encode([
        'status' => 'error',
        'message' => 'ID da transação não fornecido.'
    ]);
    exit;
}

error_log('[BsPay] external_id recebido: ' . $transactionId, 0);
saveRequestToFile(['external_id_recebido' => $transactionId], 'request_log.txt');

// Função para buscar a transação no banco de dados do gateway
function fetchTransactionStatus($transactionId) {
    try {
        $pdo = connectDb(); // Conectar ao banco de dados usando a função padronizada

        error_log('[BsPay] Conexão ao banco de dados estabelecida com sucesso.', 0);

        // Consultar a transação pelo external_id
        $stmt = $pdo->prepare("SELECT * FROM transactions WHERE external_id = :external_id");
        $stmt->execute(['external_id' => $transactionId]);

        error_log('[BsPay] Query executada com sucesso. external_id: ' . $transactionId, 0);

        $transaction = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($transaction) {
            error_log('[BsPay] Transação encontrada no banco de dados: ' . json_encode($transaction), 0);
        } else {
            error_log('[BsPay] Nenhuma transação encontrada no banco de dados para o external_id: ' . $transactionId, 0);
        }

        return $transaction;
    } catch (PDOException $e) {
        error_log("[BsPay] Erro ao conectar ao banco de dados: " . $e->getMessage(), 0);
        saveRequestToFile(['database_error' => $e->getMessage()], 'error_log.txt');
        return null;
    }
}

// Buscar a transação
$transaction = fetchTransactionStatus($transactionId);

if (!$transaction) {
    error_log('[BsPay] Transação não encontrada no banco de dados.', 0);
    saveRequestToFile(['error' => 'Transação não encontrada no banco de dados. external_id: ' . $transactionId], 'error_log.txt');
    echo json_encode([
        'status' => 'error',
        'message' => 'Transação não encontrada.'
    ]);
    exit;
}

// Log da transação encontrada
saveRequestToFile(['transaction' => $transaction], 'request_log.txt');
error_log('[BsPay] Transação encontrada: ' . json_encode($transaction), 0);

// Retornar o status da transação
$response = [
    'Bank' => 'VizzerPay',
    'data' => [
        'external_id' => $transaction['external_id'],
        'status' => $transaction['status'], // Ex: 'PENDING', 'PAID', 'FAILED'
        'amount' => $transaction['amount'],
        'confirmed_date' => $transaction['confirmed_date'],
        'postback_url' => $transaction['postback_url'],
    ]
];

// Salvar a resposta no log
saveRequestToFile(['response' => $response], 'response_log.txt');
error_log('[BsPay] Resposta enviada ao cliente: ' . json_encode($response), 0);

// Retornar a resposta em formato JSON
echo json_encode($response);