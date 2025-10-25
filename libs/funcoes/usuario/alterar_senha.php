<?php
session_start();

// Define o caminho para o arquivo de log
// O arquivo de log será criado no mesmo diretório deste script PHP.
define('LOG_FILE', __DIR__ . '/php_password_update.log');

// Função para registrar mensagens de log
function logMessage($level, $message) {
    $timestamp = date('Y-m-d H:i:s');
    $logEntry = "[$timestamp] [$level] $message" . PHP_EOL;
    // Tenta adicionar a mensagem ao arquivo de log.
    // Se o arquivo não existir, ele será criado.
    // Certifique-se de que o usuário do servidor web tenha permissão de escrita neste diretório.
    file_put_contents(LOG_FILE, $logEntry, FILE_APPEND);
}

// Função para carregar as variáveis do arquivo .env
function loadEnv($file) {
    logMessage('INFO', 'Tentando carregar .env de: ' . $file);
    if (!file_exists($file)) {
        logMessage('ERROR', "Arquivo .env não encontrado em: " . $file);
        throw new Exception("Arquivo .env não encontrado!");
    }

    $lines = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    logMessage('INFO', 'Arquivo .env lido com sucesso. Processando linhas.');

    foreach ($lines as $line) {
        if (strpos(trim($line), '#') === 0) {
            continue;
        }

        list($key, $value) = explode('=', $line, 2);
        $key = trim($key);
        $value = trim($value);

        putenv("$key=$value");
        $_ENV[$key] = $value;
        logMessage('DEBUG', "Variável .env carregada: $key");
    }
    logMessage('INFO', 'Variáveis .env carregadas com sucesso.');
}

// Função para conectar ao banco de dados
function connectDb() {
    $dbHost = getenv('DB_HOST');
    $dbName = getenv('DB_NAME');
    $dbUser = getenv('DB_USER');
    $dbPass = getenv('DB_PASS');

    logMessage('INFO', "Tentando conectar ao DB. Host: $dbHost, DB: $dbName, User: $dbUser");

    try {
        $pdo = new PDO("mysql:host=$dbHost;dbname=$dbName", $dbUser, $dbPass);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        logMessage('INFO', 'Conexão com o banco de dados estabelecida com sucesso.');
        return $pdo;
    } catch (PDOException $e) {
        logMessage('CRITICAL', "Erro ao conectar ao banco de dados: " . $e->getMessage());
        // Em um ambiente de produção, você não deve expor a mensagem de erro direto ao cliente
        // mas como a lógica não deve ser alterada, manteremos o die original.
        die("Erro ao conectar ao banco de dados: " . $e->getMessage());
    }
}

// Função para alterar a senha
function updatePassword($currentPassword, $newPassword, $userId, $pin) {
    logMessage('INFO', "Iniciando updatePassword para userId: $userId");
    try {
        $pdo = connectDb();

        // Verificar se o PIN existe no banco de dados para o usuário
        logMessage('INFO', "Consultando PIN e password para userId: $userId");
        $stmt = $pdo->prepare("SELECT pin, password FROM users WHERE id = :id");
        $stmt->bindParam(':id', $userId);
        $stmt->execute();

        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row) {
            logMessage('WARN', "Usuário com ID $userId não encontrado no DB.");
            return ['statusCode' => 404, 'message' => 'Usuário não encontrado'];
        }

        // Para segurança, não logamos os valores reais das senhas/PINs, apenas seu status de preenchimento.
        logMessage('DEBUG', "Dados do usuário encontrados. PIN no DB: " . (empty($row['pin']) ? 'Vazio' : 'Preenchido') . ", Password no DB: " . (empty($row['password']) ? 'Vazio' : 'Preenchido'));
        logMessage('DEBUG', "PIN fornecido: " . (empty($pin) ? 'Vazio' : 'Preenchido') . ", Senha atual fornecida: " . (empty($currentPassword) ? 'Vazio' : 'Preenchido'));


        // Verificar se o PIN está correto
        // Lógica original mantida: verifica se $row['pin'] existe e se coincide com $pin
        if ($row['pin'] && $row['pin'] !== $pin) {
            logMessage('WARN', "PIN incorreto para userId: $userId.");
            return ['statusCode' => 401, 'message' => 'PIN incorreto'];
        }

        // Verificar se a senha atual está correta (comparando diretamente sem hash)
        // ATENÇÃO: Essa é a lógica original. NUNCA faça isso em produção.
        if ($currentPassword !== $row['password']) {
            logMessage('WARN', "Senha atual incorreta para userId: $userId.");
            return ['statusCode' => 401, 'message' => 'Senha atual incorreta'];
        }

        // Atualizar a senha (sem hash, conforme a lógica original)
        logMessage('INFO', "Atualizando senha para userId: $userId.");
        $stmt = $pdo->prepare("UPDATE users SET password = :newPassword WHERE id = :id");
        $stmt->bindParam(':newPassword', $newPassword); // Nova senha sem hash
        $stmt->bindParam(':id', $userId);
        $stmt->execute();
        logMessage('INFO', "Senha atualizada com sucesso no DB para userId: $userId.");

        // Destruir todas as sessões após a alteração da senha
        logMessage('INFO', 'Destruindo sessão e limpando $_SESSION após alteração de senha.');
        session_destroy();
        $_SESSION = [];

        return ['statusCode' => 200, 'message' => 'Senha alterada com sucesso, você foi desconectado.'];

    } catch (PDOException $e) {
        logMessage('ERROR', "PDOException em updatePassword para userId $userId: " . $e->getMessage());
        return ['statusCode' => 500, 'message' => 'Erro interno do servidor ao processar o banco de dados.'];
    } catch (Exception $e) {
        logMessage('ERROR', "Erro inesperado em updatePassword para userId $userId: " . $e->getMessage());
        return ['statusCode' => 500, 'message' => 'Ocorreu um erro inesperado.'];
    }
}

// Carregar as variáveis do arquivo .env
// ATENÇÃO: VERIFIQUE O CAMINHO DO SEU ARQUIVO .ENV NO SEU SERVIDOR.
// O log anterior indicou que o caminho '../../../../.env' resultou em um erro.
// Baseado no log: `/home/u694841519/domains/bspaybr.com/public_html/libs/funcoes/usuario/../../../../.env`
// tentou acessar `/home/u694841519/domains/bspaybr.com/.env`
// Se o .env está na pasta `public_html`, o caminho correto seria `../../../.env`.
try {
    // Mantendo o caminho original que você forneceu, mas com a observação dos logs anteriores.
    loadEnv(__DIR__ . '/../../../.env');
} catch (Exception $e) {
    logMessage('CRITICAL', 'Falha ao carregar o arquivo .env: ' . $e->getMessage());
    header('Content-Type: application/json');
    echo json_encode(['statusCode' => 500, 'message' => 'Erro de configuração do servidor (arquivo .env não encontrado).']);
    exit;
}

// Configurar o cabeçalho HTTP para resposta JSON
header('Content-Type: application/json');
logMessage('INFO', 'Requisição recebida. Processando dados POST.');

// Receber os dados da requisição
$currentPassword = $_POST['senha_atual'] ?? '';
$newPassword = $_POST['nova_senha'] ?? '';
$confirmPassword = $_POST['confirmar_senha'] ?? '';
$pin = $_POST['pin'] ?? '';
$userId = $_SESSION['user_id'] ?? null; // Obter o ID do usuário da sessão

logMessage('DEBUG', "Dados recebidos do POST: Senha Atual (status): " . (empty($currentPassword) ? 'Vazio' : 'Preenchido') .
                      ", Nova Senha (status): " . (empty($newPassword) ? 'Vazio' : 'Preenchido') .
                      ", Confirmar Senha (status): " . (empty($confirmPassword) ? 'Vazio' : 'Preenchido') .
                      ", PIN (status): " . (empty($pin) ? 'Vazio' : 'Preenchido') .
                      ", User ID da sessão: " . ($userId ?? 'Não definido'));

// Verificar se o usuário está autenticado
if (!$userId) {
    logMessage('WARN', 'Tentativa de alteração de senha sem usuário autenticado (userId ausente na sessão).');
    echo json_encode(['statusCode' => 400, 'message' => 'Usuário não autenticado.']);
    exit;
}

// Verificar se as senhas coincidem
if ($newPassword !== $confirmPassword) {
    logMessage('WARN', 'Nova senha e confirmação não coincidem para userId: ' . $userId);
    echo json_encode(['statusCode' => 400, 'message' => 'As senhas não coincidem.']);
    exit;
}

// Validar se todos os campos necessários estão presentes (adicionado para capturar mais erros de input)
if (empty($currentPassword) || empty($newPassword) || empty($confirmPassword) || empty($pin)) {
    logMessage('WARN', 'Campos obrigatórios ausentes na requisição POST para userId: ' . $userId);
    echo json_encode(['statusCode' => 400, 'message' => 'Todos os campos são obrigatórios.']);
    exit;
}

// Atualizar a senha
$response = updatePassword($currentPassword, $newPassword, $userId, $pin);

// Retornar a resposta em formato JSON
logMessage('INFO', "Resposta final enviada ao cliente: " . json_encode($response));
echo json_encode($response);
?>