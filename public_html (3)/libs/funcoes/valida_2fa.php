<?php
session_start();

// Função para enviar resposta limpa
function sendResponse($code) {
    // Limpa buffers
    while (ob_get_level()) {
        ob_end_clean();
    }
    
    header('Content-Type: text/plain');
    echo $code;
    exit;
}

// Log
$logFile = __DIR__ . '/2fa_login.log';
function logMessage($message, $logFile) {
    file_put_contents($logFile, date('[Y-m-d H:i:s]') . ' [valida_2fa.php] ' . $message . PHP_EOL, FILE_APPEND);
}

logMessage('Validação 2FA iniciada', $logFile);

// Verificações básicas
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    logMessage('Método não é POST', $logFile);
    sendResponse('405');
}

if (!isset($_POST['usuario']) || !isset($_POST['senha']) || !isset($_POST['codigo'])) {
    logMessage('Dados incompletos', $logFile);
    sendResponse('400');
}

$usuario = trim($_POST['usuario']);
$senha = trim($_POST['senha']);
$codigo = trim($_POST['codigo']);

logMessage("Tentativa 2FA - Usuario: $usuario, Codigo: $codigo", $logFile);

// Validação do código
if (strlen($codigo) !== 6 || !ctype_digit($codigo)) {
    logMessage('Código inválido', $logFile);
    sendResponse('400');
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
}

// Funções TOTP (mesmas do sistema anterior)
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

try {
    // Conexão com banco
    $dbHost = $_ENV['DB_HOST'] ?? 'localhost';
    $dbnome = $_ENV['DB_NAME'] ?? '';
    $dbUser = $_ENV['DB_USER'] ?? '';
    $dbPass = $_ENV['DB_PASS'] ?? '';
    
    $dsn = "mysql:host=$dbHost;dbname=$dbnome;charset=utf8";
    $pdo = new PDO($dsn, $dbUser, $dbPass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    // Busca usuário e verifica senha
    $stmt = $pdo->prepare("
        SELECT id, password, two_factor_enabled, two_factor_secret 
        FROM users 
        WHERE username = ? OR email = ?
    ");
    $stmt->execute([$usuario, $usuario]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$user) {
        logMessage('Usuário não encontrado', $logFile);
        sendResponse('401');
    }
    
    // Verifica senha (MESMA LÓGICA do valida_login.php - comparação direta)
    if ($senha !== $user['password']) {
        logMessage('Senha incorreta', $logFile);
        sendResponse('401');
    }
    
    // Verifica se tem 2FA ativo
    if (!$user['two_factor_enabled'] || empty($user['two_factor_secret'])) {
        logMessage('2FA não está ativo para este usuário', $logFile);
        sendResponse('403');
    }
    
    // Verifica código 2FA
    $secret = $user['two_factor_secret'];
    $isValid = verifyTOTP($secret, $codigo);
    
    logMessage("Verificação 2FA - Secret: $secret, Código válido: " . ($isValid ? 'SIM' : 'NÃO'), $logFile);
    
    if ($isValid) {
        // Login bem-sucedido, cria sessão
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['2fa_verified'] = true;
        
        // Busca dados completos do usuário
        $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
        $stmt->execute([$user['id']]);
        $fullUser = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($fullUser) {
            $_SESSION['username'] = $fullUser['username'];
            $_SESSION['email'] = $fullUser['email'];
            $_SESSION['name'] = $fullUser['name'];
            $_SESSION['pin'] = $fullUser['pin'] ?? '';
            $_SESSION['cnpj'] = $fullUser['cnpj'] ?? '';
            $_SESSION['telefone'] = $fullUser['telefone'] ?? '';
            $_SESSION['documents_checked'] = (int)$fullUser['documents_checked'];
            $_SESSION['balance'] = $fullUser['balance'];
            $_SESSION['role'] = $fullUser['role'];
            $_SESSION['two_factor_enabled'] = (bool)$fullUser['two_factor_enabled'];
            $_SESSION['two_factor_secret'] = $fullUser['two_factor_secret'];
        }
        
        logMessage('Login 2FA bem-sucedido para usuário: ' . $user['id'], $logFile);
        sendResponse('200');
    } else {
        logMessage('Código 2FA inválido', $logFile);
        sendResponse('401');
    }
    
} catch (Exception $e) {
    logMessage('Erro: ' . $e->getMessage(), $logFile);
    sendResponse('500');
}
?>