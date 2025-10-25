<?php
session_start();

// Inicia o buffer de saída para evitar problemas de header
ob_start();

// === VERIFICAÇÕES DE SEGURANÇA BÁSICAS ===
// Se não houver user_id na sessão, redireciona para login
if (!isset($_SESSION['user_id'])) {
    header('Location: ../login');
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

    $dsn = "mysql:host=$dbHost;dbname=$dbName;charset=utf8";
    $pdo = new PDO($dsn, $dbUser, $dbPass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    die("Erro ao conectar ao banco de dados: " . $e->getMessage());
}

// === CONFIGURAÇÃO DE FUSO HORÁRIO ===
// Define fuso horário para Brasília
date_default_timezone_set('America/Sao_Paulo');

// === VERIFICAÇÃO DE PRIVILÉGIOS DE ADMINISTRADOR ===
// Busca dados do usuário para verificar se tem role ADMIN
$user_id = $_SESSION['user_id'];
$query = "SELECT id, username, email, role FROM users WHERE id = :user_id";
$stmt = $pdo->prepare($query);
$stmt->execute([':user_id' => $user_id]);
$currentUser = $stmt->fetch(PDO::FETCH_ASSOC);

// Se o usuário não existe ou não é ADMIN, redireciona para login
if (!$currentUser || $currentUser['role'] !== 'ADMIN') {
    header('Location: ../login');
    exit;
}

// === VERIFICAÇÃO DE AUTENTICAÇÃO 2FA ===
// Redireciona para 2FA se admin não tiver verificado na sessão atual
$_SESSION['redirect_after_2fa'] = $_SERVER['REQUEST_URI'];
if (!isset($_SESSION['2fa_verified']) || $_SESSION['2fa_verified'] !== true) {
    header('Location: 2fa_verification.php');
    exit;
}

// === CONTAGEM DE DOCUMENTOS PENDENTES PARA MENU ===
// Obtém contagem para exibir badge no menu lateral
$totalPendingDocs = $pdo->query("SELECT COUNT(*) FROM users_documents WHERE approved = 0")->fetchColumn();

// === FUNÇÃO DE ENVIO DE EMAIL COM TEMPLATE ===
// Função responsável por enviar emails com template HTML personalizado
function sendEmail($recipientEmail, $subject, $message, $fromName, $fromEmail) {
    
    // Configurações visuais do template de email
    $primaryColor = '#39FF14'; // Cor neon verde
    $secondaryColor = '#121212'; // Cor de fundo escura
    $companyName = 'Silver Pay';
    $appUrl = getenv('APP_URL') ?? '#';

    // === TEMPLATE HTML RESPONSIVO DO E-MAIL ===
    $emailTemplate = <<<EOT
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{$subject}</title>
    <style>
        body { font-family: 'Poppins', sans-serif; background-color: #1a1a1a; margin: 0; padding: 0; }
        .email-container { max-width: 600px; margin: 20px auto; background-color: #1e1e1e; border-radius: 8px; box-shadow: 0 0 10px rgba(57, 255, 20, 0.5); overflow: hidden; }
        .header { background-color: #121212; color: {$primaryColor}; padding: 25px 20px; text-align: center; border-bottom: 2px solid {$primaryColor}; }
        .header h1 { margin: 0; font-size: 24px; text-shadow: 0 0 5px rgba(57, 255, 20, 0.5); }
        .content { padding: 30px 20px; line-height: 1.6; color: #e0e0e0; }
        .content p { margin: 0 0 15px 0; }
        .footer { text-align: center; padding: 20px; font-size: 12px; color: #777777; border-top: 1px solid #333333; }
    </style>
</head>
<body>
    <div class="email-container">
        <div class="header">
            <h1>{$companyName}</h1>
        </div>
        <div class="content">
            <p>Olá,</p>
            <p>{$message}</p>
            <p style="margin-top: 20px;">Atenciosamente,<br>A equipe da {$companyName}</p>
        </div>
        <div class="footer">
            &copy; {$companyName} - Todos os direitos reservados.
        </div>
    </div>
</body>
</html>
EOT;

    // === CONFIGURAÇÃO DOS HEADERS DO EMAIL ===
    $headers = "MIME-Version: 1.0" . "\r\n";
    $headers .= "Content-type:text/html;charset=UTF-8" . "\r\n";
    $headers .= "From: " . $fromName . " <" . $fromEmail . ">" . "\r\n";
    $headers .= "Reply-To: " . $fromEmail . "\r\n";
    $headers .= "X-Mailer: PHP/" . phpversion();

    // Retorna resultado do envio do email
    return mail($recipientEmail, $subject, $emailTemplate, $headers);
}

// === INICIALIZAÇÃO DE VARIÁVEIS ===
// Variáveis de controle para formulário e mensagens
$message = '';
$subject = '';
$recipient = '';
$success = '';
$error = '';
$allUsers = [];
$sentEmails = [];

// === CARREGAMENTO DE USUÁRIOS ===
// Busca todos os usuários do sistema para o select de destinatários
try {
    $stmtUsers = $pdo->query("SELECT id, username, email FROM users ORDER BY username ASC");
    $allUsers = $stmtUsers->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $error = "Erro ao carregar usuários: " . $e->getMessage();
}

// === PROCESSAMENTO DE AÇÕES VIA GET (REENVIAR E EXCLUIR) ===
// Lógica para reenviar ou excluir emails do histórico
if (isset($_GET['action'])) {
    if ($_GET['action'] === 'resend' && isset($_GET['id'])) {
        // === AÇÃO: REENVIAR EMAIL ===
        $emailId = (int)$_GET['id'];
        $stmt = $pdo->prepare("SELECT * FROM sent_emails WHERE id = :id");
        $stmt->execute([':id' => $emailId]);
        $emailData = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($emailData) {
            $fromName = $_ENV['MAIL_FROM_NAME'] ?? 'Silver Pay';
            $fromEmail = $_ENV['MAIL_FROM_ADDRESS'] ?? 'no-reply@silverpay.io';
            if (sendEmail($emailData['recipient_email'], $emailData['subject'], $emailData['message'], $fromName, $fromEmail)) {
                $success = "E-mail reenviado com sucesso para " . $emailData['recipient_email'] . "!";
            } else {
                $error = "Falha ao reenviar o e-mail. Verifique as configurações do servidor.";
            }
        } else {
            $error = "E-mail não encontrado para reenviar.";
        }
    } elseif ($_GET['action'] === 'delete' && isset($_GET['id'])) {
        // === AÇÃO: EXCLUIR EMAIL DO HISTÓRICO ===
        $emailId = (int)$_GET['id'];
        try {
            $stmt = $pdo->prepare("DELETE FROM sent_emails WHERE id = :id");
            $stmt->execute([':id' => $emailId]);
            if ($stmt->rowCount() > 0) {
                $success = "E-mail excluído com sucesso!";
            } else {
                $error = "E-mail não encontrado para exclusão.";
            }
        } catch (PDOException $e) {
            $error = "Erro ao excluir e-mail: " . $e->getMessage();
        }
    }
}

// === PROCESSAMENTO DO FORMULÁRIO DE ENVIO (POST) ===
// Lógica principal para envio de novos emails
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Captura e sanitiza dados do formulário
    $recipient = $_POST['recipient'] ?? '';
    $subject = trim($_POST['subject'] ?? 'Notificação Importante');
    $message = nl2br(htmlspecialchars(trim($_POST['message'] ?? '')));
    
    // === VALIDAÇÃO DOS DADOS DO FORMULÁRIO ===
    if (empty($message) || empty($subject)) {
        $error = "O assunto e a mensagem do e-mail não podem estar vazios.";
    } elseif (empty($recipient)) {
        $error = "Por favor, selecione um destinatário.";
    } else {
        // === CONFIGURAÇÃO DE REMETENTE ===
        $fromName = $_ENV['MAIL_FROM_NAME'] ?? 'Silver Pay';
        $fromEmail = $_ENV['MAIL_FROM_ADDRESS'] ?? 'no-reply@silverpay.io';
        
        // === PROCESSAMENTO DE DESTINATÁRIOS ===
        $recipientsToSend = [];
        $recipientId = ($recipient === 'all') ? null : (int)$recipient;
        $totalRecipients = count($allUsers);

        // Determina lista de destinatários baseado na seleção
        if ($recipient === 'all') {
            $recipientsToSend = $allUsers;
        } else {
            $foundUser = array_filter($allUsers, function($user) use ($recipient) {
                return $user['id'] == $recipient;
            });
            if (!empty($foundUser)) {
                $recipientsToSend = array_values($foundUser);
            }
        }
        
        // === VALIDAÇÃO DE DESTINATÁRIOS ===
        if (empty($recipientsToSend)) {
            $error = "Nenhum destinatário válido encontrado.";
        } else {
            // === PROCESSO DE ENVIO EM LOTE ===
            $sentCount = 0;
            $failedEmails = [];
            
            // Loop para enviar email para cada destinatário
            foreach ($recipientsToSend as $user) {
                if (sendEmail($user['email'], $subject, $message, $fromName, $fromEmail)) {
                    $sentCount++;
                    
                    // === REGISTRO NO HISTÓRICO ===
                    // Salva cada email enviado no banco para histórico
                    $stmtInsert = $pdo->prepare("INSERT INTO sent_emails (recipient_id, recipient_email, subject, message, sent_at) VALUES (:recipient_id, :recipient_email, :subject, :message, NOW())");
                    $stmtInsert->execute([
                        ':recipient_id' => $user['id'],
                        ':recipient_email' => $user['email'],
                        ':subject' => $subject,
                        ':message' => $message
                    ]);
                } else {
                    $failedEmails[] = $user['email'];
                }
            }

            // === MONTAGEM DE MENSAGENS DE FEEDBACK ===
            if ($recipient === 'all') {
                $success = "E-mails enviados com sucesso para $sentCount de " . $totalRecipients . " destinatários.";
            } else {
                $success = "E-mail enviado com sucesso para " . $recipientsToSend[0]['username'] . ".";
            }
            
            // Adiciona informação sobre falhas se houver
            if (!empty($failedEmails)) {
                $error = "Falha ao enviar e-mails para: " . implode(', ', $failedEmails) . ". Verifique as configurações do servidor.";
            }
        }
    }
}

// === CARREGAMENTO DO HISTÓRICO DE EMAILS ===
// Busca todos os emails enviados para exibir na tabela
try {
    $stmtEmails = $pdo->prepare("
        SELECT se.*, u.username 
        FROM sent_emails se
        LEFT JOIN users u ON se.recipient_id = u.id
        ORDER BY se.sent_at DESC
    ");
    $stmtEmails->execute();
    $sentEmails = $stmtEmails->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $error = "Erro ao carregar e-mails enviados: " . $e->getMessage();
}

ob_end_flush();
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Admin - Enviar E-mails</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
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
            --warning-color: #ffa726;     /* Laranja mais claro */
            --info-color: #42a5f5;        /* Azul mais claro */
            --success-color: #66bb6a;     /* Verde mais claro */
            --primary-color: #29b6f6;     /* Azul primário mais claro */
            --secondary-color: #90a4ae;   /* Cinza mais claro */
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
            color: var(--text-color);
        }
        
        /* === CARDS PRINCIPAIS === */
        .card {
            background-color: var(--card-bg);
            color: var(--text-color);
            border-radius: 10px;
            border: 1px solid rgba(255,255,255,0.1);
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.3);
        }

        .card-title {
            color: var(--neon-green);
            text-shadow: 0 0 3px rgba(57, 255, 20, 0.5);
            font-weight: 600;
            margin-bottom: 20px;
        }

        /* === ESTILOS DE FORMULÁRIO === */
        .form-label {
            color: var(--text-color);
            font-weight: 500;
            margin-bottom: 8px;
        }

        .form-control, .form-select, .form-check-input {
            background-color: #2a2a2a;
            color: var(--text-color);
            border: 1px solid rgba(57, 255, 20, 0.5);
            border-radius: 8px;
            padding: 10px;
            transition: var(--transition);
        }

        .form-control:focus, .form-select:focus, .form-check-input:focus {
            border-color: var(--neon-green);
            box-shadow: 0 0 0 0.25rem rgba(57, 255, 20, 0.25);
            background-color: #2a2a2a;
            color: var(--text-color);
        }

        .form-control::placeholder {
            color: var(--text-muted-light);
            opacity: 0.8;
        }
        
        .form-select {
            background-image: url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 16 16'%3e%3cpath fill='none' stroke='%2339FF14' stroke-linecap='round' stroke-linejoin='round' stroke-width='2' d='m2 5 6 6 6-6'/%3e%3c/svg%3e");
            background-repeat: no-repeat;
            background-position: right 0.75rem center;
            background-size: 16px 12px;
        }

        /* === TEXTOS DE AJUDA DOS FORMULÁRIOS === */
        .form-text {
            color: var(--text-muted-light) !important;
            font-size: 0.8rem;
            font-weight: 400;
        }

        .form-text small {
            color: var(--text-muted-light) !important;
        }

        /* === ALERTAS DE SISTEMA === */
        .alert-success {
            background-color: rgba(102, 187, 106, 0.2);
            border-color: var(--success-color);
            color: var(--success-color);
            border-radius: 8px;
        }
        
        .alert-danger {
            background-color: rgba(255, 107, 107, 0.2);
            border-color: var(--danger-color);
            color: var(--danger-color);
            border-radius: 8px;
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
            font-weight: 500;
        }
        .btn-info:hover {
            background-color: #1976d2;
            border-color: #1976d2;
        }

        .btn-danger {
            background-color: var(--danger-color);
            border-color: var(--danger-color);
            color: white;
            font-weight: 500;
        }
        .btn-danger:hover {
            background-color: #f44336;
            border-color: #f44336;
        }

        /* === ESTILOS DE TABELA === */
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
            margin-bottom: 0;
        }
        
        .table-striped > tbody > tr:nth-of-type(odd) > * {
            background-color: #1a1a1a;
        }

        .table th {
            color: var(--neon-green);
            border-bottom-color: var(--neon-green);
            font-weight: 600;
            padding: 12px 10px;
        }

        .table td {
            color: var(--text-color);
            padding: 12px 10px;
            vertical-align: middle;
        }

        .table-hover tbody tr:hover {
            background-color: #282828;
        }
        
        /* === OVERRIDE BOOTSTRAP TEXT-MUTED === */
        /* Força cor clara para todos os elementos com text-muted */
        .text-muted {
            color: var(--text-muted-light) !important;
            font-weight: 400;
        }

        /* === ESTADOS ESPECIAIS === */
        .text-center.text-muted {
            color: var(--text-muted-light) !important;
            font-style: italic;
            padding: 30px;
        }

        /* === BOTÕES DE AÇÃO NA TABELA === */
        .btn-sm {
            padding: 0.25rem 0.5rem;
            font-size: 0.75rem;
            border-radius: 4px;
        }

        /* === RESPONSIVIDADE - MEDIA QUERIES === */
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
            .header {
                padding: 20px;
            }
            .header h1 {
                font-size: 1.8rem;
            }
            .header p {
                font-size: 0.9rem;
            }
            .card-body {
                padding: 2rem;
            }
        }

        /* === TEXTAREA ESPECÍFICO === */
        textarea.form-control {
            resize: vertical;
            min-height: 120px;
        }

        /* === MELHORIAS DE ACESSIBILIDADE === */
        .btn:focus {
            outline: 2px solid var(--neon-green);
            outline-offset: 2px;
        }

        .form-control:focus, .form-select:focus {
            outline: none;
        }
    </style>
</head>

<body>
    <!-- === BOTÃO DE TOGGLE DA SIDEBAR (MOBILE) === -->
    <button class="btn btn-primary toggle-btn" id="toggleSidebar">
        <i class="fas fa-bars"></i>
    </button>

    <div class="sidebar-backdrop" id="sidebarBackdrop"></div>
    
    <!-- === SIDEBAR DE NAVEGAÇÃO === -->
<div class="sidebar" id="sidebar">
    <h4 class="text-center mb-4">Painel Administrativo</h4>
    <a href="user_list.php"><i class="fas fa-users"></i> Usuários</a>
    <a href="transaction_list.php"><i class="fas fa-exchange-alt"></i> Transações</a>
    <a href="products_admin.php"><i class="fas fa-box"></i> Produtos</a>
    <a href="documents_list.php"><i class="fas fa-file-alt"></i> Documentos <?php if (isset($totalPendingDocs) && $totalPendingDocs > 0): ?> <span class="badge bg-warning text-dark"><?php echo $totalPendingDocs; ?></span> <?php endif; ?></a>
    <a href="approved_documents.php"><i class="fas fa-check-double"></i> Documentos Aprovados</a>
    <a href="kyc.php"><i class="fas fa-id-card"></i> Sistema KYC</a>
    <a href="config_edit.php"><i class="fas fa-cogs"></i> Configurações</a>
    <a href="Webhooks.php"><i class="fas fa-link"></i> Webhooks</a>
    <a href="send_notification_admin.php"><i class="fas fa-bell"></i> Enviar Notificações</a>
    <a href="send_email_admin.php" class="active"><i class="fas fa-envelope"></i> Enviar E-mails</a>
    <a href="user_taxa.php"><i class="fas fa-percent"></i> Taxas de Usuários</a>
    <a href="env_settings.php"><i class="fas fa-file-invoice"></i> Configurações de Ambiente</a>
    <a href="../" class="text-danger"><i class="fas fa-sign-out-alt"></i> Voltar</a>
</div>
    <!-- === CONTEÚDO PRINCIPAL === -->
    <div class="content" id="content">
        <!-- === CABEÇALHO DA PÁGINA === -->
        <div class="header">
            <h1>Enviar E-mails</h1>
            <p>Envie e-mails para usuários específicos ou para todos os usuários do sistema.</p>
        </div>

        <!-- === EXIBIÇÃO DE MENSAGENS DE FEEDBACK === -->
        <?php if (!empty($success)): ?>
            <div class="alert alert-success alert-dismissible fade show" role="alert">
                <i class="fas fa-check-circle me-2"></i><?php echo $success; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>

        <?php if (!empty($error)): ?>
            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                <i class="fas fa-exclamation-triangle me-2"></i><?php echo $error; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>

        <!-- === FORMULÁRIO PRINCIPAL DE ENVIO DE EMAIL === -->
        <div class="card shadow-sm mb-4">
            <div class="card-body">
                <h5 class="card-title mb-4"><i class="fas fa-paper-plane me-2"></i>Nova Mensagem de E-mail</h5>
                <form action="" method="POST">
                    <!-- === CAMPO DE PESQUISA DE USUÁRIO === -->
                    <div class="mb-3">
                        <label for="searchRecipient" class="form-label">Pesquisar Usuário:</label>
                        <input type="text" class="form-control" id="searchRecipient" placeholder="Digite o nome de usuário ou ID para pesquisar...">
                        <small class="form-text">Use este campo para filtrar usuários na lista abaixo.</small>
                    </div>

                    <!-- === SELEÇÃO DE DESTINATÁRIO === -->
                    <div class="mb-3">
                        <label for="recipient" class="form-label">Destinatário:</label>
                        <select class="form-select" id="recipient" name="recipient" required>
                            <option value="">Selecione um destinatário</option>
                            <option value="all">🌐 Todos os Usuários</option>
                            <?php foreach ($allUsers as $user) : ?>
                                <option value="<?php echo $user['id']; ?>">
                                    👤 <?php echo htmlspecialchars($user['username']); ?> (ID: <?php echo $user['id']; ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <small class="form-text">Escolha um usuário específico ou envie para todos.</small>
                    </div>
                    
                    <!-- === CAMPO DE ASSUNTO === -->
                    <div class="mb-3">
                        <label for="subject" class="form-label">Assunto:</label>
                        <input type="text" class="form-control" id="subject" name="subject" required placeholder="Digite o assunto do e-mail">
                        <small class="form-text">Assunto que aparecerá na caixa de entrada do destinatário.</small>
                    </div>
                    
                    <!-- === CAMPO DE MENSAGEM === -->
                    <div class="mb-3">
                        <label for="message" class="form-label">Mensagem:</label>
                        <textarea class="form-control" id="message" name="message" rows="5" required placeholder="Digite sua mensagem aqui..."></textarea>
                        <small class="form-text">Conteúdo da mensagem que será enviada. HTML não é suportado.</small>
                    </div>
                    
                    <!-- === BOTÃO DE ENVIO === -->
                    <button type="submit" name="form_action" value="send" class="btn btn-primary w-100">
                        <i class="fas fa-paper-plane me-2"></i> Enviar E-mail
                    </button>
                </form>
            </div>
        </div>
        
        <!-- === HISTÓRICO DE E-MAILS ENVIADOS === -->
        <div class="card shadow-sm mt-5">
            <div class="card-body">
                <h5 class="card-title mb-4"><i class="fas fa-history me-2"></i>Histórico de E-mails Enviados</h5>
                <div class="table-responsive">
                    <table class="table table-hover table-striped">
                        <thead>
                            <tr>
                                <th><i class="fas fa-user me-1"></i>Destinatário</th>
                                <th><i class="fas fa-tag me-1"></i>Assunto</th>
                                <th><i class="fas fa-comment me-1"></i>Mensagem</th>
                                <th><i class="fas fa-clock me-1"></i>Enviado em</th>
                                <th><i class="fas fa-cogs me-1"></i>Ações</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($sentEmails)): ?>
                                <tr>
                                    <td colspan="5" class="text-center text-muted">
                                        <i class="fas fa-inbox fa-2x mb-2"></i><br>
                                        Nenhum e-mail enviado ainda.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($sentEmails as $email): ?>
                                <tr>
                                    <td>
                                        <strong><?php echo htmlspecialchars($email['username'] ?? 'Todos os Usuários'); ?></strong><br>
                                        <small class="text-muted"><?php echo htmlspecialchars($email['recipient_email']); ?></small>
                                    </td>
                                    <td><?php echo htmlspecialchars($email['subject']); ?></td>
                                    <td><?php echo htmlspecialchars(mb_strimwidth(strip_tags($email['message']), 0, 50, "...")); ?></td>
                                    <td><?php echo date('d/m/Y H:i', strtotime($email['sent_at'])); ?></td>
                                    <td>
                                        <a href="?action=resend&id=<?php echo $email['id']; ?>" 
                                           class="btn btn-sm btn-info me-1" 
                                           title="Reenviar E-mail" 
                                           onclick="return confirm('Tem certeza que deseja reenviar este e-mail?');">
                                            <i class="fas fa-redo-alt"></i>
                                        </a>
                                        <a href="?action=delete&id=<?php echo $email['id']; ?>" 
                                           class="btn btn-sm btn-danger" 
                                           title="Excluir do Histórico" 
                                           onclick="return confirm('Tem certeza que deseja apagar este e-mail do histórico? Esta ação é irreversível.');">
                                            <i class="fas fa-trash-alt"></i>
                                        </a>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- === SCRIPTS JAVASCRIPT === -->
    <script src="https://cdn.jsdelivr.net/npm/@popperjs/core@2.11.7/dist/umd/popper.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.min.js"></script>
    <script>
        // === CONTROLES DE SIDEBAR RESPONSIVA ===
        const toggleSidebarBtn = document.getElementById('toggleSidebar');
        const sidebar = document.getElementById('sidebar');
        const content = document.getElementById('content');
        const sidebarBackdrop = document.getElementById('sidebarBackdrop');

        // Toggle da sidebar em dispositivos móveis
        toggleSidebarBtn.addEventListener('click', () => {
            sidebar.classList.toggle('active');
            content.classList.toggle('active');
            sidebarBackdrop.classList.toggle('active');
        });

        // Fecha sidebar ao clicar no backdrop
        sidebarBackdrop.addEventListener('click', () => {
            sidebar.classList.remove('active');
            content.classList.remove('active');
            sidebarBackdrop.classList.remove('active');
        });
        
        // Fecha sidebar ao clicar em links (apenas em mobile)
        document.querySelectorAll('.sidebar a').forEach(link => {
            link.addEventListener('click', function() {
                if (window.innerWidth <= 767) {
                    document.getElementById('sidebar').classList.remove('active');
                    document.getElementById('sidebarBackdrop').classList.remove('active');
                }
            });
        });

        // === FUNCIONALIDADE DE PESQUISA DE USUÁRIOS ===
        const searchInput = document.getElementById('searchRecipient');
        const recipientSelect = document.getElementById('recipient');
        const allRecipientOptions = Array.from(recipientSelect.options);

        // Filtra usuários conforme digitação
        searchInput.addEventListener('keyup', function() {
            const searchTerm = this.value.toLowerCase();

            // Limpa o select e readiciona opções padrão
            recipientSelect.innerHTML = '';
            recipientSelect.appendChild(allRecipientOptions[0]); // "Selecione um destinatário"
            recipientSelect.appendChild(allRecipientOptions[1]); // "Todos os Usuários"

            // Filtra e adiciona usuários que correspondem à pesquisa
            allRecipientOptions.forEach((option, index) => {
                if (index > 1) { // Pula as duas primeiras opções padrão
                    const optionText = option.textContent.toLowerCase();
                    if (optionText.includes(searchTerm)) {
                        recipientSelect.appendChild(option);
                    }
                }
            });

            // Mantém seleção atual se ainda existir após filtro
            const currentSelectedValue = recipientSelect.value;
            let foundSelected = false;
            for(let i = 0; i < recipientSelect.options.length; i++) {
                if (recipientSelect.options[i].value === currentSelectedValue) {
                    foundSelected = true;
                    break;
                }
            }
            if (!foundSelected) {
                recipientSelect.selectedIndex = 0;
            }
        });
    </script>
</body>
</html>