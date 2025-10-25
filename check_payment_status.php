<?php
require __DIR__ . '/vendor/autoload.php';

use Dotenv\Dotenv;

try {
    $dotenv = Dotenv::createImmutable(__DIR__ . '/');
    $dotenv->load();
} catch (Exception $e) {
    http_response_code(500);
    die(json_encode(['error' => 'Erro de configuração']));
}

// Database connection
try {
    $dbHost = $_ENV['DB_HOST'] ?? null;
    $dbName = $_ENV['DB_NAME'] ?? null;
    $dbUser = $_ENV['DB_USER'] ?? null;
    $dbPass = $_ENV['DB_PASS'] ?? null;

    $dsn = "mysql:host=$dbHost;dbname=$dbName;charset=utf8mb4";
    $pdo = new PDO($dsn, $dbUser, $dbPass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    http_response_code(500);
    die(json_encode(['error' => 'Erro de conexão']));
}

// Get transaction ID
$transactionId = $_GET['transaction_id'] ?? '';

if (empty($transactionId)) {
    http_response_code(400);
    die(json_encode(['error' => 'Transaction ID é obrigatório']));
}

// Check order status
try {
    $stmt = $pdo->prepare("SELECT status, paid_at FROM orders WHERE transaction_id = ?");
    $stmt->execute([$transactionId]);
    $order = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$order) {
        http_response_code(404);
        die(json_encode(['error' => 'Pedido não encontrado']));
    }
    
    // Return status
    header('Content-Type: application/json');
    echo json_encode([
        'status' => $order['status'],
        'paid_at' => $order['paid_at'],
        'timestamp' => time()
    ]);
    
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Erro interno']);
}
?>