<?php
session_start();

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

} catch (PDOException $e) {
    die("Erro ao conectar ao banco de dados: " . $e->getMessage());
}

// Verificar se o usuário está logado e é admin
if (!isset($_SESSION['user_id']) || !isset($_SESSION['admin_logged_in'])) {
    header('Location: ../login');
    exit;
}

$user_id = $_SESSION['user_id'];
$error = '';

// IMPORTANTE: Se já está verificado e dentro do prazo, redirecionar
if (isset($_SESSION['2fa_verified']) && $_SESSION['2fa_verified'] === true) {
    if (isset($_SESSION['2fa_verified_time'])) {
        $time_since_2fa = time() - $_SESSION['2fa_verified_time'];
        $two_fa_timeout = 3600; // 1 hora
        
        if ($time_since_2fa <= $two_fa_timeout) {
            // 2FA ainda válido, redirecionar
            $redirect = isset($_SESSION['redirect_after_2fa']) ? $_SESSION['redirect_after_2fa'] : 'user_list.php';
            unset($_SESSION['redirect_after_2fa']);
            header("Location: $redirect");
            exit;
        }
    }
}

// Processar o formulário de verificação
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action']) && $_POST['action'] === 'verify_code') {
        $entered_code = isset($_POST['code']) ? trim($_POST['code']) : '';
        
        if (empty($entered_code)) {
            $error = "Por favor, insira o código de verificação.";
        } else {
            // Obtém o código 2FA fixo do usuário do banco de dados
            $query = "SELECT admin_2fa_code FROM users WHERE id = :user_id";
            $stmt = $pdo->prepare($query);
            $stmt->execute([':user_id' => $user_id]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($user && $user['admin_2fa_code'] === $entered_code) {
                // CORREÇÃO: Definir AMBAS as variáveis de sessão
                $_SESSION['2fa_verified'] = true;
                $_SESSION['2fa_verified_time'] = time(); // IMPORTANTE: Definir o timestamp
                
                // Log para debug (opcional)
                error_log("2FA Success - User ID: $user_id, Time: " . $_SESSION['2fa_verified_time']);
                
                $redirect = isset($_SESSION['redirect_after_2fa']) ? $_SESSION['redirect_after_2fa'] : 'user_list.php';
                unset($_SESSION['redirect_after_2fa']);
                header("Location: $redirect");
                exit;
            } else {
                $error = "Código inválido. Por favor, tente novamente.";
                
                // Log para debug (opcional)
                error_log("2FA Failed - User ID: $user_id, Entered: $entered_code");
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Verificação 2FA</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Orbitron:wght@400;500;600;700;800&family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <style>
       /* Paleta de Cores - Tema NEON PURA (Sincronizada para Alto Contraste) */
:root {
    /* --- FUNDO E BASE (Preto Absoluto) --- */
    --dark-bg: #000000; /* Preto Absoluto */
    --card-bg: #0A0A0A; /* Fundo de Cartão/Elemento */
    --border-color-neon: #151515; /* Borda quase preta */
    
    /* --- CORES NEON PRINCIPAIS (Máximo Brilho) --- */
    --primary-neon-purple: #FF10F0; /* Rosa Choque / Magenta (o roxo neon mais vibrante) */
    --secondary-neon-blue: #00FFFF; /* Ciano/Azul Elétrico (Máximo brilho azul) */
    --accent-cyan: #39FF14; /* Verde Elétrico / Toxic Green (Usado como Accent) */
    
    /* --- TEXTO E ESTADOS --- */
    --text-light: #F0F0F0; /* Branco Sujo */
    --text-muted: #555555; /* Cinza escuro */
    --danger-neon: #FF4D4D; /* Vermelho Neon */
    --warning-neon: #FFFF00; /* Amarelo Elétrico / Limão */

    /* --- RGB para Efeitos de Sombra/Brilho (Glow) --- */
    --primary-rgb: 255, 16, 240; /* RGB para o Magenta/Roxo Neon */
    --secondary-rgb: 0, 255, 255; /* RGB para o Azul/Ciano Elétrico */
}

        body {
            background-color: var(--dark-bg) !important;
            font-family: 'Poppins', sans-serif !important;
            color: var(--text-light) !important;
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 100vh;
            margin: 0;
        }

        h1, h2, h3, h4, h5, h6 {
            font-family: 'Orbitron', sans-serif !important;
        }

        .verification-box {
            max-width: 450px;
            width: 100%;
            padding: 40px;
            background: var(--card-bg);
            border: 1px solid var(--border-color-neon);
            border-radius: 12px;
            box-shadow: 0 0 30px rgba(166, 83, 248, 0.1);
            text-align: center;
            transition: all 0.3s ease-in-out;
        }

        .verification-box:hover {
            box-shadow: 0 0 40px rgba(166, 83, 248, 0.2);
            transform: translateY(-5px);
        }

        .verification-box h2 {
            color: var(--primary-neon-purple) !important;
            margin-bottom: 25px;
            font-weight: 600;
        }

        .verification-box p {
            margin-bottom: 30px;
            font-size: 1.05rem;
            line-height: 1.6;
            color: var(--text-muted) !important;
        }

        .form-control {
            background-color: transparent !important;
            border: 2px solid var(--border-color-neon) !important;
            border-radius: 8px !important;
            color: var(--text-light) !important;
            transition: all 0.3s ease-in-out;
        }

        .form-control::placeholder {
            color: var(--text-muted) !important;
        }

        .form-control:focus {
            background-color: transparent !important;
            border-color: var(--primary-neon-purple) !important;
            box-shadow: 0 0 15px rgba(166, 83, 248, 0.3) !important;
            color: var(--text-light) !important;
        }

        .code-input {
            letter-spacing: 12px;
            font-size: 28px;
            text-align: center;
            height: 60px;
            padding: 0 15px;
        }

        .btn-primary {
            background: linear-gradient(90deg, var(--primary-neon-purple), var(--secondary-neon-blue)) !important;
            border: none !important;
            color: var(--dark-bg) !important;
            font-weight: 600;
            padding: 12px 25px;
            font-size: 1.1rem;
            border-radius: 8px;
            transition: transform 0.3s ease, box-shadow 0.3s ease;
        }

        .btn-primary:hover {
            transform: translateY(-3px);
            box-shadow: 0 5px 20px rgba(166, 83, 248, 0.4);
            color: var(--dark-bg) !important;
        }

        .btn-primary:active {
            transform: translateY(0);
        }

        .alert {
            margin-top: 20px;
            border-radius: 8px;
            font-weight: 500;
            border: none !important;
        }

        .alert-danger {
            background-color: rgba(255, 77, 138, 0.2) !important;
            color: var(--danger-neon) !important;
            border: 1px solid var(--danger-neon) !important;
        }

        /* Spinner e Estados do Botão */
        .btn-loading {
            position: relative;
            color: transparent !important;
        }

        .btn-loading::after {
            content: "";
            position: absolute;
            width: 20px;
            height: 20px;
            top: 50%;
            left: 50%;
            margin-left: -10px;
            margin-top: -10px;
            border: 2px solid transparent;
            border-top: 2px solid var(--dark-bg);
            border-radius: 50%;
            animation: spin 1s linear infinite;
        }

        .btn-success-state {
            background: linear-gradient(90deg, var(--accent-cyan), var(--accent-cyan)) !important;
        }

        .btn-error-state {
            background: linear-gradient(90deg, var(--danger-neon), var(--danger-neon)) !important;
        }

        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }

        /* Mensagens de Feedback */
        .feedback-message {
            margin-top: 15px;
            padding: 12px 16px;
            border-radius: 8px;
            font-size: 14px;
            font-weight: 500;
            opacity: 0;
            transform: translateY(-10px);
            transition: all 0.3s ease-in-out;
        }

        .feedback-message.show {
            opacity: 1;
            transform: translateY(0);
        }

        .feedback-error {
            background-color: rgba(255, 77, 138, 0.15);
            color: var(--danger-neon);
            border: 1px solid rgba(255, 77, 138, 0.3);
        }

        .feedback-success {
            background-color: rgba(0, 240, 255, 0.15);
            color: var(--accent-cyan);
            border: 1px solid rgba(0, 240, 255, 0.3);
        }

        .feedback-warning {
            background-color: rgba(255, 184, 77, 0.15);
            color: var(--warning-neon);
            border: 1px solid rgba(255, 184, 77, 0.3);
        }

        .mb-3 {
            margin-bottom: 1.5rem !important;
        }

        /* Indicador visual de 2FA interno */
        .internal-badge {
            position: absolute;
            top: 15px;
            right: 15px;
            background: linear-gradient(45deg, var(--primary-neon-purple), var(--secondary-neon-blue));
            color: var(--dark-bg);
            padding: 4px 8px;
            border-radius: 12px;
            font-size: 10px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .verification-box {
            position: relative;
        }

        /* Timer de expiração */
        .expiration-timer {
            margin-top: 15px;
            font-size: 12px;
            color: var(--text-muted);
        }

        .expiration-timer .time-remaining {
            color: var(--warning-neon);
            font-weight: 600;
        }
    </style>
</head>
<body>
    <div class="verification-box">
        <div class="internal-badge">Acesso Interno</div>
        <h2 class="text-center">Verificação em Duas Etapas</h2>
        <p class="text-center">Por favor, insira o código fixo de 8 dígitos para continuar.</p>
        
        <?php if (isset($error) && $error): ?>
            <div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>
        
        <form method="POST" id="verificationForm">
            <input type="hidden" name="action" value="verify_code">
            <div class="mb-3">
                <input type="text" name="code" class="form-control code-input" 
                       placeholder="________" maxlength="8" required 
                       pattern="\d{8}" title="Por favor, insira exatamente 8 dígitos"
                       autocomplete="off">
            </div>
            <button type="submit" class="btn btn-primary w-100" id="verifyBtn">
                <span class="btn-text">Verificar Código</span>
            </button>
            
            <!-- Área de feedback -->
            <div id="feedbackMessage" class="feedback-message"></div>
            
            <!-- Timer de expiração -->
            <div class="expiration-timer">
                A verificação expira em <span class="time-remaining">60 minutos</span> após o login
            </div>
        </form>
    </div>

    <!-- jQuery para funcionalidade -->
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script>
        function showFeedback(message, type = 'error') {
            const feedbackEl = $('#feedbackMessage');
            
            // Remove classes antigas
            feedbackEl.removeClass('feedback-error feedback-success feedback-warning show');
            
            // Adiciona nova classe e mensagem
            feedbackEl.addClass(`feedback-${type}`).text(message);
            
            // Mostra com animação
            setTimeout(() => {
                feedbackEl.addClass('show');
            }, 50);
            
            // Esconde depois de 4 segundos (apenas para success)
            if (type === 'success') {
                setTimeout(() => {
                    feedbackEl.removeClass('show');
                }, 4000);
            }
        }

        function setButtonState(state, text = '') {
            const btn = $('#verifyBtn');
            const btnText = $('.btn-text');
            
            // Remove todos os estados
            btn.removeClass('btn-loading btn-success-state btn-error-state');
            
            switch(state) {
                case 'loading':
                    btn.addClass('btn-loading').prop('disabled', true);
                    btnText.text('Verificando...');
                    break;
                case 'success':
                    btn.addClass('btn-success-state').prop('disabled', false);
                    btnText.text(text || 'Acesso Liberado!');
                    break;
                case 'error':
                    btn.addClass('btn-error-state').prop('disabled', false);
                    btnText.text(text || 'Código Inválido');
                    // Volta ao normal depois de 2 segundos
                    setTimeout(() => {
                        btn.removeClass('btn-error-state');
                        btnText.text('Verificar Código');
                    }, 2000);
                    break;
                default:
                    btn.prop('disabled', false);
                    btnText.text('Verificar Código');
            }
        }

        $(document).ready(function() {
            // Mostrar feedback de erro PHP se houver
            <?php if (isset($error) && $error): ?>
                showFeedback('<?php echo addslashes($error); ?>', 'error');
                setButtonState('error');
            <?php endif; ?>

            // Interceptar envio do formulário
            $('#verificationForm').on('submit', function(e) {
                const code = $('input[name="code"]').val().trim();
                
                // Validações cliente
                if (!code) {
                    e.preventDefault();
                    showFeedback('Digite o código de verificação', 'warning');
                    setButtonState('error', 'Campo obrigatório');
                    return false;
                }
                
                if (code.length !== 8 || !/^\d{8}$/.test(code)) {
                    e.preventDefault();
                    showFeedback('O código deve ter exatamente 8 dígitos', 'warning');
                    setButtonState('error', 'Formato inválido');
                    return false;
                }
                
                // Se passou nas validações, mostra loading
                setButtonState('loading');
                showFeedback('Validando código de acesso...', 'success');
                
                // O formulário continua o submit normal (POST)
                return true;
            });

            // Limpar feedback quando usuário digita
            $('input[name="code"]').on('input', function() {
                $('#feedbackMessage').removeClass('show');
                setButtonState('default');
            });

            // Auto-focus no campo de código
            $('input[name="code"]').focus();

            // Prevenir autocomplete do navegador
            $('input[name="code"]').attr('autocomplete', 'off');
        });
    </script>
</body>
</html>