<?php
session_start();

// Carrega as variáveis de ambiente
use Dotenv\Dotenv;
require __DIR__ . '/vendor/autoload.php'; 
$dotenv = Dotenv::createImmutable(__DIR__ . '/'); 
$dotenv->load();

// Configurações do banco de dados (do seu .env)
$dbHost = $_ENV['DB_HOST'] ?? 'localhost';
$dbName = $_ENV['DB_NAME'] ?? 'your_database';
$dbUser = $_ENV['DB_USER'] ?? 'your_user';
$dbPass = $_ENV['DB_PASS'] ?? 'your_password';

$message = '';
$type = '';
$token_valid = false;
$user_id_from_token = null; 
$success_redirect_flag = false; // Flag para controlar o sucesso e redirecionamento

// Conexão com o banco de dados
try {
    $dsn = "mysql:host=$dbHost;dbname=$dbName;charset=utf8mb4";
    $pdo = new PDO($dsn, $dbUser, $dbPass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec("SET time_zone = '+00:00'");
} catch (PDOException $e) {
    error_log("Erro de conexão com o banco de dados em reset_password.php: " . $e->getMessage());
    $message = "Ocorreu um erro interno. Por favor, tente novamente mais tarde.";
    $type = "danger";
}

// Processa a requisição GET (quando o usuário clica no link do e-mail)
if (isset($_GET['token']) && !empty($_GET['token']) && $pdo) {
    $token = $_GET['token'];

    $stmt = $pdo->prepare("SELECT user_id, expires_at FROM password_resets WHERE token = :token");
    $stmt->execute([':token' => $token]);
    $reset_request = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($reset_request) {
        $expires_at_timestamp = strtotime($reset_request['expires_at'] . ' UTC'); 
        $current_time_utc = time(); 

        if ($current_time_utc < $expires_at_timestamp) {
            $token_valid = true;
            $user_id_from_token = $reset_request['user_id'];
        } else {
            $message = "O link de redefinição de senha expirou. Por favor, solicite um novo.";
            $type = "danger";
            $stmt_delete = $pdo->prepare("DELETE FROM password_resets WHERE token = :token");
            $stmt_delete->execute([':token' => $token]);
        }
    } else {
        $message = "Token de redefinição de senha inválido ou já utilizado.";
        $type = "danger";
    }
}
// Processa a requisição POST (quando o usuário envia o formulário de nova senha)
else if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['token'], $_POST['password'], $_POST['confirm_password']) && $pdo) {
    $token = $_POST['token'];
    $new_password = $_POST['password'];
    $confirm_password = $_POST['confirm_password'];

    // Validar a senha no lado do servidor com os mesmos critérios
    if (empty($new_password) || empty($confirm_password)) {
        $message = "Por favor, preencha todos os campos da senha.";
        $type = "danger";
    } elseif ($new_password !== $confirm_password) {
        $message = "As senhas não coincidem.";
        $type = "danger";
    } elseif (strlen($new_password) < 8 || !preg_match('/[A-Z]/', $new_password) || !preg_match('/[^a-zA-Z0-9]/', $new_password)) {
        $message = "A senha deve ter no mínimo 8 caracteres, uma letra maiúscula e um caractere especial.";
        $type = "danger";
    } else {
        $stmt = $pdo->prepare("SELECT user_id, expires_at FROM password_resets WHERE token = :token");
        $stmt->execute([':token' => $token]);
        $reset_request = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($reset_request && strtotime($reset_request['expires_at'] . ' UTC') > time()) {
            $user_id_from_token = $reset_request['user_id'];

            // **** AQUI ESTÁ A MUDANÇA PARA SALVAR A SENHA CRUA ****
            // APENAS PARA AMBIENTE DE TESTE! NUNCA EM PRODUÇÃO!
            $raw_password = $new_password; 
            // **** FIM DA MUDANÇA ****

            $stmt_update_password = $pdo->prepare("UPDATE users SET password = :password WHERE id = :id");
            $stmt_update_password->execute([
                ':password' => $raw_password, // ATENÇÃO: Salvando senha crua aqui
                ':id' => $user_id_from_token
            ]);

            $stmt_delete_token = $pdo->prepare("DELETE FROM password_resets WHERE token = :token");
            $stmt_delete_token->execute([':token' => $token]);

            $success_redirect_flag = true; // Ativa a flag para o JavaScript
            $message = "Sua senha foi redefinida com sucesso!"; // Mensagem para a animação
            $type = "success";
            
            // O script PHP terminará de renderizar o HTML, e o JavaScript no final fará o trabalho.
        } else {
            $message = "Token de redefinição inválido ou expirado. Por favor, solicite um novo link.";
            $type = "danger";
        }
    }
} else {
    // Se não há token na URL E não é um POST bem-sucedido
    // A mensagem padrão só deve aparecer se não estamos prestes a exibir a animação de sucesso
    if (empty($message)) { 
        $message = "Acesso inválido. Por favor, utilize o link enviado para seu e-mail.";
        $type = "danger";
    }
}
?>

<!DOCTYPE html>
<html lang="pt-br" dir="ltr" data-nav-layout="vertical" data-vertical-style="overlay" data-theme-mode="dark" data-header-styles="dark" data-menu-styles="dark" data-toggled="close">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, minimum-scale=1.0, user-scalable=no">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <title>Silver Pay - Definir Nova Senha</title>
    <meta name="Description" content="Dashboard Silver Pay">
    <meta name="Author" content="Bazeus">
    <meta name="keywords" content="Gateway de pagamento">
    <link rel="icon" href="assets/images/brand-logos/favicon.ico" type="image/x-icon">
    <link id="style" href="assets/libs/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link href="assets/css/styles.css" rel="stylesheet">
    <link href="assets/css/icons.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Orbitron:wght@400;500;600;700;800&family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">

    <style>
        /* Paleta de Cores e Fontes - Tema Neon */
        :root {
            --dark-bg: #0A0A1E;
            --card-bg: #1A1A30;
            --border-color-neon: #444466;
            --primary-neon-green: #00F0A0;
            /* Verde Ciano */
            --secondary-neon-blue: #4D7CFF;
            /* Azul Elétrico */
            --accent-purple: #A653F8;
            /* Roxo */
            --text-light: #E0E0E0;
            --text-muted: #8888AA;
            --danger-neon: #FF4D8A;

            --primary-rgb: 0, 240, 160;
            --secondary-rgb: 77, 124, 255;
        }

        body,
        .form-label,
        .btn,
        p,
        small,
        .h5 {
            font-family: 'Poppins', sans-serif !important;
        }

        h5,
        .card-title {
            font-family: 'Orbitron', sans-serif !important;
        }

        body {
            background: var(--dark-bg) !important;
            color: var(--text-light);
        }

        .authentication {
            background: var(--dark-bg);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .card.custom-card {
            background: var(--card-bg);
            border: 1px solid var(--border-color-neon);
            border-radius: 12px;
            box-shadow: 0 0 30px rgba(0, 240, 160, 0.1);
            transition: all 0.3s ease-in-out;
        }

        .card.custom-card:hover {
            box-shadow: 0 0 40px rgba(0, 240, 160, 0.2);
        }

        .authentication-brand {
            max-width: 150px;
            margin-bottom: 1.5rem;
        }

        .form-control-lg {
            background-color: transparent !important;
            border: 1px solid var(--border-color-neon) !important;
            color: var(--text-light) !important;
            transition: border-color 0.3s ease, box-shadow 0.3s ease;
        }

        .form-control-lg:focus {
            background-color: transparent !important;
            border-color: var(--primary-neon-green) !important;
            box-shadow: 0 0 0 0.25rem rgba(0, 240, 160, 0.2);
        }

        .form-control-lg::placeholder {
            color: var(--text-muted) !important;
        }

        .btn-primary {
            background: linear-gradient(90deg, var(--secondary-neon-blue), var(--primary-neon-green)) !important;
            border: none !important;
            color: var(--dark-bg) !important;
            font-weight: 600;
            border-radius: 8px;
            transition: transform 0.3s ease, box-shadow 0.3s ease;
        }

        .btn-primary:hover {
            transform: translateY(-3px);
            box-shadow: 0 5px 20px rgba(77, 124, 255, 0.4);
        }

        .btn-primary:disabled {
            background: var(--border-color-neon) !important;
            color: var(--text-muted) !important;
            transform: none;
            box-shadow: none;
        }

        .text-primary {
            color: var(--primary-neon-green) !important;
        }

        .text-danger {
            color: var(--danger-neon) !important;
        }

        .text-default,
        .h5 {
            color: var(--text-light) !important;
        }

        .text-muted {
            color: var(--text-muted) !important;
        }

        /* Estilos para o medidor de força da senha */
        .password-strength-indicator {
            height: 8px;
            background-color: var(--border-color-neon);
            border-radius: 4px;
            margin-top: 5px;
            overflow: hidden;
        }
        .strength-bar {
            height: 100%;
            width: 0%;
            background-color: transparent;
            border-radius: 4px;
            transition: width 0.3s ease-in-out, background-color 0.3s ease-in-out;
        }
        .strength-text {
            font-size: 0.85rem;
            margin-top: 5px;
            color: var(--text-muted);
        }
        .strength-text.weak { color: var(--danger-neon); }
        .strength-text.medium { color: var(--accent-purple); }
        .strength-text.strong { color: var(--primary-neon-green); }
        .strength-text.very-strong { color: var(--secondary-neon-blue); } 

        .password-requirements {
            font-size: 0.85rem;
            color: var(--text-muted);
            margin-top: 10px;
            list-style: none;
            padding-left: 0;
        }
        .password-requirements li {
            margin-bottom: 3px;
            display: flex;
            align-items: center;
        }
        .password-requirements li .icon {
            margin-right: 5px;
            width: 16px;
            text-align: center;
        }
        .password-requirements li .icon.checked { color: var(--primary-neon-green); }
        .password-requirements li .icon.unchecked { color: var(--danger-neon); }

        /* Alert Styles */
        .alert {
            margin-top: 1rem;
            border-radius: 8px;
            border: none;
        }

        .alert-danger {
            background-color: rgba(255, 77, 138, 0.1);
            color: var(--danger-neon);
            border-left: 4px solid var(--danger-neon);
        }

        .alert-success {
            background-color: rgba(0, 240, 160, 0.1);
            color: var(--primary-neon-green);
            border-left: 4px solid var(--primary-neon-green);
        }

        /* Estilos para o overlay do spinner/sucesso */
        .overlay {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(10, 10, 30, 0.9);
            display: flex;
            justify-content: center;
            align-items: center;
            z-index: 1050; /* Acima de outros elementos */
            flex-direction: column;
            color: var(--text-light);
            font-size: 1.5rem;
            text-align: center;
            opacity: 0; /* Começa invisível */
            visibility: hidden; /* Esconde do fluxo do documento */
            transition: opacity 0.3s ease, visibility 0.3s ease;
        }
        .overlay.show {
            opacity: 1;
            visibility: visible;
        }
        .overlay .spinner-border {
            width: 3rem;
            height: 3rem;
            margin-bottom: 20px;
            border-color: var(--primary-neon-green);
            border-right-color: transparent;
        }
        .overlay .success-icon {
            font-size: 4rem;
            color: var(--primary-neon-green);
            margin-bottom: 20px;
            animation: bounceIn 0.6s ease-out;
        }
        @keyframes bounceIn {
            0% { transform: scale(0.1); opacity: 0; }
            60% { transform: scale(1.2); opacity: 1; }
            100% { transform: scale(1); }
        }

        /* Links */
        a {
            color: var(--primary-neon-green);
            text-decoration: none;
            transition: color 0.3s ease;
        }

        a:hover {
            color: var(--secondary-neon-blue);
        }
    </style>
</head>

<body class="bg-white">
    <div class="row authentication mx-0">
        <div class="col-xxl-12 col-xl-12 col-lg-12">
            <div class="row justify-content-center align-items-center h-100">
                <div class="col-xxl-8 col-xl-9 col-lg-6 col-md-6 col-sm-8 col-12">
                    <div class="card custom-card shadow-none my-4">
                        <div class="card-body p-4">
                            <div class="mb-3 d-flex justify-content-center">
                                <a href="./">
                                    <img src="assets/images/brand-logos/desktop-logo.png" alt="logo" class="authentication-brand desktop-logo">
                                </a>
                            </div>
                            <p class="h5 mb-2">Definir Nova Senha</p>
                            <p class="text-muted mb-4">Por favor, insira e confirme sua nova senha.</p>

                            <?php if ($message && !$success_redirect_flag): // Exibe alertas normais, SOMENTE SE não for a animação de sucesso ?>
                                <div class="alert alert-<?php echo $type; ?>" role="alert">
                                    <?php echo $message; ?>
                                </div>
                            <?php endif; ?>

                            <?php if ($token_valid && !$success_redirect_flag): // Mostra o formulário APENAS se o token for válido E não houve sucesso na redefinição ?>
                                <form action="reset_password.php" method="POST" id="resetPasswordForm">
                                    <input type="hidden" name="token" value="<?php echo htmlspecialchars($_GET['token'] ?? ''); ?>">
                                    <div class="row gy-3">
                                        <div class="col-xl-12">
                                            <div class="position-relative">
                                                <input type="password" class="form-control form-control-lg" id="password" name="password" placeholder="Nova Senha" required>
                                                <div class="password-strength-indicator">
                                                    <div id="strength-bar" class="strength-bar"></div>
                                                </div>
                                                <div id="strength-text" class="strength-text"></div>
                                                <ul class="password-requirements">
                                                    <li><span id="req-length" class="icon"><i class="fa-solid fa-xmark"></i></span> Mínimo 8 caracteres</li>
                                                    <li><span id="req-uppercase" class="icon"><i class="fa-solid fa-xmark"></i></span> Pelo menos 1 letra maiúscula</li>
                                                    <li><span id="req-special" class="icon"><i class="fa-solid fa-xmark"></i></span> Pelo menos 1 caractere especial</li>
                                                </ul>
                                            </div>
                                        </div>
                                        <div class="col-xl-12">
                                            <div class="position-relative">
                                                <input type="password" class="form-control form-control-lg" id="confirm_password" name="confirm_password" placeholder="Confirme a Nova Senha" required>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="d-grid mt-4">
                                        <button type="submit" class="btn btn-lg btn-primary" id="resetPasswordBtn" disabled>
                                            Redefinir Senha
                                        </button>
                                    </div>
                                </form>
                            <?php elseif (!$success_redirect_flag): // Mostra a mensagem de "solicitar novo link" SOMENTE SE não for sucesso na redefinição ?>
                                <div class="text-center">
                                    <p class="text-muted mt-3">Você pode solicitar um novo link de redefinição na página de <a href="forgot_password_form.php" class="text-primary">Recuperação de Senha</a>.</p>
                                </div>
                            <?php endif; ?>

                            <div class="text-center">
                                <p class="text-muted mt-3">Lembrou da senha? <a href="login.php" class="text-primary">Fazer login</a></p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="overlay" id="successOverlay">
        <div id="overlay-content">
            </div>
        <p id="overlay-message" style="margin-top: 20px;"></p>
    </div>

    <script src="assets/libs/bootstrap/js/bootstrap.bundle.min.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const passwordInput = document.getElementById('password');
            const confirmPasswordInput = document.getElementById('confirm_password');
            const resetButton = document.getElementById('resetPasswordBtn');
            const strengthBar = document.getElementById('strength-bar');
            const strengthText = document.getElementById('strength-text');
            const reqLength = document.getElementById('req-length');
            const reqUppercase = document.getElementById('req-uppercase');
            const reqSpecial = document.getElementById('req-special');
            const successOverlay = document.getElementById('successOverlay');
            const overlayContent = document.getElementById('overlay-content');
            const overlayMessage = document.getElementById('overlay-message');
            const resetPasswordForm = document.getElementById('resetPasswordForm'); 
            
            // Variáveis PHP passadas para JavaScript
            const phpSuccessFlag = <?php echo json_encode($success_redirect_flag); ?>;
            const phpMessage = <?php echo json_encode($message); ?>;
            const phpType = <?php echo json_encode($type); ?>;

            // --- FUNÇÕES DE VALIDAÇÃO DE SENHA (EXISTENTES) ---
            function updatePasswordStrength() {
                const password = passwordInput.value;
                let score = 0;
                let requirementsMet = 0;

                const hasLength = password.length >= 8;
                updateRequirement(reqLength, hasLength);
                if (hasLength) { score += 1; requirementsMet++; }

                const hasUppercase = /[A-Z]/.test(password);
                updateRequirement(reqUppercase, hasUppercase);
                if (hasUppercase) { score += 1; requirementsMet++; }

                const hasSpecial = /[^a-zA-Z0-9\s]/.test(password); 
                updateRequirement(reqSpecial, hasSpecial);
                if (hasSpecial) { score += 1; requirementsMet++; }
                
                const passwordsMatch = password === confirmPasswordInput.value && password.length > 0;

                resetButton.disabled = !(requirementsMet === 3 && passwordsMatch);

                let barColor = '';
                let textContent = '';

                if (password.length === 0) {
                    score = 0;
                    textContent = '';
                } else if (score === 0) {
                    textContent = 'Muito Fraca';
                    barColor = '#FF4D8A'; // danger-neon
                } else if (score === 1) {
                    textContent = 'Fraca';
                    barColor = '#A653F8'; // accent-purple
                } else if (score === 2) {
                    textContent = 'Boa';
                    barColor = '#4D7CFF'; // secondary-neon-blue
                } else if (score === 3) {
                    textContent = 'Forte';
                    barColor = '#00F0A0'; // primary-neon-green
                }

                strengthBar.style.width = (score / 3) * 100 + '%';
                strengthBar.style.backgroundColor = barColor;
                strengthText.textContent = textContent;

                strengthText.classList.remove('weak', 'medium', 'strong', 'very-strong');
                if (textContent === 'Muito Fraca' || textContent === 'Fraca') {
                    strengthText.classList.add('weak');
                } else if (textContent === 'Boa') {
                    strengthText.classList.add('medium'); 
                } else if (textContent === 'Forte') {
                    strengthText.classList.add('strong');
                }
            }

            function updateRequirement(element, met) {
                const icon = element.querySelector('i');
                element.classList.remove('checked', 'unchecked');
                icon.classList.remove('fa-xmark', 'fa-check');
                if (met) {
                    element.classList.add('checked');
                    icon.classList.add('fa-check');
                } else {
                    element.classList.add('unchecked');
                    icon.classList.add('fa-xmark');
                }
            }

            // Apenas adicione listeners se os elementos existirem (token válido)
            if (passwordInput && confirmPasswordInput) {
                passwordInput.addEventListener('input', updatePasswordStrength);
                confirmPasswordInput.addEventListener('input', updatePasswordStrength); 
                updatePasswordStrength(); // Chamar ao carregar
            }

            // --- LÓGICA DO SPINNER E ANIMAÇÃO ---

            // 1. Interceptar a submissão do formulário
            if (resetPasswordForm) { 
                resetPasswordForm.addEventListener('submit', function(event) {
                    event.preventDefault(); 
                    
                    if (!resetButton.disabled) {
                        overlayContent.innerHTML = '<div class="spinner-border text-primary" role="status"></div>';
                        overlayMessage.textContent = 'Processando sua solicitação...';
                        successOverlay.classList.add('show');

                        setTimeout(() => {
                            resetPasswordForm.submit(); 
                        }, 500); 
                    }
                });
            }

            // 2. Lógica para exibir o sucesso e redirecionar APÓS O PHP PROCESSAR E A PÁGINA RECARREGAR
            if (phpSuccessFlag) {
                const existingAlert = document.querySelector('.alert');
                if (existingAlert) {
                    existingAlert.remove();
                }

                successOverlay.classList.add('show');
                
                overlayContent.innerHTML = '<i class="fas fa-check-circle success-icon"></i>';
                overlayMessage.textContent = phpMessage; 

                setTimeout(() => {
                    window.location.href = 'login.php?message=' + encodeURIComponent(phpMessage) + '&type=' + encodeURIComponent(phpType);
                }, 1500); 
            }
        });
    </script>
</body>

</html>