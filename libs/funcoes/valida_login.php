<?php
// Função para carregar as variáveis do arquivo .env
function loadEnv($file) {
    if (!file_exists($file)) {
        throw new Exception("Arquivo .env não encontrado!");
    }
    $lines = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        if (strpos(trim($line), '#') === 0) {
            continue;
        }
        list($key, $value) = explode('=', $line, 2);
        $key = trim($key);
        $value = trim($value);
        putenv("$key=$value");
        $_ENV[$key] = $value;
    }
}

// Função para conectar ao banco de dados
function connectDb() {
    $dbHost = getenv('DB_HOST');
    $dbName = getenv('DB_NAME');
    $dbUser = getenv('DB_USER');
    $dbPass = getenv('DB_PASS');
    try {
        // Conexão PDO com o banco de dados
        $pdo = new PDO("mysql:host=$dbHost;dbname=$dbName", $dbUser, $dbPass);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        return $pdo;
    } catch (PDOException $e) {
        die("Erro ao conectar ao banco de dados: " . $e->getMessage());
    }
}

// Função para validar o usuário e a senha
function validateUser($username, $password) {
    $pdo = connectDb();
    // Prepara a consulta SQL para procurar o usuário
    $stmt = $pdo->prepare("SELECT * FROM users WHERE username = :username");
    $stmt->bindParam(':username', $username);
    $stmt->execute();
    
    // Verifica se o usuário existe
    if ($stmt->rowCount() > 0) {
        // O usuário existe, agora pega a senha armazenada e outros dados
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        $storedPassword = $row['password'];
        
        // Comparando a senha diretamente (sem hash)
        if ($password === $storedPassword) {
            
            // Verifica se tem 2FA ativo
            $has2FA = isset($row['two_factor_enabled']) && 
                      $row['two_factor_enabled'] == 1 && 
                      !empty($row['two_factor_secret']);
            
            if ($has2FA) {
                // Se tem 2FA ativo, não cria sessão ainda
                return json_encode(["statusCode" => 202, "message" => "2FA Required"]);
            }
            
            // Se não tem 2FA, procede com login normal
            // Armazenar dados na sessão
            $_SESSION['user_id'] = $row['id'];
            $_SESSION['username'] = $row['username'];
            $_SESSION['email'] = $row['email'];
            $_SESSION['name'] = $row['name'];
            $_SESSION['cnpj'] = $row['cnpj'];
            $_SESSION['pin'] = $row['pin'];
            $_SESSION['telefone'] = $row['telefone'];
            $_SESSION['documents_checked'] = $row['documents_checked'];
            $_SESSION['balance'] = $row['balance'] ?? 0;
            $_SESSION['role'] = $row['role'] ?? 'USER';
            
            // Adiciona informações do 2FA na sessão
            $_SESSION['two_factor_enabled'] = isset($row['two_factor_enabled']) ? (bool)$row['two_factor_enabled'] : false;
            $_SESSION['two_factor_secret'] = $row['two_factor_secret'] ?? null;
            
            return json_encode(["statusCode" => 200, "message" => "Login realizado"]);
            
        } else {
            // MUDANÇA: Agora retorna statusCode consistente
            return json_encode(["statusCode" => 401, "message" => "Dados inválidos"]);
        }
    } else {
        // Usuário não encontrado
        // MUDANÇA: Agora retorna statusCode consistente
        return json_encode(["statusCode" => 401, "message" => "Dados inválidos"]);
    }
}

// Iniciar a sessão
session_start();

// Carregar as variáveis do arquivo .env
loadEnv(__DIR__ . '/../../.env');

// Receber os dados do formulário via POST
$username = $_POST['usuario'] ?? '';
$password = $_POST['senha'] ?? '';

// Validar o usuário e a senha
$response = validateUser($username, $password);

// Retornar a resposta para o cliente
echo $response;
?>