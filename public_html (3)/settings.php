<?php
session_start();

include('libs/updateUserInfo.php');

if (!isset($_SESSION['user_id'])) {
    header("Location: /login");
    exit();
}
?>
<!DOCTYPE html>
<html lang="pt-br" dir="ltr" data-nav-layout="vertical" data-theme-mode="dark" data-header-styles="dark" data-menu-styles="dark" data-toggled="close">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, minimum-scale=1.0, user-scalable=no">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <title> <?php include 'libs/get_site_name.php'; ?> - Configurações </title>
    <meta name="Description" content="Dashboard principal do gateway de pagamento <?php include 'libs/get_site_name.php'; ?>">
    <meta name="Author" content="Ellodev">
    <meta name="keywords" content="Gateway de pagamento">
    <link rel="icon" href="<?php include 'libs/get_site_favicon.php'; ?>" type="image/x-icon">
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
    <link rel="stylesheet" href="assets/libs/sweetalert2/sweetalert2.min.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Orbitron:wght@400;500;600;700;800&family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">

    <?php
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
/* Paleta de Cores e Fontes - Tema NEON ADMIN (Sincronizada - V21) */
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
    --success-rgb: 57, 255, 20; /* Verde Elétrico (Mantido para sucesso, padrão Admin) */
    --body-bg-rgb: 0, 0, 0; /* RGB para Fundo Absoluto Preto */
    --dark-bg-rgb: 10, 10, 10; /* RGB para Fundo de Cartão/Elemento */
    --light-rgb: 240, 240, 240; /* RGB para o Branco Sujo (text-light) */

    /* --- COMPONENTES --- */
    --form-control-bg: #000000; /* Fundo para campos de formulário - Preto */
    --border-color: rgba(255, 255, 255, 0.05); /* Borda muito suave e escura */
    --menu-bg-color: #0A0A0A; /* Fundo para menus de navegação */
}
        body, .side-menu__label, .fw-medium, .fs-15, p, .form-check-label, .btn, .card-title, .modal-title, .fs-14 {
            font-family: 'Poppins', sans-serif !important;
        }

        h1, h2, h3, h4, h5, h6, .fs-25, .fs-20, .fs-18, .page-header-breadcrumb {
            font-family: 'Orbitron', sans-serif !important;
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
                box-shadow: 0 0 5px var(--primary-neon-green), 0 0 10px var(--primary-neon-green), 0 0 20px var(--primary-neon-green) inset;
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

        /* Header e Sidebar */
        .app-header {
            background: rgba(26, 26, 48, 0.6);
            backdrop-filter: blur(10px);
            border-bottom: 1px solid var(--border-color-neon);
        }
        
        .app-sidebar, .main-sidebar-header {
            background: var(--card-bg) !important;
            border-right: 1px solid var(--border-color-neon);
        }
        
        .side-menu__item.active, .side-menu__item:hover {
            color: var(--primary-neon-green) !important;
            background-color: rgba(0, 240, 160, 0.1) !important;
            box-shadow: 0 0 15px rgba(0, 240, 160, 0.3) inset;
        }
        .side-menu__icon {
            color: var(--primary-neon-green) !important;
        }
        .side-menu__angle {
            color: var(--text-muted);
        }

        /* Cards do Dashboard */
        .card.custom-card {
            background-color: rgba(26, 26, 48, 0.8);
            border: 1px solid var(--border-color-neon);
            border-radius: 12px;
            backdrop-filter: blur(5px);
            transition: transform 0.3s ease, box-shadow 0.3s ease;
        }
        .card.custom-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 0 20px rgba(0, 240, 160, 0.4);
        }
        .card-header {
            background-color: transparent;
            border-bottom: 1px solid var(--border-color-neon);
        }
        .card-title {
            color: var(--secondary-neon-blue);
            font-weight: 600;
        }
        .fs-25, .fs-18 {
            color: var(--primary-neon-green) !important;
        }
        .fs-15 {
            color: var(--text-light);
        }
        .page-header-breadcrumb p {
            color: var(--text-light);
        }
        
        /* Botões de Período */
        .btn-outline-light {
            --bs-btn-color: var(--text-light);
            --bs-btn-border-color: var(--border-color-neon);
            --bs-btn-hover-bg: rgba(var(--primary-rgb), 0.2);
            --bs-btn-hover-border-color: var(--primary-neon-green);
        }
        .btn-check:checked+.btn-outline-light {
            background-color: rgba(var(--primary-rgb), 0.3);
            border-color: var(--primary-neon-green);
            color: var(--primary-neon-green);
            box-shadow: 0 0 15px rgba(0, 240, 160, 0.5);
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
        .header-icon-badge {
            background-color: var(--danger-neon) !important;
            box-shadow: 0 0 10px var(--danger-neon);
        }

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
        
        .toast-container {
            position: fixed;
            top: 25px;
            right: 30px;
            display: flex;
            flex-direction: column;
            gap: 10px;
            z-index: 9999;
        }

        .toast {
            position: relative;
            border-radius: 6px;
            background: var(--card-bg);
            padding: 20px 35px 20px 25px;
            box-shadow: 0 5px 10px rgba(0, 0, 0, 0.1);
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

        .toast-content {
            display: flex;
            align-items: center;
        }

        .toast-check {
            display: flex;
            justify-content: center;
            align-items: center;
            background-color: var(--primary-neon-green);
            border-radius: 50%;
            color: var(--dark-bg);
            font-size: 20px;
            width: 40px;
            height: 40px;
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
            color: var(--text-light);
        }

        .text-2 {
            color: var(--text-muted);
            font-weight: 400;
            font-size: 14px;
        }

        .toast-close {
            position: absolute;
            top: 10px;
            right: 15px;
            padding: 5px;
            cursor: pointer;
            opacity: 0.7;
            color: var(--text-light);
        }

        .toast-close:hover {
            opacity: 1;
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
            background-color: var(--primary-neon-green);
        }

        .progress.active::before {
            animation: progress 5s linear forwards;
        }

        @keyframes progress {
            100% {
                right: 100%;
            }
        }

        .toast-error {
            border-left-color: var(--danger-neon) !important;
        }

        .toast-error .toast-check {
            background-color: var(--danger-neon) !important;
        }

        .toast-error .progress::before {
            background-color: var(--danger-neon) !important;
        }
        
        /* New button styles for a better neon look */
        .btn-success {
            --bs-btn-bg: var(--primary-neon-green);
            --bs-btn-border-color: var(--primary-neon-green);
            --bs-btn-hover-bg: #00D18F;
            --bs-btn-hover-border-color: #00D18F;
            --bs-btn-active-bg: #00B27A;
            --bs-btn-active-border-color: #00B27A;
            --bs-btn-disabled-bg: var(--primary-neon-green);
            --bs-btn-disabled-border-color: var(--primary-neon-green);
            color: var(--dark-bg);
            box-shadow: 0 0 10px rgba(0, 240, 160, 0.5);
            transition: all 0.3s ease;
        }
        .btn-outline-success {
            --bs-btn-color: var(--primary-neon-green);
            --bs-btn-border-color: var(--primary-neon-green);
            --bs-btn-hover-color: var(--dark-bg);
            --bs-btn-hover-bg: var(--primary-neon-green);
            --bs-btn-hover-border-color: var(--primary-neon-green);
            box-shadow: 0 0 10px rgba(0, 240, 160, 0.3);
        }
        .btn-danger {
            --bs-btn-bg: var(--danger-neon);
            --bs-btn-border-color: var(--danger-neon);
            --bs-btn-hover-bg: #E63D79;
            --bs-btn-hover-border-color: #E63D79;
            --bs-btn-active-bg: #C72D6A;
            --bs-btn-active-border-color: #C72D6A;
            color: var(--dark-bg);
            box-shadow: 0 0 10px rgba(255, 77, 138, 0.5);
        }
        .btn-outline-warning {
            --bs-btn-color: var(--accent-purple);
            --bs-btn-border-color: var(--accent-purple);
            --bs-btn-hover-color: var(--dark-bg);
            --bs-btn-hover-bg: var(--accent-purple);
            --bs-btn-hover-border-color: var(--accent-purple);
            box-shadow: 0 0 10px rgba(166, 83, 248, 0.3);
        }

        /*
        * CSS para o campo de upload de documentos.
        * Assegura que o campo e a câmera não saiam do contêiner.
        */
        .file-upload-container {
            width: 100%;
            max-width: 100%; /* Garante que não exceda a largura do pai */
            display: block; /* Ocupa a largura total disponível */
            overflow: hidden; /* **O ponto principal para evitar que a câmera saia do contêiner** */
            position: relative;
        }
        
        .file-upload-container input[type="file"] {
            /* Garante que o input se adapte ao contêiner, forçando o ajuste */
            width: 100%;
            max-width: 100%;
            height: auto;
            display: block;
            border: 1px solid var(--border-color-neon);
            background-color: var(--card-bg);
            color: var(--text-light);
            padding: 10px;
            border-radius: 8px;
            /* Se for preciso forçar a posição do ícone, mas é melhor não usar */
            /* opacity: 0; */
            /* position: absolute; */
            /* top: 0; */
            /* left: 0; */
            /* z-index: 10; */
        }
        
        /* Centraliza o contêiner dos cards */
        .card-body.document-card-body {
            display: flex;
            flex-direction: column;
            align-items: center;
        }
    </style>
</head>

<body>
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
                <li class="header-element notifications-dropdown d-xl-block d-none">
                    <a href="javascript:void(0);" class="header-link dropdown-toggle" data-bs-toggle="dropdown" data-bs-auto-close="outside" id="messageDropdown" aria-expanded="false">
                        <i class="bi bi-bell header-link-icon"></i>
                        <span class="header-icon-pulse bg-secondary rounded pulse pulse-secondary"></span>
                    </a>
                    <div class="main-header-dropdown dropdown-menu dropdown-menu-end" data-popper-placement="none">
                        <div class="p-3">
                            <div class="d-flex align-items-center justify-content-between">
                                <p class="mb-0 fs-16" style="font-family: 'Poppins', sans-serif;">Notificações</p>
                                <span class="badge bg-secondary-transparent d-none" id="notifiation-data">0 Notificações</span>
                            </div>
                        </div>
                        <div class="dropdown-divider"></div>
                        <div class="p-5 empty-item1">
                            <div class="text-center">
                                <span class="avatar avatar-xl avatar-rounded bg-secondary-transparent">
                                    <i class="ri-notification-off-line fs-2"></i>
                                </span>
                                <h6 class="fw-medium mt-3">Não existem notificações</h6>
                            </div>
                        </div>
                    </div>
                </li>
                <li class="header-element">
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
                    <img src="assets/images/brand-logos/toggle-dark.png" alt="logo" class="toggle-dark mini_logo">
                    <img src="<?php include 'libs/get_site_logo.php'; ?>" alt="logo" class="desktop-dark">
                    <img src="<?php include 'libs/get_site_toggle_logo.php'; ?>" alt="logo" class="toggle-logo mini_logo">
                </div>
                <?php include 'libs/check_pay_logo.php'; ?>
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
                        <a class="side-menu__item openModal" data-target="libs/includes/falar_gerente">
                            <i class="ri-customer-service-2-fill side-menu__icon"></i>
                            <span class="side-menu__label">Fale com seu Gerente</span>
                        </a>
                    </li>
                    <?php if (isset($_SESSION['documents_checked']) && $_SESSION['documents_checked'] == 1) { ?>
                        <li class="slide has-sub">
                            <a href="javascript:void(0);" class="side-menu__item">
                                <i class="bi bi-arrow-down-up side-menu__icon"></i>
                                <span class="side-menu__label">Transferências</span>
                                <i class="fe fe-chevron-right side-menu__angle"></i>
                            </a>
                            <ul class="slide-menu child1 pages-ul">
                                <li class="slide side-menu__label1">
                                    <a href="javascript:void(0)">Transferências</a>
                                </li>
                                <li class="slide">
                                    <a data-target="libs/includes/gerar_pix.php" class="side-menu__item openModal">Receber via Pix</a>
                                </li>
                                <li class="slide">
                                    <a data-target="libs/includes/gerar_saque.php" class="side-menu__item openModal">Transferir via Pix</a>
                                </li>
                                <li class="slide">
                                    <a data-target="libs/includes/transferencia_interna.php" class="side-menu__item openModal">Transferência Interna</a>
                                </li>
                            </ul>
                        </li>
                        <li class="slide has-sub">
                            <a href="javascript:void(0);" class="side-menu__item">
                                <i class="bi bi-graph-up side-menu__icon"></i>
                                <span class="side-menu__label">Relatórios</span>
                                <i class="fe fe-chevron-right side-menu__angle"></i>
                            </a>
                            <ul class="slide-menu child1 pages-ul">
                                <li class="slide side-menu__label1">
                                    <a href="javascript:void(0)">Relatórios</a>
                                </li>
                                <li class="slide">
                                    <a href="cashin" class="side-menu__item">Entradas PIX</a>
                                </li>
                                <li class="slide">
                                    <a href="cashout" class="side-menu__item">Saídas PIX</a>
                                </li>
                                <li class="slide">
                                    <a href="internal_transfer" class="side-menu__item">Transferência Interna</a>
                                </li>
                            </ul>
                        </li>
                        <li class="slide has-sub">
                            <a href="javascript:void(0);" class="side-menu__item">
                                <i class="bi bi-code-slash side-menu__icon"></i>
                                <span class="side-menu__label">API</span>
                                <i class="fe fe-chevron-right side-menu__angle"></i>
                            </a>
                            <ul class="slide-menu child1 pages-ul">
                                <li class="slide side-menu__label1">
                                    <a href="javascript:void(0)">API</a>
                                </li>
                                <li class="slide">
                                    <a href="keys" class="side-menu__item">Credenciais</a>
                                </li>
                                <li class="slide">
                                    <a href="/dev/" target="_blank" class="side-menu__item">Documentação</a>
                                </li>
                            </ul>
                        </li>
                    <?php } ?>
                    <li class="slide">
                        <a href="settings" class="side-menu__item">
                            <i class="bi bi-gear side-menu__icon"></i>
                            <span class="side-menu__label">Configurações</span>
                        </a>
                    </li>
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
                    <p class="fw-medium fs-20 mb-0">Configurações</p>
                </div>
            </div>
            <div class="row">
                <div class="col-xl-12">
                    <div class="row">
                        <div class="col-xl-3">
                            <div class="text-center card custom-card p-5 border rounded">
                                <div class="mb-3">
                                    <span class="avatar avatar-xl avatar-rounded team-avatar offline">
                                        <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="icon icon-tabler icons-tabler-outline icon-tabler-cloud-lock">
                                            <path stroke="none" d="M0 0h24v24H0z" fill="none" />
                                            <path d="M19 18a3.5 3.5 0 0 0 0 -7h-1c.397 -1.768 -.285 -3.593 -1.788 -4.787c-1.503 -1.193 -3.6 -1.575 -5.5 -1s-3.315 2.019 -3.712 3.787c-2.199 -.088 -4.155 1.326 -4.666 3.373c-.512 2.047 .564 4.154 2.566 5.027" />
                                            <path d="M8 15m0 1a1 1 0 0 1 1 -1h6a1 1 0 0 1 1 1v3a1 1 0 0 1 -1 1h-6a1 1 0 0 1 -1 -1z" />
                                            <path d="M10 15v-2a2 2 0 1 1 4 0v2" />
                                        </svg>
                                    </span>
                                </div>
                                <div class="team-member-details flex-fill mb-4">
                                    <span class="mb-0 fw-medium fs-16 text-truncate d-block">
                                        <a href="javascript:void(0);">PIN de Transação</a>
                                    </span>
                                    <span class="mb-0 fs-13 text-muted d-block">Aumente a segurança da sua conta com uma etapa a mais de verificação a cada transação que for realizada.</span>
                                </div>
                                <div class="btn-list">
                                    <?php if (strlen($_SESSION['pin']) > 0) { ?>
                                        <button class="btn btn-success btn-wave waves-effect waves-light"> Ativo </button>
                                    <?php } ?>
                                    <?php if (strlen($_SESSION['pin']) < 1) { ?>
                                        <button class="btn btn-outline-success btn-wave waves-effect waves-light openModal" data-target="libs/includes/criar_pin.php"> Ativar </button>
                                    <?php } ?>
                                </div>
                            </div>
                        </div>
                        <div class="col-xl-3">
                            <div class="text-center card custom-card p-5 border rounded">
                                <div class="mb-3">
                                    <span class="avatar avatar-xl avatar-rounded team-avatar <?php echo (isset($_SESSION['two_factor_enabled']) && $_SESSION['two_factor_enabled']) ? 'online' : 'offline'; ?>">
                                        <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="icon icon-tabler icons-tabler-outline icon-tabler-auth-2fa">
                                            <path stroke="none" d="M0 0h24v24H0z" fill="none" />
                                            <path d="M7 16h-4l3.47 -4.66a2 2 0 1 0 -3.47 -1.54" />
                                            <path d="M10 16v-8h4" />
                                            <path d="M10 12l3 0" />
                                            <path d="M17 16v-6a2 2 0 0 1 4 0v6" />
                                            <path d="M17 13l4 0" />
                                        </svg>
                                    </span>
                                </div>
                                <div class="team-member-details flex-fill mb-4">
                                    <span class="mb-0 fw-medium fs-16 text-truncate d-block">
                                        <a href="javascript:void(0);">Autenticação 2FA</a>
                                    </span>
                                    <span class="mb-0 fs-13 text-muted d-block">Aumente mais uma camada de segurança utilizando autenticação de dois fatores como Google Authenticator.</span>
                                </div>
                                <div class="btn-list">
                                    <?php
                                    if (isset($_SESSION['two_factor_enabled']) && $_SESSION['two_factor_enabled']) {
                                    ?>
                                        <button class="btn btn-success btn-wave waves-effect waves-light mb-2">
                                            <i class="bi bi-check-circle me-1"></i> Ativo
                                        </button>
                                        <br>
                                        <button class="btn btn-danger btn-sm waves-effect waves-light" id="btn-disable-2fa">
                                            <i class="bi bi-x-circle me-1"></i> Desativar
                                        </button>
                                    <?php
                                    } else {
                                    ?>
                                        <button class="btn btn-outline-success btn-wave waves-effect waves-light openModal" data-target="libs/includes/criar_2fa.php">
                                            <i class="bi bi-shield-plus me-1"></i> Ativar
                                        </button>
                                    <?php
                                    }
                                    ?>
                                </div>
                            </div>
                        </div>
                        <div class="col-xl-3">
                            <div class="text-center card custom-card p-5 border rounded">
                                <div class="mb-3">
                                    <span class="avatar avatar-xl avatar-rounded team-avatar <?php echo ($_SESSION['documents_checked'] == 1) ? 'online' : 'offline'; ?>">
                                        <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="icon icon-tabler icons-tabler-outline icon-tabler-clipboard-text">
                                            <path stroke="none" d="M0 0h24v24H0z" fill="none" />
                                            <path d="M9 5h-2a2 2 0 0 0 -2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2 -2v-12a2 2 0 0 0 -2 -2h-2" />
                                            <path d="M9 3m0 2a2 2 0 0 1 2 -2h2a2 2 0 0 1 2 2v0a2 2 0 0 1 -2 2h-2a2 2 0 0 1 -2 -2z" />
                                            <path d="M9 12h6" />
                                            <path d="M9 16h6" />
                                        </svg>
                                    </span>
                                </div>
                                <div class="team-member-details flex-fill mb-4">
                                    <span class="mb-0 fw-medium fs-16 text-truncate d-block">
                                        <a href="javascript:void(0);">Documentação</a>
                                    </span>
                                    <span class="mb-0 fs-13 text-muted d-block">Para uma maior segurança e usar nosso serviços você precisa ter a documentação enviada e aprovada no sistema.</span>
                                </div>
                                <div class="btn-list">
                                    <?php if ($_SESSION['documents_checked'] == 1) { ?>
                                        <button class="btn btn-success btn-wave waves-effect waves-light">
                                            <i class="bi bi-check-circle me-1"></i> Aprovado
                                        </button>
                                    <?php } ?>
                                    <?php if ($_SESSION['documents_checked'] == 0) { ?>
                                        <a href="profile">
                                            <button class="btn btn-outline-warning btn-wave waves-effect waves-light">
                                                <i class="bi bi-upload me-1"></i> Enviar documentos
                                            </button>
                                        </a>
                                    <?php } ?>
                                </div>
                            </div>
                        </div>
                        <div class="col-xl-3">
                            <div class="text-center card custom-card p-5 border rounded">
                                <div class="mb-3">
                                    <span class="avatar avatar-xl avatar-rounded team-avatar offline">
                                        <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="icon icon-tabler icons-tabler-outline icon-tabler-lock-open">
                                            <path stroke="none" d="M0 0h24v24H0z" fill="none" />
                                            <path d="M5 11m0 2a2 2 0 0 1 2 -2h10a2 2 0 0 1 2 2v6a2 2 0 0 1 -2 2h-10a2 2 0 0 1 -2 -2z" />
                                            <path d="M12 16m-1 0a1 1 0 1 0 2 0a1 1 0 1 0 -2 0" />
                                            <path d="M8 11v-5a4 4 0 0 1 8 0" />
                                        </svg>
                                    </span>
                                </div>
                                <div class="team-member-details flex-fill mb-4">
                                    <span class="mb-0 fw-medium fs-16 text-truncate d-block">
                                        <a href="javascript:void(0);">Senha</a>
                                    </span>
                                    <span class="mb-0 fs-13 text-muted d-block">Mantenha a segurança da sua conta mantendo sua senha atualizada</span>
                                </div>
                                <div class="btn-list">
                                    <a href="profile">
                                        <button class="btn btn-outline-primary btn-wave waves-effect waves-light">
                                            <i class="bi bi-key me-1"></i> Alterar senha
                                        </button>
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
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
    <script src="assets/libs/flatpickr/flatpickr.min.js"></script>
    <script src="assets/js/date&time_pickers.js"></script>
    <script src="assets/libs/apexcharts/apexcharts.min.js"></script>
    <script src="assets/js/ecommerce-dashboard.js"></script>
    <script src="assets/js/custom-switcher.min.js"></script>
    <script src="assets/libs/sweetalert2/sweetalert2.min.js"></script>
    <script src="assets/js/custom.js"></script>

    <div class="toast-container"></div>
    <div class="modal fade" id="modalConteudo" tabindex="-1" aria-labelledby="modalConteudo" data-bs-backdrop="static" data-bs-keyboard="false" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content">
            </div>
        </div>
    </div>
    
    <script>
        // Função para mostrar notificações (toasts)
        function showToast(title, message, type = 'success') {
            const toastId = 'toast-' + new Date().getTime();
            const iconClass = (type === 'success') ? 'bi bi-check-circle' : 'bi bi-x-circle';
            const toastClass = (type === 'success') ? '' : 'toast-error';
            
            const toastHtml = `
                <div class="toast ${toastClass}" id="${toastId}">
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
            const toastElement = $('#' + toastId);
            
            setTimeout(() => {
                toastElement.addClass('active');
                toastElement.find('.progress').addClass('active');
            }, 10);
            
            setTimeout(() => {
                toastElement.removeClass('active');
                setTimeout(() => {
                    toastElement.remove();
                }, 300);
            }, 5000);
            
            toastElement.find('.toast-close').on('click', function() {
                toastElement.removeClass('active');
                setTimeout(() => {
                    toastElement.remove();
                }, 300);
            });
        }

        $(document).ready(function() {
            // Listener para abrir modais
            $(document).on('click', '.openModal', function(event) {
                event.preventDefault();
                const targetUrl = $(this).data('target');
                
                console.log('Carregando modal de:', targetUrl);
                
                $.get(targetUrl, function(data) {
                    console.log('Modal carregado com sucesso');
                    
                    if (data && data.trim().length > 0) {
                        $('#modalConteudo .modal-content').html(data);
                        $('#modalConteudo').modal('show');
                    } else {
                        console.error('Conteúdo vazio recebido');
                        showToast('Erro!', 'Conteúdo do modal não foi carregado.', 'error');
                    }
                }).fail(function(jqXHR, textStatus, errorThrown) {
                    console.error("Erro ao carregar o modal:", textStatus, errorThrown);
                    console.error("Response:", jqXHR.responseText);
                    showToast('Erro!', 'Erro ao carregar o modal: ' + textStatus, 'error');
                });
            });

            // Listener para formulário de 2FA
            $(document).on('submit', '#formVerify2FA', function(event) {
                event.preventDefault();
                
                const form = $(this);
                const url = form.attr('action');
                const data = form.serialize();
                
                console.log('Enviando dados 2FA:', data);
                
                // Validação do código
                const code = form.find('input[name="code"]').val();
                if (!code || code.length !== 6 || !/^\d+$/.test(code)) {
                    showToast('Erro', 'Código deve ter exatamente 6 dígitos numéricos.', 'error');
                    return;
                }
                
                // Desabilita botão durante envio
                const submitBtn = form.find('button[type="submit"]');
                const originalText = submitBtn.html();
                submitBtn.prop('disabled', true).html('<i class="bi bi-hourglass-split me-1"></i>Verificando...');
                
                $.ajax({
                    type: 'POST',
                    url: url,
                    data: data,
                    dataType: 'json',
                    timeout: 10000, // 10 segundos timeout
                    success: function(response) {
                        console.log('Resposta 2FA:', response);
                        
                        if (response && response.success) {
                            showToast('Sucesso!', response.message, 'success');
                            $('#modalConteudo').modal('hide');
                            setTimeout(() => {
                                window.location.reload();
                            }, 1000);
                        } else {
                            showToast('Erro', response.message || 'Erro desconhecido', 'error');
                        }
                    },
                    error: function(jqXHR, textStatus, errorThrown) {
                        console.error('Erro AJAX:', textStatus, errorThrown);
                        console.error('Status Code:', jqXHR.status);
                        console.error('Response Text:', jqXHR.responseText);
                        
                        // Tenta fazer parse manual do JSON
                        try {
                            var jsonResponse = JSON.parse(jqXHR.responseText);
                            console.log('JSON parseado:', jsonResponse);
                            if (jsonResponse.success) {
                                showToast('Sucesso!', jsonResponse.message, 'success');
                                $('#modalConteudo').modal('hide');
                                setTimeout(() => {
                                    window.location.reload();
                                }, 1000);
                            } else {
                                showToast('Erro', jsonResponse.message, 'error');
                            }
                        } catch(e) {
                            console.error('Erro ao fazer parse do JSON:', e);
                            let errorMsg = 'Erro de comunicação com servidor.';
                            if (textStatus === 'timeout') {
                                errorMsg = 'Tempo limite excedido. Tente novamente.';
                            } else if (jqXHR.status === 500) {
                                errorMsg = 'Erro interno do servidor.';
                            }
                            showToast('Erro', errorMsg, 'error');
                        }
                    },
                    complete: function() {
                        // Restaura botão
                        submitBtn.prop('disabled', false).html(originalText);
                    }
                });
            });

            // Listener para desativar 2FA
            $(document).on('click', '#btn-disable-2fa', function(event) {
                event.preventDefault();
                
                Swal.fire({
                    title: 'Desativar 2FA?',
                    text: 'Tem certeza que deseja desativar a autenticação de dois fatores? Isso reduzirá a segurança da sua conta.',
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonColor: '#dc3545',
                    cancelButtonColor: '#6c757d',
                    confirmButtonText: 'Sim, desativar',
                    cancelButtonText: 'Cancelar',
                    reverseButtons: true
                }).then((result) => {
                    if (result.isConfirmed) {
                        $.ajax({
                            type: 'POST',
                            url: 'libs/includes/disable_2fa.php',
                            dataType: 'text', // Também mudança aqui
                            success: function(responseText) {
                                console.log('Disable 2FA Response:', responseText);
                                
                                try {
                                    var response = JSON.parse(responseText);
                                    if (response.success) {
                                        showToast('Sucesso!', response.message, 'success');
                                        setTimeout(() => {
                                            window.location.reload();
                                        }, 1000);
                                    } else {
                                        showToast('Erro', response.message, 'error');
                                    }
                                } catch(e) {
                                    console.error('Erro ao fazer parse:', e);
                                    showToast('Erro', 'Resposta inválida do servidor.', 'error');
                                }
                            },
                            error: function(jqXHR, textStatus, errorThrown) {
                                console.error('Erro ao desativar 2FA:', textStatus, errorThrown);
                                console.error('Response:', jqXHR.responseText);
                                showToast('Erro', 'Erro ao desativar 2FA. Tente novamente.', 'error');
                            }
                        });
                    }
                });
            });

            // Limpa modal quando fechado
            $('#modalConteudo').on('hidden.bs.modal', function() {
                $(this).find('.modal-content').empty();
                $('.modal-backdrop').remove();
                $('body').removeClass('modal-open').css('padding-right', '');
            });
        });
    </script>
</body>

</html>