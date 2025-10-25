<?php
session_start();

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
        $key = trim($key);
        $value = trim($value);

        putenv("$key=$value");
        $_ENV[$key] = $value;
    }
}

// Carregar as variáveis do arquivo .env
loadEnv(__DIR__ . '/.env');

// Lógica de conexão e busca de informações do site
function getSiteConfig() {
    try {
        $dbHost = getenv('DB_HOST');
        $dbName = getenv('DB_NAME');
        $dbUser = getenv('DB_USER');
        $dbPass = getenv('DB_PASS');

        $pdo = new PDO("mysql:host=$dbHost;dbname=$dbName", $dbUser, $dbPass);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        $query = "SELECT site_name, site_favicon, site_logo, site_toggle_logo, primary_color, secondary_color FROM config LIMIT 1";
        $stmt = $pdo->prepare($query);
        $stmt->execute();
        return $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        die("Erro ao conectar ao banco de dados: " . $e->getMessage());
    }
}

$siteConfig = getSiteConfig();

// CONEXÃO PARA BUSCAR O PEDIDO
try {
    $dbHost = $_ENV['DB_HOST'] ?? null;
    $dbName = $_ENV['DB_NAME'] ?? null;
    $dbUser = $_ENV['DB_USER'] ?? null;
    $dbPass = $_ENV['DB_PASS'] ?? null;

    if (!$dbHost || !$dbName || !$dbUser) {
        throw new Exception("Variáveis de ambiente do banco de dados não estão configuradas corretamente.");
    }

    $dsn = "mysql:host=$dbHost;dbname=$dbName;charset=utf8mb4";
    $pdo = new PDO($dsn, $dbUser, $dbPass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec("SET time_zone = '-03:00'");
    $pdo->exec("SET sql_mode = ''");
} catch (PDOException $e) {
    die("Erro ao conectar ao banco de dados: " . $e->getMessage());
} catch (Exception $e) {
    die("Erro de configuração: " . $e->getMessage());
}

// Verificar transaction_id
$transactionId = $_GET['transaction_id'] ?? '';
if (empty($transactionId)) {
    http_response_code(404);
    die("ID da transação inválido.");
}

// Buscar informações do pedido
$stmt = $pdo->prepare("
    SELECT o.*, p.name as product_name, p.description as product_description, 
           p.digital_download_link, u.username as seller_name
    FROM orders o 
    JOIN products p ON o.product_id = p.id 
    JOIN users u ON o.seller_user_id = u.id
    WHERE o.transaction_id = ? AND o.status = 'paid'
");
$stmt->execute([$transactionId]);
$order = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$order) {
    http_response_code(404);
    die("Pedido não encontrado ou ainda não foi pago.");
}

function formatMoney($value) {
    return number_format($value ?? 0, 2, ',', '.');
}

function formatDateTime($datetime) {
    return date('d/m/Y \à\s H:i', strtotime($datetime));
}
?>

<!DOCTYPE html>
<html lang="pt-br">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, minimum-scale=1.0, user-scalable=no">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <title>Pagamento Realizado com Sucesso - SilverPay</title>
    <meta name="Description" content="Pagamento realizado com sucesso">
    <meta name="Author" content="SilverPay">
    <link rel="icon" href="<?= htmlspecialchars($siteConfig['site_favicon']); ?>" type="image/x-icon">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary-color: #10b981;
            --primary-dark-color: #059669;
            --text-color: #1e293b;
            --secondary-text-color: #64748b;
            --background-color: #f8fafc;
            --card-background-color: #ffffff;
            --border-color: #e2e8f0;
            --success-color: #10b981;
            --success-light: #d1fae5;
            --warning-color: #f59e0b;
            --warning-light: #fef3c7;
        }

        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            background: linear-gradient(135deg, var(--background-color) 0%, #f1f5f9 100%);
            color: var(--text-color);
            line-height: 1.6;
            min-height: 100vh;
        }

        .header {
            background: var(--card-background-color);
            border-bottom: 1px solid var(--border-color);
            box-shadow: 0 1px 3px rgba(0,0,0,0.05);
            padding: 1rem 0;
        }

        .header .container-fluid {
            display: flex;
            justify-content: center;
            align-items: center;
        }

        .header-logo {
            height: 40px;
            display: block;
        }

        .success-container {
            max-width: 600px;
            margin: 2rem auto;
            padding: 0 1rem;
        }

        .success-card {
            background: var(--card-background-color);
            border-radius: 16px;
            padding: 2rem;
            box-shadow: 0 10px 25px rgba(0,0,0,0.1);
            border: 1px solid var(--border-color);
            text-align: center;
        }

        .success-animation {
            margin-bottom: 2rem;
        }

        .success-icon {
            width: 80px;
            height: 80px;
            background: var(--success-color);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 1rem;
            color: white;
            font-size: 2rem;
            animation: successPulse 2s ease-in-out infinite;
        }

        @keyframes successPulse {
            0%, 100% { transform: scale(1); }
            50% { transform: scale(1.05); }
        }

        .success-title {
            font-size: 1.75rem;
            font-weight: 700;
            color: var(--success-color);
            margin-bottom: 0.5rem;
        }

        .success-message {
            color: var(--secondary-text-color);
            font-size: 1.1rem;
            margin-bottom: 2rem;
        }

        .download-section {
            background: var(--success-light);
            border-radius: 12px;
            padding: 1.5rem;
            margin: 2rem 0;
            border: 1px solid var(--success-color);
        }

        .download-button {
            background: var(--success-color);
            color: white;
            padding: 0.75rem 1.5rem;
            border-radius: 8px;
            text-decoration: none;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            transition: all 0.2s ease;
            border: none;
            cursor: pointer;
            font-size: 0.95rem;
        }

        .download-button:hover {
            background: var(--primary-dark-color);
            transform: translateY(-1px);
            color: white;
            text-decoration: none;
        }

        .alert-section {
            background: var(--warning-light);
            border: 1px solid var(--warning-color);
            border-radius: 12px;
            padding: 1.5rem;
            margin: 1.5rem 0;
            text-align: left;
        }

        .alert-section h5 {
            color: var(--warning-color);
            font-weight: 600;
            margin-bottom: 0.75rem;
            font-size: 1rem;
        }

        .alert-section p {
            color: var(--text-color);
            margin-bottom: 0;
            font-size: 0.9rem;
        }

        .security-warning {
            background: #fee2e2;
            border: 1px solid #ef4444;
            border-radius: 12px;
            padding: 1.5rem;
            margin: 1.5rem 0;
            text-align: left;
        }

        .security-warning h5 {
            color: #ef4444;
            font-weight: 600;
            margin-bottom: 1rem;
            font-size: 1rem;
        }

        .security-warning p {
            color: var(--text-color);
            margin-bottom: 1rem;
            font-size: 0.9rem;
        }

        .whatsapp-button {
            background: #25d366;
            color: white;
            padding: 0.75rem 1.5rem;
            border-radius: 8px;
            text-decoration: none;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            transition: all 0.2s ease;
            border: none;
            cursor: pointer;
            font-size: 0.95rem;
        }

        .whatsapp-button:hover {
            background: #20ba5a;
            transform: translateY(-1px);
            color: white;
            text-decoration: none;
        }

        .footer {
            background-color: var(--card-background-color);
            padding: 1.5rem 1rem;
            text-align: center;
            border-top: 1px solid var(--border-color);
            color: var(--secondary-text-color);
            margin-top: 3rem;
        }

        .no-download {
            color: var(--secondary-text-color);
            font-style: italic;
            padding: 1rem;
            background: var(--background-color);
            border-radius: 8px;
            border: 1px solid var(--border-color);
        }

        @media (max-width: 768px) {
            .success-card {
                padding: 1.5rem;
                margin: 1rem;
            }
            
            .download-button, .whatsapp-button {
                width: 100%;
                justify-content: center;
            }
        }
    </style>
</head>

<body>
    <header class="header">
        <div class="container-fluid">
            <?php if (!empty($siteConfig['site_logo'])): ?>
                <img src="<?= htmlspecialchars($siteConfig['site_logo']); ?>" alt="Logo" class="header-logo">
            <?php endif; ?>
        </div>
    </header>

    <div class="success-container">
        <div class="success-card">
            <div class="success-animation">
                <div class="success-icon">
                    <i class="fas fa-check"></i>
                </div>
                <h1 class="success-title">Pagamento Realizado!</h1>
                <p class="success-message">
                    Sua compra foi processada com sucesso.
                </p>
            </div>

            <!-- Seção de Download -->
            <?php if (!empty($order['digital_download_link'])): ?>
                <div class="download-section">
                    <h5 style="color: var(--success-color); margin-bottom: 1rem;">
                        <i class="fas fa-download me-2"></i>Download do Produto
                    </h5>
                    <p style="margin-bottom: 1rem; color: var(--text-color);">
                        Seu produto digital está pronto para download:
                    </p>
                    <a href="<?= htmlspecialchars($order['digital_download_link']) ?>" target="_blank" class="download-button">
                        <i class="fas fa-download"></i>
                        Baixar Agora
                    </a>
                </div>
            <?php else: ?>
                <div class="no-download">
                    <i class="fas fa-info-circle me-2"></i>
                    Este produto não possui download digital disponível.
                </div>
            <?php endif; ?>

            <!-- Alerta sobre Spam -->
            <div class="alert-section">
                <h5>
                    <i class="fas fa-exclamation-triangle me-2"></i>Verifique sua caixa de spam
                </h5>
                <p>
                    Se você não recebeu o e-mail de confirmação, verifique sua pasta de spam ou lixo eletrônico. 
                    Às vezes, e-mails automáticos podem ser direcionados para essas pastas.
                </p>
            </div>

            <!-- Aviso de Segurança -->
            <div class="security-warning">
                <h5>
                    <i class="fas fa-shield-alt me-2"></i>Acha que caiu em um golpe?
                </h5>
                <p>
                    Se você suspeita de alguma irregularidade ou não reconhece esta compra, 
                    entre em contato imediatamente com o suporte da SilverPay.
                </p>
                <a href="https://wa.me/5562976017200" target="_blank" class="whatsapp-button">
                    <i class="fab fa-whatsapp"></i>
                    Contatar Suporte via WhatsApp
                </a>
            </div>
        </div>
    </div>

    <footer class="footer">
        <div class="container-fluid">
            <p class="mb-0">Pagamento processado com segurança pela SilverPay. © <?= date('Y') ?> Todos os direitos reservados.</p>
        </div>
    </footer>

</body>
</html>