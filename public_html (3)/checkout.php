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

// Função para buscar taxas globais do sistema
function getGlobalTaxes($pdo) {
    try {
        $stmt = $pdo->prepare("SELECT tax_min, tax_cashin FROM config LIMIT 1");
        $stmt->execute();
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        
        return [
            'tax_fixa_global' => $result['tax_min'] ?? 0.0,        // Taxa fixa global
            'tax_cashin' => $result['tax_cashin'] ?? 10.0  // Taxa cashIn global
        ];
    } catch (PDOException $e) {
        // Em caso de erro, usar valores padrão
        return [
            'tax_fixa_global' => 0.0,
            'tax_cashin' => 10.0
        ];
    }
}

// Função para calcular taxas do produto
function calculateTaxes($amount, $userTaxes, $globalTaxes) {
    // Determinar qual taxa percentual usar (prioridade: custom > global)
    $taxPercentage = (!is_null($userTaxes['tax_cashin_custom']) && $userTaxes['tax_cashin_custom'] > 0) 
        ? $userTaxes['tax_cashin_custom'] 
        : $globalTaxes['tax_cashin'];

    // Determinar qual taxa fixa usar (prioridade: custom > global)
    $fixedTax = (!is_null($userTaxes['tax_fixa_custom']) && $userTaxes['tax_fixa_custom'] > 0)
        ? $userTaxes['tax_fixa_custom']
        : $globalTaxes['tax_fixa_global'];

    // Calcular taxas
    $percentageTaxAmount = $amount * ($taxPercentage / 100);
    $totalTaxAmount = $percentageTaxAmount + $fixedTax;
    $netAmount = $amount - $totalTaxAmount;

    return [
        'tax_percentage' => $taxPercentage,
        'tax_fixed' => $fixedTax,
        'tax_percentage_amount' => $percentageTaxAmount,
        'tax_total_amount' => $totalTaxAmount,
        'net_amount' => max(0, $netAmount), // Garante que não fique negativo
        'original_amount' => $amount
    ];
}

$siteConfig = getSiteConfig();
$primaryRgb = isset($siteConfig['primary_color']) ? $siteConfig['primary_color'] : '0, 203, 161';
$secondaryRgb = isset($siteConfig['secondary_color']) ? $siteConfig['secondary_color'] : '69, 214, 91';

// CONEXÃO ADICIONAL PARA O CHECKOUT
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

// Get checkout link
$checkoutLink = $_GET['link'] ?? '';
if (empty($checkoutLink)) {
    http_response_code(404);
    die("Link inválido.");
}

// Load product with user credentials and tax settings
$stmt = $pdo->prepare("
    SELECT p.*, u.username as seller_name, uk.client_id, uk.client_secret,
           u.tax_cashin_custom, u.tax_fixa_custom
    FROM products p 
    JOIN users u ON p.user_id = u.id 
    LEFT JOIN users_integration_keys uk ON p.user_id = uk.user_id
    WHERE p.checkout_link = ? AND p.status = 'active'
");
$stmt->execute([$checkoutLink]);
$product = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$product) {
    http_response_code(404);
    die("Produto não encontrado ou inativo.");
}

if (empty($product['client_id']) || empty($product['client_secret'])) {
    http_response_code(500);
    die("Erro ao processar o pagamento. As credenciais de pagamento do vendedor estão ausentes ou inválidas.");
}

// Buscar taxas globais
$globalTaxes = getGlobalTaxes($pdo);

// Preparar dados de taxas do usuário
$userTaxes = [
    'tax_cashin_custom' => $product['tax_cashin_custom'],
    'tax_fixa_custom' => $product['tax_fixa_custom']
];

// Calcular taxas do produto
$taxCalculation = calculateTaxes($product['price'], $userTaxes, $globalTaxes);

$success = '';
$error = '';
$orderCreated = false;
$pixCode = '';
$transactionId = '';
$expiresAt = null;

if (isset($_GET['transaction_id'])) {
    $transactionId = $_GET['transaction_id'];

    $stmt = $pdo->prepare("SELECT * FROM orders WHERE transaction_id = ? AND seller_user_id = ?");
    $stmt->execute([$transactionId, $product['user_id']]);
    $order = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($order && $order['status'] === 'pending' && strtotime($order['expires_at']) > time()) {
        $orderCreated = true;
        $pixCode = $order['pix_code'];
        $expiresAt = $order['expires_at'];
    }
}

// Process payment
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$orderCreated) {
    $customerName = trim($_POST['customer_name'] ?? '');
    $customerEmail = trim($_POST['customer_email'] ?? '');
    $customerPhone = trim($_POST['customer_phone'] ?? '');

    if (empty($customerName) || empty($customerEmail)) {
        $error = "Nome e e-mail são obrigatórios.";
    } elseif (!filter_var($customerEmail, FILTER_VALIDATE_EMAIL)) {
        $error = "E-mail inválido.";
    } else {
        try {
            $amount = $product['price'];
            
            // Usar o cálculo correto de taxas
            $taxAmount = $taxCalculation['tax_total_amount'];
            $netAmount = $taxCalculation['net_amount'];

            $transactionId = 'TXN' . time() . bin2hex(random_bytes(4));
            $expiresAt = date('Y-m-d H:i:s', time() + (15 * 60));

            // Inserir pedido simplificado (taxas ficam nas tabelas originais)
            $stmt = $pdo->prepare("
                INSERT INTO orders (product_id, seller_user_id, customer_name, customer_email, customer_phone,
                                    amount, tax_amount, net_amount, transaction_id, status, expires_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending', ?)
            ");
            $stmt->execute([
                $product['id'], 
                $product['user_id'], 
                $customerName, 
                $customerEmail, 
                $customerPhone,
                $amount, 
                $taxAmount, 
                $netAmount,
                $transactionId, 
                $expiresAt
            ]);
            
            $orderId = $pdo->lastInsertId();
            
            $apiUrl = 'https://silverpay.io/v3/pix/qrcode';
            $webhookUrl = 'https://' . $_SERVER['HTTP_HOST'] . '/libs/bspay/webhook.php';

            $postData = [
                'client_id' => $product['client_id'],
                'client_secret' => $product['client_secret'],
                'nome' => $customerName,
                'cpf' => '',
                'valor' => $amount,
                'descricao' => 'Pagamento: ' . $product['name'],
                'urlnoty' => $webhookUrl
            ];

            $ch = curl_init($apiUrl);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($postData));
            curl_setopt($ch, CURLOPT_HTTPHEADER, [
                'Content-Type: application/x-www-form-urlencoded',
                'User-Agent: SilverPay-Checkout/1.0'
            ]);
            curl_setopt($ch, CURLOPT_TIMEOUT, 30);

            $response = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            if ($httpCode !== 200) {
                throw new Exception("Erro na API SilverPay: HTTP $httpCode");
            }

            $apiResponse = json_decode($response, true);

            if (!isset($apiResponse['qrcode']) || !isset($apiResponse['transactionId'])) {
                throw new Exception("Resposta inválida da API: " . $response);
            }

            $pixCode = $apiResponse['qrcode'];
            $pixQrCodeUrl = 'https://api.qrserver.com/v1/create-qr-code/?size=200x200&data=' . urlencode($pixCode);

            $stmt = $pdo->prepare("
                UPDATE orders 
                SET pix_qr_code = ?, pix_code = ?, api_transaction_id = ?
                WHERE id = ?
            ");
            $stmt->execute([
                $pixQrCodeUrl,
                $pixCode,
                $apiResponse['transactionId'],
                $orderId
            ]);
            
            header("Location: checkout.php?link=" . urlencode($checkoutLink) . "&transaction_id=" . urlencode($transactionId));
            exit();

        } catch (Exception $e) {
            $error = "Erro ao processar pedido: " . $e->getMessage();
            error_log("Checkout Error: " . $e->getMessage());
        }
    }
}

function formatMoney($value) {
    return number_format($value ?? 0, 2, ',', '.');
}
?>

<!DOCTYPE html>
<html lang="pt-br">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, minimum-scale=1.0, user-scalable=no">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <title> Checkout - <?= htmlspecialchars($product['name']); ?> </title>
    <meta name="Description" content="Checkout de pagamento por Pix">
    <meta name="Author" content="SilverPay">
    <meta name="keywords" content="Gateway de pagamento, pix, checkout">
    <link rel="icon" href="<?= htmlspecialchars($siteConfig['site_favicon']); ?>" type="image/x-icon">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary-color: #6366f1;
            --primary-dark-color: #4f46e5;
            --text-color: #1e293b;
            --secondary-text-color: #64748b;
            --background-color: #f8fafc;
            --card-background-color: #ffffff;
            --border-color: #e2e8f0;
            --font-size-small: 0.875rem;
            --font-size-base: 1rem;
            --font-size-lg: 1.125rem;
            --font-size-xl: 1.25rem;
        }

        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            background: linear-gradient(135deg, var(--background-color) 0%, #f1f5f9 100%);
            color: var(--text-color);
            line-height: 1.6;
            min-height: 100vh;
            font-size: var(--font-size-base);
            overflow: hidden; /* Evita scrollbar durante o carregamento */
        }

        /* Loader */
        #loader-wrapper {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            display: flex;
            align-items: center;
            justify-content: center;
            background-color: var(--card-background-color);
            z-index: 9999;
            transition: opacity 0.5s ease-in-out;
        }
        #loader-wrapper.hidden {
            opacity: 0;
            visibility: hidden;
        }
        #loader {
            width: 80px;
            height: 80px;
            animation: spin 1s linear infinite;
        }
        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }

        /* Content */
        #checkout-content {
            opacity: 0;
            transition: opacity 0.5s ease-in-out;
            visibility: hidden;
        }
        #checkout-content.visible {
            opacity: 1;
            visibility: visible;
        }

        /* Header */
        .header {
            background: var(--card-background-color);
            border-bottom: 1px solid var(--border-color);
            box-shadow: 0 1px 3px rgba(0,0,0,0.05);
            padding: 1rem 0;
            position: sticky;
            top: 0;
            z-index: 100;
        }
        .header .container-fluid {
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .header-logo {
            height: 40px;
            display: block;
        }

        .secure-badge {
            color: #10b981;
            font-size: var(--font-size-small);
            font-weight: 500;
        }

        /* Product Header at Top */
        .product-header {
            max-width: 900px;
            margin: 2rem auto 1rem;
            padding: 0 1rem;
            background: var(--card-background-color);
            border-radius: 16px;
            box-shadow: 0 4px 6px -1px rgba(0,0,0,0.05);
            border: 1px solid var(--border-color);
            display: flex;
            gap: 2rem;
            align-items: center;
            padding: 2rem;
        }

        .product-image-top {
            flex-shrink: 0;
            width: 200px;
            height: 200px;
            background-color: var(--background-color);
            border-radius: 16px;
            border: 2px solid var(--border-color);
            overflow: hidden;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .product-image-top img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .product-placeholder {
            color: var(--secondary-text-color);
            font-size: 2rem;
        }

        .product-info-top {
            flex: 1;
            display: flex;
            flex-direction: column;
            justify-content: center;
        }

        .product-title-top {
            font-size: 1.75rem;
            font-weight: 700;
            color: #0f172a;
            margin-bottom: 0.75rem;
            line-height: 1.3;
        }

        .product-description-top {
            color: var(--secondary-text-color);
            margin-bottom: 1.5rem;
            font-size: var(--font-size-base);
            line-height: 1.5;
        }

        .product-price-top {
            font-size: 2.25rem;
            font-weight: 800;
            color: var(--primary-color);
            margin-top: auto;
        }

        /* Main Content */
        .main-container {
            max-width: 900px;
            margin: 2rem auto;
            padding: 0 1rem;
            display: grid;
            grid-template-columns: 1fr 350px;
            gap: 2rem;
            align-items: start;
        }

        .checkout-form, .product-summary {
            background: var(--card-background-color);
            border-radius: 12px;
            padding: 1.5rem;
            box-shadow: 0 4px 6px -1px rgba(0,0,0,0.05);
            border: 1px solid var(--border-color);
        }

        .product-summary {
            position: sticky;
            top: 1.5rem;
        }
        
        .product-image-container {
            width: 100%;
            position: relative;
            background-color: var(--background-color);
            border-radius: 8px;
            border: 1px solid var(--border-color);
            margin-bottom: 1.5rem;
            overflow: hidden;
            padding-top: 100%; /* Proporção 1:1 */
        }
        
        .product-image-container img {
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            max-width: 100%;
            max-height: 100%;
            object-fit: contain;
        }
        
        .product-image-container.placeholder {
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 3rem;
            color: var(--border-color);
        }

        .product-title {
            font-size: var(--font-size-lg);
            font-weight: 700;
            color: #0f172a;
            margin-bottom: 0.5rem;
        }

        .product-description {
            color: var(--secondary-text-color);
            margin-bottom: 1rem;
            font-size: var(--font-size-small);
        }

        .product-price {
            font-size: 1.75rem;
            font-weight: 800;
            color: var(--primary-color);
            margin-bottom: 1rem;
        }

        /* Tax breakdown info */
        .tax-breakdown {
            background: rgba(99, 102, 241, 0.05);
            border: 1px dashed var(--primary-color);
            border-radius: 8px;
            padding: 0.75rem;
            margin-top: 1rem;
            font-size: var(--font-size-small);
        }

        .tax-breakdown .tax-row {
            display: flex;
            justify-content: space-between;
            margin-bottom: 0.25rem;
        }

        .tax-breakdown .tax-row:last-child {
            margin-bottom: 0;
            font-weight: 600;
            padding-top: 0.25rem;
            border-top: 1px solid rgba(99, 102, 241, 0.2);
        }

        /* Forms and Payment */
        .section-title {
            font-size: var(--font-size-lg);
            font-weight: 700;
            color: #0f172a;
            margin-bottom: 1rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .section-icon {
            width: 28px;
            height: 28px;
            background: var(--primary-color);
            color: white;
            border-radius: 6px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.75rem;
        }

        .form-group {
            margin-bottom: 1rem;
        }

        .form-label {
            display: block;
            font-size: var(--font-size-small);
            font-weight: 600;
            color: #374151;
            margin-bottom: 0.25rem;
        }

        .form-control {
            width: 100%;
            padding: 0.75rem 0.75rem;
            border: 1px solid var(--border-color);
            border-radius: 8px;
            font-size: var(--font-size-base);
            transition: all 0.2s ease;
            background: var(--card-background-color);
        }

        .form-control:focus {
            outline: none;
            border-color: var(--primary-color);
            box-shadow: 0 0 0 2px rgba(99, 102, 241, 0.1);
        }

        .payment-method {
            border: 1px solid var(--primary-color);
            border-radius: 12px;
            padding: 1rem;
            background: rgba(99, 102, 241, 0.02);
            margin-bottom: 1rem;
        }

        .payment-header {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            margin-bottom: 0.5rem;
        }

        .payment-icon {
            width: 40px;
            height: 40px;
            background: linear-gradient(135deg, var(--primary-color), var(--primary-dark-color));
            border-radius: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: var(--font-size-lg);
        }

        .btn-checkout {
            width: 100%;
            background: linear-gradient(135deg, var(--primary-color), var(--primary-dark-color));
            color: white;
            border: none;
            padding: 0.8rem 1.5rem;
            border-radius: 8px;
            font-size: var(--font-size-base);
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            transition: all 0.2s ease;
            box-shadow: 0 4px 6px -1px rgba(0,0,0,0.1);
            cursor: pointer;
            position: relative;
            overflow: hidden;
        }

        .btn-checkout:hover:not(:disabled) {
            transform: translateY(-1px);
            box-shadow: 0 6px 10px -2px rgba(0,0,0,0.1);
            background: linear-gradient(135deg, var(--primary-dark-color), #4338ca);
        }

        .btn-checkout:disabled {
            opacity: 0.8;
            cursor: not-allowed;
            transform: none;
        }

        .btn-spinner {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 0.75rem;
        }

        .spinner {
            width: 20px;
            height: 20px;
            border: 2px solid rgba(255, 255, 255, 0.3);
            border-radius: 50%;
            border-top-color: white;
            animation: spin 1s ease-in-out infinite;
        }

        @keyframes spin {
            to { transform: rotate(360deg); }
        }

        /* PIX Instructions */
        .pix-payment {
            text-align: center;
            padding: 1rem 0;
        }

        .mini-product-info {
            display: flex;
            align-items: center;
            gap: 1rem;
            background: var(--background-color);
            border-radius: 8px;
            padding: 1rem;
            margin: 1rem 0;
            text-align: left;
        }

        .mini-product-image {
            width: 50px;
            height: 50px;
            border-radius: 6px;
            overflow: hidden;
            border: 1px solid var(--border-color);
            display: flex;
            align-items: center;
            justify-content: center;
            background: var(--card-background-color);
            flex-shrink: 0;
        }

        .mini-product-image img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .mini-product-image i {
            color: var(--secondary-text-color);
            font-size: 1.25rem;
        }

        .mini-product-details h4 {
            font-size: 0.9rem;
            font-weight: 600;
            margin: 0 0 0.25rem 0;
            color: var(--text-color);
        }

        .mini-product-price {
            font-size: 1rem;
            font-weight: 700;
            color: var(--primary-color);
        }

        .payment-instructions {
            background: linear-gradient(135deg, #f0f9ff 0%, #e0f2fe 100%);
            border-radius: 12px;
            padding: 1.5rem;
            margin: 1.5rem 0;
            text-align: left;
        }

        .payment-instructions h5 {
            color: var(--primary-color);
            font-weight: 700;
            margin-bottom: 1rem;
            font-size: 1.1rem;
        }

        .instruction-steps {
            display: flex;
            flex-direction: column;
            gap: 0.75rem;
        }

        .step {
            display: flex;
            align-items: center;
            gap: 1rem;
        }

        .step-number {
            width: 32px;
            height: 32px;
            background: var(--primary-color);
            color: white;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
            font-size: 0.9rem;
            flex-shrink: 0;
        }

        .step-text {
            color: var(--text-color);
            font-weight: 500;
        }

        .pulse-loader {
            width: 16px;
            height: 16px;
            background: #f59e0b;
            border-radius: 50%;
            animation: pulse 2s ease-in-out infinite;
            margin-right: 0.5rem;
        }

        @keyframes pulse {
            0%, 100% { opacity: 1; transform: scale(1); }
            50% { opacity: 0.5; transform: scale(1.1); }
        }

        .status-icon {
            display: inline-flex;
            align-items: center;
        }

        /* Payment Confirmation Animation */
        .payment-confirmed-overlay {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: linear-gradient(135deg, rgba(16, 185, 129, 0.95) 0%, rgba(5, 150, 105, 0.95) 100%);
            z-index: 10000;
            display: flex;
            align-items: center;
            justify-content: center;
            animation: fadeInConfirmation 0.5s ease-out;
        }

        .confirmation-content {
            text-align: center;
            color: white;
            max-width: 400px;
            padding: 2rem;
        }

        .confirmation-icon {
            width: 100px;
            height: 100px;
            background: rgba(255, 255, 255, 0.2);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 1.5rem;
            font-size: 3rem;
            animation: bounceIn 0.8s ease-out;
        }

        .confirmation-title {
            font-size: 2rem;
            font-weight: 700;
            margin-bottom: 1rem;
        }

        .confirmation-message {
            font-size: 1.1rem;
            margin-bottom: 1.5rem;
            opacity: 0.9;
        }

        .countdown-timer {
            font-size: 1.25rem;
            font-weight: 600;
            background: rgba(255, 255, 255, 0.2);
            padding: 0.75rem 1.5rem;
            border-radius: 25px;
            display: inline-block;
        }

        @keyframes fadeInConfirmation {
            0% { opacity: 0; transform: scale(0.8); }
            100% { opacity: 1; transform: scale(1); }
        }

        @keyframes bounceIn {
            0% { transform: scale(0); }
            50% { transform: scale(1.1); }
            100% { transform: scale(1); }
        }

        .pix-qr {
            background: var(--card-background-color);
            border-radius: 12px;
            padding: 1rem;
            margin: 1rem 0;
            box-shadow: 0 4px 6px -1px rgba(0,0,0,0.1);
            display: inline-block;
        }

        .pix-code {
            background: var(--background-color);
            border: 1px dashed var(--border-color);
            border-radius: 6px;
            padding: 0.75rem;
            font-family: 'Courier New', monospace;
            font-size: var(--font-size-small);
            word-break: break-all;
            margin: 0.75rem 0;
            text-align: left;
        }

        .copy-btn {
            background: var(--secondary-text-color);
            color: white;
            border: none;
            padding: 0.4rem 0.8rem;
            border-radius: 5px;
            font-size: var(--font-size-small);
            cursor: pointer;
            transition: all 0.2s ease;
        }

        .copy-btn:hover {
            background: #475569;
        }

        .timer {
            background: #f59e0b;
            color: white;
            padding: 0.6rem 1rem;
            border-radius: 20px;
            font-weight: 600;
            margin: 1rem 0;
            display: inline-block;
            font-size: var(--font-size-small);
        }

        .alert {
            padding: 0.8rem 1rem;
            border-radius: 8px;
            margin-bottom: 1rem;
            border: none;
            font-weight: 500;
            font-size: var(--font-size-small);
        }

        .alert-success {
            background: rgba(40, 167, 69, 0.2);
            color: #28a745;
            border-left: 4px solid #28a745;
        }

        .alert-danger {
            background: rgba(220, 53, 69, 0.2);
            color: #dc3545;
            border-left: 4px solid #dc3545;
        }

        .alert-warning {
            background: rgba(255, 193, 7, 0.2);
            color: #ffc107;
            border-left: 4px solid #ffc107;
        }
        
        .success-animation {
            text-align: center;
            padding: 2rem 1rem;
        }

        .success-icon {
            width: 60px;
            height: 60px;
            background: #10b981;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 1rem;
            color: white;
            font-size: 1.5rem;
            animation: bounce 0.6s ease-out;
        }

        @keyframes bounce {
            0%, 20%, 50%, 80%, 100% { transform: translateY(0); }
            40% { transform: translateY(-8px); }
            60% { transform: translateY(-4px); }
        }

        /* Footer */
        .footer {
            background-color: var(--card-background-color);
            padding: 1.5rem 1rem;
            text-align: center;
            border-top: 1px solid var(--border-color);
            color: var(--secondary-text-color);
            margin-top: 2rem;
        }

        /* Seller Info */
        .seller-info {
            background: var(--background-color);
            border-radius: 8px;
            padding: 0.5rem 1rem;
            margin-top: 1rem;
            border: 1px solid var(--border-color);
            text-align: center;
        }
        .seller-info .label {
            font-size: 0.65rem; /* Fonte ainda menor */
            color: var(--secondary-text-color);
            text-transform: uppercase;
            font-weight: 600;
            margin-bottom: 0.25rem;
        }
        .seller-info .name {
            font-size: 0.8rem; /* Fonte menor */
            font-weight: 600;
            text-transform: lowercase;
            color: var(--secondary-text-color);
            margin-bottom: 0;
        }

        @media (max-width: 768px) {
            .product-header {
                flex-direction: column;
                text-align: center;
                padding: 1.5rem;
                margin: 1rem;
            }
            
            .product-image-top {
                width: 150px;
                height: 150px;
            }
            
            .product-title-top {
                font-size: 1.5rem;
            }
            
            .product-price-top {
                font-size: 1.75rem;
            }
            
            .mini-product-info {
                flex-direction: column;
                text-align: center;
                gap: 0.75rem;
            }
            
            .instruction-steps {
                gap: 1rem;
            }
            
            .step {
                flex-direction: column;
                text-align: center;
                gap: 0.5rem;
            }
            
            .main-container {
                grid-template-columns: 1fr;
                gap: 1rem;
                margin: 1rem auto;
            }
            .product-summary {
                order: 2;
                position: relative;
                top: unset;
            }
            .checkout-form {
                order: 1;
            }
            .header-logo {
                height: 30px;
            }
        }
    </style>
</head>

<body>
    <div id="loader-wrapper">
        <img src="assets/images/media/loader.svg" alt="Carregando..." id="loader">
    </div>

    <div id="checkout-content">
        <header class="header">
            <div class="container-fluid">
                <div class="header-item">
                    <?php if (!empty($siteConfig['site_logo'])): ?>
                        <img src="<?= htmlspecialchars($siteConfig['site_logo']); ?>" alt="Logo" class="header-logo d-none d-md-inline-block">
                    <?php endif; ?>
                    <?php if (!empty($siteConfig['site_toggle_logo'])): ?>
                        <img src="<?= htmlspecialchars($siteConfig['site_toggle_logo']); ?>" alt="Logo Toggle" class="header-logo d-md-none">
                    <?php endif; ?>
                </div>
                
                <div class="header-item text-center d-none d-md-block">
                    </div>

                <div class="header-item text-end">
                    <div class="secure-badge">
                        <i class="fas fa-shield-alt"></i>
                        <span>Pagamento Seguro</span>
                    </div>
                </div>
            </div>
        </header>

        <div class="main-content app-content">
            <div class="container-fluid">
                <?php if (!$orderCreated): ?>
                <!-- Imagem do produto no topo - só na primeira fase -->
                <div class="product-header">
                    <div class="product-image-top">
                        <?php if ($product['image_url']): ?>
                            <img src="<?= htmlspecialchars($product['image_url']) ?>" alt="<?= htmlspecialchars($product['name']) ?>">
                        <?php else: ?>
                            <div class="product-placeholder">
                                <i class="fas fa-image"></i>
                            </div>
                        <?php endif; ?>
                    </div>
                    <div class="product-info-top">
                        <h1 class="product-title-top"><?= htmlspecialchars($product['name']) ?></h1>
                        <?php if ($product['description']): ?>
                            <p class="product-description-top"><?= htmlspecialchars($product['description']) ?></p>
                        <?php endif; ?>
                        <div class="product-price-top">R$ <?= formatMoney($product['price']) ?></div>
                    </div>
                </div>
                <?php endif; ?>

                <div class="main-container">
                    <div class="checkout-form">
                        <?php if ($error): ?>
                            <div class="alert alert-danger">
                                <i class="fas fa-exclamation-triangle me-2"></i>
                                <?= htmlspecialchars($error) ?>
                            </div>
                        <?php endif; ?>

                        <?php if (!$orderCreated): ?>
                            <form method="POST">
                                <div class="mb-4">
                                    <h2 class="section-title">
                                        <div class="section-icon">
                                            <i class="fas fa-user"></i>
                                        </div>
                                        Suas Informações
                                    </h2>
                                    
                                    <div class="form-group">
                                        <label for="customer_name" class="form-label">Nome Completo *</label>
                                        <input type="text" id="customer_name" name="customer_name" 
                                               class="form-control" placeholder="Digite seu nome completo" required>
                                    </div>
                                    
                                    <div class="form-group">
                                        <label for="customer_email" class="form-label">E-mail *</label>
                                        <input type="email" id="customer_email" name="customer_email" 
                                               class="form-control" placeholder="seu@email.com" required>
                                    </div>
                                    
                                    <div class="form-group">
                                        <label for="customer_phone" class="form-label">Telefone (opcional)</label>
                                        <input type="tel" id="customer_phone" name="customer_phone" 
                                               class="form-control" placeholder="(11) 99999-9999">
                                    </div>
                                </div>

                                <div class="mb-4">
                                    <h2 class="section-title">
                                        <div class="section-icon">
                                            <i class="fas fa-credit-card"></i>
                                        </div>
                                        Método de Pagamento
                                    </h2>
                                    
                                    <div class="payment-method">
                                        <div class="payment-header">
                                            <div class="payment-icon">
                                                <i class="fab fa-pix"></i>
                                            </div>
                                            <div>
                                                <h4 style="margin: 0;">PIX</h4>
                                                <p style="margin: 0; color: var(--secondary-text-color);">Pagamento instantâneo e seguro</p>
                                            </div>
                                        </div>
                                        <small style="color: var(--secondary-text-color);">
                                            <i class="fas fa-clock me-1"></i>
                                            Aprovação em até 2 minutos
                                        </small>
                                    </div>
                                </div>

                                <button type="submit" class="btn-checkout" id="payment-btn">
                                    <span class="btn-text">
                                        <i class="fab fa-pix me-2"></i>
                                        Pagar com PIX - R$ <?= formatMoney($product['price']) ?>
                                    </span>
                                    <span class="btn-spinner" style="display: none;">
                                        <div class="spinner"></div>
                                        Processando pagamento...
                                    </span>
                                </button>
                            </form>
                        <?php else: ?>
                            <div class="pix-payment">
                                <div class="success-animation">
                                    <div class="success-icon">
                                        <i class="fas fa-check"></i>
                                    </div>
                                    <h2>Pedido Criado!</h2>
                                    <p style="color: var(--secondary-text-color);">Escaneie o QR Code ou copie o código PIX</p>
                                </div>

                                <!-- Mini produto info -->
                                <div class="mini-product-info">
                                    <div class="mini-product-image">
                                        <?php if ($product['image_url']): ?>
                                            <img src="<?= htmlspecialchars($product['image_url']) ?>" alt="<?= htmlspecialchars($product['name']) ?>">
                                        <?php else: ?>
                                            <i class="fas fa-image"></i>
                                        <?php endif; ?>
                                    </div>
                                    <div class="mini-product-details">
                                        <h4><?= htmlspecialchars($product['name']) ?></h4>
                                        <span class="mini-product-price">R$ <?= formatMoney($product['price']) ?></span>
                                    </div>
                                </div>

                                <div class="timer" id="timer">
                                    <i class="fas fa-clock me-2"></i>
                                    <span id="countdown"></span>
                                </div>

                                <div class="pix-qr">
                                    <img src="https://api.qrserver.com/v1/create-qr-code/?size=200x200&data=<?= urlencode($pixCode) ?>" alt="QR Code PIX" style="width: 200px; height: 200px; border-radius: 8px;">
                                </div>

                                <div class="pix-code">
                                    <?= htmlspecialchars($pixCode) ?>
                                </div>

                                <button class="copy-btn" onclick="copyPixCode()">
                                    <i class="fas fa-copy me-1"></i>
                                    Copiar Código PIX
                                </button>

                                <div class="payment-instructions">
                                    <h5><i class="fas fa-mobile-alt me-2"></i>Como pagar:</h5>
                                    <div class="instruction-steps">
                                        <div class="step">
                                            <div class="step-number">1</div>
                                            <div class="step-text">Abra o app do seu banco</div>
                                        </div>
                                        <div class="step">
                                            <div class="step-number">2</div>
                                            <div class="step-text">Escolha a opção PIX</div>
                                        </div>
                                        <div class="step">
                                            <div class="step-number">3</div>
                                            <div class="step-text">Escaneie o QR Code ou cole o código</div>
                                        </div>
                                        <div class="step">
                                            <div class="step-number">4</div>
                                            <div class="step-text">Confirme o pagamento</div>
                                        </div>
                                    </div>
                                </div>

                                <div class="text-center mt-4">
                                    <div id="payment-status" class="alert alert-warning">
                                        <div class="status-icon">
                                            <div class="pulse-loader"></div>
                                        </div>
                                        <span>Aguardando pagamento...</span>
                                    </div>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>

                    <div class="product-summary">
                        <div style="background: var(--background-color); border-radius: 8px; padding: 1rem; margin-top: 1rem;">
                            <div style="display: flex; justify-content: space-between; font-weight: bold;">
                                <span>Total:</span>
                                <span>R$ <?= formatMoney($product['price']) ?></span>
                            </div>
                        </div>

                        <div class="seller-info">
                            <p class="label mb-0">Vendido por</p>
                            <p class="name mb-0"><?= htmlspecialchars(strtolower($product['seller_name'])) ?></p>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <footer class="footer">
            <div class="container-fluid">
                <p class="mb-0">Todos os direitos reservados. © <?= date('Y') ?> SilverPay.</p>
            </div>
        </footer>
    </div>
    
    <script src="assets/js/jquery-3.6.1.min.js"></script>
    <script src="assets/libs/@popperjs/core/umd/popper.min.js"></script>
    <script src="assets/libs/bootstrap/js/bootstrap.bundle.min.js"></script>
    <script>
        // Loader logic
        document.addEventListener('DOMContentLoaded', () => {
            const loader = document.getElementById('loader-wrapper');
            const content = document.getElementById('checkout-content');
            
            setTimeout(() => {
                loader.classList.add('hidden');
                content.classList.add('visible');
                document.body.style.overflow = 'auto';
            }, 800);
        });

        // Payment button spinner
        document.addEventListener('DOMContentLoaded', () => {
            const paymentForm = document.querySelector('form[method="POST"]');
            const paymentBtn = document.getElementById('payment-btn');
            
            if (paymentForm && paymentBtn) {
                paymentForm.addEventListener('submit', (e) => {
                    // Verificar se os campos obrigatórios estão preenchidos
                    const customerName = document.getElementById('customer_name').value.trim();
                    const customerEmail = document.getElementById('customer_email').value.trim();
                    
                    if (!customerName || !customerEmail) {
                        return; // Deixa a validação padrão do HTML funcionar
                    }
                    
                    // Ativar spinner
                    paymentBtn.disabled = true;
                    paymentBtn.querySelector('.btn-text').style.display = 'none';
                    paymentBtn.querySelector('.btn-spinner').style.display = 'flex';
                });
            }
        });

        function copyPixCode() {
            const pixCode = document.querySelector('.pix-code').textContent;
            navigator.clipboard.writeText(pixCode).then(() => {
                const btn = document.querySelector('.copy-btn');
                const originalText = btn.innerHTML;
                btn.innerHTML = '<i class="fas fa-check me-1"></i>Copiado!';
                btn.style.background = '#10b981';
                
                setTimeout(() => {
                    btn.innerHTML = originalText;
                    btn.style.background = '#64748b';
                }, 2000);
            });
        }

        <?php if ($orderCreated && $expiresAt): ?>
        const expirationTime = new Date("<?= htmlspecialchars($expiresAt) ?>").getTime();
        
        function updateCountdown() {
            const now = new Date().getTime();
            const distance = expirationTime - now;
            
            if (distance < 0) {
                document.getElementById('timer').innerHTML = 
                    '<i class="fas fa-exclamation-triangle me-2"></i>Tempo esgotado';
                document.getElementById('timer').style.background = '#ef4444';
                return;
            }

            const minutes = Math.floor((distance % (1000 * 60 * 60)) / (1000 * 60));
            const seconds = Math.floor((distance % (1000 * 60)) / 1000);
            
            document.getElementById('countdown').textContent = 
                `${minutes.toString().padStart(2, '0')}:${seconds.toString().padStart(2, '0')}`;
            
            setTimeout(updateCountdown, 1000);
        }
        
        updateCountdown();

        function checkPaymentStatus() {
            fetch('check_payment_status.php?transaction_id=<?= urlencode($transactionId) ?>')
                .then(response => response.json())
                .then(data => {
                    const statusDiv = document.getElementById('payment-status');
                    
                    if (data.status === 'paid') {
                        statusDiv.className = 'alert alert-success';
                        statusDiv.innerHTML = '<i class="fas fa-check-circle me-2"></i>Pagamento confirmado!';
                        
                        // Mostrar animação de confirmação em tela cheia
                        showPaymentConfirmation();
                        
                        return;
                    } else if (data.status === 'cancelled' || data.status === 'failed') {
                        statusDiv.className = 'alert alert-danger';
                        statusDiv.innerHTML = '<i class="fas fa-times-circle me-2"></i>Pagamento cancelado ou falhou.';
                        return;
                    }
                    
                    setTimeout(checkPaymentStatus, 3000);
                })
                .catch(error => {
                    console.error('Error checking payment status:', error);
                    setTimeout(checkPaymentStatus, 5000);
                });
        }
        
        function showPaymentConfirmation() {
            // Criar overlay de confirmação
            const overlay = document.createElement('div');
            overlay.className = 'payment-confirmed-overlay';
            
            overlay.innerHTML = `
                <div class="confirmation-content">
                    <div class="confirmation-icon">
                        <i class="fas fa-check"></i>
                    </div>
                    <h2 class="confirmation-title">Pagamento Confirmado!</h2>
                    <p class="confirmation-message">Sua compra foi realizada com sucesso!</p>
                    <div class="countdown-timer">
                        Redirecionando em <span id="countdown-seconds">5</span> segundos...
                    </div>
                </div>
            `;
            
            document.body.appendChild(overlay);
            
            // Contador regressivo
            let seconds = 5;
            const countdownElement = document.getElementById('countdown-seconds');
            
            const countdown = setInterval(() => {
                seconds--;
                countdownElement.textContent = seconds;
                
                if (seconds <= 0) {
                    clearInterval(countdown);
                    window.location.href = 'payment_success.php?transaction_id=<?= urlencode($transactionId) ?>';
                }
            }, 1000);
        }
        
        checkPaymentStatus();
        <?php endif; ?>
        
        // Script de Segurança para monitorar F12
        (function() {
            const sendSecurityLog = (reason) => {
                console.warn(`[AVISO DE SEGURANÇA] Ferramentas de desenvolvedor abertas. Motivo: ${reason}`);
                // Aqui você pode adicionar a lógica para enviar os dados para o seu servidor.
                // Exemplo:
                // fetch('/log_security_event.php', {
                //     method: 'POST',
                //     headers: { 'Content-Type': 'application/json' },
                //     body: JSON.stringify({ event: 'devtools_open', reason: reason, user_agent: navigator.userAgent })
                // });
            };

            const checkDevTools = () => {
                // Monitora a abertura via dimensão da janela
                const devTools = /./;
                devTools.toString = function() {
                    this.opened = true;
                    return '';
                };
                console.log('%c', devTools);
                if (devTools.opened) {
                    sendSecurityLog('Inspecionar via console');
                    devTools.opened = false;
                }
            };
            
            // Monitora a tecla F12
            window.addEventListener('keydown', (e) => {
                if (e.key === 'F12') {
                    sendSecurityLog('Atalho F12');
                }
            });

            // Monitora a combinação de teclas Ctrl+Shift+I (Windows/Linux) e Cmd+Opt+I (Mac)
            window.addEventListener('keydown', (e) => {
                if (e.key === 'I' && (e.ctrlKey || e.metaKey) && e.shiftKey) {
                    sendSecurityLog('Atalho Ctrl/Cmd+Shift+I');
                }
            });

            // Monitora a combinação de teclas Ctrl+Shift+J (Windows/Linux)
            window.addEventListener('keydown', (e) => {
                if (e.key === 'J' && (e.ctrlKey || e.metaKey) && e.shiftKey) {
                    sendSecurityLog('Atalho Ctrl/Cmd+Shift+J');
                }
            });

            // Monitora a abertura via menu de contexto (botão direito do mouse)
            window.addEventListener('contextmenu', (e) => {
                const isDevToolsOpen = e.clientX === 0 && e.clientY === 0;
                if (isDevToolsOpen) {
                    sendSecurityLog('Menu de contexto');
                }
            });

            // Verifica periodicamente se as ferramentas estão abertas
            setInterval(checkDevTools, 1000);
            checkDevTools(); // Chama a função na inicialização
        })();
    </script>
</body>
</html>