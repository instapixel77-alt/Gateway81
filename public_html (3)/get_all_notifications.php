<?php
session_start();
header('Content-Type: application/json');

use Dotenv\Dotenv;

require __DIR__ . '/vendor/autoload.php'; 

$dotenv = Dotenv::createImmutable(__DIR__);
$dotenv->load();

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['error' => 'Usuário não autenticado.']);
    exit();
}

try {
    $dbHost = $_ENV['DB_HOST'];
    $dbnome = $_ENV['DB_NAME'];
    $dbUser = $_ENV['DB_USER'];
    $dbPass = $_ENV['DB_PASS'];

    $dsn = "mysql:host=$dbHost;dbname=$dbnome;charset=utf8";
    $pdo = new PDO($dsn, $dbUser, $dbPass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // Consulta para buscar todas as notificações do usuário (lidas e não lidas)
    // Adapte sua tabela e colunas conforme sua estrutura de banco de dados
    // Adicione ORDER BY para as mais recentes primeiro
    $stmt = $pdo->prepare("SELECT id, title, message, timestamp, read_status FROM notifications WHERE user_id = :user_id ORDER BY timestamp DESC LIMIT 20"); // Limite para as últimas 20
    $stmt->execute([':user_id' => $_SESSION['user_id']]);
    $notifications = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode(['notifications' => $notifications]);

} catch (PDOException $e) {
    echo json_encode(['error' => 'Erro no banco de dados: ' . $e->getMessage()]);
}
?>