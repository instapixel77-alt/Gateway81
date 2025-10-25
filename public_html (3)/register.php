<!DOCTYPE html>
<html lang="pt-br" dir="ltr" data-nav-layout="vertical" data-vertical-style="overlay" data-theme-mode="dark" data-header-styles="dark" data-menu-styles="dark" data-toggled="close">

<head>
 <meta charset="UTF-8">
 <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, minimum-scale=1.0, user-scalable=no">
 <meta http-equiv="X-UA-Compatible" content="IE=edge">
 <title>Silver Pay - Criar conta</title>
 <meta name="Description" content="Dashboard principal do gateway de pagamento Bs">
 <meta name="Author" content="Bazeus">
 <meta name="keywords" content="Gateway de pagamento">
 <link rel="icon" href="assets/images/brand-logos/favicon.ico" type="image/x-icon">
 <script src="assets/js/authentication-main.js"></script>
 <link id="style" href="assets/libs/bootstrap/css/bootstrap.min.css" rel="stylesheet">
 <link href="assets/css/styles.css" rel="stylesheet">
 <link href="assets/css/icons.css" rel="stylesheet">
 <link href="https://fonts.googleapis.com/css2?family=Orbitron:wght@400;500;600;700;800&family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">

 <style>
/* Paleta de Cores e Fontes - Tema NEON ADMIN (Sincronizada - V24) */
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
  body, .form-label, .btn, p, small, .form-check-label {
   font-family: 'Poppins', sans-serif !important;
  }

  h5 {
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

  .form-control-lg, .form-select {
   background-color: transparent !important;
   border: 1px solid var(--border-color-neon) !important;
   color: var(--text-light) !important;
   transition: border-color 0.3s ease, box-shadow 0.3s ease;
  }

  .form-control-lg:focus, .form-select:focus {
   background-color: transparent !important;
   border-color: var(--primary-neon-green) !important;
   box-shadow: 0 0 0 0.25rem rgba(0, 240, 160, 0.2);
  }
  
  .form-select option {
   background-color: var(--card-bg);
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
  
  .text-success {
   color: var(--primary-neon-green) !important;
  }
  
  .text-danger {
   color: var(--danger-neon) !important;
  }

  .text-default, .h5, label {
   color: var(--text-light) !important;
  }

  .text-muted {
   color: var(--text-muted) !important;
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

  /* Indicador de força da senha - Estilizado */
  .password-strength {
   margin-top: 5px;
   font-size: 12px;
   color: var(--text-muted);
  }

  .strength-weak { color: var(--danger-neon) !important; }
  .strength-medium { color: var(--accent-purple) !important; }
  .strength-strong { color: var(--primary-neon-green) !important; }

  .password-requirements {
   font-size: 11px;
   color: var(--text-muted);
   margin-top: 5px;
  }

  .requirement-met {
   color: var(--primary-neon-green) !important;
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
        <a href="register">
         <img src="assets/images/brand-logos/desktop-logo.png" alt="logo" class="authentication-brand desktop-logo">
         <img src="assets/images/brand-logos/desktop-dark.png" alt="logo" class="authentication-brand desktop-dark">
        </a>
       </div>

       <p class="h5 mb-2 text-left">Criar conta</p>

       <div class="row gy-3">
        <div class="col-xl-12">
         <label for="nome_completo" class="form-label text-default">Nome completo<sup>*</sup></label>
         <input type="text" class="form-control form-control-lg" name="nome" id="nome_completo" placeholder="João da Silva">
        </div>

        <div class="col-xl-12">
         <label for="usuario" class="form-label text-default">Nome de usuário<sup>*</sup></label>
         <input type="text" class="form-control form-control-lg" name="usuario" id="usuario" placeholder="@joaosilva2">
        </div>

        <div class="col-xl-12">
         <label for="email" class="form-label email">Email<sup>*</sup></label>
         <input type="text" class="form-control form-control-lg" name="email" id="email" placeholder="joaodasilva@gmail.com">
        </div>

        <div class="col-xl-12">
         <label for="telefone" class="form-label telefone">Telefone<sup>*</sup></label>
         <input type="text" class="form-control form-control-lg" name="telefone" id="telefone" placeholder="(11) 90000-0000">
        </div>

        <div class="col-xl-12">
         <label for="cnpj" class="form-label cnpj">CPF/CNPJ<sup>*</sup></label>
         <input type="text" class="form-control form-control-lg" name="cnpj" id="cnpj" placeholder="12.345.678/0001-00">
        </div>

        <div class="col-xl-12">
         <label for="faturamento" class="form-label text-default">Quanto você fatura por mês?<sup>*</sup></label>
         <select class="form-select" name="faturamento" id="faturamento">
          <option value="0">Sem faturamento</option>
          <option value="1">Abaixo de 100 mil</option>
          <option value="2">Entre 100 e 500 mil</option>
          <option value="3">Entre 500 e 1 milhão</option>
          <option selected value="4">Entre 1 e 5 milhões</option>
          <option value="5">Mais de 5 milhões</option>
         </select>
        </div>

        <div class="col-xl-6">
         <label for="senha" class="form-label text-default">Senha<sup>*</sup></label>
         <div class="position-relative">
          <input type="password" class="form-control form-control-lg" name="senha" id="senha" placeholder="Senha">
          <a href="javascript:void(0);" class="show-password-button text-muted" onclick="createpassword('senha',this)" id="button-addon2">
           <i class="ri-eye-off-line align-middle"></i>
          </a>
         </div>
         <div id="password-strength" class="password-strength"></div>
         <div id="password-requirements" class="password-requirements">
          <div id="req-length">• Mínimo 8 caracteres</div>
          <div id="req-uppercase">• Uma letra maiúscula</div>
          <div id="req-lowercase">• Uma letra minúscula</div>
          <div id="req-number">• Um número</div>
          <div id="req-special">• Um caractere especial (!@#$%^&*)</div>
         </div>
        </div>

        <div class="col-xl-6">
         <label for="confirmar_senha" class="form-label text-default">Confirme a senha<sup>*</sup></label>
         <div class="position-relative">
          <input type="password" class="form-control form-control-lg" name="confirmar_senha" id="confirmar_senha" placeholder="Confirme a senha">
          <a href="javascript:void(0);" class="show-password-button text-muted" onclick="createpassword('confirmar_senha',this)" id="button-addon21">
           <i class="ri-eye-off-line align-middle"></i>
          </a>
         </div>
         <div id="password-match" class="password-strength"></div>
        </div>

        <div class="col-xl-12">
         <div class="form-check mt-3">
          <input class="form-check-input" type="checkbox" name="termos" value="" id="concordo_termos">
          <label class="form-check-label text-muted fw-normal" for="concordo_termos">
           Eu li e concordo com os <a href="terms" class="text-success"><u>Termos e condições</u></a> e a <a class="text-success"><u>Política de Privacidade</u></a>
          </label>
         </div>
        </div>
       </div>

       <div class="d-grid mt-4">
        <button class="btn btn-lg btn-primary" id="cadastro-button">Criar conta</button>
       </div>

       <div class="text-center">
        <p class="text-muted mt-3 mb-0">Já tem uma conta? <a href="login" class="text-primary">Fazer login</a></p>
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
 <script src="assets/js/show-password.js"></script>
 <script src="assets/js/inputmask.js"></script>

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

  // Validação de senha forte
  function validatePassword(password) {
   const requirements = {
    length: password.length >= 8,
    uppercase: /[A-Z]/.test(password),
    lowercase: /[a-z]/.test(password),
    number: /\d/.test(password),
    special: /[!@#$%^&*()_+\-=\[\]{};':"\\|,.<>\/?]/.test(password)
   };

   // Atualiza indicadores visuais
   $('#req-length').toggleClass('requirement-met', requirements.length);
   $('#req-uppercase').toggleClass('requirement-met', requirements.uppercase);
   $('#req-lowercase').toggleClass('requirement-met', requirements.lowercase);
   $('#req-number').toggleClass('requirement-met', requirements.number);
   $('#req-special').toggleClass('requirement-met', requirements.special);

   // Calcula força da senha
   const score = Object.values(requirements).filter(Boolean).length;
   let strength = '';
   let strengthClass = '';

   if (score < 3) {
    strength = 'Fraca';
    strengthClass = 'strength-weak';
   } else if (score < 5) {
    strength = 'Média';
    strengthClass = 'strength-medium';
   } else {
    strength = 'Forte';
    strengthClass = 'strength-strong';
   }

   $('#password-strength').html(`Força: <span class="${strengthClass}">${strength}</span>`);

   return Object.values(requirements).every(Boolean);
  }

  // Máscaras e validações
  function formatDocument(value) {
   value = value.replace(/\D/g, '');

   if (value.length <= 11) {
    // CPF
    value = value.replace(/(\d{3})(\d)/, '$1.$2');
    value = value.replace(/(\d{3})(\d)/, '$1.$2');
    value = value.replace(/(\d{3})(\d{1,2})$/, '$1-$2');
   } else {
    // CNPJ
    value = value.replace(/^(\d{2})(\d)/, '$1.$2');
    value = value.replace(/^(\d{2})\.(\d{3})(\d)/, '$1.$2.$3');
    value = value.replace(/\.(\d{3})(\d)/, '.$1/$2');
    value = value.replace(/(\d{4})(\d)/, '$1-$2');
   }
   return value;
  }

  function validateCPF(cpf) {
   cpf = cpf.replace(/[^\d]+/g, '');
   if (cpf.length !== 11 || /^(\d)\1+$/.test(cpf)) return false;

   let sum = 0, remainder;
   for (let i = 1; i <= 9; i++) {
    sum += parseInt(cpf.substring(i-1, i)) * (11 - i);
   }
   remainder = (sum * 10) % 11;
   if (remainder === 10 || remainder === 11) remainder = 0;
   if (remainder !== parseInt(cpf.substring(9, 10))) return false;

   sum = 0;
   for (let i = 1; i <= 10; i++) {
    sum += parseInt(cpf.substring(i-1, i)) * (12 - i);
   }
   remainder = (sum * 10) % 11;
   if (remainder === 10 || remainder === 11) remainder = 0;
   if (remainder !== parseInt(cpf.substring(10, 11))) return false;

   return true;
  }

  function validateCNPJ(cnpj) {
   cnpj = cnpj.replace(/[^\d]+/g, '');
   if (cnpj.length !== 14) return false;

   let length = cnpj.length - 2;
   let numbers = cnpj.substring(0, length);
   let digits = cnpj.substring(length);
   let sum = 0;
   let pos = length - 7;

   for (let i = length; i >= 1; i--) {
    sum += numbers.charAt(length - i) * pos--;
    if (pos < 2) pos = 9;
   }

   let result = sum % 11 < 2 ? 0 : 11 - sum % 11;
   if (result !== parseInt(digits.charAt(0))) return false;

   length = length + 1;
   numbers = cnpj.substring(0, length);
   sum = 0;
   pos = length - 7;

   for (let i = length; i >= 1; i--) {
    sum += numbers.charAt(length - i) * pos--;
    if (pos < 2) pos = 9;
   }

   result = sum % 11 < 2 ? 0 : 11 - sum % 11;
   if (result !== parseInt(digits.charAt(1))) return false;

   return true;
  }

  $(document).ready(function() {
   // Máscara de telefone
   $('#telefone').inputmask('(99) 99999-9999');

   // Username só alfanumérico
   $('#usuario').on('input', function() {
    let value = $(this).val().replace(/[^a-zA-Z0-9]/g, '');
    $(this).val(value);
   });

   // Máscara CPF/CNPJ
   $('#cnpj').on('input', function() {
    let value = $(this).val().replace(/\D/g, '');
    if (value.length > 14) value = value.substring(0, 14);
    $(this).val(formatDocument(value));
   });

   // Validação de senha em tempo real
   $('#senha').on('input', function() {
    validatePassword($(this).val());
   });

   // Validação de confirmação de senha
   $('#confirmar_senha').on('input', function() {
    const senha = $('#senha').val();
    const confirmar = $(this).val();

    if (confirmar === '') {
     $('#password-match').html('');
    } else if (senha === confirmar) {
     $('#password-match').html('<span class="strength-strong">Senhas coincidem</span>');
    } else {
     $('#password-match').html('<span class="strength-weak">Senhas não coincidem</span>');
    }
   });

   // Submissão do formulário
   $('#cadastro-button').on('click', function(e) {
    e.preventDefault();

    const dados = {
     nome: $('#nome_completo').val().trim(),
     usuario: $('#usuario').val().trim(),
     email: $('#email').val().trim(),
     telefone: $('#telefone').val().trim(),
     cnpj: $('#cnpj').val().trim(),
     faturamento: $('#faturamento').val(),
     senha: $('#senha').val(),
     confirmar_senha: $('#confirmar_senha').val(),
     termos: $('#concordo_termos').is(':checked')
    };

    // Validações básicas
    if (!dados.nome || !dados.usuario || !dados.email || !dados.telefone || !dados.cnpj || !dados.senha || !dados.confirmar_senha) {
     showToast('Atenção', 'Preencha todos os campos obrigatórios', 'warning');
     return;
    }

    // Validação de termos
    if (!dados.termos) {
     showToast('Atenção', 'Aceite os termos e condições', 'warning');
     return;
    }

    // Validação de senha forte
    if (!validatePassword(dados.senha)) {
     showToast('Erro', 'A senha não atende aos requisitos mínimos de segurança', 'error');
     return;
    }

    // Validação de confirmação de senha
    if (dados.senha !== dados.confirmar_senha) {
     showToast('Erro', 'As senhas não coincidem', 'error');
     return;
    }

    // Validação CPF/CNPJ
    const isValidDoc = dados.cnpj.length <= 14 ? validateCPF(dados.cnpj) : validateCNPJ(dados.cnpj);
    if (!isValidDoc) {
     const docType = dados.cnpj.length <= 14 ? 'CPF' : 'CNPJ';
     showToast('Erro', `${docType} inválido`, 'error');
     return;
    }

    // Desabilita botão
    const $btn = $(this);
    const originalText = $btn.html();
    $btn.prop('disabled', true).html('<i class="bi bi-hourglass-split me-2"></i>Criando conta...');

    // Submissão
    $.ajax({
     url: 'libs/funcoes/valida_cadastro.php',
     type: 'POST',
     contentType: 'application/json',
     data: JSON.stringify(dados),
     dataType: 'json',
     timeout: 15000,
     success: function(result) {
      console.log('JSON recebido:', result);

      if (result.status === 'success' || result.statusCode === 200) {
       showToast('Sucesso', result.message || 'Conta criada com sucesso', 'success');
       setTimeout(() => {
        showToast('Sucesso', 'Redirecionando...', 'success');
        setTimeout(() => {
         window.location.href = 'settings';
        }, 500);
       }, 1000);
      } else {
       // Se o status não for 'success', exibe a mensagem de erro do servidor
       showToast('Erro', result.message || 'Erro desconhecido', 'error');
      }
     },
     error: function(jqXHR, textStatus, errorThrown) {
      console.error('Erro AJAX completo:', {
       status: jqXHR.status,
       statusText: jqXHR.statusText,
       textStatus: textStatus,
       errorThrown: errorThrown,
       responseText: jqXHR.responseText
      });

      // Tenta exibir a mensagem do servidor, mesmo em caso de erro HTTP
      let serverMessage = 'Erro de conexão com o servidor';
      try {
       const errorData = JSON.parse(jqXHR.responseText);
       serverMessage = errorData.message || serverMessage;
      } catch (e) {
       // Se o parse falhar, a mensagem padrão será usada
      }
      
      showToast('Erro', serverMessage, 'error');
     },
     complete: function() {
      $btn.prop('disabled', false).html(originalText);
     }
    });
   });
  });
 </script>
</body>

</html>