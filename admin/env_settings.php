<?php
session_start();

// Inicia o buffer de saída para evitar problemas de header
ob_start();

// Redireciona se o usuário não estiver logado
if (!isset($_SESSION['user_id'])) {
    header('Location: ../login');
    exit;
}

// Carrega as variáveis de ambiente
use Dotenv\Dotenv;
require __DIR__ . '/../vendor/autoload.php';
$dotenv = Dotenv::createImmutable(__DIR__ . '/../');
$dotenv->load();

// Conexão com o banco de dados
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
    die("Erro ao conectar ao banco de dados: " . $e->getMessage());
}

// Verifica se o usuário logado é ADMIN
$user_id_logged_in = $_SESSION['user_id'];
$query_check_admin = "SELECT role FROM users WHERE id = :user_id";
$stmt_check_admin = $pdo->prepare($query_check_admin);
$stmt_check_admin->execute([':user_id' => $user_id_logged_in]);
$logged_in_user_role = $stmt_check_admin->fetchColumn();

if ($logged_in_user_role !== 'ADMIN') {
    header('Location: ../login');
    exit;
}

// --- Lógica de Verificação 2FA ---
$_SESSION['redirect_after_2fa'] = $_SERVER['REQUEST_URI'];
if (!isset($_SESSION['2fa_verified']) || $_SESSION['2fa_verified'] !== true) {
    header('Location: 2fa_verification.php');
    exit;
}
// --- Fim da Lógica de Verificação 2FA ---

// Lógica para obter a contagem de documentos pendentes para o menu lateral
$totalPendingDocuments = 0;
try {
    $queryTotalPendingDocuments = "SELECT COUNT(*) FROM users_documents WHERE approved = 0";
    $stmtTotalPendingDocuments = $pdo->prepare($queryTotalPendingDocuments);
    $stmtTotalPendingDocuments->execute();
    $totalPendingDocuments = $stmtTotalPendingDocuments->fetchColumn();
} catch (PDOException $e) {
    error_log("Erro ao contar documentos pendentes: " . $e->getMessage());
}


$envFilePath = __DIR__ . '/../.env';
$message = '';
$message_type = '';

// Função para atualizar uma variável no arquivo .env
function updateEnvVariable($filePath, $key, $newValue) {
    $content = file_get_contents($filePath);
    $lines = explode("\n", $content);
    $newContent = [];
    $found = false;

    foreach ($lines as $line) {
        if (strpos(trim($line), $key . '=') === 0) {
            $newContent[] = $key . '="' . $newValue . '"';
            $found = true;
        } else {
            $newContent[] = $line;
        }
    }

    if (!$found) {
        $newContent[] = "\n" . $key . '="' . $newValue . '"';
    }

    if (file_put_contents($filePath, implode("\n", $newContent)) !== false) {
        return true;
    } else {
        return false;
    }
}

// Processa o formulário quando enviado
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_env') {
    
    $updated_count = 0;
    $error_occurred = false;

    // Campos que podem ser atualizados
    $updatable_fields = [
        'GATEWAY_ATIVO',
        'BSPAY_URL',
        'BSPAY_CLIENT_ID',
        'BSPAY_CLIENT_SECRET'
    ];

    // Atualiza o gateway ativo no .env para BSPAY
    if (updateEnvVariable($envFilePath, 'GATEWAY_ATIVO', 'BSPAY')) {
        $_ENV['GATEWAY_ATIVO'] = 'BSPAY';
        $updated_count++;
    } else {
        $message = "Erro: Não foi possível atualizar o GATEWAY_ATIVO no arquivo .env. Verifique as permissões.";
        $message_type = 'danger';
        $error_occurred = true;
    }

    if (!$error_occurred) {
        // Atualiza os outros campos
        foreach ($updatable_fields as $field) {
            if ($field === 'GATEWAY_ATIVO') continue; // Já foi atualizado
            
            if (isset($_POST[$field])) {
                $newValue = trim($_POST[$field]);
                
                if (isset($_ENV[$field]) && $_ENV[$field] === $newValue) {
                    continue;
                }
    
                if (updateEnvVariable($envFilePath, $field, $newValue)) {
                    $_ENV[$field] = $newValue;
                    $updated_count++;
                } else {
                    $message = "Erro: Não foi possível escrever no arquivo .env. Verifique as permissões.";
                    $message_type = 'danger';
                    $error_occurred = true;
                    break;
                }
            }
        }
    }

    // Se a alteração no .env foi bem-sucedida, atualiza o banco de dados
    if (!$error_occurred) {
        try {
            $updateSql = "UPDATE users SET gateway = :new_gateway";
            $updateStmt = $pdo->prepare($updateSql);
            $updateStmt->bindValue(':new_gateway', 'BSPAY');
            $updateStmt->execute();
            $dbMessage = "<br>Gateway de pagamento dos usuários alterado para BSPAY no banco de dados.";
            if ($updated_count > 0) {
                $message = "Configurações do .env atualizadas com sucesso!" . $dbMessage;
                $message_type = 'success';
            } else {
                $message = "Nenhuma alteração detectada nas configurações. " . $dbMessage;
                $message_type = 'info';
            }
        } catch (PDOException $e) {
            $message_type = 'warning';
            $message .= "<br>Aviso: Ocorreu um erro ao tentar atualizar o banco de dados: " . $e->getMessage();
        }
    }
    
    $_SESSION['message'] = $message;
    $_SESSION['message_type'] = $message_type;
    header('Location: ' . $_SERVER['REQUEST_URI']);
    exit;
}

// Verifica se há mensagens de sessão para exibir
if (isset($_SESSION['message']) && isset($_SESSION['message_type'])) {
    $message = $_SESSION['message'];
    $message_type = $_SESSION['message_type'];
    unset($_SESSION['message']);
    unset($_SESSION['message_type']);
}

// Recarrega as variáveis do .env na memória para exibir os valores mais recentes
$dotenv->load();

ob_end_flush();
?>

<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Gerenciar Credenciais .env</title>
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
            --primary-color: #3498db;
            --secondary-color: #6c757d;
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
            color: var(--dark-bg);
            font-size: 0.7rem;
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

        /* Form Styles */
        .edit-form {
            background-color: var(--card-bg);
            border-radius: 10px;
            padding: 20px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.3);
        }
        
        .edit-form h5 {
            color: var(--neon-green);
            text-shadow: 0 0 3px rgba(57, 255, 20, 0.5);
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
        }

        .form-control:focus {
            border-color: var(--neon-green);
            box-shadow: 0 0 0 0.2rem rgba(57, 255, 20, 0.25);
            background-color: #2a2a2a;
            color: var(--text-color);
        }
        
        .form-control::placeholder {
            color: #a0a0a0;
            opacity: 0.8;
        }
        
        /* A cor do texto de ajuda agora é amarela */
        .form-text {
            color: #ffda6a !important; 
            font-size: 0.8rem;
        }

        /* Button Styles */
        .btn-save {
            background-color: var(--neon-green);
            border: none;
            color: var(--dark-bg);
            font-weight: 600;
            padding: 12px 25px;
            border-radius: 8px;
            transition: var(--transition);
            width: 100%;
            box-shadow: var(--neon-green-shadow);
        }

        .btn-save:hover {
            background-color: #2ec910;
            transform: translateY(-2px);
            box-shadow: 0 0 8px #39FF14, 0 0 16px #39FF14;
        }
        
        .btn-secondary {
            background-color: #2a2a2a;
            border-color: #444;
            color: var(--text-color);
        }
        .btn-secondary:hover {
            background-color: #444;
            border-color: #555;
        }
        
        /* Alert Styles */
        .alert-success {
            background-color: rgba(46, 204, 113, 0.2);
            border-color: var(--neon-green);
            color: var(--neon-green);
        }
        .alert-danger {
            background-color: rgba(231, 76, 60, 0.2);
            border-color: var(--danger-color);
            color: var(--danger-color);
        }
        .alert-info {
            background-color: rgba(52, 152, 219, 0.2);
            border-color: var(--info-color);
            color: var(--info-color);
        }
        .alert-warning {
            background-color: rgba(243, 156, 18, 0.2);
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
            background-color: #e67e22;
        }


        /* Responsive Adjustments */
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

    <div class="sidebar-backdrop" id="sidebarBackdrop"></div><div class="sidebar" id="sidebar">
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
    <a href="user_taxa.php"><i class="fas fa-percent"></i> Taxas de Usuários</a>
    <a href="env_settings.php" class="active"><i class="fas fa-file-invoice"></i> Configurações de Ambiente</a>
    <a href="../" class="text-danger"><i class="fas fa-sign-out-alt"></i> Voltar</a>
</div>

    <div class="content" id="content">
        <div class="header">
            <h1>Gerenciar Credenciais e Configurações</h1>
            <p>Atualize as variáveis de ambiente do seu aplicativo.</p>
        </div>

        <?php if (isset($message) && $message): ?>
            <div class="alert alert-<?php echo htmlspecialchars($message_type); ?> alert-dismissible fade show">
                <?php echo $message; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>

        <div class="edit-form">
            <form method="POST" id="envUpdateForm">
                <input type="hidden" name="action" value="update_env">
                <input type="hidden" name="GATEWAY_ATIVO" value="BSPAY">

                <div class="mb-4">
                    <h5>Gateway de Pagamento</h5>
                    <div class="alert alert-info">
                        O gateway ativo está configurado como **BSPay**.
                    </div>
                </div>

                <hr>

                <div class="mb-4" id="bspay-settings">
                    <h5>Configurações BSPay</h5>
                    <div class="mb-3">
                        <label for="BSPAY_URL" class="form-label">BSPAY_URL:</label>
                        <input type="text" name="BSPAY_URL" class="form-control" id="BSPAY_URL" value="<?php echo htmlspecialchars($_ENV['BSPAY_URL'] ?? ''); ?>">
                        <small class="form-text text-muted">URL base da API BSPay (ex: https://api.pixupbr.com/v2/).</small>
                    </div>
                    <div class="mb-3">
                        <label for="BSPAY_CLIENT_ID" class="form-label">BSPAY_CLIENT_ID:</label>
                        <input type="text" name="BSPAY_CLIENT_ID" class="form-control" id="BSPAY_CLIENT_ID" value="<?php echo htmlspecialchars($_ENV['BSPAY_CLIENT_ID'] ?? ''); ?>">
                    </div>
                    <div class="mb-3">
                        <label for="BSPAY_CLIENT_SECRET" class="form-label">BSPAY_CLIENT_SECRET:</label>
                        <input type="text" name="BSPAY_CLIENT_SECRET" class="form-control" id="BSPAY_CLIENT_SECRET" value="<?php echo htmlspecialchars($_ENV['BSPAY_CLIENT_SECRET'] ?? ''); ?>">
                    </div>
                </div>
                
                <div class="d-grid gap-2 mt-4">
                    <button type="button" class="btn btn-save" data-bs-toggle="modal" data-bs-target="#confirmSaveModal">
                        <i class="fas fa-save"></i> Salvar Credenciais e Configurações
                    </button>
                </div>
            </form>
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
                    <p>Tem certeza que deseja **salvar** as alterações nas credenciais e configurações?</p>
                    <p class="text-danger">Esta ação pode **afetar o funcionamento do sistema** se os valores forem inseridos incorretamente.</p>
                    <p>Recomendamos que você revise todos os campos cuidadosamente antes de prosseguir.</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="button" class="btn btn-warning" id="submitEnvForm">Confirmar e Salvar</button>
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

        document.getElementById('submitEnvForm').addEventListener('click', function() {
            document.getElementById('envUpdateForm').submit();
        });
    </script>
</body>
</html>