<?php
session_start();

// Inicia o buffer de saída para evitar problemas de header
ob_start();

// Garante que o fuso horário seja o de São Paulo
date_default_timezone_set('America/Sao_Paulo');

// Verificar se o usuário está autenticado
if (!isset($_SESSION['user_id'])) {
    header('Location: ../login');
    exit;
}

use Dotenv\Dotenv;

require __DIR__ . '/../vendor/autoload.php';

$dotenv = Dotenv::createImmutable(__DIR__ . '/../');
$dotenv->load();

try {
    $dbHost = $_ENV['DB_HOST'];
    $dbnome = $_ENV['DB_NAME'];
    $dbUser = $_ENV['DB_USER'];
    $dbPass = $_ENV['DB_PASS'];

    $dsn = "mysql:host=$dbHost;dbname=$dbnome;charset=utf8";
    $pdo = new PDO($dsn, $dbUser, $dbPass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec("SET time_zone = '-03:00'");

} catch (PDOException $e) {
    die("Erro ao conectar ao banco de dados: " . $e->getMessage());
}

// Consultar o role do usuário logado
$user_id = $_SESSION['user_id'];
$query = "SELECT id, username, email, role FROM users WHERE id = :user_id";
$stmt = $pdo->prepare($query);
$stmt->execute([':user_id' => $user_id]);
$currentUser = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$currentUser) {
    header('Location: ../login');
    exit;
}

// Verificar se o usuário é ADMIN
if ($currentUser['role'] !== 'ADMIN') {
    header('Location: ../login');
    exit;
}

// --- Lógica de Verificação 2FA ---
// Armazena a URL atual para redirecionamento após o 2FA
$_SESSION['redirect_after_2fa'] = $_SERVER['REQUEST_URI'];

// Se o 2FA não foi verificado, redireciona
if (!isset($_SESSION['2fa_verified']) || $_SESSION['2fa_verified'] !== true) {
    header('Location: 2fa_verification.php');
    exit;
}
// --- Fim da Lógica de Verificação 2FA ---

// Processar as requisições POST (aprovar ou recusar documentos)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $document_id = isset($_POST['document_id']) ? (int)$_POST['document_id'] : 0;
    $action = isset($_POST['action']) ? trim($_POST['action']) : '';

    if ($document_id > 0 && in_array($action, ['approve', 'reject'])) {
        try {
            if ($action === 'approve') {
                $status = 1; // 1 = aprovado
                $stmt = $pdo->prepare("UPDATE users_documents SET approved = :status WHERE id = :document_id");
                $stmt->bindValue(':status', $status, PDO::PARAM_INT);
                $stmt->bindValue(':document_id', $document_id, PDO::PARAM_INT);
                $stmt->execute();

                $stmt_document = $pdo->prepare("SELECT user_id FROM users_documents WHERE id = :document_id");
                $stmt_document->bindValue(':document_id', $document_id, PDO::PARAM_INT);
                $stmt_document->execute();
                $document = $stmt_document->fetch(PDO::FETCH_ASSOC);

                if ($document) {
                    $stmt_check = $pdo->prepare("
                        SELECT COUNT(*)
                        FROM users_documents
                        WHERE user_id = :user_id AND document_id IN (1, 2, 3, 4) AND approved = 1
                    ");
                    $stmt_check->bindValue(':user_id', $document['user_id'], PDO::PARAM_INT);
                    $stmt_check->execute();
                    $approved_documents_count = $stmt_check->fetchColumn();

                    if ($approved_documents_count == 4) {
                        $stmt_user = $pdo->prepare("UPDATE users SET documents_checked = 1 WHERE id = :user_id");
                        $stmt_user->bindValue(':user_id', $document['user_id'], PDO::PARAM_INT);
                        $stmt_user->execute();
                        $_SESSION['message'] = "Documento aprovado e todos os documentos verificados para o usuário!";
                        $_SESSION['message_type'] = "success";
                    } else {
                        $_SESSION['message'] = "Documento aprovado, mas o usuário ainda tem documentos pendentes.";
                        $_SESSION['message_type'] = "info";
                    }
                } else {
                    $_SESSION['message'] = "Documento aprovado, mas o usuário não foi encontrado.";
                    $_SESSION['message_type'] = "warning";
                }

            } elseif ($action === 'reject') {
                $stmt_document = $pdo->prepare("SELECT user_id, file_path FROM users_documents WHERE id = :document_id");
                $stmt_document->bindValue(':document_id', $document_id, PDO::PARAM_INT);
                $stmt_document->execute();
                $document = $stmt_document->fetch(PDO::FETCH_ASSOC);
                
                $file_path = $document['file_path'];

                $stmt = $pdo->prepare("DELETE FROM users_documents WHERE id = :document_id");
                $stmt->bindValue(':document_id', $document_id, PDO::PARAM_INT);
                $stmt->execute();

                if (file_exists($file_path)) {
                    unlink($file_path);
                }

                if ($document) {
                    $stmt_check_revert = $pdo->prepare("
                        SELECT COUNT(*)
                        FROM users_documents
                        WHERE user_id = :user_id AND document_id IN (1, 2, 3, 4) AND approved = 1
                    ");
                    $stmt_check_revert->bindValue(':user_id', $document['user_id'], PDO::PARAM_INT);
                    $stmt_check_revert->execute();
                    $approved_documents_count_after_reject = $stmt_check_revert->fetchColumn();

                    if ($approved_documents_count_after_reject < 4) {
                        $stmt_user_revert = $pdo->prepare("UPDATE users SET documents_checked = 0 WHERE id = :user_id");
                        $stmt_user_revert->bindValue(':user_id', $document['user_id'], PDO::PARAM_INT);
                        $stmt_user_revert->execute();
                    }
                }
                $_SESSION['message'] = "Documento recusado e deletado com sucesso!";
                $_SESSION['message_type'] = "success";
            }
        } catch (PDOException $e) {
            $_SESSION['message'] = "Erro ao processar a ação: " . $e->getMessage();
            $_SESSION['message_type'] = "danger";
        }
    } else {
        $_SESSION['message'] = "Dados inválidos fornecidos.";
        $_SESSION['message_type'] = "danger";
    }

    // Mantém a string de consulta para manter o filtro após o redirecionamento
    $query_string = http_build_query($_GET);
    header('Location: ' . $_SERVER['PHP_SELF'] . ($query_string ? '?' . $query_string : ''));
    exit;
}

// Configuração inicial de variáveis
$search = "";
$documents = [];
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = 10;
$offset = ($page - 1) * $limit;

if (isset($_GET['search']) && !empty($_GET['search'])) {
    $search = trim($_GET['search']);
}

$query = "
    SELECT DISTINCT d.id AS document_unique_id, u.id AS user_id, u.name, u.username, d.document_id, d.file_path, d.approved
    FROM users_documents d
    JOIN users u ON u.id = d.user_id
    WHERE d.approved = 0
";
if (!empty($search)) {
    $query .= " AND u.username LIKE :search";
}

$countQuery = "SELECT COUNT(DISTINCT d.id) FROM users_documents d JOIN users u ON u.id = d.user_id WHERE d.approved = 0";

if (!empty($search)) {
    $countQuery .= " AND u.username LIKE :search";
}

$stmtCount = $pdo->prepare($countQuery);
if (!empty($search)) {
    $stmtCount->bindValue(':search', "%$search%", PDO::PARAM_STR);
}
$stmtCount->execute();
$totalDocuments = $stmtCount->fetchColumn();
$totalPages = ceil($totalDocuments / $limit);


$query .= " ORDER BY d.id DESC LIMIT :limit OFFSET :offset";

$stmt = $pdo->prepare($query);

if (!empty($search)) {
    $stmt->bindValue(':search', "%$search%", PDO::PARAM_STR);
}
$stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();

$documents = $stmt->fetchAll(PDO::FETCH_ASSOC);

function getDocumentType($document_id) {
    switch ($document_id) {
        case 1: return "Frente do Documento (RG/CNH)";
        case 2: return "Verso do Documento (RG/CNH)";
        case 3: return "Selfie com Documento";
        case 4: return "Contrato Social (para PJ)";
        case 5: return "Outro";
        default: return "Tipo Desconhecido";
    }
}

function adjustFilePath($filePath) {
    // Obtém o caminho raiz do servidor (ex: /home/u463391921/domains/silverpay.io/public_html)
    $documentRoot = $_SERVER['DOCUMENT_ROOT'];

    // Se o caminho do arquivo começar com o caminho raiz, remove-o
    if (strpos($filePath, $documentRoot) === 0) {
        // Remove o caminho raiz e garante que comece com uma barra
        return substr($filePath, strlen($documentRoot));
    }

    // Se o caminho não começar com o caminho raiz, retorna o original
    // Apenas garante que tenha uma barra inicial para ser um caminho web
    return '/' . ltrim($filePath, '/');
}

function getFileIcon($filePath) {
    $extension = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));

    $icons = [
        'pdf' => 'fa-file-pdf',
        'doc' => 'fa-file-word',
        'docx' => 'fa-file-word',
        'xls' => 'fa-file-excel',
        'xlsx' => 'fa-file-excel',
        'ppt' => 'fa-file-powerpoint',
        'pptx' => 'fa-file-powerpoint',
        'txt' => 'fa-file-alt',
        'zip' => 'fa-file-archive',
        'rar' => 'fa-file-archive',
        'jpg' => 'fa-file-image',
        'jpeg' => 'fa-file-image',
        'png' => 'fa-file-image',
        'gif' => 'fa-file-image'
    ];

    return $icons[$extension] ?? 'fa-file';
}
ob_end_flush();
?>

<!DOCTYPE html>
<html lang="pt-BR">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin - Documentos Pendentes</title>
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
            --danger-color: #e74c3c;
            --warning-color: #f39c12;
            --info-color: #3498db;
            --success-color: #28a745;
            --transition: all 0.3s ease;
        }

        body {
            font-family: 'Poppins', sans-serif;
            background-color: var(--dark-bg);
            color: var(--text-color);
            margin: 0;
            padding: 0;
            line-height: 1.6;
            overflow-x: hidden;
        }

        /* Sidebar Styles - Mobile First */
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
            font-size: 0.7rem;
            color: var(--dark-bg);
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
            background-color: rgba(0,0,0,0.5);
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

        /* Search Bar */
        .search-bar {
            margin-bottom: 20px;
        }

        .search-bar .form-control {
            background-color: var(--card-bg);
            color: var(--text-color);
            border: 1px solid rgba(57, 255, 20, 0.5);
            border-radius: 8px;
            padding: 10px;
            font-size: 0.9rem;
            box-shadow: 0 0 3px rgba(57, 255, 20, 0.3);
        }
        .search-bar .form-control::placeholder {
            color: #a0a0a0;
            opacity: 0.8;
        }

        .search-bar .btn-success {
            background-color: var(--neon-green);
            border-color: var(--neon-green);
            color: var(--dark-bg);
            font-weight: bold;
            box-shadow: var(--neon-green-shadow);
            transition: transform 0.2s ease, box-shadow 0.2s ease;
        }

        .search-bar .btn-success:hover {
            background-color: #2ec910;
            border-color: #2ec910;
            transform: translateY(-2px);
            box-shadow: 0 0 8px #39FF14, 0 0 16px #39FF14;
        }

        /* Table Styles - Mobile Optimization */
        .table-responsive {
            background: var(--card-bg);
            border-radius: 10px;
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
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

        .table th, .table td {
            padding: 10px 8px;
            white-space: nowrap;
        }

        /* Document Card - Alternative to table on small screens */
        .document-card {
            background: var(--card-bg);
            border-radius: 10px;
            padding: 15px;
            margin-bottom: 15px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.3);
            border-left: 4px solid var(--neon-green);
        }

        .document-card .card-row {
            display: flex;
            justify-content: space-between;
            margin-bottom: 8px;
        }

        .document-card .card-label {
            font-weight: 600;
            color: var(--neon-green);
            flex: 1;
        }

        .document-card .card-value {
            flex: 2;
            text-align: right;
            color: var(--text-color);
        }

        .document-card .file-link {
            display: inline-flex;
            align-items: center;
            color: var(--info-color);
            text-decoration: none;
            transition: color var(--transition);
        }
        .document-card .file-link:hover {
            color: #2980b9;
        }

        .document-card .file-link i {
            margin-right: 5px;
        }

        /* Status Badges */
        .badge-pending {
            background-color: var(--warning-color);
            color: var(--dark-bg);
            padding: 4px 8px;
            border-radius: 20px;
            font-size: 0.7rem;
            font-weight: 600;
        }
        .badge-approved {
            background-color: var(--neon-green);
            color: var(--dark-bg);
            padding: 4px 8px;
            border-radius: 20px;
            font-size: 0.7rem;
            font-weight: 600;
        }

        /* Action Buttons */
        .btn-action {
            border-radius: 8px;
            padding: 6px 10px;
            font-size: 0.8rem;
            margin: 3px 0;
            width: 100%;
            text-align: center;
            color: white;
            border: none;
            cursor: pointer;
            transition: var(--transition);
        }

        .btn-approve {
            background-color: var(--neon-green);
            color: var(--dark-bg);
            font-weight: bold;
            box-shadow: 0 2px 5px rgba(57, 255, 20, 0.5);
        }

        .btn-approve:hover {
            background-color: #2ec910;
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(57, 255, 20, 0.7);
        }

        .btn-reject {
            background-color: var(--danger-color);
            color: white;
            font-weight: bold;
            box-shadow: 0 2px 5px rgba(231, 76, 60, 0.5);
        }

        .btn-reject:hover {
            background-color: #c0392b;
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(231, 76, 60, 0.7);
        }

        /* Pagination */
        .pagination {
            flex-wrap: wrap;
            justify-content: center;
            margin-top: 20px;
        }

        .page-item {
            margin: 2px;
        }

        .page-link {
            padding: 8px 12px;
            font-size: 0.9rem;
            background-color: var(--card-bg);
            color: var(--text-color);
            border-color: var(--neon-green);
            box-shadow: var(--neon-green-shadow);
            transition: var(--transition);
        }

        .page-item.active .page-link {
            background-color: var(--neon-green);
            border-color: var(--neon-green);
            color: var(--dark-bg);
        }
        
        .page-link:hover {
            background-color: var(--neon-green);
            color: var(--dark-bg);
            border-color: var(--neon-green);
            box-shadow: 0 0 8px #39FF14, 0 0 16px #39FF14;
        }
        .page-link:focus {
            box-shadow: 0 0 0 0.25rem rgba(57, 255, 20, 0.5);
        }


        /* Modal */
        .modal-content {
            background-color: var(--card-bg);
            color: var(--text-color);
            border: 1px solid var(--neon-green);
            box-shadow: 0 0 15px rgba(57, 255, 20, 0.5);
        }

        .modal-header {
            border-bottom: none;
            color: white;
        }
        
        .modal-header.bg-success {
            background-color: var(--neon-green) !important;
            color: var(--dark-bg) !important;
        }
        .modal-header.bg-danger {
            background-color: var(--danger-color) !important;
        }

        .modal-header .btn-close {
            filter: invert(1);
        }

        .modal-footer {
            border-top-color: #333;
        }

        .modal-body p {
            color: var(--text-color);
        }

        /* Toast Message Styling */
        .alert-info {
            background-color: rgba(52, 152, 219, 0.2);
            border-color: var(--info-color);
            color: var(--info-color);
        }
        .alert-success {
            background-color: rgba(57, 255, 20, 0.2);
            border-color: var(--neon-green);
            color: var(--neon-green);
        }
        .alert-warning {
            background-color: rgba(243, 156, 12, 0.2);
            border-color: var(--warning-color);
            color: var(--warning-color);
        }
        .alert-danger {
            background-color: rgba(231, 76, 60, 0.2);
            border-color: var(--danger-color);
            color: var(--danger-color);
        }


        /* Media Queries for larger screens */
        @media (min-width: 576px) {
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
        
        @media (min-width: 768px) {
            .document-card {
                display: none;
            }

            .table-responsive {
                display: block;
            }
        }

        @media (max-width: 767px) {
            .table-responsive {
                display: none;
            }

            .document-card {
                display: block;
            }
        }
    </style>
</head>

<body>
    <button class="btn btn-primary toggle-btn" id="toggleSidebar">
        <i class="fas fa-bars"></i>
    </button>

    <div class="sidebar-backdrop" id="sidebarBackdrop"></div>

<div class="sidebar" id="sidebar">
    <h4 class="text-center mb-4">Painel Administrativo</h4>
    <a href="user_list.php"><i class="fas fa-users"></i> Usuários</a>
    <a href="transaction_list.php"><i class="fas fa-exchange-alt"></i> Transações</a>
    <a href="products_admin.php"><i class="fas fa-box"></i> Produtos</a>
    <a href="documents_list.php" class="active"><i class="fas fa-file-alt"></i> Documentos <?php if ($totalDocuments > 0): ?> <span class="badge bg-warning text-dark"><?php echo $totalDocuments; ?></span> <?php endif; ?></a>
    <a href="approved_documents.php"><i class="fas fa-check-double"></i> Documentos Aprovados</a>
    <a href="kyc.php"><i class="fas fa-id-card"></i> Sistema KYC</a>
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
            <h1>Lista de Documentos Pendentes</h1>
            <p>Gerencie os documentos enviados pelos usuários que aguardam aprovação.</p>
        </div>

        <?php
        // Display session messages
        if (isset($_SESSION['message'])) {
            $message_type = $_SESSION['message_type'] ?? 'info';
            echo '<div class="alert alert-' . $message_type . ' alert-dismissible fade show" role="alert">';
            echo htmlspecialchars($_SESSION['message']);
            echo '<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>';
            echo '</div>';
            unset($_SESSION['message']);
            unset($_SESSION['message_type']);
        }
        ?>

        <div class="search-bar mb-4">
            <form method="GET" action="">
                <div class="input-group">
                    <input type="text" name="search" class="form-control" placeholder="Buscar por username" value="<?php echo htmlspecialchars($search); ?>">
                    <button class="btn btn-success" type="submit">
                        <i class="fas fa-search"></i> Buscar
                    </button>
                </div>
            </form>
        </div>

        <?php if (empty($documents)): ?>
            <div class="alert alert-info text-center" role="alert">
                Nenhum documento pendente encontrado com os critérios de busca.
            </div>
        <?php else: ?>
            <div class="table-responsive d-none d-md-block">
                <table class="table table-striped table-hover">
                    <thead>
                        <tr>
                            <th>ID Único</th>
                            <th>Nome do Usuário</th>
                            <th>Username</th>
                            <th>Tipo de Documento</th>
                            <th>Documento</th>
                            <th>Status</th>
                            <th>Ações</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($documents as $document): ?>
                            <tr id="doc-<?php echo htmlspecialchars($document['document_unique_id']); ?>">
                                <td><?php echo htmlspecialchars($document['document_unique_id']); ?></td>
                                <td><?php echo htmlspecialchars($document['name']); ?></td>
                                <td><?php echo htmlspecialchars($document['username']); ?></td>
                                <td><?php echo getDocumentType($document['document_id']); ?></td>
                                <td>
                                    <a href="<?php echo adjustFilePath($document['file_path']); ?>" target="_blank" class="file-link">
                                        <i class="fas <?php echo getFileIcon($document['file_path']); ?>"></i>
                                        Visualizar
                                    </a>
                                </td>
                                <td>
                                    <span class="badge-pending">Pendente</span>
                                </td>
                                <td>
                                    <?php if ($document['approved'] == 0): ?>
                                        <div class="d-flex flex-column flex-md-row">
                                            <button type="button" class="btn-action btn-approve mb-2 mb-md-0 me-md-2"
                                                     data-bs-toggle="modal" data-bs-target="#confirmApproveModal"
                                                     data-document-id="<?php echo $document['document_unique_id']; ?>">
                                                <i class="fas fa-check"></i> Aprovar
                                            </button>
                                            <button type="button" class="btn-action btn-reject"
                                                     data-bs-toggle="modal" data-bs-target="#confirmRejectModal"
                                                     data-document-id="<?php echo $document['document_unique_id']; ?>">
                                                <i class="fas fa-times"></i> Recusar
                                            </button>
                                        </div>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <div class="d-block d-md-none">
                <?php foreach ($documents as $document): ?>
                    <div class="document-card mb-3" id="doc-card-<?php echo htmlspecialchars($document['document_unique_id']); ?>">
                        <div class="card-row">
                            <span class="card-label">ID Único:</span>
                            <span class="card-value"><?php echo htmlspecialchars($document['document_unique_id']); ?></span>
                        </div>
                        <div class="card-row">
                            <span class="card-label">Nome:</span>
                            <span class="card-value"><?php echo htmlspecialchars($document['name']); ?></span>
                        </div>
                        <div class="card-row">
                            <span class="card-label">Username:</span>
                            <span class="card-value"><?php echo htmlspecialchars($document['username']); ?></span>
                        </div>
                        <div class="card-row">
                            <span class="card-label">Tipo:</span>
                            <span class="card-value"><?php echo getDocumentType($document['document_id']); ?></span>
                        </div>
                        <div class="card-row">
                            <span class="card-label">Documento:</span>
                            <span class="card-value">
                                <a href="<?php echo adjustFilePath($document['file_path']); ?>" target="_blank" class="file-link">
                                    <i class="fas <?php echo getFileIcon($document['file_path']); ?>"></i>
                                    Visualizar
                                </a>
                            </span>
                        </div>
                        <div class="card-row">
                            <span class="card-label">Status:</span>
                            <span class="card-value">
                                <span class="badge-pending">Pendente</span>
                            </span>
                        </div>
                        <?php if ($document['approved'] == 0): ?>
                            <div class="d-flex mt-3">
                                <button type="button" class="btn-action btn-approve me-2 flex-grow-1"
                                         data-bs-toggle="modal" data-bs-target="#confirmApproveModal"
                                         data-document-id="<?php echo $document['document_unique_id']; ?>">
                                    <i class="fas fa-check"></i> Aprovar
                                </button>
                                <button type="button" class="btn-action btn-reject flex-grow-1"
                                         data-bs-toggle="modal" data-bs-target="#confirmRejectModal"
                                         data-document-id="<?php echo $document['document_unique_id']; ?>">
                                    <i class="fas fa-times"></i> Recusar
                                </button>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>

            <nav>
                <ul class="pagination">
                    <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                        <li class="page-item <?php echo $i === $page ? 'active' : ''; ?>">
                            <a class="page-link" href="?page=<?php echo $i; ?>&search=<?php echo urlencode($search); ?>"><?php echo $i; ?></a>
                        </li>
                    <?php endfor; ?>
                </ul>
            </nav>
        <?php endif; ?>
    </div>

    <div class="modal fade" id="confirmApproveModal" tabindex="-1" aria-labelledby="confirmApproveModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header bg-success text-white">
                    <h5 class="modal-title" id="confirmApproveModalLabel">Confirmar Aprovação</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p>Tem certeza que deseja **APROVAR** este documento? Esta ação marcará o documento como aprovado.</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <form id="approveDocumentForm" method="POST" action="">
                        <input type="hidden" name="document_id" id="modalApproveDocumentId">
                        <input type="hidden" name="action" value="approve">
                        <button type="submit" class="btn btn-approve">Aprovar</button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="confirmRejectModal" tabindex="-1" aria-labelledby="confirmRejectModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header bg-danger text-white">
                    <h5 class="modal-title" id="confirmRejectModalLabel">Confirmar Recusa</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p>Tem certeza que deseja **RECUSAR** este documento? Ele será **DELETADO PERMANENTEMENTE** e esta ação não pode ser desfeita. Isso pode alterar o status de verificação do usuário para **'Pendente'**.</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <form id="rejectDocumentForm" method="POST" action="">
                        <input type="hidden" name="document_id" id="modalRejectDocumentId">
                        <input type="hidden" name="action" value="reject">
                        <button type="submit" class="btn btn-danger">Recusar e Deletar</button>
                    </form>
                </div>
            </div>
        </div>
    </div>


    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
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

        // Handle Bootstrap Modal for Approve confirmation
        const confirmApproveModal = document.getElementById('confirmApproveModal');
        if (confirmApproveModal) {
            confirmApproveModal.addEventListener('show.bs.modal', function(event) {
                const button = event.relatedTarget;
                const documentId = button.getAttribute('data-document-id');
                const modalDocumentIdInput = confirmApproveModal.querySelector('#modalApproveDocumentId');
                modalDocumentIdInput.value = documentId;
            });
        }

        // Handle Bootstrap Modal for Reject confirmation
        const confirmRejectModal = document.getElementById('confirmRejectModal');
        if (confirmRejectModal) {
            confirmRejectModal.addEventListener('show.bs.modal', function(event) {
                const button = event.relatedTarget;
                const documentId = button.getAttribute('data-document-id');
                const modalDocumentIdInput = confirmRejectModal.querySelector('#modalRejectDocumentId');
                modalDocumentIdInput.value = documentId;
            });
        }
    </script>
</body>

</html>