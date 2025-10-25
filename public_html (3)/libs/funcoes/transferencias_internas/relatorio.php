<?php
session_start();

use Dotenv\Dotenv;

require __DIR__ . '/../../../vendor/autoload.php';

$dotenv = Dotenv::createImmutable(__DIR__ . '/../../../');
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
    jsonResponse(['error' => 'Erro ao conectar ao banco de dados: ' . $e->getMessage()]);
}

// Função para retornar a resposta JSON
function jsonResponse($data) {
    header('Content-Type: application/json');
    echo json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

// Capturar e processar os parâmetros da URL
$data_inicial = $_GET['data_inicial'] ?? null;
$data_final = $_GET['data_final'] ?? null;
$draw = intval($_GET['draw'] ?? 1);
$start = intval($_GET['start'] ?? 0);
$length = intval($_GET['length'] ?? 10);

// Validar sessão do usuário
if (!isset($_SESSION['user_id'])) {
    jsonResponse(['error' => 'Usuário não autenticado.']);
}

$user_id = $_SESSION['user_id']; // Manter como string já que na tabela é VARCHAR

// Verificar e processar o parâmetro `data_inicial`
if (!$data_inicial) {
    jsonResponse(['error' => 'O parâmetro data_inicial é obrigatório.']);
}

// Se o parâmetro data_inicial contiver "até", vamos separar as datas
if (strpos($data_inicial, 'até') !== false) {
    list($data_inicial, $data_final) = explode(' até ', $data_inicial);
} else {
    // Se não houver "até", definir o final do dia para a data final
    if (!$data_final) {
        $data_final = $data_inicial;
    }
}

// Criar objetos DateTime para validar e ajustar os intervalos
try {
    $startDate = new DateTime($data_inicial);
    $endDate = new DateTime($data_final);
    $endDate->modify('+1 day'); // Incluir o final do dia
} catch (Exception $e) {
    jsonResponse(['error' => 'Datas inválidas: ' . $e->getMessage()]);
}

// Garantir que as datas estejam no formato correto para a consulta
$data_inicial = $startDate->format('Y-m-d 00:00:00');
$data_final = $endDate->format('Y-m-d 00:00:00');

// Capturar o parâmetro de busca
$searchValue = $_GET['search']['value'] ?? '';

// Construir a cláusula WHERE - CORRIGIDA para transferências internas
$whereClause = "
    WHERE t.created_at >= :start AND t.created_at < :end 
      AND (t.user_id = :user_id OR t.external_id = :user_id_ext)
      AND t.status = 'PAID'
      AND t.internal = 1
      AND t.type = 'INTERNAL_TRANSFER'
";

// Adicionar a busca nos campos relevantes se houver um valor de busca
if (!empty($searchValue)) {
    $whereClause .= " AND (t.descricao LIKE :searchValue OR t.nome LIKE :searchValue OR t.id LIKE :searchValue)";
}

// Consultar registros totais
$totalQuery = $pdo->prepare("
    SELECT COUNT(*) 
    FROM transactions t
    $whereClause
");

$totalQueryParams = [
    ':start' => $data_inicial,
    ':end' => $data_final,
    ':user_id' => $user_id,
    ':user_id_ext' => $user_id,
];

if (!empty($searchValue)) {
    $totalQueryParams[':searchValue'] = '%' . $searchValue . '%';
}

$totalQuery->execute($totalQueryParams);
$recordsTotal = $totalQuery->fetchColumn();
$recordsFiltered = $recordsTotal;

// Consultar dados paginados - CORRIGIDA para retornar os campos que o DataTable espera
$dataQuery = $pdo->prepare("
    SELECT 
        t.id, 
        t.created_at, 
        t.confirmed_date, 
        t.end2end, 
        t.descricao,
        t.amount AS valor,
        t.tax AS taxa,
        t.status,
        t.user_id,
        t.external_id,
        t.nome,
        u_origem.name AS nome_origem,
        u_origem.username AS username_origem,
        u_destino.name AS nome_destino,
        u_destino.username AS username_destino
    FROM transactions t
    LEFT JOIN users u_origem ON t.user_id = u_origem.id
    LEFT JOIN users u_destino ON t.external_id = u_destino.id
    $whereClause
    ORDER BY t.created_at DESC
    LIMIT :offset, :limit
");

$dataQuery->bindValue(':start', $data_inicial);
$dataQuery->bindValue(':end', $data_final);
$dataQuery->bindValue(':user_id', $user_id, PDO::PARAM_STR);
$dataQuery->bindValue(':user_id_ext', $user_id, PDO::PARAM_STR);

if (!empty($searchValue)) {
    $dataQuery->bindValue(':searchValue', '%' . $searchValue . '%', PDO::PARAM_STR);
}

$dataQuery->bindValue(':offset', $start, PDO::PARAM_INT);
$dataQuery->bindValue(':limit', $length, PDO::PARAM_INT);
$dataQuery->execute();
$data = $dataQuery->fetchAll(PDO::FETCH_ASSOC);

// Processar e formatar os resultados - CORRIGIDO para os campos que o DataTable espera
foreach ($data as &$row) {
    // Determinar se o usuário logado é remetente ou destinatário
    $isRemetente = ($row['user_id'] == $user_id);
    
    // Status sempre 1 para transações PAID (confirmado)
    $row['status'] = 1;

    // Formatar as datas para o DataTable
    $row['data_solicitacao'] = $row['created_at'];
    $row['data_confirmacao'] = $row['created_at']; // Para transações já confirmadas

    // CORREÇÃO PRINCIPAL: Definir os campos EXATOS que o DataTable JavaScript espera
    // Priorizar username sobre nome para transferências internas
    if ($isRemetente) {
        // Usuário logado é quem enviou
        $row['usuario_origem'] = $row['username_origem'] ?: $row['nome_origem'] ?: 'Você';
        $row['usuario_destino'] = $row['username_destino'] ?: $row['nome_destino'] ?: 'Usuário não encontrado';
    } else {
        // Usuário logado é quem recebeu
        $row['usuario_origem'] = $row['username_origem'] ?: $row['nome_origem'] ?: 'Usuário não encontrado';
        $row['usuario_destino'] = $row['username_destino'] ?: $row['nome_destino'] ?: 'Você';
    }

    // Garantir que a descrição não seja nula
    $row['descricao'] = $row['descricao'] ?: 'Transferência Interna';

    // Manter o valor como está (será formatado no frontend)
    $row['valor'] = (float)$row['valor'];

    // Remover campos desnecessários para o DataTable
    unset($row['created_at'], $row['confirmed_date'], $row['end2end'], $row['taxa'], 
          $row['user_id'], $row['external_id'], $row['nome'], $row['nome_origem'], 
          $row['username_origem'], $row['nome_destino'], $row['username_destino']);
}

// Resposta no formato DataTables
$response = [
    'draw' => $draw,
    'recordsTotal' => $recordsTotal,
    'recordsFiltered' => $recordsFiltered,
    'data' => $data,
    'debug' => [
        'user_id' => $user_id,
        'date_range' => $data_inicial . ' até ' . $data_final,
        'search' => $searchValue,
        'total_found' => count($data),
        'sample_row' => isset($data[0]) ? $data[0] : 'No data'
    ]
];

jsonResponse($response);
?>