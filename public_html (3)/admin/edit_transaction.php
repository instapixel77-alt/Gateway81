<?php
session_start();

// Inicia o buffer de saída para evitar problemas de header
ob_start();

date_default_timezone_set('America/Sao_Paulo');

// Verificar se o usuário está autenticado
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
    $dbnome = $_ENV['DB_NAME'];
    $dbUser = $_ENV['DB_USER'];
    $dbPass = $_ENV['DB_PASS'];

    $dsn = "mysql:host=$dbHost;dbname=$dbnome;charset=utf8";
    $pdo = new PDO($dsn, $dbUser, $dbPass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec("SET time_zone = '-03:00'");
} catch (PDOException $e) {
    die("Erro ao conectar ao banco de dados: " . $e->getMessage());
}

// Verificar se o usuário tem a role 'admin'
$user_id = $_SESSION['user_id'];
$query = "SELECT role FROM users WHERE id = :user_id";
$stmt = $pdo->prepare($query);
$stmt->execute([':user_id' => $user_id]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$user || $user['role'] !== 'ADMIN') {
    header('Location: ../login');
    exit;
}

// Lógica de Verificação 2FA
$_SESSION['redirect_after_2fa'] = $_SERVER['REQUEST_URI'];
if (!isset($_SESSION['2fa_verified']) || $_SESSION['2fa_verified'] !== true) {
    header('Location: 2fa_verification.php');
    exit;
}

// Obter o ID da transação
if (!isset($_GET['id'])) {
    die("ID da transação não fornecido.");
}

$transaction_id = $_GET['id'];

$message_type = '';
$message_content = '';

// Processar ações do formulário
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $pdo->beginTransaction();

        if (isset($_POST['update'])) {
            $status = $_POST['status'];
            $descricao = $_POST['descricao'];
            $nome = $_POST['nome'];
            $tax = floatval($_POST['tax']);
            $amount = floatval($_POST['amount']);
            $external_id = $_POST['external_id'];

            $query = "UPDATE transactions
                      SET status = :status, descricao = :descricao, nome = :nome, tax = :tax, amount = :amount, external_id = :external_id
                      WHERE id = :id";
            $stmt = $pdo->prepare($query);
            $stmt->execute([
                ':status' => $status,
                ':descricao' => $descricao,
                ':nome' => $nome,
                ':tax' => $tax,
                ':amount' => $amount,
                ':external_id' => $external_id,
                ':id' => $transaction_id
            ]);

            $message_type = 'success';
            $message_content = "Transação atualizada com sucesso!";
        }

        // Consultar os dados da transação após a atualização
        $query = "SELECT * FROM transactions WHERE id = :id";
        $stmt = $pdo->prepare($query);
        $stmt->execute([':id' => $transaction_id]);
        $transaction = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$transaction) {
            die("Transação não encontrada.");
        }

        if (isset($_POST['approve'])) {
            if ($transaction['status'] !== 'PAID') {
                $query = "UPDATE transactions SET status = 'PAID' WHERE id = :id";
                $stmt = $pdo->prepare($query);
                $stmt->execute([':id' => $transaction_id]);

                $net_amount = $transaction['amount'] - $transaction['tax'];
                $query = "UPDATE users SET balance = balance + :net_amount WHERE id = :user_id";
                $stmt = $pdo->prepare($query);
                $stmt->execute([':net_amount' => $net_amount, ':user_id' => $transaction['user_id']]);

                $transaction['status'] = 'PAID';
                $message_type = 'success';
                $message_content = "Transação aprovada com sucesso e saldo do usuário atualizado!";
            } else {
                $message_type = 'info';
                $message_content = "A transação já está no status PAID.";
            }
        }

        if (isset($_POST['reverse'])) {
            if ($transaction['status'] === 'PAID') {
                $query = "UPDATE transactions SET status = 'REVERSED' WHERE id = :id";
                $stmt = $pdo->prepare($query);
                $stmt->execute([':id' => $transaction_id]);

                $net_amount = $transaction['amount'] - $transaction['tax'];
                $query = "UPDATE users SET balance = balance - :net_amount WHERE id = :user_id";
                $stmt = $pdo->prepare($query);
                $stmt->execute([':net_amount' => $net_amount, ':user_id' => $transaction['user_id']]);

                $transaction['status'] = 'REVERSED';
                $message_type = 'warning';
                $message_content = "Transação estornada com sucesso e saldo do usuário atualizado!";
            } else {
                $message_type = 'danger';
                $message_content = "Transações que não estão no status PAID não podem ser estornadas.";
            }
        }

        if (isset($_POST['cancel'])) {
            if ($transaction['status'] !== 'CANCELLED') {
                $query = "UPDATE transactions SET status = 'CANCELLED' WHERE id = :id";
                $stmt = $pdo->prepare($query);
                $stmt->execute([':id' => $transaction_id]);

                $transaction['status'] = 'CANCELLED';
                $message_type = 'danger';
                $message_content = "Transação cancelada com sucesso!";
            } else {
                $message_type = 'info';
                $message_content = "A transação já está no status CANCELLED.";
            }
        }

        $pdo->commit();
    } catch (PDOException $e) {
        $pdo->rollBack();
        $message_type = 'danger';
        $message_content = 'Erro ao processar a ação: ' . $e->getMessage();
    }
    
    // Armazena a mensagem na sessão para exibição após o redirecionamento
    $_SESSION['message_type'] = $message_type;
    $_SESSION['message_content'] = $message_content;
    header('Location: ' . $_SERVER['REQUEST_URI']);
    exit;
}

// Consultar os dados da transação (inicial ou após a atualização)
$query = "SELECT * FROM transactions WHERE id = :id";
$stmt = $pdo->prepare($query);
$stmt->execute([':id' => $transaction_id]);
$transaction = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$transaction) {
    die("Transação não encontrada.");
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
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Editar Transação</title>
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
            transition: margin-left 0.3s ease;
        }

        .content.active {
            margin-left: 80%;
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

        .form-control, .form-select {
            background-color: #2a2a2a;
            color: var(--text-color);
            border: 1px solid rgba(57, 255, 20, 0.5);
            border-radius: 8px;
            padding: 10px;
            margin-bottom: 15px;
            transition: var(--transition);
        }

        .form-control:focus, .form-select:focus {
            border-color: var(--neon-green);
            box-shadow: 0 0 0 0.25rem rgba(57, 255, 20, 0.5);
            background-color: #2a2a2a;
            color: var(--text-color);
        }

        /* Button Styles */
        .btn {
            font-weight: 600;
            padding: 10px 20px;
            border-radius: 8px;
            transition: var(--transition);
        }

        .btn-update {
            background-color: var(--neon-green);
            border: none;
            color: var(--dark-bg);
            box-shadow: var(--neon-green-shadow);
        }

        .btn-update:hover {
            background-color: #2ec910;
            transform: translateY(-2px);
            box-shadow: 0 0 8px #39FF14, 0 0 16px #39FF14;
        }

        .btn-approve {
            background-color: var(--success-color);
            border: none;
        }
        
        .btn-approve:hover {
            background-color: #1e7e34;
        }

        .btn-reverse {
            background-color: var(--warning-color);
            border: none;
        }

        .btn-reverse:hover {
            background-color: #d39e00;
        }

        .btn-cancel {
            background-color: var(--danger-color);
            border: none;
        }

        .btn-cancel:hover {
            background-color: #bd2130;
        }

        .btn:disabled {
            opacity: 0.65;
            cursor: not-allowed;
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
        .alert-info {
            background-color: rgba(52, 152, 219, 0.2);
            border-color: var(--info-color);
            color: var(--info-color);
        }

        .text-muted-custom {
            color: #7f8c8d !important;
            font-size: 0.85rem;
        }

        /* Media Queries */
        @media (min-width: 768px) {
            .sidebar {
                width: 250px;
                left: 0;
            }
            
            .content {
                margin-left: 250px;
                padding: 30px;
            }
            
            .toggle-btn {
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
            <h1>Editar Transação</h1>
        </div>

        <?php if (!empty($message_type) && !empty($message_content)): ?>
            <div class="alert alert-<?php echo $message_type; ?> alert-dismissible fade show" role="alert">
                <?php echo htmlspecialchars($message_content); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>

        <div class="edit-form">
            <form method="POST">
                <div class="mb-3">
                    <label for="status" class="form-label">Status</label>
                    <select name="status" id="status" class="form-select" required>
                        <option value="PENDING" <?php echo $transaction['status'] === 'PENDING' ? 'selected' : ''; ?>>PENDING</option>
                        <option value="PAID" <?php echo $transaction['status'] === 'PAID' ? 'selected' : ''; ?>>PAID</option>
                        <option value="REVERSED" <?php echo $transaction['status'] === 'REVERSED' ? 'selected' : ''; ?>>REVERSED</option>
                        <option value="CANCELLED" <?php echo $transaction['status'] === 'CANCELLED' ? 'selected' : ''; ?>>CANCELLED</option>
                    </select>
                </div>
                <div class="mb-3">
                    <label for="descricao" class="form-label">Descrição</label>
                    <input type="text" name="descricao" id="descricao" class="form-control" value="<?php echo htmlspecialchars($transaction['descricao']); ?>">
                </div>
                <div class="mb-3">
                    <label for="nome" class="form-label">Nome</label>
                    <input type="text" name="nome" id="nome" class="form-control" value="<?php echo htmlspecialchars($transaction['nome']); ?>" required>
                </div>
                <div class="mb-3">
                    <label for="tax" class="form-label">Taxa</label>
                    <input type="number" step="0.01" name="tax" id="tax" class="form-control" value="<?php echo htmlspecialchars($transaction['tax']); ?>" required>
                </div>
                <div class="mb-3">
                    <label for="amount" class="form-label">Valor</label>
                    <input type="number" step="0.01" name="amount" id="amount" class="form-control" value="<?php echo htmlspecialchars($transaction['amount']); ?>" required>
                </div>
                <div class="mb-3">
                    <label for="external_id" class="form-label">External ID</label>
                    <input type="text" name="external_id" id="external_id" class="form-control" value="<?php echo htmlspecialchars($transaction['external_id']); ?>" required>
                </div>
                <div class="d-grid gap-2">
                    <button type="submit" name="update" class="btn btn-update">
                        <i class="fas fa-save"></i> Salvar Alterações
                    </button>
                </div>
            </form>

            <p class="mt-3 text-muted-custom">Atenção: Ações abaixo atualizam o status e o saldo do usuário, mas não enviam webhooks.</p>

            <div class="mt-3 d-flex flex-wrap gap-2">
                <form method="POST" class="d-inline-block">
                    <button type="submit" name="approve" class="btn btn-approve" <?php echo $transaction['status'] === 'PAID' ? 'disabled' : ''; ?>>
                        <i class="fas fa-check-circle"></i> Aprovar
                    </button>
                </form>

                <form method="POST" class="d-inline-block">
                    <button type="submit" name="reverse" class="btn btn-reverse" <?php echo $transaction['status'] !== 'PAID' ? 'disabled' : ''; ?>>
                        <i class="fas fa-undo-alt"></i> Estornar
                    </button>
                </form>

                <form method="POST" class="d-inline-block">
                    <button type="submit" name="cancel" class="btn btn-cancel" <?php echo $transaction['status'] === 'CANCELLED' ? 'disabled' : ''; ?>>
                        <i class="fas fa-times-circle"></i> Cancelar
                    </button>
                </form>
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
    </script>
</body>
</html>