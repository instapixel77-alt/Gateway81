<?php
session_start();

// Carrega o autoloader do Composer
require __DIR__ . '/../vendor/autoload.php';

use Dotenv\Dotenv;

// Carrega as variáveis de ambiente
$dotenv = Dotenv::createImmutable(__DIR__ . '/../');
$dotenv->load();

// Conexão com o banco de dados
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

// Verifica se o usuário está logado e tem permissão de administrador
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'ADMIN') {
    header('Location: ../login');
    exit;
}

// Verifica se a ação e os IDs foram passados via GET
if (!isset($_GET['action']) || !isset($_GET['ids'])) {
    // Redireciona de volta para a lista de usuários com uma mensagem de erro
    header('Location: user_list.php?error=Ação ou usuários não especificados.');
    exit;
}

$action = $_GET['action'];
$ids = explode(',', $_GET['ids']);

// Filtra para garantir que todos os IDs são números inteiros
$validIds = array_filter($ids, 'is_numeric');

if (empty($validIds)) {
    header('Location: user_list.php?error=Nenhum usuário válido foi selecionado.');
    exit;
}

$updateValue = null;
$updateColumn = null;

// Define a coluna e o valor de acordo com a ação
switch ($action) {
    case 'ativar_cash_in':
        $updateColumn = 'cash_in_active';
        $updateValue = 1;
        break;
    case 'desativar_cash_in':
        $updateColumn = 'cash_in_active';
        $updateValue = 0;
        break;
    case 'ativar_cash_out':
        $updateColumn = 'cash_out_active';
        $updateValue = 1;
        break;
    case 'desativar_cash_out':
        $updateColumn = 'cash_out_active';
        $updateValue = 0;
        break;
    case 'aprovar_documentos':
        $updateColumn = 'documents_checked';
        $updateValue = 1;
        break;
    default:
        // Ação inválida
        header('Location: user_list.php?error=Ação inválida.');
        exit;
}

// Monta a query SQL
$placeholders = implode(',', array_fill(0, count($validIds), '?'));
$query = "UPDATE users SET {$updateColumn} = ? WHERE id IN ({$placeholders})";

try {
    $stmt = $pdo->prepare($query);
    $bindParams = array_merge([$updateValue], $validIds);
    $stmt->execute($bindParams);

    // Redireciona de volta para a página de usuários com a mensagem de sucesso
    header('Location: user_list.php?success=Ação concluída com sucesso para ' . count($validIds) . ' usuário(s).');
    exit;
} catch (PDOException $e) {
    // Redireciona com mensagem de erro do banco de dados
    header('Location: user_list.php?error=Erro ao atualizar usuários: ' . $e->getMessage());
    exit;
}
?>