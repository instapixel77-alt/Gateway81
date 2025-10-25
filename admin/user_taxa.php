<?php
session_start();

// Inicia o buffer de saída para evitar problemas de header
ob_start();

// === VERIFICAÇÕES DE SEGURANÇA BÁSICAS ===
// Se não houver user_id na sessão, redireciona para login
if (!isset($_SESSION['user_id'])) {
    header('Location: ../login.php');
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

    $dsn = "mysql:host=$dbHost;dbname=$dbName;charset=utf8mb4";
    $pdo = new PDO($dsn, $dbUser, $dbPass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec("SET time_zone = '+00:00'");
} catch (PDOException $e) {
    error_log("Erro de conexão com o banco de dados no admin: " . $e->getMessage());
    header('Location: error.php');
    exit;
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
    header('Location: ../login.php');
    exit;
}

// === VERIFICAÇÃO DE AUTENTICAÇÃO 2FA ===
// Redireciona para 2FA se admin não tiver verificado na sessão atual
if (!isset($_SESSION['2fa_verified']) || $_SESSION['2fa_verified'] !== true) {
    $_SESSION['redirect_after_2fa'] = $_SERVER['REQUEST_URI'];
    header('Location: 2fa_verification.php');
    exit;
}

// === CONTAGEM DE DOCUMENTOS PENDENTES PARA MENU ===
// Obtém contagem para exibir badge no menu lateral
$totalPendingDocuments = 0;
try {
    $queryTotalPendingDocuments = "SELECT COUNT(*) FROM users_documents WHERE approved = 0";
    $stmtTotalPendingDocuments = $pdo->prepare($queryTotalPendingDocuments);
    $stmtTotalPendingDocuments->execute();
    $totalPendingDocuments = $stmtTotalPendingDocuments->fetchColumn();
} catch (PDOException $e) {
    error_log("Erro ao contar documentos pendentes: " . $e->getMessage());
}

// === ESTATÍSTICAS PARA DASHBOARD ===
// Coleta dados estatísticos sobre usuários e configurações de taxas
$totalUsers = 0;
$usersWithCustomTaxes = 0;
$usersWithGlobalTaxes = 0;

try {
    // Total de usuários no sistema
    $queryTotalUsers = "SELECT COUNT(*) FROM users";
    $stmtTotalUsers = $pdo->prepare($queryTotalUsers);
    $stmtTotalUsers->execute();
    $totalUsers = $stmtTotalUsers->fetchColumn();

    // Usuários com configurações personalizadas (qualquer campo customizado)
    $queryUsersWithCustom = "SELECT COUNT(*) FROM users WHERE tax_cashin_custom IS NOT NULL OR tax_cashout_custom IS NOT NULL OR tax_fixa_custom IS NOT NULL OR anti_fraude_min_custom IS NOT NULL OR withdraw_limit_daily_custom IS NOT NULL OR withdraw_limit_weekly_custom IS NOT NULL OR withdraw_limit_monthly_custom IS NOT NULL";
    $stmtUsersWithCustom = $pdo->prepare($queryUsersWithCustom);
    $stmtUsersWithCustom->execute();
    $usersWithCustomTaxes = $stmtUsersWithCustom->fetchColumn();

    // Usuários usando configurações globais
    $usersWithGlobalTaxes = $totalUsers - $usersWithCustomTaxes;
} catch (PDOException $e) {
    error_log("Erro ao buscar estatísticas de usuários: " . $e->getMessage());
}

// === VARIÁVEIS DE CONTROLE DE MENSAGENS ===
$message = '';
$message_type = '';
$user_data = null;
$search_input = '';

// === CAMPOS A SEREM BUSCADOS DO BANCO ===
// Define quais campos buscar para otimizar consultas
$fields_to_fetch = "id, username, email, tax_cashin_custom, tax_cashout_custom, tax_fixa_custom, anti_fraude_min_custom, withdraw_limit_daily_custom, withdraw_limit_weekly_custom, withdraw_limit_monthly_custom";

// === LÓGICA DE BUSCA DE USUÁRIO ===
// Processa formulário de busca por username ou email
if (isset($_GET['search_user'])) {
    $search_input = trim($_GET['search_user']);

    if (!empty($search_input)) {
        $stmt = $pdo->prepare("SELECT {$fields_to_fetch} FROM users WHERE username LIKE :search_input OR email LIKE :search_input LIMIT 1");
        $stmt->bindValue(':search_input', '%' . $search_input . '%');
        $stmt->execute();
        $user_data = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$user_data) {
            $message = "Usuário '" . htmlspecialchars($search_input) . "' não encontrado.";
            $message_type = "danger";
        }
    } else {
        $message = "Por favor, digite um nome de usuário ou e-mail para pesquisar.";
        $message_type = "warning";
    }
}

// === LÓGICA DE SALVAMENTO DE CONFIGURAÇÕES ===
// Processa formulário de salvamento de taxas personalizadas
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'save_user_taxes') {
    if (isset($_POST['user_id']) && is_numeric($_POST['user_id'])) {
        $user_id_to_save = (int)$_POST['user_id'];
        
        // Captura e sanitiza todos os valores do formulário
        $tax_cashin_custom = trim($_POST['tax_cashin_custom'] ?? '');
        $tax_cashout_custom = trim($_POST['tax_cashout_custom'] ?? '');
        $tax_fixa_custom = trim($_POST['tax_fixa_custom'] ?? '');
        $anti_fraude_min_custom = trim($_POST['anti_fraude_min_custom'] ?? '');
        $withdraw_limit_daily_custom = trim($_POST['withdraw_limit_daily_custom'] ?? '');
        $withdraw_limit_weekly_custom = trim($_POST['withdraw_limit_weekly_custom'] ?? '');
        $withdraw_limit_monthly_custom = trim($_POST['withdraw_limit_monthly_custom'] ?? '');

        // Converte valores vazios para NULL (usa configurações globais)
        $tax_cashin_custom_db = ($tax_cashin_custom === '') ? null : (float)$tax_cashin_custom;
        $tax_cashout_custom_db = ($tax_cashout_custom === '') ? null : (float)$tax_cashout_custom;
        $tax_fixa_custom_db = ($tax_fixa_custom === '') ? null : (float)$tax_fixa_custom;
        $anti_fraude_min_custom_db = ($anti_fraude_min_custom === '') ? null : (float)$anti_fraude_min_custom;
        $withdraw_limit_daily_custom_db = ($withdraw_limit_daily_custom === '') ? null : (float)$withdraw_limit_daily_custom;
        $withdraw_limit_weekly_custom_db = ($withdraw_limit_weekly_custom === '') ? null : (float)$withdraw_limit_weekly_custom;
        $withdraw_limit_monthly_custom_db = ($withdraw_limit_monthly_custom === '') ? null : (float)$withdraw_limit_monthly_custom;
        
        // Busca dados atuais do usuário para manter o formulário preenchido
        $stmt_current_data = $pdo->prepare("SELECT {$fields_to_fetch} FROM users WHERE id = :id LIMIT 1");
        $stmt_current_data->execute([':id' => $user_id_to_save]);
        $current_user_data = $stmt_current_data->fetch(PDO::FETCH_ASSOC);

        // === VALIDAÇÃO DE DADOS NUMÉRICOS ===
        // Verifica se todos os valores inseridos são numéricos válidos
        if ( ($tax_cashin_custom !== '' && !is_numeric($tax_cashin_custom)) ||
              ($tax_cashout_custom !== '' && !is_numeric($tax_cashout_custom)) ||
              ($tax_fixa_custom !== '' && !is_numeric($tax_fixa_custom)) ||
              ($anti_fraude_min_custom !== '' && !is_numeric($anti_fraude_min_custom)) ||
              ($withdraw_limit_daily_custom !== '' && !is_numeric($withdraw_limit_daily_custom)) ||
              ($withdraw_limit_weekly_custom !== '' && !is_numeric($withdraw_limit_weekly_custom)) ||
              ($withdraw_limit_monthly_custom !== '' && !is_numeric($withdraw_limit_monthly_custom)) ) {
            
            $message = "Por favor, insira valores numéricos válidos para todos os campos. Use '.' para decimais.";
            $message_type = "danger";
            
            // Re-busca dados do usuário para manter formulário preenchido
            $stmt_re_fetch = $pdo->prepare("SELECT {$fields_to_fetch} FROM users WHERE id = :id LIMIT 1");
            $stmt_re_fetch->execute([':id' => $user_id_to_save]);
            $user_data = $stmt_re_fetch->fetch(PDO::FETCH_ASSOC);
        } else {
            try {
                // === ATUALIZAÇÃO NO BANCO DE DADOS ===
                $stmt_update = $pdo->prepare("UPDATE users SET tax_cashin_custom = :cashin_tax, tax_cashout_custom = :cashout_tax, tax_fixa_custom = :fixa_tax, anti_fraude_min_custom = :antifraude_custom, withdraw_limit_daily_custom = :daily_limit, withdraw_limit_weekly_custom = :weekly_limit, withdraw_limit_monthly_custom = :monthly_limit WHERE id = :id");
                
                $stmt_update->bindParam(':cashin_tax', $tax_cashin_custom_db);
                $stmt_update->bindParam(':cashout_tax', $tax_cashout_custom_db);
                $stmt_update->bindParam(':fixa_tax', $tax_fixa_custom_db);
                $stmt_update->bindParam(':antifraude_custom', $anti_fraude_min_custom_db);
                $stmt_update->bindParam(':daily_limit', $withdraw_limit_daily_custom_db);
                $stmt_update->bindParam(':weekly_limit', $withdraw_limit_weekly_custom_db);
                $stmt_update->bindParam(':monthly_limit', $withdraw_limit_monthly_custom_db);
                $stmt_update->bindParam(':id', $user_id_to_save, PDO::PARAM_INT);
                
                $stmt_update->execute();
                
                $message = "Taxas e configurações de antifraude do usuário atualizadas com sucesso!";
                $message_type = "success";
                
                // Redireciona para evitar re-submissão do formulário
                $redirect_url = 'user_taxa.php?search_user=' . urlencode($current_user_data['username']) . '&message_type=' . $message_type . '&message=' . urlencode($message);
                header('Location: ' . $redirect_url);
                exit;

            } catch (PDOException $e) {
                $message = "Erro ao atualizar configurações: " . $e->getMessage();
                $message_type = "danger";
                error_log("Erro no DB ao atualizar configurações: " . $e->getMessage());
                
                // Re-busca dados do usuário para manter formulário preenchido
                $stmt_re_fetch = $pdo->prepare("SELECT {$fields_to_fetch} FROM users WHERE id = :id LIMIT 1");
                $stmt_re_fetch->execute([':id' => $user_id_to_save]);
                $user_data = $stmt_re_fetch->fetch(PDO::FETCH_ASSOC);
            }
        }
    } else {
        $message = "ID de usuário inválido para salvar configurações.";
        $message_type = "danger";
    }
}

// === CAPTURA DE MENSAGENS VIA URL ===
// Para mensagens vindas de redirect após salvamento
if (isset($_GET['message']) && isset($_GET['message_type'])) {
    $message = $_GET['message'];
    $message_type = $_GET['message_type'];
}

// === BUSCA CONFIGURAÇÕES GLOBAIS ===
// Obtém configurações globais do sistema para comparação
$global_config = [
    'tax_cashin' => 'N/A', 'tax_cashout' => 'N/A', 'tax_min' => 'N/A',
    'anti_fraude_min' => 'N/A', 'withdraw_limit_daily' => 'N/A',
    'withdraw_limit_weekly' => 'N/A', 'withdraw_limit_monthly' => 'N/A'
];
try {
    $stmt_global_config = $pdo->query("SELECT tax_cashin, tax_cashout, tax_min, anti_fraude_min, withdraw_limit_daily, withdraw_limit_weekly, withdraw_limit_monthly FROM config LIMIT 1");
    $fetched_config = $stmt_global_config->fetch(PDO::FETCH_ASSOC);
    if ($fetched_config) {
        $global_config = $fetched_config;
    }
} catch (PDOException $e) {
    error_log("Tabela 'config' ou colunas não encontradas: " . $e->getMessage());
}

// === BUSCA USUÁRIOS COM CONFIGURAÇÕES PERSONALIZADAS ===
// Lista todos os usuários que têm ao menos uma configuração customizada
$users_with_custom_config = [];
try {
    $stmt_custom_users = $pdo->query("SELECT {$fields_to_fetch}, username, email FROM users WHERE tax_cashin_custom IS NOT NULL OR tax_cashout_custom IS NOT NULL OR tax_fixa_custom IS NOT NULL OR anti_fraude_min_custom IS NOT NULL OR withdraw_limit_daily_custom IS NOT NULL OR withdraw_limit_weekly_custom IS NOT NULL OR withdraw_limit_monthly_custom IS NOT NULL ORDER BY username ASC");
    $users_with_custom_config = $stmt_custom_users->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log("Erro ao buscar usuários com configurações personalizadas: " . $e->getMessage());
}

ob_end_flush();
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Admin - Taxas de Usuários</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css">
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
            --warning-color: #ffa726;      /* Laranja mais claro */
            --info-color: #42a5f5;         /* Azul mais claro */
            --success-color: #66bb6a;      /* Verde mais claro */
            --primary-color: #29b6f6;      /* Azul primário mais claro */
            --secondary-color: #90a4ae;    /* Cinza mais claro */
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
            padding: 20px;
            border-radius: 10px;
            margin-bottom: 20px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.3);
            border-left: 4px solid var(--neon-green);
            text-align: center;
        }

        .header h1 {
            margin: 0;
            font-size: 1.8rem;
            font-weight: 700;
            color: var(--neon-green);
            text-shadow: 0 0 5px rgba(57, 255, 20, 0.5);
        }

        .header p {
            margin: 5px 0 0;
            font-size: 0.9rem;
            opacity: 0.9;
            color: var(--text-color);
        }

        /* === CARDS DE ESTATÍSTICAS === */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(130px, 1fr));
            gap: 12px;
            margin-bottom: 20px;
        }

        .stat-card {
            background: var(--card-bg);
            border-radius: 10px;
            padding: 15px;
            box-shadow: 0 3px 8px rgba(0, 0, 0, 0.3);
            border-left: 4px solid var(--neon-green);
            display: flex;
            flex-direction: column;
            justify-content: center;
            transition: transform 0.2s ease-in-out;
            color: var(--text-color);
        }
        
        .stat-card:hover {
            transform: translateY(-3px);
        }

        .stat-card.bg-info { border-left-color: var(--info-color); }
        .stat-card.bg-warning { border-left-color: var(--warning-color); }
        .stat-card.bg-danger { border-left-color: var(--danger-color); }
        .stat-card.bg-success { border-left-color: var(--success-color); }
        
        .stat-card h5 {
            font-size: 0.8rem;
            color: var(--text-muted-light);
            margin-bottom: 3px;
            font-weight: 600;
        }

        .stat-card p {
            font-size: 1.3rem;
            font-weight: 700;
            color: var(--neon-green);
            text-shadow: 0 0 5px rgba(57, 255, 20, 0.5);
            margin: 0;
        }

        /* === CARDS PRINCIPAIS (FORMULÁRIO E HISTÓRICO) === */
        .main-form-card, .history-card {
            background-color: var(--card-bg);
            border-radius: 10px;
            padding: 20px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.3);
            margin-bottom: 20px;
            color: var(--text-color);
        }
        .main-form-card h5, .history-card h5 {
            color: var(--neon-green);
            text-shadow: 0 0 3px rgba(57, 255, 20, 0.5);
            margin-bottom: 15px;
        }

        /* === ESTILOS DE FORMULÁRIO === */
        .form-label {
            font-weight: 600;
            color: var(--text-color);
            margin-bottom: 5px;
            font-size: 0.9rem;
        }

        .form-control {
            background-color: #2a2a2a;
            color: var(--text-color);
            border: 1px solid rgba(57, 255, 20, 0.5);
            border-radius: 8px;
            padding: 10px;
            margin-bottom: 12px;
            font-size: 0.9rem;
            transition: border-color 0.2s ease, box-shadow 0.2s ease;
        }
        .form-control::placeholder {
            color: var(--text-muted-light);
            opacity: 0.8;
        }
        
        .form-control:focus {
            border-color: var(--neon-green);
            box-shadow: 0 0 0 0.2rem rgba(57, 255, 20, 0.25);
            background-color: #2a2a2a;
            color: var(--text-color);
        }

        .form-text {
            color: var(--text-muted-light) !important;
            font-size: 0.8rem;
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
        
        .btn-info {
            background-color: var(--info-color);
            border-color: var(--info-color);
            color: white;
            font-weight: bold;
        }
        .btn-info:hover {
            background-color: #1976d2;
            border-color: #1976d2;
        }

        /* === CORREÇÃO DE ALINHAMENTO - BOTÃO DE PESQUISA === */
        .input-group > .form-control,
        .input-group > .btn {
            height: calc(1.5em + .75rem + 2px);
        }
        
        .input-group .btn {
            border-top-left-radius: 0;
            border-bottom-left-radius: 0;
        }

        /* === ALERTAS DE ANTIFRAUDE === */
        .alert-antifraude {
            background-color: rgba(255, 167, 38, 0.2);
            border-color: var(--warning-color);
            color: var(--warning-color);
            border-radius: 10px;
            padding: 12px 15px;
            margin-bottom: 15px;
            font-size: 0.9rem;
            display: flex;
            align-items: center;
        }

        .alert-antifraude i {
            margin-right: 8px;
        }

        /* === ESTILOS DE TABELA === */
        .table-responsive {
            border-radius: 10px;
            overflow: hidden;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.3);
            overflow-x: auto;
            background-color: var(--card-bg);
        }

        .table {
            font-size: 0.8rem;
            background-color: var(--card-bg);
            color: var(--text-color);
            margin-bottom: 0;
            --bs-table-bg: var(--card-bg);
            --bs-table-color: var(--text-color);
            --bs-table-hover-bg: #282828;
        }
        .table-striped > tbody > tr:nth-of-type(odd) > * {
            background-color: #1a1a1a;
        }

        .table thead tr {
            background-color: #282828;
        }

        .table th {
            font-weight: 600;
            color: var(--neon-green);
            border-bottom: 2px solid var(--neon-green);
        }

        .table th, .table td {
            padding: 10px;
            white-space: nowrap;
            vertical-align: middle;
        }

        .table tbody tr:hover {
            background-color: #282828;
        }
        
        /* === CORES CUSTOMIZADAS PARA CÉLULAS DA TABELA === */
        /* Todas as cores foram ajustadas para serem bem visíveis no tema escuro */
        .user-name-cell {
            color: var(--text-color) !important;
            font-weight: 500;
        }
        
        .taxa-custom-cashin {
            color: var(--success-color) !important;
            font-weight: 600;
        }
        
        .taxa-custom-cashout {
            color: var(--info-color) !important;
            font-weight: 600;
        }
        
        .taxa-custom-fixa {
            color: var(--warning-color) !important;
            font-weight: 600;
        }
        
        .taxa-custom-antifraude {
            color: var(--danger-color) !important;
            font-weight: 600;
        }
        
        .taxa-custom-limit {
            color: var(--primary-color) !important;
            font-weight: 600;
        }

        /* === OVERRIDE BOOTSTRAP TEXT-MUTED === */
        /* Força cor clara para todos os elementos com text-muted */
        .text-muted {
            color: var(--text-muted-light) !important;
            font-weight: 500;
        }

        /* === ESTADO VAZIO === */
        .empty-state {
            text-align: center;
            padding: 30px;
            color: var(--text-muted-light);
        }

        .empty-state i {
            color: var(--text-muted-light);
        }

        /* === ALERTAS DE SISTEMA === */
        .alert-success {
            background-color: rgba(102, 187, 106, 0.2);
            border-color: var(--success-color);
            color: var(--success-color);
        }
        .alert-danger {
            background-color: rgba(255, 107, 107, 0.2);
            border-color: var(--danger-color);
            color: var(--danger-color);
        }
        .alert-warning {
            background-color: rgba(255, 167, 38, 0.2);
            border-color: var(--warning-color);
            color: var(--warning-color);
        }

        /* === MODAL === */
        .modal-content {
            background-color: var(--card-bg);
            color: var(--text-color);
            border: 1px solid var(--neon-green);
            box-shadow: 0 0 15px rgba(57, 255, 20, 0.5);
        }

        .modal-header {
            background-color: var(--warning-color);
            color: var(--dark-bg);
            border-bottom-color: var(--warning-color);
        }
        .modal-header .btn-close {
            filter: invert(1);
        }
        .modal-body p {
            color: var(--text-color);
        }
        .modal-footer {
            border-top-color: #333;
        }
        .modal-footer .btn-warning {
            background-color: var(--warning-color);
            border-color: var(--warning-color);
            color: white;
            font-weight: bold;
        }
        .modal-footer .btn-warning:hover {
            background-color: #ff9800;
        }

        /* === MEDIA QUERIES PARA TELAS MAIORES === */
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

            .header h1 {
                font-size: 2rem;
            }

            .header p {
                font-size: 1rem;
            }

            .main-form-card, .history-card {
                padding: 30px;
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
    <a href="documents_list.php"><i class="fas fa-file-alt"></i> Documentos <?php if (isset($totalPendingDocuments) && $totalPendingDocuments > 0): ?> <span class="badge bg-warning text-dark"><?php echo $totalPendingDocuments; ?></span> <?php endif; ?></a>
    <a href="approved_documents.php"><i class="fas fa-check-double"></i> Documentos Aprovados</a>
    <a href="kyc.php"><i class="fas fa-id-card"></i> Sistema KYC</a>
    <a href="config_edit.php"><i class="fas fa-cogs"></i> Configurações</a>
    <a href="Webhooks.php"><i class="fas fa-link"></i> Webhooks</a>
    <a href="send_notification_admin.php"><i class="fas fa-bell"></i> Enviar Notificações</a>
    <a href="send_email_admin.php"><i class="fas fa-envelope"></i> Enviar E-mails</a>
    <a href="user_taxa.php" class="active"><i class="fas fa-percent"></i> Taxas de Usuários</a>
    <a href="env_settings.php"><i class="fas fa-file-invoice"></i> Configurações de Ambiente</a>
    <a href="../" class="text-danger"><i class="fas fa-sign-out-alt"></i> Voltar</a>
</div>

    <div class="content" id="content">
        <div class="header">
            <h1>Taxas de Usuários</h1>
            <p>Gerencie taxas personalizadas e configurações de antifraude por usuário</p>
        </div>
        
        <?php if (!empty($message)): ?>
            <div class="alert alert-<?php echo $message_type; ?> alert-dismissible fade show" role="alert">
                <?php echo htmlspecialchars($message); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>

        <div class="stats-grid">
            <div class="stat-card">
                <h5>Total de Usuários</h5>
                <p><?php echo $totalUsers; ?></p>
            </div>
            <div class="stat-card bg-success">
                <h5>Taxas Customizadas</h5>
                <p><?php echo $usersWithCustomTaxes; ?></p>
            </div>
            <div class="stat-card bg-info">
                <h5>Taxas Globais</h5>
                <p><?php echo $usersWithGlobalTaxes; ?></p>
            </div>
            <div class="stat-card bg-warning">
                <h5>% Customizadas</h5>
                <p><?php echo $totalUsers > 0 ? round(($usersWithCustomTaxes / $totalUsers) * 100, 1) : 0; ?>%</p>
            </div>
        </div>

        <div class="main-form-card">
            <h5 class="mb-3">Pesquisar Usuário</h5>
            <form method="GET" action="user_taxa.php">
                <div class="input-group mb-3">
                    <input type="text" class="form-control" name="search_user" placeholder="Nome de usuário ou e-mail" value="<?php echo htmlspecialchars($search_input); ?>" required>
                    <button class="btn btn-primary" type="submit">
                        <i class="fas fa-search"></i> Pesquisar
                    </button>
                </div>
            </form>

            <?php if ($user_data): ?>
                <hr class="my-4">
                <h5 class="mb-3">Editar Configurações para: <?php echo htmlspecialchars($user_data['username']); ?> (<?php echo htmlspecialchars($user_data['email']); ?>)</h5>
                
                <div class="alert-antifraude">
                    <i class="fas fa-shield-alt"></i> <strong>Atenção:</strong> As configurações personalizadas têm prioridade sobre as globais. Deixe os campos vazios para usar as configurações globais do sistema.
                </div>

                <form id="saveUserTaxesForm" method="POST" action="user_taxa.php">
                    <input type="hidden" name="action" value="save_user_taxes">
                    <input type="hidden" name="user_id" value="<?php echo htmlspecialchars($user_data['id']); ?>">
                    <input type="hidden" name="search_input" value="<?php echo htmlspecialchars($search_input); ?>"> 

                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label for="tax_cashin_custom" class="form-label">Taxa de Cash-in Personalizada (%)</label>
                                <input type="number" step="0.0001" min="0" class="form-control" id="tax_cashin_custom" name="tax_cashin_custom"  
                                    value="<?php echo htmlspecialchars($user_data['tax_cashin_custom'] ?? ''); ?>" 
                                    placeholder="Deixe em branco para usar a taxa global (<?php echo htmlspecialchars($global_config['tax_cashin'] ?? 'N/A'); ?>%)">
                                <small class="form-text">A taxa padrão global é <?php echo htmlspecialchars($global_config['tax_cashin'] ?? 'N/A'); ?>%. Deixe este campo vazio para que este usuário utilize a taxa global.</small>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label for="tax_cashout_custom" class="form-label">Taxa de Cash-out Personalizada (%)</label>
                                <input type="number" step="0.0001" min="0" class="form-control" id="tax_cashout_custom" name="tax_cashout_custom"  
                                    value="<?php echo htmlspecialchars($user_data['tax_cashout_custom'] ?? ''); ?>"
                                    placeholder="Deixe em branco para usar a taxa global (<?php echo htmlspecialchars($global_config['tax_cashout'] ?? 'N/A'); ?>%)">
                                <small class="form-text">A taxa padrão global é <?php echo htmlspecialchars($global_config['tax_cashout'] ?? 'N/A'); ?>%. Deixe este campo vazio para que este usuário utilize a taxa global.</small>
                            </div>
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label for="tax_fixa_custom" class="form-label">Taxa Fixa Personalizada (R$)</label>
                                <input type="number" step="0.01" min="0" class="form-control" id="tax_fixa_custom" name="tax_fixa_custom"  
                                    value="<?php echo htmlspecialchars($user_data['tax_fixa_custom'] ?? ''); ?>"
                                    placeholder="Deixe em branco para usar a taxa mínima global (R$ <?php echo htmlspecialchars(number_format($global_config['tax_min'] ?? 0, 2, ',', '.') ?? 'N/A'); ?>)">
                                <small class="form-text">A taxa mínima padrão global é R$ <?php echo htmlspecialchars(number_format($global_config['tax_min'] ?? 0, 2, ',', '.') ?? 'N/A'); ?>. Deixe este campo vazio para que este usuário utilize a taxa mínima global.</small>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label for="anti_fraude_min_custom" class="form-label"><i class="fas fa-shield-alt text-warning"></i> Limite Antifraude Personalizado (R$)</label>
                                <input type="number" step="0.01" min="0" class="form-control" id="anti_fraude_min_custom" name="anti_fraude_min_custom"  
                                    value="<?php echo htmlspecialchars($user_data['anti_fraude_min_custom'] ?? ''); ?>"
                                    placeholder="Deixe em branco para usar o limite global (R$ <?php echo htmlspecialchars(number_format($global_config['anti_fraude_min'] ?? 0, 2, ',', '.') ?? 'N/A'); ?>)">
                                <small class="form-text"><strong>Importante:</strong> Saques iguais ou superiores a este valor irão desativar automaticamente o cash-out do usuário. O limite padrão global é R$ <?php echo htmlspecialchars(number_format($global_config['anti_fraude_min'] ?? 0, 2, ',', '.') ?? 'N/A'); ?>.</small>
                            </div>
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-4">
                            <div class="mb-3">
                                <label for="withdraw_limit_daily_custom" class="form-label">Limite de Saque Diário (R$)</label>
                                <input type="number" step="0.01" min="0" class="form-control" id="withdraw_limit_daily_custom" name="withdraw_limit_daily_custom"
                                    value="<?php echo htmlspecialchars($user_data['withdraw_limit_daily_custom'] ?? ''); ?>"
                                    placeholder="Deixe em branco para usar o limite global (R$ <?php echo htmlspecialchars(number_format($global_config['withdraw_limit_daily'] ?? 0, 2, ',', '.') ?? 'N/A'); ?>)">
                                <small class="form-text">Defina um limite diário de saque. O limite global é R$ <?php echo htmlspecialchars(number_format($global_config['withdraw_limit_daily'] ?? 0, 2, ',', '.') ?? 'N/A'); ?>.</small>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="mb-3">
                                <label for="withdraw_limit_weekly_custom" class="form-label">Limite de Saque Semanal (R$)</label>
                                <input type="number" step="0.01" min="0" class="form-control" id="withdraw_limit_weekly_custom" name="withdraw_limit_weekly_custom"
                                    value="<?php echo htmlspecialchars($user_data['withdraw_limit_weekly_custom'] ?? ''); ?>"
                                    placeholder="Deixe em branco para usar o limite global (R$ <?php echo htmlspecialchars(number_format($global_config['withdraw_limit_weekly'] ?? 0, 2, ',', '.') ?? 'N/A'); ?>)">
                                <small class="form-text">Defina um limite semanal de saque. O limite global é R$ <?php echo htmlspecialchars(number_format($global_config['withdraw_limit_weekly'] ?? 0, 2, ',', '.') ?? 'N/A'); ?>.</small>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="mb-3">
                                <label for="withdraw_limit_monthly_custom" class="form-label">Limite de Saque Mensal (R$)</label>
                                <input type="number" step="0.01" min="0" class="form-control" id="withdraw_limit_monthly_custom" name="withdraw_limit_monthly_custom"
                                    value="<?php echo htmlspecialchars($user_data['withdraw_limit_monthly_custom'] ?? ''); ?>"
                                    placeholder="Deixe em branco para usar o limite global (R$ <?php echo htmlspecialchars(number_format($global_config['withdraw_limit_monthly'] ?? 0, 2, ',', '.') ?? 'N/A'); ?>)">
                                <small class="form-text">Defina um limite mensal de saque. O limite global é R$ <?php echo htmlspecialchars(number_format($global_config['withdraw_limit_monthly'] ?? 0, 2, ',', '.') ?? 'N/A'); ?>.</small>
                            </div>
                        </div>
                    </div>

                    <div class="d-grid gap-2 mt-4">
                        <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#confirmSaveModal">
                            <i class="fas fa-save"></i> Salvar Todas as Configurações
                        </button>
                    </div>
                </form>
            <?php endif; ?>
        </div>
        
        <div class="history-card">
            <h5 class="mb-3">Usuários com Configurações Personalizadas</h5>
            <?php if (!empty($users_with_custom_config)): ?>
                <div class="table-responsive">
                    <table class="table table-striped table-hover">
                        <thead>
                            <tr>
                                <th>Usuário</th>
                                <th>Email</th>
                                <th>Taxa Cash-in (%)</th>
                                <th>Taxa Cash-out (%)</th>
                                <th>Taxa Fixa (R$)</th>
                                <th>Antifraude (R$)</th>
                                <th>Limite Diário (R$)</th>
                                <th>Limite Semanal (R$)</th>
                                <th>Limite Mensal (R$)</th>
                                <th>Ações</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($users_with_custom_config as $user): ?>
                                <tr>
                                    <td class="user-name-cell"><?php echo htmlspecialchars($user['username']); ?></td>
                                    <td class="user-name-cell"><?php echo htmlspecialchars($user['email']); ?></td>
                                    <td class="taxa-custom-cashin"><?php echo $user['tax_cashin_custom'] !== null ? htmlspecialchars(number_format($user['tax_cashin_custom'], 2, ',', '.')) . '%' : '<span class="text-muted">Global</span>'; ?></td>
                                    <td class="taxa-custom-cashout"><?php echo $user['tax_cashout_custom'] !== null ? htmlspecialchars(number_format($user['tax_cashout_custom'], 2, ',', '.')) . '%' : '<span class="text-muted">Global</span>'; ?></td>
                                    <td class="taxa-custom-fixa"><?php echo $user['tax_fixa_custom'] !== null ? 'R$ ' . htmlspecialchars(number_format($user['tax_fixa_custom'], 2, ',', '.')) : '<span class="text-muted">Global</span>'; ?></td>
                                    <td class="taxa-custom-antifraude">
                                        <?php if ($user['anti_fraude_min_custom'] !== null): ?>
                                            <i class="fas fa-shield-alt"></i> R$ <?php echo htmlspecialchars(number_format($user['anti_fraude_min_custom'], 2, ',', '.')); ?>
                                        <?php else: ?>
                                            <span class="text-muted">Global</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="taxa-custom-limit"><?php echo $user['withdraw_limit_daily_custom'] !== null ? 'R$ ' . htmlspecialchars(number_format($user['withdraw_limit_daily_custom'], 2, ',', '.')) : '<span class="text-muted">Global</span>'; ?></td>
                                    <td class="taxa-custom-limit"><?php echo $user['withdraw_limit_weekly_custom'] !== null ? 'R$ ' . htmlspecialchars(number_format($user['withdraw_limit_weekly_custom'], 2, ',', '.')) : '<span class="text-muted">Global</span>'; ?></td>
                                    <td class="taxa-custom-limit"><?php echo $user['withdraw_limit_monthly_custom'] !== null ? 'R$ ' . htmlspecialchars(number_format($user['withdraw_limit_monthly_custom'], 2, ',', '.')) : '<span class="text-muted">Global</span>'; ?></td>
                                    <td>
                                        <a href="?search_user=<?php echo urlencode($user['username']); ?>" class="btn btn-sm btn-info" title="Editar">
                                            <i class="fas fa-edit"></i>
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="empty-state">
                    <i class="fas fa-users-slash fa-2x mb-3"></i>
                    <p>Nenhum usuário com configurações personalizadas encontrado.</p>
                </div>
            <?php endif; ?>
        </div>
    </div>
    
    <div class="modal fade" id="confirmSaveModal" tabindex="-1" aria-labelledby="confirmSaveModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header bg-warning text-dark">
                    <h5 class="modal-title" id="confirmSaveModalLabel">Confirmar Alterações</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p>Tem certeza que deseja **salvar** as alterações nas configurações personalizadas deste usuário?</p>
                    <p class="text-danger">Esta ação irá sobrepor as configurações globais apenas para este usuário.</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-warning" id="submitSaveForm" form="saveUserTaxesForm">Confirmar e Salvar</button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // === CONTROLES DE SIDEBAR RESPONSIVA ===
        document.addEventListener('DOMContentLoaded', function() {
            // Toggle da sidebar em dispositivos móveis
            document.getElementById('toggleSidebar').addEventListener('click', function() {
                document.getElementById('sidebar').classList.toggle('active');
                document.getElementById('sidebarBackdrop').classList.toggle('active');
            });
            
            // Fecha sidebar ao clicar no backdrop
            document.getElementById('sidebarBackdrop').addEventListener('click', function() {
                document.getElementById('sidebar').classList.remove('active');
                this.classList.remove('active');
            });

            // Fecha sidebar ao clicar em links (apenas em mobile)
            document.querySelectorAll('.sidebar a').forEach(link => {
                link.addEventListener('click', function() {
                    if (window.innerWidth <= 768) {
                        document.getElementById('sidebar').classList.remove('active');
                        document.getElementById('sidebarBackdrop').classList.remove('active');
                    }
                });
            });
            
            // === SUBMISSÃO DO FORMULÁRIO VIA MODAL ===
            const submitSaveFormBtn = document.getElementById('submitSaveForm');
            if (submitSaveFormBtn) {
                submitSaveFormBtn.addEventListener('click', function() {
                    document.getElementById('saveUserTaxesForm').submit();
                });
            }
        });
    </script>
</body>
</html>