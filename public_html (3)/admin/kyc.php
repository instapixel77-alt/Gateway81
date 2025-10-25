<?php
session_start();
date_default_timezone_set('America/Sao_Paulo');

if (!isset($_SESSION['user_id'])) {
    header('Location: ../login');
    exit;
}

use Dotenv\Dotenv;
require __DIR__ . '/../vendor/autoload.php';
$dotenv = Dotenv::createImmutable(__DIR__ . '/../');
$dotenv->load();

try {
    $dsn = "mysql:host={$_ENV['DB_HOST']};dbname={$_ENV['DB_NAME']};charset=utf8";
    $pdo = new PDO($dsn, $_ENV['DB_USER'], $_ENV['DB_PASS']);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec("SET time_zone = '-03:00'");
} catch (PDOException $e) {
    die("Erro ao conectar ao banco de dados: " . $e->getMessage());
}

$user_id = $_SESSION['user_id'];
$query = "SELECT role FROM users WHERE id = :user_id";
$stmt = $pdo->prepare($query);
$stmt->execute([':user_id' => $user_id]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$user || $user['role'] !== 'ADMIN') {
    header('Location: ../login');
    exit;
}

if (!isset($_SESSION['2fa_verified']) || $_SESSION['2fa_verified'] !== true) {
    $_SESSION['redirect_after_2fa'] = $_SERVER['REQUEST_URI'];
    header('Location: 2fa_verification.php');
    exit;
}

// Criar tabela se não existir
try {
    $createTable = "
    CREATE TABLE IF NOT EXISTS kyc_verifications (
        id INT PRIMARY KEY AUTO_INCREMENT,
        token VARCHAR(255) UNIQUE NOT NULL,
        name VARCHAR(255) NOT NULL,
        document_type ENUM('rg', 'cnh') NOT NULL,
        document_number VARCHAR(50) NOT NULL,
        status ENUM('pending', 'completed', 'expired', 'approved', 'rejected') DEFAULT 'pending',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        expires_at TIMESTAMP NULL,
        completed_at TIMESTAMP NULL,
        admin_notes TEXT NULL,
        document_front_path VARCHAR(500) NULL,
        document_back_path VARCHAR(500) NULL,
        selfie_path VARCHAR(500) NULL,
        ip_address VARCHAR(45) NULL,
        user_agent TEXT NULL
    )";
    $pdo->exec($createTable);
    
    $kycDir = $_SERVER['DOCUMENT_ROOT'] . '/kyc_documents';
    if (!is_dir($kycDir)) {
        mkdir($kycDir, 0755, true);
    }
} catch (PDOException $e) {
    // Ignore if table exists
}

$message_type = '';
$message_content = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['create_verification'])) {
        $name = trim($_POST['name']);
        $document_type = $_POST['document_type'];
        $document_number = trim($_POST['document_number']);
        
        if (empty($name) || empty($document_number) || empty($document_type)) {
            $message_type = 'danger';
            $message_content = 'Todos os campos são obrigatórios.';
        } else {
            $token = bin2hex(random_bytes(32));
            $expires_at = date('Y-m-d H:i:s', strtotime('+24 hours'));
            
            try {
                $stmt = $pdo->prepare("
                    INSERT INTO kyc_verifications (token, name, document_type, document_number, expires_at) 
                    VALUES (:token, :name, :document_type, :document_number, :expires_at)
                ");
                $stmt->execute([
                    ':token' => $token,
                    ':name' => $name,
                    ':document_type' => $document_type,
                    ':document_number' => $document_number,
                    ':expires_at' => $expires_at
                ]);
                
                $verification_id = $pdo->lastInsertId();
                $protocol = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') ? 'https' : 'http';
                $host = $_SERVER['HTTP_HOST'];
                $verification_link = $protocol . '://' . $host . '/kyc_verify.php?token=' . $token;
                
                $message_type = 'success';
                $message_content = "Verificação KYC criada com sucesso! ID: #{$verification_id}";
                $_SESSION['verification_link'] = $verification_link;
                
            } catch (PDOException $e) {
                $message_type = 'danger';
                $message_content = 'Erro ao criar verificação: ' . $e->getMessage();
            }
        }
    } elseif (isset($_POST['approve_verification'])) {
        $verification_id = $_POST['verification_id'];
        $admin_notes = trim($_POST['admin_notes']);
        
        try {
            $stmt = $pdo->prepare("UPDATE kyc_verifications SET status = 'approved', admin_notes = :admin_notes WHERE id = :id");
            $stmt->execute([':admin_notes' => $admin_notes, ':id' => $verification_id]);
            
            $message_type = 'success';
            $message_content = 'Verificação aprovada com sucesso!';
        } catch (PDOException $e) {
            $message_type = 'danger';
            $message_content = 'Erro ao aprovar verificação: ' . $e->getMessage();
        }
    } elseif (isset($_POST['reject_verification'])) {
        $verification_id = $_POST['verification_id'];
        $admin_notes = trim($_POST['admin_notes']);
        
        try {
            $stmt = $pdo->prepare("UPDATE kyc_verifications SET status = 'rejected', admin_notes = :admin_notes WHERE id = :id");
            $stmt->execute([':admin_notes' => $admin_notes, ':id' => $verification_id]);
            
            $message_type = 'success';
            $message_content = 'Verificação rejeitada com sucesso!';
        } catch (PDOException $e) {
            $message_type = 'danger';
            $message_content = 'Erro ao rejeitar verificação: ' . $e->getMessage();
        }
    } elseif (isset($_POST['delete_verification'])) { // <-- NOVO: Handle DELETE
        $verification_id = $_POST['verification_id'];
        
        try {
            // 1. Obter os caminhos dos arquivos para remoção
            $stmt = $pdo->prepare("SELECT document_front_path, document_back_path, selfie_path FROM kyc_verifications WHERE id = :id");
            $stmt->execute([':id' => $verification_id]);
            $doc_paths = $stmt->fetch(PDO::FETCH_ASSOC);

            // 2. Remover arquivos do servidor
            if ($doc_paths) {
                $kycDir = $_SERVER['DOCUMENT_ROOT'];
                foreach (['document_front_path', 'document_back_path', 'selfie_path'] as $path_key) {
                    if (!empty($doc_paths[$path_key])) {
                        $full_path = $kycDir . $doc_paths[$path_key];
                        // Certificar-se que o arquivo existe antes de tentar apagar
                        if (file_exists($full_path) && is_file($full_path)) {
                            unlink($full_path);
                        }
                    }
                }
            }
            
            // 3. Remover registro do banco de dados
            $stmt = $pdo->prepare("DELETE FROM kyc_verifications WHERE id = :id");
            $stmt->execute([':id' => $verification_id]);
            
            $message_type = 'success';
            $message_content = "Verificação #{$verification_id} removida, juntamente com os documentos associados!";
        } catch (PDOException $e) {
            $message_type = 'danger';
            $message_content = 'Erro ao remover verificação: ' . $e->getMessage();
        }
    }

    $_SESSION['message_type'] = $message_type;
    $_SESSION['message_content'] = $message_content;
    header('Location: ' . $_SERVER['REQUEST_URI']);
    exit;
}

// Atualizar status de verificação expirada
$pdo->exec("UPDATE kyc_verifications SET status = 'expired' WHERE expires_at < NOW() AND status = 'pending'");
$verifications = $pdo->query("SELECT * FROM kyc_verifications ORDER BY created_at DESC")->fetchAll(PDO::FETCH_ASSOC);

// Contar totais para badges
$totalPendingDocuments = $pdo->query("SELECT COUNT(*) FROM users_documents WHERE approved = 0")->fetchColumn();
$totalKycPending = $pdo->query("SELECT COUNT(*) FROM kyc_verifications WHERE status = 'completed'")->fetchColumn();

if (isset($_SESSION['message_type']) && isset($_SESSION['message_content'])) {
    $message_type = $_SESSION['message_type'];
    $message_content = $_SESSION['message_content'];
    unset($_SESSION['message_type']);
    unset($_SESSION['message_content']);
}
?>

<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Sistema KYC - Verificação de Identidade</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --neon-green: #39FF14;
            --neon-green-shadow: 0 0 5px rgba(57, 255, 20, 0.5), 0 0 10px rgba(57, 255, 20, 0.3), 0 0 15px rgba(57, 255, 20, 0.2);
            --dark-bg: #121212;
            --card-bg: #1e1e1e;
            --text-color: #e0e0e0;
            --danger-color: #ff4757;
            --warning-color: #ffa502;
            --info-color: #3742fa;
            --success-color: #2ed573;
            --transition: all 0.3s ease;
        }

        body {
            font-family: 'Poppins', sans-serif;
            background-color: var(--dark-bg);
            color: var(--text-color);
            margin: 0;
            padding: 0;
            overflow-x: hidden;
            line-height: 1.6;
        }

        /* Sidebar Styles */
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
            background-color: var(--danger-color);
            font-size: 0.7rem;
            color: white;
        }

        .sidebar .badge-info {
            background-color: #17a2b8;
        }

        /* Content Styles */
        .content {
            padding: 15px;
            transition: var(--transition);
            width: 100%;
        }

        .content.active {
            transform: translateX(80%);
            width: 100%;
        }

        /* Toggle Button */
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

        /* Backdrop for sidebar */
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

        /* Header Styles */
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
        }

        /* Card Styles */
        .card {
            background: var(--card-bg);
            border-radius: 10px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.3);
            border-left: 4px solid var(--neon-green);
            margin-bottom: 20px;
        }

        .card-header {
            background-color: rgba(57, 255, 20, 0.1);
            border-bottom: 1px solid rgba(57, 255, 20, 0.3);
            color: var(--neon-green);
            font-weight: 600;
            padding: 15px;
            border-radius: 10px 10px 0 0;
        }

        .card-body {
            padding: 20px;
        }

        /* Form Styles */
        .form-label {
            font-weight: 600;
            color: var(--text-color);
            margin-bottom: 8px;
        }

        .form-control, .form-select {
            background-color: var(--card-bg);
            color: var(--text-color);
            border: 1px solid rgba(57, 255, 20, 0.5);
            border-radius: 8px;
            padding: 10px;
            margin-bottom: 15px;
            transition: var(--transition);
            box-shadow: 0 0 3px rgba(57, 255, 20, 0.3);
        }
        
        .form-control:focus, .form-select:focus {
            border-color: var(--neon-green);
            box-shadow: 0 0 0 0.25rem rgba(57, 255, 20, 0.5);
            background-color: var(--card-bg);
            color: var(--text-color);
        }

        .form-control::placeholder {
            color: #a0a0a0;
            opacity: 0.8;
        }

        .form-select {
            background-image: url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 16 16'%3e%3cpath fill='none' stroke='%2339FF14' stroke-linecap='round' stroke-linejoin='round' stroke-width='2' d='m2 5 6 6 6-6'/%3e%3c/svg%3e");
        }

        /* Button Styles */
        .btn-neon {
            background-color: var(--neon-green);
            border-color: var(--neon-green);
            color: var(--dark-bg);
            font-weight: bold;
            box-shadow: var(--neon-green-shadow);
            transition: transform 0.2s ease, box-shadow 0.2s ease;
            padding: 10px 20px;
            border-radius: 8px;
        }

        .btn-neon:hover {
            background-color: #2ec910;
            border-color: #2ec910;
            transform: translateY(-2px);
            box-shadow: 0 0 8px #39FF14, 0 0 16px #39FF14;
            color: var(--dark-bg);
        }

        /* Status badges - CORES MAIS CLARAS */
        .status-pending { 
            background: rgba(255, 165, 2, 0.25);
            color: #ffb347;
            padding: 6px 12px;
            border-radius: 6px;
            font-size: 0.8rem;
            font-weight: 600;
            border: 1px solid rgba(255, 165, 2, 0.4);
        }
        .status-completed { 
            background: rgba(59, 130, 246, 0.25);
            color: #60a5fa;
            padding: 6px 12px;
            border-radius: 6px;
            font-size: 0.8rem;
            font-weight: 600;
            border: 1px solid rgba(59, 130, 246, 0.4);
        }
        .status-approved { 
            background: rgba(46, 213, 115, 0.25);
            color: #4ade80;
            padding: 6px 12px;
            border-radius: 6px;
            font-size: 0.8rem;
            font-weight: 600;
            border: 1px solid rgba(46, 213, 115, 0.4);
        }
        .status-rejected { 
            background: rgba(255, 71, 87, 0.25);
            color: #fb7185;
            padding: 6px 12px;
            border-radius: 6px;
            font-size: 0.8rem;
            font-weight: 600;
            border: 1px solid rgba(255, 71, 87, 0.4);
        }
        .status-expired { 
            background: rgba(156, 163, 175, 0.25);
            color: #d1d5db;
            padding: 6px 12px;
            border-radius: 6px;
            font-size: 0.8rem;
            font-weight: 600;
            border: 1px solid rgba(156, 163, 175, 0.4);
        }

        /* Table styles */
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
        }

        .table-striped > tbody > tr:nth-of-type(odd) > * {
            background-color: #1a1a1a;
        }

        .table th {
            color: var(--neon-green);
            border-bottom-color: var(--neon-green);
        }

        /* Alert Styles */
        .alert {
            border-radius: 8px;
            padding: 15px;
            margin-bottom: 20px;
        }
        
        .alert-success {
            background-color: rgba(57, 255, 20, 0.2);
            border: 1px solid var(--neon-green);
            color: var(--neon-green);
        }
        .alert-danger {
            background-color: rgba(255, 71, 87, 0.2);
            border: 1px solid var(--danger-color);
            color: var(--danger-color);
        }
        .alert-info {
            background-color: rgba(52, 152, 219, 0.2);
            border: 1px solid #3498db;
            color: #3498db;
        }

        /* Modal */
        .modal-content {
            background-color: var(--card-bg);
            color: var(--text-color);
            border: 1px solid var(--neon-green);
            box-shadow: 0 0 15px rgba(57, 255, 20, 0.5);
        }

        .modal-header {
            border-bottom-color: rgba(255, 255, 255, 0.1);
        }

        .modal-footer {
            border-top-color: rgba(255, 255, 255, 0.1);
        }

        .btn-close {
            filter: invert(1);
        }

        /* Copy button */
        .copy-btn {
            background-color: #3498db;
            color: white;
            border: none;
            padding: 8px 15px;
            border-radius: 5px;
            font-weight: bold;
        }

        .copy-btn:hover {
            background-color: #2980b9;
        }

        /* Document thumbnails */
        .documents-row {
            display: flex;
            gap: 3px;
            align-items: center;
        }
        .doc-thumb {
            width: 45px;
            height: 35px;
            border: 2px solid var(--neon-green);
            border-radius: 6px;
            cursor: pointer;
            object-fit: cover;
            transition: all 0.3s ease;
        }
        .doc-thumb:hover {
            border-color: #2ec910;
            transform: scale(1.2);
            box-shadow: 0 0 8px rgba(57, 255, 20, 0.6);
            z-index: 10;
            position: relative;
        }

        /* Confirmação modals */
        .confirm-modal .modal-content {
            border: 2px solid var(--warning-color);
            background: linear-gradient(135deg, var(--card-bg) 0%, #2a2a2a 100%);
        }

        .confirm-modal.reject-modal .modal-content {
            border: 2px solid var(--danger-color);
        }
        .confirm-modal.reject-modal .modal-header {
            background: rgba(255, 71, 87, 0.1);
            border-bottom: 1px solid var(--danger-color);
        }

        .confirm-modal.delete-modal .modal-content { /* NOVO: Modal de exclusão */
            border: 2px solid var(--danger-color);
        }
        .confirm-modal.delete-modal .modal-header {
            background: rgba(255, 71, 87, 0.1);
            border-bottom: 1px solid var(--danger-color);
        }

        .confirm-modal .modal-header {
            background: rgba(255, 165, 2, 0.1);
            border-bottom: 1px solid var(--warning-color);
        }

        .confirm-text {
            font-size: 1.1rem;
            color: var(--text-color);
            text-align: center;
            margin: 20px 0;
        }

        .confirm-icon {
            font-size: 3rem;
            color: var(--warning-color);
            text-align: center;
            margin-bottom: 15px;
        }

        .confirm-modal.reject-modal .confirm-icon {
            color: var(--danger-color);
        }

        .confirm-modal.delete-modal .confirm-icon {
            color: var(--danger-color);
        }

        /* Media Queries */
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
        }
    </style>
</head>

<body>
    <button class="btn btn-primary toggle-btn" id="toggleSidebar">
        <i class="fas fa-bars"></i>
    </button>

    <div class="sidebar-backdrop" id="sidebarBackdrop"></div><div class="sidebar" id="sidebar">
    <h4 class="text-center mb-4">Painel Administrativo</h4>
    <a href="user_list.php"><i class="fas fa-users"></i> Usuários</a>
    <a href="transaction_list.php"><i class="fas fa-exchange-alt"></i> Transações</a>
    <a href="products_admin.php"><i class="fas fa-box"></i> Produtos</a>
    <a href="documents_list.php"><i class="fas fa-file-alt"></i> Documentos <?php if ($totalPendingDocuments > 0): ?><span class="badge bg-danger text-white"><?php echo $totalPendingDocuments; ?></span><?php endif; ?></a>
    <a href="approved_documents.php"><i class="fas fa-check-double"></i> Documentos Aprovados</a>
    <a href="kyc.php" class="active"><i class="fas fa-id-card"></i> Sistema KYC <?php if ($totalKycPending > 0): ?><span class="badge badge-info text-dark"><?php echo $totalKycPending; ?></span><?php endif; ?></a>
    <a href="config_edit.php"><i class="fas fa-cogs"></i> Configurações</a>
    <a href="Webhooks.php"><i class="fas fa-link"></i> Webhooks</a>
    <a href="send_notification_admin.php"><i class="fas fa-bell"></i> Enviar Notificações</a>
    <a href="send_email_admin.php"><i class="fas fa-envelope"></i> Enviar E-mails</a>
    <a href="user_taxa.php"><i class="fas fa-percent"></i> Taxas de Usuários</a>
    <a href="env_settings.php"><i class="fas fa-file-invoice"></i> Configurações de Ambiente</a>
    <a href="../" class="text-danger"><i class="fas fa-sign-out-alt"></i> Voltar</a>
</div>

    <div class="content" id="content">
        <div class="header">
            <h1><i class="fas fa-id-card me-2"></i>Sistema KYC - Verificação de Identidade</h1>
            <p>Gerencie verificações KYC e documentos de identidade</p>
        </div>

        <?php if (!empty($message_type) && !empty($message_content)): ?>
            <div class="alert alert-<?php echo $message_type; ?> alert-dismissible fade show" role="alert">
                <i class="fas fa-info-circle me-2"></i>
                <?php echo htmlspecialchars($message_content); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <?php if (isset($_SESSION['verification_link'])): ?>
            <div class="alert alert-info alert-dismissible fade show" role="alert">
                <h5><i class="fas fa-link me-2"></i>Link de verificação criado!</h5>
                
                <div class="mb-3">
                    <strong>Link para compartilhar:</strong>
                    <div class="input-group mt-2">
                        <input type="text" class="form-control" value="<?php echo $_SESSION['verification_link']; ?>" id="linkToCopy" readonly>
                        <button class="copy-btn" onclick="copyLink()">
                            <i class="fas fa-copy me-1"></i>Copiar
                        </button>
                    </div>
                </div>
                
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
            <?php unset($_SESSION['verification_link']); ?>
        <?php endif; ?>

        <div class="card">
            <div class="card-header">
                <h5 class="mb-0"><i class="fas fa-plus me-2"></i>Nova Solicitação de Verificação KYC</h5>
            </div>
            <div class="card-body">
                <form method="POST">
                    <div class="row">
                        <div class="col-md-4 mb-3">
                            <label class="form-label">Nome Completo</label>
                            <input type="text" name="name" class="form-control" required 
                                   placeholder="Ex: João Silva Santos">
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label">Tipo de Documento</label>
                            <select name="document_type" class="form-select" required>
                                <option value="">Selecione o tipo...</option>
                                <option value="rg">RG (Registro Geral)</option>
                                <option value="cnh">CNH (Carteira de Motorista)</option>
                            </select>
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label">Número do Documento</label>
                            <input type="text" name="document_number" class="form-control" required
                                   placeholder="Ex: 12.345.678-9">
                        </div>
                    </div>
                    <button type="submit" name="create_verification" class="btn btn-neon">
                        <i class="fas fa-magic me-2"></i>Criar Solicitação e Gerar Link
                    </button>
                </form>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <h5 class="mb-0"><i class="fas fa-list me-2"></i>Verificações KYC Criadas</h5>
            </div>
            <div class="card-body">
                <?php if (empty($verifications)): ?>
                    <div class="text-center py-5">
                        <i class="fas fa-inbox fa-4x mb-3" style="color: #666;"></i>
                        <h4 style="color: #cccccc;">Nenhuma verificação cadastrada</h4>
                        <p style="color: #999;">Crie sua primeira solicitação de KYC usando o formulário acima.</p>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover">
                            <thead>
                                <tr>
                                    <th style="width: 60px;">ID</th>
                                    <th style="width: 250px;">Nome / Documentos</th>
                                    <th style="width: 140px;">Documento</th>
                                    <th style="width: 100px;">Status</th>
                                    <th style="width: 100px;">Criado</th>
                                    <th style="width: 120px;">Ações</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($verifications as $verification): ?>
                                    <tr>
                                        <td><strong>#<?php echo $verification['id']; ?></strong></td>
                                        <td>
                                            <div>
                                                <strong><?php echo htmlspecialchars($verification['name']); ?></strong>
                                            </div>
                                            
                                            <?php 
                                            // Contar documentos válidos existentes
                                            $validDocs = 0;
                                            // A URL deve ser relativa, o arquivo no servidor usa o caminho absoluto
                                            $selfie_path_relative = $verification['selfie_path'] ? str_replace($_SERVER['DOCUMENT_ROOT'], '', $verification['selfie_path']) : '';
                                            $document_front_path_relative = $verification['document_front_path'] ? str_replace($_SERVER['DOCUMENT_ROOT'], '', $verification['document_front_path']) : '';
                                            $document_back_path_relative = $verification['document_back_path'] ? str_replace($_SERVER['DOCUMENT_ROOT'], '', $verification['document_back_path']) : '';

                                            if ($verification['selfie_path'] && file_exists($verification['selfie_path'])) $validDocs++;
                                            if ($verification['document_front_path'] && file_exists($verification['document_front_path'])) $validDocs++;
                                            if ($verification['document_back_path'] && file_exists($verification['document_back_path'])) $validDocs++;
                                            
                                            // Se tem documentos válidos, verificar se precisa atualizar status
                                            if ($validDocs === 3 && $verification['status'] === 'pending') {
                                                // Atualizar status automaticamente no banco
                                                $updateStmt = $pdo->prepare("UPDATE kyc_verifications SET status = 'completed', completed_at = NOW() WHERE id = :id");
                                                $updateStmt->execute([':id' => $verification['id']]);
                                                $verification['status'] = 'completed'; // Atualizar localmente para esta exibição
                                            }
                                            ?>
                                            
                                            <?php if ($validDocs > 0): ?>
                                                <div class="documents-row mt-2">
                                                    <?php if (!empty($selfie_path_relative)): ?>
                                                        <img src="<?php echo $selfie_path_relative; ?>" 
                                                             class="doc-thumb" title="Selfie - Clique para ampliar"
                                                             onclick="showImage('<?php echo $selfie_path_relative; ?>', 'Selfie')">
                                                    <?php endif; ?>
                                                    
                                                    <?php if (!empty($document_front_path_relative)): ?>
                                                        <img src="<?php echo $document_front_path_relative; ?>" 
                                                             class="doc-thumb" title="Frente do Documento - Clique para ampliar"
                                                             onclick="showImage('<?php echo $document_front_path_relative; ?>', 'Frente do Documento')">
                                                    <?php endif; ?>
                                                    
                                                    <?php if (!empty($document_back_path_relative)): ?>
                                                        <img src="<?php echo $document_back_path_relative; ?>" 
                                                             class="doc-thumb" title="Verso do Documento - Clique para ampliar"
                                                             onclick="showImage('<?php echo $document_back_path_relative; ?>', 'Verso do Documento')">
                                                    <?php endif; ?>
                                                </div>
                                                
                                                <div class="mt-1">
                                                    <?php if ($validDocs < 3): ?>
                                                        <small style="color: #ffb347;">
                                                            <i class="fas fa-exclamation-triangle"></i>
                                                            <?php echo $validDocs; ?>/3 docs
                                                        </small>
                                                    <?php else: ?>
                                                        <small style="color: var(--neon-green);">
                                                            <i class="fas fa-check-circle"></i>
                                                            Completo
                                                        </small>
                                                    <?php endif; ?>
                                                </div>
                                            <?php else: ?>
                                                <div class="mt-2">
                                                    <small style="color: #d1d5db;">
                                                        <i class="fas fa-minus-circle"></i> Nenhum documento
                                                    </small>
                                                </div>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <strong><?php echo strtoupper($verification['document_type']); ?></strong><br>
                                            <small style="color: #cccccc;"><?php echo htmlspecialchars($verification['document_number']); ?></small>
                                        </td>
                                        <td>
                                            <span class="status-<?php echo $verification['status']; ?>">
                                                <?php 
                                                $statusText = [
                                                    'pending' => 'Pendente',
                                                    'completed' => 'Para Análise',
                                                    'approved' => 'Aprovado',
                                                    'rejected' => 'Rejeitado',
                                                    'expired' => 'Expirado'
                                                ];
                                                echo $statusText[$verification['status']];
                                                ?>
                                            </span>
                                        </td>
                                        <td>
                                            <strong><?php echo date('d/m/Y', strtotime($verification['created_at'])); ?></strong><br>
                                            <small style="color: #cccccc;"><?php echo date('H:i', strtotime($verification['created_at'])); ?></small>
                                        </td>
                                        <td>
                                            <div class="d-flex gap-1">
                                                <?php if ($verification['status'] == 'completed'): ?>
                                                    <button class="btn btn-success btn-sm" 
                                                            onclick="confirmApproval(<?php echo $verification['id']; ?>)"
                                                            title="Aprovar">
                                                        <i class="fas fa-check"></i>
                                                    </button>
                                                    <button class="btn btn-danger btn-sm" 
                                                            onclick="confirmRejection(<?php echo $verification['id']; ?>)"
                                                            title="Rejeitar">
                                                        <i class="fas fa-times"></i>
                                                    </button>
                                                <?php endif; ?>
                                                
                                                <?php 
                                                    // Botão de Excluir sempre visível (com confirmação)
                                                ?>
                                                <button class="btn btn-dark btn-sm" 
                                                        onclick="confirmDelete(<?php echo $verification['id']; ?>)"
                                                        title="Remover Permanentemente">
                                                    <i class="fas fa-trash"></i>
                                                </button>
                                            </div>
                                            <?php if ($verification['admin_notes']): ?>
                                                <small class="text-info mt-1 d-block" title="<?php echo htmlspecialchars($verification['admin_notes']); ?>">
                                                    <i class="fas fa-comment"></i> Obs.
                                                </small>
                                            <?php endif; ?>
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

    <div class="modal fade confirm-modal" id="confirmApprovalModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-exclamation-triangle me-2"></i>Confirmar Aprovação</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="confirm-icon">
                        <i class="fas fa-check-circle text-success"></i>
                    </div>
                    <div class="confirm-text">
                        Tem certeza que deseja <strong>APROVAR</strong> esta verificação KYC?<br>
                        <small class="text-muted">Esta ação não pode ser desfeita facilmente.</small>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                        <i class="fas fa-times me-1"></i>Cancelar
                    </button>
                    <button type="button" class="btn btn-success" onclick="proceedApproval()">
                        <i class="fas fa-check me-1"></i>Sim, Aprovar
                    </button>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade confirm-modal reject-modal" id="confirmRejectionModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-exclamation-triangle me-2"></i>Confirmar Rejeição</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="confirm-icon">
                        <i class="fas fa-times-circle text-danger"></i>
                    </div>
                    <div class="confirm-text">
                        Tem certeza que deseja <strong>REJEITAR</strong> esta verificação KYC?<br>
                        <small class="text-muted">Você será redirecionado para inserir o motivo.</small>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                        <i class="fas fa-times me-1"></i>Cancelar
                    </button>
                    <button type="button" class="btn btn-danger" onclick="proceedRejection()">
                        <i class="fas fa-times me-1"></i>Sim, Rejeitar
                    </button>
                </div>
            </div>
        </div>
    </div>
    
    <div class="modal fade confirm-modal delete-modal" id="confirmDeleteModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-trash-alt me-2"></i>Confirmar Exclusão</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="confirm-icon">
                        <i class="fas fa-trash-alt text-danger"></i>
                    </div>
                    <div class="confirm-text">
                        Tem certeza que deseja **EXCLUIR PERMANENTEMENTE** a verificação #<span id="delete_id_display"></span>?<br>
                        <small class="text-danger">Esta ação é irreversível e removerá todos os documentos enviados.</small>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                        <i class="fas fa-times me-1"></i>Cancelar
                    </button>
                    <button type="button" class="btn btn-danger" onclick="proceedDelete()">
                        <i class="fas fa-trash-alt me-1"></i>Sim, Excluir
                    </button>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="approveModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <form method="POST">
                    <div class="modal-header">
                        <h5 class="modal-title">Aprovar Verificação KYC</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <input type="hidden" name="verification_id" id="approve_verification_id">
                        <div class="mb-3">
                            <label class="form-label">Observações (opcional)</label>
                            <textarea name="admin_notes" class="form-control" rows="3" 
                                      placeholder="Ex: Documentos válidos e legíveis..."></textarea>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                        <button type="submit" name="approve_verification" class="btn btn-success">
                            <i class="fas fa-check me-1"></i>Aprovar Verificação
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="modal fade" id="rejectModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <form method="POST">
                    <div class="modal-header">
                        <h5 class="modal-title">Rejeitar Verificação KYC</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <input type="hidden" name="verification_id" id="reject_verification_id">
                        <div class="mb-3">
                            <label class="form-label">Motivo da rejeição *</label>
                            <textarea name="admin_notes" class="form-control" rows="3" required
                                      placeholder="Ex: Documento ilegível, foto de baixa qualidade, documento vencido..."></textarea>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                        <button type="submit" name="reject_verification" class="btn btn-danger">
                            <i class="fas fa-times me-1"></i>Rejeitar Verificação
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <div class="modal fade" id="deleteModalForm" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <form method="POST">
                    <div class="modal-header">
                        <h5 class="modal-title text-danger"><i class="fas fa-trash me-2"></i>Excluir Permanentemente</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <p>Você está prestes a excluir a verificação KYC **#<strong id="delete_verification_id_display"></strong>** e **todos os documentos** a ela associados.</p>
                        <p class="text-danger">Esta ação é **irreversível**. Confirme se é isso que você deseja fazer.</p>
                        <input type="hidden" name="verification_id" id="delete_verification_id_input">
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                        <button type="submit" name="delete_verification" class="btn btn-danger">
                            <i class="fas fa-trash-alt me-1"></i>Confirmar Exclusão
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="modal fade" id="imageModal" tabindex="-1">
        <div class="modal-dialog modal-xl">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="imageModalTitle">Visualizar Documento</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body text-center">
                    <img id="modalImage" src="" class="img-fluid" style="max-height: 80vh; border-radius: 10px;">
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        let currentVerificationId = null;

        // Toggle sidebar
        document.getElementById('toggleSidebar').addEventListener('click', function() {
            document.getElementById('sidebar').classList.toggle('active');
            document.getElementById('sidebarBackdrop').classList.toggle('active');
        });

        // Close sidebar when clicking on backdrop
        document.getElementById('sidebarBackdrop').addEventListener('click', function() {
            document.getElementById('sidebar').classList.remove('active');
            this.classList.remove('active');
        });

        // Close sidebar when clicking on a link (for mobile)
        document.querySelectorAll('.sidebar a').forEach(link => {
            link.addEventListener('click', function() {
                if (window.innerWidth <= 767) {
                    document.getElementById('sidebar').classList.remove('active');
                    document.getElementById('sidebarBackdrop').classList.remove('active');
                }
            });
        });

        function copyLink() {
            const linkInput = document.getElementById('linkToCopy');
            linkInput.select();
            navigator.clipboard.writeText(linkInput.value).then(() => {
                const button = document.querySelector('.copy-btn');
                const originalText = button.innerHTML;
                button.innerHTML = '<i class="fas fa-check me-1"></i>Copiado!';
                button.style.background = 'var(--neon-green)';
                setTimeout(() => {
                    button.innerHTML = originalText;
                    button.style.background = '#3498db';
                }, 2000);
            });
        }

        // === Funções de Confirmação (Aprovar/Rejeitar) ===
        
        function confirmApproval(id) {
            currentVerificationId = id;
            new bootstrap.Modal(document.getElementById('confirmApprovalModal')).show();
        }

        function proceedApproval() {
            bootstrap.Modal.getInstance(document.getElementById('confirmApprovalModal')).hide();
            setTimeout(() => {
                approveVerification(currentVerificationId);
            }, 300);
        }

        function confirmRejection(id) {
            currentVerificationId = id;
            new bootstrap.Modal(document.getElementById('confirmRejectionModal')).show();
        }

        function proceedRejection() {
            bootstrap.Modal.getInstance(document.getElementById('confirmRejectionModal')).hide();
            setTimeout(() => {
                rejectVerification(currentVerificationId);
            }, 300);
        }

        function approveVerification(id) {
            document.getElementById('approve_verification_id').value = id;
            new bootstrap.Modal(document.getElementById('approveModal')).show();
        }

        function rejectVerification(id) {
            document.getElementById('reject_verification_id').value = id;
            new bootstrap.Modal(document.getElementById('rejectModal')).show();
        }

        // === NOVO: Funções de Exclusão ===
        
        function confirmDelete(id) {
            currentVerificationId = id;
            document.getElementById('delete_id_display').textContent = id;
            new bootstrap.Modal(document.getElementById('confirmDeleteModal')).show();
        }
        
        function proceedDelete() {
            bootstrap.Modal.getInstance(document.getElementById('confirmDeleteModal')).hide();
            setTimeout(() => {
                // Preenche o modal de submissão do formulário
                document.getElementById('delete_verification_id_input').value = currentVerificationId;
                document.getElementById('delete_verification_id_display').textContent = currentVerificationId;
                new bootstrap.Modal(document.getElementById('deleteModalForm')).show();
            }, 300);
        }

        // === Visualização de Imagem ===

        function showImage(src, title) {
            document.getElementById('modalImage').src = src;
            document.getElementById('imageModalTitle').textContent = title;
            new bootstrap.Modal(document.getElementById('imageModal')).show();
        }
    </script>
</body>
</html>