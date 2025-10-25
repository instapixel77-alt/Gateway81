<?php
session_start();

// Inicia o buffer de saída para evitar problemas de header
ob_start();

date_default_timezone_set('America/Sao_Paulo');

// Redireciona se o usuário não estiver logado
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

$user_id = $_SESSION['user_id'];
$query = "SELECT id, username, email, role FROM users WHERE id = :user_id";
$stmt = $pdo->prepare($query);
$stmt->execute([':user_id' => $user_id]);
$currentUser = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$currentUser || $currentUser['role'] !== 'ADMIN') {
    header('Location: ../login');
    exit;
}

$_SESSION['redirect_after_2fa'] = $_SERVER['REQUEST_URI'];

if (!isset($_SESSION['2fa_verified']) || $_SESSION['2fa_verified'] !== true) {
    header('Location: 2fa_verification.php');
    exit;
}

// --- Parâmetros de filtro da URL ---
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$ip_status = isset($_GET['ip_status']) ? $_GET['ip_status'] : 'all';
$url_status = isset($_GET['url_status']) ? $_GET['url_status'] : 'all';

// --- Contadores ---
$countQueries = [
    'total' => "SELECT COUNT(*) FROM users_integration_keys",
    'ip_added' => "SELECT COUNT(T1.id) FROM users_integration_keys T1 JOIN ip_whitelist T2 ON T1.user_id = T2.user_id",
    'ip_pending' => "SELECT COUNT(T1.id) FROM users_integration_keys T1 LEFT JOIN ip_whitelist T2 ON T1.user_id = T2.user_id WHERE T2.user_id IS NULL",
    'url_added' => "SELECT COUNT(*) FROM users_integration_keys WHERE domain IS NOT NULL AND domain != ''",
    'url_pending' => "SELECT COUNT(*) FROM users_integration_keys WHERE domain IS NULL OR domain = ''"
];

$counts = [];
foreach ($countQueries as $key => $sql) {
    $stmt = $pdo->query($sql);
    $counts[$key] = $stmt->fetchColumn();
}

// --- Contagem de documentos pendentes para o menu lateral ---
$totalPendingDocs = $pdo->query("SELECT COUNT(*) FROM users_documents WHERE approved = 0")->fetchColumn();

// --- Listas Filtradas (para a nova seção de listas) ---
$listQueries = [
    'ip_pending' => "SELECT T1.*, u.username FROM users_integration_keys T1 LEFT JOIN ip_whitelist T2 ON T1.user_id = T2.user_id JOIN users u ON T1.user_id = u.id WHERE T2.user_id IS NULL",
    'url_pending' => "SELECT T1.*, u.username FROM users_integration_keys T1 JOIN users u ON T1.user_id = u.id WHERE T1.domain IS NULL OR T1.domain = ''",
    'only_ip' => "SELECT T1.*, u.username FROM users_integration_keys T1 JOIN ip_whitelist T2 ON T1.user_id = T2.user_id JOIN users u ON T1.user_id = u.id WHERE T1.domain IS NULL OR T1.domain = ''",
    'only_url' => "SELECT T1.*, u.username FROM users_integration_keys T1 LEFT JOIN ip_whitelist T2 ON T1.user_id = T2.user_id JOIN users u ON T1.user_id = u.id WHERE T2.user_id IS NULL AND T1.domain IS NOT NULL AND T1.domain != ''"
];

$filteredLists = [];
foreach ($listQueries as $key => $sql) {
    $stmt = $pdo->prepare($sql);
    $stmt->execute();
    $filteredLists[$key] = $stmt->fetchAll(PDO::FETCH_ASSOC);
}


// --- Lógica da Consulta Principal com Paginação e Filtros ---
$limit = 10;
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$offset = ($page - 1) * $limit;

$baseQuery = "SELECT T1.id, T1.user_id, T1.client_id, T1.client_secret, T1.name, T1.description, T1.created_at, T1.domain, T2.ip FROM users_integration_keys T1 LEFT JOIN ip_whitelist T2 ON T1.user_id = T2.user_id WHERE 1=1";
$params = [];

if (!empty($search)) {
    $baseQuery .= " AND (T1.client_id LIKE :search OR T1.name LIKE :search OR T1.user_id LIKE :search)";
    $params[':search'] = "%$search%";
}

if ($ip_status === 'added') {
    $baseQuery .= " AND T2.ip IS NOT NULL";
} elseif ($ip_status === 'pending') {
    $baseQuery .= " AND T2.ip IS NULL";
}

if ($url_status === 'added') {
    $baseQuery .= " AND T1.domain IS NOT NULL AND T1.domain != ''";
} elseif ($url_status === 'pending') {
    $baseQuery .= " AND (T1.domain IS NULL OR T1.domain = '')";
}

$query = $baseQuery . " ORDER BY T1.id DESC LIMIT :limit OFFSET :offset";
$stmt = $pdo->prepare($query);
$stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
foreach ($params as $key => $value) {
    $stmt->bindValue($key, $value);
}
$stmt->execute();
$keys = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Contagem total para a paginação
$countQuery = "SELECT COUNT(*) FROM users_integration_keys T1 LEFT JOIN ip_whitelist T2 ON T1.user_id = T2.user_id WHERE 1=1";
$countParams = [];
if (!empty($search)) {
    $countQuery .= " AND (T1.client_id LIKE :search OR T1.name LIKE :search OR T1.user_id LIKE :search)";
    $countParams[':search'] = "%$search%";
}
if ($ip_status === 'added') {
    $countQuery .= " AND T2.ip IS NOT NULL";
} elseif ($ip_status === 'pending') {
    $countQuery .= " AND T2.ip IS NULL";
}
if ($url_status === 'added') {
    $countQuery .= " AND T1.domain IS NOT NULL AND T1.domain != ''";
} elseif ($url_status === 'pending') {
    $countQuery .= " AND (T1.domain IS NULL OR T1.domain = '')";
}

$stmtCount = $pdo->prepare($countQuery);
foreach ($countParams as $key => $value) {
    $stmtCount->bindValue($key, $value);
}
$stmtCount->execute();
$totalKeys = $stmtCount->fetchColumn();
$totalPages = ceil($totalKeys / $limit);

ob_end_flush();
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Admin - Lista de Webhooks</title>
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
            --primary-color: #3498db;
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
        
        .sidebar .badge {
            margin-left: auto;
            background-color: var(--warning-color);
            color: var(--dark-bg);
            font-size: 0.7rem;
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

        .content {
            padding: 15px;
            transition: var(--transition);
            width: 100%;
        }

        .content.active {
            transform: translateX(80%);
            width: 100%;
        }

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
        
        .search-bar .btn-outline-secondary,
        .search-bar .btn-outline-info,
        .search-bar .btn-outline-warning,
        .search-bar .btn-outline-primary,
        .search-bar .btn-outline-danger {
            color: var(--text-color);
            border-color: rgba(255, 255, 255, 0.3);
            background-color: var(--card-bg);
            transition: var(--transition);
        }

        .search-bar .btn-outline-secondary:hover,
        .search-bar .btn-outline-info:hover,
        .search-bar .btn-outline-warning:hover,
        .search-bar .btn-outline-primary:hover,
        .search-bar .btn-outline-danger:hover,
        .search-bar .btn-outline-secondary.active,
        .search-bar .btn-outline-info.active,
        .search-bar .btn-outline-warning.active,
        .search-bar .btn-outline-primary.active,
        .search-bar .btn-outline-danger.active {
            color: var(--dark-bg);
            background-color: var(--neon-green);
            border-color: var(--neon-green);
            box-shadow: var(--neon-green-shadow);
        }

        .search-bar .btn-outline-info.active { background-color: var(--info-color); border-color: var(--info-color); color: white; }
        .search-bar .btn-outline-warning.active { background-color: var(--warning-color); border-color: var(--warning-color); color: var(--dark-bg); }
        .search-bar .btn-outline-primary.active { background-color: var(--primary-color); border-color: var(--primary-color); color: white; }
        .search-bar .btn-outline-danger.active { background-color: var(--danger-color); border-color: var(--danger-color); color: white; }


        .stats-cards .card {
            border-radius: 10px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.3);
            border: none;
            text-align: center;
            padding: 15px;
            height: 100%;
            background-color: var(--card-bg);
        }
        
        .stats-cards .card-title {
            font-size: 1rem;
            font-weight: 500;
            color: var(--text-color);
        }

        .stats-cards .card-text {
            font-size: 1.8rem;
            font-weight: 700;
            margin-top: 5px;
            color: var(--neon-green);
            text-shadow: 0 0 5px rgba(57, 255, 20, 0.5);
        }
        .stats-cards .card.bg-success { border-left: 4px solid var(--neon-green); }
        .stats-cards .card.bg-info { border-left: 4px solid var(--info-color); }
        .stats-cards .card.bg-warning { border-left: 4px solid var(--warning-color); }
        .stats-cards .card.bg-primary { border-left: 4px solid var(--primary-color); }
        .stats-cards .card.bg-danger { border-left: 4px solid var(--danger-color); }

        .status-danger {
            color: var(--danger-color);
            font-weight: 600;
        }

        .status-warning {
            color: var(--warning-color);
            font-weight: 600;
        }
        .status-primary {
            color: var(--neon-green);
            font-weight: 600;
            text-shadow: 0 0 3px rgba(57, 255, 20, 0.5);
        }
        .status-info {
            color: var(--info-color);
            font-weight: 600;
        }

        /* Table Styles - Mobile Optimization */
        .table-responsive {
            display: none;
            border-radius: 10px;
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
            margin-bottom: 20px;
            background: var(--card-bg);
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

        /* Webhook Card - Alternative to table on small screens */
        .webhook-card {
            background: var(--card-bg);
            border-radius: 10px;
            padding: 15px;
            margin-bottom: 15px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.3);
            border-left: 4px solid var(--neon-green);
        }

        .webhook-card .card-row {
            display: flex;
            justify-content: space-between;
            margin-bottom: 8px;
        }

        .webhook-card .card-label {
            font-weight: 600;
            color: var(--neon-green);
            flex: 1;
        }

        .webhook-card .card-value {
            flex: 2;
            text-align: right;
            word-break: break-all;
            color: var(--text-color);
        }
        
        .list-container {
            margin-top: 30px;
            color: var(--text-color);
        }

        .list-container h2 {
            font-size: 1.5rem;
            font-weight: 600;
            color: var(--neon-green);
            text-shadow: 0 0 5px rgba(57, 255, 20, 0.5);
            margin-bottom: 1rem;
        }
        
        .list-container p.text-muted {
            font-size: 0.8rem;
        }

        .list-container .card {
            background-color: var(--card-bg);
            color: var(--text-color);
            border-color: var(--neon-green) !important;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.3);
        }
        .list-container .card-header {
            background-color: rgba(57, 255, 20, 0.1);
            color: var(--neon-green);
            font-weight: bold;
            border-bottom-color: var(--neon-green);
        }
        .list-container .list-group-item {
            border-radius: 8px;
            margin-bottom: 10px;
            background-color: #212121;
            box-shadow: var(--card-shadow);
            border-color: #333;
            color: var(--text-color);
        }
        .list-group-item strong {
            color: var(--neon-green);
        }
        .list-group-item .btn {
            background-color: var(--neon-green);
            border-color: var(--neon-green);
            color: var(--dark-bg);
            font-weight: bold;
            box-shadow: var(--neon-green-shadow);
        }
        .list-group-item .btn:hover {
            background-color: #2ec910;
            border-color: #2ec910;
            transform: translateY(-2px);
            box-shadow: 0 0 8px #39FF14, 0 0 16px #39FF14;
        }

        .pagination {
            display: flex;
            flex-wrap: wrap;
            gap: 5px;
            justify-content: center;
            align-items: center;
            margin: 20px 0;
        }
        .page-item { list-style: none; margin-bottom: 5px; }
        .page-link {
            display: block; padding: 8px 12px; margin: 2px;
            background-color: var(--card-bg);
            color: var(--text-color);
            border-color: var(--neon-green);
            box-shadow: var(--neon-green-shadow);
            transition: var(--transition);
            font-size: 0.9rem;
            min-width: 40px; text-align: center;
        }
        .page-link:hover { background-color: var(--neon-green); color: var(--dark-bg); border-color: var(--neon-green); box-shadow: 0 0 8px #39FF14, 0 0 16px #39FF14; }
        .page-item.active .page-link { background-color: var(--neon-green); color: var(--dark-bg); border-color: var(--neon-green); box-shadow: 0 0 8px #39FF14, 0 0 16px #39FF14; }
        .page-link:focus { box-shadow: 0 0 0 0.25rem rgba(57, 255, 20, 0.5); }


        @media (min-width: 576px) {
            .sidebar { left: 0; width: 250px; }
            .content { margin-left: 250px; }
            .toggle-btn { display: none; }
        }

        @media (min-width: 768px) {
            .table-responsive { display: block; }
            .webhook-card { display: none; }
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
    <a href="documents_list.php"><i class="fas fa-file-alt"></i> Documentos <?php if (isset($totalPendingDocs) && $totalPendingDocs > 0): ?> <span class="badge bg-warning text-dark"><?php echo $totalPendingDocs; ?></span> <?php endif; ?></a>
    <a href="approved_documents.php"><i class="fas fa-check-double"></i> Documentos Aprovados</a>
    <a href="kyc.php"><i class="fas fa-id-card"></i> Sistema KYC</a>
    <a href="config_edit.php"><i class="fas fa-cogs"></i> Configurações</a>
    <a href="Webhooks.php" class="active"><i class="fas fa-link"></i> Webhooks</a>
    <a href="send_notification_admin.php"><i class="fas fa-bell"></i> Enviar Notificações</a>
    <a href="send_email_admin.php"><i class="fas fa-envelope"></i> Enviar E-mails</a>
    <a href="user_taxa.php"><i class="fas fa-percent"></i> Taxas de Usuários</a>
    <a href="env_settings.php"><i class="fas fa-file-invoice"></i> Configurações de Ambiente</a>
    <a href="../" class="text-danger"><i class="fas fa-sign-out-alt"></i> Voltar</a>
</div>

    <div class="content" id="content">
        <div class="header">
            <h1>Lista de Webhooks</h1>
            <p>Gerencie todas as integrações de webhooks</p>
        </div>

        <div class="row stats-cards mb-4">
            <div class="col-6 col-md-3 mb-3">
                <div class="card bg-success text-white">
                    <div class="card-body">
                        <h5 class="card-title">Total de Webhooks</h5>
                        <p class="card-text"><?php echo $counts['total']; ?></p>
                    </div>
                </div>
            </div>
            <div class="col-6 col-md-3 mb-3">
                <div class="card bg-info text-white">
                    <div class="card-body">
                        <h5 class="card-title">Com IP Adicionado</h5>
                        <p class="card-text"><?php echo $counts['ip_added']; ?></p>
                    </div>
                </div>
            </div>
            <div class="col-6 col-md-3 mb-3">
                <div class="card bg-warning text-white">
                    <div class="card-body">
                        <h5 class="card-title">IP Pendente</h5>
                        <p class="card-text"><?php echo $counts['ip_pending']; ?></p>
                    </div>
                </div>
            </div>
            <div class="col-6 col-md-3 mb-3">
                <div class="card bg-primary text-white">
                    <div class="card-body">
                        <h5 class="card-title">Com URL Adicionada</h5>
                        <p class="card-text"><?php echo $counts['url_added']; ?></p>
                    </div>
                </div>
            </div>
            <div class="col-6 col-md-3 mb-3">
                <div class="card bg-danger text-white">
                    <div class="card-body">
                        <h5 class="card-title">URL Pendente</h5>
                        <p class="card-text"><?php echo $counts['url_pending']; ?></p>
                    </div>
                </div>
            </div>
        </div>

        <div class="search-bar mb-4">
            <form method="GET" action="">
                <div class="input-group">
                    <input type="text" name="search" class="form-control" placeholder="Buscar por client_id, nome ou user_id" value="<?php echo htmlspecialchars($search); ?>">
                    <button class="btn btn-success" type="submit">
                        <i class="fas fa-search"></i> Buscar
                    </button>
                </div>
                <div class="mt-3 d-flex flex-wrap justify-content-start">
                    <?php
                        $baseParams = ['search' => $search, 'page' => $page];
                        
                        $allUrl = '?' . http_build_query(array_merge($baseParams, ['ip_status' => 'all', 'url_status' => 'all']));
                        $ipAddedUrl = '?' . http_build_query(array_merge($baseParams, ['ip_status' => 'added', 'url_status' => 'all']));
                        $ipPendingUrl = '?' . http_build_query(array_merge($baseParams, ['ip_status' => 'pending', 'url_status' => 'all']));
                        $urlAddedUrl = '?' . http_build_query(array_merge($baseParams, ['ip_status' => 'all', 'url_status' => 'added']));
                        $urlPendingUrl = '?' . http_build_query(array_merge($baseParams, ['ip_status' => 'all', 'url_status' => 'pending']));
                    ?>
                    <a href="<?php echo $allUrl; ?>" class="btn btn-sm btn-outline-secondary me-2 mb-2 <?php echo ($ip_status == 'all' && $url_status == 'all') ? 'active' : ''; ?>">Todos</a>
                    <a href="<?php echo $ipAddedUrl; ?>" class="btn btn-sm btn-outline-info me-2 mb-2 <?php echo ($ip_status == 'added' && $url_status == 'all') ? 'active' : ''; ?>">Com IP</a>
                    <a href="<?php echo $ipPendingUrl; ?>" class="btn btn-sm btn-outline-warning me-2 mb-2 <?php echo ($ip_status == 'pending' && $url_status == 'all') ? 'active' : ''; ?>">IP Pendente</a>
                    <a href="<?php echo $urlAddedUrl; ?>" class="btn btn-sm btn-outline-primary me-2 mb-2 <?php echo ($ip_status == 'all' && $url_status == 'added') ? 'active' : ''; ?>">Com URL</a>
                    <a href="<?php echo $urlPendingUrl; ?>" class="btn btn-sm btn-outline-danger me-2 mb-2 <?php echo ($ip_status == 'all' && $url_status == 'pending') ? 'active' : ''; ?>">URL Pendente</a>
                </div>
            </form>
        </div>

        <div class="table-responsive d-none d-md-block">
            <table class="table table-striped table-hover">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>User ID</th>
                        <th>Client ID</th>
                        <th>Client Secret</th>
                        <th>Nome</th>
                        <th>Descrição</th>
                        <th>Criado em</th>
                        <th>Domínio</th>
                        <th>IP</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($keys)): ?>
                        <tr>
                            <td colspan="9" class="text-center">Nenhum webhook encontrado</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($keys as $key): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($key['id']); ?></td>
                                <td><?php echo htmlspecialchars($key['user_id']); ?></td>
                                <td><?php echo htmlspecialchars($key['client_id']); ?></td>
                                <td><?php echo htmlspecialchars($key['client_secret']); ?></td>
                                <td><?php echo htmlspecialchars($key['name']); ?></td>
                                <td><?php echo htmlspecialchars($key['description']); ?></td>
                                <td><?php echo htmlspecialchars($key['created_at']); ?></td>
                                <td class="<?php echo empty($key['domain']) ? 'status-danger' : 'status-primary'; ?>">
                                    <?php echo htmlspecialchars($key['domain'] ?: 'Pendente'); ?>
                                </td>
                                <td class="<?php echo empty($key['ip']) ? 'status-warning' : 'status-info'; ?>">
                                    <?php echo htmlspecialchars($key['ip'] ?: 'Pendente'); ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <div class="d-block d-md-none">
            <?php if (empty($keys)): ?>
                <div class="webhook-card text-center">
                    Nenhum webhook encontrado
                </div>
            <?php else: ?>
                <?php foreach ($keys as $key): ?>
                    <div class="webhook-card mb-3">
                        <div class="card-row">
                            <span class="card-label">ID:</span>
                            <span class="card-value"><?php echo htmlspecialchars($key['id']); ?></span>
                        </div>
                        <div class="card-row">
                            <span class="card-label">User ID:</span>
                            <span class="card-value"><?php echo htmlspecialchars($key['user_id']); ?></span>
                        </div>
                        <div class="card-row">
                            <span class="card-label">Client ID:</span>
                            <span class="card-value"><?php echo htmlspecialchars($key['client_id']); ?></span>
                        </div>
                        <div class="card-row">
                            <span class="card-label">Client Secret:</span>
                            <span class="card-value"><?php echo htmlspecialchars($key['client_secret']); ?></span>
                        </div>
                        <div class="card-row">
                            <span class="card-label">Nome:</span>
                            <span class="card-value"><?php echo htmlspecialchars($key['name']); ?></span>
                        </div>
                        <div class="card-row">
                            <span class="card-label">Descrição:</span>
                            <span class="card-value"><?php echo htmlspecialchars($key['description']); ?></span>
                        </div>
                        <div class="card-row">
                            <span class="card-label">Criado em:</span>
                            <span class="card-value"><?php echo htmlspecialchars($key['created_at']); ?></span>
                        </div>
                        <div class="card-row">
                            <span class="card-label">Domínio:</span>
                            <span class="card-value <?php echo empty($key['domain']) ? 'status-danger' : 'status-primary'; ?>">
                                <?php echo htmlspecialchars($key['domain'] ?: 'Pendente'); ?>
                            </span>
                        </div>
                        <div class="card-row">
                            <span class="card-label">IP:</span>
                            <span class="card-value <?php echo empty($key['ip']) ? 'status-warning' : 'status-info'; ?>">
                                <?php echo htmlspecialchars($key['ip'] ?: 'Pendente'); ?>
                            </span>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
        
        <nav>
            <ul class="pagination">
                <?php
                $queryString = http_build_query([
                    'search' => $search,
                    'ip_status' => $ip_status,
                    'url_status' => $url_status
                ]);
                ?>
                <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                    <li class="page-item <?php echo $i === $page ? 'active' : ''; ?>">
                        <a class="page-link" href="?page=<?php echo $i; ?>&<?php echo $queryString; ?>"><?php echo $i; ?></a>
                    </li>
                <?php endfor; ?>
            </ul>
        </nav>

        <div class="list-container">
            <h2>Pendências Rápidas</h2>
            <p class="text-muted">Listas rápidas para gerenciar webhooks incompletos.</p>
            <div class="row">
                <div class="col-12 col-md-6 mb-4">
                    <div class="card border-danger">
                        <div class="card-header bg-danger text-white">
                            <i class="fas fa-exclamation-triangle"></i> Webhooks com IP Pendente
                        </div>
                        <ul class="list-group list-group-flush">
                            <?php if (empty($filteredLists['ip_pending'])): ?>
                                <li class="list-group-item text-center text-muted">Nenhum webhook com IP pendente.</li>
                            <?php else: ?>
                                <?php foreach ($filteredLists['ip_pending'] as $item): ?>
                                    <li class="list-group-item d-flex justify-content-between align-items-center">
                                        <div>
                                            <strong>ID:</strong> <?php echo htmlspecialchars($item['id']); ?><br>
                                            <strong>Nome:</strong> <?php echo htmlspecialchars($item['name']); ?><br>
                                            <strong>Username:</strong> <?php echo htmlspecialchars($item['username']); ?>
                                        </div>
                                        <a href="?search=<?php echo htmlspecialchars($item['client_id']); ?>" class="btn btn-sm btn-outline-danger">Detalhes</a>
                                    </li>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </ul>
                    </div>
                </div>

                <div class="col-12 col-md-6 mb-4">
                    <div class="card border-warning">
                        <div class="card-header bg-warning text-dark">
                            <i class="fas fa-exclamation-triangle"></i> Webhooks com URL Pendente
                        </div>
                        <ul class="list-group list-group-flush">
                            <?php if (empty($filteredLists['url_pending'])): ?>
                                <li class="list-group-item text-center text-muted">Nenhum webhook com URL pendente.</li>
                            <?php else: ?>
                                <?php foreach ($filteredLists['url_pending'] as $item): ?>
                                    <li class="list-group-item d-flex justify-content-between align-items-center">
                                        <div>
                                            <strong>ID:</strong> <?php echo htmlspecialchars($item['id']); ?><br>
                                            <strong>Nome:</strong> <?php echo htmlspecialchars($item['name']); ?><br>
                                            <strong>Username:</strong> <?php echo htmlspecialchars($item['username']); ?>
                                        </div>
                                        <a href="?search=<?php echo htmlspecialchars($item['client_id']); ?>" class="btn btn-sm btn-outline-warning">Detalhes</a>
                                    </li>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </ul>
                    </div>
                </div>
                <div class="col-12 col-md-6 mb-4">
                    <div class="card border-info">
                        <div class="card-header bg-info text-white">
                            <i class="fas fa-info-circle"></i> Webhooks Apenas com IP
                        </div>
                        <ul class="list-group list-group-flush">
                            <?php if (empty($filteredLists['only_ip'])): ?>
                                <li class="list-group-item text-center text-muted">Nenhum webhook com apenas IP.</li>
                            <?php else: ?>
                                <?php foreach ($filteredLists['only_ip'] as $item): ?>
                                    <li class="list-group-item d-flex justify-content-between align-items-center">
                                        <div>
                                            <strong>ID:</strong> <?php echo htmlspecialchars($item['id']); ?><br>
                                            <strong>Nome:</strong> <?php echo htmlspecialchars($item['name']); ?><br>
                                            <strong>Username:</strong> <?php echo htmlspecialchars($item['username']); ?>
                                        </div>
                                        <a href="?search=<?php echo htmlspecialchars($item['client_id']); ?>" class="btn btn-sm btn-outline-info">Detalhes</a>
                                    </li>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </ul>
                    </div>
                </div>
                <div class="col-12 col-md-6 mb-4">
                    <div class="card border-primary">
                        <div class="card-header bg-primary text-white">
                            <i class="fas fa-info-circle"></i> Webhooks Apenas com URL
                        </div>
                        <ul class="list-group list-group-flush">
                            <?php if (empty($filteredLists['only_url'])): ?>
                                <li class="list-group-item text-center text-muted">Nenhum webhook com apenas URL.</li>
                            <?php else: ?>
                                <?php foreach ($filteredLists['only_url'] as $item): ?>
                                    <li class="list-group-item d-flex justify-content-between align-items-center">
                                        <div>
                                            <strong>ID:</strong> <?php echo htmlspecialchars($item['id']); ?><br>
                                            <strong>Nome:</strong> <?php echo htmlspecialchars($item['name']); ?><br>
                                            <strong>Username:</strong> <?php echo htmlspecialchars($item['username']); ?>
                                        </div>
                                        <a href="?search=<?php echo htmlspecialchars($item['client_id']); ?>" class="btn btn-sm btn-outline-primary">Detalhes</a>
                                    </li>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </ul>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        document.getElementById('toggleSidebar').addEventListener('click', function() {
            document.getElementById('sidebar').classList.toggle('active');
            document.getElementById('sidebarBackdrop').classList.toggle('active');
        });

        document.getElementById('sidebarBackdrop').addEventListener('click', function() {
            document.getElementById('sidebar').classList.remove('active');
            this.classList.remove('active');
        });

        document.querySelectorAll('.sidebar a').forEach(link => {
            link.addEventListener('click', function() {
                if (window.innerWidth <= 767) {
                    document.getElementById('sidebar').classList.remove('active');
                    document.getElementById('sidebarBackdrop').classList.remove('active');
                }
            });
        });
    </script>
</body>
</html>