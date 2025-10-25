<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

try {
    session_start();

    if (!isset($_SESSION['user_id'])) {
        throw new Exception('Usuário não logado');
    }

    // Carrega .env
    $envPath = __DIR__ . '/../../.env';
    if (file_exists($envPath)) {
        $lines = file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        foreach ($lines as $line) {
            if (strpos(trim($line), '#') === 0) continue;
            if (strpos($line, '=') !== false) {
                list($key, $value) = explode('=', $line, 2);
                $_ENV[$key] = trim($value);
            }
        }
    }

    // Função simples para gerar secret
    function generateSecret($length = 16) {
        $chars = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
        $secret = '';
        for ($i = 0; $i < $length; $i++) {
            $secret .= $chars[random_int(0, strlen($chars) - 1)];
        }
        return $secret;
    }

    // Função para gerar URL do QR Code do Google Authenticator
    function getQRCodeGoogleUrl($name, $account, $secret) {
        return 'otpauth://totp/' . urlencode($name . ':' . $account) . '?secret=' . $secret . '&issuer=' . urlencode($name);
    }

    // Conexão com banco
    $dbHost = $_ENV['DB_HOST'] ?? 'localhost';
    $dbnome = $_ENV['DB_NAME'] ?? '';
    $dbUser = $_ENV['DB_USER'] ?? '';
    $dbPass = $_ENV['DB_PASS'] ?? '';
    
    $dsn = "mysql:host=$dbHost;dbname=$dbnome;charset=utf8";
    $pdo = new PDO($dsn, $dbUser, $dbPass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    $user_id = $_SESSION['user_id'];
    
    // Busca dados do usuário
    $stmt = $pdo->prepare("SELECT email, two_factor_secret FROM users WHERE id = ?");
    $stmt->execute([$user_id]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$user) {
        throw new Exception('Usuário não encontrado no banco');
    }
    
    // Gera nova secret se não existir
    if (empty($user['two_factor_secret'])) {
        $secret = generateSecret();
        
        // Salva a secret no banco
        $stmt = $pdo->prepare("UPDATE users SET two_factor_secret = ? WHERE id = ?");
        $stmt->execute([$secret, $user_id]);
    } else {
        $secret = $user['two_factor_secret'];
    }
    
    // Nome do site para o QR Code
    $siteName = "Gateway PIX";
    
    // Gera URL do Google Authenticator
    $otpUrl = getQRCodeGoogleUrl($siteName, $user['email'], $secret);
    
    // Gera QR Code usando API externa
    $qrCodeUrl = "https://api.qrserver.com/v1/create-qr-code/?size=200x200&data=" . urlencode($otpUrl);

} catch (Exception $e) {
    echo '<div class="modal-header">';
    echo '<h6 class="modal-title">Erro</h6>';
    echo '<button type="button" class="btn-close" data-bs-dismiss="modal"></button>';
    echo '</div>';
    echo '<div class="modal-body">';
    echo '<div class="alert alert-danger">Erro: ' . htmlspecialchars($e->getMessage()) . '</div>';
    echo '</div>';
    exit;
}
?>

<div class="modal-header">
    <h6 class="modal-title">
        <i class="bi bi-shield-lock me-2"></i>
        Ativar Autenticação 2FA
    </h6>
    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
</div>

<div class="modal-body">
    <div class="row">
        <div class="col-md-6">
            <div class="text-center mb-4">
                <h6 class="mb-3">1. Escaneie o QR Code</h6>
                <div class="p-3 border rounded bg-light">
                    <img src="<?php echo $qrCodeUrl; ?>" alt="QR Code 2FA" class="img-fluid" style="max-width: 180px;">
                </div>
                <small class="text-muted mt-2 d-block">Use qualquer app autenticador</small>
            </div>
        </div>
        <div class="col-md-6">
            <div class="mb-4">
                <h6 class="mb-3">2. Como configurar:</h6>
                <div class="small">
                    <div class="mb-2">
                        <strong>Instale um app:</strong>
                        <ul class="mt-1 mb-0">
                            <li>Google Authenticator</li>
                            <li>Microsoft Authenticator</li>
                            <li>Authy</li>
                        </ul>
                    </div>
                    <div class="mb-2">
                        <strong>Passos:</strong>
                        <ol class="mt-1 mb-0">
                            <li>Abra o app no celular</li>
                            <li>Toque em "Adicionar conta" ou "+"</li>
                            <li>Escaneie o QR Code ao lado</li>
                            <li>Digite o código de 6 dígitos abaixo</li>
                        </ol>
                    </div>
                </div>
            </div>
            
            <div class="alert alert-info small">
                <strong>Chave Manual (backup):</strong><br>
                <code class="user-select-all"><?php echo $secret; ?></code><br>
                <small>Guarde em local seguro</small>
            </div>
        </div>
    </div>
    
    <hr>
    
    <form id="formVerify2FA" action="libs/includes/verify_2fa.php" method="POST">
        <div class="mb-3">
            <label for="code" class="form-label">
                <strong>3. Digite o código do app:</strong>
            </label>
            <div class="row">
                <div class="col-md-8">
                    <input type="text" 
                           class="form-control form-control-lg text-center" 
                           id="code" 
                           name="code" 
                           placeholder="000000" 
                           maxlength="6" 
                           pattern="\d{6}" 
                           required
                           autocomplete="off"
                           style="font-size: 1.5rem; letter-spacing: 0.3rem;">
                    <small class="text-muted">O código muda a cada 30 segundos</small>
                </div>
                <div class="col-md-4 d-flex align-items-start">
                    <button type="submit" class="btn btn-success w-100 btn-lg">
                        <i class="bi bi-check-circle me-1"></i>
                        Verificar
                    </button>
                </div>
            </div>
        </div>
    </form>
    
    <div class="alert alert-warning small mt-3">
        <i class="bi bi-exclamation-triangle me-1"></i>
        <strong>Importante:</strong> Após ativar o 2FA, você precisará do código do app para fazer login.
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const codeInput = document.getElementById('code');
    
    if (codeInput) {
        // Permite apenas números
        codeInput.addEventListener('input', function(e) {
            let value = this.value.replace(/\D/g, '');
            this.value = value.slice(0, 6);
        });
        
        // Auto-foca no campo
        setTimeout(() => codeInput.focus(), 100);
        
        // Evento keyup para melhor responsividade
        codeInput.addEventListener('keyup', function(e) {
            if (e.key === 'Enter' && this.value.length === 6) {
                document.getElementById('formVerify2FA').submit();
            }
        });
    }
});
</script>