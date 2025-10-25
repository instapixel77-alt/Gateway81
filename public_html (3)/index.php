<?php
session_start();

include('libs/updateUserInfo.php');

if (!isset($_SESSION['user_id'])) {
    header("Location: /BR");
    exit();
}

if (isset($_SESSION['documents_checked'])) {
    if($_SESSION['documents_checked'] == 0) {
        header("Location: /settings");
        exit();
    }
}

// Lógica de conexão e busca de notificações
function connectdb245() {
    $dbHost = getenv('DB_HOST');
    $dbName = getenv('DB_NAME');
    $dbUser = getenv('DB_USER');
    $dbPass = getenv('DB_PASS');

    try {
        $pdo = new PDO("mysql:host=$dbHost;dbname=$dbName", $dbUser, $dbPass);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        return $pdo;
    } catch (PDOException $e) {
        error_log("Erro ao conectar ao banco de dados: " . $e->getMessage());
        return null;
    }
}

$pdo_notifications = connectdb245();
$notifications = [];
$unreadCount = 0;

if ($pdo_notifications && isset($_SESSION['user_id'])) {
    $userId = $_SESSION['user_id'];

    // Contar notificações não lidas e não vistas para o usuário, incluindo as globais.
    $stmtUnread = $pdo_notifications->prepare("
        SELECT COUNT(n.id)
        FROM notifications n
        LEFT JOIN user_notification_reads unr ON n.id = unr.notification_id AND unr.user_id = :user_id
        WHERE (n.user_id = :user_id OR n.user_id IS NULL) AND (unr.is_read IS NULL OR unr.is_read = FALSE)
    ");
    $stmtUnread->bindParam(':user_id', $userId, PDO::PARAM_INT);
    if ($stmtUnread->execute()) {
        $unreadCount = $stmtUnread->fetchColumn();
    }

    // Buscar as notificações mais recentes para o usuário, incluindo as globais.
    $stmtNotifications = $pdo_notifications->prepare("
        SELECT
            n.id, n.message, n.created_at, n.sender_name
        FROM
            notifications n
        LEFT JOIN
            user_notification_reads unr ON n.id = unr.notification_id AND unr.user_id = :user_id
        WHERE
            (n.user_id = :user_id OR n.user_id IS NULL) AND (unr.is_read IS NULL OR unr.is_read = FALSE)
        ORDER BY
            n.created_at DESC
        LIMIT 10
    ");
    $stmtNotifications->bindParam(':user_id', $userId, PDO::PARAM_INT);
    if ($stmtNotifications->execute()) {
        $notifications = $stmtNotifications->fetchAll(PDO::FETCH_ASSOC);
    }
}

// Lógica para os cards do dashboard
$pdo_cards = connectdb245();
$totalAmount = 0;
$averageAmount = 0;
$transactionCount = 0;

if ($pdo_cards && isset($_SESSION['user_id'])) {
    $userId = $_SESSION['user_id'];

    // Saldo disponível
    $balance_stmt = $pdo_cards->prepare("SELECT balance FROM users WHERE id = :id");
    $balance_stmt->bindParam(':id', $userId, PDO::PARAM_INT);
    $balance_stmt->execute();
    $balance_result = $balance_stmt->fetch(PDO::FETCH_ASSOC);
    $_SESSION['balance'] = $balance_result['balance'] ?? 0;

    // Faturamento total
    $total_amount_stmt = $pdo_cards->prepare("SELECT SUM(amount) AS total FROM transactions WHERE status = 'PAID' AND (user_id = :user_id OR external_id = :user_id)");
    $total_amount_stmt->bindParam(':user_id', $userId, PDO::PARAM_INT);
    $total_amount_stmt->execute();
    $totalAmount = $total_amount_stmt->fetch(PDO::FETCH_ASSOC)['total'] ?? 0;

    // Média de transação
    $avg_amount_stmt = $pdo_cards->prepare("SELECT AVG(amount) AS avg_amount FROM transactions WHERE status = 'PAID' AND (user_id = :user_id OR external_id = :user_id)");
    $avg_amount_stmt->bindParam(':user_id', $userId, PDO::PARAM_INT);
    $avg_amount_stmt->execute();
    $averageAmount = $avg_amount_stmt->fetch(PDO::FETCH_ASSOC)['avg_amount'] ?? 0;

    // Contagem de transações
    $count_stmt = $pdo_cards->prepare("SELECT COUNT(*) AS count FROM transactions WHERE status = 'PAID' AND (user_id = :user_id OR external_id = :user_id)");
    $count_stmt->bindParam(':user_id', $userId, PDO::PARAM_INT);
    $count_stmt->execute();
    $transactionCount = $count_stmt->fetch(PDO::FETCH_ASSOC)['count'] ?? 0;
}
?>
<!DOCTYPE html>
<html lang="pt-br" dir="ltr" data-nav-layout="vertical" data-theme-mode="dark" data-header-styles="dark" data-menu-styles="dark" data-toggled="close">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, minimum-scale=1.0, user-scalable=no">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <title> <?php include 'libs/get_site_name.php'; ?> - Início </title>
    <meta name="Description" content="Dashboard principal do gateway de pagamento <?php include 'libs/get_site_name.php'; ?>">
    <meta name="Author" content="BAZEUS">
    <meta name="keywords" content="Gateway de pagamento">
    <link rel="icon" href="<?php include 'libs/get_site_favicon.php'; ?>" type="image/x-icon">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Orbitron:wght@400;500;600;700;800&family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">

    <script src="assets/libs/choices.js/public/assets/scripts/choices.min.js"></script>
    <script src="assets/js/main.js"></script>
    <link id="style" href="assets/libs/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <?php include 'libs/config_css.php'; ?>
    <link href="assets/css/icons.css" rel="stylesheet">
    <link href="assets/libs/node-waves/waves.min.css" rel="stylesheet">
    <link href="assets/libs/simplebar/simplebar.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/libs/flatpickr/flatpickr.min.css">
    <link rel="stylesheet" href="assets/libs/@simonwep/pickr/themes/nano.min.css">
    <link rel="stylesheet" href="assets/libs/choices.js/public/assets/styles/choices.min.css">

    <?php
    // This block is preserved but the new CSS will override its values for a consistent futuristic look.
    try {
        $dbHost = $_ENV['DB_HOST'];
        $dbnome = $_ENV['DB_NAME'];
        $dbUser = $_ENV['DB_USER'];
        $dbPass = $_ENV['DB_PASS'];

        $dsn = "mysql:host=$dbHost;dbname=$dbnome;charset=utf8";
        $pdo = new PDO($dsn, $dbUser, $dbPass);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        $query = "SELECT primary_color, secondary_color FROM config LIMIT 1";
        $stmt = $pdo->prepare($query);
        $stmt->execute();
        $config = $stmt->fetch(PDO::FETCH_ASSOC);

        $primaryRgb = isset($config['primary_color']) ? $config['primary_color'] : '0, 203, 161';
        $secondaryRgb = isset($config['secondary_color']) ? $config['secondary_color'] : '69, 214, 91';
    } catch (PDOException $e) {
        die("Erro ao conectar ao banco de dados: " . $e->getMessage());
    }
    ?>
    <style>
/* Tema Pixup - Cores Escuras Modernas */
:root {
    /* --- FUNDO E BASE --- */
    --dark-bg: #1a1a1a; /* Fundo principal escuro */
    --card-bg: #2d2d2d; /* Fundo de cartões */
    --border-color-neon: #404040; /* Bordas suaves */
    
    /* --- CORES PRINCIPAIS (Tema Pixup) --- */
    --primary-color: #00D4AA; /* Verde Pixup principal */
    --secondary-color: #0099CC; /* Azul secundário */
    --accent-color: #FF6B35; /* Laranja de destaque */
    
    /* --- TEXTO E ESTADOS --- */
    --text-light: #FFFFFF; /* Branco puro */
    --text-muted: #B0B0B0; /* Cinza claro */
    --text-secondary: #888888; /* Cinza médio */
    --danger-color: #FF4757; /* Vermelho */
    --warning-color: #FFA502; /* Amarelo/laranja */
    --success-color: #2ED573; /* Verde sucesso */

    /* --- RGB para Efeitos --- */
    --primary-rgb: 0, 212, 170; /* Verde Pixup */
    --secondary-rgb: 0, 153, 204; /* Azul */
    --body-bg-rgb: 26, 26, 26; /* Fundo escuro */
    --card-bg-rgb: 45, 45, 45; /* Cartões */

    /* --- COMPONENTES --- */
    --form-control-bg: #2d2d2d;
    --border-color: rgba(255, 255, 255, 0.1);
    --menu-bg-color: #2d2d2d;
}

        body, .side-menu__label, .fw-medium, .fs-15, p, .form-check-label, .btn, .card-title, .modal-title, .fs-14 {
            font-family: 'Poppins', sans-serif !important;
        }

        h1, h2, h3, h4, h5, h6, .fs-25, .fs-20, .fs-18, .page-header-breadcrumb {
            font-family: 'Poppins', sans-serif !important;
            font-weight: 600 !important;
        }
        
        body {
            background-color: var(--dark-bg) !important;
            color: var(--text-light) !important;
        }

        .page {
            background-color: var(--dark-bg) !important;
        }

        .main-content {
            background-color: transparent !important;
        }

        /* Animação de brilho para botões e links */
        @keyframes neon-glow {
            0%, 100% {
                box-shadow: 0 0 5px var(--primary-neon-green), 0 0 10px var(--primary-neon-green), 0 0 20px var(--primary-neon-green), 0 0 40px var(--primary-neon-green) inset;
                border-color: var(--primary-neon-green);
            }
            50% {
                box-shadow: 0 0 2px var(--secondary-neon-blue), 0 0 4px var(--secondary-neon-blue), 0 0 8px var(--secondary-neon-blue);
                border-color: var(--secondary-neon-blue);
            }
        }
        
        .btn-neon, .btn-outline-light, .side-menu__item, .list-group-item:hover, .dropdown-item:hover, .dropdown-item:focus {
            transition: all 0.3s ease-in-out;
        }
        
        .btn-neon {
            background: var(--secondary-neon-blue);
            color: var(--dark-bg);
            border: none;
            box-shadow: 0 0 10px rgba(77, 124, 255, 0.6);
        }
        .btn-neon:hover {
            background: var(--primary-neon-green);
            color: var(--dark-bg);
            box-shadow: 0 0 15px rgba(0, 240, 160, 0.8);
            transform: translateY(-2px);
        }

        /* Header e Sidebar - Estilo Pixup */
        .app-header {
            background: var(--card-bg);
            border-bottom: 1px solid var(--border-color);
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.2);
        }
        
        .app-sidebar, .main-sidebar-header {
            background: var(--card-bg) !important;
            border-right: 1px solid var(--border-color);
        }
        
        .side-menu__item.active, .side-menu__item:hover {
            color: var(--primary-color) !important;
            background-color: rgba(0, 212, 170, 0.1) !important;
            border-radius: 8px;
            margin: 2px 8px;
        }
        .side-menu__icon {
            color: var(--primary-color) !important;
        }
        .side-menu__label {
            color: var(--text-light) !important;
        }
        .side-menu__angle {
            color: var(--text-muted);
        }

        /* Cards do Dashboard - Estilo Pixup */
        .card.custom-card {
            background-color: var(--card-bg);
            border: 1px solid var(--border-color);
            border-radius: 16px;
            transition: transform 0.2s ease, box-shadow 0.2s ease;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.3);
        }
        .card.custom-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(0, 212, 170, 0.2);
        }
        .card-header {
            background-color: transparent;
            border-bottom: 1px solid var(--border-color);
            padding: 1.5rem 1.5rem 1rem 1.5rem;
        }
        .card-title {
            color: var(--text-muted);
            font-weight: 500;
            font-size: 0.875rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        .fs-25, .fs-18 {
            color: var(--primary-color) !important;
            font-weight: 700 !important;
        }
        .fs-15 {
            color: var(--text-muted);
            font-size: 0.875rem;
        }
        .page-header-breadcrumb p {
            color: var(--text-light);
            font-size: 1.5rem;
            font-weight: 600;
        }
        
        /* Botões de Período */
        .btn-outline-light {
            --bs-btn-color: var(--text-light);
            --bs-btn-border-color: var(--border-color-neon);
            --bs-btn-hover-bg: rgba(var(--primary-rgb), 0.2);
            --bs-btn-hover-border-color: var(--primary-neon-green);
        }
        /* CORREÇÃO AQUI */
        .btn-check:checked+.btn-outline-light {
            background-color: rgba(77, 124, 255, 0.3) !important;
            border-color: var(--secondary-neon-blue) !important;
            color: var(--secondary-neon-blue) !important;
            box-shadow: 0 0 15px rgba(77, 124, 255, 0.5) !important;
        }
        
        /* Tabelas */
        .table {
            --bs-table-bg: transparent;
            --bs-table-border-color: var(--border-color-neon);
            --bs-table-color: var(--text-light);
            --bs-table-striped-bg: rgba(224, 224, 224, 0.03);
        }
        .table thead th {
            color: var(--secondary-neon-blue);
        }
        .table-primary {
            --bs-table-bg: rgba(var(--primary-rgb), 0.1);
            color: var(--primary-neon-green) !important;
        }
        .table-danger {
            --bs-table-bg: rgba(255, 77, 138, 0.1);
            color: var(--danger-neon) !important;
        }
        .text-success, .text-danger {
            font-weight: 600;
        }
        .text-success {
            color: var(--primary-neon-green) !important;
        }
        .text-danger {
            color: var(--danger-neon) !important;
        }
        .saldo-mes {
            color: var(--text-light);
            background-color: var(--card-bg);
            border-top: 1px solid var(--border-color-neon);
        }

        /* Dropdowns e Notificações */
        .dropdown-menu {
            background-color: var(--card-bg) !important;
            border: 1px solid var(--border-color-neon);
            box-shadow: 0 0 20px rgba(0, 240, 160, 0.2);
        }
        .dropdown-item {
            color: var(--text-light);
        }
        .dropdown-item:hover {
            background-color: rgba(77, 124, 255, 0.1);
            color: var(--secondary-neon-blue);
        }
        .dropdown-divider {
            border-top: 1px solid var(--border-color-neon);
        }
        /* POSIÇÃO CORRIGIDA AQUI */
        .header-icon-badge {
            position: absolute;
            top: 5px;
            right: 5px;
            font-size: 10px;
            padding: 3px 6px;
            line-height: 1;
            background-color: var(--danger-neon) !important;
            box-shadow: 0 0 10px var(--danger-neon);
        }
        .header-link.position-relative {
            position: relative;
        }
        /* FIM DA POSIÇÃO CORRIGIDA */

        /* Modais */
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
        .btn-close {
            filter: invert(1) grayscale(100%) brightness(200%);
        }
        .list-group-item {
            background-color: transparent;
            border-color: var(--border-color-neon);
            color: var(--text-light);
            padding: 1.25rem 1rem;
        }
        .list-group-item:hover {
            background-color: rgba(var(--primary-rgb), 0.1);
            box-shadow: 0 0 5px rgba(0, 240, 160, 0.2);
        }
        .ultimas_transacoes .text-muted {
            color: var(--text-muted) !important;
        }
        .customer-count {
            color: var(--primary-neon-green);
            text-shadow: 0 0 5px rgba(0, 240, 160, 0.5);
        }
        .customer-count.return {
            color: var(--danger-neon);
            text-shadow: 0 0 5px rgba(255, 77, 138, 0.5);
        }
        
        #no-notifications-message {
            padding: 2rem !important;
        }
        .dropdown-body::-webkit-scrollbar {
            width: 8px;
        }
        .dropdown-body::-webkit-scrollbar-track {
            background: var(--card-bg);
        }
        .dropdown-body::-webkit-scrollbar-thumb {
            background-color: var(--border-color-neon);
            border-radius: 4px;
        }
        .modal-footer {
            border-top: 1px solid var(--border-color-neon);
            background-color: var(--card-bg);
        }

        /* Toast Styles - Tema Neon Escuro */
        .toast-container {
            z-index: 10000;
            position: fixed;
            top: 25px;
            right: 30px;
            display: flex;
            flex-direction: column;
            gap: 10px;
        }

        .toast {
            position: relative;
            border-radius: 8px;
            background: var(--card-bg);
            padding: 20px 35px 20px 25px;
            box-shadow: 0 0 15px rgba(0, 240, 160, 0.3);
            border-left: 8px solid var(--primary-neon-green);
            overflow: hidden;
            transform: translateX(calc(100% + 30px));
            transition: all 0.5s cubic-bezier(0.68, -0.55, 0.25, 1.35);
            display: block !important;
            min-width: 350px;
        }

        .toast.active {
            transform: translateX(0);
        }

        .toast-error {
            border-left-color: var(--danger-neon);
            box-shadow: 0 0 15px rgba(255, 77, 138, 0.3);
        }

        .toast-warning {
            border-left-color: var(--accent-purple);
            box-shadow: 0 0 15px rgba(166, 83, 248, 0.3);
        }

        .toast-content {
            display: flex;
            align-items: center;
        }

        .toast-check {
            display: flex;
            justify-content: center;
            align-items: center;
            background: linear-gradient(to right, var(--primary-neon-green), var(--secondary-neon-blue)) !important;
            border-radius: 50%;
            color: var(--dark-bg);
            font-size: 20px;
            width: 40px;
            height: 40px;
            font-weight: bold;
        }

        .toast-error .toast-check {
            background: var(--danger-neon) !important;
            color: var(--dark-bg);
        }

        .toast-warning .toast-check {
            background: var(--accent-purple) !important;
            color: var(--dark-bg);
        }

        .message {
            display: flex;
            flex-direction: column;
            margin: 0 16px;
        }

        .message-text {
            font-size: 16px;
            font-weight: 600;
        }

        .text-1 {
            color: var(--primary-neon-green);
        }

        .toast-error .text-1 {
            color: var(--danger-neon);
        }

        .toast-warning .text-1 {
            color: var(--accent-purple);
        }

        .text-2 {
            color: var(--text-light);
            font-weight: 400;
            font-size: 14px;
        }

        .progress {
            position: absolute;
            bottom: 0;
            left: 0;
            height: 3px;
            width: 100%;
            background: var(--border-color-neon);
        }

        .progress::before {
            content: "";
            position: absolute;
            bottom: 0;
            right: 0;
            height: 100%;
            width: 100%;
            background: linear-gradient(to right, var(--primary-neon-green), var(--secondary-neon-blue));
        }

        .progress.active::before {
            animation: progress 5s linear forwards;
        }

        @keyframes progress {
            100% {
                right: 100%;
            }
        }

        .toast-close {
            position: absolute;
            top: 10px;
            right: 15px;
            padding: 5px;
            cursor: pointer;
            opacity: 0.7;
            color: var(--text-muted);
        }

        .toast-close:hover {
            opacity: 1;
        }

        .toast-btn:hover {
            background-color: #0fbd35;
        }

        /* ========== ESTILOS PARA CORREÇÃO DO PIX - NÃO ABRIR TECLADO ========== */
        
        /* Input helper invisível (fallback) - POSIÇÃO FIXA FORA DA TELA */
        .copy-helper-input {
            position: fixed !important;
            left: -99999px !important;
            top: -99999px !important;
            width: 1px !important;
            height: 1px !important;
            opacity: 0 !important;
            pointer-events: none !important;
            z-index: -1 !important;
            border: none !important;
            background: transparent !important;
            font-size: 1px !important;
        }

        /* Feedback visual de cópia */
        .copy-success-notification {
            position: fixed;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            background: var(--primary-neon-green);
            color: var(--dark-bg);
            padding: 15px 25px;
            border-radius: 8px;
            font-weight: 600;
            font-size: 16px;
            z-index: 9999;
            opacity: 0;
            transition: all 0.3s ease;
            box-shadow: 0 0 20px rgba(0, 240, 160, 0.8);
        }
        
        .copy-success-notification.show {
            opacity: 1;
        }

        /* ========== FIM DOS ESTILOS PIX ========== */
        
        /* Navegação Inferior Móvel - Estilo Pixup */
        .mobile-bottom-nav {
            position: fixed;
            bottom: 0;
            left: 0;
            right: 0;
            background: var(--card-bg);
            border-top: 1px solid var(--border-color);
            z-index: 1000;
            box-shadow: 0 -2px 10px rgba(0, 0, 0, 0.3);
        }
        
        .bottom-nav-container {
            display: flex;
            justify-content: space-around;
            align-items: center;
            padding: 0.5rem 0;
        }
        
        .bottom-nav-item {
            display: flex;
            flex-direction: column;
            align-items: center;
            text-decoration: none;
            color: var(--text-muted);
            padding: 0.5rem;
            border-radius: 8px;
            transition: all 0.2s ease;
            min-width: 60px;
        }
        
        .bottom-nav-item:hover,
        .bottom-nav-item.active {
            color: var(--primary-color);
            background-color: rgba(0, 212, 170, 0.1);
        }
        
        .bottom-nav-item i {
            font-size: 1.2rem;
            margin-bottom: 0.2rem;
        }
        
        .bottom-nav-item span {
            font-size: 0.7rem;
            font-weight: 500;
        }
        
        /* Ajuste do conteúdo principal para navegação móvel */
        @media (max-width: 767.98px) {
            .main-content {
                padding-bottom: 80px;
            }
        }

    </style>
</head>

<body>
<div id="loader">
    <img src="assets/images/media/loader.svg" alt="">
</div>
<div class="page">
    <div class="offcanvas offcanvas-end" tabindex="-1" id="switcher-canvas" aria-labelledby="offcanvasRightLabel" style="display:none;">
        <div class="offcanvas-body">
        </div>
    </div>
    <header class="app-header">
        <div class="main-header-container container-fluid">
            <div class="header-content-left">
                <div class="header-element">
                    <div class="horizontal-logo">
                        <a href="./" class="header-logo">
                            <img src="<?php include 'libs/get_site_logo.php'; ?>" alt="logo" class="desktop-logo">
                            <img src="<?php include 'libs/get_site_toggle_logo.php'; ?>" alt="logo" class="toggle-logo">
                            <img src="<?php include 'libs/get_site_logo.php'; ?>" alt="logo" class="desktop-dark">
                            <img src="<?php include 'libs/get_site_toggle_logo.php'; ?>" alt="logo" class="toggle-dark">
                        </a>
                    </div>
                </div>
                <div class="header-element mx-lg-0 mx-2 sidemenu-toggle" data-bs-toggle="sidebar">
                    <a aria-label="Hide Sidebar" class="header-link animated-arrow hor-toggle horizontal-navtoggle"><span></span></a>
                </div>
            </div>
            <ul class="header-content-right">
                <li class="header-element header-theme-mode" style="display:none;">
                    <a href="javascript:void(0);" class="header-link layout-setting">
                        <span class="light-layout">
                            <i class="bi bi-moon header-link-icon"></i>
                        </span>
                        <span class="dark-layout">
                            <i class="bi bi-brightness-high header-link-icon"></i>
                        </span>
                    </a>
                </li>
                <li class="header-element custom-dropdown">
                    <a href="javascript:void(0);" class="header-link position-relative" id="notificationIcon" data-bs-toggle="modal" data-bs-target="#notificationModal">
                        <i class="bi bi-bell header-link-icon"></i>
                        <span class="badge bg-danger rounded-pill header-icon-badge" id="notification-count" style="display: <?= $unreadCount > 0 ? 'inline-block' : 'none' ?>;"><?= $unreadCount ?></span>
                    </a>
                </li>
                <li class="header-element custom-dropdown">
                    <a href="javascript:void(0);" class="header-link dropdown-toggle" id="mainHeaderProfile" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false">
                        <i class="ri-user-line header-link-icon"></i>
                    </a>
                    <ul class="main-header-dropdown dropdown-menu pt-0 overflow-hidden header-profile-dropdown dropdown-menu-end" aria-labelledby="mainHeaderProfile">
                        <li><a class="dropdown-item d-flex align-items-center" href="profile"><i class="bi bi-person fs-18 me-2 op-7"></i>Perfil</a></li>
                        <li><a class="dropdown-item d-flex align-items-center" href="logout"><i class="bi bi-box-arrow-right fs-18 me-2 op-7"></i>Sair</a></li>
                    </ul>
                </li>
            </ul>
        </div>
    </header>
    <aside class="app-sidebar sticky" id="sidebar">
        <div class="main-sidebar-header">
            <a href="./" class="header-logo d-flex align-items-center">
                <div>
                    <img src="<?php include 'libs/get_site_logo.php'; ?>" alt="logo" class="desktop-logo">
                    <img src="<?php include 'libs/get_site_toggle_logo.php'; ?>" alt="logo" class="toggle-dark mini_logo">
                    <img src="<?php include 'libs/get_site_logo.php'; ?>" alt="logo" class="desktop-dark">
                    <img src="<?php include 'libs/get_site_toggle_logo.php'; ?>" alt="logo" class="toggle-logo mini_logo">
                </div> <?php include 'libs/check_pay_logo.php'; ?>
            </a>
        </div>
        <div class="main-sidebar" id="sidebar-scroll">
            <nav class="main-menu-container nav nav-pills flex-column sub-open">
                <div class="slide-left" id="slide-left">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="#7b8191" width="24" height="24" viewBox="0 0 24 24">
                        <path d="M13.293 6.293 7.586 12l5.707 5.707 1.414-1.414L10.414 12l4.293-4.293z"></path>
                    </svg>
                </div>
                <ul class="main-menu">
                    <li class="slide">
                        <a href="./" class="side-menu__item">
                            <i class="bi bi-house side-menu__icon"></i>
                            <span class="side-menu__label">Dashboard</span>
                        </a>
                    </li>
                    <li class="slide">
                        <a class="side-menu__item openModal" data-target="libs/includes/gerar_pix">
                            <i class="bi bi-plus-circle side-menu__icon"></i>
                            <span class="side-menu__label">Receber Pagamento</span>
                        </a>
                    </li>
                    <li class="slide">
                        <a class="side-menu__item openModal" data-target="libs/includes/gerar_saque">
                            <i class="bi bi-arrow-up-circle side-menu__icon"></i>
                            <span class="side-menu__label">Transferir</span>
                        </a>
                    </li> <?php
                    if(isset($_SESSION['documents_checked']) && $_SESSION['documents_checked'] == 1) {
                        ?>                     <li class="slide">
                        <a href="cashin" class="side-menu__item">
                            <i class="bi bi-list-ul side-menu__icon"></i>
                            <span class="side-menu__label">Relatórios</span>
                        </a>
                    </li>
                    <li class="slide">
                        <a href="keys" class="side-menu__item">
                            <i class="bi bi-key side-menu__icon"></i>
                            <span class="side-menu__label">Configurações</span>
                        </a>
                    </li> <?php
                    }
                    ?>
                </ul>
                <div class="slide-right" id="slide-right"><svg xmlns="http://www.w3.org/2000/svg" fill="#7b8191" width="24" height="24" viewBox="0 0 24 24">
                        <path d="M10.707 17.707 16.414 12l-5.707-5.707-1.414 1.414L13.586 12l-4.293 4.293z"></path>
                    </svg></div>
            </nav>
        </div>
    </aside>
    <div class="main-content app-content">
        <div class="container-fluid">
            <div class="d-flex align-items-center justify-content-between my-4 page-header-breadcrumb flex-wrap gap-2">
                <div>
                    <p class="fw-medium fs-20 mb-0">Boas vindas, João</p>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <div class="bg-primary rounded-circle p-2" style="background-color: rgba(0, 212, 170, 0.2) !important;">
                        <i class="bi bi-calendar3 text-primary" style="color: var(--primary-color) !important;"></i>
                    </div>
                    <div class="bg-primary rounded-circle p-2" style="background-color: rgba(0, 212, 170, 0.2) !important;">
                        <i class="bi bi-brightness-high text-primary" style="color: var(--primary-color) !important;"></i>
                    </div>
                    <div class="bg-primary rounded-circle p-2" style="background-color: rgba(0, 212, 170, 0.2) !important;">
                        <i class="bi bi-bell text-primary" style="color: var(--primary-color) !important;"></i>
                    </div>
                </div>
            </div>
            <div class="row">
                <div class="col-md-12 col-xl-12">
                    <div class="row">
                        <div class="col-md-6 col-lg-3 col-xl-3">
                            <div class="card custom-card overflow-hidden">
                                <div class="card-body p-4">
                                    <div class="d-flex align-items-center justify-content-between mb-3">
                                        <div class="fs-15 text-muted">Saldo Disponível</div>
                                        <div class="bg-primary rounded-circle p-2" style="background-color: rgba(0, 212, 170, 0.2) !important;">
                                            <i class="bi bi-wallet2 text-primary" style="color: var(--primary-color) !important;"></i>
                                        </div>
                                    </div>
                                    <div class="fs-25 fw-bold mb-1"> R$ <?= str_replace('.', ',', number_format($_SESSION['balance'], 2)) ?> </div>
                                    <div class="fs-12 text-muted">Saldo disponível para saque</div>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-6 col-lg-3 col-xl-3">
                            <div class="card custom-card overflow-hidden">
                                <div class="card-body p-4">
                                    <div class="d-flex align-items-center justify-content-between mb-3">
                                        <div class="fs-15 text-muted">Recebido Hoje</div>
                                        <div class="bg-success rounded-circle p-2" style="background-color: rgba(46, 213, 115, 0.2) !important;">
                                            <i class="bi bi-arrow-down-circle text-success" style="color: var(--success-color) !important;"></i>
                                        </div>
                                    </div>
                                    <div class="fs-25 fw-bold mb-1">R$ 0,00</div>
                                    <div class="fs-12 text-muted">Total faturado no dia</div>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-6 col-lg-3 col-xl-3">
                            <div class="card custom-card overflow-hidden">
                                <div class="card-body p-4">
                                    <div class="d-flex align-items-center justify-content-between mb-3">
                                        <div class="fs-15 text-muted">Bloqueio Cautelar</div>
                                        <div class="bg-warning rounded-circle p-2" style="background-color: rgba(255, 165, 2, 0.2) !important;">
                                            <i class="bi bi-lock text-warning" style="color: var(--warning-color) !important;"></i>
                                        </div>
                                    </div>
                                    <div class="fs-25 fw-bold mb-1">R$ 0,00</div>
                                    <div class="fs-12 text-muted">MEDs em disputa</div>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-6 col-lg-3 col-xl-3">
                            <div class="card custom-card overflow-hidden">
                                <div class="card-body p-4">
                                    <div class="d-flex align-items-center justify-content-between mb-3">
                                        <div class="fs-15 text-muted">Faturamento Total</div>
                                        <div class="bg-info rounded-circle p-2" style="background-color: rgba(0, 153, 204, 0.2) !important;">
                                            <i class="bi bi-graph-up text-info" style="color: var(--secondary-color) !important;"></i>
                                        </div>
                                    </div>
                                    <div class="fs-25 fw-bold mb-1">R$ <?= str_replace('.', ',', number_format($totalAmount, 2)) ?></div>
                                    <div class="fs-12 text-muted">Valor total de vendas</div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Seção Taxa de Estorno -->
            <div class="row mb-4">
                <div class="col-12">
                    <div class="card custom-card">
                        <div class="card-body p-4">
                            <div class="row align-items-center">
                                <div class="col-md-8">
                                    <h6 class="mb-2" style="color: var(--text-light);">Taxa de estorno</h6>
                                    <div class="d-flex align-items-center gap-3">
                                        <div class="fs-20 fw-bold" style="color: var(--primary-color);">0,19%</div>
                                        <div class="bg-primary rounded p-1 px-2" style="background-color: rgba(0, 212, 170, 0.2) !important;">
                                            <i class="bi bi-arrow-repeat" style="color: var(--primary-color);"></i>
                                        </div>
                                    </div>
                                    <div class="fs-12 text-muted mt-1">Lançamentos futuros</div>
                                </div>
                                <div class="col-md-4 text-end">
                                    <div class="fs-25 fw-bold mb-1">R$ 0,00</div>
                                    <div class="fs-12 text-muted">Valor em lançamentos futuros</div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="row">
                <div class="col-md-12 col-lg-12 col-xl-12">
                    <div class="card custom-card overflow-hidden">
                        <div class="card-header justify-content-between">
                            <div class="card-title"> Total Transacionado Por Período </div>
                            <div class="btn-group" role="group" aria-label="Basic radio toggle button group">
                                <input type="radio" class="btn-check" name="btnradio" id="btnradio1" checked>
                                <label class="btn btn-outline-light" for="btnradio1">Últimos 7 dias</label>
                                <input type="radio" class="btn-check" name="btnradio" id="btnradio2">
                                <label class="btn btn-outline-light" for="btnradio2">Mês Atual</label>
                                <input type="radio" class="btn-check" name="btnradio" id="btnradio3">
                                <label class="btn btn-outline-light" for="btnradio3">Semestre</label>
                            </div>
                        </div>
                        <div class="card-body">
                            <div id="earning-reports"></div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="row d-flex align-items-stretch">
                <div class="col-md-8 col-lg-8 col-xl-8 h-100">
                    <?php
                    $report = ['entradasPix' => 0, 'entradasTransferencia' => 0, 'saidasPixApi' => 0, 'saidasTransferencia' => 0, 'taxas' => 0, 'totalEntradas' => 0, 'totalSaidas' => 0, 'saldoMes' => 0];
                    if ($pdo_cards && isset($_SESSION['user_id'])) {
                        $userId = $_SESSION['user_id'];
                        $currentMonth = date('Y-m');

                        $query = "SELECT * FROM transactions WHERE (user_id = :user_id OR external_id = :user_id) AND DATE_FORMAT(created_at, '%Y-%m') = :month AND status = 'PAID' ORDER BY created_at DESC";
                        $stmt = $pdo_cards->prepare($query);
                        $stmt->bindParam(':user_id', $userId, PDO::PARAM_INT);
                        $stmt->bindParam(':month', $currentMonth, PDO::PARAM_STR);
                        $stmt->execute();
                        
                        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                            if ($row['api'] == 1 && $row['type'] != 'INTERNAL_TRANSFER') {
                                if ($row['type'] == 'DEPOSIT') {
                                    $report['entradasPix'] += $row['amount'];
                                } elseif ($row['type'] == 'WITHDRAW') {
                                    $report['saidasPixApi'] += $row['amount'];
                                    $report['taxas'] += $row['tax'];
                                }
                            } else {
                                if ($row['type'] == 'DEPOSIT') {
                                    $report['entradasTransferencia'] += $row['amount'];
                                } elseif ($row['type'] == 'WITHDRAW') {
                                    $report['saidasTransferencia'] += $row['amount'];
                                    $report['taxas'] += $row['tax'];
                                } elseif ($row['type'] == 'INTERNAL_TRANSFER') {
                                    if ($row['user_id'] != $userId) {
                                        $report['entradasTransferencia'] += $row['amount'];
                                    } else {
                                        $report['saidasTransferencia'] += $row['amount'];
                                        $report['taxas'] += $row['tax'];
                                    }
                                }
                            }
                        }
                        $report['totalEntradas'] = $report['entradasPix'] + $report['entradasTransferencia'];
                        $report['totalSaidas'] = $report['saidasPixApi'] + $report['saidasTransferencia'] + $report['taxas'];
                        $report['saldoMes'] = $report['totalEntradas'] - $report['totalSaidas'];
                    }
                    ?>
                    <div class="card custom-card h-100">
                        <div class="card-header">
                            <div class="card-title">Relatório do Mês Atual</div>
                        </div>
                        <div class="table-responsive">
                            <table class="table text-nowrap">
                                <thead>
                                    <tr>
                                        <th scope="col">Entradas</th>
                                        <th scope="col" class="text-end">Valor</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr>
                                        <th scope="row">PIX</th>
                                        <td class="text-end"><span>R$ <?php echo number_format($report['entradasPix'], 2, ',', '.'); ?></span></td>
                                    </tr>
                                    <tr>
                                        <th scope="row">Transferência</th>
                                        <td class="text-end"><span>R$ <?php echo number_format($report['entradasTransferencia'], 2, ',', '.'); ?></span></td>
                                    </tr>
                                </tbody>
                                <tr class="table-primary">
                                    <th scope="row">Total Entradas</th>
                                    <td class="text-end"><span>R$ <?php echo number_format($report['totalEntradas'], 2, ',', '.'); ?></span></td>
                                </tr>
                                <thead>
                                    <tr>
                                        <th scope="col">Saídas</th>
                                        <th scope="col" class="text-end">Valor</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr>
                                        <th scope="row">PIX API</th>
                                        <td class="text-end"><span>R$ <?php echo number_format($report['saidasPixApi'], 2, ',', '.'); ?></span></td>
                                    </tr>
                                    <tr>
                                        <th scope="row">Transferência</th>
                                        <td class="text-end"><span>R$ <?php echo number_format($report['saidasTransferencia'], 2, ',', '.'); ?></span></td>
                                    </tr>
                                    <tr>
                                        <th scope="row">Taxas</th>
                                        <td class="text-end"><span>R$ <?php echo number_format($report['taxas'], 2, ',', '.'); ?></span></td>
                                    </tr>
                                </tbody>
                                <tr class="table-danger">
                                    <th scope="row">Total Saídas</th>
                                    <td class="text-end"><span>R$ <?php echo number_format($report['totalSaidas'], 2, ',', '.'); ?></span></td>
                                </tr>
                            </table>
                        </div>
                        <p class="text-center saldo-mes">SALDO DO MÊS: R$ <?php echo number_format($report['saldoMes'], 2, ',', '.'); ?></p>
                    </div>
                </div>

                <div class="col-md-4 col-lg-4 col-xl-4 h-100">
                    <div class="card custom-card overflow-hidden h-100">
                        <div class="card-header justify-content-between">
                            <div class="card-title"> Resumo Ùltimas Transações </div>
                        </div>
                        
                        <?php
                        $last_transactions = [];
                        $totalEntradas = 0;
                        $totalSaidas = 0;

                        if ($pdo_cards && isset($_SESSION['user_id'])) {
                            $userId = $_SESSION['user_id'];
                            $query = "SELECT t.*, u.username FROM transactions t LEFT JOIN users u ON t.external_id = u.id WHERE t.status = 'PAID' AND (t.user_id = :user_id OR t.external_id = :user_id) ORDER BY t.created_at DESC LIMIT 5";
                            $stmt = $pdo_cards->prepare($query);
                            $stmt->bindParam(':user_id', $userId, PDO::PARAM_INT);
                            $stmt->execute();
                            $last_transactions = $stmt->fetchAll(PDO::FETCH_ASSOC);

                            foreach ($last_transactions as $row) {
                                if ($row['type'] == 'DEPOSIT') {
                                    $totalEntradas += $row['amount'];
                                } elseif ($row['type'] == 'WITHDRAW') {
                                    $totalSaidas += $row['amount'];
                                } elseif ($row['type'] == 'INTERNAL_TRANSFER') {
                                    if ($row['external_id'] == $userId) {
                                        $totalEntradas += $row['amount'];
                                    } else {
                                        $totalSaidas += $row['amount'];
                                    }
                                }
                            }
                        }
                        ?>
                        <div class="card-body p-0 crm-card-chart">
                            <div class="row border-bottom pb-3" style="margin: 20px 0;">
                                <div class="col ps-3 p-0">
                                    <div class="text-center">
                                        <span class="fs-18 customer-count new"> R$ <?php echo number_format($totalEntradas, 2, ',', '.'); ?> </span>
                                        <div class="fs-14">Entradas</div>
                                    </div>
                                </div>
                                <div class="col pe-3 p-0">
                                    <div class="text-center">
                                        <span class="fs-18 customer-count return"> R$ <?php echo number_format($totalSaidas, 2, ',', '.'); ?> </span>
                                        <div class="fs-14">Saídas</div>
                                    </div>
                                </div>
                            </div>
                            <div>
                                <ul class="list-group list-group-flush ultimas_transacoes">
                                    <?php foreach ($last_transactions as $transaction): ?>
                                    <li class="list-group-item">
                                        <a href="javascript:void(0);">
                                            <div class="d-flex align-items-center">
                                                <div class="avatar avatar-md online avatar-rounded me-2">
                                                    <img src="assets/images/currencies/pix.png" alt="img">
                                                </div>
                                                <div class="flex-fill">
                                                    <span class="fs-14">
                                                        <?php
                                                        if (isset($_SESSION['user_id']) && $transaction['external_id'] != $_SESSION['user_id']) {
                                                            echo htmlspecialchars($transaction['nome']);
                                                        } else {
                                                            $externalUserId = $transaction['user_id'];
                                                            $query = "SELECT username FROM users WHERE id = ?";
                                                            $stmt = $pdo_cards->prepare($query);
                                                            $stmt->bindParam(1, $externalUserId, PDO::PARAM_INT);
                                                            $stmt->execute();
                                                            $externalUser = $stmt->fetch(PDO::FETCH_ASSOC);
                                                            if ($externalUser) {
                                                                echo htmlspecialchars($externalUser['username']);
                                                            } else {
                                                                echo 'Usuário desconhecido';
                                                            }
                                                        }
                                                        ?>
                                                    </span>
                                                    <div class="fs-12 text-muted"> <?php echo !empty($transaction['document']) ? htmlspecialchars($transaction['document']) : 'Transferência Interna'; ?> </div>
                                                </div>
                                                <div class="ms-auto text-end">
                                                    <?php
                                                    $valor = number_format(abs($transaction['amount']), 2, ',', '.');
                                                    if ($transaction['type'] == 'DEPOSIT' || ($transaction['type'] == 'INTERNAL_TRANSFER' && $transaction['external_id'] == $userId)) {
                                                        echo "<span class='text-success fw-semibold'>+ R$ $valor</span>";
                                                    } else {
                                                        echo "<span class='text-danger fw-semibold'>- R$ $valor</span>";
                                                    }
                                                    ?>
                                                </div>
                                            </div>
                                        </a>
                                    </li>
                                    <?php endforeach; ?>
                                </ul>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Navegação Inferior Móvel - Estilo Pixup -->
    <div class="mobile-bottom-nav d-md-none">
        <div class="bottom-nav-container">
            <a href="./" class="bottom-nav-item active">
                <i class="bi bi-house"></i>
                <span>Dashboard</span>
            </a>
            <a href="#" class="bottom-nav-item openModal" data-target="libs/includes/gerar_pix">
                <i class="bi bi-plus-circle"></i>
                <span>Receber</span>
            </a>
            <a href="cashin" class="bottom-nav-item">
                <i class="bi bi-list-ul"></i>
                <span>Relatórios</span>
            </a>
            <a href="keys" class="bottom-nav-item">
                <i class="bi bi-key"></i>
                <span>Config</span>
            </a>
        </div>
    </div>
</div>
<div id="responsive-overlay"></div>
<div class="modal fade" id="notificationModal" tabindex="-1" aria-labelledby="notificationModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="notificationModalLabel">Avisos e Notificações</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-0">
                <ul class="list-group list-group-flush">
                    <?php if (count($notifications) > 0): ?>
                        <?php foreach ($notifications as $notification): ?>
                            <?php $formattedDate = (new DateTime($notification['created_at']))->format('d/m/Y H:i'); ?>
                            <li class="list-group-item d-flex justify-content-between align-items-center">
                                <div>
                                    <p class="fs-14 fw-semibold mb-1"><?= htmlspecialchars($notification['sender_name'] ?? 'Notificação do Sistema') ?></p>
                                    <p class="text-muted mb-0"><?= htmlspecialchars($notification['message']) ?></p>
                                    <span class="fs-12 text-muted"><?= $formattedDate ?></span>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <li class="list-group-item text-center py-5">
                            <p class="text-muted fs-16 fw-semibold mb-3">Nenhuma notificação recente.</p>
                        </li>
                    <?php endif; ?>
                </ul>
            </div>
            <div class="modal-footer">
                <a href="/notifications" class="btn btn-primary w-100">Ver Tudo</a>
            </div>
        </div>
    </div>
</div>
<script src="assets/js/jquery-3.6.1.min.js"></script>
<script src="assets/libs/@popperjs/core/umd/popper.min.js"></script>
<script src="assets/libs/bootstrap/js/bootstrap.bundle.min.js"></script>
<script src="assets/js/defaultmenu.min.js"></script>
<script src="assets/libs/node-waves/waves.min.js"></script>
<script src="assets/js/sticky.js"></script>
<script src="assets/libs/simplebar/simplebar.min.js"></script>
<script src="assets/js/simplebar.js"></script>
<script src="assets/libs/@simonwep/pickr/pickr.es5.min.js"></script>
<script src="assets/libs/apexcharts/apexcharts.min.js"></script>
<script src="assets/js/sales-dashboard.js"></script>
<script src="assets/js/custom.js"></script>
<script src="assets/js/custom-switcher.min.js"></script>
<div class="modal fade" id="modalConteudo" tabindex="-1" aria-labelledby="modalConteudo" data-bs-backdrop="static" data-bs-keyboard="false" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
        </div>
    </div>
</div>

<!-- Input helper invisível para fallback da cópia PIX -->
<input type="text" id="copyHelperInput" class="copy-helper-input" tabindex="-1" readonly>

<!-- Notificação de cópia bem-sucedida -->
<div id="copySuccessNotification" class="copy-success-notification">
    <i class="bi bi-check-circle me-2"></i>
    Código PIX copiado!
</div>

<script>
$(document).ready(function() {
    $('[data-bs-toggle="tooltip"]').tooltip();
    $('[data-bs-toggle="popover"]').popover();

    $(document).on('click', '.openModal', function(e) {
        e.preventDefault();
        var modalUrl = $(this).data('target');
        if (modalUrl) {
            $.get(modalUrl)
                .done(function(response) {
                    $('#modalConteudo .modal-content').html(response);
                    var myModal = new bootstrap.Modal(document.getElementById('modalConteudo'));
                    myModal.show();
                    
                    // Configurar eventos específicos para diferentes modais
                    if (modalUrl.includes('transferencia_interna')) {
                        $('#modalConteudo').off('submit', '#internalTransferForm').on('submit', '#internalTransferForm', function(formEvent) {
                            formEvent.preventDefault();
                            var form = $(this);
                            $.ajax({
                                url: form.attr('action'),
                                method: form.attr('method'),
                                data: form.serialize(),
                                dataType: 'json',
                                success: function(transferResponse) {
                                    if (transferResponse.success) {
                                        showToast('bi bi-check-circle', 'Sucesso!', transferResponse.message);
                                        $('#modalConteudo').modal('hide');
                                        setTimeout(function() {
                                            window.location.href = '/internal_transfer';
                                        }, 500);
                                    } else {
                                        showToast('bi bi-x-circle', 'Erro!', transferResponse.message);
                                    }
                                },
                                error: function() {
                                    showToast('bi bi-x-circle', 'Erro!', 'Ocorreu um erro ao processar a transferência.');
                                }
                            });
                        });
                    }
                    
                    // ====== CONFIGURAR EVENTOS DE CÓPIA PIX PARA MODAL ======
                    setTimeout(function() {
                        initializeCopyHandlers();
                    }, 200);
                })
                .fail(function(jqXHR, textStatus, errorThrown) {
                    console.error('Erro ao carregar o modal:', textStatus, errorThrown);
                });
        }
    });

    $('#modalConteudo').on('hidden.bs.modal', function() {
        $('#modalConteudo .modal-content').empty();
    });
    
    // ====== INICIALIZAR EVENTOS GLOBAIS ======
    initializeCopyHandlers();
});

// ========== FUNÇÃO PARA CORRIGIR O INPUT PIX ==========

function fixPixInput() {
    console.log('🔧 Corrigindo input PIX para evitar abertura do teclado...');
    
    // Aplicar correções ao input do código PIX
    $('#pixcopiaecola').each(function() {
        var $input = $(this);
        
        // Tornar readonly
        $input.attr('readonly', true);
        $input.attr('tabindex', '-1');
        $input.css({
            'cursor': 'pointer',
            'user-select': 'all',
            'background-color': 'var(--form-control-bg)',
            'border': '1px solid var(--border-color-neon)',
            'color': 'var(--text-light)'
        });
        
        console.log('✅ Input #pixcopiaecola configurado como readonly');
    });
    
    // Interceptar cliques no input para evitar foco
    $(document).off('click.pixinput focus.pixinput mousedown.pixinput touchstart.pixinput', '#pixcopiaecola');
    
    $(document).on('click.pixinput', '#pixcopiaecola', function(e) {
        console.log('🎯 Clique interceptado no input PIX');
        e.preventDefault();
        e.stopPropagation();
        
        // Extrair e copiar o código
        var pixCode = $(this).val();
        if (pixCode && pixCode.length > 10) {
            copyToClipboardSafely(pixCode);
        }
        
        // Garantir que não ganhe foco
        $(this).blur();
        return false;
    });
    
    $(document).on('focus.pixinput', '#pixcopiaecola', function(e) {
        console.log('🚫 Foco removido do input PIX');
        e.preventDefault();
        $(this).blur();
        return false;
    });
    
    $(document).on('mousedown.pixinput touchstart.pixinput', '#pixcopiaecola', function(e) {
        console.log('👆 Mousedown/Touchstart interceptado no input PIX');
        e.preventDefault();
        
        // Copiar o código
        var pixCode = $(this).val();
        if (pixCode && pixCode.length > 10) {
            copyToClipboardSafely(pixCode);
        }
        
        return false;
    });
    
    console.log('✅ Input PIX totalmente protegido contra abertura de teclado');
}

function initializeCopyHandlers() {
    console.log('🔧 Inicializando handlers de cópia PIX...');
    
    // DETECTAR AUTOMATICAMENTE TODOS OS BOTÕES DE COPIAR PIX
    var copySelectors = [
        // Seletores específicos
        '.btn-copy-pix',
        '[data-pix-code]',
        '[data-clipboard-text]',
        // Seletores por texto do botão
        'button:contains("Copiar")',
        'button:contains("copiar")',
        'button:contains("Copy")',
        'button:contains("copy")',
        // Seletores por classes comuns
        '.copy-btn',
        '.btn-copy',
        '.copy-button',
        '.clipboard-btn',
        // Seletores por atributos
        '[onclick*="copy"]',
        '[onclick*="Copy"]',
        '[onclick*="clipboard"]'
    ];
    
    // Remover eventos anteriores para evitar duplicação
    $(document).off('click.pixcopy touchstart.pixcopy');
    
    // Configurar evento delegado para capturar TODOS os cliques em botões de cópia
    $(document).on('click.pixcopy touchstart.pixcopy', copySelectors.join(', '), function(e) {
        console.log('🎯 Botão de cópia detectado:', this);
        
        // PARAR COMPLETAMENTE QUALQUER COMPORTAMENTO PADRÃO
        e.preventDefault();
        e.stopPropagation();
        e.stopImmediatePropagation();
        
        // Extrair código PIX
        var pixCode = extractPixCode(this);
        
        if (pixCode && pixCode.length > 10) {
            console.log('📋 Copiando código PIX:', pixCode.substring(0, 50) + '...');
            copyToClipboardSafely(pixCode);
        } else {
            console.warn('⚠️ Código PIX não encontrado ou muito curto');
            showToast('bi bi-exclamation-triangle', 'Aviso!', 'Código PIX não encontrado ou inválido.');
        }
        
        return false;
    });
    
    console.log('✅ Handlers de cópia PIX configurados');
}

// ========== FUNÇÃO PARA EXTRAIR CÓDIGO PIX DE DIFERENTES FONTES ==========

function extractPixCode(buttonElement) {
    var $button = $(buttonElement);
    var pixCode = '';
    
    console.log('🔍 Extraindo código PIX...');
    
    // ===== MÉTODO ESPECÍFICO PARA O MODAL PIX =====
    // Prioridade máxima: input #pixcopiaecola (específico do seu modal)
    if ($('#pixcopiaecola').length && $('#pixcopiaecola').val()) {
        pixCode = $('#pixcopiaecola').val();
        console.log('📦 Código encontrado no #pixcopiaecola (modal PIX)');
    }
    
    // Método 1: data-pix-code
    else if ($button.data('pix-code')) {
        pixCode = $button.data('pix-code');
        console.log('📦 Código encontrado em data-pix-code');
    }
    
    // Método 2: data-clipboard-text
    else if ($button.data('clipboard-text')) {
        pixCode = $button.data('clipboard-text');
        console.log('📦 Código encontrado em data-clipboard-text');
    }
    
    // Método 3: value do button
    else if ($button.val()) {
        pixCode = $button.val();
        console.log('📦 Código encontrado no value do button');
    }
    
    // Método 4: onclick attribute parsing
    else if ($button.attr('onclick')) {
        var onclickText = $button.attr('onclick');
        var match = onclickText.match(/['"`]([^'"`]{50,})['"`]/);
        if (match) {
            pixCode = match[1];
            console.log('📦 Código encontrado no onclick');
        }
    }
    
    // Método 5: textarea próxima (mais comum)
    if (!pixCode) {
        var $container = $button.closest('.modal, .card, .container, form, div');
        
        // Procurar por textarea com código PIX
        var $textarea = $container.find('textarea[readonly], textarea.pix-code, textarea[id*="pix"], textarea[name*="pix"]').first();
        if ($textarea.length && $textarea.val()) {
            pixCode = $textarea.val();
            console.log('📦 Código encontrado em textarea próxima');
        }
    }
    
    // Método 6: input próximo
    if (!pixCode) {
        var $container = $button.closest('.modal, .card, .container, form, div');
        var $input = $container.find('input[readonly], input.pix-code, input[id*="pix"], input[name*="pix"]').first();
        if ($input.length && $input.val()) {
            pixCode = $input.val();
            console.log('📦 Código encontrado em input próximo');
        }
    }
    
    // Método 7: elemento com classe específica
    if (!pixCode) {
        var $container = $button.closest('.modal, .card, .container, form, div');
        var $pixElement = $container.find('.pix-code, .codigo-pix, .qr-code, [id*="codigo"]').first();
        if ($pixElement.length) {
            pixCode = $pixElement.text() || $pixElement.val() || $pixElement.data('code');
            console.log('📦 Código encontrado em elemento específico');
        }
    }
    
    // Limpar e validar código
    if (pixCode) {
        pixCode = pixCode.trim();
        console.log('✅ Código PIX extraído com sucesso:', pixCode.length, 'caracteres');
    } else {
        console.log('❌ Nenhum código PIX encontrado');
    }
    
    return pixCode;
}

// ========== FUNÇÃO PARA COPIAR SEM ABRIR TECLADO (VERSÃO ULTRA ROBUSTA) ==========

function copyToClipboardSafely(text) {
    console.log('📋 Iniciando cópia segura...');
    
    // FORÇAR BLUR EM TODOS OS ELEMENTOS FOCADOS ANTES DE COMEÇAR
    if (document.activeElement && document.activeElement.blur) {
        document.activeElement.blur();
    }
    $('input, textarea, select').blur();
    
    // Método 1: Clipboard API (mais moderna e segura)
    if (navigator.clipboard && window.isSecureContext) {
        console.log('🆕 Usando Clipboard API moderna');
        navigator.clipboard.writeText(text).then(function() {
            console.log('✅ Cópia bem-sucedida via Clipboard API');
            showCopySuccessNotification();
        }).catch(function(err) {
            console.warn('⚠️ Clipboard API falhou:', err);
            fallbackCopy(text);
        });
    } else {
        console.log('🔄 Clipboard API não disponível, usando fallback');
        fallbackCopy(text);
    }
}

// ========== FALLBACK ULTRA SEGURO PARA DISPOSITIVOS MÓVEIS ==========

function fallbackCopy(text) {
    console.log('🔄 Executando fallback de cópia...');
    
    try {
        // Criar elemento temporário COMPLETAMENTE INVISÍVEL
        var tempInput = document.createElement('textarea');
        tempInput.value = text;
        
        // POSICIONAR ELEMENTO FORA DA TELA E TORNÁ-LO INVISÍVEL
        tempInput.style.position = 'fixed';
        tempInput.style.left = '-99999px';
        tempInput.style.top = '-99999px';
        tempInput.style.width = '1px';
        tempInput.style.height = '1px';
        tempInput.style.opacity = '0';
        tempInput.style.pointerEvents = 'none';
        tempInput.style.zIndex = '-1';
        tempInput.style.fontSize = '1px';
        tempInput.setAttribute('readonly', '');
        tempInput.setAttribute('tabindex', '-1');
        tempInput.setAttribute('aria-hidden', 'true');
        
        // Adicionar ao DOM
        document.body.appendChild(tempInput);
        
        // SELECIONAR E COPIAR SEM DAR FOCO
        tempInput.select();
        tempInput.setSelectionRange(0, 99999);
        
        var successful = document.execCommand('copy');
        
        // Remover elemento imediatamente
        document.body.removeChild(tempInput);
        
        if (successful) {
            console.log('✅ Cópia bem-sucedida via fallback');
            showCopySuccessNotification();
        } else {
            throw new Error('execCommand falhou');
        }
        
    } catch (err) {
        console.error('❌ Erro no fallback de cópia:', err);
        showToast('bi bi-x-circle', 'Erro!', 'Não foi possível copiar o código. Tente selecionar e copiar manualmente.');
    } finally {
        // GARANTIR QUE NENHUM ELEMENTO FIQUE COM FOCO
        setTimeout(function() {
            if (document.activeElement && document.activeElement.blur) {
                document.activeElement.blur();
            }
            $('input, textarea, select').blur();
            
            // FORÇAR DESFOCO EM DISPOSITIVOS MÓVEIS
            document.body.focus();
            window.focus();
        }, 10);
    }
}

// ========== NOTIFICAÇÃO DE SUCESSO ==========

function showCopySuccessNotification() {
    console.log('🎉 Mostrando notificação de sucesso');
    
    var $notification = $('#copySuccessNotification');
    $notification.addClass('show');
    
    setTimeout(function() {
        $notification.removeClass('show');
    }, 2000);
    
    // Toast adicional para feedback duplo
    if (typeof showToast === 'function') {
        showToast('bi bi-check-circle', 'Sucesso!', 'Código PIX copiado para a área de transferência');
    }
}

// ========== RESTO DO CÓDIGO (TOAST, ETC.) ==========

// Container dos Toasts
if (!$('.toast-container').length) {
    $('body').append('<div class="toast-container"></div>');
}

function showToast(iconClass, title, message) {
    // Remove toast anterior se existir (apenas um por vez)
    $('.toast-container .toast').remove();
    
    const toastId = "toast-" + new Date().getTime();
    const toastType = iconClass.includes('x-circle') ? 'toast-error' : 
                     iconClass.includes('exclamation') ? 'toast-warning' : '';
    
    const toastHtml = `
    <div class="toast ${toastType}" id="${toastId}">
      <div class="toast-content">
        <div class="icon">
          <i class="${iconClass} toast-check"></i>
        </div>
        <div class="message">
          <span class="message-text text-1">${title}</span>
          <span class="message-text text-2">${message}</span>
        </div>
      </div>
      <i class="bi bi-x toast-close"></i>
      <div class="progress"></div>
    </div>
    `;
    $('.toast-container').append(toastHtml);
    const toast = $('#' + toastId);
    setTimeout(() => {
        toast.addClass("active");
        toast.find('.progress').addClass("active");
    }, 10);
    setTimeout(() => {
        toast.removeClass("active");
        setTimeout(() => {
            toast.remove();
        }, 200);
    }, 5000);
    setTimeout(() => {
        toast.find('.progress').removeClass("active");
    }, 5200);
    toast.find('.toast-close').on('click', function() {
        toast.removeClass("active");
        setTimeout(() => {
            toast.remove();
        }, 200);
    });
}

$('#notificationModal').on('show.bs.modal', function () {
    $.post('libs/read_notifications.php', { read: true }, function(data) {
        if(data.success) {
            $('#notification-count').text('0').hide();
        }
    });
});

</script>
</body>
</html>