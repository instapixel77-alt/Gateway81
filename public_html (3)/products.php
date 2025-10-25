<?php
session_start();

require __DIR__ . '/vendor/autoload.php';

use Dotenv\Dotenv;

try {
    $dotenv = Dotenv::createImmutable(__DIR__ . '/');
    $dotenv->load();
} catch (Exception $e) {
    die("Erro ao carregar o arquivo de ambiente: " . $e->getMessage());
}

// Database connection
try {
    $dbHost = $_ENV['DB_HOST'] ?? null;
    $dbName = $_ENV['DB_NAME'] ?? null;
    $dbUser = $_ENV['DB_USER'] ?? null;
    $dbPass = $_ENV['DB_PASS'] ?? null;

    if (!$dbHost || !$dbName || !$dbUser) {
        throw new Exception("Variáveis de ambiente do banco de dados não estão configuradas corretamente.");
    }

    $dsn = "mysql:host=$dbHost;dbname=$dbName;charset=utf8mb4";
    $pdo = new PDO($dsn, $dbUser, $dbPass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec("SET time_zone = '-03:00'");
    $pdo->exec("SET sql_mode = ''");
} catch (PDOException $e) {
    die("Erro ao conectar ao banco de dados: " . $e->getMessage());
} catch (Exception $e) {
    die("Erro de configuração: " . $e->getMessage());
}

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$user_id = $_SESSION['user_id'];

// Fetch user details
$query = "SELECT id, username, email, role, balance FROM users WHERE id = :user_id";
$stmt = $pdo->prepare($query);
$stmt->execute([':user_id' => $user_id]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$user) {
    header('Location: login.php');
    exit;
}

// Check if user has API credentials
$stmt = $pdo->prepare("SELECT * FROM users_integration_keys WHERE user_id = ? LIMIT 1");
$stmt->execute([$user_id]);
$userCredentials = $stmt->fetch(PDO::FETCH_ASSOC);

$hasCredentials = !empty($userCredentials);

// Upload directory
$uploadDir = __DIR__ . '/uploads/products/';
if (!is_dir($uploadDir)) {
    mkdir($uploadDir, 0755, true);
}

$success = '';
$error = '';
$editProduct = null;

// Process credentials creation
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_credentials'])) {
    $name = trim($_POST['credential_name'] ?? '');
    $description = trim($_POST['credential_description'] ?? '');
    $domain = trim($_POST['domain'] ?? '');
    
    if (empty($name) || empty($domain)) {
        $error = "Nome e domínio são obrigatórios para criar credenciais!";
    } else {
        try {
            // Generate credentials
            $clientId = $user['username'] . '_' . mt_rand(1000000000, 9999999999);
            $clientSecret = bin2hex(random_bytes(32));
            
            $stmt = $pdo->prepare("INSERT INTO users_integration_keys (user_id, client_id, client_secret, name, description, domain, created_at) VALUES (?, ?, ?, ?, ?, ?, NOW())");
            $stmt->execute([$user_id, $clientId, $clientSecret, $name, $description, $domain]);
            
            $success = "Credenciais criadas com sucesso!";
            
            // Reload credentials
            $stmt = $pdo->prepare("SELECT * FROM users_integration_keys WHERE user_id = ? LIMIT 1");
            $stmt->execute([$user_id]);
            $userCredentials = $stmt->fetch(PDO::FETCH_ASSOC);
            $hasCredentials = true;
            
        } catch (Exception $e) {
            $error = "Erro ao criar credenciais: " . $e->getMessage();
        }
    }
}

// Process form
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $hasCredentials) {
    $name = trim($_POST['name'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $price = (float)($_POST['price'] ?? 0);
    $category = trim($_POST['category'] ?? '');
    $status = $_POST['status'] ?? 'active';
    $digitalDownloadLink = trim($_POST['digital_download_link'] ?? '');
    $action = $_POST['action'] ?? 'create';
    $product_id = $_POST['product_id'] ?? null;

    if (empty($name) || $price <= 0) {
        $error = "Nome e preço são obrigatórios!";
    } else {
        $imageUrl = null;
        
        // Handle image upload
        if (isset($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
            $ext = strtolower(pathinfo($_FILES['image']['name'], PATHINFO_EXTENSION));
            if (in_array($ext, ['jpg', 'jpeg', 'png', 'gif'])) {
                $fileName = uniqid() . '.' . $ext;
                if (move_uploaded_file($_FILES['image']['tmp_name'], $uploadDir . $fileName)) {
                    $imageUrl = 'uploads/products/' . $fileName;
                }
            }
        } elseif ($action === 'update') {
            $imageUrl = $_POST['current_image'] ?? null;
        }

        try {
            if ($action === 'create') {
                $checkoutLink = uniqid() . '-' . bin2hex(random_bytes(4));
                $stmt = $pdo->prepare("INSERT INTO products (user_id, name, description, price, image_url, category, status, checkout_link, digital_download_link) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $stmt->execute([$user_id, $name, $description, $price, $imageUrl, $category, $status, $checkoutLink, $digitalDownloadLink]);
                $success = "Produto criado!";
            } else {
                $stmt = $pdo->prepare("UPDATE products SET name = ?, description = ?, price = ?, image_url = ?, category = ?, status = ?, digital_download_link = ? WHERE id = ? AND user_id = ?");
                $stmt->execute([$name, $description, $price, $imageUrl, $category, $status, $digitalDownloadLink, $product_id, $user_id]);
                $success = "Produto atualizado!";
            }
            header("Location: products.php?success=" . urlencode($success));
            exit;
        } catch (Exception $e) {
            $error = "Erro: " . $e->getMessage();
        }
    }
}

// Edit product
if (isset($_GET['edit'])) {
    $stmt = $pdo->prepare("SELECT * FROM products WHERE id = ? AND user_id = ?");
    $stmt->execute([$_GET['edit'], $user_id]);
    $editProduct = $stmt->fetch(PDO::FETCH_ASSOC);
}

// Delete product
if (isset($_GET['delete'])) {
    $stmt = $pdo->prepare("DELETE FROM products WHERE id = ? AND user_id = ?");
    $stmt->execute([$_GET['delete'], $user_id]);
    header('Location: products.php?success=' . urlencode('Produto removido!'));
    exit;
}

// Success message
if (isset($_GET['success'])) {
    $success = $_GET['success'];
}

// Load user products
$stmt = $pdo->prepare("
    SELECT p.*, 
           COUNT(o.id) as sales,
           SUM(CASE WHEN o.status = 'paid' THEN o.net_amount ELSE 0 END) as revenue
    FROM products p 
    LEFT JOIN orders o ON p.id = o.product_id
    WHERE p.user_id = ?
    GROUP BY p.id
    ORDER BY p.created_at DESC
");
$stmt->execute([$user_id]);
$products = $stmt->fetchAll(PDO::FETCH_ASSOC);

function formatMoney($value) {
    return 'R$ ' . number_format($value ?? 0, 2, ',', '.');
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Meus Produtos</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Orbitron:wght@400;500;600;700;800&family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
/* Paleta de Cores e Fontes - Tema NEON ADMIN (Sincronizada - V25) */
:root {
    /* --- FUNDO E BASE (Preto Absoluto) --- */
    --dark-bg: #000000; /* Preto Absoluto */
    --card-bg: #0A0A0A; /* Fundo de Cartão/Elemento */
    --border-color-neon: #151515; /* Borda quase preta */
    
    /* --- CORES NEON PRINCIPAIS (Rosa Dominante) --- */
    --primary-neon-green: #FF10F0; /* TROCADO: Rosa Choque / Magenta */
    --secondary-neon-blue: #00FFFF; /* Ciano/Azul Elétrico */
    --accent-purple: #FF10F0; /* Rosa Choque / Magenta */
    
    /* --- TEXTO E ESTADOS --- */
    --text-light: #F0F0F0; /* Branco Sujo */
    --text-muted: #555555; /* Cinza escuro */
    --danger-neon: #FF4D4D; /* Vermelho Neon */
    --warning-neon: #FFFF00; /* Amarelo Elétrico / Limão (Padrão Admin) */
    
    /* --- RGB para Efeitos de Sombra/Brilho (Glow) --- */
    --primary-rgb: 255, 16, 240; /* RGB para o Magenta/Roxo Neon (Rosa!) */
    --secondary-rgb: 0, 255, 255; /* RGB para o Azul/Ciano Elétrico */
    --body-bg-rgb: 0, 0, 0; /* RGB para Fundo Absoluto Preto */
    --dark-bg-rgb: 10, 10, 10; /* RGB para Fundo de Cartão/Elemento */
    --light-rgb: 240, 240, 240; /* RGB para o Branco Sujo (text-light) */

    /* --- COMPONENTES --- */
    --form-control-bg: #000000; /* Fundo para campos de formulário - Preto */
    --border-color: rgba(255, 255, 255, 0.05); /* Borda muito suave e escura */
    --menu-bg-color: #0A0A0A; /* Fundo para menus de navegação */
}
        body, .form-check-label, .btn, .card-title, .modal-title {
            font-family: 'Poppins', sans-serif !important;
        }

        h1, h2, h3, h4, h5, h6 {
            font-family: 'Orbitron', sans-serif !important;
        }
        
        body {
            background-color: var(--dark-bg) !important;
            color: var(--text-light) !important;
            min-height: 100vh;
            font-size: 0.9rem;
        }
        
        /* Botão de voltar */
        .back-button {
            position: fixed;
            top: 20px;
            left: 20px;
            z-index: 1000;
            background: var(--card-bg);
            color: var(--primary-neon-green);
            border: 1px solid var(--border-color-neon);
            border-radius: 50%;
            width: 50px;
            height: 50px;
            display: flex;
            align-items: center;
            justify-content: center;
            text-decoration: none;
            transition: all 0.3s ease;
            box-shadow: 0 0 15px rgba(0, 240, 160, 0.3);
        }
        
        .back-button:hover {
            background: var(--primary-neon-green);
            color: var(--dark-bg);
            transform: translateY(-2px);
            box-shadow: 0 0 20px rgba(0, 240, 160, 0.6);
        }
        
        .navbar {
            background-color: rgba(26, 26, 48, 0.6);
            backdrop-filter: blur(10px);
            border-bottom: 1px solid var(--border-color-neon);
            box-shadow: 0 2px 4px rgba(0,0,0,0.3);
            padding: 1rem;
        }

        .secure-badge {
            color: var(--primary-neon-green);
            font-size: 0.8rem;
            font-weight: 500;
        }
        
        .container {
            max-width: 1000px;
            margin-top: 2rem;
            padding: 0 1rem;
        }
        
        .header {
            background-color: rgba(26, 26, 48, 0.8);
            border: 1px solid var(--border-color-neon);
            backdrop-filter: blur(5px);
            padding: 2rem;
            border-radius: 12px;
            margin-bottom: 2rem;
            text-align: center;
        }
        
        .header h1 {
            color: var(--primary-neon-green);
            font-weight: 700;
            margin: 0;
            font-size: 2rem;
        }
        
        .header p {
            font-size: 1rem;
            color: var(--text-muted);
            margin-bottom: 0;
        }
        
        .form-section, .products-section {
            background-color: rgba(26, 26, 48, 0.8);
            border: 1px solid var(--border-color-neon);
            backdrop-filter: blur(5px);
            border-radius: 12px;
            padding: 2rem;
            margin-bottom: 2rem;
        }
        
        .form-section h3, .products-section h3 {
            color: var(--secondary-neon-blue);
            font-size: 1.5rem;
            font-weight: 600;
            margin-bottom: 1.5rem;
        }
        
        .form-control, .form-select {
            background-color: var(--form-control-bg);
            border: 1px solid var(--border-color-neon);
            color: var(--text-light);
            border-radius: 8px;
            font-size: 0.9rem;
            padding: 0.75rem 1rem;
        }
        
        .form-control:focus, .form-select:focus {
            background-color: var(--form-control-bg);
            border-color: var(--primary-neon-green);
            color: var(--text-light);
            box-shadow: 0 0 0 0.2rem rgba(0, 240, 160, 0.25);
        }
        
        .form-control::placeholder {
            color: var(--text-muted);
        }
        
        .btn-primary {
            background: linear-gradient(45deg, var(--secondary-neon-blue), var(--primary-neon-green));
            border: none;
            color: var(--dark-bg);
            font-weight: 600;
            padding: 0.75rem 1.5rem;
            border-radius: 8px;
            font-size: 0.9rem;
            transition: all 0.3s ease;
            box-shadow: 0 0 10px rgba(77, 124, 255, 0.4);
        }
        
        .btn-primary:hover {
            background: linear-gradient(45deg, var(--primary-neon-green), var(--secondary-neon-blue));
            transform: translateY(-2px);
            box-shadow: 0 0 15px rgba(0, 240, 160, 0.6);
        }

        .btn-secondary {
            background-color: var(--text-muted);
            border-color: var(--text-muted);
            color: var(--dark-bg);
        }

        .btn-secondary:hover {
            background-color: var(--border-color-neon);
            border-color: var(--border-color-neon);
            color: var(--text-light);
        }

        .btn-danger {
            background-color: var(--danger-neon);
            border-color: var(--danger-neon);
            color: var(--dark-bg);
        }

        .btn-danger:hover {
            background-color: #ff1a66;
            border-color: #ff1a66;
            color: var(--text-light);
        }

        .btn-sm {
            padding: 0.5rem 1rem;
            font-size: 0.8rem;
        }

        .product-card {
            background-color: rgba(26, 26, 48, 0.8);
            border: 1px solid var(--border-color-neon);
            backdrop-filter: blur(5px);
            border-radius: 12px;
            padding: 1rem;
            margin-bottom: 1.5rem;
            box-shadow: 0 4px 6px rgba(0,0,0,0.3);
            transition: all 0.3s ease;
        }

        .product-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 0 20px rgba(0, 240, 160, 0.4);
        }

        .product-card-body {
            display: flex;
            align-items: center;
            gap: 1rem;
        }
        
        .product-image-wrapper {
            width: 80px;
            height: 80px;
            flex-shrink: 0;
            border-radius: 8px;
            overflow: hidden;
            display: flex;
            align-items: center;
            justify-content: center;
            background-color: var(--form-control-bg);
            border: 1px solid var(--border-color-neon);
        }

        .product-image {
            max-width: 100%;
            max-height: 100%;
            object-fit: contain;
        }
        
        .product-info {
            flex-grow: 1;
        }
        
        .product-title {
            font-size: 1.1rem;
            font-weight: 600;
            margin-bottom: 0.25rem;
            color: var(--text-light);
        }
        
        .product-price {
            font-size: 1rem;
            color: var(--primary-neon-green);
            font-weight: 700;
        }

        .product-stats {
            display: flex;
            gap: 1rem;
            margin-top: 0.5rem;
        }

        .product-stat {
            font-size: 0.8rem;
            text-align: center;
            background-color: var(--form-control-bg);
            padding: 0.4rem 0.6rem;
            border-radius: 6px;
            border: 1px solid var(--border-color-neon);
        }

        .product-stat strong {
            display: block;
            font-size: 0.9rem;
            color: var(--text-light);
        }

        .product-stat small {
            color: var(--text-muted);
        }
        
        .product-actions {
            margin-top: 1rem;
            display: flex;
            gap: 0.5rem;
        }

        .link-group {
            background-color: var(--form-control-bg);
            border: 1px solid var(--border-color-neon);
            border-radius: 8px;
            padding: 0.5rem 1rem;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 1rem;
            font-size: 0.8rem;
            word-break: break-all;
        }

        .link-group span {
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
            color: var(--text-light);
        }

        .link-copy-btn {
            background-color: transparent;
            border: none;
            color: var(--text-muted);
            cursor: pointer;
            padding: 0;
            margin: 0;
            transition: color 0.2s ease;
        }

        .link-copy-btn:hover {
            color: var(--primary-neon-green);
        }
        
        .alert-success {
            background-color: rgba(0, 240, 160, 0.1);
            color: var(--primary-neon-green);
            border-color: var(--primary-neon-green);
        }
        
        .alert-danger {
            background-color: rgba(255, 77, 138, 0.1);
            color: var(--danger-neon);
            border-color: var(--danger-neon);
        }

        .alert-warning {
            background-color: rgba(166, 83, 248, 0.1);
            color: var(--accent-purple);
            border-color: var(--accent-purple);
        }
        
        .status-badge {
            font-size: 0.7rem;
            font-weight: 600;
            padding: 0.2em 0.6em;
            border-radius: 100px;
            text-transform: uppercase;
        }

        .status-active { 
            background-color: var(--primary-neon-green);
            color: var(--dark-bg);
        }
        .status-inactive { 
            background-color: var(--danger-neon);
            color: var(--dark-bg);
        }
        .status-draft { 
            background-color: var(--accent-purple);
            color: var(--dark-bg);
        }

        .form-label {
            font-weight: 500;
            margin-bottom: 0.25rem;
            color: var(--text-light);
        }

        .modal-content {
            background-color: var(--card-bg);
            border: 1px solid var(--border-color-neon);
            border-radius: 12px;
        }
        
        .modal-header {
            background: linear-gradient(90deg, rgba(var(--primary-rgb), 0.2) 0%, rgba(var(--secondary-rgb), 0.2) 100%);
            border-bottom: 1px solid var(--border-color-neon);
            color: var(--text-light);
        }
        
        .modal-body {
            color: var(--text-light);
        }
        
        .modal-footer {
            border-top: 1px solid var(--border-color-neon);
            background-color: var(--card-bg);
        }

        .btn-close {
            filter: invert(1) grayscale(100%) brightness(200%);
        }
        
        .toast-container {
            position: fixed;
            top: 20px;
            right: 20px;
            z-index: 1050;
        }
        
        .toast {
            background-color: var(--card-bg);
            border: 1px solid var(--border-color-neon);
            color: var(--text-light);
        }
        
        .toast-header {
            background-color: transparent;
            border-bottom: 1px solid var(--border-color-neon);
            color: var(--text-light);
        }
        
        .toast-body {
            font-size: 0.9rem;
        }

        .text-muted {
            color: var(--text-muted) !important;
        }

        hr {
            border-color: var(--border-color-neon);
            opacity: 1;
        }

        .form-text {
            color: var(--text-muted);
        }
    </style>
</head>
<body>
    <!-- Botão de voltar -->
    <a href="./" class="back-button" title="Voltar ao Dashboard">
        <i class="fas fa-arrow-left"></i>
    </a>

    <nav class="navbar navbar-expand-lg">
        <div class="container-fluid">
            <div class="ms-auto secure-badge">
                <i class="fas fa-shield-alt"></i>
                <span>Pagamento Seguro</span>
            </div>
        </div>
    </nav>

    <div class="container">
        <div class="header">
            <h1><i class="fas fa-box me-2"></i>Meus Produtos</h1>
            <p>Gerencie seus produtos, vendas e receita.</p>
        </div>

        <?php if ($success): ?>
            <div class="alert alert-success">
                <i class="fas fa-check-circle me-2"></i>
                <?= htmlspecialchars($success) ?>
            </div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="alert alert-danger">
                <i class="fas fa-exclamation-circle me-2"></i>
                <?= htmlspecialchars($error) ?>
            </div>
        <?php endif; ?>

        <div class="form-section mb-4">
            <h3>Status das Credenciais API</h3>
            <?php if (!$hasCredentials): ?>
            <div class="alert alert-warning">
                <i class="fas fa-exclamation-triangle me-2"></i>
                <strong>Credenciais API necessárias para criar produtos.</strong>
            </div>
            <form method="POST">
                <input type="hidden" name="create_credentials" value="1">
                <div class="row">
                    <div class="col-md-6">
                        <div class="mb-3">
                            <label class="form-label">Nome da Aplicação *</label>
                            <input type="text" name="credential_name" class="form-control" placeholder="Minha Loja Online" required>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="mb-3">
                            <label class="form-label">Domínio *</label>
                            <input type="url" name="domain" class="form-control" placeholder="https://seusite.com" required>
                        </div>
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label">Descrição</label>
                    <textarea name="credential_description" class="form-control" rows="2" placeholder="Descreva a aplicação..."></textarea>
                </div>
                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-key me-2"></i>Criar Credenciais API
                </button>
            </form>
            <?php else: ?>
            <div class="alert alert-success">
                <i class="fas fa-check-circle me-2"></i>
                <strong>Credenciais ativas!</strong> Você pode criar e gerenciar seus produtos.
            </div>
            <?php endif; ?>
        </div>
        
        <?php if ($hasCredentials): ?>
        <div class="form-section">
            <h3><?= $editProduct ? 'Editar Produto' : 'Criar Novo Produto' ?></h3>
            <form method="POST" enctype="multipart/form-data">
                <?php if ($editProduct): ?>
                    <input type="hidden" name="action" value="update">
                    <input type="hidden" name="product_id" value="<?= $editProduct['id'] ?>">
                    <input type="hidden" name="current_image" value="<?= $editProduct['image_url'] ?>">
                <?php else: ?>
                    <input type="hidden" name="action" value="create">
                <?php endif; ?>
                
                <div class="row">
                    <div class="col-md-8">
                        <div class="mb-3">
                            <label class="form-label">Nome do Produto *</label>
                            <input type="text" name="name" class="form-control" 
                                   value="<?= htmlspecialchars($editProduct['name'] ?? '') ?>" 
                                   placeholder="Nome do produto" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Descrição</label>
                            <textarea name="description" class="form-control" rows="2" 
                                      placeholder="Descreva o produto..."><?= htmlspecialchars($editProduct['description'] ?? '') ?></textarea>
                        </div>
                        <div class="row">
                            <div class="col-md-4">
                                <div class="mb-3">
                                    <label class="form-label">Preço *</label>
                                    <input type="number" name="price" class="form-control" 
                                           value="<?= $editProduct['price'] ?? '' ?>" 
                                           step="0.01" min="0.01" required>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="mb-3">
                                    <label class="form-label">Categoria</label>
                                    <input type="text" name="category" class="form-control" 
                                           value="<?= htmlspecialchars($editProduct['category'] ?? '') ?>" 
                                           placeholder="Categoria">
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="mb-3">
                                    <label class="form-label">Status</label>
                                    <select name="status" class="form-select">
                                        <option value="active" <?= ($editProduct['status'] ?? 'active') == 'active' ? 'selected' : '' ?>>Ativo</option>
                                        <option value="inactive" <?= ($editProduct['status'] ?? '') == 'inactive' ? 'selected' : '' ?>>Inativo</option>
                                        <option value="draft" <?= ($editProduct['status'] ?? '') == 'draft' ? 'selected' : '' ?>>Rascunho</option>
                                    </select>
                                </div>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Link de Download (Produto Digital)</label>
                            <input type="url" name="digital_download_link" class="form-control" 
                                   value="<?= htmlspecialchars($editProduct['digital_download_link'] ?? '') ?>" 
                                   placeholder="https://exemplo.com/download/produto.zip">
                            <small class="form-text text-muted">Opcional: Link para download automático após pagamento confirmado</small>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="mb-3">
                            <label class="form-label">Imagem</label>
                            <input type="file" name="image" class="form-control" accept="image/*">
                            <small class="form-text text-muted">Recomendado: 500x500 pixels para melhor visualização.</small>
                            <?php if ($editProduct && $editProduct['image_url']): ?>
                                <img src="<?= $editProduct['image_url'] ?>" class="product-image mt-2" style="max-width: 100px; border-radius: 8px;">
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <div class="d-flex gap-2">
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-save me-2"></i>
                        <?= $editProduct ? 'Atualizar' : 'Criar Produto' ?>
                    </button>
                    <?php if ($editProduct): ?>
                        <a href="products.php" class="btn btn-secondary">
                            <i class="fas fa-times me-2"></i>Cancelar
                        </a>
                    <?php endif; ?>
                </div>
            </form>
        </div>

        <div class="products-section">
            <h3>Meus Produtos (<?= count($products) ?>)</h3>
            
            <?php if (empty($products)): ?>
                <div class="text-center py-4 text-muted">
                    <i class="fas fa-box-open fa-3x mb-3"></i>
                    <h4>Nenhum produto cadastrado</h4>
                    <p>Crie seu primeiro produto usando o formulário acima!</p>
                </div>
            <?php else: ?>
                <div class="row">
                    <?php foreach ($products as $product): ?>
                    <div class="col-md-6 col-lg-4">
                        <div class="product-card">
                            <div class="product-card-body">
                                <div class="product-image-wrapper">
                                    <?php if ($product['image_url']): ?>
                                        <img src="<?= $product['image_url'] ?>" class="product-image">
                                    <?php else: ?>
                                        <i class="fas fa-image fa-2x text-muted"></i>
                                    <?php endif; ?>
                                </div>
                                <div class="product-info">
                                    <div class="product-title"><?= htmlspecialchars($product['name']) ?></div>
                                    <div class="product-price"><?= formatMoney($product['price']) ?></div>
                                </div>
                            </div>
                            
                            <hr class="my-3">
                            
                            <div class="d-flex flex-column gap-2">
                                <div class="d-flex align-items-center justify-content-between">
                                    <div>
                                        <span class="status-badge status-<?= $product['status'] ?>">
                                            <?= htmlspecialchars(ucfirst($product['status'])) ?>
                                        </span>
                                    </div>
                                    <div class="d-flex gap-2">
                                        <span class="text-muted"><i class="fas fa-chart-line me-1"></i><?= $product['sales'] ?> vendas</span>
                                        <span class="text-muted"><i class="fas fa-money-bill-wave me-1"></i><?= formatMoney($product['revenue']) ?></span>
                                    </div>
                                </div>
                                <div class="link-group">
                                    <span><?= $_SERVER['HTTP_HOST'] ?>/checkout.php?link=<?= htmlspecialchars($product['checkout_link']) ?></span>
                                    <button onclick="copyLink('<?= htmlspecialchars($product['checkout_link']) ?>')" class="link-copy-btn" title="Copiar link">
                                        <i class="fas fa-copy"></i>
                                    </button>
                                </div>
                                <div class="d-flex gap-2">
                                    <a href="?edit=<?= $product['id'] ?>" class="btn btn-sm btn-primary flex-fill">
                                        <i class="fas fa-edit"></i> Editar
                                    </a>
                                    <button type="button" class="btn btn-sm btn-danger flex-grow-0" 
                                            data-bs-toggle="modal" data-bs-target="#deleteModal" 
                                            data-product-id="<?= $product['id'] ?>">
                                        <i class="fas fa-trash"></i>
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
        <?php endif; ?>
    </div>

    <div class="toast-container position-fixed top-0 end-0 p-3">
        <div id="liveToast" class="toast hide" role="alert" aria-live="assertive" aria-atomic="true">
            <div class="toast-header">
                <i class="fas fa-info-circle me-2" style="color: var(--primary-neon-green);"></i>
                <strong class="me-auto">Notificação</strong>
                <button type="button" class="btn-close" data-bs-dismiss="toast" aria-label="Close"></button>
            </div>
            <div class="toast-body">
            </div>
        </div>
    </div>

    <div class="modal fade" id="deleteModal" tabindex="-1" aria-labelledby="deleteModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="deleteModalLabel">Confirmar Exclusão</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    Tem certeza que deseja excluir este produto? Esta ação não pode ser desfeita.
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <a href="#" id="deleteConfirmBtn" class="btn btn-danger">Excluir</a>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function showToast(message) {
            const toastBody = document.querySelector('#liveToast .toast-body');
            toastBody.textContent = message;
            const toast = new bootstrap.Toast(document.getElementById('liveToast'), {
                autohide: true,
                delay: 3000
            });
            toast.show();
        }

        const urlParams = new URLSearchParams(window.location.search);
        if (urlParams.has('success')) {
            const successMessage = urlParams.get('success');
            showToast(decodeURIComponent(successMessage));
            
            urlParams.delete('success');
            const newUrl = window.location.pathname + (urlParams.toString() ? '?' + urlParams.toString() : '');
            window.history.replaceState({}, document.title, newUrl);
        }

        function copyLink(checkoutLink) {
            const fullLink = 'https://' + window.location.hostname + '/checkout.php?link=' + checkoutLink;
            navigator.clipboard.writeText(fullLink).then(() => {
                showToast('Link de checkout copiado!');
            }).catch(err => {
                console.error('Falha ao copiar o link:', err);
                alert('Falha ao copiar o link. Por favor, tente novamente.');
            });
        }
        
        const deleteModal = document.getElementById('deleteModal');
        deleteModal.addEventListener('show.bs.modal', function (event) {
            const button = event.relatedTarget;
            const productId = button.getAttribute('data-product-id');
            const deleteConfirmBtn = document.getElementById('deleteConfirmBtn');
            deleteConfirmBtn.href = '?delete=' + productId;
        });
    </script>
</body>
</html>