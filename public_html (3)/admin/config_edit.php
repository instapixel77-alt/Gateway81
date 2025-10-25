<?php
session_start();

// Inicia o buffer de saída para evitar problemas de header
ob_start();

date_default_timezone_set('America/Sao_Paulo');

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
$query = "SELECT role FROM users WHERE id = :user_id";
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

// --- Lógica de atualização
$message_type = '';
$message_content = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update'])) {
    try {
        $pdo->beginTransaction();

        $name = $_POST['name'];
        $favicon = $_POST['favicon'];
        $logo = $_POST['logo'];
        $toggleLogo = $_POST['togglelogo'];
        $namePayLogo = isset($_POST['name_pay_logo']) ? 1 : 0;
        $primaryColor = $_POST['primary_color'];
        $secondaryColor = $_POST['secondary_color'];
        $antiFraudeMin = (float)$_POST['anti_fraude_min'];
        $taxMin = (float)$_POST['tax_min'];
        $taxCashIn = (int)$_POST['tax_cashin'];
        $taxCashOut = (int)$_POST['tax_cashout'];
        $taxInternal = (int)$_POST['tax_internal'];
        $withdrawLimitDaily = (float)$_POST['withdraw_limit_daily'];
        $withdrawLimitWeekly = (float)$_POST['withdraw_limit_weekly'];
        $withdrawLimitMonthly = (float)$_POST['withdraw_limit_monthly'];
        $limiteCashinCustom = (float)$_POST['limite_cashin_custom']; // NOVO CAMPO

        // Novos campos
        $taxMinBspaybr = (float)$_POST['tax_min_bspaybr'];
        $taxCashoutBspaybr = (float)$_POST['tax_cashout_bspaybr'];
        $siteName = $_POST['site_name'];
        $siteFavicon = $_POST['site_favicon'];
        $siteLogo = $_POST['site_logo'];
        $siteToggleLogo = $_POST['site_toggle_logo'];

        $minTaxMin = 0.80;
        $minTaxCashIn = 3;
        $minTaxCashOut = 1;
        $minTaxInternal = 0;

        if ($taxMin < $minTaxMin || $taxCashIn < $minTaxCashIn || $taxCashOut < $minTaxCashOut || $taxInternal < $minTaxInternal) {
            $message_type = 'danger';
            $message_content = "Os valores das taxas não podem ser menores que os valores mínimos. Taxa Mínima: " . $minTaxMin . ", Cash-In: " . $minTaxCashIn . "%, Cash-Out: " . $minTaxCashOut . "%, Interna: " . $minTaxInternal . "%.";
        } else {
            $query = "UPDATE config 
                      SET name = :name, favicon = :favicon, logo = :logo, togglelogo = :togglelogo, name_pay_logo = :name_pay_logo, 
                          primary_color = :primary_color, secondary_color = :secondary_color, anti_fraude_min = :anti_fraude_min,
                          tax_min = :tax_min, tax_cashin = :tax_cashin, tax_cashout = :tax_cashout, tax_internal = :tax_internal,
                          withdraw_limit_daily = :withdraw_limit_daily, withdraw_limit_weekly = :withdraw_limit_weekly, withdraw_limit_monthly = :withdraw_limit_monthly,
                          tax_min_bspaybr = :tax_min_bspaybr, tax_cashout_bspaybr = :tax_cashout_bspaybr,
                          site_name = :site_name, site_favicon = :site_favicon, site_logo = :site_logo, site_toggle_logo = :site_toggle_logo,
                          limite_cashin_custom = :limite_cashin_custom
                      WHERE id = 0";
            $stmt = $pdo->prepare($query);
            $stmt->execute([
                ':name' => $name,
                ':favicon' => $favicon,
                ':logo' => $logo,
                ':togglelogo' => $toggleLogo,
                ':name_pay_logo' => $namePayLogo,
                ':primary_color' => $primaryColor,
                ':secondary_color' => $secondaryColor,
                ':anti_fraude_min' => $antiFraudeMin,
                ':tax_min' => $taxMin,
                ':tax_cashin' => $taxCashIn,
                ':tax_cashout' => $taxCashOut,
                ':tax_internal' => $taxInternal,
                ':withdraw_limit_daily' => $withdrawLimitDaily,
                ':withdraw_limit_weekly' => $withdrawLimitWeekly,
                ':withdraw_limit_monthly' => $withdrawLimitMonthly,
                ':tax_min_bspaybr' => $taxMinBspaybr,
                ':tax_cashout_bspaybr' => $taxCashoutBspaybr,
                ':site_name' => $siteName,
                ':site_favicon' => $siteFavicon,
                ':site_logo' => $siteLogo,
                ':site_toggle_logo' => $siteToggleLogo,
                ':limite_cashin_custom' => $limiteCashinCustom // NOVO CAMPO
            ]);

            $message_type = 'success';
            $message_content = "Configurações atualizadas com sucesso!";
        }
        $pdo->commit();
    } catch (PDOException $e) {
        $pdo->rollBack();
        $message_type = 'danger';
        $message_content = 'Erro ao processar a ação: ' . $e->getMessage();
    }

    $_SESSION['message_type'] = $message_type;
    $_SESSION['message_content'] = $message_content;
    header('Location: ' . $_SERVER['REQUEST_URI']);
    exit;
}

// Resgatar dados de configuração para o formulário
$query = "SELECT * FROM config LIMIT 1";
$stmt = $pdo->prepare($query);
$stmt->execute();
$config = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$config) {
    die("Configurações não encontradas.");
}

// Resgatar contagem de documentos pendentes para o menu
$totalPendingDocs = $pdo->query("SELECT COUNT(*) FROM users_documents WHERE approved = 0")->fetchColumn();

// Exibir mensagem de feedback se houver
if (isset($_SESSION['message_type']) && isset($_SESSION['message_content'])) {
    $message_type = $_SESSION['message_type'];
    $message_content = $_SESSION['message_content'];
    unset($_SESSION['message_type']);
    unset($_SESSION['message_content']);
}
ob_end_flush();
?>

<!DOCTYPE html>
<html lang="pt-BR">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Editar Configurações</title>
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
            overflow-x: hidden;
            line-height: 1.6;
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
        
        /* Form Styles */
        .config-form {
            background-color: var(--card-bg);
            border-radius: 10px;
            padding: 20px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.3);
            margin-bottom: 20px;
        }

        .form-label {
            font-weight: 600;
            color: var(--text-color);
            margin-bottom: 5px;
        }
        
        h4 {
            color: var(--neon-green);
            text-shadow: 0 0 3px rgba(57, 255, 20, 0.5);
        }

        .form-control, .form-check-input {
            background-color: #2a2a2a;
            color: var(--text-color);
            border: 1px solid rgba(57, 255, 20, 0.5);
            border-radius: 8px;
            padding: 10px;
            margin-bottom: 15px;
            transition: var(--transition);
        }
        
        .form-control:focus, .form-check-input:focus {
            border-color: var(--neon-green);
            box-shadow: 0 0 0 0.25rem rgba(57, 255, 20, 0.5);
            background-color: #2a2a2a;
            color: var(--text-color);
        }

        .form-text {
            color: #7f8c8d;
            font-size: 0.8rem;
        }
        
        .form-check-input[type="checkbox"] {
            width: 1.2em;
            height: 1.2em;
            cursor: pointer;
            appearance: none;
            -webkit-appearance: none;
            position: relative;
        }

        .form-check-input[type="checkbox"]:checked {
            background-color: var(--neon-green);
            border-color: var(--neon-green);
        }
        
        .form-check-input[type="checkbox"]:checked::after {
            content: "\f00c";
            font-family: "Font Awesome 5 Free";
            font-weight: 900;
            color: var(--dark-bg);
            font-size: 0.8em;
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
        }

        /* Button Styles */
        .btn-save {
            background-color: var(--neon-green);
            border: none;
            color: var(--dark-bg);
            font-weight: 600;
            padding: 10px 20px;
            border-radius: 8px;
            transition: var(--transition);
            box-shadow: var(--neon-green-shadow);
        }

        .btn-save:hover {
            background-color: #2ec910;
            transform: translateY(-2px);
            box-shadow: 0 0 8px #39FF14, 0 0 16px #39FF14;
        }

        /* Alert Styles */
        .alert {
            border-radius: 8px;
            padding: 15px;
            margin-bottom: 20px;
        }
        
        .alert-success {
            background-color: rgba(57, 255, 20, 0.2);
            border-color: var(--neon-green);
            color: var(--neon-green);
        }
        .alert-danger {
            background-color: rgba(231, 76, 60, 0.2);
            border-color: var(--danger-color);
            color: var(--danger-color);
        }
        .alert-warning {
            background-color: rgba(243, 156, 12, 0.2);
            border-color: var(--warning-color);
            color: var(--warning-color);
        }

        /* Modal */
        .modal-content {
            background-color: var(--card-bg);
            color: var(--text-color);
            border: 1px solid var(--neon-green);
            box-shadow: 0 0 15px rgba(57, 255, 20, 0.5);
        }

        .modal-header {
            background-color: var(--warning-color);
            border-bottom: none;
            color: var(--dark-bg);
        }

        .modal-header .btn-close {
            filter: invert(1);
        }

        .modal-body p {
            color: var(--text-color);
        }
        
        .modal-body .text-danger {
            color: var(--danger-color) !important;
        }

        .modal-footer {
            border-top-color: #333;
        }


        /* Media Queries */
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
            
            .config-form {
                padding: 30px;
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
    <a href="products_admin.php"><i class="fas fa-box"></i> Produtos</a>
    <a href="documents_list.php"><i class="fas fa-file-alt"></i> Documentos <?php if (isset($totalPendingDocs) && $totalPendingDocs > 0): ?> <span class="badge bg-warning text-dark"><?php echo $totalPendingDocs; ?></span> <?php endif; ?></a>
    <a href="approved_documents.php"><i class="fas fa-check-double"></i> Documentos Aprovados</a>
    <a href="kyc.php"><i class="fas fa-id-card"></i> Sistema KYC</a>
    <a href="config_edit.php" class="active"><i class="fas fa-cogs"></i> Configurações</a>
    <a href="Webhooks.php"><i class="fas fa-link"></i> Webhooks</a>
    <a href="send_notification_admin.php"><i class="fas fa-bell"></i> Enviar Notificações</a>
    <a href="send_email_admin.php"><i class="fas fa-envelope"></i> Enviar E-mails</a>
    <a href="user_taxa.php"><i class="fas fa-percent"></i> Taxas de Usuários</a>
    <a href="env_settings.php"><i class="fas fa-file-invoice"></i> Configurações de Ambiente</a>
    <a href="../" class="text-danger"><i class="fas fa-sign-out-alt"></i> Voltar</a>
</div>

    <div class="content" id="content">
        <div class="header">
            <h1>Editar Configurações</h1>
        </div>

        <?php if (!empty($message_type) && !empty($message_content)): ?>
            <div class="alert alert-<?php echo $message_type; ?> alert-dismissible fade show" role="alert">
                <?php echo htmlspecialchars($message_content); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>

        <div class="config-form">
            <form method="POST" id="configEditForm">
                <input type="hidden" name="update" value="1">
                
                <h4 class="mb-3">Configurações Gerais do Site</h4>
                <div class="mb-3">
                    <label for="name" class="form-label">Nome do Site</label>
                    <input type="text" name="name" id="name" class="form-control" value="<?php echo htmlspecialchars($config['name']); ?>" required>
                    <small class="form-text">Nome principal exibido na barra de título do navegador.</small>
                </div>
                <div class="mb-3">
                    <label for="favicon" class="form-label">Favicon (URL)</label>
                    <input type="text" name="favicon" id="favicon" class="form-control" value="<?php echo htmlspecialchars($config['favicon']); ?>" required>
                    <small class="form-text">URL completa do favicon (ex: https://seusite.com/favicon.ico)</small>
                </div>
                <div class="mb-3">
                    <label for="logo" class="form-label">Logo (URL)</label>
                    <input type="text" name="logo" id="logo" class="form-control" value="<?php echo htmlspecialchars($config['logo']); ?>" required>
                    <small class="form-text">URL completa da logo principal (ex: https://seusite.com/logo.png)</small>
                </div>
                <div class="mb-3">
                    <label for="togglelogo" class="form-label">Mini-Logo (URL)</label>
                    <input type="text" name="togglelogo" id="togglelogo" class="form-control" value="<?php echo htmlspecialchars($config['togglelogo']); ?>" required>
                    <small class="form-text">URL completa da mini-logo (ex: https://seusite.com/mini-logo.png), usada em dispositivos menores.</small>
                </div>
                <div class="mb-3 form-check">
                    <input type="checkbox" name="name_pay_logo" id="name_pay_logo" class="form-check-input" <?php echo $config['name_pay_logo'] ? 'checked' : ''; ?>>
                    <label for="name_pay_logo" class="form-check-label">Exibir "PAY" depois da Logo</label>
                    <small class="form-text d-block">Marque para adicionar "PAY" ao lado da logo, se desejar.</small>
                </div>

                <hr class="my-4">
                
                <h4 class="mb-3">Configurações de Cores e Temas</h4>
                <div class="mb-3">
                    <label for="primary_color" class="form-label">Cor Primária (formato RGB)</label>
                    <input type="text" name="primary_color" id="primary_color" class="form-control" value="<?php echo htmlspecialchars($config['primary_color']); ?>" placeholder="Ex: 46, 204, 113" required>
                    <small class="form-text">Cores em formato RGB, separadas por vírgulas (ex: 46, 204, 113).</small>
                </div>
                <div class="mb-3">
                    <label for="secondary_color" class="form-label">Cor Secundária (formato RGB)</label>
                    <input type="text" name="secondary_color" id="secondary_color" class="form-control" value="<?php echo htmlspecialchars($config['secondary_color']); ?>" placeholder="Ex: 52, 152, 219" required>
                    <small class="form-text">Cores em formato RGB, separadas por vírgulas (ex: 52, 152, 219).</small>
                </div>

                <hr class="my-4">

                <h4 class="mb-3">Configurações de Taxas e Limites</h4>
                <div class="mb-3">
                    <label for="anti_fraude_min" class="form-label">Valor Mínimo Anti-Fraude</label>
                    <input type="number" step="0.01" name="anti_fraude_min" id="anti_fraude_min" class="form-control" value="<?php echo htmlspecialchars($config['anti_fraude_min']); ?>" placeholder="Ex: 100.00" required>
                    <small class="form-text">Quando o depósito atingir ou exceder este valor, o cash-out será desativado para o usuário.</small>
                </div>
                
                <div class="mb-3">
                    <label for="tax_min" class="form-label">Taxa Mínima (Valor Fixo)</label>
                    <input type="number" step="0.01" name="tax_min" id="tax_min" class="form-control" value="<?php echo htmlspecialchars($config['tax_min']); ?>" required>
                    <small class="form-text">Valor mínimo permitido: R$ 0.80</small>
                </div>
                
                <div class="mb-3">
                    <label for="tax_cashin" class="form-label">Taxa de Cash-In (%)</label>
                    <input type="number" name="tax_cashin" id="tax_cashin" class="form-control" value="<?php echo htmlspecialchars($config['tax_cashin']); ?>" required>
                    <small class="form-text">Percentual de taxa para depósitos. Valor mínimo permitido: 3%</small>
                </div>
                
                <div class="mb-3">
                    <label for="tax_cashout" class="form-label">Taxa de Cash-Out (%)</label>
                    <input type="number" name="tax_cashout" id="tax_cashout" class="form-control" value="<?php echo htmlspecialchars($config['tax_cashout']); ?>" required>
                    <small class="form-text">Percentual de taxa para saques. Valor mínimo permitido: 1%</small>
                </div>
                
                <div class="mb-3">
                    <label for="tax_internal" class="form-label">Taxa Interna (%)</label>
                    <input type="number" name="tax_internal" id="tax_internal" class="form-control" value="<?php echo htmlspecialchars($config['tax_internal']); ?>" required>
                    <small class="form-text">Percentual de taxa para transações internas (entre usuários). Valor mínimo permitido: 0%</small>
                </div>

                <hr class="my-4">

                <h4 class="mb-3">Limites Globais de Saque e Depósito</h4>
                
                <div class="mb-3">
                    <label for="limite_cashin_custom" class="form-label">Limite Máximo de Depósito (R$)</label>
                    <input type="number" step="0.01" name="limite_cashin_custom" id="limite_cashin_custom" class="form-control" value="<?php echo htmlspecialchars($config['limite_cashin_custom'] ?? '0'); ?>">
                    <small class="form-text">Valor máximo permitido para depósitos via PIX. Definir como 0.00 para desativar o limite.</small>
                </div>
                
                <div class="mb-3">
                    <label for="withdraw_limit_daily" class="form-label">Limite de Saque Diário (R$)</label>
                    <input type="number" step="0.01" name="withdraw_limit_daily" id="withdraw_limit_daily" class="form-control" value="<?php echo htmlspecialchars($config['withdraw_limit_daily'] ?? ''); ?>">
                    <small class="form-text">Limite máximo de saque por usuário por dia. Valor 0.00 para desativar.</small>
                </div>
                
                <div class="mb-3">
                    <label for="withdraw_limit_weekly" class="form-label">Limite de Saque Semanal (R$)</label>
                    <input type="number" step="0.01" name="withdraw_limit_weekly" id="withdraw_limit_weekly" class="form-control" value="<?php echo htmlspecialchars($config['withdraw_limit_weekly'] ?? ''); ?>">
                    <small class="form-text">Limite máximo de saque por usuário por semana. Valor 0.00 para desativar.</small>
                </div>

                <div class="mb-3">
                    <label for="withdraw_limit_monthly" class="form-label">Limite de Saque Mensal (R$)</label>
                    <input type="number" step="0.01" name="withdraw_limit_monthly" id="withdraw_limit_monthly" class="form-control" value="<?php echo htmlspecialchars($config['withdraw_limit_monthly'] ?? ''); ?>">
                    <small class="form-text">Limite máximo de saque por usuário por mês. Valor 0.00 para desativar.</small>
                </div>

                <hr class="my-4">

                <h4 class="mb-3">Configurações Específicas BSPay BR</h4>
                <div class="mb-3">
                    <label for="tax_min_bspaybr" class="form-label">Taxa Mínima BSPay BR (R$)</label>
                    <input type="number" step="0.01" name="tax_min_bspaybr" id="tax_min_bspaybr" class="form-control" value="<?php echo htmlspecialchars($config['tax_min_bspaybr'] ?? ''); ?>">
                </div>
                
                <div class="mb-3">
                    <label for="tax_cashout_bspaybr" class="form-label">Taxa de Cash-Out BSPay BR (%)</label>
                    <input type="number" step="0.01" name="tax_cashout_bspaybr" id="tax_cashout_bspaybr" class="form-control" value="<?php echo htmlspecialchars($config['tax_cashout_bspaybr'] ?? ''); ?>">
                </div>

                <hr class="my-4">
                
                <h4 class="mb-3">Dados de Identidade do Site</h4>
                <div class="mb-3">
                    <label for="site_name" class="form-label">Nome do Site (Metadados)</label>
                    <input type="text" name="site_name" id="site_name" class="form-control" value="<?php echo htmlspecialchars($config['site_name'] ?? ''); ?>">
                </div>
                <div class="mb-3">
                    <label for="site_favicon" class="form-label">Favicon do Site (Metadados)</label>
                    <input type="text" name="site_favicon" id="site_favicon" class="form-control" value="<?php echo htmlspecialchars($config['site_favicon'] ?? ''); ?>">
                </div>
                <div class="mb-3">
                    <label for="site_logo" class="form-label">Logo do Site (Metadados)</label>
                    <input type="text" name="site_logo" id="site_logo" class="form-control" value="<?php echo htmlspecialchars($config['site_logo'] ?? ''); ?>">
                </div>
                <div class="mb-3">
                    <label for="site_toggle_logo" class="form-label">Mini-Logo do Site (Metadados)</label>
                    <input type="text" name="site_toggle_logo" id="site_toggle_logo" class="form-control" value="<?php echo htmlspecialchars($config['site_toggle_logo'] ?? ''); ?>">
                </div>

                <button type="button" class="btn btn-save" data-bs-toggle="modal" data-bs-target="#confirmConfigSaveModal">
                    <i class="fas fa-save"></i> Salvar Configurações
                </button>
            </form>
        </div>
    </div>

    <div class="modal fade" id="confirmConfigSaveModal" tabindex="-1" aria-labelledby="confirmConfigSaveModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header bg-warning text-dark">
                    <h5 class="modal-title" id="confirmConfigSaveModalLabel">Confirmar Alterações de Configuração</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p>Você está prestes a **salvar as configurações** do site.</p>
                    <p class="text-danger">Esta ação pode **afetar drasticamente o funcionamento e a aparência do sistema** se os valores forem inseridos incorretamente.</p>
                    <p>Recomendamos que você revise todos os campos cuidadosamente antes de prosseguir.</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="button" class="btn btn-warning" id="submitConfigForm">Confirmar e Salvar</button>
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

        // Event listener to submit the form when the modal's confirm button is clicked
        document.getElementById('submitConfigForm').addEventListener('click', function() {
            document.getElementById('configEditForm').submit();
        });
    </script>
</body>

</html>