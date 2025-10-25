<?php
session_start();

// Inicia o buffer de saída para evitar problemas de header
ob_start();

// Garante que o fuso horário seja o de São Paulo
date_default_timezone_set('America/Sao_Paulo');

// Ensure Dotenv is loaded first if not already done globally
use Dotenv\Dotenv;

require __DIR__ . '/../vendor/autoload.php';

$dotenv = Dotenv::createImmutable(__DIR__ . '/../');
$dotenv->load();

try {
    $dbHost = $_ENV['DB_HOST'];
    $dbName = $_ENV['DB_NAME'];
    $dbUser = $_ENV['DB_USER'];
    $dbPass = $_ENV['DB_PASS'];

    $dsn = "mysql:host=$dbHost;dbname=$dbName;charset=utf8mb4";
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
$user = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$user || $user['role'] !== 'ADMIN') {
    header('Location: ../login');
    exit;
}

$_SESSION['redirect_after_2fa'] = $_SERVER['REQUEST_URI'];

if (!isset($_SESSION['2fa_verified']) || $_SESSION['2fa_verified'] !== true) {
    header('Location: 2fa_verification.php');
    exit;
}

// --- Lógica para Deletar em Massa ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['bulk_delete'])) {
    if (!empty($_POST['selected_transactions'])) {
        $idsToDelete = $_POST['selected_transactions'];
        // Garante que todos os IDs são inteiros para segurança
        $placeholders = implode(',', array_fill(0, count($idsToDelete), '?'));
        $deleteQuery = "DELETE FROM transactions WHERE id IN ($placeholders)";
        $deleteStmt = $pdo->prepare($deleteQuery);
        try {
            $deleteStmt->execute($idsToDelete);
            $_SESSION['message'] = ['type' => 'success', 'text' => 'Transações selecionadas foram excluídas com sucesso.'];
        } catch (PDOException $e) {
            $_SESSION['message'] = ['type' => 'danger', 'text' => 'Erro ao excluir as transações.'];
        }
    } else {
        $_SESSION['message'] = ['type' => 'info', 'text' => 'Nenhuma transação foi selecionada para exclusão.'];
    }
    header('Location: ' . $_SERVER['REQUEST_URI']);
    exit;
}

// --- Novos Contadores e Estatísticas ---
$totalTransactions = $pdo->query("SELECT COUNT(*) FROM transactions")->fetchColumn() ?? 0;
$paidDeposits = $pdo->query("SELECT COUNT(*) FROM transactions WHERE type = 'DEPOSIT' AND status = 'PAID'")->fetchColumn() ?? 0;
$paidWithdrawals = $pdo->query("SELECT COUNT(*) FROM transactions WHERE type IN ('WITHDRAW', 'WITHDRAWAL') AND status = 'PAID'")->fetchColumn() ?? 0;
$unpaidDeposits = $pdo->query("SELECT COUNT(*) FROM transactions WHERE type = 'DEPOSIT' AND status != 'PAID'")->fetchColumn() ?? 0;
$unpaidWithdrawals = $pdo->query("SELECT COUNT(*) FROM transactions WHERE type IN ('WITHDRAW', 'WITHDRAWAL') AND status != 'PAID'")->fetchColumn() ?? 0;

// Usuário com mais transações (total)
$queryMostTransactionsUser = "SELECT u.username, COUNT(t.id) as transaction_count FROM transactions t INNER JOIN users u ON t.user_id = u.id GROUP BY u.username ORDER BY transaction_count DESC LIMIT 1";
$stmtMostTransactionsUser = $pdo->query($queryMostTransactionsUser);
$mostTransactionsUser = $stmtMostTransactionsUser->fetch(PDO::FETCH_ASSOC);

// Usuário com mais transações PAGAS
$queryMostPaidTransactionsUser = "SELECT u.username, COUNT(t.id) as paid_count FROM transactions t INNER JOIN users u ON t.user_id = u.id WHERE t.status = 'PAID' GROUP BY u.username ORDER BY paid_count DESC LIMIT 1";
$stmtMostPaidTransactionsUser = $pdo->query($queryMostPaidTransactionsUser);
$mostPaidTransactionsUser = $stmtMostPaidTransactionsUser->fetch(PDO::FETCH_ASSOC);

// Último depósito pago
$queryLastPaidDeposit = "SELECT t.amount, u.username FROM transactions t INNER JOIN users u ON t.user_id = u.id WHERE t.type = 'DEPOSIT' AND t.status = 'PAID' ORDER BY t.created_at DESC LIMIT 1";
$stmtLastPaidDeposit = $pdo->query($queryLastPaidDeposit);
$lastPaidDeposit = $stmtLastPaidDeposit->fetch(PDO::FETCH_ASSOC);

// Último saque pago
$queryLastPaidWithdrawal = "SELECT t.amount, u.username FROM transactions t INNER JOIN users u ON t.user_id = u.id WHERE t.type IN ('WITHDRAW', 'WITHDRAWAL') AND t.status = 'PAID' ORDER BY t.created_at DESC LIMIT 1";
$stmtLastPaidWithdrawal = $pdo->query($queryLastPaidWithdrawal);
$lastPaidWithdrawal = $stmtLastPaidWithdrawal->fetch(PDO::FETCH_ASSOC);

// --- Estatísticas de HOJE e ONTEM com a correção de fuso horário ---
$today = date('Y-m-d');
$yesterday = date('Y-m-d', strtotime('-1 day'));

// Depósitos (Cash-in) de HOJE
$queryTodayCashin = "SELECT SUM(amount) AS total_cashin, COUNT(*) AS count_cashin FROM transactions WHERE type = 'DEPOSIT' AND status = 'PAID' AND DATE(created_at) = :today";
$stmtTodayCashin = $pdo->prepare($queryTodayCashin);
$stmtTodayCashin->execute([':today' => $today]);
$todayCashin = $stmtTodayCashin->fetch(PDO::FETCH_ASSOC);
$totalTodayCashinValue = $todayCashin['total_cashin'] ?? 0.00;
$totalTodayCashinCount = $todayCashin['count_cashin'] ?? 0;

// Saques (Cash-out) de HOJE
$queryTodayCashout = "SELECT SUM(amount) AS total_cashout, COUNT(*) AS count_cashout FROM transactions WHERE type IN ('WITHDRAW', 'WITHDRAWAL') AND status = 'PAID' AND DATE(created_at) = :today";
$stmtTodayCashout = $pdo->prepare($queryTodayCashout);
$stmtTodayCashout->execute([':today' => $today]);
$todayCashout = $stmtTodayCashout->fetch(PDO::FETCH_ASSOC);
$totalTodayCashoutValue = $todayCashout['total_cashout'] ?? 0.00;
$totalTodayCashoutCount = $todayCashout['count_cashout'] ?? 0;

// Depósitos (Cash-in) de ONTEM
$queryYesterdayCashin = "SELECT SUM(amount) AS total_cashin, COUNT(*) AS count_cashin FROM transactions WHERE type = 'DEPOSIT' AND status = 'PAID' AND DATE(created_at) = :yesterday";
$stmtYesterdayCashin = $pdo->prepare($queryYesterdayCashin);
$stmtYesterdayCashin->execute([':yesterday' => $yesterday]);
$yesterdayCashin = $stmtYesterdayCashin->fetch(PDO::FETCH_ASSOC);
$totalYesterdayCashinValue = $yesterdayCashin['total_cashin'] ?? 0.00;
$totalYesterdayCashinCount = $yesterdayCashin['count_cashin'] ?? 0;

// Saques (Cash-out) de ONTEM
$queryYesterdayCashout = "SELECT SUM(amount) AS total_cashout, COUNT(*) AS count_cashout FROM transactions WHERE type IN ('WITHDRAW', 'WITHDRAWAL') AND status = 'PAID' AND DATE(created_at) = :yesterday";
$stmtYesterdayCashout = $pdo->prepare($queryYesterdayCashout);
$stmtYesterdayCashout->execute([':yesterday' => $yesterday]);
$yesterdayCashout = $stmtYesterdayCashout->fetch(PDO::FETCH_ASSOC);
$totalYesterdayCashoutValue = $yesterdayCashout['total_cashout'] ?? 0.00;
$totalYesterdayCashoutCount = $yesterdayCashout['count_cashout'] ?? 0;


// --- Configuração de Paginação e Filtros ---
$limit = 10;
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$offset = ($page - 1) * $limit;

$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$type_filter = isset($_GET['type']) ? $_GET['type'] : 'all';
$status_filter = isset($_GET['status']) ? $_GET['status'] : 'all';
$sort_order = isset($_GET['sort']) ? $_GET['sort'] : 'recent';

// Consulta SQL para transações com filtros
$query = "SELECT t.id, t.user_id, t.amount, t.type, t.status, t.created_at, u.username, postback_url, document
    FROM transactions t
    INNER JOIN users u ON t.user_id = u.id
    WHERE 1=1";

$params = [];

if (!empty($search)) {
    $query .= " AND u.username LIKE :search";
    $params[':search'] = '%' . $search . '%';
}

if ($type_filter !== 'all') {
    // Handling both 'WITHDRAW' and 'WITHDRAWAL' for safety
    if ($type_filter === 'withdrawal') {
        $query .= " AND t.type IN ('WITHDRAW', 'WITHDRAWAL')";
    } else {
        $query .= " AND t.type = :type_filter";
        $params[':type_filter'] = strtoupper($type_filter);
    }
}

if ($status_filter !== 'all') {
    $query .= " AND t.status = :status_filter";
    $params[':status_filter'] = strtoupper($status_filter);
}

$orderBy = ($sort_order === 'oldest') ? "t.created_at ASC" : "t.created_at DESC";
$query .= " ORDER BY $orderBy LIMIT :limit OFFSET :offset";

$stmt = $pdo->prepare($query);
$stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
foreach ($params as $key => $value) {
    if ($key !== ':type_filter' && $key !== ':status_filter') {
        $stmt->bindValue($key, $value);
    } else {
        $stmt->bindValue($key, $value, PDO::PARAM_STR);
    }
}
$stmt->execute();
$transactions = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Contagem total para paginação com filtros
$totalQuery = "SELECT COUNT(*) FROM transactions t INNER JOIN users u ON t.user_id = u.id WHERE 1=1";
$totalParams = [];
if (!empty($search)) {
    $totalQuery .= " AND u.username LIKE :search";
    $totalParams[':search'] = '%' . $search . '%';
}
if ($type_filter !== 'all') {
    if ($type_filter === 'withdrawal') {
        $totalQuery .= " AND t.type IN ('WITHDRAW', 'WITHDRAWAL')";
    } else {
        $totalQuery .= " AND t.type = :type_filter";
        $totalParams[':type_filter'] = strtoupper($type_filter);
    }
}
if ($status_filter !== 'all') {
    $totalQuery .= " AND t.status = :status_filter";
    $totalParams[':status_filter'] = strtoupper($status_filter);
}

$totalStmt = $pdo->prepare($totalQuery);
foreach ($totalParams as $key => $value) {
    if ($key !== ':type_filter' && $key !== ':status_filter') {
        $totalStmt->bindValue($key, $value);
    } else {
        $totalStmt->bindValue($key, $value, PDO::PARAM_STR);
    }
}
$totalStmt->execute();
$totalTransactionsFiltered = $totalStmt->fetchColumn();
$totalPages = ceil($totalTransactionsFiltered / $limit);

ob_end_flush();
?>

<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Admin - Lista de Transações</title>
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
            --info-color: #5bc0de;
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
            background-color: #212529; /* Cor de fundo do menu alterada */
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

        .stat-card.paid { border-left-color: var(--neon-green); }
        .stat-card.pending { border-left-color: var(--warning-color); }
        .stat-card.danger { border-left-color: var(--danger-color); }
        .stat-card.info { border-left-color: var(--info-color); }
        .stat-card.last-deposit { border-left-color: var(--neon-green); }
        .stat-card.last-withdrawal { border-left-color: var(--danger-color); }


        /* Highlight Card */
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

        .search-bar .btn-primary {
            background-color: var(--neon-green);
            border-color: var(--neon-green);
            color: var(--dark-bg);
            font-weight: bold;
            box-shadow: var(--neon-green-shadow);
            transition: transform 0.2s ease, box-shadow 0.2s ease;
        }

        .search-bar .btn-primary:hover {
            background-color: #2ec910;
            border-color: #2ec910;
            transform: translateY(-2px);
            box-shadow: 0 0 8px #39FF14, 0 0 16px #39FF14;
        }

        /* Table Styles */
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
        
        .bulk-actions {
            display: flex;
            justify-content: flex-end;
            align-items: center;
            margin-bottom: 15px;
            gap: 10px;
            color: var(--text-color);
        }
        .bulk-actions button {
            background-color: var(--danger-color);
            border-color: var(--danger-color);
            color: white;
            font-weight: bold;
            transition: transform 0.2s ease, box-shadow 0.2s ease;
        }
        .bulk-actions button:hover {
            background-color: #c0392b;
            border-color: #c0392b;
            transform: translateY(-2px);
        }

        /* Transaction Card - Mobile */
        .transaction-card {
            background: var(--card-bg);
            border-left: 4px solid var(--neon-green);
            border-radius: 10px;
            padding: 15px;
            margin-bottom: 15px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.3);
        }

        .transaction-card .card-row {
            display: flex;
            justify-content: space-between;
            margin-bottom: 8px;
        }
        
        .transaction-card .card-row-checkbox {
            display: flex;
            align-items: center;
            margin-bottom: 8px;
        }
        
        .transaction-card .card-row-checkbox input {
            margin-right: 10px;
            background-color: var(--card-bg);
            border-color: var(--neon-green);
            appearance: none;
            width: 1.25rem;
            height: 1.25rem;
            border-radius: 5px;
            cursor: pointer;
            position: relative;
            box-shadow: 0 0 3px rgba(57, 255, 20, 0.3);
        }
        .transaction-card .card-row-checkbox input:checked {
            background-color: var(--neon-green);
            border-color: var(--neon-green);
        }
        .transaction-card .card-row-checkbox input:checked:after {
            content: "\f00c";
            font-family: "Font Awesome 5 Free";
            font-weight: 900;
            color: var(--dark-bg);
            font-size: 0.8rem;
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
        }

        .transaction-card .card-label {
            font-weight: 600;
            color: var(--neon-green);
            flex: 1;
        }

        .transaction-card .card-value {
            flex: 2;
            text-align: right;
            word-wrap: break-word;
            color: var(--text-color);
        }
        
        .bulk-actions-mobile {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 15px;
            gap: 10px;
            color: var(--text-color);
        }
        .bulk-actions-mobile button {
            font-size: 0.9rem;
            background-color: var(--danger-color);
            border-color: var(--danger-color);
            color: white;
        }


        /* Status Indicators */
        .status-paid {
            color: var(--neon-green);
            font-weight: 600;
            text-shadow: 0 0 3px rgba(57, 255, 20, 0.5);
        }

        .status-pending {
            color: var(--warning-color);
            font-weight: 600;
        }

        .status-failed, .status-canceled {
            color: var(--danger-color);
            font-weight: 600;
        }

        /* Action Buttons */
        .btn-action {
            border-radius: 8px;
            padding: 6px 10px;
            font-size: 0.8rem;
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

        /* Pagination Styles */
        .pagination {
            display: flex;
            flex-wrap: wrap;
            gap: 5px;
            justify-content: center;
            align-items: center;
            margin: 20px 0;
        }

        .pagination .page-item {
            list-style: none;
            margin-bottom: 5px;
        }

        .pagination .page-link {
            display: block;
            padding: 8px 12px;
            margin: 2px;
            background-color: var(--card-bg);
            color: var(--text-color);
            border-color: var(--neon-green);
            box-shadow: var(--neon-green-shadow);
            transition: var(--transition);
            font-size: 0.9rem;
            min-width: 40px;
            text-align: center;
            text-decoration: none;
        }

        .pagination .page-link:hover {
            background-color: var(--neon-green);
            color: var(--dark-bg);
            border-color: var(--neon-green);
            box-shadow: 0 0 8px #39FF14, 0 0 16px #39FF14;
        }

        .pagination .page-item.active .page-link {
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

            .content {
                margin-left: 250px;
            }

            .toggle-btn {
                display: none;
            }

            .stats-grid {
                grid-template-columns: repeat(4, 1fr);
            }

            .table-responsive {
                display: block;
            }

            .transaction-card {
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
    <a href="transaction_list.php" class="active"><i class="fas fa-exchange-alt"></i> Transações</a>
    <a href="products_admin.php"><i class="fas fa-box"></i> Produtos</a>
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
            <h1>Lista de Transações</h1>
            <p>Gerencie todas as transações do sistema</p>
        </div>

        <?php if (isset($_SESSION['message'])): ?>
            <div class="alert alert-<?php echo $_SESSION['message']['type']; ?> alert-dismissible fade show" role="alert">
                <?php echo $_SESSION['message']['text']; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
            <?php unset($_SESSION['message']); ?>
        <?php endif; ?>

        <div class="stats-grid mb-4">
            <div class="stat-card">
                <h5>Total de Transações</h5>
                <p><?php echo $totalTransactions; ?></p>
            </div>
            <div class="stat-card paid">
                <h5>Depósitos Pagos</h5>
                <p><?php echo $paidDeposits; ?></p>
            </div>
            <div class="stat-card paid">
                <h5>Saques Pagos</h5>
                <p><?php echo $paidWithdrawals; ?></p>
            </div>
            <div class="stat-card danger">
                <h5>Depósitos Não Pagos</h5>
                <p><?php echo $unpaidDeposits; ?></p>
            </div>
            <div class="stat-card danger">
                <h5>Saques Não Pagos</h5>
                <p><?php echo $unpaidWithdrawals; ?></p>
            </div>
            <div class="stat-card last-deposit">
                <h5>Último Depósito ✅</h5>
                <?php if ($lastPaidDeposit): ?>
                    <p>R$ <?php echo number_format($lastPaidDeposit['amount'], 2, ',', '.'); ?><br><small>por: <?php echo htmlspecialchars($lastPaidDeposit['username'] ?? ''); ?></small></p>
                <?php else: ?>
                    <p>Nenhum</p>
                <?php endif; ?>
            </div>
            <div class="stat-card last-withdrawal">
                <h5>Último Saque ✅</h5>
                <?php if ($lastPaidWithdrawal): ?>
                    <p>R$ <?php echo number_format($lastPaidWithdrawal['amount'], 2, ',', '.'); ?><br><small>por: <?php echo htmlspecialchars($lastPaidWithdrawal['username'] ?? ''); ?></small></p>
                <?php else: ?>
                    <p>Nenhum</p>
                <?php endif; ?>
            </div>
            <div class="stat-card">
                <h5>Depósitos Hoje 📥</h5>
                <p>R$ <?php echo number_format($totalTodayCashinValue, 2, ',', '.'); ?> (<?php echo $totalTodayCashinCount; ?>)</p>
            </div>
            <div class="stat-card">
                <h5>Saques Hoje 📤</h5>
                <p>R$ <?php echo number_format($totalTodayCashoutValue, 2, ',', '.'); ?> (<?php echo $totalTodayCashoutCount; ?>)</p>
            </div>
            <div class="stat-card">
                <h5>Depósitos Ontem 📥</h5>
                <p>R$ <?php echo number_format($totalYesterdayCashinValue, 2, ',', '.'); ?> (<?php echo $totalYesterdayCashinCount; ?>)</p>
            </div>
            <div class="stat-card">
                <h5>Saques Ontem 📤</h5>
                <p>R$ <?php echo number_format($totalYesterdayCashoutValue, 2, ',', '.'); ?> (<?php echo $totalYesterdayCashoutCount; ?>)</p>
            </div>
        </div>

        <?php if ($mostTransactionsUser): ?>
            <div class="highlight-card mb-4">
                <h4>Usuário com mais transações (Total) 🏆</h4>
                <p><?php echo htmlspecialchars($mostTransactionsUser['username'] ?? ''); ?>: <?php echo $mostTransactionsUser['transaction_count']; ?> transações</p>
            </div>
        <?php endif; ?>

        <?php if ($mostPaidTransactionsUser): ?>
            <div class="highlight-card mb-4">
                <h4>Usuário com mais transações pagas 💸</h4>
                <p><?php echo htmlspecialchars($mostPaidTransactionsUser['username'] ?? ''); ?>: <?php echo $mostPaidTransactionsUser['paid_count']; ?> transações pagas</p>
            </div>
        <?php endif; ?>

        <div class="search-bar mb-4">
            <form method="get" action="">
                <div class="row g-2">
                    <div class="col-md-3 col-6">
                        <input type="text" name="search" class="form-control" placeholder="Buscar por usuário" value="<?php echo htmlspecialchars($search); ?>">
                    </div>
                    <div class="col-md-3 col-6">
                        <select name="type" class="form-select">
                            <option value="all" <?php echo $type_filter === 'all' ? 'selected' : ''; ?>>Todos os Tipos</option>
                            <option value="deposit" <?php echo $type_filter === 'deposit' ? 'selected' : ''; ?>>Depósito</option>
                            <option value="withdrawal" <?php echo $type_filter === 'withdrawal' ? 'selected' : ''; ?>>Saque</option>
                        </select>
                    </div>
                    <div class="col-md-3 col-6">
                        <select name="status" class="form-select">
                            <option value="all" <?php echo $status_filter === 'all' ? 'selected' : ''; ?>>Todos os Status</option>
                            <option value="PAID" <?php echo $status_filter === 'PAID' ? 'selected' : ''; ?>>Pago</option>
                            <option value="PENDING" <?php echo $status_filter === 'PENDING' ? 'selected' : ''; ?>>Pendente</option>
                            <option value="FAILED" <?php echo $status_filter === 'FAILED' ? 'selected' : ''; ?>>Falhou</option>
                            <option value="CANCELED" <?php echo $status_filter === 'CANCELED' ? 'selected' : ''; ?>>Cancelado</option>
                        </select>
                    </div>
                    <div class="col-md-3 col-6">
                        <select name="sort" class="form-select">
                            <option value="recent" <?php echo $sort_order === 'recent' ? 'selected' : ''; ?>>Mais Recentes</option>
                            <option value="oldest" <?php echo $sort_order === 'oldest' ? 'selected' : ''; ?>>Mais Antigas</option>
                        </select>
                    </div>
                    <div class="col-12">
                        <button class="btn btn-primary w-100" type="submit">
                            <i class="fas fa-filter"></i> Aplicar Filtros
                        </button>
                    </div>
                </div>
            </form>
        </div>

        <form method="post" action="" id="bulkDeleteForm">
            <div class="bulk-actions d-none d-md-flex">
                <span id="selectedCountDesktop">0 selecionado(s)</span>
                <button type="button" class="btn btn-danger" data-bs-toggle="modal" data-bs-target="#confirmBulkDeleteModal">
                    <i class="fas fa-trash"></i> Excluir
                </button>
            </div>
            
            <div class="bulk-actions-mobile d-flex d-md-none">
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" id="selectAllMobile">
                    <label class="form-check-label" for="selectAllMobile">
                        Marcar Tudo
                    </label>
                </div>
                <button type="button" class="btn btn-danger" data-bs-toggle="modal" data-bs-target="#confirmBulkDeleteModal">
                    <i class="fas fa-trash"></i> Excluir (<span id="selectedCountMobile">0</span>)
                </button>
            </div>

            <div class="table-responsive d-none d-md-block">
                <table class="table table-striped table-hover">
                    <thead>
                        <tr>
                            <th><input type="checkbox" id="selectAll"></th>
                            <th>ID</th>
                            <th>Usuário</th>
                            <th>Valor</th>
                            <th>Tipo</th>
                            <th>Status</th>
                            <th>Data</th>
                            <th>Postback URL</th>
                            <th>Documento</th>
                            <th>Ações</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($transactions)): ?>
                            <tr>
                                <td colspan="10" class="text-center">Nenhuma transação encontrada</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($transactions as $transaction): ?>
                                <tr>
                                    <td><input type="checkbox" name="selected_transactions[]" value="<?php echo $transaction['id']; ?>"></td>
                                    <td><?php echo $transaction['id']; ?></td>
                                    <td><?php echo htmlspecialchars($transaction['username'] ?? ''); ?></td>
                                    <td>R$ <?php echo number_format($transaction['amount'], 2, ',', '.'); ?></td>
                                    <td><?php echo htmlspecialchars($transaction['type'] ?? ''); ?></td>
                                    <td class="status-<?php echo strtolower($transaction['status'] ?? ''); ?>">
                                        <?php echo htmlspecialchars($transaction['status'] ?? ''); ?>
                                    </td>
                                    <td>
                                        <?php
                                        try {
                                            $createdAt = new DateTime($transaction['created_at'], new DateTimeZone('UTC'));
                                            $createdAt->setTimezone(new DateTimeZone('America/Sao_Paulo'));
                                            echo $createdAt->format('d/m/Y H:i:s');
                                        } catch (Exception $e) {
                                            echo htmlspecialchars($transaction['created_at'] ?? '');
                                        }
                                        ?>
                                    </td>
                                    <td><?php echo htmlspecialchars($transaction['postback_url'] ?? ''); ?></td>
                                    <td><?php echo htmlspecialchars($transaction['document'] ?? ''); ?></td>
                                    <td>
                                        <div class="d-flex">
                                            <a href="edit_transaction.php?id=<?php echo $transaction['id']; ?>" class="btn-action btn-edit me-2">
                                                <i class="fas fa-edit"></i> Editar
                                            </a>
                                            <button type="button" class="btn-action btn-delete" data-bs-toggle="modal" data-bs-target="#confirmDeleteModal" data-transaction-id="<?php echo $transaction['id']; ?>">
                                                <i class="fas fa-trash"></i> Excluir
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <div class="d-block d-md-none">
                <?php if (empty($transactions)): ?>
                    <div class="transaction-card text-center">
                        Nenhuma transação encontrada
                    </div>
                <?php else: ?>
                    <?php foreach ($transactions as $transaction): ?>
                        <div class="transaction-card mb-3">
                            <div class="card-row-checkbox">
                                <input type="checkbox" name="selected_transactions[]" value="<?php echo $transaction['id']; ?>" class="form-check-input">
                                <span class="card-label">ID:</span>
                                <span class="card-value"><?php echo $transaction['id']; ?></span>
                            </div>
                            <div class="card-row">
                                <span class="card-label">Usuário:</span>
                                <span class="card-value"><?php echo htmlspecialchars($transaction['username'] ?? ''); ?></span>
                            </div>
                            <div class="card-row">
                                <span class="card-label">Valor:</span>
                                <span class="card-value">R$ <?php echo number_format($transaction['amount'], 2, ',', '.'); ?></span>
                            </div>
                            <div class="card-row">
                                <span class="card-label">Tipo:</span>
                                <span class="card-value"><?php echo htmlspecialchars($transaction['type'] ?? ''); ?></span>
                            </div>
                            <div class="card-row">
                                <span class="card-label">Status:</span>
                                <span class="card-value status-<?php echo strtolower($transaction['status'] ?? ''); ?>">
                                    <?php echo htmlspecialchars($transaction['status'] ?? ''); ?>
                                </span>
                            </div>
                            <div class="card-row">
                                <span class="card-label">Data:</span>
                                <span class="card-value">
                                    <?php
                                    try {
                                        $createdAt = new DateTime($transaction['created_at'], new DateTimeZone('UTC'));
                                        $createdAt->setTimezone(new DateTimeZone('America/Sao_Paulo'));
                                        echo $createdAt->format('d/m/Y H:i:s');
                                    } catch (Exception $e) {
                                        echo htmlspecialchars($transaction['created_at'] ?? '');
                                    }
                                    ?>
                                </span>
                            </div>
                            <div class="card-row">
                                <span class="card-label">Postback URL:</span>
                                <span class="card-value"><?php echo htmlspecialchars($transaction['postback_url'] ?? ''); ?></span>
                            </div>
                            <div class="card-row">
                                <span class="card-label">Documento:</span>
                                <span class="card-value"><?php echo htmlspecialchars($transaction['document'] ?? ''); ?></span>
                            </div>
                            <div class="d-flex mt-3">
                                <a href="edit_transaction.php?id=<?php echo $transaction['id']; ?>" class="btn-action btn-edit me-2">
                                    <i class="fas fa-edit"></i> Editar
                                </a>
                                <button type="button" class="btn-action btn-delete" data-bs-toggle="modal" data-bs-target="#confirmDeleteModal" data-transaction-id="<?php echo $transaction['id']; ?>">
                                    <i class="fas fa-trash"></i> Excluir
                                </button>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </form>

        <nav>
            <ul class="pagination">
                <?php
                $queryParams = [
                    'search' => $search,
                    'type' => $type_filter,
                    'status' => $status_filter,
                    'sort' => $sort_order
                ];
                $queryString = http_build_query($queryParams);
                ?>
                <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                    <li class="page-item <?php echo $i === $page ? 'active' : ''; ?>">
                        <a class="page-link" href="?page=<?php echo $i; ?>&<?php echo $queryString; ?>"><?php echo $i; ?></a>
                    </li>
                <?php endfor; ?>
            </ul>
        </nav>
    </div>

    <div class="modal fade" id="confirmDeleteModal" tabindex="-1" aria-labelledby="confirmDeleteModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header bg-danger text-white">
                    <h5 class="modal-title" id="confirmDeleteModalLabel">Confirmar Exclusão</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p>Tem certeza que deseja **EXCLUIR** esta transação permanentemente?</p>
                    <p class="text-danger">Esta ação não pode ser desfeita.</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <a href="#" id="confirmDeleteButton" class="btn btn-danger">Excluir</a>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="confirmBulkDeleteModal" tabindex="-1" aria-labelledby="confirmBulkDeleteModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header bg-danger text-white">
                    <h5 class="modal-title" id="confirmBulkDeleteModalLabel">Confirmar Exclusão em Massa</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p>Tem certeza que deseja **EXCLUIR** todas as transações selecionadas permanentemente?</p>
                    <p class="text-danger">Esta ação não pode ser desfeita.</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" form="bulkDeleteForm" name="bulk_delete" class="btn btn-danger">Excluir Tudo</button>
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
                if (window.innerWidth <= 768) {
                    document.getElementById('sidebar').classList.remove('active');
                    document.getElementById('sidebarBackdrop').classList.remove('active');
                }
            });
        });

        // Lógica para o Modal de Confirmação de Item Único
        const confirmDeleteModal = document.getElementById('confirmDeleteModal');
        if (confirmDeleteModal) {
            confirmDeleteModal.addEventListener('show.bs.modal', function (event) {
                const button = event.relatedTarget;
                const transactionId = button.getAttribute('data-transaction-id');
                const confirmButton = confirmDeleteModal.querySelector('#confirmDeleteButton');
                confirmButton.href = 'delete_transaction.php?id=' + transactionId;
            });
        }
        
        // Lógica para o checkbox "Selecionar Todos" e contagem
        const selectAllDesktop = document.getElementById('selectAll');
        const selectAllMobile = document.getElementById('selectAllMobile');
        const selectedCountDesktop = document.getElementById('selectedCountDesktop');
        const selectedCountMobile = document.getElementById('selectedCountMobile');
        const checkboxes = document.querySelectorAll('input[name="selected_transactions[]"]');
        const bulkDeleteButton = document.querySelector('[data-bs-target="#confirmBulkDeleteModal"]');

        function updateSelectedCount() {
            const checkedCount = document.querySelectorAll('input[name="selected_transactions[]"]:checked').length;
            selectedCountDesktop.textContent = `${checkedCount} selecionado(s)`;
            selectedCountMobile.textContent = checkedCount;
            bulkDeleteButton.disabled = checkedCount === 0;
        }

        function syncCheckboxes(sourceCheckbox) {
            const isChecked = sourceCheckbox.checked;
            checkboxes.forEach(checkbox => {
                checkbox.checked = isChecked;
            });
            if (selectAllDesktop && sourceCheckbox !== selectAllDesktop) {
                selectAllDesktop.checked = isChecked;
            }
            if (selectAllMobile && sourceCheckbox !== selectAllMobile) {
                selectAllMobile.checked = isChecked;
            }
            updateSelectedCount();
        }

        if (selectAllDesktop) {
            selectAllDesktop.addEventListener('change', function() {
                syncCheckboxes(this);
            });
        }

        if (selectAllMobile) {
            selectAllMobile.addEventListener('change', function() {
                syncCheckboxes(this);
            });
        }
        
        checkboxes.forEach(checkbox => {
            checkbox.addEventListener('change', function() {
                const allChecked = Array.from(checkboxes).every(c => c.checked);
                if (selectAllDesktop) {
                    selectAllDesktop.checked = allChecked;
                }
                if (selectAllMobile) {
                    selectAllMobile.checked = allChecked;
                }
                updateSelectedCount();
            });
        });

        // Chamar na carga inicial
        document.addEventListener('DOMContentLoaded', function() {
            updateSelectedCount();
        });
    </script>
</body>
</html>