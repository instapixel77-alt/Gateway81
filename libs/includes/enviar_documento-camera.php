<?php
session_start();
header('Content-Type: application/json');

// --- Início das funções de suporte ---
$logFile = __DIR__ . '/enviar_doc.log';

function logMessage($message, $logFile) {
    file_put_contents($logFile, date('[Y-m-d H:i:s]') . ' ' . $message . PHP_EOL, FILE_APPEND);
}

logMessage('Requisição recebida para enviar_documento-camera.php. Tentando carregar o ambiente...', $logFile);

$envPath = __DIR__ . '/../../.env';
if (file_exists($envPath)) {
    $lines = file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        if (strpos(trim($line), '#') === 0) {
            continue;
        }
        list($key, $value) = explode('=', $line, 2);
        $_ENV[$key] = trim($value);
    }
    logMessage('Arquivo .env carregado com sucesso.', $logFile);
} else {
    logMessage('Erro: Arquivo .env não encontrado em ' . $envPath, $logFile);
    echo json_encode(['success' => false, 'message' => 'Erro de configuração do servidor (env).']);
    exit();
}

$pdo = null;
try {
    $dsn = 'mysql:host=' . $_ENV['DB_HOST'] . ';dbname=' . $_ENV['DB_NAME'] . ';charset=utf8';
    $pdo = new PDO($dsn, $_ENV['DB_USER'], $_ENV['DB_PASS'] ?? '');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    logMessage('Conexão com o banco de dados estabelecida.', $logFile);
} catch (PDOException $e) {
    logMessage('Erro na conexão com o banco de dados: ' . $e->getMessage(), $logFile);
    echo json_encode(['success' => false, 'message' => 'Erro na conexão com o banco de dados.']);
    exit();
}

// --- Fim das funções de suporte ---

if (!isset($_SESSION['user_id'])) {
    logMessage('Erro: Usuário não autenticado.', $logFile);
    echo json_encode(['success' => false, 'message' => 'Usuário não autenticado.']);
    exit();
}

$input = file_get_contents('php://input');
$data = json_decode($input, true);
logMessage('Dados recebidos (JSON): ' . print_r($data, true), $logFile);

if (empty($data['image_data']) || empty($data['document_id'])) {
    logMessage('Erro: Dados de imagem ou ID do documento ausentes na requisição.', $logFile);
    echo json_encode(['success' => false, 'message' => 'Dados de imagem ou ID do documento ausentes.']);
    exit();
}

$imageData = $data['image_data'];
$documentId = filter_var($data['document_id'], FILTER_VALIDATE_INT);
$userId = $_SESSION['user_id'];

$imageData = str_replace('data:image/jpeg;base64,', '', $imageData);
$imageData = str_replace(' ', '+', $imageData);
$imageDecoded = base64_decode($imageData);

if ($imageDecoded === false) {
    logMessage('Erro: Falha na decodificação da imagem Base64.', $logFile);
    echo json_encode(['success' => false, 'message' => 'Erro ao decodificar a imagem.']);
    exit();
}

$dir = $_SERVER['DOCUMENT_ROOT'] . '/user_documents/' . $userId;
if (!is_dir($dir)) {
    if (!mkdir($dir, 0755, true)) {
        logMessage('Erro: Falha ao criar diretório do usuário em ' . $dir, $logFile);
        echo json_encode(['success' => false, 'message' => 'Erro ao criar diretório.']);
        exit();
    }
    logMessage('Diretório de usuário criado: ' . $dir, $logFile);
}

$fileName = $dir . '/doc_' . $documentId . '.jpg';

if (file_put_contents($fileName, $imageDecoded)) {
    logMessage('Arquivo salvo com sucesso em: ' . $fileName, $logFile);
    
    // Insere ou atualiza o registro no banco de dados.
    // Primeiro, verifica se o registro já existe para evitar duplicatas.
    try {
        $stmt = $pdo->prepare("
            SELECT id FROM users_documents WHERE user_id = :user_id AND document_id = :document_id
        ");
        $stmt->bindParam(':user_id', $userId);
        $stmt->bindParam(':document_id', $documentId);
        $stmt->execute();
        $existingDoc = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($existingDoc) {
            // Se o documento existe, atualiza o caminho do arquivo
            $updateStmt = $pdo->prepare("
                UPDATE users_documents SET file_path = :file_path, approved = 0, updated_at = NOW() WHERE user_id = :user_id AND document_id = :document_id
            ");
            $updateStmt->bindParam(':file_path', $fileName);
            $updateStmt->bindParam(':user_id', $userId);
            $updateStmt->bindParam(':document_id', $documentId);
            $updateStmt->execute();
            logMessage('Registro no banco de dados atualizado. ID do documento: ' . $documentId, $logFile);
            echo json_encode(['success' => true]);
        } else {
            // Se não existe, insere um novo registro
            $insertStmt = $pdo->prepare("
                INSERT INTO users_documents (user_id, document_id, file_path, approved, created_at) VALUES (:user_id, :document_id, :file_path, 0, NOW())
            ");
            $insertStmt->bindParam(':user_id', $userId);
            $insertStmt->bindParam(':document_id', $documentId);
            $insertStmt->bindParam(':file_path', $fileName);
            $insertStmt->execute();
            logMessage('Novo registro no banco de dados inserido. ID do documento: ' . $documentId, $logFile);
            echo json_encode(['success' => true]);
        }
    } catch (PDOException $e) {
        logMessage('Erro ao interagir com o banco de dados. Detalhes: ' . $e->getMessage(), $logFile);
        echo json_encode(['success' => false, 'message' => 'Erro ao salvar no banco de dados.']);
        // Considerar deletar o arquivo salvo se a operação do banco falhar.
        unlink($fileName);
    }
} else {
    logMessage('Erro ao salvar o arquivo no servidor. Verifique as permissões do diretório: ' . $dir, $logFile);
    echo json_encode(['success' => false, 'message' => 'Erro ao salvar o arquivo no servidor.']);
}
?>