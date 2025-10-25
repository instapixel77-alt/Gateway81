<?php
session_start();

// Limpa qualquer output buffer existente
if (ob_get_level()) {
    ob_end_clean();
}

// Headers para JSON
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-cache, must-revalidate');

// Desabilita notices e warnings
error_reporting(E_ERROR | E_PARSE);

// Sistema de log
$logFile = __DIR__ . '/2fa.log';

function logMessage($message, $logFile) {
    file_put_contents($logFile, date('[Y-m-d H:i:s]') . ' [disable_2fa.php] ' . $message . PHP_EOL, FILE_APPEND);
}

function sendJsonResponse($response, $logFile) {
    logMessage('Resposta: ' . json_encode($response), $logFile);
    echo json_encode($response, JSON_UNESCAPED_UNICODE);
    exit;
}

logMessage('Início da desativação 2FA', $logFile);

// Verificação do método da requisição
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendJsonResponse(['success' => false, 'message' => 'Método não permitido.'], $logFile);
}

// Verificação de sessão
if (!isset($_SESSION['user_id'])) {
    sendJsonResponse(['success' => false, 'message' => 'Sessão inválida.'], $logFile);
}

// Carrega .env
$envPath = __DIR__ . '/../../.env';
if (file_exists($envPath)) {
    $lines = file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        if (strpos(trim($line), '#') === 0) continue;
        if (strpos($line, '=') !== false) {
            list($key, $value) = explode('=', $line, 2);
            $_ENV[$key] = trim($value);
        }
    }
} else {
    sendJsonResponse(['success' => false, 'message' => 'Erro de configuração.'], $logFile);
}

// Conexão com banco
try {
    $dbHost = $_ENV['DB_HOST'] ?? 'localhost';
    $dbnome = $_ENV['DB_NAME'] ?? '';
    $dbUser = $_ENV['DB_USER'] ?? '';
    $dbPass = $_ENV['DB_PASS'] ?? '';
    
    $dsn = "mysql:host=$dbHost;dbname=$dbnome;charset=utf8";
    $pdo = new PDO($dsn, $dbUser, $dbPass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    logMessage('Erro na conexão: ' . $e->getMessage(), $logFile);
    sendJsonResponse(['success' => false, 'message' => 'Erro de conexão com banco.'], $logFile);
}

$user_id = $_SESSION['user_id'];

try {
    // Verifica se o usuário tem 2FA ativo
    $stmt = $pdo->prepare("SELECT two_factor_enabled FROM users WHERE id = ?");
    $stmt->execute([$user_id]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$user) {
        sendJsonResponse(['success' => false, 'message' => 'Usuário não encontrado.'], $logFile);
    }

    if (!$user['two_factor_enabled']) {
        sendJsonResponse(['success' => false, 'message' => '2FA já está desativado.'], $logFile);
    }

    // Desativa o 2FA
    $stmt = $pdo->prepare("UPDATE users SET two_factor_enabled = 0, two_factor_secret = NULL WHERE id = ?");
    $stmt->execute([$user_id]);
    
    // Atualiza sessão
    $_SESSION['two_factor_enabled'] = false;
    unset($_SESSION['two_factor_secret']);
    
    logMessage('2FA desativado com sucesso para usuário: ' . $user_id, $logFile);
    sendJsonResponse(['success' => true, 'message' => 'Autenticação 2FA desativada com sucesso!'], $logFile);
    
} catch (Exception $e) {
    logMessage('Erro: ' . $e->getMessage(), $logFile);
    sendJsonResponse(['success' => false, 'message' => 'Erro ao desativar 2FA. Tente novamente.'], $logFile);
}
?>