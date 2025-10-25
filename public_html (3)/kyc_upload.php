<?php
header('Content-Type: application/json');
date_default_timezone_set('America/Sao_Paulo');

// Carregar variáveis de ambiente
$envPath = __DIR__ . '/.env';
if (file_exists($envPath)) {
    $lines = file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        if (strpos(trim($line), '#') === 0) {
            continue;
        }
        if (strpos($line, '=') !== false) {
            list($key, $value) = explode('=', $line, 2);
            $_ENV[$key] = trim($value);
        }
    }
} else {
    echo json_encode(['success' => false, 'message' => 'Erro de configuração do servidor']);
    exit();
}

// Conectar ao banco de dados
try {
    $dsn = 'mysql:host=' . $_ENV['DB_HOST'] . ';dbname=' . $_ENV['DB_NAME'] . ';charset=utf8';
    $pdo = new PDO($dsn, $_ENV['DB_USER'], $_ENV['DB_PASS'] ?? '');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec("SET time_zone = '-03:00'");
} catch (PDOException $e) {
    echo json_encode(['success' => false, 'message' => 'Erro de conexão com banco de dados']);
    exit();
}

// Verificar método HTTP
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Método não permitido']);
    exit();
}

// Ler dados JSON
$input = file_get_contents('php://input');
$data = json_decode($input, true);

if (json_last_error() !== JSON_ERROR_NONE || empty($data['token'])) {
    echo json_encode(['success' => false, 'message' => 'Dados inválidos']);
    exit();
}

$token = $data['token'];

// Buscar verificação no banco
try {
    $stmt = $pdo->prepare("SELECT * FROM kyc_verifications WHERE token = :token");
    $stmt->execute([':token' => $token]);
    $verification = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$verification) {
        echo json_encode(['success' => false, 'message' => 'Token inválido']);
        exit();
    }
} catch (PDOException $e) {
    echo json_encode(['success' => false, 'message' => 'Erro interno do servidor']);
    exit();
}

// Verificar se está expirada
if (strtotime($verification['expires_at']) < time()) {
    try {
        $stmt = $pdo->prepare("UPDATE kyc_verifications SET status = 'expired' WHERE token = :token");
        $stmt->execute([':token' => $token]);
    } catch (PDOException $e) {
        // Ignore error
    }
    
    echo json_encode(['success' => false, 'message' => 'Verificação expirada']);
    exit();
}

// Verificar se já foi completada
if ($verification['status'] !== 'pending') {
    echo json_encode(['success' => false, 'message' => 'Verificação já processada']);
    exit();
}

// Registrar IP
$ip_address = $_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? 'unknown';
$user_agent = $_SERVER['HTTP_USER_AGENT'] ?? '';

try {
    $stmt = $pdo->prepare("UPDATE kyc_verifications SET ip_address = :ip, user_agent = :ua WHERE token = :token");
    $stmt->execute([':ip' => $ip_address, ':ua' => $user_agent, ':token' => $token]);
} catch (PDOException $e) {
    // Ignore error
}

// Processar diferentes ações
if (isset($data['action']) && $data['action'] === 'complete') {
    // Finalizar verificação
    if (empty($verification['document_front_path']) || 
        empty($verification['document_back_path']) || 
        empty($verification['selfie_path'])) {
        
        echo json_encode(['success' => false, 'message' => 'Todos os documentos devem ser enviados']);
        exit();
    }
    
    try {
        $stmt = $pdo->prepare("UPDATE kyc_verifications SET status = 'completed', completed_at = NOW() WHERE token = :token");
        $stmt->execute([':token' => $token]);
        
        echo json_encode(['success' => true, 'message' => 'Verificação completada']);
        exit();
    } catch (PDOException $e) {
        echo json_encode(['success' => false, 'message' => 'Erro ao finalizar verificação']);
        exit();
    }
}

// Processar upload de imagem
if (empty($data['document_type']) || empty($data['image_data'])) {
    echo json_encode(['success' => false, 'message' => 'Tipo de documento e imagem são obrigatórios']);
    exit();
}

$document_type = $data['document_type'];
$image_data = $data['image_data'];

// Validar tipo de documento
if (!in_array($document_type, ['selfie', 'front', 'back'])) {
    echo json_encode(['success' => false, 'message' => 'Tipo de documento inválido']);
    exit();
}

// Processar imagem base64
if (strpos($image_data, 'data:image/') === 0) {
    $image_data = preg_replace('#^data:image/[^;]+;base64,#', '', $image_data);
}

$image_data = str_replace(' ', '+', $image_data);
$image_decoded = base64_decode($image_data);

if ($image_decoded === false) {
    echo json_encode(['success' => false, 'message' => 'Erro ao processar imagem']);
    exit();
}

// Criar diretório se não existir
$upload_dir = $_SERVER['DOCUMENT_ROOT'] . '/kyc_documents';
if (!is_dir($upload_dir)) {
    if (!mkdir($upload_dir, 0755, true)) {
        echo json_encode(['success' => false, 'message' => 'Erro ao criar diretório']);
        exit();
    }
}

// Criar subdiretório para o token
$token_dir = $upload_dir . '/' . $token;
if (!is_dir($token_dir)) {
    if (!mkdir($token_dir, 0755, true)) {
        echo json_encode(['success' => false, 'message' => 'Erro ao criar diretório']);
        exit();
    }
}

// Gerar nome do arquivo
$file_name = $document_type . '_' . date('Y-m-d_H-i-s') . '.jpg';
$file_path = $token_dir . '/' . $file_name;

// Salvar arquivo
if (file_put_contents($file_path, $image_decoded) === false) {
    echo json_encode(['success' => false, 'message' => 'Erro ao salvar imagem']);
    exit();
}

// Validar se o arquivo foi salvo
if (!file_exists($file_path) || filesize($file_path) === 0) {
    echo json_encode(['success' => false, 'message' => 'Erro ao verificar imagem salva']);
    exit();
}

// Atualizar banco de dados
$column_map = [
    'selfie' => 'selfie_path',
    'front' => 'document_front_path',
    'back' => 'document_back_path'
];

$column = $column_map[$document_type];

try {
    $stmt = $pdo->prepare("UPDATE kyc_verifications SET {$column} = :path WHERE token = :token");
    $stmt->execute([':path' => $file_path, ':token' => $token]);
    
    // Verificar quantos documentos foram enviados
    $stmt = $pdo->prepare("SELECT 
        (CASE WHEN selfie_path IS NOT NULL AND selfie_path != '' THEN 1 ELSE 0 END) +
        (CASE WHEN document_front_path IS NOT NULL AND document_front_path != '' THEN 1 ELSE 0 END) +
        (CASE WHEN document_back_path IS NOT NULL AND document_back_path != '' THEN 1 ELSE 0 END) as completed_docs
        FROM kyc_verifications WHERE token = :token");
    $stmt->execute([':token' => $token]);
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    
    $completed_docs = (int)$result['completed_docs'];
    
    // Se todos os 3 documentos foram enviados, marcar automaticamente como completed
    if ($completed_docs === 3) {
        $stmt = $pdo->prepare("UPDATE kyc_verifications SET status = 'completed', completed_at = NOW() WHERE token = :token");
        $stmt->execute([':token' => $token]);
    }
    
    echo json_encode([
        'success' => true, 
        'message' => 'Documento enviado com sucesso',
        'completed_docs' => $completed_docs,
        'total_docs' => 3,
        'can_finish' => $completed_docs === 3,
        'auto_completed' => $completed_docs === 3
    ]);
    
} catch (PDOException $e) {
    // Se falhar no banco, remove o arquivo
    if (file_exists($file_path)) {
        unlink($file_path);
    }
    
    echo json_encode(['success' => false, 'message' => 'Erro ao salvar no banco de dados']);
    exit();
}
?>