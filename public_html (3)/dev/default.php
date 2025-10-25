<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>SilverPay API - Documentação Oficial</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Orbitron:wght@400;500;600;700;800&family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.8.1/font/bootstrap-icons.css" rel="stylesheet">
<style>
/* Paleta de Cores e Fontes - Tema NEON ADMIN (Sincronizada - V27) */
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
    --body-bg-rgb: 0, 0, 0; /* RGB para Fundo Absoluto Preto */
    --dark-bg-rgb: 10, 10, 10; /* RGB para Fundo de Cartão/Elemento */
    --light-rgb: 240, 240, 240; /* RGB para o Branco Sujo (text-light) */

    /* --- COMPONENTES --- */
    --form-control-bg: #000000; /* Fundo para campos de formulário - Preto */
    --border-color: rgba(255, 255, 255, 0.05); /* Borda muito suave e escura */
    --menu-bg-color: #0A0A0A; /* Fundo para menus de navegação */
}
  
  * {
  margin: 0;
  padding: 0;
  box-sizing: border-box;
  }
  
  body {
  font-family: 'Poppins', sans-serif !important;
  line-height: 1.6;
  color: var(--text-light) !important;
  background: var(--dark-bg) !important;
  }
  
  h1, h2, h3, h4, h5, h6, .logo {
    font-family: 'Orbitron', sans-serif !important;
  }

  /* Header */
  header {
  background: rgba(26, 26, 48, 0.6);
  color: var(--text-light);
  padding: 1rem 0;
  box-shadow: 0 4px 20px rgba(0,0,0,0.1);
  backdrop-filter: blur(10px);
  border-bottom: 1px solid var(--border-color-neon);
  }
  
  .header-container {
  max-width: 1200px;
  margin: 0 auto;
  padding: 0 20px;
  display: flex;
  justify-content: space-between;
  align-items: center;
  }
  
  .logo {
  font-size: 1.8rem;
  font-weight: 700;
  color: var(--text-light);
  }
  
  .logo span {
  background: linear-gradient(45deg, var(--primary-neon-green), var(--secondary-neon-blue));
  -webkit-background-clip: text;
  -webkit-text-fill-color: transparent;
  background-clip: text;
  }
  
  /* Hero Section */
  .hero {
  background: var(--card-bg);
  color: var(--text-light);
  padding: 5rem 0;
  text-align: center;
  position: relative;
  overflow: hidden;
  border-bottom: 1px solid var(--border-color-neon);
  }
  
  .hero-content {
  position: relative;
  z-index: 1;
  }
  
  .hero h1 {
  font-size: 3rem;
  margin-bottom: 1rem;
  background: linear-gradient(45deg, var(--primary-neon-green), var(--secondary-neon-blue));
  -webkit-background-clip: text;
  -webkit-text-fill-color: transparent;
  background-clip: text;
  }
  
  .hero p {
  font-size: 1.3rem;
  max-width: 700px;
  margin: 0 auto 2.5rem;
  color: var(--text-muted);
  }
  
  .cta-button {
  display: inline-block;
  background: var(--primary-neon-green);
  color: var(--dark-bg);
  padding: 1rem 2rem;
  border-radius: 50px;
  text-decoration: none;
  font-weight: 700;
  transition: all 0.3s ease;
  box-shadow: 0 0 10px rgba(0, 240, 160, 0.6);
  }
  
  .cta-button:hover {
  transform: translateY(-3px);
  background: var(--secondary-neon-blue);
  color: var(--dark-bg);
  box-shadow: 0 0 15px rgba(77, 124, 255, 0.8);
  }
  
  /* Documentation Sections */
  .container {
  max-width: 1200px;
  margin: 0 auto;
  padding: 0 20px;
  }
  
  .section {
  padding: 4rem 0;
  }
  
  .section-title {
  text-align: center;
  margin-bottom: 3rem;
  position: relative;
  }
  
  .section-title h2 {
  font-size: 2.5rem;
  display: inline-block;
  background: var(--dark-bg);
  padding: 0 2rem;
  position: relative;
  z-index: 1;
  color: var(--text-light);
  }
  
  .section-title::after {
  content: "";
  position: absolute;
  top: 50%;
  left: 0;
  right: 0;
  height: 2px;
  background: linear-gradient(90deg, transparent, var(--primary-neon-green), transparent);
  z-index: 0;
  }
  
  /* Card Styles */
  .card {
  background: rgba(26, 26, 48, 0.8);
  border-radius: 12px;
  box-shadow: 0 8px 30px rgba(0,0,0,0.2);
  padding: 2.5rem;
  margin-bottom: 2rem;
  border: 1px solid var(--border-color-neon);
  transition: all 0.3s ease;
  backdrop-filter: blur(5px);
  }
  
  .card:hover {
  transform: translateY(-5px);
  box-shadow: 0 0 20px rgba(0, 240, 160, 0.4);
  }
  
  .card h3 {
  color: var(--secondary-neon-blue);
  margin-bottom: 1.5rem;
  font-size: 1.5rem;
  display: flex;
  align-items: center;
  gap: 0.5rem;
  }
  
  .card h3::before {
  content: "🚀";
  font-size: 1.2rem;
  }
  
  /* Status Badges */
  .status-badge {
  display: inline-block;
  padding: 0.3rem 0.8rem;
  border-radius: 20px;
  font-size: 0.8rem;
  font-weight: 600;
  margin-left: 1rem;
  }
  
  .status-success {
  background: rgba(39, 174, 96, 0.1);
  color: var(--success);
  }
  
  .status-warning {
  background: rgba(243, 156, 18, 0.1);
  color: var(--warning);
  }
  
  .status-error {
  background: rgba(231, 76, 60, 0.1);
  color: var(--error);
  }
  
  /* Code Blocks */
  pre {
  background: var(--dark-bg);
  color: var(--text-light);
  padding: 1.5rem;
  border-radius: 10px;
  overflow-x: auto;
  font-family: 'Fira Code', 'Courier New', monospace;
  font-size: 0.9rem;
  margin: 1.5rem 0;
  position: relative;
  border: 1px solid rgba(0, 240, 160, 0.2);
  }
  
  .copy-btn {
  position: absolute;
  top: 12px;
  right: 12px;
  background: rgba(0, 240, 160, 0.2);
  color: var(--text-light);
  border: 1px solid rgba(0, 240, 160, 0.3);
  padding: 0.4rem 0.8rem;
  border-radius: 6px;
  cursor: pointer;
  font-size: 0.75rem;
  font-weight: 500;
  transition: all 0.2s;
  }
  
  .copy-btn:hover {
  background: var(--primary-neon-green);
  border-color: var(--primary-neon-green);
  transform: translateY(-1px);
  }
  
  /* Tables */
  .table-scroll-container {
  overflow-x: auto;
  margin: 1.5rem 0;
  }
  
  table {
  width: 100%;
  border-collapse: collapse;
  min-width: 600px;
  border-radius: 8px;
  overflow: hidden;
  box-shadow: 0 4px 15px rgba(0,0,0,0.2);
  }
  
  th, td {
  padding: 1rem;
  text-align: left;
  }
  
  th {
  background: var(--secondary-neon-blue);
  color: var(--dark-bg);
  font-weight: 600;
  }
  
  td {
  border-bottom: 1px solid var(--border-color-neon);
  background-color: var(--card-bg);
  }
  
  tr:nth-child(even) td {
  background-color: rgba(77, 124, 255, 0.1);
  }
  
  tr:hover td {
  background-color: rgba(77, 124, 255, 0.2);
  }
  
  /* Highlight Box */
  .highlight-box {
  background: rgba(0, 240, 160, 0.05);
  border: 2px solid rgba(0, 240, 160, 0.2);
  border-radius: 10px;
  padding: 1.5rem;
  margin: 2rem 0;
  }
  
  .highlight-box h4 {
  color: var(--primary-neon-green);
  margin-bottom: 1rem;
  font-size: 1.2rem;
  }
  
  /* Responsive */
  @media (max-width: 768px) {
  .hero h1 {
    font-size: 2.2rem;
  }
  
  .hero p {
    font-size: 1.1rem;
  }
  
  .card {
    padding: 1.8rem;
  }
  }
  
  /* Footer */
  footer {
  background: var(--card-bg);
  color: var(--text-muted);
  padding: 3rem 0 2rem;
  text-align: center;
  border-top: 1px solid var(--border-color-neon);
  }
  
  footer p {
  margin-bottom: 1rem;
  opacity: 0.8;
  }
</style>
</head>
<body>
<header>
  <div class="header-container">
    <div class="logo">SILVER<span>PAY</span></div>
  </div>
</header>

<section class="hero">
  <div class="container">
    <div class="hero-content">
      <h1>API PIX Completa</h1>
      <p>Integre pagamentos e transferências PIX em sua aplicação com nossa API robusta, rápida e segura. Processamento em tempo real com webhooks automáticos.</p>
      <a href="#gerar-pix" class="cta-button">Começar Integração</a>
    </div>
  </div>
</section>

<section id="gerar-pix" class="section">
  <div class="container">
    <div class="section-title">
      <h2>Gerar QRCode PIX</h2>
    </div>
    
    <div class="card">
      <h3>Endpoint Principal</h3>
      <pre>POST https://silverpay.io/v3/pix/qrcode</pre>
    </div>

    <div class="card">
      <h3>Parâmetros Obrigatórios</h3>
      <div class="table-scroll-container">
        <div class="copy-btn" onclick="copyTable('table1')">📋 Copiar</div>
        <table id="table1">
          <thead>
            <tr>
              <th>Parâmetro</th>
              <th>Tipo</th>
              <th>Descrição</th>
              <th>Exemplo</th>
            </tr>
          </thead>
          <tbody>
            <tr>
              <td><strong>client_id</strong></td>
              <td>string</td>
              <td>Identificador único do cliente</td>
              <td>joao_12345</td>
            </tr>
            <tr>
              <td><strong>client_secret</strong></td>
              <td>string</td>
              <td>Chave secreta para autenticação</td>
              <td>abc123def456...</td>
            </tr>
            <tr>
              <td><strong>nome</strong></td>
              <td>string</td>
              <td>Nome completo do pagador</td>
              <td>João Silva Santos</td>
            </tr>
            <tr>
              <td><strong>cpf</strong></td>
              <td>string</td>
              <td>CPF apenas números</td>
              <td>12345678901</td>
            </tr>
            <tr>
              <td><strong>valor</strong></td>
              <td>float</td>
              <td>Valor em reais (formato decimal)</td>
              <td>150.99</td>
            </tr>
            <tr>
              <td><strong>descricao</strong></td>
              <td>string</td>
              <td>Descrição do pagamento</td>
              <td>Pagamento de serviço</td>
            </tr>
            <tr>
              <td><strong>urlnoty</strong></td>
              <td>string</td>
              <td>URL para receber webhooks</td>
              <td>https://seusite.com/webhook</td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>
    
    <div class="card">
      <h3>Exemplo de Implementação (PHP)</h3>
      <pre id="code1">$apiUrl = 'https://silverpay.io/v3/pix/qrcode';

$postData = [
  'client_id' => 'seu_client_id_aqui',
  'client_secret' => 'sua_chave_secreta_aqui',
  'nome' => 'João Silva Santos',
  'cpf' => '12345678901',
  'valor' => 150.99,
  'descricao' => 'Pagamento de serviço premium',
  'urlnoty' => 'https://seusite.com/silverpay_webhook.php'
];

$ch = curl_init($apiUrl);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($postData));
curl_setopt($ch, CURLOPT_HTTPHEADER, [
  'Content-Type: application/x-www-form-urlencoded',
  'User-Agent: SeuApp/1.0'
]);

$response = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

// Processar resposta
$data = json_decode($response, true);

if($httpCode === 200 && isset($data['qrcode'])) {
  echo "✅ QRCode gerado com sucesso!";
  echo "ID da Transação: " . $data['transactionId'];
  echo "QRCode: " . $data['qrcode'];
  echo "Status: " . $data['status'];
} else {
  echo "❌ Erro: " . ($data['message'] ?? 'Erro desconhecido');
}</pre>
      <button class="copy-btn" onclick="copyToClipboard('code1')">📋 Copiar</button>
    </div>

    <div class="card">
      <h3>Respostas da API</h3>
    
      <div class="highlight-box">
        <h4>✅ Sucesso (200 OK)</h4>
        <pre>{
  "transactionId": "4392d1d7e408d3cec04fm1zf3gv7vkq1",
  "status": "PENDING",
  "amount": 150.99,
  "qrcode": "00020126850014br.gov.bcb.pix2563pix.silverpay.io/qr/v3/at/6ed39bf2...",
  "external_id": "68a945c086377"
}</pre>
      </div>
    
      <div class="highlight-box">
        <h4>❌ Erro de Validação (400 Bad Request)</h4>
        <pre>{
  "statusCode": 400,
  "message": "CPF inválido ou parâmetros obrigatórios ausentes",
  "errors": [
    "O campo 'valor' é obrigatório",
    "CPF deve conter apenas números"
  ]
}</pre>
      </div>

      <div class="highlight-box">
        <h4>🔒 Erro de Autenticação (401 Unauthorized)</h4>
        <pre>{
  "statusCode": 401,
  "message": "client_id ou client_secret inválidos"
}</pre>
      </div>
    </div>
  </div>
</section>

<section id="transferir-pix" class="section" style="background: var(--card-bg);">
  <div class="container">
    <div class="section-title">
      <h2>Transferência PIX</h2>
    </div>

    <div class="card">
      <h3>Endpoint para Transferências</h3>
      <pre>POST https://silverpay.io/v3/pix/payment</pre>
    </div>

    <div class="card">
      <h3>Parâmetros Obrigatórios</h3>
      <div class="table-scroll-container">
        <div class="copy-btn" onclick="copyTable('table2')">📋 Copiar</div>
        <table id="table2">
          <thead>
            <tr>
              <th>Parâmetro</th>
              <th>Tipo</th>
              <th>Descrição</th>
              <th>Exemplo</th>
            </tr>
          </thead>
          <tbody>
            <tr>
              <td><strong>client_id</strong></td>
              <td>string</td>
              <td>ID do cliente na API</td>
              <td>maria_98765</td>
            </tr>
            <tr>
              <td><strong>client_secret</strong></td>
              <td>string</td>
              <td>Chave secreta do cliente</td>
              <td>def456ghi789...</td>
            </tr>
            <tr>
              <td><strong>nome</strong></td>
              <td>string</td>
              <td>Nome do remetente</td>
              <td>Maria Silva</td>
            </tr>
            <tr>
              <td><strong>cpf</strong></td>
              <td>string</td>
              <td>CPF do remetente</td>
              <td>98765432100</td>
            </tr>
            <tr>
              <td><strong>valor</strong></td>
              <td>float</td>
              <td>Valor da transferência</td>
              <td>250.75</td>
            </tr>
            <tr>
              <td><strong>chave_pix</strong></td>
              <td>string</td>
              <td>Chave PIX do destinatário</td>
              <td>11970142332</td>
            </tr>
            <tr>
              <td><strong>urlnoty</strong></td>
              <td>string</td>
              <td>URL para notificações</td>
              <td>https://seusite.com/webhook</td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>
    
    <div class="card">
      <h3>Exemplo de Implementação (PHP)</h3>
      <pre id="code2">$apiUrl = 'https://silverpay.io/v3/pix/payment';

$postData = [
  'client_id' => 'maria_98765',
  'client_secret' => 'def456ghi789jkl012mno345pqr678stu901vwx234yz567abc890def123',
  'nome' => 'Maria Silva Santos',
  'cpf' => '98765432100',
  'valor' => 250.75,
  'chave_pix' => '11970142332', // Pode ser CPF, telefone, email ou chave aleatória
  'urlnoty' => 'https://seusite.com/silverpay_webhook.php'
];

$ch = curl_init($apiUrl);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($postData));
curl_setopt($ch, CURLOPT_HTTPHEADER, [
  'Content-Type: application/x-www-form-urlencoded',
  'User-Agent: SeuApp/1.0'
]);

$response = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

// Processar resposta
$data = json_decode($response, true);

if($httpCode === 200 && isset($data[0]['statusCode']) && $data[0]['statusCode'] == 200) {
  echo "✅ Transferência PIX iniciada com sucesso!";
  echo "Mensagem: " . $data[0]['message'];
} else {
  echo "❌ Erro na transferência: " . ($data['message'] ?? 'Erro desconhecido');
}</pre>
      <button class="copy-btn" onclick="copyToClipboard('code2')">📋 Copiar</button>
    </div>

    <div class="card">
      <h3>Respostas da API</h3>
    
      <div class="highlight-box">
        <h4>✅ Transferência Iniciada (200 OK)</h4>
        <pre>{
  "statusCode": 200,
  "message": "Transferência PIX processada com sucesso",
  "transactionId": "798176179"
}]</pre>
      </div>
    
      <div class="highlight-box">
        <h4>❌ Saldo Insuficiente (400 Bad Request)</h4>
        <pre>{
  "statusCode": 400,
  "message": "Saldo insuficiente para realizar a transferência"
}</pre>
      </div>

      <div class="highlight-box">
        <h4>❌ Chave PIX Inválida (400 Bad Request)</h4>
        <pre>{
  "statusCode": 400,
  "message": "Chave PIX inválida ou não encontrada"
}</pre>
      </div>
    </div>
  </div>
</section>
---

<section id="webhooks" class="section">
  <div class="container">
    <div class="section-title">
      <h2>Sistema de Webhooks</h2>
    </div>

    <div class="highlight-box">
      <h4>🔔 Como Funcionam os Webhooks</h4>
      <p>Nossa API envia automaticamente notificações para a URL especificada no parâmetro <strong>urlnoty</strong> sempre que o status de uma transação é alterado. Os webhooks são enviados via <strong>POST</strong> com <strong>Content-Type: application/json</strong>.</p>
    </div>

    <div class="card">
      <h3>Webhook: Pagamento PIX Recebido</h3>
      <p style="margin-bottom: 1.5rem;">Enviado quando um pagamento PIX é confirmado e processado com sucesso:</p>
    
      <div class="highlight-box">
        <h4>📥 Payload Completo</h4>
        <pre id="code3">{
  "transactionType": "RECEIVEPIX",
  "transactionId": "a502e53d7e7d7c8afd0fmenrr80g57h0",
  "external_id": "68a945c086377",
  "amount": 150.99,
  "paymentType": "PIX",
  "status": "PAID",
  "dateApproval": "2025-08-23 04:38:39",
  "creditParty": {
    "name": "João Silva Santos",
    "email": "joao@email.com",
    "taxId": "12345678901"
  },
  "debitParty": {
    "bank": "SilverPay Pagamentos TLDA",
    "taxId": "59.667.922/0001-08"
  }
}</pre>
        <button class="copy-btn" onclick="copyToClipboard('code3')">📋 Copiar</button>
      </div>
    </div>

    <div class="card">
      <h3>Webhook: Transferência PIX Concluída</h3>
      <p style="margin-bottom: 1.5rem;">Enviado quando uma transferência PIX é processada:</p>
    
      <div class="highlight-box">
        <h4>📤 Payload Completo</h4>
        <pre id="code4">{
  "transactionType": "PAYMENT",
  "transactionId": "798176179",
  "external_id": "e3ac10e77397a1516b1e273a01d4rxp67",
  "amount": 250.75,
  "paymentType": "PIX",
  "dateApproval": "2025-08-23 15:45:22",
  "statusCode": {
    "statusId": 1,
    "description": "Transferência concluída com sucesso"
  }
}</pre>
        <button class="copy-btn" onclick="copyToClipboard('code4')">📋 Copiar</button>
      </div>
    </div>

    <div class="card">
      <h3>Exemplo: Processamento do Webhook (PHP)</h3>
      <pre id="code5">&lt;?php
// Arquivo: silverpay_webhook.php

// Receber dados do webhook
$input = file_get_contents('php://input');
$data = json_decode($input, true);

// Verificar se os dados foram recebidos corretamente
if (!$data) {
  http_response_code(400);
  die('Dados inválidos');
}

// Log para debug (opcional)
file_put_contents('webhook_log.txt',
  date('Y-m-d H:i:s') . " - " . $input . PHP_EOL,
  FILE_APPEND
);

// Processar baseado no tipo de transação
switch ($data['transactionType']) {
  case 'RECEIVEPIX':
    if ($data['status'] === 'PAID') {
      // Pagamento confirmado - liberar produto/serviço
      $transactionId = $data['transactionId'];
      $amount = $data['amount'];
      $external_id = $data['external_id'];
    
      // Sua lógica aqui: atualizar banco, liberar acesso, etc.
      liberarProduto($external_id, $amount);
    
      echo "Pagamento processado: R$ " . number_format($amount, 2, ',', '.');
    }
    break;
  
  case 'PAYMENT':
    if ($data['statusCode']['statusId'] == 1) {
      // Transferência concluída com sucesso
      $transactionId = $data['transactionId'];
      $amount = $data['amount'];
    
      // Sua lógica aqui: atualizar saldo, notificar usuário, etc.
      confirmarTransferencia($transactionId, $amount);
    
      echo "Transferência concluída: R$ " . number_format($amount, 2, ',', '.');
    }
    break;
}

function liberarProduto($external_id, $amount) {
  // Exemplo: conectar ao banco e atualizar status do pedido
  // $pdo = new PDO("mysql:host=localhost;dbname=loja", $user, $pass);
  // $stmt = $pdo->prepare("UPDATE pedidos SET status = 'pago' WHERE external_id = ?");
  // $stmt->execute([$external_id]);
}

function confirmarTransferencia($transactionId, $amount) {
  // Exemplo: atualizar histórico de transferências
  // $pdo = new PDO("mysql:host=localhost;dbname=app", $user, $pass);
  // $stmt = $pdo->prepare("UPDATE transferencias SET status = 'concluida' WHERE transaction_id = ?");
  // $stmt->execute([$transactionId]);
}

// Sempre retornar 200 para confirmar recebimento
http_response_code(200);
echo "OK";
?&gt;</pre>
      <button class="copy-btn" onclick="copyToClipboard('code5')">📋 Copiar</button>
    </div>

    <div class="highlight-box">
      <h4>⚠️ Importantes Considerações de Segurança</h4>
      <ul style="margin-top: 1rem;">
      <li><strong>Sempre validar</strong> os dados recebidos antes de processar.</li>
      <li><strong>Retornar HTTP 200</strong> para confirmar o recebimento do webhook. Qualquer outro código HTTP fará com que a API reenvie a notificação.</li>
      <li><strong>Implementar uma fila</strong> de processamento para evitar gargalos em alto volume de requisições.</li>
      </ul>
    </div>
  </div>
</section>
---

<section id="suporte" class="section">
  <div class="container">
    <div class="section-title">
      <h2>Suporte e Contato</h2>
    </div>
    <div class="card" style="text-align: center;">
      <p style="font-size: 1.1rem;">Precisa de ajuda ou encontrou algum problema? Entre em contato conosco através dos seguintes canais:</p>
      <ul style="list-style: none; padding: 0; margin-top: 2rem;">
      <li style="margin-bottom: 1rem;"><a href="mailto:suporte@silverpay.io" style="color: var(--primary-neon-green); text-decoration: none; font-weight: 600; font-size: 1.2rem;">📧 suporte@silverpay.io</a></li>
      <li><a href="https://t.me/silverpay_support" target="_blank" style="color: var(--primary-neon-green); text-decoration: none; font-weight: 600; font-size: 1.2rem;"></a></li>
      </ul>
    </div>
  </div>
</section>

<footer>
  <div class="container">
    <div class="logo" style="margin-bottom: 1rem; font-size: 1.8rem;">SILVER<span>PAY</span></div>
    <p>&copy; 2025 SilverPay. Todos os direitos reservados.</p>
  </div>
</footer>

<script>
  function copyToClipboard(id) {
    const code = document.getElementById(id).textContent;
    navigator.clipboard.writeText(code).then(() => {
    alert('Código copiado para a área de transferência!');
    }).catch(err => {
    alert('Erro ao copiar: ' + err);
    });
  }

  function copyTable(id) {
    const table = document.getElementById(id);
    let tableText = "";

    // Get table headers
    const headers = table.querySelectorAll('th');
    headers.forEach(header => {
    tableText += header.textContent + "\t";
    });
    tableText += "\n";

    // Get table rows
    const rows = table.querySelectorAll('tr');
    for (let i = 1; i < rows.length; i++) {
    const cells = rows[i].querySelectorAll('td');
    cells.forEach(cell => {
      tableText += cell.textContent + "\t";
    });
    tableText += "\n";
    }

    navigator.clipboard.writeText(tableText).then(() => {
    alert('Tabela copiada para a área de transferência!');
    }).catch(err => {
    alert('Erro ao copiar tabela: ' + err);
    });
  }
</script>
</body>
</html>