<?php
session_start();
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST');
header('Access-Control-Allow-Headers: Content-Type');

// Apenas aceitar POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
  http_response_code(405);
  echo json_encode(['error' => 'Método não permitido']);
  exit;
}

// Carrega as variáveis de ambiente
use Dotenv\Dotenv;
require __DIR__ . '/vendor/autoload.php';
$dotenv = Dotenv::createImmutable(__DIR__ . '/');
$dotenv->load();

// Configurações do banco de dados
$dbHost = $_ENV['DB_HOST'] ?? 'localhost';
$dbName = $_ENV['DB_NAME'] ?? 'your_database';
$dbUser = $_ENV['DB_USER'] ?? 'your_user';
$dbPass = $_ENV['DB_PASS'] ?? 'your_password';

try {
  $dsn = "mysql:host=$dbHost;dbname=$dbName;charset=utf8mb4";
  $pdo = new PDO($dsn, $dbUser, $dbPass);
  $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
  $pdo->exec("SET time_zone = '+00:00'");
} catch (PDOException $e) {
  error_log("Erro de conexão com o banco de dados em api_forgot_password.php: " . $e->getMessage());
  http_response_code(500);
  echo json_encode(['error' => 'Erro interno do servidor']);
  exit;
}

date_default_timezone_set('America/Sao_Paulo');

// Obter dados JSON do POST
$input = json_decode(file_get_contents('php://input'), true);
$emailOrUsername = trim($input['email_or_username'] ?? '');

if (empty($emailOrUsername)) {
  http_response_code(400);
  echo json_encode(['error' => 'Por favor, insira seu usuário ou e-mail.']);
  exit;
}

// Buscar usuário
$stmt = $pdo->prepare("SELECT id, email FROM users WHERE email = ? OR username = ? LIMIT 1");
$stmt->execute([$emailOrUsername, $emailOrUsername]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

$genericSuccess = "Se o seu e-mail estiver cadastrado, você receberá um link de redefinição de senha em breve.";

if ($user) {
  $user_id = $user['id'];
  $user_email = $user['email'];
 
  // Verificar rate limiting
  $stmt = $pdo->prepare("SELECT UNIX_TIMESTAMP(created_at) as created_timestamp FROM password_resets WHERE user_id = ? AND created_at > DATE_SUB(NOW(), INTERVAL 30 SECOND) ORDER BY created_at DESC LIMIT 1");
  $stmt->execute([$user_id]);
  $recent_request = $stmt->fetch(PDO::FETCH_ASSOC);
 
  if ($recent_request) {
    $time_diff = time() - $recent_request['created_timestamp'];
    $time_remaining = 30 - $time_diff;
   
    if ($time_remaining > 0 && $time_remaining <= 30) {
      http_response_code(429); // Too Many Requests
      echo json_encode([
        'error' => "Aguarde {$time_remaining} segundos antes de solicitar um novo link de redefinição.",
        'rate_limit' => true,
        'time_remaining' => $time_remaining
      ]);
      exit;
    }
  }
 
  // Gerar token
  $token = bin2hex(random_bytes(32));
  $expires_at = date('Y-m-d H:i:s', strtotime('+1 hour'));
 
  // Converter para UTC
  $datetime_local = new DateTime($expires_at, new DateTimeZone(date_default_timezone_get()));
  $datetime_utc = $datetime_local->setTimezone(new DateTimeZone('UTC'));
  $expires_at_utc = $datetime_utc->format('Y-m-d H:i:s');
 
  // Salvar no banco
  $pdo->prepare("DELETE FROM password_resets WHERE user_id = ?")->execute([$user_id]);
  $pdo->prepare("INSERT INTO password_resets (user_id, token, expires_at, created_at) VALUES (?, ?, ?, NOW())")->execute([$user_id, $token, $expires_at_utc]);
 
  // Preparar email
  $resetLink = "https://{$_SERVER['HTTP_HOST']}/reset_password.php?token={$token}";
  $mailFromName = $_ENV['MAIL_FROM_NAME'] ?? 'Silver Pay';
  $mailFromEmail = $_ENV['MAIL_FROM_EMAIL'] ?? 'noreply@silverpay.io';
 
  $emailHtml = '<!DOCTYPE html>
<html lang="pt-br">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Redefinição de Senha - Silver Pay</title>
  <style>
    body{font-family:"Poppins",sans-serif;background:linear-gradient(135deg,#0A0A1E 0%,#1A1A30 100%);color:#E0E0E0;margin:0;padding:20px}
    .container{max-width:600px;margin:0 auto;background:#1A1A30;border-radius:16px;border:1px solid #444466;overflow:hidden}
    .header{background:linear-gradient(90deg,#4D7CFF,#00F0A0);padding:30px;text-align:center;color:#0A0A1E}
    .logo{font-family:"Orbitron",sans-serif;font-size:28px;font-weight:700;margin-bottom:10px}
    .subtitle{font-size:14px;opacity:0.8}
    .content{padding:40px 30px}
    .greeting{font-size:18px;color:#00F0A0;margin-bottom:20px;font-weight:600}
    .message{font-size:16px;margin-bottom:30px;line-height:1.7; color:#E0E0E0;}
    .cta{text-align:center;margin:40px 0}
    .button{display:inline-block;background:linear-gradient(90deg,#4D7CFF,#00F0A0);color:#0A0A1E!important;text-decoration:none;padding:16px 32px;border-radius:12px;font-weight:600;text-transform:uppercase;letter-spacing:0.5px}
    .security{background:rgba(166,83,248,0.1);border-left:4px solid #A653F8;padding:20px;margin:30px 0;border-radius:8px; color:#E0E0E0;}
    .security-title{color:#A653F8;font-weight:600;margin-bottom:10px}
    .footer{background:#0A0A1E;padding:30px;text-align:center;border-top:1px solid #444466;font-size:14px;color:#8888AA}
    .link{color:#00F0A0!important;text-decoration:none}
    @media (max-width:600px){body{padding:10px}.content{padding:20px}.button{padding:14px 28px}}
  </style>
</head>
<body>
  <div class="container">
    <div class="header">
      <div class="logo">Silver Pay</div>
      <div class="subtitle">Gateway de Pagamentos pix </div>
    </div>
    <div class="content">
      <div class="greeting">Olá!</div>
      <div class="message">
        Recebemos uma solicitação para <strong>redefinir a senha</strong> da sua conta Silver Pay.
        Se você fez esta solicitação, clique no botão abaixo para criar uma nova senha segura.
      </div>
      <div class="cta">
        <a href="' . htmlspecialchars($resetLink) . '" class="button">Redefinir Minha Senha</a>
      </div>
      <div class="security">
        <div class="security-title">🔒 Informações de Segurança</div>
        <div>
          • Este link é válido por <strong>1 hora</strong><br>
          • Use apenas se você solicitou a redefinição<br>
          • Nunca compartilhe este link com terceiros
        </div>
      </div>
      <div class="message">
        <strong>Não solicitou esta redefinição?</strong><br>
        Se não foi você, pode ignorar este e-mail com segurança. Sua senha atual permanecerá inalterada.
      </div>
    </div>
    <div class="footer">
      <strong>Silver Pay</strong> - Facilitando seus pagamentos com segurança<br>
      Visite: <a href="https://silverpay.io" class="link">silverpay.io</a><br>
      © ' . date('Y') . ' Silver Pay. Todos os direitos reservados.
    </div>
  </div>
</body>
</html>';

  $headers = "MIME-Version: 1.0\r\nContent-type:text/html;charset=UTF-8\r\nFrom: {$mailFromName} <{$mailFromEmail}>\r\nReply-To: {$mailFromEmail}";
 
  try {
    $mailSent = mail($user_email, "Redefinição de Senha - {$mailFromName}", $emailHtml, $headers);
   
    if ($mailSent) {
      echo json_encode(['success' => true, 'message' => $genericSuccess]);
    } else {
      error_log("Falha ao enviar email de redefinição para: {$user_email}");
      http_response_code(500);
      echo json_encode(['error' => 'Não foi possível enviar o e-mail. Tente novamente mais tarde.']);
    }
  } catch (Exception $e) {
    error_log("Erro ao enviar email: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Erro interno ao enviar e-mail.']);
  }
} else {
  // Usuário não existe, mas retorna sucesso por segurança
  echo json_encode(['success' => true, 'message' => $genericSuccess]);
}
?>