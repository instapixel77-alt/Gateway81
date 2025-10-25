<?php
// Função para carregar as variáveis do arquivo .env
function loadEnv($file) {
    if (!file_exists($file)) {
        throw new Exception("Arquivo .env não encontrado!");
    }
    $lines = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        if (strpos(trim($line), '#') === 0) {
            continue;  // Ignorar comentários
        }
        // Verifica se a linha contém a chave e o valor
        if (strpos($line, '=') !== false) {
            list($key, $value) = explode('=', $line, 2);
            $key = trim($key);
            $value = trim($value);
            // Define a variável de ambiente
            putenv("$key=$value");
            $_ENV[$key] = $value;
        }
    }
}

// Função para conectar ao banco de dados
function connectDb() {
    // Garantir que o arquivo .env foi carregado antes
    if (!getenv('DB_HOST') || !getenv('DB_NAME') || !getenv('DB_USER')) {
        throw new Exception("Variáveis de ambiente não encontradas.");
    }
    // Recuperando as variáveis de ambiente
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

// Função para carregar as informações do usuário
function updateUserInfo() {
    // Verifique se o usuário está logado
    if (!isset($_SESSION['user_id'])) {
        return false;
    }
    
    try {
        // Conectar ao banco de dados
        $pdo = connectDb();
        
        // Buscar TODAS as informações do usuário, incluindo 2FA
        $stmt = $pdo->prepare("SELECT * FROM users WHERE id = :user_id");
        $stmt->bindParam(':user_id', $_SESSION['user_id']);
        $stmt->execute();
        
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($user) {
            // Atualizar as informações básicas do usuário na sessão
            $_SESSION['pin'] = $user['pin'] ?? '';
            $_SESSION['name'] = $user['name'];
            $_SESSION['email'] = $user['email'];
            $_SESSION['username'] = $user['username'] ?? '';
            $_SESSION['cnpj'] = $user['cnpj'] ?? '';
            $_SESSION['telefone'] = $user['telefone'] ?? '';
            $_SESSION['documents_checked'] = (int)$user['documents_checked'];
            $_SESSION['balance'] = $user['balance'];
            $_SESSION['role'] = $user['role'];
            
            // IMPORTANTE: Atualizar informações do 2FA
            $_SESSION['two_factor_enabled'] = isset($user['two_factor_enabled']) ? (bool)$user['two_factor_enabled'] : false;
            $_SESSION['two_factor_secret'] = $user['two_factor_secret'] ?? null;
            
            // Log para debug (remova em produção se quiser)
            error_log("updateUserInfo: User ID {$_SESSION['user_id']} - 2FA Status: " . ($_SESSION['two_factor_enabled'] ? 'ENABLED' : 'DISABLED'));
            
            return true;
        }
        
        return false;
        
    } catch (Exception $e) {
        // Log do erro sem quebrar a aplicação
        error_log("Erro updateUserInfo: " . $e->getMessage());
        return false;
    }
}

// Carregar variáveis do arquivo .env
try {
    loadEnv('.env');
} catch (Exception $e) {
    error_log("Erro ao carregar .env: " . $e->getMessage());
}

// Atualizar as informações sempre que o usuário acessar o site
updateUserInfo();
?>