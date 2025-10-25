<?php
session_start();

use Dotenv\Dotenv;

require __DIR__ . '/../../../vendor/autoload.php';

$dotenv = Dotenv::createImmutable(__DIR__ . '/../../../');
$dotenv->load();

try {
    // Obter variáveis do .env
    $dbHost = $_ENV['DB_HOST'];
    $dbName = $_ENV['DB_NAME'];
    $dbUser = $_ENV['DB_USER'];
    $dbPass = $_ENV['DB_PASS'];

    $dsn = "mysql:host=$dbHost;dbname=$dbName;charset=utf8";
    $pdo = new PDO($dsn, $dbUser, $dbPass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    jsonResponse(['error' => 'Erro ao conectar ao banco de dados: ' . $e->getMessage()]);
}

// Função para retornar a resposta JSON
function jsonResponse($data) {
    header('Content-Type: application/json');
    echo json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

// Capturar parâmetros da URL
$data_inicial = $_GET['data_inicial'] ?? null;
$data_final = $_GET['data_final'] ?? null;

// Validar sessão do usuário
if (!isset($_SESSION['user_id'])) {
    jsonResponse(['error' => 'Usuário não autenticado.']);
}

$user_id = $_SESSION['user_id']; // Manter como string (VARCHAR na tabela)

// Validar e processar os parâmetros `data_inicial` e `data_final`
if (!$data_inicial) {
    jsonResponse(['error' => 'O parâmetro data_inicial é obrigatório.']);
}

$data_inicial = urldecode($data_inicial);

// Ajustar o formato para incluir hora no início do dia
$data_inicial .= ' 00:00:00';

// Verificar se `data_final` foi passado, caso contrário usar o final do dia de `data_inicial`
if (!$data_final) {
    $data_final = substr($data_inicial, 0, 10) . ' 23:59:59';
} else {
    $data_final = urldecode($data_final . ' 23:59:59'); // Garantir o final do dia
}

// Validar formato de `data_inicial` e `data_final`
if (!strtotime($data_inicial) || !strtotime($data_final)) {
    jsonResponse(['error' => 'Os parâmetros de data estão no formato incorreto.']);
}

// CORREÇÃO: Consultar ENTRADAS (transferências que EU RECEBI - onde sou o external_id)
$queryEntradas = $pdo->prepare("
    SELECT 
        t.id AS pix_id,
        t.created_at AS data_solicitacao,
        t.confirmed_date AS data_confirmacao,
        t.end2end AS endToEndId,
        t.descricao AS descricao_cliente,
        t.amount AS valor,
        t.tax AS taxa,
        CASE 
            WHEN t.status = 'PAID' THEN 1 
            ELSE 0 
        END AS status,
        u_origem.name AS nome_origem,
        u_origem.username AS username_origem,
        t.user_id AS user_origem_id,
        t.external_id AS user_destino_id
    FROM transactions t
    LEFT JOIN users u_origem ON u_origem.id = t.user_id
    WHERE t.created_at >= :start AND t.created_at <= :end
    AND t.external_id = :user_id
    AND t.internal = '1'
    AND t.type = 'INTERNAL_TRANSFER'
    AND t.status = 'PAID'
    ORDER BY t.created_at DESC
");

$queryEntradas->bindValue(':start', $data_inicial);
$queryEntradas->bindValue(':end', $data_final);
$queryEntradas->bindValue(':user_id', $user_id, PDO::PARAM_STR);
$queryEntradas->execute();

$entradas = $queryEntradas->fetchAll(PDO::FETCH_ASSOC);

// CORREÇÃO: Consultar SAÍDAS (transferências que EU ENVIEI - onde sou o user_id)
// IMPORTANTE: user_id deve ser o remetente, external_id deve ser o destinatário
$querySaidas = $pdo->prepare("
    SELECT 
        t.id AS pix_id,
        t.created_at AS data_solicitacao,
        t.confirmed_date AS data_confirmacao,
        t.end2end AS endToEndId,
        t.descricao AS descricao_cliente,
        t.amount AS valor,
        t.tax AS taxa,
        CASE 
            WHEN t.status = 'PAID' THEN 1 
            ELSE 0 
        END AS status,
        u_destino.name AS nome_destino,
        u_destino.username AS username_destino,
        t.user_id AS user_origem_id,
        t.external_id AS user_destino_id
    FROM transactions t
    LEFT JOIN users u_destino ON u_destino.id = t.external_id
    WHERE t.created_at >= :start AND t.created_at <= :end
    AND t.user_id = :user_id
    AND t.external_id != :user_id
    AND t.internal = '1'
    AND t.type = 'INTERNAL_TRANSFER'
    AND t.status = 'PAID'
    ORDER BY t.created_at DESC
");

$querySaidas->bindValue(':start', $data_inicial);
$querySaidas->bindValue(':end', $data_final);
$querySaidas->bindValue(':user_id', $user_id, PDO::PARAM_STR);
$querySaidas->execute();

$saidas = $querySaidas->fetchAll(PDO::FETCH_ASSOC);

// Inicializar contadores
$totalTransferenciasRecebidas = 0;
$totalTransferenciasEnviadas = 0;
$transferenciasConfirmadasRecebidas = 0;
$transferenciasConfirmadasEnviadas = 0;

// Processar entradas (transferências que EU RECEBI)
$entradasFormatted = [];
foreach ($entradas as $transacao) {
    $entradasFormatted[] = [
        'pix_id' => $transacao['pix_id'],
        'valor' => (float)$transacao['valor'],
        'valor_formatado' => 'R$ ' . number_format($transacao['valor'], 2, ',', '.'),
        'data' => $transacao['data_solicitacao'],
        'data_formatada' => date('d/m/Y H:i:s', strtotime($transacao['data_solicitacao'])),
        'usuario_origem' => $transacao['nome_origem'] ?: $transacao['username_origem'],
        'descricao' => $transacao['descricao_cliente'] ?: 'Transferência Interna',
        'endToEndId' => $transacao['endToEndId'],
        'status' => (int)$transacao['status'],
        'status_texto' => $transacao['status'] ? 'Confirmada' : 'Pendente',
        'tipo' => 'ENTRADA'
    ];

    // CORREÇÃO: Somar apenas o que recebi
    $totalTransferenciasRecebidas += $transacao['valor'];
    if ($transacao['status'] == 1) {
        $transferenciasConfirmadasRecebidas++;
    }
}

// Processar saídas (transferências que EU ENVIEI)
$saidasFormatted = [];
foreach ($saidas as $transacao) {
    $saidasFormatted[] = [
        'pix_id' => $transacao['pix_id'],
        'valor' => (float)$transacao['valor'],
        'valor_formatado' => 'R$ ' . number_format($transacao['valor'], 2, ',', '.'),
        'data' => $transacao['data_solicitacao'],
        'data_formatada' => date('d/m/Y H:i:s', strtotime($transacao['data_solicitacao'])),
        'usuario_destino' => $transacao['nome_destino'] ?: $transacao['username_destino'],
        'descricao' => $transacao['descricao_cliente'] ?: 'Transferência Interna',
        'endToEndId' => $transacao['endToEndId'],
        'status' => (int)$transacao['status'],
        'status_texto' => $transacao['status'] ? 'Confirmada' : 'Pendente',
        'tipo' => 'SAIDA'
    ];

    // CORREÇÃO: Somar apenas o que enviei
    $totalTransferenciasEnviadas += $transacao['valor'];
    if ($transacao['status'] == 1) {
        $transferenciasConfirmadasEnviadas++;
    }
}

// Calcular totais
$quantidadeTransacoesRecebidas = count($entradas);
$quantidadeTransacoesEnviadas = count($saidas);
$quantidadeTransacoesTotal = $quantidadeTransacoesRecebidas + $quantidadeTransacoesEnviadas;

// Calcular saldo líquido
$saldoLiquido = $totalTransferenciasRecebidas - $totalTransferenciasEnviadas;

// CORREÇÃO: Resposta com lógica corrigida
$response = [
    'entradas' => $entradasFormatted,
    'saidas' => $saidasFormatted,
    'resumo' => [
        'totalTransferenciasRecebidas' => (float)$totalTransferenciasRecebidas,
        'totalTransferenciasEnviadas' => (float)$totalTransferenciasEnviadas,
        'saldoLiquido' => (float)$saldoLiquido,
        'quantidadeTransacoesRecebidas' => $quantidadeTransacoesRecebidas,
        'quantidadeTransacoesEnviadas' => $quantidadeTransacoesEnviadas,
        'quantidadeTransacoesTotal' => $quantidadeTransacoesTotal,
        'transferenciasConfirmadasRecebidas' => $transferenciasConfirmadasRecebidas,
        'transferenciasConfirmadasEnviadas' => $transferenciasConfirmadasEnviadas,
    ],
    'formatado' => [
        'totalTransferenciasRecebidas' => 'R$ ' . number_format($totalTransferenciasRecebidas, 2, ',', '.'),
        'totalTransferenciasEnviadas' => 'R$ ' . number_format($totalTransferenciasEnviadas, 2, ',', '.'),
        'saldoLiquido' => ($saldoLiquido >= 0 ? '+' : '') . 'R$ ' . number_format($saldoLiquido, 2, ',', '.'),
        'periodo' => [
            'inicio' => date('d/m/Y H:i:s', strtotime($data_inicial)),
            'fim' => date('d/m/Y H:i:s', strtotime($data_final))
        ]
    ],
    'debug' => [
        'user_id' => $user_id,
        'entradas_encontradas' => count($entradas),
        'saidas_encontradas' => count($saidas),
        'periodo_consulta' => $data_inicial . ' até ' . $data_final,
        'explicacao' => [
            'entradas' => 'Transferências onde você é o DESTINATÁRIO (external_id = seu_user_id)',
            'saidas' => 'Transferências onde você é o REMETENTE (user_id = seu_user_id)'
        ]
    ]
];

jsonResponse($response);
?>