<?php
// Não usamos a sessão em um webhook
// session_start();

/**
 * Função para registrar logs em um arquivo
 */
function logToFile($message) {
    $logFile = __DIR__ . '/webhook_debug.log';
    $timestamp = date('Y-m-d H:i:s');
    file_put_contents($logFile, "[$timestamp] $message" . PHP_EOL, FILE_APPEND);
}

/**
 * Função para carregar as variáveis do arquivo .env
 */
function loadEnv($file) {
    logToFile("Iniciando carregamento do arquivo .env");
    if (!file_exists($file)) {
        logToFile("ERRO: Arquivo .env não encontrado em: " . $file);
        http_response_code(500);
        die("Erro: Arquivo .env não encontrado!");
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
    logToFile("Arquivo .env carregado com sucesso.");
}

/**
 * Função para conectar ao banco de dados
 */
function connectDb() {
    $dbHost = getenv('DB_HOST');
    $dbName = getenv('DB_NAME');
    $dbUser = getenv('DB_USER');
    $dbPass = getenv('DB_PASS');

    try {
        logToFile("Tentando conectar ao banco de dados...");
        $pdo = new PDO("mysql:host=$dbHost;dbname=$dbName", $dbUser, $dbPass);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        logToFile("Conexão com o banco de dados estabelecida.");
        return $pdo;
    } catch (PDOException $e) {
        logToFile("ERRO: Falha na conexão com o banco de dados: " . $e->getMessage());
        http_response_code(500);
        die("Erro ao conectar ao banco de dados.");
    }
}

/**
 * Função para buscar dados do usuário no banco
 */
function getUserData($pdo, $userId) {
    try {
        $stmt = $pdo->prepare("SELECT email, username FROM users WHERE id = :user_id LIMIT 1");
        $stmt->bindParam(':user_id', $userId);
        $stmt->execute();
        return $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        logToFile("ERRO: Falha ao buscar dados do usuário ID $userId: " . $e->getMessage());
        return null;
    }
}

/**
 * Função para buscar taxas globais do sistema
 */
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

/**
 * Função CORRIGIDA para calcular taxas do produto
 */
function calculateCheckoutTaxes($amount, $userTaxes, $globalTaxes) {
    // Determinar qual taxa percentual usar (prioridade: custom > global)
    $taxPercentage = (!is_null($userTaxes['tax_cashin_custom']) && $userTaxes['tax_cashin_custom'] > 0) 
        ? $userTaxes['tax_cashin_custom'] 
        : $globalTaxes['tax_cashin'];

    // Determinar qual taxa fixa usar (prioridade: custom > global)
    $fixedTax = (!is_null($userTaxes['tax_fixa_custom']) && $userTaxes['tax_fixa_custom'] > 0)
        ? $userTaxes['tax_fixa_custom']
        : $globalTaxes['tax_fixa_global'];

    // Calcular taxa percentual
    $percentageTaxAmount = $amount * ($taxPercentage / 100);
    
    // LÓGICA CORRIGIDA: Taxa fixa só se aplica se for MAIOR que a taxa percentual
    $totalTaxAmount = max($percentageTaxAmount, $fixedTax);
    
    $netAmount = $amount - $totalTaxAmount;

    logToFile("CÁLCULO DE TAXAS: Valor=$amount, TaxPerc=$taxPercentage%, TaxFixa=$fixedTax, TaxPercAmount=$percentageTaxAmount, TaxTotal=$totalTaxAmount, Líquido=$netAmount");

    return [
        'tax_percentage' => $taxPercentage,
        'tax_fixed' => $fixedTax,
        'tax_percentage_amount' => $percentageTaxAmount,
        'tax_total_amount' => $totalTaxAmount,
        'net_amount' => max(0, $netAmount), // Garante que não fique negativo
        'original_amount' => $amount
    ];
}

/**
 * Função para enviar email de notificação de transação aprovada
 */
function sendTransactionEmail($userEmail, $transactionType, $totalAmount, $netAmount, $tax, $pixKey = null) {
    $mailFromName = getenv('MAIL_FROM_NAME') ?: 'Silver Pay';
    $mailFromEmail = getenv('MAIL_FROM_EMAIL') ?: 'noreply@silverpay.io';
    
    // Definir título e mensagem baseado no tipo
    if ($transactionType === 'DEPOSIT') {
        $title = 'Depósito Aprovado ✅';
        $mainMessage = 'Seu depósito foi processado com sucesso!';
        $icon = '💰';
        $colorClass = 'deposit';
        $actionText = 'DEPÓSITO APROVADO';
        $finalMessage = 'O valor líquido já está disponível em sua conta!';
    } else {
        $title = 'Saque Aprovado ✅'; 
        $mainMessage = 'Seu saque foi processado com sucesso!';
        $icon = '🏦';
        $colorClass = 'withdraw';
        $actionText = 'SAQUE APROVADO';
        $finalMessage = 'O valor foi transferido para sua chave PIX!';
    }
    
    // Formatação dos valores
    $formattedTotalAmount = 'R$ ' . number_format($totalAmount, 2, ',', '.');
    $formattedNetAmount = 'R$ ' . number_format($netAmount, 2, ',', '.');
    $formattedTax = 'R$ ' . number_format($tax, 2, ',', '.');
    
    $pixKeyDisplay = $pixKey ? "<div style='margin-top: 15px; font-size: 14px; color: #8888AA;'><strong>Chave PIX:</strong> " . htmlspecialchars($pixKey) . "</div>" : "";
    
    $emailHtml = '<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>' . $title . ' - Silver Pay</title>
    <style>
        body{font-family:"Poppins",sans-serif;background:linear-gradient(135deg,#0A0A1E 0%,#1A1A30 100%);color:#E0E0E0;margin:0;padding:20px}
        .container{max-width:600px;margin:0 auto;background:#1A1A30;border-radius:16px;border:1px solid #444466;overflow:hidden}
        .header{background:linear-gradient(90deg,#4D7CFF,#00F0A0);padding:30px;text-align:center;color:#0A0A1E}
        .logo{font-family:"Orbitron",sans-serif;font-size:28px;font-weight:700;margin-bottom:10px}
        .subtitle{font-size:14px;opacity:0.8}
        .content{padding:40px 30px;text-align:center}
        .icon{font-size:48px;margin-bottom:20px}
        .status{font-size:24px;color:#00F0A0;margin-bottom:15px;font-weight:700;text-transform:uppercase;letter-spacing:1px}
        .amount{font-size:36px;color:#4D7CFF;font-weight:700;margin:20px 0;text-shadow:0 0 10px rgba(77,124,255,0.3)}
        .amount-breakdown{background:rgba(0,240,160,0.1);border:1px solid #00F0A0;border-radius:12px;padding:20px;margin:20px 0;text-align:left}
        .amount-row{display:flex;justify-content:space-between;align-items:center;margin-bottom:12px;font-size:16px}
        .amount-row:last-child{margin-bottom:0;padding-top:12px;border-top:1px solid rgba(0,240,160,0.3);font-weight:700;font-size:18px}
        .amount-label{color:#E0E0E0;font-weight:500}
        .amount-value{color:#E0E0E0;font-weight:600}
        .amount-highlight{color:#00F0A0;font-weight:700}
        .message{font-size:16px;margin-bottom:20px;line-height:1.6;color:#E0E0E0}
        .transaction-info{background:rgba(77,124,255,0.1);border:1px solid #4D7CFF;border-radius:12px;padding:25px;margin:30px 0}
        .info-row{display:flex;justify-content:space-between;align-items:center;margin-bottom:15px;font-size:16px}
        .info-row:last-child{margin-bottom:0}
        .info-label{color:#8888AA;font-weight:500}
        .info-value{color:#E0E0E0;font-weight:600}
        .success-badge{display:inline-block;background:linear-gradient(90deg,#00F0A0,#4D7CFF);color:#0A0A1E;padding:8px 16px;border-radius:20px;font-size:12px;font-weight:600;text-transform:uppercase;letter-spacing:0.5px;margin:20px 0}
        .footer{background:#0A0A1E;padding:30px;text-align:center;border-top:1px solid #444466;font-size:14px;color:#8888AA}
        .link{color:#00F0A0!important;text-decoration:none}
        @media (max-width:600px){
            body{padding:10px}
            .content{padding:20px}
            .amount{font-size:28px}
            .info-row,.amount-row{flex-direction:column;align-items:flex-start;gap:5px}
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <div class="logo">Silver Pay</div>
            <div class="subtitle">Gateway de Pagamentos PIX</div>
        </div>
        <div class="content">
            <div class="icon">' . $icon . '</div>
            <div class="status">' . $actionText . '</div>
            <div class="amount">' . $formattedTotalAmount . '</div>
            <div class="success-badge">✅ Processado com Sucesso</div>
            <div class="message">' . $mainMessage . '</div>
            
            <!-- Detalhamento dos valores -->
            <div class="amount-breakdown">
                <div class="amount-row">
                    <span class="amount-label">Valor da transação:</span>
                    <span class="amount-value">' . $formattedTotalAmount . '</span>
                </div>
                <div class="amount-row">
                    <span class="amount-label">Taxa cobrada:</span>
                    <span class="amount-value">- ' . $formattedTax . '</span>
                </div>
                <div class="amount-row">
                    <span class="amount-label">Valor líquido:</span>
                    <span class="amount-highlight">' . $formattedNetAmount . '</span>
                </div>
            </div>
            
            <div class="transaction-info">
                <div class="info-row">
                    <span class="info-label">Tipo:</span>
                    <span class="info-value">' . ($transactionType === 'DEPOSIT' ? 'Depósito PIX' : 'Saque PIX') . '</span>
                </div>
                <div class="info-row">
                    <span class="info-label">Valor Total:</span>
                    <span class="info-value">' . $formattedTotalAmount . '</span>
                </div>
                <div class="info-row">
                    <span class="info-label">Valor Líquido:</span>
                    <span class="info-value" style="color:#00F0A0">' . $formattedNetAmount . '</span>
                </div>
                <div class="info-row">
                    <span class="info-label">Data:</span>
                    <span class="info-value">' . date('d/m/Y H:i:s') . '</span>
                </div>
                <div class="info-row">
                    <span class="info-label">Status:</span>
                    <span class="info-value" style="color:#00F0A0">Aprovado</span>
                </div>
                ' . $pixKeyDisplay . '
            </div>
            
            <div class="message" style="margin-top:30px; font-size:14px;">
                ' . $finalMessage . '
            </div>
        </div>
        <div class="footer">
            <strong>Silver Pay</strong> - Facilitando seus pagamentos com segurança<br>
            Visite: <a href="https://silverpay.io" class="link">silverpay.io</a><br>
            © ' . date('Y') . ' Silver Pay. Todos os direitos reservados.
        </div>
    </div>
</body>
</html>';

    $subject = $title . ' - ' . $formattedTotalAmount . ' - Silver Pay';
    $headers = "MIME-Version: 1.0\r\nContent-type:text/html;charset=UTF-8\r\nFrom: {$mailFromName} <{$mailFromEmail}>\r\nReply-To: {$mailFromEmail}";

    try {
        $mailSent = mail($userEmail, $subject, $emailHtml, $headers);
        if ($mailSent) {
            logToFile("Email de " . strtolower($transactionType) . " enviado com sucesso para: " . $userEmail);
            logToFile("Detalhes: Total: $formattedTotalAmount, Líquido: $formattedNetAmount, Taxa: $formattedTax");
        } else {
            logToFile("ERRO: Falha ao enviar email de " . strtolower($transactionType) . " para: " . $userEmail);
        }
    } catch (Exception $e) {
        logToFile("ERRO: Exceção ao enviar email: " . $e->getMessage());
    }
}

/**
 * NOVA: Função para enviar email de confirmação para o comprador
 */
function sendCustomerConfirmationEmail($customerEmail, $customerName, $productName, $amount, $digitalDownloadLink = null) {
    $mailFromName = getenv('MAIL_FROM_NAME') ?: 'Silver Pay';
    $mailFromEmail = getenv('MAIL_FROM_EMAIL') ?: 'noreply@silverpay.io';
    
    $formattedAmount = 'R$ ' . number_format($amount, 2, ',', '.');
    
    // Seção de download se for produto digital
    $downloadSection = '';
    if ($digitalDownloadLink) {
        $downloadSection = '
            <div class="download-section">
                <h3 style="color:#10b981;margin-bottom:15px;">📥 Download do Produto</h3>
                <p style="margin-bottom:15px;">Seu produto digital está disponível para download:</p>
                <a href="' . htmlspecialchars($digitalDownloadLink) . '" 
                   style="display:inline-block;background:#10b981;color:white;padding:12px 24px;text-decoration:none;border-radius:8px;font-weight:600;">
                   📥 Baixar Agora
                </a>
                <p style="font-size:0.9rem;color:#6b7280;margin-top:10px;">
                    Este link estará disponível por tempo limitado. Faça o download em breve.
                </p>
            </div>';
    }
    
    $emailHtml = '<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <title>Compra Confirmada - Silver Pay</title>
    <style>
        body{font-family:"Inter",sans-serif;background:#f8f9fa;margin:0;padding:20px;line-height:1.6}
        .container{max-width:600px;margin:0 auto;background:#fff;border-radius:12px;overflow:hidden;box-shadow:0 4px 12px rgba(0,0,0,0.1)}
        .header{background:linear-gradient(135deg,#10b981,#059669);padding:30px;text-align:center;color:white}
        .header h1{margin:0;font-size:24px;font-weight:700}
        .header p{margin:5px 0 0;font-size:16px;opacity:0.9}
        .content{padding:30px}
        .success-badge{background:#d1fae5;color:#065f46;padding:12px 20px;border-radius:8px;text-align:center;margin-bottom:25px;font-weight:600}
        .amount{font-size:32px;color:#10b981;font-weight:700;text-align:center;margin:20px 0}
        .product-info{background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;padding:20px;margin:20px 0}
        .info-row{display:flex;justify-content:space-between;margin-bottom:12px;padding-bottom:8px;border-bottom:1px solid #e2e8f0}
        .info-row:last-child{margin-bottom:0;border-bottom:none;font-weight:700;color:#10b981}
        .label{color:#64748b;font-weight:500}
        .value{color:#1e293b;font-weight:600}
        .download-section{background:linear-gradient(135deg,#d1fae5,#a7f3d0);border:1px solid #10b981;border-radius:12px;padding:25px;margin:25px 0;text-align:center}
        .download-section h3{margin:0 0 15px;color:#065f46}
        .footer{background:#f8fafc;padding:20px;text-align:center;font-size:14px;color:#64748b;border-top:1px solid #e2e8f0}
        .link{color:#10b981;text-decoration:none}
        @media (max-width:600px){
            .content{padding:20px}
            .amount{font-size:24px}
            .info-row{flex-direction:column;gap:5px}
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>🎉 Compra Confirmada!</h1>
            <p>Seu pagamento foi processado com sucesso</p>
        </div>
        <div class="content">
            <div class="success-badge">
                ✅ Pagamento aprovado via PIX
            </div>
            
            <div class="amount">' . $formattedAmount . '</div>
            
            <div class="product-info">
                <div class="info-row">
                    <span class="label">Produto:</span>
                    <span class="value">' . htmlspecialchars($productName) . '</span>
                </div>
                <div class="info-row">
                    <span class="label">Cliente:</span>
                    <span class="value">' . htmlspecialchars($customerName) . '</span>
                </div>
                <div class="info-row">
                    <span class="label">Valor Pago:</span>
                    <span class="value">' . $formattedAmount . '</span>
                </div>
                <div class="info-row">
                    <span class="label">Data:</span>
                    <span class="value">' . date('d/m/Y H:i:s') . '</span>
                </div>
                <div class="info-row">
                    <span class="label">Status:</span>
                    <span class="value">Pago</span>
                </div>
            </div>
            
            ' . $downloadSection . '
            
            <p style="text-align:center;color:#64748b;margin-top:30px;">
                Obrigado por sua compra! Em caso de dúvidas, entre em contato conosco.
            </p>
        </div>
        <div class="footer">
            <strong>Silver Pay</strong> - Gateway de Pagamentos<br>
            <a href="https://silverpay.io" class="link">silverpay.io</a><br>
            © ' . date('Y') . ' Silver Pay. Todos os direitos reservados.
        </div>
    </div>
</body>
</html>';

    $subject = "Compra Confirmada - " . $productName . " - " . $formattedAmount;
    $headers = "MIME-Version: 1.0\r\nContent-type:text/html;charset=UTF-8\r\nFrom: {$mailFromName} <{$mailFromEmail}>";

    try {
        $mailSent = mail($customerEmail, $subject, $emailHtml, $headers);
        if ($mailSent) {
            logToFile("Email de confirmação enviado para comprador: " . $customerEmail);
        } else {
            logToFile("ERRO: Falha ao enviar email para comprador: " . $customerEmail);
        }
    } catch (Exception $e) {
        logToFile("ERRO: Exceção ao enviar email para comprador: " . $e->getMessage());
    }
}

/**
 * Função para enviar notificação Pushcut
 */
function sendPushcutNotification($netAmount, $isWithdrawal = false) {
    $pushcutUrl = getenv('PUSHCUT_URL');
    if (!$pushcutUrl) {
        logToFile("Aviso: URL do Pushcut não está configurada. Notificação não será enviada.");
        return;
    }
    
    $title = $isWithdrawal ? "Saque aprovado - SILVERPAY Intermediadora 🧡" : "Venda aprovada - SILVERPAY Intermediadora 🧡";
    $text = $isWithdrawal ? "Saque efetuado no valor de R$ " . number_format($netAmount, 2, ',', '.') : "Venda efetuada no valor de R$ " . number_format($netAmount, 2, ',', '.');
    
    $pushcutData = [
        "text" => $text,
        "title" => $title
    ];
    
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $pushcutUrl);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($pushcutData));
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Content-Type: application/json',
        'User-Agent: insomnia/10.2.0'
    ]);
    curl_exec($ch); 
    curl_close($ch);
    logToFile("Notificação Pushcut enviada para a URL: " . $pushcutUrl);
}

/**
 * Função para enviar o webhook para o cliente.
 */
function sendClientWebhook($clientUrl, $payload) {
    logToFile("Iniciando envio do webhook para o cliente em: " . $clientUrl);
    $ch = curl_init();
    curl_setopt_array($ch, [
        CURLOPT_URL => $clientUrl,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($payload),
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json'
        ],
        CURLOPT_TIMEOUT => 30,
        CURLOPT_CONNECTTIMEOUT => 10
    ]);
    $response = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    
    if ($http_code >= 200 && $http_code < 300) {
        logToFile("Webhook enviado com sucesso para cliente. HTTP: $http_code - Response: " . $response);
    } else {
        logToFile("ERRO: Falha ao enviar webhook para cliente. HTTP: $http_code - Response: " . $response);
    }
}

/**
 * FUNÇÃO CORRIGIDA: Processar pagamentos de checkout
 */
function processCheckoutPayment($pdo, $transactionId, $mapped_status, $external_id) {
    logToFile("Verificando se é um pagamento de checkout. Transaction ID: $transactionId, External ID: $external_id");
    
    try {
        // Procurar por pedido de checkout usando api_transaction_id ou external_id
        $stmt = $pdo->prepare("
            SELECT o.id, o.seller_user_id, o.amount, o.tax_amount, o.net_amount, 
                   o.customer_name, o.customer_email, o.status,
                   p.name as product_name, p.digital_download_link,
                   u.tax_cashin_custom, u.tax_fixa_custom
            FROM orders o
            JOIN products p ON o.product_id = p.id
            JOIN users u ON o.seller_user_id = u.id
            WHERE (o.api_transaction_id = ? OR o.transaction_id = ?) AND o.status = 'pending'
            LIMIT 1
        ");
        $stmt->execute([$transactionId, $external_id]);
        $checkoutOrder = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$checkoutOrder) {
            logToFile("Nenhum pedido de checkout encontrado para Transaction ID: $transactionId / External ID: $external_id");
            return false;
        }
        
        logToFile("Pedido de checkout encontrado: ID #{$checkoutOrder['id']}, Vendedor: {$checkoutOrder['seller_user_id']}, Valor: R$ {$checkoutOrder['amount']}");
        
        if ($mapped_status === 'PAID') {
            // Buscar taxas globais para recalcular
            $globalTaxes = getGlobalTaxes($pdo);
            
            // Preparar dados de taxas do usuário
            $userTaxes = [
                'tax_cashin_custom' => $checkoutOrder['tax_cashin_custom'],
                'tax_fixa_custom' => $checkoutOrder['tax_fixa_custom']
            ];
            
            // RECALCULAR taxas com lógica corrigida
            $taxCalculation = calculateCheckoutTaxes($checkoutOrder['amount'], $userTaxes, $globalTaxes);
            
            // Atualizar pedido com valores corretos
            $stmt = $pdo->prepare("
                UPDATE orders 
                SET status = 'paid', 
                    paid_at = NOW(),
                    tax_amount = ?,
                    net_amount = ?
                WHERE id = ?
            ");
            $stmt->execute([
                $taxCalculation['tax_total_amount'],
                $taxCalculation['net_amount'], 
                $checkoutOrder['id']
            ]);
            
            logToFile("Pedido de checkout #{$checkoutOrder['id']} marcado como PAGO com valores corretos");
            logToFile("Valores atualizados: Taxa={$taxCalculation['tax_total_amount']}, Líquido={$taxCalculation['net_amount']}");
            
            // Adicionar valor líquido ao saldo do vendedor
            $stmt = $pdo->prepare("UPDATE users SET balance = balance + ? WHERE id = ?");
            $stmt->execute([$taxCalculation['net_amount'], $checkoutOrder['seller_user_id']]);
            
            logToFile("Saldo do vendedor (ID: {$checkoutOrder['seller_user_id']}) atualizado com R$ {$taxCalculation['net_amount']}");
            
            // Enviar notificação push de venda
            sendPushcutNotification($taxCalculation['net_amount'], false);
            
            // Enviar email para o COMPRADOR
            sendCustomerConfirmationEmail(
                $checkoutOrder['customer_email'], 
                $checkoutOrder['customer_name'], 
                $checkoutOrder['product_name'], 
                $checkoutOrder['amount'],
                $checkoutOrder['digital_download_link'] // Link de download se for produto digital
            );
            
            // Buscar email do vendedor para notificação
            $sellerData = getUserData($pdo, $checkoutOrder['seller_user_id']);
            if ($sellerData && $sellerData['email']) {
                logToFile("Dados do vendedor encontrados: " . print_r($sellerData, true));
                
                // Enviar email de venda confirmada para o vendedor
                $sellerEmailHtml = '<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <title>Nova Venda Confirmada - Silver Pay</title>
    <style>
        body{font-family:"Inter",sans-serif;background:#f8f9fa;margin:0;padding:20px;line-height:1.6}
        .container{max-width:600px;margin:0 auto;background:#fff;border-radius:12px;overflow:hidden;box-shadow:0 4px 12px rgba(0,0,0,0.1)}
        .header{background:linear-gradient(135deg,#6366f1,#4f46e5);padding:30px;text-align:center;color:white}
        .header h1{margin:0;font-size:24px;font-weight:700}
        .header p{margin:5px 0 0;font-size:16px;opacity:0.9}
        .content{padding:30px}
        .success-badge{background:#d1fae5;color:#065f46;padding:12px 20px;border-radius:8px;text-align:center;margin-bottom:25px;font-weight:600}
        .amount{font-size:32px;color:#6366f1;font-weight:700;text-align:center;margin:20px 0}
        .info-box{background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;padding:20px;margin:20px 0}
        .info-row{display:flex;justify-content:space-between;margin-bottom:12px;padding-bottom:8px;border-bottom:1px solid #e2e8f0}
        .info-row:last-child{margin-bottom:0;border-bottom:none;font-weight:700;color:#6366f1}
        .label{color:#64748b;font-weight:500}
        .value{color:#1e293b;font-weight:600}
        .footer{background:#f8fafc;padding:20px;text-align:center;font-size:14px;color:#64748b;border-top:1px solid #e2e8f0}
        .link{color:#6366f1;text-decoration:none}
        @media (max-width:600px){
            .content{padding:20px}
            .amount{font-size:24px}
            .info-row{flex-direction:column;gap:5px}
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>🎉 Nova Venda Confirmada!</h1>
            <p>Você recebeu um novo pagamento</p>
        </div>
        <div class="content">
            <div class="success-badge">
                💰 Pagamento aprovado via PIX
            </div>
            
            <div class="amount">R$ ' . number_format($taxCalculation['net_amount'], 2, ',', '.') . '</div>
            
            <div class="info-box">
                <div class="info-row">
                    <span class="label">Produto:</span>
                    <span class="value">' . htmlspecialchars($checkoutOrder['product_name']) . '</span>
                </div>
                <div class="info-row">
                    <span class="label">Cliente:</span>
                    <span class="value">' . htmlspecialchars($checkoutOrder['customer_name']) . '</span>
                </div>
                <div class="info-row">
                    <span class="label">E-mail do Cliente:</span>
                    <span class="value">' . htmlspecialchars($checkoutOrder['customer_email']) . '</span>
                </div>
                <div class="info-row">
                    <span class="label">Valor Total Pago:</span>
                    <span class="value">R$ ' . number_format($checkoutOrder['amount'], 2, ',', '.') . '</span>
                </div>
                <div class="info-row">
                    <span class="label">Taxa Descontada:</span>
                    <span class="value">- R$ ' . number_format($taxCalculation['tax_total_amount'], 2, ',', '.') . '</span>
                </div>
                <div class="info-row">
                    <span class="label">Você Recebeu:</span>
                    <span class="value">R$ ' . number_format($taxCalculation['net_amount'], 2, ',', '.') . '</span>
                </div>
            </div>
            
            <p style="text-align:center;color:#64748b;margin-top:30px;">
                ✅ O valor já foi creditado em sua conta SilverPay
            </p>
        </div>
        <div class="footer">
            <strong>Silver Pay</strong> - Gateway de Pagamentos<br>
            <a href="https://silverpay.io" class="link">silverpay.io</a><br>
            © ' . date('Y') . ' Silver Pay. Todos os direitos reservados.
        </div>
    </div>
</body>
</html>';
                
                $sellerSubject = "💰 Nova Venda Confirmada - R$ " . number_format($taxCalculation['net_amount'], 2, ',', '.') . " - Silver Pay";
                $sellerHeaders = "MIME-Version: 1.0\r\nContent-type:text/html;charset=UTF-8\r\nFrom: Silver Pay <noreply@silverpay.io>\r\nReply-To: noreply@silverpay.io";
                
                logToFile("Tentando enviar email para vendedor: " . $sellerData['email']);
                logToFile("Assunto: " . $sellerSubject);
                
                try {
                    $mailResult = mail($sellerData['email'], $sellerSubject, $sellerEmailHtml, $sellerHeaders);
                    if ($mailResult) {
                        logToFile("✅ SUCESSO: Email de nova venda enviado para vendedor: " . $sellerData['email']);
                    } else {
                        logToFile("❌ ERRO: Falha na função mail() para vendedor: " . $sellerData['email']);
                        logToFile("Último erro mail: " . error_get_last()['message'] ?? 'Nenhum erro específico');
                    }
                } catch (Exception $e) {
                    logToFile("❌ EXCEÇÃO ao enviar email para vendedor: " . $e->getMessage());
                }
            } else {
                logToFile("❌ ERRO: Dados do vendedor não encontrados ou email vazio. seller_user_id: " . $checkoutOrder['seller_user_id']);
                logToFile("Resultado getUserData: " . print_r($sellerData, true));
            }
            
            return true;
            
        } elseif ($mapped_status === 'FAILED' || $mapped_status === 'CANCELLED') {
            // Marcar pedido como cancelado/falhou
            $stmt = $pdo->prepare("UPDATE orders SET status = ? WHERE id = ?");
            $stmt->execute([strtolower($mapped_status), $checkoutOrder['id']]);
            
            logToFile("Pedido de checkout #{$checkoutOrder['id']} marcado como " . strtoupper($mapped_status));
            return true;
        }
        
    } catch (Exception $e) {
        logToFile("ERRO ao processar pagamento de checkout: " . $e->getMessage());
        return false;
    }
    
    return false;
}

/**
 * Função principal para processar o webhook
 */
function processWebhook() {
    loadEnv('../../.env');
    logToFile("Webhook acionado. Recebendo dados...");

    $body = file_get_contents("php://input");
    $data = json_decode($body, true);

    logToFile("Dados recebidos: " . print_r($data, true));

    if (!isset($data['requestBody'])) {
        logToFile("ERRO: Dados da transação não encontrados (requestBody ausente).");
        http_response_code(400);
        die("Dados da transação não encontrados no corpo da requisição.");
    }
    
    $transaction = $data['requestBody'];
    
    $external_id = $transaction['external_id'] ?? null;
    $transactionType = $transaction['transactionType'] ?? null;
    $transactionId = $transaction['transactionId'] ?? null;
    
    // Lógica para mapear o status, dependendo do tipo de transação
    $mapped_status = 'PENDING';
    if ($transactionType == 'PAYMENT') {
        $statusId = $transaction['statusCode']['statusId'] ?? null;
        if ($statusId == 1) {
            $mapped_status = 'PAID';
        } elseif ($statusId == 2) {
            $mapped_status = 'FAILED';
        }
    } elseif ($transactionType == 'RECEIVEPIX') {
        $status = $transaction['status'] ?? null;
        if ($status === 'PAID') {
            $mapped_status = 'PAID';
        } elseif ($status === 'FAILED') {
            $mapped_status = 'FAILED';
        }
    }

    if (!$external_id || !$transactionType) {
        logToFile("ERRO: Campos essenciais ausentes (external_id: $external_id, transactionType: $transactionType).");
        http_response_code(400);
        die("Campos essenciais ausentes.");
    }
    
    $pdo = connectDb();
    $pdo->beginTransaction();
    logToFile("Transação de banco de dados iniciada.");

    try {
        // PRIMEIRA VERIFICAÇÃO: Processar pagamento de checkout SE EXISTIR
        $isCheckoutPayment = processCheckoutPayment($pdo, $transactionId, $mapped_status, $external_id);
        
        if ($isCheckoutPayment) {
            logToFile("Pagamento de checkout processado com sucesso.");
            // NÃO fazer return aqui - continuar para verificar se também é uma transação normal
        }

        // SEGUNDA VERIFICAÇÃO: Processar transação normal (deposits/withdrawals)
        // ATUALIZADO: Incluir payment_processed_locally na consulta
        $stmt = $pdo->prepare("SELECT user_id, amount, tax, status, type, postback_url, payment_processed_locally FROM transactions WHERE external_id = :external_id LIMIT 1 FOR UPDATE");
        $stmt->bindParam(':external_id', $external_id);
        $stmt->execute();
        $transaction_data = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$transaction_data) {
            // Se foi só checkout, commit e finalizar
            if ($isCheckoutPayment) {
                logToFile("Apenas checkout processado. Commitando e finalizando.");
                $pdo->commit();
                http_response_code(200);
                echo "OK - Checkout payment processed";
                return;
            }
            
            // Se não foi nem checkout nem transação normal
            $pdo->rollBack();
            logToFile("AVISO: Nenhuma transação encontrada com external_id '$external_id'.");
            http_response_code(404);
            die("Transação não encontrada no banco de dados.");
        }
        
        logToFile("Transação normal encontrada: external_id='$external_id', tipo='{$transaction_data['type']}', status='{$transaction_data['status']}'");
        
        $current_status = $transaction_data['status'];
        $db_transaction_type = $transaction_data['type'];
        $payment_processed_locally = $transaction_data['payment_processed_locally'] ?? 0;

        // NOVA VERIFICAÇÃO DE SEGURANÇA - Proteção contra double processing
        if ($payment_processed_locally == 1 && $mapped_status == 'FAILED') {
            $pdo->rollBack();
            logToFile("SEGURANÇA: Transação '$external_id' já foi processada localmente (falha). Ignorando webhook de falha para evitar double processing.");
            http_response_code(200);
            die("Transação já processada localmente - ignorado por segurança.");
        }

        if ($payment_processed_locally == 1 && $mapped_status == 'PAID' && $current_status == 'PAID') {
            // Se foi checkout + transação já paga, commit e finalizar
            if ($isCheckoutPayment) {
                logToFile("Checkout processado + transação já paga localmente. Commitando.");
                $pdo->commit();
                http_response_code(200);
                echo "OK - Checkout processed, transaction already paid locally";
                return;
            }
            
            $pdo->rollBack();
            logToFile("SEGURANÇA: Transação '$external_id' já foi processada localmente (sucesso). Webhook confirmatório ignorado.");
            http_response_code(200);
            die("Transação já processada localmente - confirmação ignorada.");
        }

        // Verificações padrão existentes
        if ($current_status == 'PAID' || $current_status == 'FAILED') {
            // Se foi checkout + transação já processada, commit e finalizar
            if ($isCheckoutPayment) {
                logToFile("Checkout processado + transação já processada anteriormente. Commitando.");
                $pdo->commit();
                http_response_code(200);
                echo "OK - Checkout processed, transaction already processed";
                return;
            }
            
            $pdo->rollBack();
            logToFile("AVISO: Transação '$external_id' já foi processada. Status atual: '$current_status'.");
            http_response_code(200); 
            die("Transação já processada.");
        }

        if ($mapped_status == 'PENDING') {
            // Se foi checkout + pending normal, commit checkout e finalizar
            if ($isCheckoutPayment) {
                logToFile("Checkout processado + transação ainda PENDING. Commitando apenas checkout.");
                $pdo->commit();
                http_response_code(200);
                echo "OK - Checkout processed, transaction still pending";
                return;
            }
            
            $pdo->rollBack();
            logToFile("AVISO: Status da notificação é 'PENDING'. Nenhuma alteração no banco de dados.");
            http_response_code(200); 
            die("Status da notificação é PENDING. Nenhuma ação necessária.");
        }
        
        // Atualizar status da transação
        $stmtUpdateTransaction = $pdo->prepare("UPDATE transactions SET status = :status, confirmed_date = NOW() WHERE external_id = :external_id");
        $stmtUpdateTransaction->bindParam(':status', $mapped_status);
        $stmtUpdateTransaction->bindParam(':external_id', $external_id);
        $stmtUpdateTransaction->execute();
        logToFile("Status da transação '$external_id' atualizado para '$mapped_status'.");
        
        // Buscar dados do usuário para o email
        $userData = getUserData($pdo, $transaction_data['user_id']);
        
        // Lógica de saldo para DEPÓSITO (RECEIVEPIX)
        if ($db_transaction_type == 'DEPOSIT' && $mapped_status == 'PAID') {
            $totalAmount = $transaction_data['amount']; // Valor total da transação
            $tax = $transaction_data['tax']; // Taxa cobrada
            $netAmount = $totalAmount - $tax; // Valor líquido creditado
            
            $stmtBalance = $pdo->prepare("UPDATE users SET balance = balance + :netAmount WHERE id = :user_id");
            $stmtBalance->bindParam(':netAmount', $netAmount);
            $stmtBalance->bindParam(':user_id', $transaction_data['user_id']);
            $stmtBalance->execute();
            logToFile("Saldo do usuário '{$transaction_data['user_id']}' atualizado com R$ $netAmount. Tipo: DEPOSITO.");
            
            // CORREÇÃO: Só enviar notificação push se NÃO foi checkout
            if (!$isCheckoutPayment) {
                sendPushcutNotification($netAmount);
                logToFile("Notificação push enviada para depósito normal (não-checkout)");
            } else {
                logToFile("Push notification pulada - já enviada no processamento do checkout");
            }

            // CORREÇÃO: Só enviar email de depósito se NÃO foi checkout
            if (!$isCheckoutPayment && $userData && $userData['email']) {
                $pixKey = $transaction['debitParty']['account'] ?? $transaction['debitParty']['key'] ?? null;
                sendTransactionEmail($userData['email'], 'DEPOSIT', $totalAmount, $netAmount, $tax, $pixKey);
                logToFile("Email de depósito enviado para: " . $userData['email']);
            } elseif ($isCheckoutPayment) {
                logToFile("Email de depósito pulado - transação é um checkout, email de venda já enviado");
            }

            // Enviar webhook para o cliente (sempre enviar, independente de ser checkout ou não)
            try {
                $clientUrl = $transaction_data['postback_url'];
                
                if (!empty($clientUrl)) {
                    $webhookData = $data['requestBody'];
                    $clientPayload = [
                        'transactionType' => $webhookData['transactionType'],
                        'transactionId' => $webhookData['transactionId'],
                        'amount' => $webhookData['amount'],
                        'paymentType' => $webhookData['paymentType'] ?? 'PIX',
                        'status' => $mapped_status,
                        'external_id' => $webhookData['external_id'],
                        'dateApproval' => $webhookData['dateApproval'] ?? date('Y-m-d H:i:s'),
                        'creditParty' => $webhookData['creditParty'] ?? null,
                        'debitParty' => $webhookData['debitParty'] ?? null,
                    ];
                    
                    logToFile("Enviando webhook para cliente: " . $clientUrl);
                    logToFile("Payload para cliente: " . json_encode($clientPayload));
                    sendClientWebhook($clientUrl, $clientPayload);
                } else {
                    logToFile("AVISO: postback_url vazia para external_id: " . $external_id);
                }
            } catch (Exception $e) {
                logToFile("ERRO ao enviar webhook para cliente: " . $e->getMessage());
            }
        }

        // ATUALIZADA: Lógica de saldo para SAQUE (WITHDRAW) - Com valores detalhados no email
        if ($db_transaction_type == 'WITHDRAW' && $mapped_status == 'PAID') {
            $totalAmount = $transaction_data['amount']; // Valor total do saque
            $tax = $transaction_data['tax']; // Taxa cobrada
            $netAmount = $totalAmount - $tax; // Valor líquido que foi enviado (mesmo que no saque seja o valor total que sai da conta)
            
            // ATUALIZADA: Enviar email de saque aprovado com valores detalhados
            if ($userData && $userData['email']) {
                $pixKey = $transaction['creditParty']['account'] ?? $transaction['creditParty']['key'] ?? null;
                // Para saque, mostramos o valor total como o valor principal, pois foi isso que saiu da conta
                sendTransactionEmail($userData['email'], 'WITHDRAW', $totalAmount, $totalAmount, $tax, $pixKey);
            }
        }

        // ATUALIZADA: Lógica de saldo para SAQUE (WITHDRAW) em caso de falha - COM PROTEÇÃO
        if ($db_transaction_type == 'WITHDRAW' && $mapped_status == 'FAILED') {
            if ($payment_processed_locally == 0) {
                // Estorno normal via webhook (transação não foi processada localmente)
                $amountToRefund = $transaction_data['amount'] + $transaction_data['tax'];
                $stmtBalance = $pdo->prepare("UPDATE users SET balance = balance + :amountToRefund WHERE id = :user_id");
                $stmtBalance->bindParam(':amountToRefund', $amountToRefund);
                $stmtBalance->bindParam(':user_id', $transaction_data['user_id']);
                $stmtBalance->execute();
                logToFile("Saque '$external_id' falhou. Valor de R$ $amountToRefund estornado para o usuário '{$transaction_data['user_id']}' via webhook.");
                // sendPushcutNotification($amountToRefund, true);
            } else {
                // Proteção contra double processing
                logToFile("SEGURANÇA: Saque '$external_id' falhou, mas já foi estornado localmente no payments.php. Pulando estorno via webhook para evitar double processing.");
            }
        }
        
        $pdo->commit();
        logToFile("Transação de banco de dados 'committed' com sucesso.");
        
        // Log final do que foi processado
        if ($isCheckoutPayment && $transaction_data) {
            logToFile("SUCESSO: Checkout E transação normal processados para external_id: $external_id");
            echo "OK - Both checkout and transaction processed";
        } elseif ($isCheckoutPayment) {
            logToFile("SUCESSO: Apenas checkout processado para external_id: $external_id");
            echo "OK - Checkout payment processed";
        } else {
            logToFile("SUCESSO: Apenas transação normal processada para external_id: $external_id");
            echo "OK - Transaction processed";
        }
        
        http_response_code(200);

    } catch (Exception $e) {
        $pdo->rollBack();
        logToFile("ERRO FATAL: Exceção no webhook. Transação 'rolled back'. Mensagem: " . $e->getMessage());
        http_response_code(500);
        die("Erro interno: " . $e->getMessage());
    }
}

// Executar o processamento do webhook
processWebhook();
?>