<?php

session_start();

include('libs/updateUserInfo.php');

if (!isset($_SESSION['user_id'])) {
header("Location: /login");
exit();
}

function loadEnv2($file = '.env') {
if (file_exists($file)) {
$lines = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
foreach ($lines as $line) {
if (strpos(trim($line), '#') === 0) {
continue;
}
list($key, $value) = explode('=', $line, 2);
$key = trim($key);
$value = trim($value);
if (!empty($key) && !empty($value)) {
$_ENV[$key] = $value;
}
}
}
}
loadEnv2();

function connectDb2() {
try {
$dsn = 'mysql:host=' . $_ENV['DB_HOST'] . ';dbname=' . $_ENV['DB_NAME'] . ';charset=utf8';
$pdo = new PDO($dsn, $_ENV['DB_USER'], $_ENV['DB_PASS'] ?? '');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
return $pdo;
} catch (PDOException $e) {
die("Erro na conexão com o banco de dados: " . $e->getMessage());
}
}

?>

<!DOCTYPE html>
<html lang="pt-br" dir="ltr" data-nav-layout="vertical" data-theme-mode="dark" data-header-styles="dark" data-menu-styles="dark" data-toggled="close">

<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, minimum-scale=1.0, user-scalable=no">
<meta http-equiv="X-UA-Compatible" content="IE=edge">
<title> <?php include 'libs/get_site_name.php'; ?> - Perfil </title>
<meta name="Description" content="Dashboard principal do gateway de pagamento <?php include 'libs/get_site_name.php'; ?>">
<meta name="Author" content="Ellodev">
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
/* Paleta de Cores e Fontes - Tema NEON ADMIN (Sincronizada - V22) */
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

.box_code {
padding-inline: 0;
border: 1px solid rgb(<?php echo $primaryRgb; ?>);
width: 39px;
height: 39px;
margin: 0px 4px;
border-radius: 10px;
}
.video-container {
position: relative;
width: 100%;
height: 0;
padding-bottom: 75%;
}
.video-container video, .video-container canvas {
position: absolute;
top: 0;
left: 0;
width: 100%;
height: 100%;
object-fit: contain;
}
</style>
<link rel="stylesheet" href="assets/libs/glightbox/css/glightbox.min.css">
</head>

<body>
<div id="loader">
<img src="assets/images/media/loader.svg" alt="">
</div>
<div class="page">
<div class="offcanvas offcanvas-end" tabindex="-1" id="switcher-canvas" aria-labelledby="offcanvasRightLabel">
<div class="offcanvas-body">
<div class="tab-content" id="nav-tabContent">
<div class="tab-pane fade show active border-0" id="switcher-home" role="tabpanel" aria-labelledby="switcher-home-tab" tabindex="0">
<div class="">
<p class="switcher-style-head">Theme Color Mode:</p>
<div class="row switcher-style gx-0">
 <div class="col-4">
 <div class="form-check switch-select">
 <label class="form-check-label" for="switcher-light-theme">Light</label>
 <input class="form-check-input" type="radio" name="theme-style" id="switcher-light-theme">
 </div>
 </div>
 <div class="col-4">
 <div class="form-check switch-select">
 <label class="form-check-label" for="switcher-dark-theme">Dark</label>
 <input class="form-check-input" type="radio" name="theme-style" id="switcher-dark-theme" checked>
 </div>
 </div>
</div>
</div>
<div class="">
<p class="switcher-style-head">Directions:</p>
<div class="row switcher-style gx-0">
 <div class="col-4">
 <div class="form-check switch-select">
 <label class="form-check-label" for="switcher-ltr">LTR</label>
 <input class="form-check-input" type="radio" name="direction" id="switcher-ltr" checked>
 </div>
 </div>
 <div class="col-4">
 <div class="form-check switch-select">
 <label class="form-check-label" for="switcher-rtl">RTL</label>
 <input class="form-check-input" type="radio" name="direction" id="switcher-rtl">
 </div>
 </div>
</div>
</div>
<div class="navigation-menu-styles">
<p class="switcher-style-head">Vertical & Horizontal Menu Styles:</p>
<div class="row switcher-style gx-0 pb-2 gy-2">
 <div class="col-4">
 <div class="form-check switch-select">
 <label class="form-check-label" for="switcher-menu-click">Menu Click</label>
 <input class="form-check-input" type="radio" name="navigation-menu-styles" id="switcher-menu-click">
 </div>
 </div>
 <div class="col-4">
 <div class="form-check switch-select">
 <label class="form-check-label" for="switcher-menu-hover">Menu Hover</label>
 <input class="form-check-input" type="radio" name="navigation-menu-styles" id="switcher-menu-hover">
 </div>
 </div>
 <div class="col-4">
 <div class="form-check switch-select">
 <label class="form-check-label" for="switcher-icon-click">Icon Click</label>
 <input class="form-check-input" type="radio" name="navigation-menu-styles" id="switcher-icon-click">
 </div>
 </div>
 <div class="col-4">
 <div class="form-check switch-select">
 <label class="form-check-label" for="switcher-icon-hover">Icon Hover</label>
 <input class="form-check-input" type="radio" name="navigation-menu-styles" id="switcher-icon-hover">
 </div>
 </div>
</div>
</div>
<div class="sidemenu-layout-styles">
<p class="switcher-style-head">Sidemenu Layout Styles:</p>
<div class="row switcher-style gx-0 pb-2 gy-2">
 <div class="col-sm-6">
 <div class="form-check switch-select">
 <label class="form-check-label" for="switcher-default-menu">Default Menu</label>
 <input class="form-check-input" type="radio" name="sidemenu-layout-styles" id="switcher-default-menu" checked>
 </div>
 </div>
 <div class="col-sm-6">
 <div class="form-check switch-select">
 <label class="form-check-label" for="switcher-closed-menu">Closed Menu</label>
 <input class="form-check-input" type="radio" name="sidemenu-layout-styles" id="switcher-closed-menu">
 </div>
 </div>
 <div class="col-sm-6">
 <div class="form-check switch-select">
 <label class="form-check-label" for="switcher-icontext-menu">Icon Text</label>
 <input class="form-check-input" type="radio" name="sidemenu-layout-styles" id="switcher-icontext-menu">
 </div>
 </div>
 <div class="col-sm-6">
 <div class="form-check switch-select">
 <label class="form-check-label" for="switcher-icon-overlay">Icon Overlay</label>
 <input class="form-check-input" type="radio" name="sidemenu-layout-styles" id="switcher-icon-overlay">
 </div>
 </div>
 <div class="col-sm-6">
 <div class="form-check switch-select">
 <label class="form-check-label" for="switcher-detached">Detached</label>
 <input class="form-check-input" type="radio" name="sidemenu-layout-styles" id="switcher-detached">
 </div>
 </div>
 <div class="col-sm-6">
 <div class="form-check switch-select">
 <label class="form-check-label" for="switcher-double-menu">Double Menu</label>
 <input class="form-check-input" type="radio" name="sidemenu-layout-styles" id="switcher-double-menu">
 </div>
 </div>
</div>
</div>
<div class="">
<p class="switcher-style-head">Page Styles:</p>
<div class="row switcher-style gx-0">
 <div class="col-4">
 <div class="form-check switch-select">
 <label class="form-check-label" for="switcher-regular">Regular</label>
 <input class="form-check-input" type="radio" name="page-styles" id="switcher-regular" checked>
 </div>
 </div>
 <div class="col-4">
 <div class="form-check switch-select">
 <label class="form-check-label" for="switcher-classic">Classic</label>
 <input class="form-check-input" type="radio" name="page-styles" id="switcher-classic">
 </div>
 </div>
 <div class="col-4">
 <div class="form-check switch-select">
 <label class="form-check-label" for="switcher-modern">Modern</label>
 <input class="form-check-input" type="radio" name="page-styles" id="switcher-modern">
 </div>
 </div>
</div>
</div>
<div class="">
<p class="switcher-style-head">Layout Width Styles:</p>
<div class="row switcher-style gx-0">
 <div class="col-4">
 <div class="form-check switch-select">
 <label class="form-check-label" for="switcher-full-width">Full Width</label>
 <input class="form-check-input" type="radio" name="layout-width" id="switcher-full-width" checked>
 </div>
 </div>
 <div class="col-4">
 <div class="form-check switch-select">
 <label class="form-check-label" for="switcher-boxed">Boxed</label>
 <input class="form-check-input" type="radio" name="layout-width" id="switcher-boxed">
 </div>
 </div>
</div>
</div>
<div class="">
<p class="switcher-style-head">Menu Positions:</p>
<div class="row switcher-style gx-0">
 <div class="col-4">
 <div class="form-check switch-select">
 <label class="form-check-label" for="switcher-menu-fixed">Fixed</label>
 <input class="form-check-input" type="radio" name="menu-positions" id="switcher-menu-fixed" checked>
 </div>
 </div>
 <div class="col-4">
 <div class="form-check switch-select">
 <label class="form-check-label" for="switcher-menu-scroll">Scrollable</label>
 <input class="form-check-input" type="radio" name="menu-positions" id="switcher-menu-scroll">
 </div>
 </div>
</div>
</div>
<div class="">
<p class="switcher-style-head">Header Positions:</p>
<div class="row switcher-style gx-0">
 <div class="col-4">
 <div class="form-check switch-select">
 <label class="form-check-label" for="switcher-header-fixed">Fixed</label>
 <input class="form-check-input" type="radio" name="header-positions" id="switcher-header-fixed" checked>
 </div>
 </div>
 <div class="col-4">
 <div class="form-check switch-select">
 <label class="form-check-label" for="switcher-header-scroll">Scrollable</label>
 <input class="form-check-input" type="radio" name="header-positions" id="switcher-header-scroll">
 </div>
 </div>
</div>
</div>
<div class="">
<p class="switcher-style-head">Loader:</p>
<div class="row switcher-style gx-0">
 <div class="col-4">
 <div class="form-check switch-select">
 <label class="form-check-label" for="switcher-loader-enable">Enable</label>
 <input class="form-check-input" type="radio" name="page-loader" id="switcher-loader-enable">
 </div>
 </div>
 <div class="col-4">
 <div class="form-check switch-select">
 <label class="form-check-label" for="switcher-loader-disable">Disable</label>
 <input class="form-check-input" type="radio" name="page-loader" id="switcher-loader-disable" checked>
 </div>
 </div>
</div>
</div>
</div>
<div class="tab-pane fade border-0" id="switcher-profile" role="tabpanel" aria-labelledby="switcher-profile-tab" tabindex="0">
<div>
<div class="theme-colors">
 <p class="switcher-style-head">Menu Colors:</p>
 <div class="d-flex switcher-style pb-2">
 <div class="form-check switch-select me-3">
 <input class="form-check-input color-input color-white" data-bs-toggle="tooltip" data-bs-placement="top" title="Light Menu" type="radio" name="menu-colors" id="switcher-menu-light" checked>
 </div>
 <div class="form-check switch-select me-3">
 <input class="form-check-input color-input color-dark" data-bs-toggle="tooltip" data-bs-placement="top" title="Dark Menu" type="radio" name="menu-colors" id="switcher-menu-dark">
 </div>
 <div class="form-check switch-select me-3">
 <input class="form-check-input color-input color-primary" data-bs-toggle="tooltip" data-bs-placement="top" title="Color Menu" type="radio" name="menu-colors" id="switcher-menu-primary">
 </div>
 <div class="form-check switch-select me-3">
 <input class="form-check-input color-input color-gradient" data-bs-toggle="tooltip" data-bs-placement="top" title="Gradient Menu" type="radio" name="menu-colors" id="switcher-menu-gradient">
 </div>
 <div class="form-check switch-select me-3">
 <input class="form-check-input color-input color-transparent" data-bs-toggle="tooltip" data-bs-placement="top" title="Transparent Menu" type="radio" name="menu-colors" id="switcher-menu-transparent">
 </div>
 </div>
 <div class="px-4 pb-3 text-muted fs-11">Note:If you want to change color Menu dynamically change from below Theme Primary color picker</div>
</div>
<div class="theme-colors">
 <p class="switcher-style-head">Header Colors:</p>
 <div class="d-flex switcher-style pb-2">
 <div class="form-check switch-select me-3">
 <input class="form-check-input color-input color-white" data-bs-toggle="tooltip" data-bs-placement="top" title="Light Header" type="radio" name="header-colors" id="switcher-header-light" checked>
 </div>
 <div class="form-check switch-select me-3">
 <input class="form-check-input color-input color-dark" data-bs-toggle="tooltip" data-bs-placement="top" title="Dark Header" type="radio" name="header-colors" id="switcher-header-dark">
 </div>
 <div class="form-check switch-select me-3">
 <input class="form-check-input color-input color-primary" data-bs-toggle="tooltip" data-bs-placement="top" title="Color Header" type="radio" name="header-colors" id="switcher-header-primary">
 </div>
 <div class="form-check switch-select me-3">
 <input class="form-check-input color-input color-gradient" data-bs-toggle="tooltip" data-bs-placement="top" title="Gradient Header" type="radio" name="header-colors" id="switcher-header-gradient">
 </div>
 <div class="form-check switch-select me-3">
 <input class="form-check-input color-input color-transparent" data-bs-toggle="tooltip" data-bs-placement="top" title="Transparent Header" type="radio" name="header-colors" id="switcher-header-transparent">
 </div>
 </div>
 <div class="px-4 pb-3 text-muted fs-11">Note:If you want to change color Header dynamically change from below Theme Primary color picker</div>
</div>
<div class="theme-colors">
 <p class="switcher-style-head">Theme Primary:</p>
 <div class="d-flex flex-wrap align-items-center switcher-style">
 <div class="form-check switch-select me-3">
 <input class="form-check-input color-input color-primary-1" type="radio" name="theme-primary" id="switcher-primary">
 </div>
 <div class="form-check switch-select me-3">
 <input class="form-check-input color-input color-primary-2" type="radio" name="theme-primary" id="switcher-primary1">
 </div>
 <div class="form-check switch-select me-3">
 <input class="form-check-input color-input color-primary-3" type="radio" name="theme-primary" id="switcher-primary2">
 </div>
 <div class="form-check switch-select me-3">
 <input class="form-check-input color-input color-primary-4" type="radio" name="theme-primary" id="switcher-primary3">
 </div>
 <div class="form-check switch-select me-3">
 <input class="form-check-input color-input color-primary-5" type="radio" name="theme-primary" id="switcher-primary4">
 </div>
 <div class="form-check switch-select ps-0 mt-1 color-primary-light">
 <div class="theme-container-primary"></div>
 <div class="pickr-container-primary" onchange="updateChartColor(this.value)"></div>
 </div>
 </div>
</div>
<div class="theme-colors">
 <p class="switcher-style-head">Theme Background:</p>
 <div class="d-flex flex-wrap align-items-center switcher-style">
 <div class="form-check switch-select me-3">
 <input class="form-check-input color-input color-bg-1" type="radio" name="theme-background" id="switcher-background">
 </div>
 <div class="form-check switch-select me-3">
 <input class="form-check-input color-input color-bg-2" type="radio" name="theme-background" id="switcher-background1">
 </div>
 <div class="form-check switch-select me-3">
 <input class="form-check-input color-input color-bg-3" type="radio" name="theme-background" id="switcher-background2">
 </div>
 <div class="form-check switch-select me-3">
 <input class="form-check-input color-input color-bg-4" type="radio" name="theme-background" id="switcher-background3">
 </div>
 <div class="form-check switch-select me-3">
 <input class="form-check-input color-input color-bg-5" type="radio" name="theme-background" id="switcher-background4">
 </div>
 <div class="form-check switch-select ps-0 mt-1 tooltip-static-demo color-bg-transparent">
 <div class="theme-container-background"></div>
 <div class="pickr-container-background"></div>
 </div>
 </div>
</div>
<div class="menu-image mb-3">
 <p class="switcher-style-head">Menu With Background Image:</p>
 <div class="d-flex flex-wrap align-items-center switcher-style">
 <div class="form-check switch-select m-2">
 <input class="form-check-input bgimage-input bg-img1" type="radio" name="theme-background" id="switcher-bg-img">
 </div>
 <div class="form-check switch-select m-2">
 <input class="form-check-input bgimage-input bg-img2" type="radio" name="theme-background" id="switcher-bg-img1">
 </div>
 <div class="form-check switch-select m-2">
 <input class="form-check-input bgimage-input bg-img3" type="radio" name="theme-background" id="switcher-bg-img2">
 </div>
 <div class="form-check switch-select m-2">
 <input class="form-check-input bgimage-input bg-img4" type="radio" name="theme-background" id="switcher-bg-img3">
 </div>
 <div class="form-check switch-select m-2">
 <input class="form-check-input bgimage-input bg-img5" type="radio" name="theme-background" id="switcher-bg-img4">
 </div>
 </div>
</div>
</div>
</div>
<div class="d-flex justify-content-center canvas-footer flex-wrap">
<a href="javascript:void(0);" id="reset-all" class="btn btn-danger m-1 w-100">Reset</a>
</div>
</div>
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
 <img src="assets/images/brand-logos/toggle-dark.png" alt="logo" class="toggle-dark">
</a>
</div>
</div>
<div class="header-element mx-lg-0 mx-2 sidemenu-toggle" data-bs-toggle="sidebar">
<a aria-label="Hide Sidebar" class="header-link animated-arrow hor-toggle horizontal-navtoggle"><span></span></a>
</div>
</div>
<ul class="header-content-right">
<li class="header-element header-theme-mode">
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
 <p class="mb-0 fs-16">Notificações</p>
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
<svg xmlns="http://www.w3.org/2000/svg" fill="#7b8191" width="24" height="24" viewBox="0 0 24 24"> <path d="M13.293 6.293 7.586 12l5.707 5.707 1.414-1.414L10.414 12l4.293-4.293z"></path> </svg>
</div>
<ul class="main-menu">
<li class="slide">
<a href="./" class="side-menu__item">
 <i class="bi bi-house side-menu__icon"></i>
 <span class="side-menu__label">Dashboard</span>
</a>
</li>
<li class="slide">
<a class="side-menu__item openModal" data-target="libs/includes/falar_gerente.php">
 <i class="ri-customer-service-2-fill side-menu__icon"></i>
 <span class="side-menu__label">Fale com seu Gerente</span>
</a>
</li>
<?php if(isset($_SESSION['documents_checked']) && $_SESSION['documents_checked'] == 1) { ?>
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
<div class="slide-right" id="slide-right"><svg xmlns="http://www.w3.org/2000/svg" fill="#7b8191" width="24" height="24" viewBox="0 0 24 24"> <path d="M10.707 17.707 16.414 12l-5.707-5.707-1.414 1.414L13.586 12l-4.293 4.293z"></path> </svg></div>
</nav>
</div>
</aside>
<div class="main-content app-content">
<div class="container-fluid">
<div class="page-header-breadcrumb d-flex align-items-center justify-content-between flex-wrap gap-2">
<div>
<h1 class="page-title fw-medium fs-18 mb-4 mt-4">Perfil</h1>
</div>
</div>
<div class="row principal">
<div class="col-xxl-3 col-xl-12">
<div class="card custom-card">
<div class="card-header">
 <div class="card-title">Dados pessoais</div>
</div>
<div class="card-body">
 <ul class="list-group">
 <li class="list-group-item">
 <div class="d-flex flex-wrap align-items-center">
 <div class="me-2 fw-medium">Nome completo:</div>
 <span class="fs-12 text-muted"><?php echo $_SESSION['name']; ?></span>
 </div>
 </li>
 <li class="list-group-item">
 <div class="d-flex flex-wrap align-items-center">
 <div class="me-2 fw-medium">CPF/CNPJ:</div>
 <span class="fs-12 text-muted"><?php echo (isset($_SESSION['type']) && $_SESSION['type'] === 'cpf') ? $_SESSION['cpf'] : $_SESSION['cnpj']; ?></span>
 </div>
 </li>
 <li class="list-group-item">
 <div class="d-flex flex-wrap align-items-center">
 <div class="me-2 fw-medium">Email:</div>
 <span class="fs-12 text-muted"><?php echo $_SESSION['email']; ?></span>
 </div>
 </li>
 <li class="list-group-item">
 <div class="d-flex flex-wrap align-items-center">
 <div class="me-2 fw-medium">Celular:</div>
 <span class="fs-12 text-muted"><?php echo $_SESSION['telefone']; ?></span>
 </div>
 </li>
 </ul>
</div>
</div>
<div class="card custom-card overflow-hidden">
<div class="card-header">
 <div class="card-title">Segurança da conta</div>
</div>
<div class="card-body">
 <button type="button" class="btn btn-primary openModal" data-target="libs/includes/senha.php" style="width:100%">Atualizar senha</button>
</div>
</div>
</div>
<div class="col-xxl-9 col-xl-12">
<div class="row">
<div class="col-xl-12">
 <div class="card custom-card">
 <div class="card-body p-0">
 <div class="p-3 border-bottom border-block-end-dashed d-flex align-items-center justify-content-between">
 <div>
 <ul class="nav nav-tabs mb-0 tab-style-6 justify-content-start" id="myTab" role="tablist">
 <li class="nav-item" role="presentation">
 <button class="nav-link active" id="followers-tab" data-bs-toggle="tab" data-bs-target="#followers-tab-pane" type="button" role="tab" aria-controls="followers-tab-pane" aria-selected="true">
 <i class="ri-money-dollar-box-line me-1 align-middle d-inline-block"></i>Documentação
 </button>
 </li>
 </ul>
 </div>
 </div>
 <div class="p-3">
 <div class="tab-content" id="myTabContent">
 <div class="tab-pane show active fade p-0 border-0" id="followers-tab-pane" role="tabpanel" aria-labelledby="followers-tab" tabindex="0">
 <div class="row">
 <?php
 loadEnv2();
 $pdo = connectDb2();
 $userId = $_SESSION['user_id'];
 $userType = isset($_SESSION['type']) ? $_SESSION['type'] : null;
 $isCnpj = ($userType === 'cnpj');

 $stmt = $pdo->prepare("SELECT documents_checked FROM users WHERE id = :user_id");
 $stmt->bindParam(':user_id', $userId);
 $stmt->execute();
 $user = $stmt->fetch(PDO::FETCH_ASSOC);
 $documentsChecked = $user['documents_checked'];

 $documents = [
 1 => 'Frente do documento',
 2 => 'Verso do documento',
 3 => 'Selfie com o documento',
 4 => 'Contrato Social'
 ];
 $documentUploaderType = [
 1 => 'camera',
 2 => 'camera',
 3 => 'camera',
 4 => 'file'
 ];
 $documentSVGs = [
 1 => '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="icon icon-tabler icons-tabler-outline icon-tabler-id"><path stroke="none" d="M0 0h24v24H0z" fill="none"></path><path d="M3 4m0 3a3 3 0 0 1 3 -3h12a3 3 0 0 1 3 3v10a3 3 0 0 1 -3 3h-12a3 3 0 0 1 -3 -3z"></path><path d="M9 10m-2 0a2 2 0 1 0 4 0a2 2 0 1 0 -4 0"></path><path d="M15 8l2 0"></path><path d="M15 12l2 0"></path><path d="M7 16l10 0"></path></svg>',
 2 => '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="icon icon-tabler icons-tabler-outline icon-tabler-id-badge-2"><path stroke="none" d="M0 0h24v24H0z" fill="none"></path><path d="M7 12h3v4h-3z"></path><path d="M10 6h-6a1 1 0 0 0 -1 1v12a1 1 0 0 0 1 1h16a1 1 0 0 0 1 -1v-12a1 1 0 0 0 -1 -1h-6"></path><path d="M10 3m0 1a1 1 0 0 1 1 -1h2a1 1 0 0 1 1 1v3a1 1 0 0 1 -1 1h-2a1 1 0 0 1 -1 -1z"></path><path d="M14 16h2"></path><path d="M14 12h4"></path></svg>',
 3 => '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="icon icon-tabler icons-tabler-outline icon-tabler-face-id"><path stroke="none" d="M0 0h24v24H0z" fill="none"></path><path d="M4 8v-2a2 2 0 0 1 2 -2h2"></path><path d="M4 16v2a2 2 0 0 0 2 2h2"></path><path d="M16 4h2a2 2 0 0 1 2 2v2"></path><path d="M16 20h2a2 2 0 0 0 2 -2v-2"></path><path d="M9 10l.01 0"></path><path d="M15 10l.01 0"></path><path d="M9.5 15a3.5 3.5 0 0 0 5 0"></path></svg>',
 4 => '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="icon icon-tabler icons-tabler-outline icon-tabler-contract"><path stroke="none" d="M0 0h24v24H0z" fill="none"></path><path d="M8 21h-2a3 3 0 0 1 -3 -3v-1h5.5"></path><path d="M17 8.5v-3.5a2 2 0 1 1 2 2h-2"></path><path d="M19 3h-11a3 3 0 0 0 -3 3v11"></path><path d="M9 7h4"></path><path d="M9 11h4"></path><path d="M18.42 12.61a2.1 2.1 0 0 1 2.97 2.97l-6.39 6.42h-3v-3z"></path></svg>'
 ];

 $documentsSubmittedCount = 0;
 $allowedDocumentIds = [1, 2, 3, 4]; // Check for all possible documents
 $placeholders = implode(',', array_fill(0, count($allowedDocumentIds), '?'));
 $stmt = $pdo->prepare("SELECT document_id FROM users_documents WHERE user_id = ? AND document_id IN ($placeholders)");
 $stmt->execute(array_merge([$userId], $allowedDocumentIds));
 $submittedDocuments = $stmt->fetchAll(PDO::FETCH_COLUMN);

 foreach ($documents as $documentId => $documentName) {
 // CORREÇÃO AQUI: Verificar se documents_checked == 1 (aprovado)
 if ($documentsChecked == 1 && in_array($documentId, $submittedDocuments)) {
     $status = 'Aprovado';
     $badgeClass = 'bg-success';
 } elseif (in_array($documentId, $submittedDocuments)) {
     $status = 'Análise';
     $badgeClass = 'bg-warning';
 } else {
     $status = 'Pendente';
     $badgeClass = 'bg-danger';
 }
 
 $showButton = !in_array($documentId, $submittedDocuments);

 echo '<div class="col-xxl-4 col-xl-4 col-lg-6 col-md-6 col-sm-12">';
 echo ' <div class="card custom-card shadow-none border">';
 echo ' <div class="card-body p-4">';
 if ($documentId == 4) {
  echo '<p class="text-danger fw-bold text-center">Contrato social obrigatório somente para Pessoa Jurídica (CNPJ).</p>';
 }
 echo ' <div class="text-center">';
 echo ' <span class="avatar avatar-xl avatar-rounded">';
 echo $documentSVGs[$documentId];
 echo ' </span>';
 echo ' <div class="mt-2">';
 echo ' <p class="mb-0 fw-medium">' . $documentName . '</p>';
 echo ' <span class="badge ' . $badgeClass . '-transparent rounded-pill">' . $status . '</span>';
 echo ' </div>';
 echo ' </div>';
 echo ' </div>';
 if ($showButton) {
  echo ' <div class="card-footer text-center">';
  echo ' <div class="btn-list">';
  if ($documentUploaderType[$documentId] == 'camera') {
  echo ' <button class="btn btn-sm btn-primary btn-wave openCameraModal waves-effect waves-light" data-document-id="' . $documentId . '" data-document-name="' . $documentName . '">Enviar</button>';
  } else {
  echo ' <button class="btn btn-sm btn-primary btn-wave openContractModal waves-effect waves-light" data-document-id="' . $documentId . '" data-document-name="' . $documentName . '">Enviar</button>';
  }
  echo ' </div>';
  echo ' </div>';
 }
 echo ' </div>';
 echo '</div>';
 }
 ?>
 </div>
 </div>
 </div>
 </div>
 </div>
</div>
<?php
$documentsRequired = ($userType === 'cpf') ? 3 : 4;
$documentsSubmittedCount = count($submittedDocuments);
$isReadyForActivation = ($documentsChecked == 0 && $documentsSubmittedCount >= 3);

if ($isReadyForActivation) {
$whatsappMessage = urlencode("Olá, já enviei meus documentos e gostaria de fazer a ativação da minha conta. Meu usuário é: " . $_SESSION['username']);
echo '<div class="row mt-4">';
echo ' <div class="col-12">';
echo ' <div class="card custom-card">';
echo ' <div class="card-body text-center">';
echo ' <p class="text-warning fw-bold">Clique no botão abaixo para que o nosso suporte possa agilizar a ativação da sua conta.</p>';
echo ' <a href="https://wa.me/5562976017200?text=' . $whatsappMessage . '" target="_blank" class="btn btn-warning mt-3">Ativar Conta</a>';
echo ' </div>';
echo ' </div>';
echo ' </div>';
echo '</div>';
}
?>
</div>
</div>
</div>
</div>
</div>
</div>
<div id="responsive-overlay"></div>
<div class="toast-container"></div>
<div class="modal fade" id="cameraModal" tabindex="-1" aria-labelledby="cameraModalLabel" data-bs-backdrop="static" data-bs-keyboard="false" aria-hidden="true">
<div class="modal-dialog modal-dialog-centered">
<div class="modal-content">
<div class="modal-header">
<h5 class="modal-title" id="cameraModalLabel">Capturar Documento</h5>
<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
</div>
<div class="modal-body text-center">
<p id="documentName"></p>
<div class="video-container">
<video id="video" playsinline autoplay></video>
<canvas id="canvas" style="display:none;"></canvas>
</div>
<div class="d-flex justify-content-center gap-2 mt-3">
<button id="switchCameraBtn" class="btn btn-secondary" style="display:none;">Virar Câmera</button>
<button id="captureBtn" class="btn btn-primary" style="display:none;">Capturar</button>
<button id="retakeBtn" class="btn btn-secondary" style="display:none;">Refazer</button>
<button id="sendBtn" class="btn btn-success" style="display:none;">Enviar Documento</button>
</div>
<button id="fullscreenBtn" class="btn btn-info mt-3" style="display:none;">Tela Cheia</button>
</div>
</div>
</div>
</div>
<div class="modal fade" id="contractModal" tabindex="-1" aria-labelledby="contractModalLabel" data-bs-backdrop="static" data-bs-keyboard="false" aria-hidden="true">
<div class="modal-dialog modal-dialog-centered">
<div class="modal-content">
<div class="modal-header">
<h5 class="modal-title" id="contractModalLabel">Upload de Contrato Social</h5>
<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
</div>
<div class="modal-body">
<form id="contractUploadForm" enctype="multipart/form-data">
<div class="mb-3">
<label for="contractFile" class="form-label">Selecione o arquivo do Contrato Social (apenas PDF)</label>
<input class="form-control" type="file" id="contractFile" name="documentFile" accept="application/pdf">
</div>
<input type="hidden" name="document_id" id="contractDocumentId" value="4">
<button type="submit" class="btn btn-primary">Enviar Documento</button>
</form>
</div>
</div>
</div>
</div>
<div class="modal fade" id="modalConteudo" tabindex="-1" aria-labelledby="modalConteudo" data-bs-backdrop="static" data-bs-keyboard="false" aria-hidden="true">
<div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
<div class="modal-content">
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
<script src="assets/js/custom-switcher.min.js"></script>
<script src="assets/libs/glightbox/js/glightbox.min.js"></script>
<script src="assets/js/custom.js"></script>
<style>
.toast-container {
position: fixed;
top: 25px;
right: 30px;
display: flex;
flex-direction: column;
gap: 10px;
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
font-size: 20px;
font-weight: 600;
}
.text-1 {
color: var(--text-light);
}
.text-2 {
color: var(--text-muted);
font-weight: 400;
font-size: 16px;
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
.toast-btn:hover {
background-color: #0fbd35;
}
</style>
<script>
function showToast(iconClass, title, message) {
const toastId = 'toast-' + new Date().getTime();
const toastHTML = `
<div class="toast" id="${toastId}">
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
$('.toast-container').append(toastHTML);
const $toast = $('#' + toastId);
setTimeout(() => {
$toast.addClass("active");
$toast.find('.progress').addClass("active");
}, 10);
setTimeout(() => {
$toast.removeClass("active");
setTimeout(() => $toast.remove(), 500);
}, 5000);
$toast.find('.toast-close').on('click', () => {
$toast.removeClass("active");
setTimeout(() => $toast.remove(), 500);
});
}
</script>
<script>
const video = document.getElementById('video');
const canvas = document.getElementById('canvas');
const captureBtn = document.getElementById('captureBtn');
const retakeBtn = document.getElementById('retakeBtn');
const sendBtn = document.getElementById('sendBtn');
const switchCameraBtn = document.getElementById('switchCameraBtn');
const fullscreenBtn = document.getElementById('fullscreenBtn');
const cameraModal = new bootstrap.Modal(document.getElementById('cameraModal'));
const contractModal = new bootstrap.Modal(document.getElementById('contractModal'));
let stream;
let documentIdToSend = null;
let currentFacingMode = 'environment';
let isFullscreen = false;

document.querySelectorAll('.openCameraModal').forEach(button => {
button.addEventListener('click', async () => {
documentIdToSend = button.getAttribute('data-document-id');
const docName = button.getAttribute('data-document-name');
document.getElementById('documentName').textContent = docName;
cameraModal.show();
await startCamera(currentFacingMode);
});
});

document.querySelectorAll('.openContractModal').forEach(button => {
button.addEventListener('click', () => {
documentIdToSend = button.getAttribute('data-document-id');
contractModal.show();
});
});

switchCameraBtn.addEventListener('click', async () => {
currentFacingMode = (currentFacingMode === 'environment') ? 'user' : 'environment';
await startCamera(currentFacingMode);
});

fullscreenBtn.addEventListener('click', () => {
const videoContainer = document.querySelector('.video-container');
if (document.fullscreenElement) {
document.exitFullscreen();
isFullscreen = false;
fullscreenBtn.textContent = 'Tela Cheia';
} else {
videoContainer.requestFullscreen();
isFullscreen = true;
fullscreenBtn.textContent = 'Sair da Tela Cheia';
}
});

async function startCamera(facingMode) {
if (stream) {
stream.getTracks().forEach(track => track.stop());
}
try {
stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: facingMode } });
video.srcObject = stream;
video.addEventListener('loadedmetadata', () => {
video.style.display = 'block';
captureBtn.style.display = 'inline-block';
switchCameraBtn.style.display = 'inline-block';
fullscreenBtn.style.display = 'inline-block';
});
} catch (err) {
console.error("Erro ao acessar a câmera:", err);
showToast('bi-x-circle-fill', 'Erro', 'Não foi possível acessar a câmera. Verifique as permissões.');
cameraModal.hide();
}
}

captureBtn.addEventListener('click', () => {
const videoWidth = video.videoWidth;
const videoHeight = video.videoHeight;
canvas.width = videoWidth;
canvas.height = videoHeight;
const context = canvas.getContext('2d');
context.drawImage(video, 0, 0, videoWidth, videoHeight);
video.style.display = 'none';
canvas.style.display = 'block';
captureBtn.style.display = 'none';
retakeBtn.style.display = 'inline-block';
sendBtn.style.display = 'inline-block';
});

retakeBtn.addEventListener('click', () => {
video.style.display = 'block';
canvas.style.display = 'none';
captureBtn.style.display = 'inline-block';
retakeBtn.style.display = 'none';
sendBtn.style.display = 'none';
});

sendBtn.addEventListener('click', async () => {
const imageData = canvas.toDataURL('image/jpeg');
const documentId = documentIdToSend;
try {
const response = await fetch('libs/includes/enviar_documento.php', {
method: 'POST',
headers: {
'Content-Type': 'application/json'
},
body: JSON.stringify({
document_id: documentId,
image_data: imageData
})
});
if (!response.ok) {
throw new Error('Falha na resposta da rede.');
}
const result = await response.json();
if (result.success) {
showToast('bi-check-circle-fill', 'Sucesso', 'Documento enviado! Aguardando análise.');
cameraModal.hide();
setTimeout(() => location.reload(), 2000);
} else {
showToast('bi-x-circle-fill', 'Erro', 'Erro ao enviar o documento: ' + result.message);
}
} catch (error) {
console.error('Erro:', error);
showToast('bi-exclamation-triangle-fill', 'Erro', 'Falha na comunicação com o servidor.');
}
});

document.getElementById('cameraModal').addEventListener('hidden.bs.modal', () => {
if (stream) {
stream.getTracks().forEach(track => track.stop());
}
video.style.display = 'none';
if (isFullscreen) {
document.exitFullscreen();
}
});

document.getElementById('contractUploadForm').addEventListener('submit', async function(e) {
e.preventDefault();
const form = e.target;
const formData = new FormData(form);
try {
const response = await fetch('libs/includes/enviar_documento.php', {
method: 'POST',
body: formData
});
if (!response.ok) {
throw new Error('Falha na resposta da rede.');
}
const result = await response.json();
if (result.success) {
showToast('bi-check-circle-fill', 'Sucesso', 'Documento enviado! Aguardando análise.');
contractModal.hide();
setTimeout(() => location.reload(), 2000);
} else {
showToast('bi-x-circle-fill', 'Erro', 'Erro ao enviar o documento: ' + result.message);
}
} catch (error) {
console.error('Erro:', error);
showToast('bi-exclamation-triangle-fill', 'Erro', 'Falha na comunicação com o servidor.');
}
});

$(document).ready(function() {
$('[data-bs-toggle="popover"]').popover();
$('[data-bs-toggle="tooltip"]').tooltip();
$(document).on('click', '.openModal', function(e) {
e.preventDefault();
var target = $(this).data('target');
$.get(target, function(data) {
$('#modalConteudo .modal-content').html(data);
$('#modalConteudo').modal('show');
}).fail(function(jqXHR, textStatus, errorThrown) {
console.error('Erro ao carregar o modal:', textStatus, errorThrown);
showToast('bi-x-circle-fill', 'Erro', 'Não foi possível carregar o modal.');
});
});
$('#modalConteudo').on('hidden.bs.modal', function() {
$('#modalConteudo .modal-content').empty();
});
});
</script>
</body>

</html>