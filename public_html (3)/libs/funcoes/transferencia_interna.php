<?php
session_start();

// Define o caminho do arquivo de log
$logFile = __DIR__ . '/transfer_log.log';

// Função de log para escrever no arquivo
function writeLog($message) {
    global $logFile;
    error_log(date('Y-m-d H:i:s') . " - " . $message . PHP_EOL, 3, $logFile);
}

// Se o método da requisição for POST, processa a transferência e retorna JSON
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    header('Cache-Control: no-cache, must-revalidate');

    writeLog("Script 'transferencia_interna.php' acessado. Método: POST");

    // Função para carregar variáveis de ambiente
    function loadEnv() {
        $envFilePath = __DIR__ . '/../../.env';
        if (!file_exists($envFilePath)) {
            writeLog("Erro: Arquivo .env não encontrado.");
            echo json_encode(["statusCode" => 500, "message" => "Arquivo .env não encontrado."]);
            exit();
        }
        $envVariables = parse_ini_file($envFilePath);
        if ($envVariables === false) {
            writeLog("Erro: Não foi possível ler o arquivo .env.");
            echo json_encode(["statusCode" => 500, "message" => "Erro ao ler configurações."]);
            exit();
        }
        foreach ($envVariables as $key => $value) {
            putenv("$key=$value");
        }
    }
    loadEnv();

    // Conexão com o banco
    $mysqli = new mysqli(getenv('DB_HOST'), getenv('DB_USER'), getenv('DB_PASS'), getenv('DB_NAME'));

    if ($mysqli->connect_error) {
        writeLog("Erro de conexão com o banco de dados: " . $mysqli->connect_error);
        echo json_encode(["statusCode" => 500, "message" => "Erro de conexão com o banco de dados."]);
        exit();
    }
    
    $mysqli->set_charset("utf8");
    writeLog("Conexão com o banco de dados estabelecida.");

    // Validação de sessão
    if (!isset($_SESSION['user_id'])) {
        writeLog("Erro de validação: Usuário não logado.");
        echo json_encode(["statusCode" => 401, "message" => "Sessão expirada. Faça login novamente."]);
        $mysqli->close();
        exit();
    }

    // Obter e validar dados do formulário
    $nomeDestino = isset($_POST['usuario']) ? trim($_POST['usuario']) : '';
    $valorInput = isset($_POST['valor']) ? str_replace(',', '.', $_POST['valor']) : '';
    $valor = floatval($valorInput);
    $descricao = isset($_POST['descricao']) ? trim($_POST['descricao']) : '';
    $pin = isset($_POST['pin']) ? $_POST['pin'] : '';

    writeLog("Dados recebidos: nome='{$nomeDestino}', valor='{$valor}', descricao='{$descricao}', pin=" . (empty($pin) ? 'Vazio' : 'Preenchido'));
    
    // Validações básicas
    if (empty($nomeDestino)) {
        writeLog("Erro: Nome de usuário vazio.");
        echo json_encode(["statusCode" => 400, "message" => "Nome de usuário é obrigatório."]);
        $mysqli->close();
        exit();
    }

    if ($valor <= 0 || !is_numeric($valorInput)) {
        writeLog("Erro: Valor inválido: " . $valorInput);
        echo json_encode(["statusCode" => 400, "message" => "Valor deve ser maior que zero."]);
        $mysqli->close();
        exit();
    }

    if (empty($pin)) {
        writeLog("Erro: PIN vazio.");
        echo json_encode(["statusCode" => 400, "message" => "PIN é obrigatório."]);
        $mysqli->close();
        exit();
    }

    $userId = $_SESSION['user_id'];
    writeLog("ID do usuário logado: " . $userId);

    writeLog("INICIANDO VERIFICAÇÃO DE COOLDOWN...");
    
    // Verificar cooldown de 30 segundos - ANTES da transação
    writeLog("Verificando cooldown de transações...");
    $cooldownQuery = "SELECT created_at FROM transactions WHERE user_id = '$userId' AND type = 'INTERNAL_TRANSFER' AND status = 'PAID' ORDER BY created_at DESC";
    $cooldownResult = $mysqli->query($cooldownQuery);
    
    if (!$cooldownResult) {
        writeLog("Erro na query de cooldown: " . $mysqli->error);
    } else {
        writeLog("Query de cooldown executada. Linhas encontradas: " . $cooldownResult->num_rows);
        
        if ($cooldownResult->num_rows > 0) {
            $lastTransaction = $cooldownResult->fetch_assoc();
            $lastTransactionTime = strtotime($lastTransaction['created_at']);
            $currentTime = time();
            $timeDiff = $currentTime - $lastTransactionTime;
            
            writeLog("Última transação: {$lastTransaction['created_at']} | Tempo atual: " . date('Y-m-d H:i:s') . " | Diferença: {$timeDiff}s");
            
            if ($timeDiff < 30) {
                $remainingTime = 30 - $timeDiff;
                writeLog("BLOQUEADO! Tentativa de transação antes do cooldown. Tempo restante: {$remainingTime}s");
                echo json_encode([
                    "statusCode" => 429, 
                    "message" => "⏰ Aguarde {$remainingTime} segundos antes de fazer outra transferência!"
                ]);
                $mysqli->close();
                exit();
            } else {
                writeLog("Cooldown OK - {$timeDiff}s desde a última transação (mínimo: 30s)");
            }
        } else {
            writeLog("Nenhuma transação anterior encontrada - primeira transferência permitida");
        }
    }

    writeLog("COOLDOWN VERIFICADO - PROSSEGUINDO...");

    // Iniciar transação
    $mysqli->autocommit(false);
    writeLog("Transação iniciada.");

    try {
        // 1. Buscar dados do usuário remetente (COM LOCK)
        writeLog("Buscando dados do remetente...");
        $queryRemetente = "SELECT id, username, balance, pin FROM users WHERE id = '$userId' FOR UPDATE";
        $resultRemetente = $mysqli->query($queryRemetente);
        
        if (!$resultRemetente || $resultRemetente->num_rows == 0) {
            throw new Exception("Usuário remetente não encontrado.");
        }
        
        $remetente = $resultRemetente->fetch_assoc();
        writeLog("Remetente encontrado: {$remetente['username']}, Saldo: {$remetente['balance']}");
        
        // 2. Validar PIN
        if (empty($remetente['pin'])) {
            throw new Exception("PIN não configurado. Ative o PIN primeiro.");
        }
        
        if ($remetente['pin'] !== $pin) {
            writeLog("PIN incorreto fornecido.");
            throw new Exception("PIN incorreto.");
        }
        writeLog("PIN validado com sucesso.");
        
        // 3. Buscar dados do usuário destinatário (COM LOCK)
        writeLog("Buscando dados do destinatário...");
        $queryDestinatario = "SELECT id, username, balance FROM users WHERE username = '$nomeDestino' FOR UPDATE";
        $resultDestinatario = $mysqli->query($queryDestinatario);
        
        if (!$resultDestinatario || $resultDestinatario->num_rows == 0) {
            throw new Exception("Usuário destinatário '$nomeDestino' não encontrado.");
        }
        
        $destinatario = $resultDestinatario->fetch_assoc();
        writeLog("Destinatário encontrado: {$destinatario['username']}, Saldo: {$destinatario['balance']}");
        
        // 4. Verificar se não é transferência para si mesmo
        if ($remetente['id'] == $destinatario['id']) {
            throw new Exception("Não é possível transferir para si mesmo.");
        }
        
        // 5. Verificar saldo suficiente
        if ($remetente['balance'] < $valor) {
            throw new Exception("Saldo insuficiente. Saldo atual: R$ " . number_format($remetente['balance'], 2, ',', '.'));
        }
        
        // 6. Calcular novos saldos
        $novoSaldoRemetente = $remetente['balance'] - $valor;
        $novoSaldoDestinatario = $destinatario['balance'] + $valor;
        
        writeLog("Novos saldos calculados - Remetente: {$novoSaldoRemetente}, Destinatário: {$novoSaldoDestinatario}");
        
        // 7. Atualizar saldo do remetente
        $updateRemetente = "UPDATE users SET balance = $novoSaldoRemetente WHERE id = '{$remetente['id']}'";
        if (!$mysqli->query($updateRemetente)) {
            throw new Exception("Erro ao atualizar saldo do remetente: " . $mysqli->error);
        }
        writeLog("Saldo do remetente atualizado.");
        
        // 8. Atualizar saldo do destinatário
        $updateDestinatario = "UPDATE users SET balance = $novoSaldoDestinatario WHERE id = '{$destinatario['id']}'";
        if (!$mysqli->query($updateDestinatario)) {
            throw new Exception("Erro ao atualizar saldo do destinatário: " . $mysqli->error);
        }
        writeLog("Saldo do destinatário atualizado.");
        
        // 9. Inserir registro da transação
        $transactionId = uniqid('TI_', true);
        $end2end = uniqid('E2E_', true);
        $now = date('Y-m-d H:i:s');
        
        $insertTransaction = "INSERT INTO transactions (
            id, 
            end2end, 
            external_id, 
            user_id, 
            amount, 
            created_at, 
            status, 
            type, 
            nome, 
            descricao, 
            tax, 
            internal
        ) VALUES (
            '$transactionId',
            '$end2end',
            '{$destinatario['id']}',
            '{$remetente['id']}',
            $valor,
            '$now',
            'PAID',
            'INTERNAL_TRANSFER',
            '{$destinatario['username']}',
            '$descricao',
            0.00,
            '1'
        )";
        
        if (!$mysqli->query($insertTransaction)) {
            throw new Exception("Erro ao inserir transação: " . $mysqli->error);
        }
        writeLog("Transação registrada com ID: $transactionId");
        
        // 10. Confirmar transação
        if (!$mysqli->commit()) {
            throw new Exception("Erro ao confirmar transação: " . $mysqli->error);
        }
        
        writeLog("Transferência finalizada com sucesso!");
        
        // Resposta de sucesso
        echo json_encode([
            "statusCode" => 200, 
            "message" => "Transferência de R$ " . number_format($valor, 2, ',', '.') . " para '{$destinatario['username']}' realizada com sucesso!",
            "transactionId" => $transactionId,
            "newBalance" => $novoSaldoRemetente
        ]);
        
    } catch (Exception $e) {
        $mysqli->rollback();
        writeLog("Erro na transferência: " . $e->getMessage());
        
        echo json_encode([
            "statusCode" => 400, 
            "message" => $e->getMessage()
        ]);
    } finally {
        $mysqli->autocommit(true);
    }
    
    $mysqli->close();
    writeLog("Conexão fechada.");
    exit();
}

// Se a requisição for GET, exibe o formulário HTML do modal
?>

<div class="modal-header">
    <h5 class="modal-title" id="transferenciaInternaModalLabel">Transferência Interna</h5>
    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
</div>
<div class="modal-body p-4">
    <form id="transferForm" method="POST" action="libs/includes/transferencia_interna.php">
        <div class="form-group mb-3">
            <label for="usuario" class="form-label">Nome de Usuário do Destinatário</label>
            <input type="text" class="form-control" id="usuario" name="usuario" placeholder="Ex: johndoe" required>
        </div>
        <div class="form-group mb-3">
            <label for="valor" class="form-label">Valor</label>
            <div class="input-group">
                <span class="input-group-text">R$</span>
                <input type="number" class="form-control" id="valor" name="valor" step="0.01" min="0.01" placeholder="0,00" required>
            </div>
        </div>
        <div class="form-group mb-3">
            <label for="descricao" class="form-label">Descrição (Opcional)</label>
            <input type="text" class="form-control" id="descricao" name="descricao" placeholder="Ex: Mensalidade, Serviço">
        </div>
        <div class="form-group mb-4">
            <label for="pin" class="form-label">PIN</label>
            <input type="password" class="form-control" id="pin" name="pin" maxlength="4" placeholder="••••" required>
        </div>
        <button type="submit" class="btn btn-neon w-100">Transferir</button>
    </form>
</div>

<script>
    $(document).ready(function() {
        $('#transferForm').on('submit', function(e) {
            e.preventDefault();
            const form = $(this);
            const formData = form.serialize();
            const transferBtn = form.find('button[type="submit"]');

            // Validação básica no frontend
            const valor = parseFloat($('#valor').val());
            if (isNaN(valor) || valor <= 0) {
                showToast('bi bi-x-circle-fill', 'Erro!', 'Por favor, insira um valor válido.');
                return;
            }

            const usuario = $('#usuario').val().trim();
            if (usuario === '') {
                showToast('bi bi-x-circle-fill', 'Erro!', 'Por favor, insira o nome de usuário.');
                return;
            }

            const pin = $('#pin').val().trim();
            if (pin === '' || pin.length !== 4) {
                showToast('bi bi-x-circle-fill', 'Erro!', 'PIN deve ter 4 dígitos.');
                return;
            }

            transferBtn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> Transferindo...');

            $.ajax({
                url: form.attr('action'),
                method: form.attr('method'),
                data: formData,
                dataType: 'json',
                timeout: 30000,
                success: function(response) {
                    console.log('Resposta do Servidor:', response);
                    transferBtn.prop('disabled', false).text('Transferir');
                    
                    if (response && response.statusCode === 200) {
                        showToast('bi bi-check-circle-fill', 'Sucesso!', response.message);
                        $('#modalConteudo').modal('hide');
                        form[0].reset();
                        setTimeout(() => window.location.reload(), 2000); 
                    } else if (response && response.statusCode === 429) {
                        // Cooldown - mensagem especial em amarelo
                        console.log('Cooldown detectado:', response.message);
                        showToast('bi bi-clock-fill', 'Aguarde!', response.message);
                    } else {
                        const errorMessage = response && response.message ? response.message : 'Ocorreu um erro desconhecido.';
                        showToast('bi bi-x-circle-fill', 'Erro!', errorMessage);
                    }
                },
                error: function(xhr, status, error) {
                    transferBtn.prop('disabled', false).text('Transferir');
                    console.error('Erro na requisição AJAX:', status, error);
                    console.error('Resposta do servidor:', xhr.responseText);
                    
                    let errorMessage = 'Ocorreu um erro ao processar sua solicitação.';
                    
                    if (xhr.status === 400 || xhr.status === 401) {
                        try {
                            const response = JSON.parse(xhr.responseText);
                            errorMessage = response.message || errorMessage;
                        } catch(e) {
                            // Mantém a mensagem padrão
                        }
                    } else if (xhr.status === 429) {
                        try {
                            const response = JSON.parse(xhr.responseText);
                            showToast('bi bi-clock-fill', 'Aguarde!', response.message || 'Muitas tentativas. Aguarde alguns segundos.');
                            return; // Sai da função para não mostrar toast de erro genérico
                        } catch(e) {
                            errorMessage = 'Muitas tentativas. Aguarde alguns segundos.';
                        }
                    } else if (xhr.status === 0) {
                        errorMessage = 'Erro de conexão. Verifique sua internet.';
                    } else if (status === 'timeout') {
                        errorMessage = 'Tempo limite excedido. Tente novamente.';
                    }
                    
                    showToast('bi bi-x-circle-fill', 'Erro!', errorMessage);
                }
            });
        });
    });
</script>