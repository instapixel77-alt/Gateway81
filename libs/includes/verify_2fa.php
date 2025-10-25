<?php
session_start();

// Função para enviar resposta JSON limpa
function sendCleanJsonResponse($data) {
    // Limpa qualquer buffer de saída
    while (ob_get_level()) {
        ob_end_clean();
    }
    
    // Define headers
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-cache, must-revalidate');
    
    // Remove qualquer espaço em branco
    echo trim(json_encode($data, JSON_UNESCAPED_UNICODE));
    exit;
}

// Log
$logFile = __DIR__ . '/2fa.log';
function logMessage($message, $logFile) {
    file_put_contents($logFile, date('[Y-m-d H:i:s]') . ' [verify_2fa.php] ' . $message . PHP_EOL, FILE_APPEND);
}

// Desabilita qualquer output de erro
error_reporting(0);
ini_set('display_errors', 0);

logMessage('Início da verificação 2FA', $logFile);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendCleanJsonResponse(['success' => false, 'message' => 'Método não permitido']);
}

if (!isset($_SESSION['user_id'])) {
    sendCleanJsonResponse(['success' => false, 'message' => 'Sessão inválida']);
}

if (!isset($_POST['code']) || empty(trim($_POST['code']))) {
    sendCleanJsonResponse(['success' => false, 'message' => 'Código obrigatório']);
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
    sendCleanJsonResponse(['success' => false, 'message' => 'Erro de configuração']);
}

// Funções TOTP
function base32Decode($secret) {
    $base32chars = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $base32charsFlipped = array_flip(str_split($base32chars));
    
    $paddingCharCount = substr_count($secret, '=');
    $allowedValues = array(6, 4, 3, 1, 0);
    if (!in_array($paddingCharCount, $allowedValues)) return false;
    
    $secret = str_replace('=','', $secret);
    $secret = str_split($secret);
    $binaryString = '';
    
    for ($i = 0; $i < count($secret); $i = $i+8) {
        $x = '';
        for ($j = 0; $j < 8; $j++) {
            if (!isset($secret[$i + $j]) || !isset($base32charsFlipped[$secret[$i + $j]])) {
                continue;
            }
            $x .= str_pad(base_convert($base32charsFlipped[$secret[$i + $j]], 10, 2), 5, '0', STR_PAD_LEFT);
        }
        $eightBits = str_split($x, 8);
        for ($z = 0; $z < count($eightBits); $z++) {
            $binaryString .= (($y = chr(base_convert($eightBits[$z], 2, 10))) || ord($y) == 48) ? $y:'';
        }
    }
    return $binaryString;
}

function generateTOTP($secret, $time = null) {
    if ($time === null) $time = time();
    $time = floor($time / 30);
    
    $secretkey = base32Decode($secret);
    if ($secretkey === false) return false;
    
    $time = pack('N*', 0, $time);
    $hash = hash_hmac('sha1', $time, $secretkey, true);
    $offset = ord($hash[19]) & 0xf;
    $code = (
        ((ord($hash[$offset+0]) & 0x7f) << 24) |
        ((ord($hash[$offset+1]) & 0xff) << 16) |
        ((ord($hash[$offset+2]) & 0xff) << 8) |
        (ord($hash[$offset+3]) & 0xff)
    ) % 1000000;
    
    return str_pad($code, 6, '0', STR_PAD_LEFT);
}

function verifyTOTP($secret, $code, $discrepancy = 2) {
    $currentTimeSlice = floor(time() / 30);
    
    for ($i = -$discrepancy; $i <= $discrepancy; $i++) {
        $calculatedCode = generateTOTP($secret, ($currentTimeSlice + $i) * 30);
        if ($calculatedCode === $code) {
            return true;
        }
    }
    return false;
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
    logMessage('Erro conexão: ' . $e->getMessage(), $logFile);
    sendCleanJsonResponse(['success' => false, 'message' => 'Erro de conexão']);
}

$user_id = $_SESSION['user_id'];
$code = trim($_POST['code']);

// Validação
if (strlen($code) !== 6 || !ctype_digit($code)) {
    sendCleanJsonResponse(['success' => false, 'message' => 'Código deve ter 6 dígitos']);
}

try {
    // Busca secret
    $stmt = $pdo->prepare("SELECT two_factor_secret FROM users WHERE id = ?");
    $stmt->execute([$user_id]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$user || empty($user['two_factor_secret'])) {
        sendCleanJsonResponse(['success' => false, 'message' => 'Chave 2FA não encontrada']);
    }

    $secret = $user['two_factor_secret'];
    logMessage('Verificando código: ' . $code . ' com secret: ' . $secret, $logFile);

    // Verifica código
    $is_valid = verifyTOTP($secret, $code);

    if ($is_valid) {
        // Ativa 2FA
        $stmt = $pdo->prepare("UPDATE users SET two_factor_enabled = 1 WHERE id = ?");
        $stmt->execute([$user_id]);
        
        $_SESSION['two_factor_enabled'] = true;
        
        logMessage('2FA ativado para usuário: ' . $user_id, $logFile);
        sendCleanJsonResponse(['success' => true, 'message' => 'Autenticação 2FA ativada com sucesso!']);
    } else {
        logMessage('Código inválido: ' . $code, $logFile);
        sendCleanJsonResponse(['success' => false, 'message' => 'Código inválido. Verifique e tente novamente.']);
    }
    
} catch (Exception $e) {
    logMessage('Erro: ' . $e->getMessage(), $logFile);
    sendCleanJsonResponse(['success' => false, 'message' => 'Erro interno. Tente novamente.']);
}
?>