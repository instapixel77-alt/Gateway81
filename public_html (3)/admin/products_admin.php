<?php
session_start();
require __DIR__ . '/../vendor/autoload.php';

use Dotenv\Dotenv;

$dotenv = Dotenv::createImmutable(__DIR__ . '/../');
$dotenv->load();

// URL BASE do produto (Adapte conforme necessário)
// Por exemplo, se seus produtos são acessíveis em https://seusite.com/checkout.php?link=CHCKLINK
$product_base_url = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? "https" : "http") . "://" . $_SERVER['HTTP_HOST'] . "/checkout.php?link=";


// Database connection
try {
    $pdo = new PDO("mysql:host={$_ENV['DB_HOST']};dbname={$_ENV['DB_NAME']};charset=utf8mb4", 
                $_ENV['DB_USER'], $_ENV['DB_PASS']);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    die("Erro de Conexão com o Banco de Dados: " . $e->getMessage());
}

// Check admin
if (!isset($_SESSION['user_id'])) {
    header('Location: ../login.php');
    exit;
}

$stmt = $pdo->prepare("SELECT role FROM users WHERE id = ?");
$stmt->execute([$_SESSION['user_id']]);
$user = $stmt->fetch();

if (!$user || $user['role'] !== 'ADMIN') {
    header('Location: ../index.php');
    exit;
}

// Handle product editing
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['edit_product'])) {
    $productId = $_POST['product_id'];
    $name = trim($_POST['name']);
    $description = trim($_POST['description']);
    $price = (float)$_POST['price'];
    $category = trim($_POST['category']);
    $status = $_POST['status'];
    $digitalDownloadLink = trim($_POST['digital_download_link']);
    
    // NOTA: É recomendado usar um valor padrao ou 'NULL' no banco se o link for vazio
    $digitalDownloadLink = !empty($digitalDownloadLink) ? $digitalDownloadLink : null;
    
    $stmt = $pdo->prepare("UPDATE products SET name = ?, description = ?, price = ?, category = ?, status = ?, digital_download_link = ? WHERE id = ?");
    $stmt->execute([$name, $description, $price, $category, $status, $digitalDownloadLink, $productId]);
    
    header('Location: products_admin.php?success=1');
    exit;
}

// Delete product
if (isset($_GET['delete'])) {
    $stmt = $pdo->prepare("DELETE FROM products WHERE id = ?");
    $stmt->execute([$_GET['delete']]);
    header('Location: products_admin.php?deleted=1');
    exit;
}

// Get product for editing
$editProduct = null;
if (isset($_GET['edit'])) {
    $stmt = $pdo->prepare("SELECT * FROM products WHERE id = ?");
    $stmt->execute([$_GET['edit']]);
    $editProduct = $stmt->fetch(PDO::FETCH_ASSOC);
    // Remove o 'edit' da URL para fechar o modal no refresh (em caso de erro ou cancelamento)
    // if (!$editProduct) { header('Location: products_admin.php'); exit; }
}

// Pagination and filters
$limit = 20;
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$offset = ($page - 1) * $limit;

$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$status_filter = isset($_GET['status_filter']) ? $_GET['status_filter'] : 'all';
$user_filter = isset($_GET['user_filter']) ? trim($_GET['user_filter']) : '';

// Statistics
$statsQuery = "
    SELECT 
        COUNT(*) as total_products,
        SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) as active_products,
        SUM(CASE WHEN status = 'inactive' THEN 1 ELSE 0 END) as inactive_products,
        SUM(CASE WHEN status = 'draft' THEN 1 ELSE 0 END) as draft_products,
        AVG(price) as avg_price,
        SUM(price) as total_value
    FROM products
";
$statsStmt = $pdo->query($statsQuery);
$stats = $statsStmt->fetch(PDO::FETCH_ASSOC);

// Sales statistics
$salesQuery = "
    SELECT 
        COUNT(o.id) as total_sales,
        SUM(o.amount) as total_revenue,
        COUNT(DISTINCT o.product_id) as products_with_sales
    FROM orders o 
    WHERE o.status = 'paid'
";
$salesStmt = $pdo->query($salesQuery);
$salesStats = $salesStmt->fetch(PDO::FETCH_ASSOC);

// Top selling product
$topProductQuery = "
    SELECT p.name, COUNT(o.id) as sales_count, SUM(o.amount) as revenue
    FROM products p
    LEFT JOIN orders o ON p.id = o.product_id AND o.status = 'paid'
    GROUP BY p.id
    ORDER BY sales_count DESC
    LIMIT 1
";
$topProductStmt = $pdo->query($topProductQuery);
$topProduct = $topProductStmt->fetch(PDO::FETCH_ASSOC);

// Load products with filters
$query = "
    SELECT p.*, u.username, 
           COUNT(o.id) as total_sales,
           SUM(CASE WHEN o.status = 'paid' THEN o.net_amount ELSE 0 END) as revenue
    FROM products p 
    JOIN users u ON p.user_id = u.id 
    LEFT JOIN orders o ON p.id = o.product_id
    WHERE 1=1
";
$params = [];

if (!empty($search)) {
    $query .= " AND p.name LIKE :search";
    $params[':search'] = '%' . $search . '%';
}

if ($status_filter !== 'all') {
    $query .= " AND p.status = :status";
    $params[':status'] = $status_filter;
}

if (!empty($user_filter)) {
    $query .= " AND u.username LIKE :user_filter";
    $params[':user_filter'] = '%' . $user_filter . '%';
}

$query .= " GROUP BY p.id ORDER BY p.created_at DESC LIMIT :limit OFFSET :offset";

$stmt = $pdo->prepare($query);
$stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
foreach ($params as $key => $value) {
    $stmt->bindValue($key, $value, PDO::PARAM_STR);
}
$stmt->execute();
$products = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Count total products for pagination
$countQuery = "SELECT COUNT(DISTINCT p.id) FROM products p JOIN users u ON p.user_id = u.id WHERE 1=1";
$countParams = [];

if (!empty($search)) {
    $countQuery .= " AND p.name LIKE :search";
    $countParams[':search'] = '%' . $search . '%';
}

if ($status_filter !== 'all') {
    $countQuery .= " AND p.status = :status";
    $countParams[':status'] = $status_filter;
}

if (!empty($user_filter)) {
    $countQuery .= " AND u.username LIKE :user_filter";
    $countParams[':user_filter'] = '%' . $user_filter . '%';
}

$countStmt = $pdo->prepare($countQuery);
foreach ($countParams as $key => $value) {
    $countStmt->bindValue($key, $value, PDO::PARAM_STR);
}
$countStmt->execute();
$totalProducts = $countStmt->fetchColumn();
$totalPages = ceil($totalProducts / $limit);

function formatMoney($value) {
    return 'R$ ' . number_format($value ?? 0, 2, ',', '.');
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Admin - Gerenciar Produtos</title>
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

        /* Content Styles */
        .content {
            padding: 15px;
            transition: var(--transition);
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

        /* Stats Cards */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 15px;
            margin-bottom: 20px;
        }

        .stat-card {
            background: var(--card-bg);
            border-radius: 10px;
            padding: 15px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.3);
            border-left: 4px solid var(--neon-green);
            display: flex;
            flex-direction: column;
            justify-content: center;
        }
        
        .stat-card h5 {
            font-size: 0.8rem;
            color: #7f8c8d;
            margin-bottom: 5px;
            font-weight: 600;
        }

        .stat-card p {
            font-size: 1.1rem;
            font-weight: 700;
            color: var(--text-color);
            margin: 0;
        }

        /* Alert Messages */
        .alert-success {
            background-color: rgba(57, 255, 20, 0.1);
            border: 1px solid var(--neon-green);
            color: var(--neon-green);
            border-radius: 8px;
            padding: 10px 15px;
            margin-bottom: 15px;
        }

        .alert-danger {
            background-color: rgba(231, 76, 60, 0.1);
            border: 1px solid var(--danger-color);
            color: var(--danger-color);
            border-radius: 8px;
            padding: 10px 15px;
            margin-bottom: 15px;
        }

        /* Search Bar & Filters */
        .search-bar .form-control,
        .search-bar .form-select {
            background-color: var(--card-bg);
            color: var(--text-color);
            border: 1px solid rgba(57, 255, 20, 0.5);
            border-radius: 8px;
            padding: 10px;
            font-size: 0.9rem;
            box-shadow: 0 0 3px rgba(57, 255, 20, 0.3);
        }

        .search-bar .form-control:focus,
        .search-bar .form-select:focus {
            border-color: var(--neon-green);
            box-shadow: 0 0 0 0.25rem rgba(57, 255, 20, 0.5);
            background-color: var(--card-bg);
            color: var(--text-color);
        }

        .search-bar .form-control::placeholder {
            color: #a0a0a0;
            opacity: 0.8;
        }

        .search-bar .form-select {
            background-image: url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 16 16'%3e%3cpath fill='none' stroke='%2339FF14' stroke-linecap='round' stroke-linejoin='round' stroke-width='2' d='m2 5 6 6 6-6'/%3e%3c/svg%3e");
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

        /* Table Styles */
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

        /* Product Card - Mobile */
        .product-card {
            background: var(--card-bg);
            border-left: 4px solid var(--neon-green);
            border-radius: 10px;
            padding: 15px;
            margin-bottom: 15px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.3);
        }

        .product-card .card-label {
            font-weight: 600;
            color: var(--neon-green);
        }

        .product-card .card-row {
            display: flex;
            justify-content: space-between;
            padding: 5px 0;
            border-bottom: 1px dashed rgba(255, 255, 255, 0.1);
        }

        .product-card .card-row:last-child {
            border-bottom: none;
        }
        
        .product-card .copy-link {
            word-break: break-all;
            font-size: 0.75rem;
        }

        /* Status Indicators */
        .status-active {
            color: var(--neon-green);
            font-weight: 600;
            text-shadow: 0 0 3px rgba(57, 255, 20, 0.5);
        }

        .status-inactive {
            color: var(--danger-color);
            font-weight: 600;
        }

        .status-draft {
            color: var(--warning-color);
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
            transition: var(--transition);
            border: none;
        }

        .btn-edit {
            background-color: var(--warning-color);
            color: white;
            box-shadow: 0 2px 5px rgba(243, 156, 18, 0.5);
        }

        .btn-edit:hover {
            background-color: #e67e22;
            color: white;
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(243, 156, 18, 0.7);
        }

        .btn-delete {
            background-color: var(--danger-color);
            color: white;
            box-shadow: 0 2px 5px rgba(231, 76, 60, 0.5);
        }

        .btn-delete:hover {
            background-color: #c0392b;
            color: white;
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(231, 76, 60, 0.7);
        }

        .btn-info {
            background-color: var(--info-color);
            color: white;
            box-shadow: 0 2px 5px rgba(52, 152, 219, 0.5);
        }

        .btn-info:hover {
            background-color: #2980b9;
            color: white;
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(52, 152, 219, 0.7);
        }
        
        /* Copy Button in Table/Card */
        .copy-link-btn {
            background: none;
            border: none;
            color: var(--neon-green);
            margin-left: 5px;
            padding: 0;
            transition: color 0.2s;
        }
        
        .copy-link-btn:hover {
            color: #2ec910;
        }

        /* Pagination */
        .pagination .page-link {
            background-color: var(--card-bg);
            color: var(--text-color);
            border-color: var(--neon-green);
            box-shadow: var(--neon-green-shadow);
            transition: var(--transition);
        }

        .pagination .page-item.active .page-link,
        .pagination .page-link:hover {
            background-color: var(--neon-green);
            color: var(--dark-bg);
            border-color: var(--neon-green);
            box-shadow: 0 0 8px #39FF14, 0 0 16px #39FF14;
        }

        .pagination .page-link:focus {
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
            background-color: #331f24;
            border-bottom-color: var(--danger-color);
            color: white;
        }

        .modal-header.edit-header {
            background-color: #1f2833;
            border-bottom-color: var(--neon-green);
        }

        .modal-header .btn-close {
            filter: invert(1);
        }

        .modal-footer {
            border-top-color: #333;
        }

        .form-control, .form-select, .form-control:focus, .form-select:focus {
            background-color: var(--card-bg);
            color: var(--text-color);
            border-color: var(--neon-green);
        }

        /* Top Product Card */
        .highlight-card {
            background: var(--card-bg);
            color: var(--text-color);
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 20px;
            box-shadow: 0 4px 10px rgba(0,0,0,0.3);
            border-left: 4px solid var(--neon-green);
        }

        .highlight-card h4 {
            font-weight: 600;
            font-size: 1rem;
            color: var(--neon-green);
            text-shadow: 0 0 5px rgba(57, 255, 20, 0.3);
        }

        .highlight-card p {
            font-size: 1.2rem;
            font-weight: 700;
            margin: 0;
        }

        /* Media Queries for larger screens */
        @media (min-width: 768px) {
            .sidebar {
                width: 250px;
                left: 0;
            }

            .toggle-btn {
                display: none;
            }

            .content {
                margin-left: 250px;
            }

            .stats-grid {
                grid-template-columns: repeat(4, 1fr);
            }

            .table-responsive {
                display: block;
            }

            .product-card {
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
    <a href="products_admin.php" class="active"><i class="fas fa-box"></i> Produtos</a>
    <a href="documents_list.php"><i class="fas fa-file-alt"></i> Documentos</a>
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
            <h1><i class="fas fa-box me-2"></i> Gerenciar Produtos</h1>
            <p>Visualize e administre todos os produtos cadastrados na plataforma</p>
        </div>

        <?php if (isset($_GET['success'])): ?>
            <div class="alert alert-success">
                <i class="fas fa-check-circle me-2"></i>Produto atualizado com sucesso!
            </div>
        <?php endif; ?>

        <?php if (isset($_GET['deleted'])): ?>
            <div class="alert alert-danger">
                <i class="fas fa-trash me-2"></i>Produto removido com sucesso!
            </div>
        <?php endif; ?>

        <div class="stats-grid">
            <div class="stat-card">
                <h5>Total de Produtos</h5>
                <p><?= $stats['total_products'] ?></p>
            </div>
            <div class="stat-card">
                <h5>Produtos Ativos</h5>
                <p><?= $stats['active_products'] ?></p>
            </div>
            <div class="stat-card">
                <h5>Produtos Inativos</h5>
                <p><?= $stats['inactive_products'] ?></p>
            </div>
            <div class="stat-card">
                <h5>Rascunhos</h5>
                <p><?= $stats['draft_products'] ?></p>
            </div>
            <div class="stat-card">
                <h5>Preço Médio</h5>
                <p><?= formatMoney($stats['avg_price']) ?></p>
            </div>
            <div class="stat-card">
                <h5>Valor Total</h5>
                <p><?= formatMoney($stats['total_value']) ?></p>
            </div>
            <div class="stat-card">
                <h5>Total de Vendas</h5>
                <p><?= $salesStats['total_sales'] ?></p>
            </div>
            <div class="stat-card">
                <h5>Receita Total</h5>
                <p><?= formatMoney($salesStats['total_revenue']) ?></p>
            </div>
        </div>

        <?php if ($topProduct && $topProduct['sales_count'] > 0): ?>
            <div class="highlight-card mb-4">
                <h4>Produto Mais Vendido 🏆</h4>
                <p><?= htmlspecialchars($topProduct['name']) ?>: <?= $topProduct['sales_count'] ?> vendas (<?= formatMoney($topProduct['revenue']) ?>)</p>
            </div>
        <?php endif; ?>

        <div class="search-bar mb-4">
            <form method="get" action="">
                <div class="row g-2">
                    <div class="col-md-4 col-12">
                        <input type="text" name="search" class="form-control" placeholder="Buscar por produto" value="<?= htmlspecialchars($search) ?>">
                    </div>
                    <div class="col-md-3 col-6">
                        <select name="status_filter" class="form-select">
                            <option value="all">Todos os Status</option>
                            <option value="active" <?= $status_filter == 'active' ? 'selected' : '' ?>>Ativo</option>
                            <option value="inactive" <?= $status_filter == 'inactive' ? 'selected' : '' ?>>Inativo</option>
                            <option value="draft" <?= $status_filter == 'draft' ? 'selected' : '' ?>>Rascunho</option>
                        </select>
                    </div>
                    <div class="col-md-3 col-6">
                        <input type="text" name="user_filter" class="form-control" placeholder="Filtrar por usuário" value="<?= htmlspecialchars($user_filter) ?>">
                    </div>
                    <div class="col-md-2 col-12">
                        <button class="btn btn-success w-100" type="submit">
                            <i class="fas fa-filter"></i> Filtrar
                        </button>
                    </div>
                </div>
            </form>
        </div>

        <div class="table-responsive d-none d-md-block">
            <table class="table table-striped table-hover">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Produto</th>
                        <th>Usuário</th>
                        <th>Preço</th>
                        <th>Status</th>
                        <th>Vendas</th>
                        <th>Receita</th>
                        <th>Link Checkout</th>
                        <th>Ações</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($products)): ?>
                        <tr>
                            <td colspan="9" class="text-center">Nenhum produto encontrado com os filtros aplicados.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($products as $product): 
                            $full_checkout_url = $product_base_url . htmlspecialchars($product['checkout_link']);
                        ?>
                            <tr>
                                <td><?= $product['id'] ?></td>
                                <td>
                                    <strong><?= htmlspecialchars($product['name']) ?></strong>
                                    <?php if ($product['image_url']): ?>
                                        <br><small class="text-muted"><i class="fas fa-image"></i> Com imagem</small>
                                    <?php endif; ?>
                                    <?php if ($product['digital_download_link']): ?>
                                        <br><small class="text-info"><i class="fas fa-download"></i> Download</small>
                                    <?php endif; ?>
                                </td>
                                <td><?= htmlspecialchars($product['username']) ?></td>
                                <td><?= formatMoney($product['price']) ?></td>
                                <td>
                                    <span class="status-<?= $product['status'] ?>">
                                        <?= strtoupper($product['status']) ?>
                                    </span>
                                </td>
                                <td><?= $product['total_sales'] ?></td>
                                <td><?= formatMoney($product['revenue']) ?></td>
                                <td>
                                    <small class="d-inline-flex align-items-center">
                                        <code id="checkout-link-<?= $product['id'] ?>" class="me-1">
                                            <?= htmlspecialchars($product['checkout_link']) ?>
                                        </code>
                                        <button type="button" class="copy-link-btn" 
                                                data-link="<?= $full_checkout_url ?>"
                                                onclick="copyToClipboard(this, '<?= $product['id'] ?>')">
                                            <i class="fas fa-copy"></i>
                                        </button>
                                    </small>
                                </td>
                                <td>
                                    <a href="?edit=<?= $product['id'] ?>" class="btn btn-sm btn-warning me-1">
                                        <i class="fas fa-edit"></i>
                                    </a>
                                    <button class="btn btn-sm btn-danger" 
                                            data-bs-toggle="modal" data-bs-target="#deleteModal" 
                                            data-product-id="<?= $product['id'] ?>"
                                            data-product-name="<?= htmlspecialchars($product['name']) ?>">
                                        <i class="fas fa-trash"></i>
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <div class="d-block d-md-none">
            <?php if (empty($products)): ?>
                <div class="product-card text-center">
                    Nenhum produto encontrado com os filtros aplicados.
                </div>
            <?php else: ?>
                <?php foreach ($products as $product): 
                    $full_checkout_url = $product_base_url . htmlspecialchars($product['checkout_link']);
                ?>
                    <div class="product-card mb-3">
                        <div class="card-row">
                            <span class="card-label">ID:</span>
                            <span class="card-value"><?= $product['id'] ?></span>
                        </div>
                        <div class="card-row">
                            <span class="card-label">Produto:</span>
                            <span class="card-value"><?= htmlspecialchars($product['name']) ?></span>
                        </div>
                        <div class="card-row">
                            <span class="card-label">Usuário:</span>
                            <span class="card-value"><?= htmlspecialchars($product['username']) ?></span>
                        </div>
                        <div class="card-row">
                            <span class="card-label">Preço:</span>
                            <span class="card-value"><?= formatMoney($product['price']) ?></span>
                        </div>
                        <div class="card-row">
                            <span class="card-label">Status:</span>
                            <span class="card-value status-<?= $product['status'] ?>">
                                <?= strtoupper($product['status']) ?>
                            </span>
                        </div>
                        <div class="card-row">
                            <span class="card-label">Vendas:</span>
                            <span class="card-value"><?= $product['total_sales'] ?></span>
                        </div>
                        <div class="card-row">
                            <span class="card-label">Receita:</span>
                            <span class="card-value"><?= formatMoney($product['revenue']) ?></span>
                        </div>
                        <div class="card-row" style="flex-direction: column;">
                            <span class="card-label mb-1">Link de Checkout:</span>
                            <div class="d-flex align-items-center">
                                <span class="copy-link text-truncate me-2" id="checkout-link-mobile-<?= $product['id'] ?>"><?= $full_checkout_url ?></span>
                                <button type="button" class="copy-link-btn flex-shrink-0" 
                                        data-link="<?= $full_checkout_url ?>"
                                        onclick="copyToClipboard(this, 'mobile-<?= $product['id'] ?>')">
                                    <i class="fas fa-copy"></i>
                                </button>
                            </div>
                        </div>
                        <div class="d-flex mt-3">
                            <a href="?edit=<?= $product['id'] ?>" class="btn-action btn-edit me-2">
                                <i class="fas fa-edit"></i> Editar
                            </a>
                            <button class="btn-action btn-delete"
                                    data-bs-toggle="modal" data-bs-target="#deleteModal" 
                                    data-product-id="<?= $product['id'] ?>"
                                    data-product-name="<?= htmlspecialchars($product['name']) ?>">
                                <i class="fas fa-trash"></i> Excluir
                            </button>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <nav>
            <ul class="pagination">
                <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                    <li class="page-item <?= $i === $page ? 'active' : '' ?>">
                        <a class="page-link" href="?page=<?= $i ?>&search=<?= urlencode($search) ?>&status_filter=<?= urlencode($status_filter) ?>&user_filter=<?= urlencode($user_filter) ?>"><?= $i ?></a>
                    </li>
                <?php endfor; ?>
            </ul>
        </nav>
    </div>

    <?php if ($editProduct): ?>
    <div class="modal fade show" id="editModal" tabindex="-1" style="display: block; background: rgba(0,0,0,0.8);">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header edit-header">
                    <h5 class="modal-title"><i class="fas fa-edit me-2"></i>Editar Produto</h5>
                    <a href="products_admin.php" class="btn-close"></a>
                </div>
                <form method="POST">
                    <div class="modal-body">
                        <input type="hidden" name="edit_product" value="1">
                        <input type="hidden" name="product_id" value="<?= $editProduct['id'] ?>">
                        
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Nome do Produto</label>
                                    <input type="text" name="name" class="form-control" value="<?= htmlspecialchars($editProduct['name']) ?>" required>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Preço</label>
                                    <input type="number" name="price" class="form-control" step="0.01" value="<?= $editProduct['price'] ?>" required>
                                </div>
                            </div>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Descrição</label>
                            <textarea name="description" class="form-control" rows="3"><?= htmlspecialchars($editProduct['description']) ?></textarea>
                        </div>
                        
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Categoria</label>
                                    <input type="text" name="category" class="form-control" value="<?= htmlspecialchars($editProduct['category']) ?>">
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Status</label>
                                    <select name="status" class="form-select">
                                        <option value="active" <?= $editProduct['status'] == 'active' ? 'selected' : '' ?>>Ativo</option>
                                        <option value="inactive" <?= $editProduct['status'] == 'inactive' ? 'selected' : '' ?>>Inativo</option>
                                        <option value="draft" <?= $editProduct['status'] == 'draft' ? 'selected' : '' ?>>Rascunho</option>
                                    </select>
                                </div>
                            </div>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Link de Download Digital</label>
                            <input type="url" name="digital_download_link" class="form-control" value="<?= htmlspecialchars($editProduct['digital_download_link']) ?>" placeholder="https://exemplo.com/download/produto.zip">
                            <small class="form-text text-muted">Opcional: Link para download automático após pagamento</small>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <a href="products_admin.php" class="btn btn-secondary">Cancelar</a>
                        <button type="submit" class="btn btn-success">
                            <i class="fas fa-save me-2"></i>Salvar Alterações
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <div class="modal fade" id="deleteModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-trash me-2"></i>Confirmar Exclusão</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p>Tem certeza que deseja excluir o produto <strong id="productName"></strong>?</p>
                    <p class="text-danger">Esta ação não pode ser desfeita e irá remover todos os dados associados a este produto.</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <a href="#" id="confirmDeleteBtn" class="btn btn-danger">Excluir Produto</a>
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
                document.getElementById('sidebar').classList.remove('active');
                document.getElementById('sidebarBackdrop').classList.remove('active');
            });
        });

        const deleteModal = document.getElementById('deleteModal');
        if (deleteModal) {
            deleteModal.addEventListener('show.bs.modal', function (event) {
                const button = event.relatedTarget;
                const productId = button.getAttribute('data-product-id');
                const productName = button.getAttribute('data-product-name');
                
                document.getElementById('productName').textContent = productName;
                document.getElementById('confirmDeleteBtn').href = '?delete=' + productId;
            });
        }
        
        // Função para copiar para a área de transferência
        function copyToClipboard(button, idSuffix) {
            const link = button.getAttribute('data-link');
            navigator.clipboard.writeText(link).then(() => {
                const originalContent = button.innerHTML;
                button.innerHTML = '<i class="fas fa-check"></i> Copiado!';
                setTimeout(() => {
                    button.innerHTML = originalContent;
                }, 1500);
            }).catch(err => {
                console.error('Falha ao copiar: ', err);
                alert('Erro ao copiar o link. Tente manualmente: ' + link);
            });
        }
    </script>
</body>
</html>