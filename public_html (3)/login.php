<!DOCTYPE html>
<html lang="pt" dir="ltr" data-nav-layout="vertical" data-vertical-style="overlay" data-theme-mode="dark" data-header-styles="dark" data-menu-styles="dark" data-toggled="close">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, minimum-scale=1.0, user-scalable=no">
  <meta http-equiv="X-UA-Compatible" content="IE=edge">
  <title>Silver Pay - Login</title>
  <meta name="Description" content="Dashboard Bspaybr">
  <meta name="Author" content="Bazeus">
  <meta name="keywords" content="Gateway de pagamento">
  <link rel="icon" href="assets/images/brand-logos/favicon.ico" type="image/x-icon">
  <script src="assets/js/authentication-main.js"></script>
  <link id="style" href="assets/libs/bootstrap/css/bootstrap.min.css" rel="stylesheet">
  <link href="assets/css/styles.css" rel="stylesheet">
  <link href="assets/css/icons.css" rel="stylesheet">
  <link href="https://fonts.googleapis.com/css2?family=Orbitron:wght@400;500;600;700;800&family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">

  <style>
/* Paleta de Cores e Fontes - Tema NEON ADMIN (Sincronizada - V23) */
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

    .btn-primary:hover {
      transform: translateY(-3px);
      box-shadow: 0 5px 20px rgba(77, 124, 255, 0.4);
    }

    .show-password-button {
      color: var(--text-muted) !important;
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

    /* Toast Styles - Adaptados */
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

    /* Modal 2FA - Adaptado */
    .modal-content {
      background-color: var(--card-bg);
      border: 1px solid var(--border-color-neon);
      border-radius: 12px;
      box-shadow: 0 0 30px rgba(166, 83, 248, 0.2);
      color: var(--text-light);
    }

    .modal-header {
      border-bottom: 1px solid var(--border-color-neon);
      background: rgba(77, 124, 255, 0.1);
    }

    .modal-title {
      color: var(--secondary-neon-blue);
    }

    .twofa-input-group {
      display: flex;
      gap: 10px;
      justify-content: center;
      margin: 20px 0;
    }

    .twofa-input {
      width: 50px;
      height: 60px;
      text-align: center;
      font-size: 24px;
      font-weight: bold;
      background: transparent;
      border: 1px solid var(--border-color-neon);
      border-radius: 8px;
      color: var(--primary-neon-green);
      text-shadow: 0 0 5px rgba(0, 240, 160, 0.5);
      transition: all 0.3s ease;
    }

    .twofa-input:focus {
      border-color: var(--primary-neon-green);
      box-shadow: 0 0 10px rgba(0, 240, 160, 0.5);
    }

    .btn-secondary {
      background: transparent;
      color: var(--text-light);
      border-color: var(--border-color-neon);
    }

    .btn-secondary:hover {
      background: rgba(255, 77, 138, 0.1);
      color: var(--danger-neon);
      border-color: var(--danger-neon);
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
                <a href="login">
                  <img src="assets/images/brand-logos/desktop-logo.png" alt="logo" class="text-left authentication-brand desktop-logo">
                  <img src="assets/images/brand-logos/desktop-dark.png" alt="logo" class="text-left authentication-brand desktop-dark">
                </a>
              </div>
              <p class="h5 mb-2 text-left">Iniciar sessão</p>
              <div class="row gy-3">
                <div class="col-xl-12">
                  <label for="usuario" class="form-label text-default">Usuário</label>
                  <input type="text" class="form-control form-control-lg" name="usuario" id="usuario" placeholder="Usuário">
                </div>
                <div class="col-xl-12 mb-2">
                  <label for="senha" class="form-label text-default d-block">Senha</label>
                  <div class="position-relative">
                    <input type="password" class="form-control form-control-lg" id="senha" placeholder="Senha">
                    <a href="javascript:void(0);" class="show-password-button text-muted" onclick="createpassword('senha',this)" id="button-addon2">
                      <i class="ri-eye-off-line align-middle"></i>
                    </a>
                  </div>
                  <div class="mt-2">
                    <div class="form-check">
                      <a href="forgot_password" class="float-end text-danger">Esqueci a senha</a>
                    </div>
                  </div>
                </div>
              </div>
              <div class="d-grid mt-2">
                <button class="btn btn-lg btn-primary" id="login-button">Entrar</button>
              </div>
              <div class="text-center">
                <p class="text-muted mt-3 mb-0">Ainda não tem conta? <a href="register" class="text-primary">Crie agora</a></p>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>

  <div class="toast-container"></div>

  <div class="modal fade" id="modal2FA" tabindex="-1" aria-labelledby="modal2FALabel" data-bs-backdrop="static" data-bs-keyboard="false" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
      <div class="modal-content">
        <div class="modal-header">
          <h5 class="modal-title" id="modal2FALabel">
            <i class="bi bi-shield-lock me-2"></i>
            Autenticação de Dois Fatores
          </h5>
        </div>
        <div class="modal-body text-center">
          <p class="mb-4">Digite o código de 6 dígitos do seu aplicativo autenticador:</p>
          <div class="twofa-input-group">
            <input type="text" class="twofa-input" id="digit1" maxlength="1" pattern="\d" autocomplete="off">
            <input type="text" class="twofa-input" id="digit2" maxlength="1" pattern="\d" autocomplete="off">
            <input type="text" class="twofa-input" id="digit3" maxlength="1" pattern="\d" autocomplete="off">
            <input type="text" class="twofa-input" id="digit4" maxlength="1" pattern="\d" autocomplete="off">
            <input type="text" class="twofa-input" id="digit5" maxlength="1" pattern="\d" autocomplete="off">
            <input type="text" class="twofa-input" id="digit6" maxlength="1" pattern="\d" autocomplete="off">
          </div>
          <small class="text-muted">O código é atualizado a cada 30 segundos</small>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" onclick="cancelar2FA()">Cancelar</button>
          <button type="button" class="btn btn-primary" id="confirm-2fa-button">
            <i class="bi bi-check-circle me-1"></i>
            Verificar Código
          </button>
        </div>
      </div>
    </div>
  </div>

  <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
  <script src="assets/libs/bootstrap/js/bootstrap.bundle.min.js"></script>
  <script src="assets/libs/swiper/swiper-bundle.min.js"></script>
  <script src="assets/js/show-password.js"></script>

  <script>
    // Função para mostrar toast
    function showToast(title, message, type = 'success') {
      const toastId = 'toast-' + new Date().getTime();
      const typeClass = type === 'error' ? 'toast-error' : type === 'warning' ? 'toast-warning' : '';
      const iconClass = type === 'error' ? 'bi bi-x-circle' : type === 'warning' ? 'bi bi-exclamation-triangle' : 'bi bi-check-circle';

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

      setTimeout(() => {
        toastElement.addClass('active');
        toastElement.find('.progress').addClass('active');
      }, 10);

      setTimeout(() => {
        toastElement.removeClass('active');
        setTimeout(() => toastElement.remove(), 300);
      }, 5000);

      toastElement.find('.toast-close').on('click', function() {
        toastElement.removeClass('active');
        setTimeout(() => toastElement.remove(), 300);
      });
    }

    // Função para configurar inputs 2FA
    function setup2FAInputs() {
      $('.twofa-input').on('input', function(e) {
        // Remove caracteres não numéricos
        this.value = this.value.replace(/\D/g, '');

        // Move para próximo input automaticamente
        if (this.value.length === 1) {
          const nextInput = $(this).next('.twofa-input');
          if (nextInput.length) {
            nextInput.focus();
          }
        }
      });

      $('.twofa-input').on('keydown', function(e) {
        // Backspace - volta para input anterior se atual estiver vazio
        if (e.key === 'Backspace' && this.value === '') {
          const prevInput = $(this).prev('.twofa-input');
          if (prevInput.length) {
            prevInput.focus();
          }
        }

        // Enter - submete se todos campos preenchidos
        if (e.key === 'Enter') {
          const code = get2FACode();
          if (code.length === 6) {
            $('#confirm-2fa-button').click();
          }
        }
      });

      $('.twofa-input').on('paste', function(e) {
        e.preventDefault();
        const paste = (e.originalEvent.clipboardData || window.clipboardData).getData('text');
        const digits = paste.replace(/\D/g, '').substring(0, 6);

        if (digits.length === 6) {
          for (let i = 0; i < 6; i++) {
            $(`#digit${i + 1}`).val(digits[i]);
          }
          $('#confirm-2fa-button').focus();
        }
      });
    }

    // Função para obter código 2FA dos inputs
    function get2FACode() {
      let code = '';
      for (let i = 1; i <= 6; i++) {
        code += $(`#digit${i}`).val();
      }
      return code;
    }

    // Função para limpar inputs 2FA
    function clear2FAInputs() {
      $('.twofa-input').val('');
      $('#digit1').focus();
    }

    // Função para cancelar 2FA
    function cancelar2FA() {
      $('#modal2FA').modal('hide');
      clear2FAInputs();
      $('#login-button').prop('disabled', false);
    }

    // Sistema de login principal
    $(document).ready(function() {
      // Configurar inputs 2FA
      setup2FAInputs();

      // Login inicial
      $('#login-button').on('click', function(e) {
        e.preventDefault();

        const usuario = $('#usuario').val().trim();
        const senha = $('#senha').val().trim();

        // Validação básica
        if (!usuario || !senha) {
          showToast('Atenção', 'Preencha todos os campos', 'warning');
          return;
        }

        // Desabilita botão e mostra loading
        const $btn = $(this);
        const originalText = $btn.html();
        $btn.prop('disabled', true).html('<i class="bi bi-hourglass-split me-2"></i>Validando...');

        // Requisição de login
        $.ajax({
          type: 'POST',
          url: 'libs/funcoes/valida_login.php',
          data: {
            usuario: usuario,
            senha: senha
          },
          dataType: 'text', // Recebe como texto primeiro
          timeout: 15000,
          success: function(responseText) {
            console.log('Login response:', responseText);

            try {
              const response = JSON.parse(responseText);

              if (response.statusCode === 200) {
                // Login bem-sucedido
                showToast('Sucesso', 'Login realizado', 'success');
                setTimeout(() => {
                  window.location.href = './';
                }, 1000);

              } else if (response.message === '2FA Required') {
                // 2FA necessário
                showToast('Atenção', 'Insira o código 2FA', 'warning');
                $('#modal2FA').modal('show');
                setTimeout(() => $('#digit1').focus(), 500);

              } else {
                // Erro de login
                showToast('Erro', response.message || 'Credenciais inválidas', 'error');
              }

            } catch (e) {
              console.error('Erro ao fazer parse da resposta:', e);
              showToast('Erro', 'Resposta inválida do servidor', 'error');
            }
          },
          error: function(jqXHR, textStatus, errorThrown) {
            console.error('Erro AJAX:', textStatus, errorThrown);
            let errorMsg = 'Erro na conexão';
            if (textStatus === 'timeout') {
              errorMsg = 'Tempo limite excedido';
            }
            showToast('Erro', errorMsg, 'error');
          },
          complete: function() {
            // Restaura botão
            $btn.prop('disabled', false).html(originalText);
          }
        });
      });

      // Confirmação 2FA
      $('#confirm-2fa-button').on('click', function(e) {
        e.preventDefault();

        const codigo = get2FACode();
        const usuario = $('#usuario').val().trim();
        const senha = $('#senha').val().trim();

        if (codigo.length !== 6) {
          showToast('Erro', 'Preencha todos os campos.', 'error');
          return;
        }

        // Desabilita botão
        const $btn = $(this);
        const originalText = $btn.html();
        $btn.prop('disabled', true).html('<i class="bi bi-hourglass-split me-2"></i>Verificando...');

        // Requisição 2FA
        $.ajax({
          type: 'POST',
          url: 'libs/funcoes/valida_2fa.php',
          data: {
            usuario: usuario,
            senha: senha,
            codigo: codigo
          },
          dataType: 'text',
          timeout: 15000,
          success: function(responseText) {
            console.log('2FA response:', responseText);

            if (responseText.trim() === '200') {
              showToast('Sucesso', 'Login realizado', 'success');
              $('#modal2FA').modal('hide');
              setTimeout(() => {
                showToast('Sucesso', 'Redirecionando...', 'success');
                setTimeout(() => {
                  window.location.href = './';
                }, 500);
              }, 1000);
            } else {
              showToast('Erro', 'Código 2FA inválido', 'error');
              clear2FAInputs();
            }
          },
          error: function() {
            showToast('Erro', 'Erro na requisição', 'error');
            clear2FAInputs();
          },
          complete: function() {
            $btn.prop('disabled', false).html(originalText);
          }
        });
      });

      // Enter nos campos de login
      $('#usuario, #senha').on('keypress', function(e) {
        if (e.which === 13) { // Enter
          $('#login-button').click();
        }
      });
    });
  </script>
</body>
</html>