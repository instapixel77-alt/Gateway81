<?php
session_start();
?>
<!DOCTYPE html>
<html lang="pt-br" dir="ltr" data-nav-layout="vertical" data-vertical-style="overlay" data-theme-mode="dark" data-header-styles="dark" data-menu-styles="dark" data-toggled="close">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, minimum-scale=1.0, user-scalable=no">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <title>Silver Pay - Resetar Senha</title>
    <meta name="Description" content="Dashboard Silver Pay">
    <meta name="Author" content="Bazeus">
    <meta name="keywords" content="Gateway de pagamento">
    <link rel="icon" href="assets/images/brand-logos/favicon.ico" type="image/x-icon">
    <link id="style" href="assets/libs/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link href="assets/css/styles.css" rel="stylesheet">
    <link href="assets/css/icons.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Orbitron:wght@400;500;600;700;800&family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">

    <style>
/* Paleta de Cores e Fontes - Tema NEON ADMIN (Sincronizada - V26) */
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
    
    /* As variáveis RGB foram omitidas desta versão, pois não estavam no seu original. */
}

        body, .form-label, .btn, p, small, .h5 {
            font-family: 'Poppins', sans-serif !important;
        }

        h5, .card-title {
            font-family: 'Orbitron', sans-serif !important;
        }

        body {
            background: var(--dark-bg) !important;
            color: var(--text-light);
        }

        .authentication {
            background: var(--dark-bg);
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

        .btn-primary {
            background: linear-gradient(90deg, var(--secondary-neon-blue), var(--primary-neon-green)) !important;
            border: none !important;
            color: var(--dark-bg) !important;
            font-weight: 600;
            border-radius: 8px;
            transition: transform 0.3s ease, box-shadow 0.3s ease;
        }

        .btn-primary:hover:not(:disabled) {
            transform: translateY(-3px);
            box-shadow: 0 5px 20px rgba(77, 124, 255, 0.4);
        }

        .btn-primary:disabled {
            opacity: 0.6;
            transform: none;
        }

        .text-primary {
            color: var(--primary-neon-green) !important;
        }

        .text-default, .h5 {
            color: var(--text-light) !important;
        }

        /* Sistema de Toast - Idêntico ao login.php */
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

        .spinner {
            display: inline-block;
            width: 16px;
            height: 16px;
            border: 2px solid var(--dark-bg);
            border-radius: 50%;
            border-top-color: transparent;
            animation: spin 1s linear infinite;
            margin-right: 8px;
        }

        @keyframes spin {
            to {
                transform: rotate(360deg);
            }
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
                            <p class="h5 mb-2">Recuperação de senha</p>

                            <form id="forgotForm">
                                <div class="row gy-3">
                                    <div class="col-xl-12">
                                        <div class="position-relative">
                                            <input type="text"
                                                   class="form-control form-control-lg"
                                                   id="email_or_username"
                                                   name="email_or_username"
                                                   placeholder="Informe seu usuário ou email"
                                                   required>
                                        </div>
                                    </div>
                                </div>
                                <div class="d-grid mt-4">
                                    <button type="submit" class="btn btn-lg btn-primary" id="submitBtn">
                                        Recuperar Senha
                                    </button>
                                </div>
                            </form>

                            <div class="text-center">
                                <p class="text-muted mt-3">Lembrou da senha? <a href="login" class="text-primary">Fazer login</a></p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="toast-container"></div>

    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="assets/libs/bootstrap/js/bootstrap.bundle.min.js"></script>
    <script>
        let countdownInterval;
        let toastTimeout;
        
        // Função para mostrar toast - Idêntica ao login.php
        function showToast(title, message, type = 'success') {
            const toastId = 'toast-' + new Date().getTime();
            const typeClass = type === 'error' ? 'toast-error' : type === 'warning' ? 'toast-warning' : '';
            const iconClass = type === 'error' ? 'bi bi-x-circle' : type === 'warning' ? 'bi bi-exclamation-triangle' : 'bi bi-check-circle';

            // Remove toasts anteriores
            $('.toast-container .toast').remove();

            const toastHtml = `
                <div class="toast ${typeClass}" id="${toastId}">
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

            // Mostrar toast com animação
            setTimeout(() => {
                toastElement.addClass('active');
                toastElement.find('.progress').addClass('active');
            }, 10);

            // Fechamento automático
            toastTimeout = setTimeout(() => {
                toastElement.removeClass('active');
                setTimeout(() => toastElement.remove(), 300);
            }, 5000);

            // Event listener para fechar manualmente
            toastElement.find('.toast-close').on('click', function() {
                toastElement.removeClass('active');
                clearTimeout(toastTimeout);
                setTimeout(() => toastElement.remove(), 300);
            });
        }
        
        document.getElementById('forgotForm').addEventListener('submit', async function(e) {
            e.preventDefault();
            
            const submitBtn = document.getElementById('submitBtn');
            const emailInput = document.getElementById('email_or_username');
            const emailValue = emailInput.value.trim();
            
            if (!emailValue) {
                showToast('Campo Obrigatório', 'Por favor, insira seu usuário ou e-mail.', 'error');
                emailInput.focus();
                return;
            }
            
            if (emailValue.includes('@') && !isValidEmail(emailValue)) {
                showToast('Email Inválido', 'Por favor, insira um endereço de e-mail válido.', 'error');
                emailInput.focus();
                return;
            }
            
            submitBtn.disabled = true;
            const originalText = submitBtn.innerHTML;
            submitBtn.innerHTML = '<span class="spinner"></span>Enviando...';
            
            // Delay de 2 segundos para o spinner
            await new Promise(resolve => setTimeout(resolve, 2000));
            
            try {
                const response = await fetch('api_forgot_password.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json'
                    },
                    body: JSON.stringify({
                        email_or_username: emailValue
                    })
                });
                
                let data;
                try {
                    data = await response.json();
                } catch (jsonError) {
                    console.error('Erro ao parsear JSON:', jsonError);
                    showToast('Erro', 'Resposta inválida do servidor.', 'error');
                    return;
                }
                
                if (response.ok) {
                    if (data.success) {
                        showToast('Email Enviado!', data.message, 'success');
                        emailInput.value = '';
                    } else {
                        showToast('Erro!', data.error || 'Erro desconhecido', 'error');
                    }
                } else {
                    if (response.status === 429 && data.rate_limit) {
                        showToast('Muitas Tentativas!', data.error, 'warning');
                    } else {
                        const errorMessage = data.error || `Erro ${response.status}: ${response.statusText}`;
                        showToast('Erro no Servidor', errorMessage, 'error');
                    }
                }
            } catch (error) {
                console.error('Erro na requisição:', error);
                showToast('Erro de Conexão', 'Não foi possível conectar ao servidor. Verifique sua conexão e tente novamente.', 'error');
            } finally {
                submitBtn.disabled = false;
                submitBtn.innerHTML = originalText;
            }
        });

        function isValidEmail(email) {
            const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
            return emailRegex.test(email);
        }

        // Enter no campo de email
        $('#email_or_username').on('keypress', function(e) {
            if (e.which === 13) { // Enter
                $('#forgotForm').submit();
            }
        });
    </script>
</body>
</html>