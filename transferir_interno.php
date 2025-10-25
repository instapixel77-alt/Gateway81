<?php
session_start();
header('Content-Type: application/json');

// Define o caminho absoluto para o arquivo de log para evitar problemas de permissão
$logFile = __DIR__ . '/transfer_log.log';

// Função de log para escrever no arquivo
function writeLog($message) {
    global $logFile;
    error_log(date('Y-m-d H:i:s') . " - " . $message . PHP_EOL, 3, $logFile);
}

// Loga a primeira coisa que o script tenta fazer
writeLog("Script 'transferir_interno.php' iniciado.");

// Função para carregar as variáveis do arquivo .env
function loadEnv($file) {
    if (!file_exists($file)) {
        return;
    }
    $lines = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        if (strpos(trim($line), '#') === 0) {
            continue;
        }
        list($key, $value) = explode('=', $line, 2);
        putenv("$key=$value");
        $_ENV[$key] = $value;
    }
}

// Carregar as variáveis do arquivo .env
loadEnv(__DIR__ . '/.env');

// Configuração do banco de dados
$mysqli = new mysqli(getenv('DB_HOST'), getenv('DB_USER'), getenv('DB_PASS'), getenv('DB_NAME'));

if ($mysqli->connect_error) {
    writeLog("Erro de conexão com o banco de dados: " . $mysqli->connect_error);
    echo json_encode(["statusCode" => 500, "message" => "Erro ao conectar ao banco de dados."]);
    exit();
}
writeLog("Conexão com o banco de dados estabelecida com sucesso.");

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    writeLog("Requisição POST recebida.");
    
    // Verificação de segurança
    if (!isset($_SESSION['user_id'])) {
        writeLog("Erro de segurança: Usuário não logado.");
        echo json_encode(["statusCode" => 401, "message" => "Sessão expirada. Faça login novamente."]);
        exit();
    }
    
    $nome = isset($_POST['usuario']) ? $_POST['usuario'] : '';
    $valor = isset($_POST['valor']) ? str_replace(',', '.', $_POST['valor']) : 0.00;
    $descricao = isset($_POST['descricao']) ? $_POST['descricao'] : '';
    $pin = isset($_POST['pin']) ? $_POST['pin'] : '';
    
    writeLog("Dados do formulário: Usuário={$nome}, Valor={$valor}, Descrição={$descricao}, PIN=" . (empty($pin) ? 'Vazio' : 'Preenchido'));

    if ($valor <= 0) {
        writeLog("Erro: Valor inválido recebido.");
        echo json_encode(["statusCode" => 400, "message" => "Valor inválido."]);
        exit();
    }

    $userId = $_SESSION['user_id'];
    writeLog("ID do usuário logado: " . $userId);

    // Iniciar a transação para garantir a integridade dos dados
    $mysqli->begin_transaction();
    writeLog("Transação no banco de dados iniciada.");

    try {
        // Validação do PIN
        $stmtPin = $mysqli->prepare("SELECT pin FROM users WHERE id = ?");
        $stmtPin->bind_param("i", $userId);
        $stmtPin->execute();
        $resultPin = $stmtPin->get_result();
        
        if ($resultPin->num_rows === 0) {
            writeLog("Erro de validação: Usuário de origem não encontrado no banco de dados.");
            throw new Exception("Usuário de origem não encontrado.");
        }
        
        $userOrigem = $resultPin->fetch_assoc();
        if (empty($userOrigem['pin'])) {
            writeLog("Erro de validação: PIN não configurado para o usuário.");
            throw new Exception("PIN não configurado. Ative o PIN primeiro.");
        }
        if ($userOrigem['pin'] !== $pin) {
            writeLog("Erro de validação: PIN incorreto.");
            throw new Exception("PIN incorreto.");
        }
        writeLog("PIN validado com sucesso.");

        // Obter as configurações de taxas
        $resultConfig = $mysqli->query("SELECT tax_internal FROM config LIMIT 1");
        $config = $resultConfig->fetch_assoc();
        $tax_internal = $config['tax_internal'];
        $taxaCalculada = ($tax_internal == 1) ? 2.00 : 0.00; 
        
        // Obter informações do destinatário
        $stmtUserDestino = $mysqli->prepare("SELECT id, balance FROM users WHERE username = ? LIMIT 1");
        $stmtUserDestino->bind_param("s", $nome);
        $stmtUserDestino->execute();
        $resultUserDestino = $stmtUserDestino->get_result();

        if ($resultUserDestino->num_rows === 0) {
            writeLog("Erro de validação: Usuário de destino '{$nome}' não encontrado.");
            throw new Exception("Usuário de destino não encontrado.");
        }
        
        $userDestino = $resultUserDestino->fetch_assoc();
        $userDestinoId = $userDestino['id'];
        $userDestinoBalance = $userDestino['balance'];
        writeLog("Usuário de destino encontrado: ID={$userDestinoId}, Saldo={$userDestinoBalance}.");

        if ($userId == $userDestinoId) {
            writeLog("Erro de validação: Transferência para a própria conta não permitida.");
            throw new Exception("Não é possível transferir para si mesmo.");
        }

        // Obter saldo atual do remetente
        $stmtBalance = $mysqli->prepare("SELECT balance FROM users WHERE id = ? FOR UPDATE");
        $stmtBalance->bind_param("i", $userId);
        $stmtBalance->execute();
        $resultBalance = $stmtBalance->get_result();
        $userOrigemBalance = $resultBalance->fetch_assoc()['balance'];
        writeLog("Saldo atual do remetente: " . $userOrigemBalance);
        
        $totalDebito = $valor;
        
        if ($userOrigemBalance < $totalDebito) {
            writeLog("Erro: Saldo insuficiente. Saldo={$userOrigemBalance}, Valor={$totalDebito}.");
            throw new Exception("Saldo insuficiente.");
        }

        // Atualizar saldos
        $newBalanceOrigem = $userOrigemBalance - $totalDebito;
        $newBalanceDestino = $userDestinoBalance + $valor;
        writeLog("Novos saldos: Remetente={$newBalanceOrigem}, Destinatário={$newBalanceDestino}.");
        
        $stmtUpdateOrigem = $mysqli->prepare("UPDATE users SET balance = ? WHERE id = ?");
        $stmtUpdateOrigem->bind_param("di", $newBalanceOrigem, $userId);
        $stmtUpdateOrigem->execute();

        $stmtUpdateDestino = $mysqli->prepare("UPDATE users SET balance = ? WHERE id = ?");
        $stmtUpdateDestino->bind_param("di", $newBalanceDestino, $userDestinoId);
        $stmtUpdateDestino->execute();
        writeLog("Saldos atualizados no banco de dados.");

        // Inserir a transação
        $id = uniqid('');
        $end2end = uniqid('');
        $status = 'PAID';
        $type = 'INTERNAL_TRANSFER';

        $stmtTransacao = $mysqli->prepare("INSERT INTO transactions (id, end2end, external_id, user_id, amount, created_at, status, type, nome, descricao, tax, internal) VALUES (?, ?, ?, ?, ?, NOW(), ?, ?, ?, ?, ?, 1)");
        $stmtTransacao->bind_param("ssdisssdd", $id, $end2end, $userDestinoId, $userId, $valor, $status, $type, $nome, $descricao, $taxaCalculada);
        $stmtTransacao->execute();
        writeLog("Transação registrada no banco de dados com ID: " . $id);

        // Confirma a transação
        $mysqli->commit();
        writeLog("Transação confirmada (commit).");
        
        echo json_encode(["statusCode" => 200, "message" => "Transferência realizada com sucesso."]);
        
    } catch (Exception $e) {
        $mysqli->rollback();
        writeLog("Erro na transação, rollback executado. Mensagem do erro: " . $e->getMessage());
        echo json_encode(["statusCode" => 500, "message" => $e->getMessage()]);
    }
    
    $mysqli->close();
} else {
    writeLog("Requisição inválida: Método não é POST.");
    echo json_encode(["statusCode" => 400, "message" => "Requisição inválida."]);
}
?>