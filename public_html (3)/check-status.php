<?php
// Define o cabeçalho para que o navegador saiba que a resposta é um JSON
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

// Responde a requisições OPTIONS (preflight)
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

/**
 * Função para registrar logs em um arquivo
 * Útil para depuração de requisições
 */
function logToFile($message) {
    $logFile = __DIR__ . '/logs/check_status_debug.log';
    
    // Cria o diretório de logs se não existir
    $logDir = dirname($logFile);
    if (!is_dir($logDir)) {
        mkdir($logDir, 0755, true);
    }
    
    $timestamp = date('Y-m-d H:i:s');
    file_put_contents($logFile, "[$timestamp] $message" . PHP_EOL, FILE_APPEND | LOCK_EX);
}

/**
 * Função para carregar as variáveis do arquivo .env
 * Garante que o script tenha acesso às credenciais do banco de dados
 */
function loadEnv($file) {
    if (!file_exists($file)) {
        logToFile("ERRO: Arquivo .env não encontrado em: " . $file);
        http_response_code(500);
        die(json_encode([
            "status" => "error", 
            "message" => "Erro de configuração.",
            "code" => "ENV_NOT_FOUND"
        ]));
    }
    
    $lines = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        $line = trim($line);
        
        // Pula comentários e linhas vazias
        if (empty($line) || strpos($line, '#') === 0) {
            continue;
        }
        
        // Verifica se a linha contém '='
        if (strpos($line, '=') === false) {
            continue;
        }
        
        list($key, $value) = explode('=', $line, 2);
        $key = trim($key);
        $value = trim($value);
        
        // Remove aspas do valor se existirem
        $value = trim($value, '"\'');
        
        putenv("$key=$value");
        $_ENV[$key] = $value;
    }
}

/**
 * Função para conectar ao banco de dados
 * Retorna um objeto PDO para interagir com o DB
 */
function connectDb() {
    $dbHost = getenv('DB_HOST') ?: $_ENV['DB_HOST'] ?? 'localhost';
    $dbName = getenv('DB_NAME') ?: $_ENV['DB_NAME'] ?? '';
    $dbUser = getenv('DB_USER') ?: $_ENV['DB_USER'] ?? '';
    $dbPass = getenv('DB_PASS') ?: $_ENV['DB_PASS'] ?? '';
    $dbPort = getenv('DB_PORT') ?: $_ENV['DB_PORT'] ?? '3306';
    
    if (empty($dbName) || empty($dbUser)) {
        logToFile("ERRO: Variáveis de banco de dados não configuradas");
        throw new Exception("Configuração do banco de dados incompleta");
    }
    
    try {
        $dsn = "mysql:host=$dbHost;port=$dbPort;dbname=$dbName;charset=utf8mb4";
        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
            PDO::ATTR_TIMEOUT            => 10,
        ];
        
        $pdo = new PDO($dsn, $dbUser, $dbPass, $options);
        logToFile("Conexão com banco de dados estabelecida com sucesso");
        
        return $pdo;
    } catch (PDOException $e) {
        logToFile("ERRO: Falha na conexão com o banco de dados: " . $e->getMessage());
        throw new Exception("Erro ao conectar ao banco de dados");
    }
}

/**
 * Função para validar e sanitizar o external_id
 */
function validateExternalId($external_id) {
    if (empty($external_id)) {
        return false;
    }
    
    // Remove caracteres não alfanuméricos, hífens e underscores
    $sanitized = preg_replace('/[^a-zA-Z0-9_-]/', '', $external_id);
    
    // Verifica se o ID não está muito longo (máximo 100 caracteres)
    if (strlen($sanitized) > 100) {
        return false;
    }
    
    return $sanitized;
}

/**
 * Função para mapear status do banco para status padronizado
 */
function mapTransactionStatus($dbStatus) {
    $statusMap = [
        'pending' => 'pending',
        'paid' => 'paid',
        'completed' => 'paid',
        'approved' => 'paid',
        'success' => 'paid',
        'cancelled' => 'cancelled',
        'canceled' => 'cancelled',
        'expired' => 'expired',
        'failed' => 'failed',
        'error' => 'failed',
        'rejected' => 'failed'
    ];
    
    $normalizedStatus = strtolower(trim($dbStatus));
    return $statusMap[$normalizedStatus] ?? $normalizedStatus;
}

/**
 * Função para buscar transação por external_id
 */
function getTransactionByExternalId($pdo, $external_id) {
    try {
        // Primeira tentativa: busca por external_id
        $stmt = $pdo->prepare("
            SELECT 
                id, 
                external_id, 
                status, 
                amount, 
                created_at, 
                updated_at,
                payment_method,
                description
            FROM transactions 
            WHERE external_id = :external_id 
            LIMIT 1
        ");
        
        $stmt->bindParam(':external_id', $external_id, PDO::PARAM_STR);
        $stmt->execute();
        
        $transaction = $stmt->fetch();
        
        if ($transaction) {
            logToFile("Transação encontrada - ID: {$transaction['id']}, Status: {$transaction['status']}");
            return $transaction;
        }
        
        // Segunda tentativa: busca por ID se external_id for numérico
        if (is_numeric($external_id)) {
            $stmt = $pdo->prepare("
                SELECT 
                    id, 
                    external_id, 
                    status, 
                    amount, 
                    created_at, 
                    updated_at,
                    payment_method,
                    description
                FROM transactions 
                WHERE id = :id 
                LIMIT 1
            ");
            
            $stmt->bindParam(':id', $external_id, PDO::PARAM_INT);
            $stmt->execute();
            
            $transaction = $stmt->fetch();
            
            if ($transaction) {
                logToFile("Transação encontrada por ID - ID: {$transaction['id']}, Status: {$transaction['status']}");
                return $transaction;
            }
        }
        
        logToFile("Transação não encontrada para external_id: $external_id");
        return null;
        
    } catch (PDOException $e) {
        logToFile("Erro ao buscar transação: " . $e->getMessage());
        throw $e;
    }
}

/**
 * Função para atualizar o último acesso da transação (opcional)
 */
function updateLastChecked($pdo, $transactionId) {
    try {
        $stmt = $pdo->prepare("
            UPDATE transactions 
            SET last_checked = NOW() 
            WHERE id = :id
        ");
        $stmt->bindParam(':id', $transactionId, PDO::PARAM_INT);
        $stmt->execute();
    } catch (PDOException $e) {
        // Log do erro mas não falha a requisição
        logToFile("Erro ao atualizar last_checked: " . $e->getMessage());
    }
}

/**
 * Função principal para processar a requisição
 */
function processRequest() {
    try {
        // 1. Carrega as variáveis de ambiente
        $envPaths = [
            __DIR__ . '/.env',
            __DIR__ . '/../.env',
            __DIR__ . '/../../.env'
        ];
        
        $envLoaded = false;
        foreach ($envPaths as $envPath) {
            if (file_exists($envPath)) {
                loadEnv($envPath);
                $envLoaded = true;
                logToFile("Arquivo .env carregado de: $envPath");
                break;
            }
        }
        
        if (!$envLoaded) {
            logToFile("AVISO: Nenhum arquivo .env encontrado");
        }
        
        // 2. Conecta ao banco de dados
        $pdo = connectDb();
        
        // 3. Obtém e valida o external_id
        $external_id = $_GET['external_id'] ?? $_POST['external_id'] ?? null;
        
        if (!$external_id) {
            logToFile("ERRO: external_id não fornecido");
            http_response_code(400);
            return json_encode([
                "status" => "error", 
                "message" => "ID da transação não fornecido.",
                "code" => "MISSING_EXTERNAL_ID"
            ]);
        }
        
        $sanitized_id = validateExternalId($external_id);
        if (!$sanitized_id) {
            logToFile("ERRO: external_id inválido: $external_id");
            http_response_code(400);
            return json_encode([
                "status" => "error", 
                "message" => "ID da transação inválido.",
                "code" => "INVALID_EXTERNAL_ID"
            ]);
        }
        
        logToFile("Verificando status para external_id: $sanitized_id");
        
        // 4. Busca a transação
        $transaction = getTransactionByExternalId($pdo, $sanitized_id);
        
        if (!$transaction) {
            logToFile("Transação não encontrada: $sanitized_id");
            http_response_code(404);
            return json_encode([
                "status" => "not_found", 
                "message" => "Transação não encontrada.",
                "code" => "TRANSACTION_NOT_FOUND"
            ]);
        }
        
        // 5. Atualiza último acesso (opcional)
        updateLastChecked($pdo, $transaction['id']);
        
        // 6. Mapeia o status
        $mappedStatus = mapTransactionStatus($transaction['status']);
        
        // 7. Prepara a resposta
        $response = [
            "status" => $mappedStatus,
            "transaction_id" => $transaction['id'],
            "external_id" => $transaction['external_id'],
            "amount" => $transaction['amount'] ?? null,
            "created_at" => $transaction['created_at'] ?? null,
            "updated_at" => $transaction['updated_at'] ?? null
        ];
        
        // Adiciona informações extras se necessário
        if (isset($transaction['description']) && !empty($transaction['description'])) {
            $response['description'] = $transaction['description'];
        }
        
        if (isset($transaction['payment_method']) && !empty($transaction['payment_method'])) {
            $response['payment_method'] = $transaction['payment_method'];
        }
        
        logToFile("Status retornado: $mappedStatus para external_id: $sanitized_id");
        
        return json_encode($response);
        
    } catch (Exception $e) {
        logToFile("ERRO GERAL: " . $e->getMessage());
        http_response_code(500);
        return json_encode([
            "status" => "error", 
            "message" => "Erro interno do servidor.",
            "code" => "INTERNAL_ERROR"
        ]);
    }
}

// Executa o processamento principal
try {
    $result = processRequest();
    echo $result;
} catch (Throwable $e) {
    logToFile("ERRO CRÍTICO: " . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        "status" => "error", 
        "message" => "Erro crítico do servidor.",
        "code" => "CRITICAL_ERROR"
    ]);
}

// Log da requisição completa (para debug)
logToFile("Requisição processada - Method: " . $_SERVER['REQUEST_METHOD'] . 
          " - IP: " . ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? 'unknown') .
          " - User-Agent: " . ($_SERVER['HTTP_USER_AGENT'] ?? 'unknown'));
?>