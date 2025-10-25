<?php
session_start();
header('Content-Type: application/json');

$logFile = __DIR__ . '/enviar_doc.log';

function logMessage($message, $logFile) {
    file_put_contents($logFile, date('[Y-m-d H:i:s]') . ' ' . $message . PHP_EOL, FILE_APPEND);
}

logMessage('Requisição recebida para enviar_documento.php. Tentando carregar o ambiente...', $logFile);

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

if (!isset($_SESSION['user_id'])) {
    logMessage('Erro: Usuário não autenticado.', $logFile);
    echo json_encode(['success' => false, 'message' => 'Usuário não autenticado.']);
    exit();
}

$userId = $_SESSION['user_id'];
$dir = $_SERVER['DOCUMENT_ROOT'] . '/user_documents/' . $userId;

if (!is_dir($dir)) {
    if (!mkdir($dir, 0755, true)) {
        logMessage('Erro: Falha ao criar diretório do usuário em ' . $dir, $logFile);
        echo json_encode(['success' => false, 'message' => 'Erro ao criar diretório.']);
        exit();
    }
    logMessage('Diretório de usuário criado: ' . $dir, $logFile);
}

// Lógica para lidar com upload de arquivo (Ex: Contrato Social)
if (isset($_FILES['documentFile']) && !empty($_POST['document_id'])) {
    logMessage('Detectado upload de arquivo via formulário.', $logFile);

    $documentId = filter_var($_POST['document_id'], FILTER_VALIDATE_INT);
    $file = $_FILES['documentFile'];

    if ($file['error'] !== UPLOAD_ERR_OK) {
        logMessage('Erro no upload do arquivo. Código do erro: ' . $file['error'], $logFile);
        echo json_encode(['success' => false, 'message' => 'Erro no upload do arquivo.']);
        exit();
    }

    $fileExtension = pathinfo($file['name'], PATHINFO_EXTENSION);
    $allowedExtensions = ['pdf', 'jpg', 'jpeg', 'png'];
    if (!in_array(strtolower($fileExtension), $allowedExtensions)) {
        logMessage('Erro: Formato de arquivo não permitido: ' . $fileExtension, $logFile);
        echo json_encode(['success' => false, 'message' => 'Formato de arquivo não permitido. Apenas PDF, JPG e PNG.']);
        exit();
    }

    $newFileName = 'doc_' . $documentId . '_' . time() . '.' . $fileExtension;
    $filePath = $dir . '/' . $newFileName;

    if (move_uploaded_file($file['tmp_name'], $filePath)) {
        logMessage('Arquivo salvo com sucesso em: ' . $filePath, $logFile);
        try {
            $stmt = $pdo->prepare("
                INSERT INTO users_documents (user_id, document_id, file_path, approved, created_at)
                VALUES (:user_id, :document_id, :file_path, 0, NOW())
                ON DUPLICATE KEY UPDATE file_path = :file_path, approved = 0, updated_at = NOW()
            ");
            $stmt->bindParam(':user_id', $userId);
            $stmt->bindParam(':document_id', $documentId);
            $stmt->bindParam(':file_path', $filePath);
            $stmt->execute();
            echo json_encode(['success' => true, 'message' => 'Documento enviado com sucesso! Aguardando análise.']);
        } catch (PDOException $e) {
            logMessage('Erro ao interagir com o banco de dados (upload de arquivo). Detalhes: ' . $e->getMessage(), $logFile);
            echo json_encode(['success' => false, 'message' => 'Erro ao salvar no banco de dados.']);
            unlink($filePath);
        }
    } else {
        logMessage('Erro ao mover o arquivo para o diretório de destino.', $logFile);
        echo json_encode(['success' => false, 'message' => 'Erro ao salvar o arquivo no servidor.']);
    }
    exit();
}

// Lógica para lidar com upload via câmera (JSON)
$input = file_get_contents('php://input');
$data = json_decode($input, true);

if ($data !== null && !empty($data['image_data']) && !empty($data['document_id'])) {
    logMessage('Detectado upload de imagem via câmera (JSON).', $logFile);
    $imageData = $data['image_data'];
    $documentId = filter_var($data['document_id'], FILTER_VALIDATE_INT);

    $imageData = str_replace('data:image/jpeg;base64,', '', $imageData);
    $imageData = str_replace(' ', '+', $imageData);
    $imageDecoded = base64_decode($imageData);

    if ($imageDecoded === false) {
        logMessage('Erro: Falha na decodificação da imagem Base64.', $logFile);
        echo json_encode(['success' => false, 'message' => 'Erro ao decodificar a imagem.']);
        exit();
    }

    $fileName = $dir . '/doc_' . $documentId . '.jpg';

    if (file_put_contents($fileName, $imageDecoded)) {
        logMessage('Arquivo da câmera salvo com sucesso em: ' . $fileName, $logFile);
        try {
            $stmt = $pdo->prepare("
                INSERT INTO users_documents (user_id, document_id, file_path, approved, created_at) VALUES (:user_id, :document_id, :file_path, 0, NOW())
                ON DUPLICATE KEY UPDATE file_path = :file_path, approved = 0, updated_at = NOW()
            ");
            $stmt->bindParam(':user_id', $userId);
            $stmt->bindParam(':document_id', $documentId);
            $stmt->bindParam(':file_path', $fileName);
            $stmt->execute();
            echo json_encode(['success' => true, 'message' => 'Documento enviado com sucesso! Aguardando análise.']);
        } catch (PDOException $e) {
            logMessage('Erro ao interagir com o banco de dados (câmera). Detalhes: ' . $e->getMessage(), $logFile);
            echo json_encode(['success' => false, 'message' => 'Erro ao salvar no banco de dados.']);
            unlink($fileName);
        }
    } else {
        logMessage('Erro ao salvar o arquivo da câmera no servidor.', $logFile);
        echo json_encode(['success' => false, 'message' => 'Erro ao salvar o arquivo no servidor.']);
    }
    exit();
}

logMessage('Erro: Nenhuma requisição de upload válida detectada.', $logFile);
echo json_encode(['success' => false, 'message' => 'Nenhuma requisição de upload válida detectada.']);
exit();
?>