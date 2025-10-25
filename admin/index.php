<?php
// admin/index.php
// Este arquivo garante que sempre haverá verificação 2FA ao acessar /admin

// Carregar as dependências antes de iniciar a sessão
use Dotenv\Dotenv;
require __DIR__ . '/../vendor/autoload.php';

// Iniciar a sessão
session_start();

// Carregar as variáveis de ambiente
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

// Verificar se o usuário está autenticado
if (!isset($_SESSION['user_id'])) {
    // Não está logado, redirecionar para login NORMAL (não o admin_login.php)
    header('Location: ../login');
    exit;
}

$user_id = $_SESSION['user_id'];

// Consultar o role do usuário
$query = "SELECT role, name, email FROM users WHERE id = :user_id";
$stmt = $pdo->prepare($query);
$stmt->execute([':user_id' => $user_id]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

// Verificar se o usuário é admin
if (!$user || $user['role'] !== 'ADMIN') {
    // Não é admin, redirecionar para página 404
    header('Location: ../404');
    exit;
}

// Marcar que o usuário está logado como admin
$_SESSION['admin_logged_in'] = true;
$_SESSION['user_name'] = $user['name'];
$_SESSION['user_email'] = $user['email'];

// SEMPRE verificar o 2FA ao acessar /admin
// Verificar timeout do 2FA (1 hora)
$two_fa_timeout = 3600; // 1 hora em segundos
$needs_2fa = true; // Por padrão, sempre precisa

// Só não precisa de 2FA se já foi verificado E está dentro do prazo
if (isset($_SESSION['2fa_verified']) && $_SESSION['2fa_verified'] === true) {
    if (isset($_SESSION['2fa_verified_time'])) {
        $time_since_2fa = time() - $_SESSION['2fa_verified_time'];
        
        if ($time_since_2fa <= $two_fa_timeout) {
            // 2FA ainda válido
            $needs_2fa = false;
        } else {
            // 2FA expirou, limpar sessões
            unset($_SESSION['2fa_verified']);
            unset($_SESSION['2fa_verified_time']);
            
            // Log de expiração (opcional)
            error_log("2FA expired for User ID: $user_id after " . round($time_since_2fa / 60) . " minutes");
        }
    } else {
        // Tem 2fa_verified mas não tem timestamp, limpar e forçar novo
        unset($_SESSION['2fa_verified']);
    }
}

// Debug (descomente se necessário)
// error_log("Admin access - User ID: $user_id, Needs 2FA: " . ($needs_2fa ? 'YES' : 'NO'));

if ($needs_2fa) {
    // Precisa de verificação 2FA
    
    // Definir para onde redirecionar após o 2FA
    $_SESSION['redirect_after_2fa'] = 'user_list.php';
    
    // Redirecionar para a verificação 2FA
    header('Location: 2fa_verification.php');
    exit;
} else {
    // 2FA já verificado e dentro do prazo, redirecionar para a lista de usuários
    header('Location: user_list.php');
    exit;
}
?>