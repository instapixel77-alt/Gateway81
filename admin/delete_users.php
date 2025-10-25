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

// Verifica se os IDs foram passados via GET
if (!isset($_GET['ids'])) {
    header('Location: user_list.php?error=Nenhum usuário foi selecionado para exclusão.');
    exit;
}

$ids = explode(',', $_GET['ids']);

// Filtra para garantir que todos os IDs são números inteiros
$validIds = array_filter($ids, 'is_numeric');

if (empty($validIds)) {
    header('Location: user_list.php?error=Nenhum usuário válido foi selecionado para exclusão.');
    exit;
}

// Adiciona os parâmetros de filtro e paginação para redirecionar corretamente
$redirectParams = '';
if (isset($_GET['page'])) {
    $redirectParams .= '&page=' . $_GET['page'];
}
if (isset($_GET['search'])) {
    $redirectParams .= '&search=' . urlencode($_GET['search']);
}
if (isset($_GET['balance_filter'])) {
    $redirectParams .= '&balance_filter=' . urlencode($_GET['balance_filter']);
}
if (isset($_GET['document_filter'])) {
    $redirectParams .= '&document_filter=' . urlencode($_GET['document_filter']);
}

// Monta a query SQL para exclusão
$placeholders = implode(',', array_fill(0, count($validIds), '?'));
$query = "DELETE FROM users WHERE id IN ({$placeholders})";

try {
    $stmt = $pdo->prepare($query);
    $stmt->execute($validIds);

    header('Location: user_list.php?success=Usuário(s) excluído(s) com sucesso.' . $redirectParams);
    exit;
} catch (PDOException $e) {
    header('Location: user_list.php?error=Erro ao excluir usuários: ' . $e->getMessage() . $redirectParams);
    exit;
}
?>