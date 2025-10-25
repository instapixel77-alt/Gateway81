<?php
session_start();

// Inicia o buffer de saída para evitar problemas de header
ob_start();

// === VERIFICAÇÕES DE SEGURANÇA BÁSICAS ===
// Se não houver user_id na sessão, redireciona para login
if (!isset($_SESSION['user_id'])) {
    header('Location: ../login');
    exit;
}

// === CONFIGURAÇÃO DE AMBIENTE ===
// Carrega as variáveis de ambiente usando Dotenv
use Dotenv\Dotenv;
require __DIR__ . '/../vendor/autoload.php';

$dotenv = Dotenv::createImmutable(__DIR__ . '/../');
$dotenv->load();

// === CONEXÃO COM BANCO DE DADOS ===
// Estabelece conexão PDO com tratamento de erro
try {
    $dbHost = $_ENV['DB_HOST'];
    $dbName = $_ENV['DB_NAME'];
    $dbUser = $_ENV['DB_USER'];
    $dbPass = $_ENV['DB_PASS'];

    $dsn = "mysql:host=$dbHost;dbname=$dbName;charset=utf8";
    $pdo = new PDO($dsn, $dbUser, $dbPass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec("SET time_zone = '-03:00'");
} catch (PDOException $e) {
    die("Erro ao conectar ao banco de dados: " . $e->getMessage());
}

// === VERIFICAÇÃO DE PRIVILÉGIOS DE ADMINISTRADOR ===
// Busca dados do usuário para verificar se tem role ADMIN
$user_id = $_SESSION['user_id'];
$query = "SELECT id, username, email, role FROM users WHERE id = :user_id";
$stmt = $pdo->prepare($query);
$stmt->execute([':user_id' => $user_id]);
$currentUser = $stmt->fetch(PDO::FETCH_ASSOC);

// Se o usuário não existe ou não é ADMIN, redireciona para login
if (!$currentUser || $currentUser['role'] !== 'ADMIN') {
    header('Location: ../login');
    exit;
}

// === VERIFICAÇÃO DE AUTENTICAÇÃO 2FA ===
// Armazena a URL atual para redirecionamento após o 2FA
$_SESSION['redirect_after_2fa'] = $_SERVER['REQUEST_URI'];

// Se o 2FA não foi verificado, redireciona
if (!isset($_SESSION['2fa_verified']) || $_SESSION['2fa_verified'] !== true) {
    header('Location: 2fa_verification.php');
    exit;
}

// === CONFIGURAÇÃO DE DIRETÓRIO DE UPLOAD ===
// Define o diretório de upload de imagens (relativo à raiz do projeto)
$uploadDir = __DIR__ . '/../uploads/notifications/';

// Garante que o diretório de upload existe
if (!is_dir($uploadDir)) {
    mkdir($uploadDir, 0777, true); // Permissão 0777 para teste, ajuste para 0755 em produção
}

// === INICIALIZAÇÃO DE VARIÁVEIS ===
// Variáveis de controle para formulário e mensagens
$message = '';
$recipient = '';
$imagePath = null; // Caminho da imagem para preencher o formulário
$success = '';
$error = '';
$notifications = []; // Para listar as notificações salvas/enviadas
$editNotification = null; // Para carregar dados de uma notificação para edição

// === CONTAGEM DE DOCUMENTOS PENDENTES PARA MENU ===
// Obtém contagem para exibir badge no menu lateral
$totalPendingDocs = $pdo->query("SELECT COUNT(*) FROM users_documents WHERE approved = 0")->fetchColumn();

// === CARREGAMENTO DE USUÁRIOS ===
// Busca todos os usuários para o select de destinatários
$allUsers = [];
try {
    $stmtUsers = $pdo->query("SELECT id, username FROM users ORDER BY username ASC");
    $allUsers = $stmtUsers->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $error = "Erro ao carregar usuários: " . $e->getMessage();
}

// === PROCESSAMENTO DE AÇÕES VIA GET ===
// Lógica para carregar notificações para edição ou excluir
if (isset($_GET['action'])) {
    if ($_GET['action'] === 'edit' && isset($_GET['id'])) {
        // === AÇÃO: CARREGAR NOTIFICAÇÃO PARA EDIÇÃO ===
        $notificationId = (int)$_GET['id'];
        $stmt = $pdo->prepare("SELECT * FROM notifications WHERE id = :id");
        $stmt->execute([':id' => $notificationId]);
        $editNotification = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($editNotification) {
            $message = $editNotification['message'];
            // Se user_id é NULL, significa que é para 'todos'
            $recipient = ($editNotification['user_id'] === null) ? 'all' : $editNotification['user_id'];
            $imagePath = $editNotification['image_path'];
        } else {
            $error = "Notificação não encontrada para edição.";
        }
    }
}

// === LÓGICA PARA APAGAR NOTIFICAÇÃO ===
if (isset($_GET['action']) && $_GET['action'] === 'delete' && isset($_GET['id'])) {
    $notificationIdToDelete = (int)$_GET['id'];
    try {
        $pdo->beginTransaction();
        
        // Busca caminho da imagem para deletar arquivo físico
        $stmt = $pdo->prepare("SELECT image_path FROM notifications WHERE id = :id");
        $stmt->execute([':id' => $notificationIdToDelete]);
        $imageToDelete = $stmt->fetchColumn();

        // As entradas em user_notification_reads serão apagadas automaticamente devido ao ON DELETE CASCADE
        $stmtDelete = $pdo->prepare("DELETE FROM notifications WHERE id = :id");
        $stmtDelete->execute([':id' => $notificationIdToDelete]);

        if ($stmtDelete->rowCount() > 0) {
            // Remove arquivo físico se existir
            if ($imageToDelete && file_exists(__DIR__ . '/../' . $imageToDelete)) {
                unlink(__DIR__ . '/../' . $imageToDelete);
            }
            $pdo->commit();
            header('Location: send_notification_admin.php?success=' . urlencode('Notificação apagada com sucesso!'));
            exit;
        } else {
            $pdo->rollBack();
            $error = "Notificação não encontrada para apagar ou erro ao apagar.";
        }
    } catch (PDOException $e) {
        $pdo->rollBack();
        $error = "Erro ao apagar notificação: " . $e->getMessage();
    }
}

// === PROCESSAMENTO DO FORMULÁRIO (POST) ===
// Lógica principal para criar, atualizar ou salvar notificações
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Captura dados do formulário
    $recipient = $_POST['recipient'] ?? '';
    $message = trim($_POST['message'] ?? '');
    $action = $_POST['form_action'] ?? 'send'; // 'send', 'save_draft', 'update'
    $notificationId = $_POST['notification_id'] ?? null; // Para edição/atualização

    // === VALIDAÇÃO DOS DADOS DO FORMULÁRIO ===
    if (empty($message)) {
        $error = "A mensagem da notificação não pode estar vazia.";
    } elseif (empty($recipient)) {
        $error = "Por favor, selecione um destinatário.";
    } else {
        // === MANIPULAÇÃO DO UPLOAD DA IMAGEM ===
        $newImagePath = null;
        
        // Se uma nova imagem foi enviada
        if (isset($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
            $imageFileType = strtolower(pathinfo($_FILES['image']['name'], PATHINFO_EXTENSION));
            $allowedExtensions = ['jpg', 'jpeg', 'png', 'gif'];

            if (in_array($imageFileType, $allowedExtensions)) {
                $fileName = uniqid() . '.' . $imageFileType;
                $targetFilePath = $uploadDir . $fileName;

                if (move_uploaded_file($_FILES['image']['tmp_name'], $targetFilePath)) {
                    $newImagePath = 'uploads/notifications/' . $fileName; // Caminho a ser salvo no BD
                } else {
                    $error = "Erro ao fazer upload da imagem.";
                }
            } else {
                $error = "Apenas arquivos JPG, JPEG, PNG e GIF são permitidos.";
            }
        } elseif ($action === 'update' && isset($_POST['current_image_path']) && !empty($_POST['current_image_path'])) {
            // Se nenhuma nova imagem foi enviada, mas estamos atualizando, manter a imagem existente
            $newImagePath = $_POST['current_image_path'];
        }

        // === PROCESSAMENTO DA NOTIFICAÇÃO ===
        if (empty($error)) { // Somente prosseguir se não houver erros no upload
            try {
                $pdo->beginTransaction();

                $userIdForDb = ($recipient === 'all') ? null : (int)$recipient; // Armazena NULL se o destinatário for 'todos'

                if ($action === 'send') {
                    // === ENVIAR NOTIFICAÇÃO ===
                    // Insere notificação com status 'sent'
                    $stmtInsert = $pdo->prepare("INSERT INTO notifications (user_id, message, image_path, status) VALUES (:user_id, :message, :image_path, 'sent')");
                    $stmtInsert->bindValue(':user_id', $userIdForDb, PDO::PARAM_INT);
                    $stmtInsert->bindValue(':message', $message);
                    $stmtInsert->bindValue(':image_path', $newImagePath);
                    $stmtInsert->execute();
                    $success = "Notificação enviada com sucesso!";
                } elseif ($action === 'save_draft') {
                    // === SALVAR COMO RASCUNHO ===
                    // Insere notificação com status 'draft'
                    $stmtInsert = $pdo->prepare("INSERT INTO notifications (user_id, message, image_path, status) VALUES (:user_id, :message, :image_path, 'draft')");
                    $stmtInsert->bindValue(':user_id', $userIdForDb, PDO::PARAM_INT);
                    $stmtInsert->bindValue(':message', $message);
                    $stmtInsert->bindValue(':image_path', $newImagePath);
                    $stmtInsert->execute();
                    $success = "Notificação salva como rascunho!";
                } elseif ($action === 'update' && $notificationId) {
                    // === ATUALIZAR NOTIFICAÇÃO EXISTENTE ===
                    $status = $_POST['status'] ?? 'sent'; // Permite alterar o status ao atualizar
                    $stmtUpdate = $pdo->prepare("UPDATE notifications SET user_id = :user_id, message = :message, image_path = :image_path, status = :status WHERE id = :id");
                    $stmtUpdate->bindValue(':user_id', $userIdForDb, PDO::PARAM_INT);
                    $stmtUpdate->bindValue(':message', $message);
                    $stmtUpdate->bindValue(':image_path', $newImagePath);
                    $stmtUpdate->bindValue(':status', $status);
                    $stmtUpdate->bindValue(':id', (int)$notificationId, PDO::PARAM_INT);
                    $stmtUpdate->execute();

                    // === CONTROLE DE STATUS DE LEITURA ===
                    // Se a notificação foi marcada como lida no formulário (pelo admin)
                    if (isset($_POST['mark_as_read_admin']) && $_POST['mark_as_read_admin'] === '1') {
                        // Inserir na tabela user_notification_reads para o destinatário específico
                        if ($userIdForDb !== null) { // Notificação para um usuário específico
                            $stmtRead = $pdo->prepare("INSERT IGNORE INTO user_notification_reads (user_id, notification_id, read_at) VALUES (:user_id, :notification_id, NOW())");
                            $stmtRead->execute([':user_id' => $userIdForDb, ':notification_id' => (int)$notificationId]);
                        } else { // Notificação para todos
                            $error = "Não é possível marcar 'Todos os Usuários' como lidos manualmente por aqui.";
                        }
                    } elseif (isset($_POST['mark_as_read_admin']) && $_POST['mark_as_read_admin'] === '0') {
                        // Se o admin desmarcar como lida, remove da tabela user_notification_reads
                        if ($userIdForDb !== null) {
                            $stmtUnread = $pdo->prepare("DELETE FROM user_notification_reads WHERE user_id = :user_id AND notification_id = :notification_id");
                            $stmtUnread->execute([':user_id' => $userIdForDb, ':notification_id' => (int)$notificationId]);
                        }
                    }

                    $success = "Notificação atualizada com sucesso!";
                }

                $pdo->commit();
                
                // === LIMPEZA E REDIRECIONAMENTO ===
                // Limpar campos do formulário e redirecionar para evitar reenvio
                $message = '';
                $recipient = '';
                $imagePath = null;
                $editNotification = null; // Limpar o modo de edição
                header('Location: send_notification_admin.php?success=' . urlencode($success));
                exit;

            } catch (PDOException $e) {
                $pdo->rollBack();
                $error = "Erro ao processar notificação: " . $e->getMessage();
            }
        }
    }
}

// === CAPTURA DE MENSAGENS VIA URL ===
// Para mensagens vindas de redirect após salvamento
if (isset($_GET['success'])) {
    $success = $_GET['success'];
}

// === CARREGAMENTO DO HISTÓRICO DE NOTIFICAÇÕES ===
// Busca todas as notificações com estatísticas de leitura
try {
    $stmtNotifications = $pdo->prepare("
        SELECT 
            n.*, 
            u.username,
            COUNT(unr.user_id) AS read_count,
            MAX(unr.read_at) AS last_read_at,
            (SELECT COUNT(*) FROM users) AS total_users -- Total de usuários para notificação 'todos'
        FROM 
            notifications n 
        LEFT JOIN 
            users u ON n.user_id = u.id
        LEFT JOIN 
            user_notification_reads unr ON n.id = unr.notification_id AND (n.user_id IS NULL OR unr.user_id = n.user_id)
        GROUP BY n.id
        ORDER BY n.created_at DESC
    ");
    $stmtNotifications->execute();
    $notifications = $stmtNotifications->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $error = "Erro ao carregar notificações salvas: " . $e->getMessage();
}

ob_end_flush();
?>
<!DOCTYPE html>
<html lang="pt-BR">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Admin - Gerenciar Notificações</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        /* === VARIÁVEIS CSS PARA TEMA ESCURO === */
        :root {
            --neon-green: #39FF14;
            --neon-green-shadow: 0 0 5px rgba(57, 255, 20, 0.5), 0 0 10px rgba(57, 255, 20, 0.3), 0 0 15px rgba(57, 255, 20, 0.2);
            --dark-bg: #121212;
            --card-bg: #1e1e1e;
            --text-color: #e0e0e0;
            --text-muted-light: #b0b0b0;  /* Nova cor para text-muted clara */
            --danger-color: #ff6b6b;      /* Vermelho mais claro */
            --warning-color: #ffa726;     /* Laranja mais claro */
            --info-color: #42a5f5;        /* Azul mais claro */
            --success-color: #66bb6a;     /* Verde mais claro */
            --primary-color: #29b6f6;     /* Azul primário mais claro */
            --secondary-color: #90a4ae;   /* Cinza mais claro */
            --transition: all 0.3s ease;
        }

        /* === CONFIGURAÇÕES GERAIS DO CORPO === */
        body {
            font-family: 'Poppins', sans-serif;
            background-color: var(--dark-bg);
            color: var(--text-color);
            margin: 0;
            padding: 0;
            overflow-x: hidden;
            line-height: 1.6;
        }

        /* === SIDEBAR - DESIGN MOBILE FIRST === */
        .sidebar {
            position: fixed;
            top: 0;
            left: -100%;
            width: 80%;
            height: 100%;
            background-color: #212529;
            transition: var(--transition);
            z-index: 1000;
            padding-top: 20px;
            box-shadow: 2px 0 15px rgba(0, 0, 0, 0.5);
            overflow-y: auto;
        }

        .sidebar.active {
            left: 0;
        }

        .sidebar h4 {
            color: var(--neon-green);
            font-weight: 600;
            margin-bottom: 30px;
            text-align: center;
            padding-bottom: 15px;
            border-bottom: 1px solid rgba(255, 255, 255, 0.1);
            font-size: 1.2rem;
            text-shadow: var(--neon-green-shadow);
        }

        .sidebar a {
            display: flex;
            align-items: center;
            color: var(--text-color);
            padding: 12px 15px;
            margin: 5px 10px;
            border-radius: 8px;
            text-decoration: none;
            transition: var(--transition);
            font-weight: 500;
            font-size: 0.9rem;
        }

        .sidebar a i {
            margin-right: 10px;
            width: 20px;
            text-align: center;
            font-size: 1rem;
        }

        .sidebar a:hover {
            background-color: rgba(57, 255, 20, 0.1);
            color: var(--neon-green);
        }
        
        .sidebar a.active {
            background-color: var(--neon-green);
            color: var(--dark-bg);
            transform: translateX(5px);
            text-shadow: none;
        }

        .sidebar .badge {
            margin-left: auto;
            background-color: var(--warning-color);
            color: var(--dark-bg);
            font-size: 0.7rem;
        }

        /* === ÁREA DE CONTEÚDO PRINCIPAL === */
        .content {
            padding: 15px;
            transition: var(--transition);
            width: 100%;
        }

        .content.active {
            transform: translateX(80%);
            width: 100%;
        }

        /* === BOTÃO DE TOGGLE DA SIDEBAR === */
        .toggle-btn {
            position: fixed;
            top: 15px;
            left: 15px;
            z-index: 1001;
            background-color: var(--neon-green);
            border: none;
            width: 40px;
            height: 40px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--dark-bg);
            box-shadow: 0 0 5px #39FF14, 0 0 10px #39FF14;
            transition: var(--transition);
        }

        .toggle-btn:hover {
            transform: scale(1.1);
            box-shadow: 0 0 8px #39FF14, 0 0 16px #39FF14;
        }
        
        /* === BACKDROP PARA SIDEBAR (MOBILE) === */
        .sidebar-backdrop {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0, 0, 0, 0.5);
            z-index: 999;
            display: none;
        }

        .sidebar-backdrop.active {
            display: block;
        }

        /* === CABEÇALHO DA PÁGINA === */
        .header {
            background: var(--card-bg);
            color: var(--text-color);
            padding: 15px;
            border-radius: 10px;
            margin-bottom: 20px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.3);
            border-left: 4px solid var(--neon-green);
        }

        .header h1 {
            margin: 0;
            font-size: 1.5rem;
            font-weight: 700;
            color: var(--neon-green);
            text-shadow: 0 0 5px rgba(57, 255, 20, 0.5);
        }

        .header p {
            margin: 5px 0 0;
            font-size: 0.8rem;
            opacity: 0.9;
            color: var(--text-color);
        }
        
        /* === CARDS PRINCIPAIS === */
        .card {
            background-color: var(--card-bg);
            color: var(--text-color);
            border-radius: 10px;
            border: 1px solid rgba(255,255,255,0.1);
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.3);
        }

        .card-title {
            color: var(--neon-green);
            text-shadow: 0 0 3px rgba(57, 255, 20, 0.5);
            font-weight: 600;
            margin-bottom: 20px;
        }

        /* === ESTILOS DE FORMULÁRIO === */
        .form-label {
            color: var(--text-color);
            font-weight: 500;
            margin-bottom: 8px;
        }

        .form-control, .form-select, .form-check-input {
            background-color: #2a2a2a;
            color: var(--text-color);
            border: 1px solid rgba(57, 255, 20, 0.5);
            border-radius: 8px;
            padding: 10px;
            transition: var(--transition);
        }

        .form-control:focus, .form-select:focus, .form-check-input:focus {
            border-color: var(--neon-green);
            box-shadow: 0 0 0 0.25rem rgba(57, 255, 20, 0.25);
            background-color: #2a2a2a;
            color: var(--text-color);
        }

        .form-control::placeholder {
            color: var(--text-muted-light);
            opacity: 0.8;
        }
        
        .form-select {
            background-image: url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 16 16'%3e%3cpath fill='none' stroke='%2339FF14' stroke-linecap='round' stroke-linejoin='round' stroke-width='2' d='m2 5 6 6 6-6'/%3e%3c/svg%3e");
            background-repeat: no-repeat;
            background-position: right 0.75rem center;
            background-size: 16px 12px;
        }

        /* === CHECKBOX CUSTOMIZADO === */
        .form-check-input[type="checkbox"] {
            width: 1.2em;
            height: 1.2em;
            cursor: pointer;
            appearance: none;
            -webkit-appearance: none;
            position: relative;
        }

        .form-check-input[type="checkbox"]:checked {
            background-color: var(--neon-green);
            border-color: var(--neon-green);
        }
        
        .form-check-input[type="checkbox"]:checked::after {
            content: "\f00c";
            font-family: "Font Awesome 5 Free";
            font-weight: 900;
            color: var(--dark-bg);
            font-size: 0.8em;
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
        }

        /* === TEXTOS DE AJUDA DOS FORMULÁRIOS === */
        .form-text {
            color: var(--text-muted-light) !important;
            font-size: 0.8rem;
            font-weight: 400;
        }

        .form-text small {
            color: var(--text-muted-light) !important;
        }

        .form-check-label {
            color: var(--text-color);
            font-weight: 500;
        }
        
        /* === ALERTAS DE SISTEMA === */
        .alert-success {
            background-color: rgba(102, 187, 106, 0.2);
            border-color: var(--success-color);
            color: var(--success-color);
            border-radius: 8px;
        }
        
        .alert-danger {
            background-color: rgba(255, 107, 107, 0.2);
            border-color: var(--danger-color);
            color: var(--danger-color);
            border-radius: 8px;
        }

        /* === ESTILOS DE BOTÕES === */
        .btn-primary {
            background-color: var(--neon-green);
            border-color: var(--neon-green);
            color: var(--dark-bg);
            font-weight: bold;
            box-shadow: var(--neon-green-shadow);
            transition: transform 0.2s ease, box-shadow 0.2s ease;
        }
        .btn-primary:hover {
            background-color: #2ec910;
            border-color: #2ec910;
            transform: translateY(-2px);
            box-shadow: 0 0 8px #39FF14, 0 0 16px #39FF14;
        }

        .btn-secondary {
            background-color: #2a2a2a;
            border-color: #444;
            color: var(--text-color);
            font-weight: bold;
            transition: var(--transition);
        }
        .btn-secondary:hover {
            background-color: #444;
            color: white;
            border-color: #555;
        }
        
        .btn-success {
            background-color: var(--success-color);
            border-color: var(--success-color);
            color: white;
            font-weight: bold;
            transition: var(--transition);
        }
        
        .btn-info {
            background-color: var(--info-color);
            border-color: var(--info-color);
            color: white;
            font-weight: 500;
        }
        .btn-info:hover {
            background-color: #1976d2;
            border-color: #1976d2;
        }
        
        .btn-danger {
            background-color: var(--danger-color);
            border-color: var(--danger-color);
            color: white;
            font-weight: 500;
        }
        .btn-danger:hover {
            background-color: #f44336;
            border-color: #f44336;
        }

        /* === ESTILOS DE TABELA === */
        .table-responsive {
            background: var(--card-bg);
            border-radius: 10px;
            overflow-x: auto;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.3);
        }

        .table {
            --bs-table-bg: var(--card-bg);
            --bs-table-color: var(--text-color);
            --bs-table-hover-bg: #282828;
            font-size: 0.8rem;
            margin-bottom: 0;
        }
        
        .table-striped > tbody > tr:nth-of-type(odd) > * {
            background-color: #1a1a1a;
        }

        .table th {
            color: var(--neon-green);
            border-bottom-color: var(--neon-green);
            font-weight: 600;
            padding: 12px 10px;
        }

        .table td {
            color: var(--text-color);
            padding: 12px 10px;
            vertical-align: middle;
        }

        .table-hover tbody tr:hover {
            background-color: #282828;
        }

        /* === BADGES CUSTOMIZADOS === */
        .badge {
            font-size: 0.75em;
            padding: 0.35em 0.65em;
            font-weight: bold;
        }
        .badge.bg-success { 
            background-color: var(--success-color) !important; 
            color: white !important; 
            text-shadow: none; 
        }
        .badge.bg-warning { 
            background-color: var(--warning-color) !important; 
            color: var(--dark-bg) !important; 
        }
        .badge.bg-info { 
            background-color: var(--info-color) !important; 
            color: white !important; 
        }
        .badge.bg-secondary { 
            background-color: var(--secondary-color) !important; 
            color: white !important; 
        }
        .badge.bg-primary { 
            background-color: var(--primary-color) !important; 
            color: white !important; 
        }

        /* === OVERRIDE BOOTSTRAP TEXT-MUTED === */
        /* Força cor clara para todos os elementos com text-muted */
        .text-muted {
            color: var(--text-muted-light) !important;
            font-weight: 400;
        }

        /* === ESTADO VAZIO === */
        .text-center.text-muted {
            color: var(--text-muted-light) !important;
            font-style: italic;
            padding: 30px;
        }

        /* === BOTÕES DE AÇÃO NA TABELA === */
        .btn-sm {
            padding: 0.25rem 0.5rem;
            font-size: 0.75rem;
            border-radius: 4px;
        }

        /* === RESPONSIVIDADE - MEDIA QUERIES === */
        @media (min-width: 768px) {
            .sidebar {
                width: 250px;
                left: 0;
            }
            .content {
                margin-left: 250px;
            }
            .toggle-btn {
                display: none;
            }
            .header {
                padding: 20px;
            }
            .header h1 {
                font-size: 1.8rem;
            }
            .header p {
                font-size: 0.9rem;
            }
            .card-body {
                padding: 2rem;
            }
        }

        /* === TEXTAREA ESPECÍFICO === */
        textarea.form-control {
            resize: vertical;
            min-height: 120px;
        }

        /* === MELHORIAS DE ACESSIBILIDADE === */
        .btn:focus {
            outline: 2px solid var(--neon-green);
            outline-offset: 2px;
        }

        .form-control:focus, .form-select:focus {
            outline: none;
        }
    </style>
</head>

<body>
    <!-- === BOTÃO DE TOGGLE DA SIDEBAR (MOBILE) === -->
    <button class="btn btn-primary toggle-btn" id="toggleSidebar">
        <i class="fas fa-bars"></i>
    </button>

    <div class="sidebar-backdrop" id="sidebarBackdrop"></div>
    
    <!-- === SIDEBAR DE NAVEGAÇÃO === --><div class="sidebar" id="sidebar">
    <h4 class="text-center mb-4">Painel Administrativo</h4>
    <a href="user_list.php"><i class="fas fa-users"></i> Usuários</a>
    <a href="transaction_list.php"><i class="fas fa-exchange-alt"></i> Transações</a>
    <a href="products_admin.php"><i class="fas fa-box"></i> Produtos</a>
    <a href="documents_list.php"><i class="fas fa-file-alt"></i> Documentos <?php if (isset($totalPendingDocs) && $totalPendingDocs > 0): ?> <span class="badge bg-warning text-dark"><?php echo $totalPendingDocs; ?></span> <?php endif; ?></a>
    <a href="approved_documents.php"><i class="fas fa-check-double"></i> Documentos Aprovados</a>
    <a href="kyc.php"><i class="fas fa-id-card"></i> Sistema KYC</a>
    <a href="config_edit.php"><i class="fas fa-cogs"></i> Configurações</a>
    <a href="Webhooks.php"><i class="fas fa-link"></i> Webhooks</a>
    <a href="send_notification_admin.php" class="active"><i class="fas fa-bell"></i> Enviar Notificações</a>
    <a href="send_email_admin.php"><i class="fas fa-envelope"></i> Enviar E-mails</a>
    <a href="user_taxa.php"><i class="fas fa-percent"></i> Taxas de Usuários</a>
    <a href="env_settings.php"><i class="fas fa-file-invoice"></i> Configurações de Ambiente</a>
    <a href="../" class="text-danger"><i class="fas fa-sign-out-alt"></i> Voltar</a>
</div>

    <!-- === CONTEÚDO PRINCIPAL === -->
    <div class="content" id="content">
        <!-- === CABEÇALHO DA PÁGINA === -->
        <div class="header">
            <h1>Gerenciar Notificações</h1>
            <p>Envie e administre mensagens para usuários específicos ou para todos os usuários do sistema.</p>
        </div>

        <!-- === EXIBIÇÃO DE MENSAGENS DE FEEDBACK === -->
        <?php if ($success): ?>
            <div class="alert alert-success alert-dismissible fade show" role="alert">
                <i class="fas fa-check-circle me-2"></i><?php echo $success; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                <i class="fas fa-exclamation-triangle me-2"></i><?php echo $error; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>

        <!-- === FORMULÁRIO PRINCIPAL DE NOTIFICAÇÃO === -->
        <div class="card shadow-sm mb-4">
            <div class="card-body">
                <h5 class="card-title mb-4">
                    <i class="fas fa-bell me-2"></i>
                    <?php echo $editNotification ? 'Editar Notificação (ID: ' . $editNotification['id'] . ')' : 'Nova Notificação'; ?>
                </h5>
                <form action="" method="POST" enctype="multipart/form-data">
                    <?php if ($editNotification): ?>
                        <input type="hidden" name="notification_id" value="<?php echo $editNotification['id']; ?>">
                        <input type="hidden" name="current_image_path" value="<?php echo htmlspecialchars($editNotification['image_path'] ?? ''); ?>">
                    <?php endif; ?>

                    <!-- === CAMPO DE PESQUISA DE USUÁRIO === -->
                    <div class="mb-3">
                        <label for="searchRecipient" class="form-label">Pesquisar Usuário:</label>
                        <input type="text" class="form-control" id="searchRecipient" placeholder="Digite o nome de usuário ou ID para pesquisar...">
                        <small class="form-text">Use este campo para filtrar usuários na lista abaixo.</small>
                    </div>

                    <!-- === SELEÇÃO DE DESTINATÁRIO === -->
                    <div class="mb-3">
                        <label for="recipient" class="form-label">Destinatário:</label>
                        <select class="form-select" id="recipient" name="recipient" required>
                            <option value="">Selecione um destinatário</option>
                            <option value="all" <?php echo ($recipient === 'all' || ($editNotification && $editNotification['user_id'] === null)) ? 'selected' : ''; ?>>🌐 Todos os Usuários</option>
                            <?php foreach ($allUsers as $user) : ?>
                                <option value="<?php echo $user['id']; ?>" <?php echo ($recipient == $user['id'] || ($editNotification && $editNotification['user_id'] == $user['id'])) ? 'selected' : ''; ?>>
                                    👤 <?php echo htmlspecialchars($user['username']); ?> (ID: <?php echo $user['id']; ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <small class="form-text">Escolha um usuário específico ou envie para todos.</small>
                    </div>
                    
                    <!-- === CAMPO DE MENSAGEM === -->
                    <div class="mb-3">
                        <label for="message" class="form-label">Mensagem:</label>
                        <textarea class="form-control" id="message" name="message" rows="5" required placeholder="Digite sua mensagem aqui..."><?php echo htmlspecialchars($message); ?></textarea>
                        <small class="form-text">Conteúdo da notificação que será exibida para o usuário.</small>
                    </div>
                    
                    <!-- === CAMPO DE UPLOAD DE IMAGEM === -->
                    <div class="mb-3">
                        <label for="image" class="form-label">Imagem (opcional):</label>
                        <input class="form-control" type="file" id="image" name="image" accept="image/*">
                        <small class="form-text">Arquivo de imagem opcional para acompanhar a notificação (JPG, PNG, GIF).</small>
                        
                        <?php if ($imagePath && ($editNotification || $imagePath)): // Mostrar pré-visualização se houver uma imagem salva ou temporária ?>
                            <div class="mt-2">
                                <small class="form-text">
                                    Imagem atual: <a href="../<?php echo htmlspecialchars($imagePath); ?>" target="_blank" class="text-info"><?php echo basename($imagePath); ?></a>
                                </small><br>
                                <img src="../<?php echo htmlspecialchars($imagePath); ?>" alt="Pré-visualização" style="max-width: 150px; height: auto; margin-top: 10px; border-radius: 5px; border: 1px solid #444;">
                            </div>
                        <?php endif; ?>
                    </div>

                    <?php if ($editNotification): ?>
                        <!-- === CAMPOS ESPECÍFICOS DE EDIÇÃO === -->
                        <div class="mb-3">
                            <label for="status" class="form-label">Status:</label>
                            <select class="form-select" id="status" name="status">
                                <option value="sent" <?php echo ($editNotification['status'] === 'sent') ? 'selected' : ''; ?>>Enviada</option>
                                <option value="draft" <?php echo ($editNotification['status'] === 'draft') ? 'selected' : ''; ?>>Rascunho</option>
                                <option value="archived" <?php echo ($editNotification['status'] === 'archived') ? 'selected' : ''; ?>>Arquivada</option>
                            </select>
                            <small class="form-text">Status atual da notificação no sistema.</small>
                        </div>
                        
                        <?php if ($editNotification['user_id'] !== null): // Apenas se for uma notificação para um usuário específico ?>
                            <div class="form-check mb-3">
                                <input class="form-check-input" type="checkbox" id="mark_as_read_admin" name="mark_as_read_admin" value="1"
                                    <?php
                                    // Verifica se existe uma entrada em user_notification_reads para esta notificação e usuário
                                    $stmtCheckRead = $pdo->prepare("SELECT COUNT(*) FROM user_notification_reads WHERE user_id = :user_id AND notification_id = :notification_id");
                                    $stmtCheckRead->execute([':user_id' => $editNotification['user_id'], ':notification_id' => $editNotification['id']]);
                                    if ($stmtCheckRead->fetchColumn() > 0) {
                                        echo 'checked';
                                    }
                                    ?>
                                >
                                <label class="form-check-label" for="mark_as_read_admin">
                                    Marcar esta notificação como lida para este usuário
                                </label>
                                <small class="form-text d-block">Essa opção é para controle administrativo. Ao marcar, a notificação será registrada como lida para o usuário selecionado. Ao desmarcar, o status de lida será removido.</small>
                            </div>
                        <?php else: ?>
                            <small class="form-text mb-3 d-block">Notificações para 'Todos os Usuários' não podem ser marcadas como lidas manualmente por aqui, o status de leitura é rastreado individualmente por cada usuário.</small>
                        <?php endif; ?>

                        <!-- === BOTÃO DE ATUALIZAÇÃO === -->
                        <button type="submit" name="form_action" value="update" class="btn btn-success w-100 mb-2">
                            <i class="fas fa-edit me-2"></i> Atualizar Notificação
                        </button>
                    <?php else: ?>
                        <!-- === BOTÕES DE NOVA NOTIFICAÇÃO === -->
                        <button type="submit" name="form_action" value="send" class="btn btn-primary w-100 mb-2">
                            <i class="fas fa-paper-plane me-2"></i> Enviar Notificação
                        </button>
                        <button type="submit" name="form_action" value="save_draft" class="btn btn-secondary w-100">
                            <i class="fas fa-save me-2"></i> Salvar como Rascunho
                        </button>
                    <?php endif; ?>
                </form>
            </div>
        </div>

        <hr class="my-5">

        <!-- === HISTÓRICO DE NOTIFICAÇÕES === -->
        <div class="card shadow-sm">
            <div class="card-body">
                <h5 class="card-title mb-4">
                    <i class="fas fa-history me-2"></i>Notificações Salvas/Enviadas
                </h5>
                <?php if (empty($notifications)): ?>
                    <div class="text-center text-muted">
                        <i class="fas fa-inbox fa-2x mb-2"></i><br>
                        Nenhuma notificação encontrada.
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover table-striped">
                            <thead>
                                <tr>
                                    <th><i class="fas fa-hashtag me-1"></i>ID</th>
                                    <th><i class="fas fa-user me-1"></i>Destinatário</th>
                                    <th><i class="fas fa-comment me-1"></i>Mensagem</th>
                                    <th><i class="fas fa-image me-1"></i>Imagem</th>
                                    <th><i class="fas fa-flag me-1"></i>Status</th>
                                    <th><i class="fas fa-eye me-1"></i>Leituras</th>
                                    <th><i class="fas fa-clock me-1"></i>Última Leitura</th>
                                    <th><i class="fas fa-calendar me-1"></i>Criação</th>
                                    <th><i class="fas fa-cogs me-1"></i>Ações</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($notifications as $notif): ?>
                                    <tr>
                                        <td><?php echo $notif['id']; ?></td>
                                        <td>
                                            <strong><?php echo ($notif['user_id'] === null) ? 'Todos' : htmlspecialchars($notif['username']); ?></strong>
                                        </td>
                                        <td><?php echo htmlspecialchars(mb_strimwidth($notif['message'], 0, 50, "...")); ?></td>
                                        <td>
                                            <?php if ($notif['image_path']): ?>
                                                <a href="../<?php echo htmlspecialchars($notif['image_path']); ?>" target="_blank">
                                                    <img src="../<?php echo htmlspecialchars($notif['image_path']); ?>" alt="Imagem" style="width: 50px; height: auto; border-radius: 3px;">
                                                </a>
                                            <?php else: ?>
                                                <span class="text-muted">N/A</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <span class="badge 
                                                <?php
                                                if ($notif['status'] === 'sent') echo 'bg-success';
                                                elseif ($notif['status'] === 'draft') echo 'bg-info';
                                                elseif ($notif['status'] === 'archived') echo 'bg-secondary';
                                                else echo 'bg-primary'; // Fallback
                                                ?>
                                            "><?php echo ucfirst($notif['status']); ?></span>
                                        </td>
                                        <td>
                                            <?php if ($notif['status'] === 'sent'): ?>
                                                <?php
                                                if ($notif['user_id'] === null) { // Notificação para todos
                                                    $readRatio = 0;
                                                    if ($notif['total_users'] > 0) {
                                                        $readRatio = round(($notif['read_count'] / $notif['total_users']) * 100);
                                                    }
                                                    echo "<span class='badge bg-primary'>{$notif['read_count']} de {$notif['total_users']} ({$readRatio}%)</span>";
                                                } else { // Notificação para um usuário específico
                                                    if ($notif['read_count'] > 0) {
                                                        echo "<span class='badge bg-success'><i class='fas fa-check-circle'></i> Lida</span>";
                                                    } else {
                                                        echo "<span class='badge bg-warning'><i class='fas fa-hourglass-half'></i> Não Lida</span>";
                                                    }
                                                }
                                                ?>
                                            <?php else: ?>
                                                <span class="text-muted">N/A</span>
                                            <?php endif; ?>
                                        </td>
                                        <td><?php echo $notif['last_read_at'] ? date('d/m/Y H:i', strtotime($notif['last_read_at'])) : '<span class="text-muted">N/A</span>'; ?></td>
                                        <td><?php echo date('d/m/Y H:i', strtotime($notif['created_at'])); ?></td>
                                        <td>
                                            <a href="?action=edit&id=<?php echo $notif['id']; ?>" class="btn btn-sm btn-info me-1" title="Editar Notificação">
                                                <i class="fas fa-edit"></i>
                                            </a>
                                            <a href="?action=delete&id=<?php echo $notif['id']; ?>" 
                                               class="btn btn-sm btn-danger" 
                                               title="Apagar Notificação" 
                                               onclick="return confirm('Tem certeza que deseja apagar esta notificação? Esta ação é irreversível.');">
                                                <i class="fas fa-trash-alt"></i>
                                            </a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- === SCRIPTS JAVASCRIPT === -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // === CONTROLES DE SIDEBAR RESPONSIVA ===
        const toggleSidebarBtn = document.getElementById('toggleSidebar');
        const sidebar = document.getElementById('sidebar');
        const sidebarBackdrop = document.getElementById('sidebarBackdrop');

        // Toggle da sidebar em dispositivos móveis
        toggleSidebarBtn.addEventListener('click', () => {
            sidebar.classList.toggle('active');
            sidebarBackdrop.classList.toggle('active');
        });

        // Fecha sidebar ao clicar no backdrop
        sidebarBackdrop.addEventListener('click', () => {
            sidebar.classList.remove('active');
            sidebarBackdrop.classList.remove('active');
        });
        
        // Fecha sidebar ao clicar em links (apenas em mobile)
        document.querySelectorAll('.sidebar a').forEach(link => {
            link.addEventListener('click', function() {
                if (window.innerWidth <= 767) {
                    document.getElementById('sidebar').classList.remove('active');
                    document.getElementById('sidebarBackdrop').classList.remove('active');
                }
            });
        });

        // === FUNCIONALIDADE DE PESQUISA DE USUÁRIOS ===
        const searchInput = document.getElementById('searchRecipient');
        const recipientSelect = document.getElementById('recipient');
        const allRecipientOptions = Array.from(recipientSelect.options);

        // Filtra usuários conforme digitação
        searchInput.addEventListener('keyup', function() {
            const searchTerm = this.value.toLowerCase();
            recipientSelect.innerHTML = '';

            // Mantém sempre visíveis as duas primeiras opções (padrão)
            const alwaysVisibleOptions = [allRecipientOptions[0], allRecipientOptions[1]];
            alwaysVisibleOptions.forEach(option => {
                recipientSelect.appendChild(option);
            });

            // Filtra e adiciona usuários que correspondem à pesquisa
            allRecipientOptions.slice(2).forEach(option => {
                const optionText = option.textContent.toLowerCase();
                if (optionText.includes(searchTerm)) {
                    recipientSelect.appendChild(option);
                }
            });

            // Mantém seleção se ainda existir após filtro
            if (recipientSelect.options.length > 0 && recipientSelect.value === "") {
                recipientSelect.selectedIndex = 0;
            }
        });
        
        // === CONFIRMAÇÃO DE EXCLUSÃO ===
        document.querySelectorAll('a.btn-danger').forEach(link => {
            link.addEventListener('click', function(event) {
                const confirmation = confirm('Tem certeza que deseja apagar esta notificação? Esta ação é irreversível.');
                if (!confirmation) {
                    event.preventDefault(); // Impede o redirecionamento se o usuário cancelar
                }
            });
        });
    </script>
</body>

</html>