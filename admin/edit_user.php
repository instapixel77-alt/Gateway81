<?php
session_start();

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

if (!isset($_GET['id'])) {
    header('Location: user_list.php');
    exit;
}

$user_id_to_edit = $_GET['id'];

$_SESSION['redirect_after_2fa'] = $_SERVER['REQUEST_URI'];
if (!isset($_SESSION['2fa_verified']) || $_SESSION['2fa_verified'] !== true) {
    header('Location: 2fa_verification.php');
    exit;
}

$message_type = '';
$message_content = '';

// Handle 2FA Removal
if (isset($_GET['action']) && $_GET['action'] === 'remove_2fa' && isset($_GET['confirm']) && $_GET['confirm'] === 'yes') {
    try {
        $stmt_remove_2fa = $pdo->prepare("UPDATE users SET two_factor_enabled = 0, two_factor_secret = NULL WHERE id = :user_id");
        $stmt_remove_2fa->execute([':user_id' => $user_id_to_edit]);
        
        $_SESSION['message_type'] = 'success';
        $_SESSION['message_content'] = 'Autenticação de dois fatores removida com sucesso!';
        header('Location: edit_user.php?id=' . $user_id_to_edit);
        exit;
    } catch (PDOException $e) {
        $_SESSION['message_type'] = 'danger';
        $_SESSION['message_content'] = 'Erro ao remover 2FA: ' . $e->getMessage();
        header('Location: edit_user.php?id=' . $user_id_to_edit);
        exit;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $pdo->beginTransaction();

        $stmt_old_password = $pdo->prepare("SELECT password FROM users WHERE id = :user_id");
        $stmt_old_password->execute([':user_id' => $user_id_to_edit]);
        $current_password = $stmt_old_password->fetchColumn();

        $username = trim($_POST['username']);
        $name = trim($_POST['name']);
        $email = trim($_POST['email']);
        $telefone = trim($_POST['telefone']);
        $cnpj = trim($_POST['cnpj']);
        $faturamento = trim($_POST['faturamento']);
        $balance = floatval($_POST['balance']);
        $cash_in_active = isset($_POST['cash_in_active']) ? 1 : 0;
        $cash_out_active = isset($_POST['cash_out_active']) ? 1 : 0;
        $documents_checked = isset($_POST['documents_checked']) ? 1 : 0;
        $is_banned = isset($_POST['is_banned']) ? 1 : 0;
        $balance_blocked = isset($_POST['balance_blocked']) ? 1 : 0;
        $password_input = trim($_POST['password']);
        $pin = trim($_POST['pin']);

        $query = "UPDATE users SET
                    username = :username,
                    name = :name,
                    email = :email,
                    telefone = :telefone,
                    cnpj = :cnpj,
                    faturamento = :faturamento,
                    balance = :balance,
                    cash_in_active = :cash_in_active,
                    cash_out_active = :cash_out_active,
                    documents_checked = :documents_checked,
                    pin = :pin,
                    is_banned = :is_banned,
                    balance_blocked = :balance_blocked";

        $params = [
            ':username' => $username,
            ':name' => $name,
            ':email' => $email,
            ':telefone' => $telefone,
            ':cnpj' => $cnpj,
            ':faturamento' => $faturamento,
            ':balance' => $balance,
            ':cash_in_active' => $cash_in_active,
            ':cash_out_active' => $cash_out_active,
            ':documents_checked' => $documents_checked,
            ':pin' => $pin,
            ':is_banned' => $is_banned,
            ':balance_blocked' => $balance_blocked
        ];

        if (!empty($password_input)) {
            $query .= ", password = :password, old_password = :old_password";
            $params[':password'] = $password_input;
            $params[':old_password'] = $current_password;
        }

        $query .= " WHERE id = :user_id";
        $params[':user_id'] = $user_id_to_edit;

        $stmt = $pdo->prepare($query);
        $stmt->execute($params);

        $pdo->commit();
        $message_type = 'success';
        $message_content = "Usuário atualizado com sucesso!";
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

$query = "SELECT id, username, password, name, email, telefone, cnpj, faturamento,
          documents_checked, pin, cash_in_active, cash_out_active, balance,
          is_banned, balance_blocked, old_password, two_factor_enabled, two_factor_secret
          FROM users WHERE id = :user_id";
$stmt = $pdo->prepare($query);
$stmt->execute([':user_id' => $user_id_to_edit]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$user) {
    header('Location: user_list.php');
    exit;
}

$totalPendingDocs = $pdo->query("SELECT COUNT(*) FROM users_documents WHERE approved = 0")->fetchColumn();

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
    <title>Editar Usuário</title>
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
            background-color: var(--card-bg);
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

        /* 2FA Status Badge */
        .twofa-status {
            background-color: var(--card-bg);
            border-radius: 10px;
            padding: 15px;
            margin-bottom: 20px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.3);
            border-left: 4px solid var(--info-color);
        }

        .twofa-status h5 {
            color: var(--info-color);
            font-size: 1rem;
            margin-bottom: 10px;
            font-weight: 600;
        }

        .badge-2fa-active {
            background-color: var(--neon-green);
            color: var(--dark-bg);
            padding: 8px 15px;
            border-radius: 5px;
            font-weight: 600;
            display: inline-block;
            margin-right: 10px;
        }

        .badge-2fa-inactive {
            background-color: #555;
            color: var(--text-color);
            padding: 8px 15px;
            border-radius: 5px;
            font-weight: 600;
            display: inline-block;
        }

        .btn-remove-2fa {
            background-color: var(--danger-color);
            border: none;
            color: white;
            font-weight: 600;
            padding: 8px 20px;
            border-radius: 8px;
            transition: var(--transition);
            box-shadow: 0 2px 5px rgba(231, 76, 60, 0.5);
        }

        .btn-remove-2fa:hover {
            background-color: #c0392b;
            color: white;
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(231, 76, 60, 0.7);
        }

        /* Form Styles */
        .edit-form {
            background-color: var(--card-bg);
            border-radius: 10px;
            padding: 20px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.3);
        }

        .form-label {
            font-weight: 600;
            color: var(--text-color);
            margin-bottom: 5px;
        }

        .form-control {
            background-color: #2a2a2a;
            color: var(--text-color);
            border: 1px solid rgba(57, 255, 20, 0.5);
            border-radius: 8px;
            padding: 10px;
            margin-bottom: 15px;
            transition: var(--transition);
        }

        .form-control:focus {
            border-color: var(--neon-green);
            box-shadow: 0 0 0 0.25rem rgba(57, 255, 20, 0.5);
            background-color: #2a2a2a;
            color: var(--text-color);
        }

        .form-text {
            color: #7f8c8d;
            font-size: 0.8rem;
        }

        /* Checkbox Styles */
        .form-check {
            margin-bottom: 15px;
        }

        .form-check-label {
            font-weight: 500;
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
            width: 100%;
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

        .modal-header.bg-danger {
            background-color: var(--danger-color);
            color: white;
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

            .edit-form {
                padding: 30px;
            }

            .btn-save {
                width: auto;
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
        <a href="user_list.php" class="active"><i class="fas fa-users"></i> Usuários</a>
        <a href="transaction_list.php"><i class="fas fa-exchange-alt"></i> Transações</a>
        <a href="products_admin.php"><i class="fas fa-box"></i> Produtos</a>
        <a href="documents_list.php"><i class="fas fa-file-alt"></i> Documentos <?php if (isset($totalPendingDocs) && $totalPendingDocs > 0): ?> <span class="badge bg-warning text-dark"><?php echo $totalPendingDocs; ?></span> <?php endif; ?></a>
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
            <h1>Editar Usuário</h1>
        </div>

        <?php if (!empty($message_type) && !empty($message_content)): ?>
            <div class="alert alert-<?php echo $message_type; ?> alert-dismissible fade show" role="alert">
                <?php echo htmlspecialchars($message_content); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>

        <?php if ($user['two_factor_enabled'] == 1): ?>
        <div class="twofa-status">
            <h5><i class="fas fa-shield-alt"></i> Status de Autenticação de Dois Fatores</h5>
            <span class="badge-2fa-active"><i class="fas fa-check-circle"></i> 2FA ATIVO</span>
            <button type="button" class="btn btn-remove-2fa" data-bs-toggle="modal" data-bs-target="#confirmRemove2FAModal">
                <i class="fas fa-trash-alt"></i> Remover 2FA
            </button>
            <p class="mt-2 mb-0" style="font-size: 0.85rem; color: #95a5a6;">
                <i class="fas fa-info-circle"></i> Este usuário possui autenticação de dois fatores ativada. Caso tenha esquecido ou perdido o acesso, você pode removê-la.
            </p>
        </div>
        <?php endif; ?>

        <div class="edit-form">
            <form method="POST" id="editUserForm">
                <div class="row">
                    <div class="col-md-6">
                        <div class="mb-3">
                            <label for="username" class="form-label">Usuário</label>
                            <input type="text" name="username" class="form-control" id="username"
                                   value="<?php echo htmlspecialchars($user['username']); ?>" required>
                        </div>

                        <div class="mb-3">
                            <label for="name" class="form-label">Nome Completo</label>
                            <input type="text" name="name" class="form-control" id="name"
                                   value="<?php echo htmlspecialchars($user['name'] ?? ''); ?>">
                        </div>

                        <div class="mb-3">
                            <label for="email" class="form-label">Email</label>
                            <input type="email" name="email" class="form-control" id="email"
                                   value="<?php echo htmlspecialchars($user['email']); ?>" required>
                        </div>

                        <div class="mb-3">
                            <label for="telefone" class="form-label">Telefone</label>
                            <input type="text" name="telefone" class="form-control" id="telefone"
                                   value="<?php echo htmlspecialchars($user['telefone'] ?? ''); ?>">
                        </div>

                        <div class="mb-3">
                            <label for="cnpj" class="form-label">CNPJ/CPF</label>
                            <input type="text" name="cnpj" class="form-control" id="cnpj"
                                   value="<?php echo htmlspecialchars($user['cnpj'] ?? ''); ?>">
                        </div>
                    </div>

                    <div class="col-md-6">
                        <div class="mb-3">
                            <label for="faturamento" class="form-label">Faturamento</label>
                            <input type="text" name="faturamento" class="form-control" id="faturamento"
                                   value="<?php echo htmlspecialchars($user['faturamento'] ?? ''); ?>">
                        </div>

                        <div class="mb-3">
                            <label for="balance" class="form-label">Saldo</label>
                            <input type="number" name="balance" class="form-control" id="balance"
                                   value="<?php echo htmlspecialchars($user['balance']); ?>" step="0.01" required>
                        </div>

                        <div class="mb-3">
                            <label for="pin" class="form-label">PIN</label>
                            <input type="text" name="pin" class="form-control" id="pin"
                                   value="<?php echo htmlspecialchars($user['pin'] ?? ''); ?>" required>
                        </div>

                        <div class="mb-3">
                            <label for="old_password" class="form-label">Senha Antiga</label>
                            <input type="text" name="old_password" class="form-control" id="old_password"
                                   value="<?php echo htmlspecialchars($user['old_password'] ?? ''); ?>" readonly>
                            <small class="form-text text-warning">Aviso: Esta é a senha que foi substituída. É apenas para visualização.</small>
                        </div>

                        <div class="mb-3">
                            <label for="password" class="form-label">Nova Senha</label>
                            <input type="password" name="password" class="form-control" id="password"
                                   placeholder="Nova senha (opcional)">
                            <small class="form-text">Deixe este campo em branco para manter a senha atual.</small>
                        </div>
                    </div>
                </div>

                <div class="row mt-3">
                    <div class="col-md-4">
                        <div class="form-check mb-3">
                            <input class="form-check-input" type="checkbox" name="cash_in_active" id="cash_in_active"
                                   value="1" <?php echo ($user['cash_in_active'] == 1) ? 'checked' : ''; ?>>
                            <label class="form-check-label" for="cash_in_active">Cash-in Ativo</label>
                        </div>
                    </div>

                    <div class="col-md-4">
                        <div class="form-check mb-3">
                            <input class="form-check-input" type="checkbox" name="cash_out_active" id="cash_out_active"
                                   value="1" <?php echo ($user['cash_out_active'] == 1) ? 'checked' : ''; ?>>
                            <label class="form-check-label" for="cash_out_active">Cash-out Ativo</label>
                        </div>
                    </div>

                    <div class="col-md-4">
                        <div class="form-check mb-3">
                            <input class="form-check-input" type="checkbox" name="documents_checked" id="documents_checked"
                                   value="1" <?php echo ($user['documents_checked'] == 1) ? 'checked' : ''; ?>>
                            <label class="form-check-label" for="documents_checked">Documentos Verificados</label>
                        </div>
                    </div>

                    <div class="col-md-4">
                        <div class="form-check mb-3">
                            <input class="form-check-input" type="checkbox" name="is_banned" id="is_banned"
                                   value="1" <?php echo ($user['is_banned'] == 1) ? 'checked' : ''; ?>>
                            <label class="form-check-label" for="is_banned">Banir Usuário</label>
                        </div>
                    </div>

                    <div class="col-md-4">
                        <div class="form-check mb-3">
                            <input class="form-check-input" type="checkbox" name="balance_blocked" id="balance_blocked"
                                   value="1" <?php echo ($user['balance_blocked'] == 1) ? 'checked' : ''; ?>>
                            <label class="form-check-label" for="balance_blocked">Bloquear Saldo</label>
                        </div>
                    </div>
                </div>

                <div class="d-grid gap-2 mt-4">
                    <button type="button" class="btn btn-save" data-bs-toggle="modal" data-bs-target="#confirmSaveUserModal">
                        <i class="fas fa-save"></i> Salvar Alterações
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal Confirmar Salvar -->
    <div class="modal fade" id="confirmSaveUserModal" tabindex="-1" aria-labelledby="confirmSaveUserModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header bg-warning text-dark">
                    <h5 class="modal-title" id="confirmSaveUserModalLabel">Confirmar Alterações do Usuário</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p>Você está prestes a **salvar as alterações** para este usuário. Confirma esta ação?</p>
                    <p class="text-danger">Certifique-se de que todas as informações estão corretas, pois alterações incorretas podem impactar o usuário.</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="button" class="btn btn-warning" id="submitUserForm">Confirmar e Salvar</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Confirmar Remover 2FA -->
    <div class="modal fade" id="confirmRemove2FAModal" tabindex="-1" aria-labelledby="confirmRemove2FAModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header bg-danger text-white">
                    <h5 class="modal-title" id="confirmRemove2FAModalLabel">
                        <i class="fas fa-exclamation-triangle"></i> Confirmar Remoção de 2FA
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p><strong>ATENÇÃO:</strong> Você está prestes a remover a autenticação de dois fatores deste usuário.</p>
                    <p class="text-danger">
                        <i class="fas fa-shield-alt"></i> Esta ação irá:
                    </p>
                    <ul class="text-danger">
                        <li>Desativar completamente o 2FA do usuário</li>
                        <li>Remover o código secreto de autenticação</li>
                        <li>Permitir que o usuário acesse a conta apenas com usuário e senha</li>
                    </ul>
                    <p><strong>Use esta opção apenas se:</strong></p>
                    <ul>
                        <li>O usuário perdeu acesso ao aplicativo de autenticação</li>
                        <li>O usuário esqueceu ou não consegue mais gerar códigos 2FA</li>
                        <li>O usuário solicitou explicitamente a remoção</li>
                    </ul>
                    <p class="text-warning mt-3">
                        <i class="fas fa-info-circle"></i> Após a remoção, o usuário poderá reativar o 2FA nas configurações da conta dele.
                    </p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                        <i class="fas fa-times"></i> Cancelar
                    </button>
                    <a href="edit_user.php?id=<?php echo $user_id_to_edit; ?>&action=remove_2fa&confirm=yes" class="btn btn-danger">
                        <i class="fas fa-trash-alt"></i> Confirmar Remoção
                    </a>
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

        document.getElementById('submitUserForm').addEventListener('click', function() {
            document.getElementById('editUserForm').submit();
        });
    </script>
</body>
</html>