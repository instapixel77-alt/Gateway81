<?php
// Força exibição de erros para debug
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Inicia sessão
session_start();

// Função de log simples e robusta
function logCadastro($message) {
  $logFile = __DIR__ . '/cadastro_debug.log';
  $timestamp = date('[Y-m-d H:i:s]');
  $logMessage = "$timestamp [CADASTRO] $message" . PHP_EOL;

  // Força a escrita do log
  file_put_contents($logFile, $logMessage, FILE_APPEND | LOCK_EX);
}

// Log inicial
logCadastro('=== INICIO CADASTRO ===');
logCadastro('Method: ' . $_SERVER['REQUEST_METHOD']);

// Headers para JSON
header('Content-Type: application/json');

// Verifica método
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
  logCadastro('ERRO: Método não é POST');
  http_response_code(405);
  echo json_encode(['status' => 'error', 'message' => 'Método não permitido']);
  exit;
}

// Le dados da requisição
$input = file_get_contents('php://input');
logCadastro('Input raw: ' . $input);

$data = json_decode($input, true);
if ($data === null) {
  logCadastro('ERRO: JSON inválido - ' . json_last_error_msg());
  http_response_code(400);
  echo json_encode(['status' => 'error', 'message' => 'Dados JSON inválidos']);
  exit;
}

logCadastro('Dados recebidos: ' . json_encode($data));

// Função para carregar .env
function loadEnv($file) {
  logCadastro("Carregando .env: $file");

  if (!file_exists($file)) {
    logCadastro("ERRO: .env não encontrado");
    throw new Exception("Arquivo .env não encontrado!");
  }

  $lines = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
  foreach ($lines as $line) {
    if (strpos(trim($line), '#') === 0) continue;

    if (strpos($line, '=') !== false) {
      list($key, $value) = explode('=', $line, 2);
      $key = trim($key);
      $value = trim($value);
      putenv("$key=$value");
      $_ENV[$key] = $value;
    }
  }

  logCadastro('.env carregado com sucesso');
}

// Função de validação de senha forte
function validateStrongPassword($senha) {
  if (strlen($senha) < 8) return 'A senha deve ter pelo menos 8 caracteres.';
  if (!preg_match('/[A-Z]/', $senha)) return 'A senha deve conter pelo menos uma letra maiúscula.';
  if (!preg_match('/[a-z]/', $senha)) return 'A senha deve conter pelo menos uma letra minúscula.';
  if (!preg_match('/\d/', $senha)) return 'A senha deve conter pelo menos um número.';
  if (!preg_match('/[!@#$%^&*()_+\-=\[\]{};\':"\\|,.<>\/?]/', $senha)) return 'A senha deve conter pelo menos um caractere especial.';
  return true;
}

try {
  // Carrega .env
  loadEnv('../../.env');

  // Extrai dados e converte username para minúsculo
  $nome = $data['nome'] ?? '';
  $email = $data['email'] ?? '';
  $telefone = $data['telefone'] ?? '';
  $username = strtolower($data['usuario'] ?? '');
  $cnpj = $data['cnpj'] ?? '';
  $senha = $data['senha'] ?? '';
  $confirmarSenha = $data['confirmar_senha'] ?? '';
  $faturamento = $data['faturamento'] ?? '';
  $termos = $data['termos'] ?? false;

  logCadastro("Processando cadastro para: $username ($email)");

  // Validações básicas
  if (empty($nome) || empty($email) || empty($username) || empty($senha)) {
    throw new Exception('Preencha todos os campos obrigatórios.');
  }

  if (!$termos) {
    throw new Exception('Você deve aceitar os termos e condições.');
  }

  if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    throw new Exception('Email inválido.');
  }

  // Validação de senha forte
  $senhaValidacao = validateStrongPassword($senha);
  if ($senhaValidacao !== true) {
    throw new Exception($senhaValidacao);
  }

  if ($senha !== $confirmarSenha) {
    throw new Exception('As senhas não coincidem.');
  }

  logCadastro('Validações básicas: OK');

  // Conecta ao banco
  $dbHost = getenv('DB_HOST');
  $dbName = getenv('DB_NAME');
  $dbUser = getenv('DB_USER');
  $dbPass = getenv('DB_PASS');

  logCadastro("Conectando ao banco: $dbHost/$dbName");

  $pdo = new PDO("mysql:host=$dbHost;dbname=$dbName;charset=utf8", $dbUser, $dbPass);
  $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

  logCadastro('Conexão estabelecida');

  // --- VERIFICAÇÃO DE DUPLICIDADE (AGORA CASE-INSENSITIVE PARA USERNAME) ---
  $stmt = $pdo->prepare("SELECT username, email, cnpj, telefone FROM users WHERE username = ? OR email = ? OR cnpj = ? OR telefone = ? LIMIT 1");
  $stmt->execute([$username, $email, $cnpj, $telefone]);
  $existingUser = $stmt->fetch(PDO::FETCH_ASSOC);

  if ($existingUser) {
    if ($existingUser['username'] === $username) {
      throw new Exception('Este nome de usuário já está em uso. Por favor, escolha outro.');
    }
    if ($existingUser['email'] === $email) {
      throw new Exception('Este e-mail já está em uso.');
    }
    if ($existingUser['cnpj'] === $cnpj) {
      throw new Exception('Este CNPJ/CPF já está registrado.');
    }
    if ($existingUser['telefone'] === $telefone) {
      throw new Exception('Este número de telefone já está registrado.');
    }
  }

  logCadastro('Verificação de duplicidade: OK');

  // Gera ID único
  $id = random_int(10000000, 99999999);
  logCadastro("ID gerado: $id");

  // Insere usuário
  $stmt = $pdo->prepare("
    INSERT INTO users (
      id, username, password, name, email, telefone, cnpj, faturamento,
      balance, role, documents_checked,
      two_factor_enabled, two_factor_secret, pin
    ) VALUES (
      ?, ?, ?, ?, ?, ?, ?, ?,
      0, 'USER', 0,
      0, NULL, ''
    )
  ");

  // --- ALTERAÇÃO AQUI: Salva a senha em texto puro para teste ---
  $senhaHash = $senha;
  // A versão segura seria: $senhaHash = password_hash($senha, PASSWORD_BCRYPT);

  $result = $stmt->execute([
    $id, $username, $senhaHash, $nome, $email,
    $telefone, $cnpj, $faturamento
  ]);

  if (!$result) {
    throw new Exception('Erro ao inserir usuário no banco');
  }

  logCadastro('Usuário inserido com sucesso');

  // Cria sessão automática
  $_SESSION['user_id'] = $id;
  $_SESSION['username'] = $username;
  $_SESSION['email'] = $email;
  $_SESSION['name'] = $nome;
  $_SESSION['cnpj'] = $cnpj;
  $_SESSION['pin'] = '';
  $_SESSION['telefone'] = $telefone;
  $_SESSION['documents_checked'] = 0;
  $_SESSION['balance'] = 0;
  $_SESSION['role'] = 'USER';
  $_SESSION['two_factor_enabled'] = false;
  $_SESSION['two_factor_secret'] = null;

  logCadastro('Sessão criada automaticamente');
  logCadastro('=== CADASTRO CONCLUÍDO COM SUCESSO ===');

  // Resposta de sucesso
  echo json_encode([
    'status' => 'success',
    'statusCode' => 200,
    'message' => 'Cadastro realizado com sucesso'
  ]);

} catch (Exception $e) {
  logCadastro('ERRO: ' . $e->getMessage());
  logCadastro('=== CADASTRO FALHOU ===');

  http_response_code(400);
  echo json_encode([
    'status' => 'error',
    'message' => $e->getMessage()
  ]);
}
?>