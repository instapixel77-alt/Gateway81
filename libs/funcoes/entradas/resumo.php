<?php

session_start();

use Dotenv\Dotenv;

require __DIR__ . '/../../../vendor/autoload.php';

$dotenv = Dotenv::createImmutable(__DIR__ . '/../../../');
$dotenv->load();

// Função para retornar a resposta JSON
function jsonResponse($data) {
    header('Content-Type: application/json');
    echo json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

try {
    $dbHost = $_ENV['DB_HOST'];
    $dbName = $_ENV['DB_NAME'];
    $dbUser = $_ENV['DB_USER'];
    $dbPass = $_ENV['DB_PASS'];

    $dsn = "mysql:host=$dbHost;dbname=$dbName;charset=utf8";
    $pdo = new PDO($dsn, $dbUser, $dbPass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    jsonResponse([
        'success' => false,
        'message' => 'Erro ao conectar ao banco de dados: ' . $e->getMessage(),
        'data' => [
            'quantidadeTransacoes' => 0,
            'totalConfirmado' => 0,
            'totalTaxas' => 0,
            'ticketMedio' => 0
        ]
    ]);
}

// Validar sessão do usuário
if (!isset($_SESSION['user_id'])) {
    jsonResponse([
        'success' => false,
        'message' => 'Usuário não autenticado.',
        'data' => [
            'quantidadeTransacoes' => 0,
            'totalConfirmado' => 0,
            'totalTaxas' => 0,
            'ticketMedio' => 0
        ]
    ]);
}

$user_id = $_SESSION['user_id'];

// Parâmetros de data enviados pelo AJAX do front-end
$start_date = $_GET['start_date'] ?? null;
$end_date = $_GET['end_date'] ?? null;

// Se as datas não foram passadas, use o dia de hoje
if (!$start_date || !$end_date) {
    $start_date = date('Y-m-d 00:00:00');
    $end_date = date('Y-m-d 23:59:59');
}

// Cláusula WHERE base
$whereClause = "
    WHERE user_id = :user_id
      AND type = 'DEPOSIT'
      AND created_at BETWEEN :start_date AND :end_date
      AND (internal IS NULL OR internal != 1)
";

$params = [
    ':user_id' => $user_id,
    ':start_date' => $start_date,
    ':end_date' => $end_date
];

try {
    // 1. Contar pagamentos gerados (status 'PENDING' e 'PAID')
    $queryQtd = $pdo->prepare("SELECT COUNT(id) FROM transactions $whereClause AND status IN ('PENDING', 'PAID')");
    $queryQtd->execute($params);
    $quantidadeTransacoes = $queryQtd->fetchColumn();

    // 2. Calcular total de pagamentos confirmados (status 'PAID')
    $queryTotalConfirmado = $pdo->prepare("SELECT SUM(amount) FROM transactions $whereClause AND status = 'PAID'");
    $queryTotalConfirmado->execute($params);
    $totalConfirmado = $queryTotalConfirmado->fetchColumn() ?? 0;

    // 3. Calcular total de taxas de entradas (status 'PAID')
    $queryTotalTaxas = $pdo->prepare("SELECT SUM(tax) FROM transactions $whereClause AND status = 'PAID'");
    $queryTotalTaxas->execute($params);
    $totalTaxas = $queryTotalTaxas->fetchColumn() ?? 0;

    // 4. Calcular ticket médio (total de confirmados / quantidade de confirmados)
    $queryQtdConfirmados = $pdo->prepare("SELECT COUNT(id) FROM transactions $whereClause AND status = 'PAID'");
    $queryQtdConfirmados->execute($params);
    $qtdConfirmados = $queryQtdConfirmados->fetchColumn();

    $ticketMedio = ($qtdConfirmados > 0) ? $totalConfirmado / $qtdConfirmados : 0;

    // Retornar a resposta JSON de sucesso
    jsonResponse([
        'success' => true,
        'message' => 'Dados carregados com sucesso.',
        'data' => [
            'quantidadeTransacoes' => $quantidadeTransacoes,
            'totalConfirmado' => round($totalConfirmado, 2),
            'totalTaxas' => round($totalTaxas, 2),
            'ticketMedio' => round($ticketMedio, 2)
        ]
    ]);

} catch (PDOException $e) {
    // Retornar uma resposta JSON de erro em caso de falha na consulta
    jsonResponse([
        'success' => false,
        'message' => 'Erro ao buscar dados de resumo: ' . $e->getMessage(),
        'data' => [
            'quantidadeTransacoes' => 0,
            'totalConfirmado' => 0,
            'totalTaxas' => 0,
            'ticketMedio' => 0
        ]
    ]);
}