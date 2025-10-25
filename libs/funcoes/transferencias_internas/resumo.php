<?php
session_start();
use Dotenv\Dotenv;
require __DIR__ . '/../../../vendor/autoload.php';
$dotenv = Dotenv::createImmutable(__DIR__ . '/../../../');
$dotenv->load();

function jsonResponse($data) {
    header('Content-Type: application/json');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

try {
    $dbHost = $_ENV['DB_HOST'];
    $dbName = $_ENV['DB_NAME'];
    $dbUser = $_ENV['DB_USER'];
    $dbPass = $_ENV['DB_PASS'];
    $dsn = "mysql:host=$dbHost;dbname=$dbName;charset=utf8mb4";
    $pdo = new PDO($dsn, $dbUser, $dbPass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    jsonResponse([
        'success' => false,
        'message' => 'Erro ao conectar ao banco de dados.',
        'data' => [
            'totalEnviado' => 0, 
            'totalRecebido' => 0, 
            'quantidadeEnviadas' => 0,
            'quantidadeRecebidas' => 0,
            'quantidadeTotal' => 0,
            'saldoTransferencias' => 0
        ]
    ]);
}

if (!isset($_SESSION['user_id'])) {
    jsonResponse([
        'success' => false,
        'message' => 'Usuário não autenticado.',
        'data' => [
            'totalEnviado' => 0, 
            'totalRecebido' => 0, 
            'quantidadeEnviadas' => 0,
            'quantidadeRecebidas' => 0,
            'quantidadeTotal' => 0,
            'saldoTransferencias' => 0
        ]
    ]);
}

// Manter como string já que na tabela é VARCHAR
$user_id = $_SESSION['user_id'];
$startDate = $_GET['start_date'] ?? date('Y-m-d 00:00:00');
$endDate = $_GET['end_date'] ?? date('Y-m-d 23:59:59');

// Validar e ajustar datas se necessário
try {
    $start = new DateTime($startDate);
    $end = new DateTime($endDate);
    
    // Se a data final não tem hora, adicionar fim do dia
    if (strpos($endDate, ' ') === false) {
        $end->setTime(23, 59, 59);
    }
    
    $startDate = $start->format('Y-m-d H:i:s');
    $endDate = $end->format('Y-m-d H:i:s');
} catch (Exception $e) {
    $startDate = date('Y-m-d 00:00:00');
    $endDate = date('Y-m-d 23:59:59');
}

try {
    // Calcular transferências ENVIADAS pelo usuário
    $queryEnviadas = $pdo->prepare("
        SELECT COUNT(id) AS quantidade, COALESCE(SUM(amount), 0) AS total
        FROM transactions
        WHERE user_id = :user_id
          AND type = 'INTERNAL_TRANSFER'
          AND status = 'PAID'
          AND internal = 1
          AND created_at BETWEEN :start_date AND :end_date
    ");
    $queryEnviadas->execute([
        ':user_id' => $user_id,
        ':start_date' => $startDate,
        ':end_date' => $endDate,
    ]);
    $resultEnviadas = $queryEnviadas->fetch(PDO::FETCH_ASSOC);

    // Calcular transferências RECEBIDAS pelo usuário
    $queryRecebidas = $pdo->prepare("
        SELECT COUNT(id) AS quantidade, COALESCE(SUM(amount), 0) AS total
        FROM transactions
        WHERE external_id = :user_id
          AND type = 'INTERNAL_TRANSFER'
          AND status = 'PAID'
          AND internal = 1
          AND created_at BETWEEN :start_date AND :end_date
    ");
    $queryRecebidas->execute([
        ':user_id' => $user_id,
        ':start_date' => $startDate,
        ':end_date' => $endDate,
    ]);
    $resultRecebidas = $queryRecebidas->fetch(PDO::FETCH_ASSOC);

    // Processar resultados
    $totalEnviado = (float)($resultEnviadas['total'] ?? 0);
    $totalRecebido = (float)($resultRecebidas['total'] ?? 0);
    $quantidadeEnviadas = (int)($resultEnviadas['quantidade'] ?? 0);
    $quantidadeRecebidas = (int)($resultRecebidas['quantidade'] ?? 0);
    
    // Calcular totais e saldo
    $quantidadeTotal = $quantidadeEnviadas + $quantidadeRecebidas;
    $saldoTransferencias = $totalRecebido - $totalEnviado;

    jsonResponse([
        'success' => true,
        'message' => 'Dados de resumo carregados com sucesso.',
        'data' => [
            'totalEnviado' => $totalEnviado,
            'totalRecebido' => $totalRecebido,
            'quantidadeEnviadas' => $quantidadeEnviadas,
            'quantidadeRecebidas' => $quantidadeRecebidas,
            'quantidadeTotal' => $quantidadeTotal,
            'saldoTransferencias' => $saldoTransferencias,
            'periodo' => [
                'inicio' => $startDate,
                'fim' => $endDate
            ],
            'formatado' => [
                'totalEnviado' => 'R$ ' . number_format($totalEnviado, 2, ',', '.'),
                'totalRecebido' => 'R$ ' . number_format($totalRecebido, 2, ',', '.'),
                'saldoTransferencias' => ($saldoTransferencias >= 0 ? '+' : '') . 'R$ ' . number_format($saldoTransferencias, 2, ',', '.')
            ]
        ]
    ]);

} catch (PDOException $e) {
    jsonResponse([
        'success' => false,
        'message' => 'Erro ao buscar dados de resumo: ' . $e->getMessage(),
        'data' => [
            'totalEnviado' => 0, 
            'totalRecebido' => 0, 
            'quantidadeEnviadas' => 0,
            'quantidadeRecebidas' => 0,
            'quantidadeTotal' => 0,
            'saldoTransferencias' => 0
        ]
    ]);
}
?>