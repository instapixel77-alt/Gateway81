<?php
session_start();

// Ensure Dotenv is loaded first if not already done globally
use Dotenv\Dotenv;

require __DIR__ . '/../vendor/autoload.php';

$dotenv = Dotenv::createImmutable(__DIR__ . '/../');
$dotenv->load();

// Database connection
try {
  $dbHost = $_ENV['DB_HOST'];
  $dbName = $_ENV['DB_NAME'];
  $dbUser = $_ENV['DB_USER'];
  $dbPass = $_ENV['DB_PASS'];

  $dsn = "mysql:host=$dbHost;dbname=$dbName;charset=utf8";
  $pdo = new PDO($dsn, $dbUser, $dbPass);
  $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
  die("Erro ao conectar ao banco de dados: " . $e->getMessage());
}

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
  header('Location: ../login');
  exit;
}

$user_id = $_SESSION['user_id'];

// Fetch user details to verify role
$query = "SELECT id, username, email, role, pin, cash_in_active, cash_out_active, documents_checked FROM users WHERE id = :user_id";
$stmt = $pdo->prepare($query);
$stmt->execute([':user_id' => $user_id]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$user) {
  header('Location: ../login');
  exit;
}

// Check if user is an ADMIN
if ($user['role'] !== 'ADMIN') {
  header('Location: ../login');
  exit;
}

// --- 2FA Verification Logic ---
// Only redirect to 2FA if they are an admin AND haven't verified 2FA yet.
// Store the current page for redirection after 2FA.
if (!isset($_SESSION['2fa_verified']) || $_SESSION['2fa_verified'] !== true) {
  $_SESSION['redirect_after_2fa'] = $_SERVER['REQUEST_URI'];
  header('Location: 2fa_verification.php');
  exit;
}
// --- End 2FA Verification Logic ---


// User List and Dashboard Data Fetching (only if 2FA is verified)
$limit = 20;
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$offset = ($page - 1) * $limit;

$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$balance_filter = isset($_GET['balance_filter']) ? $_GET['balance_filter'] : 'all';
$document_filter = isset($_GET['document_filter']) ? $_GET['document_filter'] : 'all';

// --- Dashboard Stats ---
$queryTotalUsers = "SELECT COUNT(*) FROM users";
$stmtTotalUsers = $pdo->prepare($queryTotalUsers);
$stmtTotalUsers->execute();
$totalUsers = $stmtTotalUsers->fetchColumn();

$queryTotalBalance = "SELECT SUM(balance) FROM users";
$stmtTotalBalance = $pdo->prepare($queryTotalBalance);
$stmtTotalBalance->execute();
$totalBalance = $stmtTotalBalance->fetchColumn();

$queryTotalMovimentado = "SELECT SUM(amount) FROM transactions WHERE status = 'PAID'";
$stmtTotalMovimentado = $pdo->prepare($queryTotalMovimentado);
$stmtTotalMovimentado->execute();
$totalMovimentado = $stmtTotalMovimentado->fetchColumn();

$queryTotalLucro = "SELECT SUM(tax) FROM transactions WHERE status = 'PAID'";
$stmtTotalLucro = $pdo->prepare($queryTotalLucro);
$stmtTotalLucro->execute();
$totalLucro = $stmtTotalLucro->fetchColumn();

$totalLucro = $totalLucro ? $totalLucro : 0.00;

// New Counters
$queryTotalUsersWithBalance = "SELECT COUNT(*) FROM users WHERE balance > 0";
$stmtTotalUsersWithBalance = $pdo->prepare($queryTotalUsersWithBalance);
$stmtTotalUsersWithBalance->execute();
$totalUsersWithBalance = $stmtTotalUsersWithBalance->fetchColumn();

$queryTotalUsersWithoutBalance = "SELECT COUNT(*) FROM users WHERE balance = 0";
$stmtTotalUsersWithoutBalance = $pdo->prepare($queryTotalUsersWithoutBalance);
$stmtTotalUsersWithoutBalance->execute();
$totalUsersWithoutBalance = $stmtTotalUsersWithoutBalance->fetchColumn();

$queryTotalApprovedUsers = "SELECT COUNT(*) FROM users WHERE documents_checked = 1";
$stmtTotalApprovedUsers = $pdo->prepare($queryTotalApprovedUsers);
$stmtTotalApprovedUsers->execute();
$totalApprovedUsers = $stmtTotalApprovedUsers->fetchColumn();

$queryTotalPendingDocuments = "SELECT COUNT(*) FROM users_documents WHERE approved = 0";
$stmtTotalPendingDocuments = $pdo->prepare($queryTotalPendingDocuments);
$stmtTotalPendingDocuments->execute();
$totalPendingDocuments = $stmtTotalPendingDocuments->fetchColumn();

// Contar KYC pendentes
$queryTotalKycPending = "SELECT COUNT(*) FROM kyc_verifications WHERE status = 'completed'";
$stmtTotalKycPending = $pdo->prepare($queryTotalKycPending);
$stmtTotalKycPending->execute();
$totalKycPending = $stmtTotalKycPending->fetchColumn();

// Find User with Highest Balance
$queryHighestBalanceUser = "SELECT username, balance FROM users ORDER BY balance DESC LIMIT 1";
$stmtHighestBalanceUser = $pdo->prepare($queryHighestBalanceUser);
$stmtHighestBalanceUser->execute();
$highestBalanceUser = $stmtHighestBalanceUser->fetch(PDO::FETCH_ASSOC);

// Find Last Registered User
$queryLastUser = "SELECT username, email, created_at FROM users ORDER BY id DESC LIMIT 1";
$stmtLastUser = $pdo->prepare($queryLastUser);
$stmtLastUser->execute();
$lastUser = $stmtLastUser->fetch(PDO::FETCH_ASSOC);

// Function to convert UTC to São Paulo timezone
function convertToSaoPauloTime($utcDateTime) {
  if (!$utcDateTime) return 'Não disponível';
  
  try {
    $dateTime = new DateTime($utcDateTime, new DateTimeZone('UTC'));
    $dateTime->setTimezone(new DateTimeZone('America/Sao_Paulo'));
    return $dateTime->format('d/m/Y H:i:s');
  } catch (Exception $e) {
    return 'Não disponível';
  }
}

// --- User List Query with Filters ---
$query = "SELECT id, username, email, role, balance, pin, cash_in_active, cash_out_active, documents_checked, created_at
      FROM users
      WHERE 1=1";
$params = [];

if (!empty($search)) {
  $query .= " AND username LIKE :search";
  $params[':search'] = '%' . $search . '%';
}

if ($balance_filter === 'with_balance') {
  $query .= " AND balance > 0";
} elseif ($balance_filter === 'without_balance') {
  $query .= " AND balance = 0";
}

if ($document_filter === 'approved') {
  $query .= " AND documents_checked = 1";
} elseif ($document_filter === 'pending') {
  $query .= " AND documents_checked = 0";
}

$query .= " ORDER BY id DESC LIMIT :limit OFFSET :offset";

$stmt = $pdo->prepare($query);
$stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
foreach ($params as $key => $value) {
  $stmt->bindValue($key, $value, PDO::PARAM_STR);
}
$stmt->execute();
$users = $stmt->fetchAll(PDO::FETCH_ASSOC);

$totalQuery = "SELECT COUNT(*) FROM users WHERE 1=1";
$totalParams = [];

if (!empty($search)) {
  $totalQuery .= " AND username LIKE :search";
  $totalParams[':search'] = '%' . $search . '%';
}

if ($balance_filter === 'with_balance') {
  $totalQuery .= " AND balance > 0";
} elseif ($balance_filter === 'without_balance') {
  $totalQuery .= " AND balance = 0";
}

if ($document_filter === 'approved') {
  $totalQuery .= " AND documents_checked = 1";
} elseif ($document_filter === 'pending') {
  $totalQuery .= " AND documents_checked = 0";
}

$totalStmt = $pdo->prepare($totalQuery);
foreach ($totalParams as $key => $value) {
  $totalStmt->bindValue($key, $value, PDO::PARAM_STR);
}
$totalStmt->execute();
$totalUsersFiltered = $totalStmt->fetchColumn();
$totalPages = ceil($totalUsersFiltered / $limit);
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
  <title>Admin - Lista de Usuários</title>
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

    /* User with Highest Balance Card */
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
      margin-bottom: 10px;
    }
    .highlight-card p {
      font-size: 1.3rem;
      font-weight: 700;
      margin: 0;
    }
    .highlight-card small {
      font-size: 0.85rem;
      color: #7f8c8d;
      font-weight: 400;
      display: block;
      margin-top: 5px;
    }

    /* Highlight Cards Grid */
    .highlight-grid {
      display: grid;
      grid-template-columns: 1fr;
      gap: 15px;
      margin-bottom: 20px;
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

    .table .date-time {
      font-size: 0.75rem;
      color: #95a5a6;
    }

    /* User Card - Mobile */
    .user-card {
      background: var(--card-bg);
      border-left: 4px solid var(--neon-green);
      border-radius: 10px;
      padding: 15px;
      margin-bottom: 15px;
      box-shadow: 0 4px 6px rgba(0, 0, 0, 0.3);
    }

    .user-card .card-label {
      font-weight: 600;
      color: var(--neon-green);
    }
    .user-card .card-row {
        display: flex;
        justify-content: space-between;
        padding: 5px 0;
        border-bottom: 1px dashed rgba(255, 255, 255, 0.1);
    }
    .user-card .card-row:last-child {
        border-bottom: none;
    }
    .user-card .date-time {
      font-size: 0.75rem;
      color: #95a5a6;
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
    .modal-header .btn-close {
        filter: invert(1);
    }

    .modal-footer {
      border-top-color: #333;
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

      .highlight-grid {
        grid-template-columns: repeat(2, 1fr);
      }

      .table-responsive {
        display: block;
      }

      .user-card {
        display: none;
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
    <a href="documents_list.php"><i class="fas fa-file-alt"></i> Documentos <?php if (isset($totalPendingDocuments) && $totalPendingDocuments > 0): ?> <span class="badge bg-danger text-white"><?php echo $totalPendingDocuments; ?></span> <?php endif; ?></a>
    <a href="approved_documents.php"><i class="fas fa-check-double"></i> Documentos Aprovados</a>
    <a href="kyc.php"><i class="fas fa-id-card"></i> Sistema KYC <?php if (isset($totalKycPending) && $totalKycPending > 0): ?> <span class="badge bg-info text-dark"><?php echo $totalKycPending; ?></span> <?php endif; ?></a>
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
      <h1>Painel de Controle</h1>
      <p>Bem-vindo ao painel de administração</p>
    </div>
    <div class="stats-grid">
      <div class="stat-card">
        <h5>Total de Contas</h5>
        <p><?php echo $totalUsers; ?></p>
      </div>
      <div class="stat-card">
        <h5>Contas c/ Saldo</h5>
        <p><?php echo $totalUsersWithBalance; ?></p>
      </div>
      <div class="stat-card">
        <h5>Contas s/ Saldo</h5>
        <p><?php echo $totalUsersWithoutBalance; ?></p>
      </div>
      <div class="stat-card">
        <h5>Aprovadas</h5>
        <p><?php echo $totalApprovedUsers; ?></p>
      </div>
      <div class="stat-card">
        <h5>Doc. Pendentes</h5>
        <p><?php echo $totalPendingDocuments; ?></p>
      </div>
      <div class="stat-card">
        <h5>Total de Saldo</h5>
        <p>R$ <?php echo number_format($totalBalance, 2, ',', '.'); ?></p>
      </div>
      <div class="stat-card">
        <h5>Total Movimentado</h5>
        <p>R$ <?php echo number_format($totalMovimentado, 2, ',', '.'); ?></p>
      </div>
      <div class="stat-card">
        <h5>Total de Lucro</h5>
        <p>R$ <?php echo number_format($totalLucro, 2, ',', '.'); ?></p>
      </div>
    </div>

    <div class="highlight-grid">
      <?php if ($highestBalanceUser): ?>
        <div class="highlight-card">
          <h4>🏆 Maior Saldo</h4>
          <p><?php echo htmlspecialchars($highestBalanceUser['username']); ?></p>
          <small>R$ <?php echo number_format($highestBalanceUser['balance'], 2, ',', '.'); ?></small>
        </div>
      <?php endif; ?>

      <?php if ($lastUser): ?>
        <div class="highlight-card">
          <h4>✨ Último Cadastro</h4>
          <p><?php echo htmlspecialchars($lastUser['username']); ?></p>
          <small><?php echo convertToSaoPauloTime($lastUser['created_at']); ?></small>
        </div>
      <?php endif; ?>
    </div>

    <div class="search-bar mb-4">
      <form method="get" action="">
        <div class="row g-2">
          <div class="col-md-6 col-12">
            <input type="text" name="search" class="form-control" placeholder="Buscar por usuário" value="<?php echo htmlspecialchars($search); ?>">
          </div>
          <div class="col-md-3 col-6">
            <select name="balance_filter" class="form-select">
              <option value="all">Todos os Saldos</option>
              <option value="with_balance" <?php echo $balance_filter == 'with_balance' ? 'selected' : ''; ?>>Com Saldo</option>
              <option value="without_balance" <?php echo $balance_filter == 'without_balance' ? 'selected' : ''; ?>>Sem Saldo</option>
            </select>
          </div>
          <div class="col-md-3 col-6">
            <select name="document_filter" class="form-select">
              <option value="all">Todos os Docs</option>
              <option value="approved" <?php echo $document_filter == 'approved' ? 'selected' : ''; ?>>Aprovados</option>
              <option value="pending" <?php echo $document_filter == 'pending' ? 'selected' : ''; ?>>Pendentes</option>
            </select>
          </div>
          <div class="col-12">
            <button class="btn btn-success w-100" type="submit">
              <i class="fas fa-filter"></i> Aplicar Filtros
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
            <th>Usuário</th>
            <th>Email</th>
            <th>Role</th>
            <th>Saldo</th>
            <th>PIN</th>
            <th>CASH IN</th>
            <th>CASH OUT</th>
            <th>DOCUMENTOS</th>
            <th>Cadastro</th>
            <th>Ações</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($users)): ?>
            <tr>
              <td colspan="11" class="text-center">Nenhum usuário encontrado com os filtros aplicados.</td>
            </tr>
          <?php else: ?>
            <?php foreach ($users as $user_item): ?>
              <tr>
                <td><?php echo htmlspecialchars($user_item['id']); ?></td>
                <td><?php echo htmlspecialchars($user_item['username']); ?></td>
                <td><?php echo htmlspecialchars($user_item['email']); ?></td>
                <td><?php echo $user_item['role'] === 'ADMIN' ? 'Administrador' : 'Usuário'; ?></td>
                <td>R$ <?php echo number_format($user_item['balance'], 2, ',', '.'); ?></td>
                <td><?php echo htmlspecialchars($user_item['pin']); ?></td>
                <td class="<?php echo $user_item['cash_in_active'] == 1 ? 'status-active' : 'status-inactive'; ?>">
                  <?php echo $user_item['cash_in_active'] == 1 ? 'ATIVADO' : 'NÃO ATIVO'; ?>
                </td>
                <td class="<?php echo $user_item['cash_out_active'] == 1 ? 'status-active' : 'status-inactive'; ?>">
                  <?php echo $user_item['cash_out_active'] == 1 ? 'ATIVADO' : 'NÃO ATIVO'; ?>
                </td>
                <td class="<?php echo $user_item['documents_checked'] == 1 ? 'status-active' : 'status-inactive'; ?>">
                  <?php echo $user_item['documents_checked'] == 1 ? 'VERIFICADO' : 'PENDENTE'; ?>
                </td>
                <td class="date-time"><?php echo convertToSaoPauloTime($user_item['created_at']); ?></td>
                <td>
                  <a href="edit_user.php?id=<?php echo $user_item['id']; ?>" class="btn btn-warning btn-sm">Editar</a>
                  <button type="button" class="btn btn-danger btn-sm"
                    data-bs-toggle="modal" data-bs-target="#confirmDeleteUserModal"
                    data-user-id="<?php echo $user_item['id']; ?>">
                    Excluir
                  </button>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
    <div class="d-block d-md-none">
      <?php if (empty($users)): ?>
        <div class="user-card text-center">
          Nenhum usuário encontrado com os filtros aplicados.
        </div>
      <?php else: ?>
        <?php foreach ($users as $user_item): ?>
          <div class="user-card mb-3">
            <div class="card-row">
              <span class="card-label">ID:</span>
              <span class="card-value"><?php echo htmlspecialchars($user_item['id']); ?></span>
            </div>
            <div class="card-row">
              <span class="card-label">Usuário:</span>
              <span class="card-value"><?php echo htmlspecialchars($user_item['username']); ?></span>
            </div>
            <div class="card-row">
              <span class="card-label">Email:</span>
              <span class="card-value"><?php echo htmlspecialchars($user_item['email']); ?></span>
            </div>
            <div class="card-row">
              <span class="card-label">Tipo:</span>
              <span class="card-value"><?php echo $user_item['role'] === 'ADMIN' ? 'Administrador' : 'Usuário'; ?></span>
            </div>
            <div class="card-row">
              <span class="card-label">Saldo:</span>
              <span class="card-value">R$ <?php echo number_format($user_item['balance'], 2, ',', '.'); ?></span>
            </div>
            <div class="card-row">
              <span class="card-label">PIN:</span>
              <span class="card-value"><?php echo htmlspecialchars($user_item['pin']); ?></span>
            </div>
            <div class="card-row">
              <span class="card-label">Cash IN:</span>
              <span class="card-value <?php echo $user_item['cash_in_active'] == 1 ? 'status-active' : 'status-inactive'; ?>">
                <?php echo $user_item['cash_in_active'] == 1 ? 'ATIVADO' : 'NÃO ATIVO'; ?>
              </span>
            </div>
            <div class="card-row">
              <span class="card-label">Cash OUT:</span>
              <span class="card-value <?php echo $user_item['cash_out_active'] == 1 ? 'status-active' : 'status-inactive'; ?>">
                <?php echo $user_item['cash_out_active'] == 1 ? 'ATIVADO' : 'NÃO ATIVO'; ?>
              </span>
            </div>
            <div class="card-row">
              <span class="card-label">Documentos:</span>
              <span class="card-value <?php echo $user_item['documents_checked'] == 1 ? 'status-active' : 'status-inactive'; ?>">
                <?php echo $user_item['documents_checked'] == 1 ? 'VERIFICADO' : 'PENDENTE'; ?>
              </span>
            </div>
            <div class="card-row">
              <span class="card-label">Cadastro:</span>
              <span class="card-value date-time"><?php echo convertToSaoPauloTime($user_item['created_at']); ?></span>
            </div>
            <div class="d-flex mt-3">
              <a href="edit_user.php?id=<?php echo $user_item['id']; ?>" class="btn-action btn-edit me-2">
                <i class="fas fa-edit"></i> Editar
              </a>
              <button type="button" class="btn-action btn-delete"
                  data-bs-toggle="modal" data-bs-target="#confirmDeleteUserModal"
                  data-user-id="<?php echo $user_item['id']; ?>">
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
          <li class="page-item <?php echo $i === $page ? 'active' : ''; ?>">
            <a class="page-link" href="?page=<?php echo $i; ?>&search=<?php echo urlencode($search); ?>&balance_filter=<?php echo urlencode($balance_filter); ?>&document_filter=<?php echo urlencode($document_filter); ?>"><?php echo $i; ?></a>
          </li>
        <?php endfor; ?>
      </ul>
    </nav>
  </div>
  <div class="modal fade" id="confirmDeleteUserModal" tabindex="-1" aria-labelledby="confirmDeleteUserModalLabel" aria-hidden="true">
    <div class="modal-dialog">
      <div class="modal-content">
        <div class="modal-header bg-danger text-white">
          <h5 class="modal-title" id="confirmDeleteUserModalLabel">Confirmar Exclusão de Usuário</h5>
          <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <div class="modal-body">
          <p>Tem certeza que deseja **EXCLUIR** este usuário permanentemente?</p>
          <p class="text-danger">Esta ação não pode ser desfeita e irá remover todos os dados associados a este usuário, incluindo transações e documentos.</p>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
          <a href="#" id="confirmDeleteUserButton" class="btn btn-danger">Excluir Usuário</a>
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

    const confirmDeleteUserModal = document.getElementById('confirmDeleteUserModal');
    if (confirmDeleteUserModal) {
      confirmDeleteUserModal.addEventListener('show.bs.modal', function (event) {
        const button = event.relatedTarget;
        const userId = button.getAttribute('data-user-id');
        const confirmButton = confirmDeleteUserModal.querySelector('#confirmDeleteUserButton');
        confirmButton.href = 'delete_user.php?id=' + userId;
      });
    }
  </script>
</body>
</html>