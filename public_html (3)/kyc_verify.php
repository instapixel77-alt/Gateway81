<?php
date_default_timezone_set('America/Sao_Paulo');

// Carregar variáveis de ambiente
$envPath = __DIR__ . '/.env';
if (file_exists($envPath)) {
    $lines = file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        if (strpos(trim($line), '#') === 0) {
            continue;
        }
        if (strpos($line, '=') !== false) {
            list($key, $value) = explode('=', $line, 2);
            $_ENV[$key] = trim($value);
        }
    }
}

try {
    $dsn = 'mysql:host=' . $_ENV['DB_HOST'] . ';dbname=' . $_ENV['DB_NAME'] . ';charset=utf8';
    $pdo = new PDO($dsn, $_ENV['DB_USER'], $_ENV['DB_PASS'] ?? '');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec("SET time_zone = '-03:00'");
} catch (PDOException $e) {
    die("Erro de conexão com o banco de dados.");
}

// Verificar token
$token = $_GET['token'] ?? '';
if (empty($token)) {
    die("Token inválido.");
}

// Buscar verificação
$stmt = $pdo->prepare("SELECT * FROM kyc_verifications WHERE token = :token");
$stmt->execute([':token' => $token]);
$verification = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$verification) {
    die("Verificação não encontrada.");
}

// Verificar se está expirada
if (strtotime($verification['expires_at']) < time()) {
    $pdo->prepare("UPDATE kyc_verifications SET status = 'expired' WHERE token = :token")
        ->execute([':token' => $token]);
    $verification['status'] = 'expired';
}

// Determinar status da página
$pageStatus = 'upload';
if ($verification['status'] == 'expired') {
    $pageStatus = 'expired';
} elseif ($verification['status'] == 'completed') {
    $pageStatus = 'completed';
} elseif ($verification['status'] == 'approved') {
    $pageStatus = 'approved';
} elseif ($verification['status'] == 'rejected') {
    $pageStatus = 'rejected';
}

$documentTypeText = $verification['document_type'] == 'rg' ? 'RG' : 'Carteira de Motorista';
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Verificação KYC - <?php echo htmlspecialchars($verification['name']); ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Orbitron:wght@400;500;600;700;800&family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    
    <style>
/* Paleta de Cores - Tema NEON ADMIN (Sincronizada - V30) */
:root {
    /* --- FUNDO E BASE (Preto Absoluto) --- */
    --dark-bg: #000000; /* Preto Absoluto */
    --card-bg: #0A0A0A; /* Fundo de Cartão/Elemento */
    --border-color-neon: #151515; /* Borda quase preta */
    
    /* --- CORES NEON PRINCIPAIS (Rosa Dominante) --- */
    --primary-neon-green: #FF10F0; /* TROCADO: Rosa Choque / Magenta (Dominante) */
    --secondary-neon-blue: #00FFFF; /* Ciano/Azul Elétrico */
    --accent-purple: #FF10F0; /* Rosa Choque / Magenta */
    --danger-neon: #FF4D4D; /* Vermelho Neon */
    --warning-neon: #FFFF00; /* Amarelo Elétrico / Limão */
    --success-neon: #39FF14; /* Verde Elétrico (Cor de Sucesso padrão Admin) */

    /* --- TEXTO --- */
    --text-light: #F0F0F0; /* Branco Sujo */
    --text-muted: #555555; /* Cinza escuro */
    
    /* --- RGB para Efeitos de Sombra/Brilho (Glow) --- */
    --primary-rgb: 255, 16, 240; /* RGB para o Magenta/Roxo Neon (Rosa!) */
    --secondary-rgb: 0, 255, 255; /* RGB para o Azul/Ciano Elétrico */
    --body-bg-rgb: 0, 0, 0; /* RGB para Fundo Absoluto Preto */
    --dark-bg-rgb: 10, 10, 10; /* RGB para Fundo de Cartão/Elemento */
    --light-rgb: 240, 240, 240; /* RGB para o Branco Sujo (text-light) */

    /* --- COMPONENTES --- */
    --form-control-bg: #000000; /* Fundo para campos de formulário - Preto */
    --border-color: rgba(255, 255, 255, 0.05); /* Borda muito suave e escura */
}

        /* Fontes (Igual ao index.php) */
        body, p, span, label, button, .btn, .form-control, .modal-title, .alert {
            font-family: 'Poppins', sans-serif !important;
        }

        h1, h2, h3, h4, h5, h6, .verification-title {
            font-family: 'Orbitron', sans-serif !important;
        }

        /* Layout Base */
        body { 
            background: linear-gradient(135deg, var(--dark-bg) 0%, #0D0D2B 50%, var(--dark-bg) 100%); 
            color: var(--text-light); 
            min-height: 100vh; 
            overflow-x: hidden;
        }

        /* Container Principal */
        .verification-card { 
            background: rgba(26, 26, 48, 0.95); 
            border: 1px solid var(--border-color-neon); 
            border-radius: 20px; 
            padding: 30px; 
            margin: 20px auto; 
            max-width: 600px; 
            backdrop-filter: blur(10px);
            box-shadow: 0 0 30px rgba(0, 240, 160, 0.1);
        }

        /* Header da Verificação */
        .verification-header {
            text-align: center;
            margin-bottom: 30px;
            padding-bottom: 20px;
            border-bottom: 1px solid var(--border-color-neon);
        }

        .verification-title {
            color: var(--primary-neon-green);
            font-size: 2rem;
            font-weight: 700;
            text-shadow: 0 0 10px rgba(0, 240, 160, 0.5);
            margin-bottom: 10px;
        }

        .verification-subtitle {
            color: var(--text-muted);
            font-size: 1rem;
            margin: 0;
        }

        /* Informações do Usuário */
        .user-info { 
            background: linear-gradient(135deg, rgba(77, 124, 255, 0.15) 0%, rgba(0, 240, 160, 0.1) 100%); 
            border: 1px solid rgba(77, 124, 255, 0.3); 
            border-radius: 15px; 
            padding: 25px; 
            margin-bottom: 30px;
            position: relative;
            overflow: hidden;
        }

        .user-info::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 3px;
            background: linear-gradient(90deg, var(--primary-neon-green), var(--secondary-neon-blue));
        }

        .user-info h4 {
            color: var(--secondary-neon-blue);
            margin-bottom: 20px;
            font-weight: 600;
        }

        .info-row {
            display: flex;
            justify-content: between;
            align-items: center;
            padding: 8px 0;
            border-bottom: 1px solid rgba(224, 224, 224, 0.1);
        }

        .info-row:last-child {
            border-bottom: none;
        }

        .info-label {
            color: var(--text-muted);
            font-weight: 500;
        }

        .info-value {
            color: var(--text-light);
            font-weight: 600;
            text-align: right;
        }

        /* Status Messages */
        .status-message { 
            padding: 25px; 
            border-radius: 15px; 
            text-align: center; 
            margin-bottom: 30px;
            position: relative;
            overflow: hidden;
        }

        .status-message::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 3px;
        }

        .status-expired { 
            background: rgba(255, 77, 138, 0.15); 
            border: 1px solid var(--danger-neon); 
            color: var(--danger-neon); 
        }
        .status-expired::before { background: var(--danger-neon); }

        .status-completed { 
            background: rgba(77, 124, 255, 0.15); 
            border: 1px solid var(--secondary-neon-blue); 
            color: var(--secondary-neon-blue); 
        }
        .status-completed::before { background: var(--secondary-neon-blue); }

        .status-approved { 
            background: rgba(74, 222, 128, 0.15); 
            border: 1px solid var(--success-neon); 
            color: var(--success-neon); 
        }
        .status-approved::before { background: var(--success-neon); }

        .status-rejected { 
            background: rgba(255, 77, 138, 0.15); 
            border: 1px solid var(--danger-neon); 
            color: var(--danger-neon); 
        }
        .status-rejected::before { background: var(--danger-neon); }

        .status-message h4 {
            margin: 15px 0 10px;
            font-weight: 600;
        }

        .status-message i {
            margin-bottom: 15px;
            filter: drop-shadow(0 0 8px currentColor);
        }

        /* Seções de Upload */
        .upload-item { 
            background: rgba(26, 26, 48, 0.6); 
            border: 2px dashed rgba(0, 240, 160, 0.4); 
            border-radius: 15px; 
            padding: 25px; 
            margin-bottom: 20px; 
            text-align: center; 
            cursor: pointer; 
            transition: all 0.3s ease;
            position: relative;
            overflow: hidden;
        }

        .upload-item:hover { 
            border-color: var(--primary-neon-green); 
            background: rgba(0, 240, 160, 0.08); 
            transform: translateY(-2px);
            box-shadow: 0 5px 20px rgba(0, 240, 160, 0.2);
        }

        .upload-item.completed { 
            background: rgba(74, 222, 128, 0.15); 
            border-color: var(--success-neon); 
            border-style: solid; 
        }

        .upload-item.completed::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 3px;
            background: var(--success-neon);
        }

        .upload-item h5 {
            color: var(--text-light);
            margin: 15px 0 10px;
            font-weight: 600;
        }

        .upload-item p {
            color: var(--text-muted);
            margin-bottom: 20px;
            font-size: 0.9rem;
        }

        .upload-item i {
            filter: drop-shadow(0 0 8px currentColor);
        }

        /* Botões */
        .btn-camera { 
            background: linear-gradient(135deg, var(--primary-neon-green), var(--secondary-neon-blue)); 
            color: var(--dark-bg); 
            border: none; 
            font-weight: 600; 
            padding: 15px 30px; 
            border-radius: 10px; 
            width: 100%; 
            margin-top: 15px;
            transition: all 0.3s ease;
            box-shadow: 0 0 15px rgba(0, 240, 160, 0.4);
        }

        .btn-camera:hover { 
            background: linear-gradient(135deg, var(--secondary-neon-blue), var(--primary-neon-green)); 
            color: var(--dark-bg); 
            transform: translateY(-2px);
            box-shadow: 0 5px 20px rgba(0, 240, 160, 0.6);
        }

        .btn-camera:disabled {
            background: var(--text-muted) !important;
            color: var(--dark-bg) !important;
            transform: none !important;
            box-shadow: none !important;
            cursor: not-allowed;
        }

        /* Timer */
        .timer { 
            background: rgba(255, 179, 71, 0.15); 
            border: 1px solid var(--warning-neon); 
            border-radius: 12px; 
            padding: 20px; 
            text-align: center; 
            margin-bottom: 25px; 
            color: var(--warning-neon);
            position: relative;
            overflow: hidden;
        }

        .timer::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 3px;
            background: var(--warning-neon);
        }

        .timer i {
            margin-right: 10px;
            filter: drop-shadow(0 0 5px currentColor);
        }

        #countdown {
            font-weight: 700;
            font-size: 1.1rem;
            text-shadow: 0 0 8px currentColor;
        }

        /* Instruções */
        .instructions { 
            background: rgba(166, 83, 248, 0.15); 
            border: 1px solid var(--accent-purple); 
            border-radius: 15px; 
            padding: 25px; 
            margin-bottom: 30px; 
            color: var(--accent-purple);
            position: relative;
            overflow: hidden;
        }

        .instructions::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 3px;
            background: var(--accent-purple);
        }

        .instructions h5 {
            color: var(--accent-purple);
            margin-bottom: 15px;
            font-weight: 600;
        }

        .instructions ul {
            margin: 0;
            padding-left: 20px;
        }

        .instructions li {
            margin-bottom: 8px;
            color: var(--text-light);
        }

        /* Modal da Câmera */
        .modal-content { 
            background: var(--card-bg); 
            color: var(--text-light); 
            border: 1px solid var(--border-color-neon);
            border-radius: 15px;
            backdrop-filter: blur(10px);
        }

        .modal-header {
            background: linear-gradient(90deg, rgba(0, 240, 160, 0.2) 0%, rgba(77, 124, 255, 0.2) 100%);
            border-bottom: 1px solid var(--border-color-neon);
            border-radius: 15px 15px 0 0;
        }

        .modal-title {
            color: var(--primary-neon-green);
            font-weight: 600;
        }

        .btn-close {
            filter: invert(1) grayscale(100%) brightness(200%);
        }

        .btn-close:hover {
            filter: invert(1) grayscale(100%) brightness(150%);
        }

        /* Container da Câmera */
        .video-container { 
            position: relative; 
            width: 100%; 
            height: 350px; 
            background: var(--dark-bg); 
            border-radius: 15px; 
            overflow: hidden; 
            margin-bottom: 20px;
            border: 2px solid var(--border-color-neon);
        }

        .video-container video, .video-container canvas { 
            position: absolute; 
            top: 0; 
            left: 0; 
            width: 100%; 
            height: 100%; 
            object-fit: cover; 
        }

        /* Controles da Câmera */
        .camera-controls { 
            display: flex; 
            gap: 10px; 
            justify-content: center; 
            flex-wrap: wrap; 
        }

        .btn-control { 
            padding: 12px 20px; 
            border: none; 
            border-radius: 10px; 
            font-weight: 600; 
            cursor: pointer; 
            transition: all 0.3s ease;
            box-shadow: 0 0 10px rgba(0, 0, 0, 0.3);
        }

        .btn-capture { 
            background: var(--primary-neon-green); 
            color: var(--dark-bg); 
            box-shadow: 0 0 15px rgba(0, 240, 160, 0.4);
        }
        .btn-capture:hover {
            box-shadow: 0 0 20px rgba(0, 240, 160, 0.6);
            transform: translateY(-2px);
        }

        .btn-retake { 
            background: var(--warning-neon); 
            color: var(--dark-bg); 
            box-shadow: 0 0 15px rgba(255, 179, 71, 0.4);
        }
        .btn-retake:hover {
            box-shadow: 0 0 20px rgba(255, 179, 71, 0.6);
            transform: translateY(-2px);
        }

        .btn-send { 
            background: var(--success-neon); 
            color: var(--dark-bg); 
            box-shadow: 0 0 15px rgba(74, 222, 128, 0.4);
        }
        .btn-send:hover {
            box-shadow: 0 0 20px rgba(74, 222, 128, 0.6);
            transform: translateY(-2px);
        }

        .btn-switch { 
            background: var(--secondary-neon-blue); 
            color: var(--text-light); 
            box-shadow: 0 0 15px rgba(77, 124, 255, 0.4);
        }
        .btn-switch:hover {
            box-shadow: 0 0 20px rgba(77, 124, 255, 0.6);
            transform: translateY(-2px);
        }

        /* Responsividade */
        @media (max-width: 768px) {
            .verification-card {
                margin: 10px;
                padding: 20px;
            }

            .verification-title {
                font-size: 1.5rem;
            }

            .user-info {
                padding: 20px;
            }

            .upload-item {
                padding: 20px;
            }

            .btn-camera {
                padding: 12px 25px;
            }

            .camera-controls {
                gap: 8px;
            }

            .btn-control {
                padding: 10px 16px;
                font-size: 0.9rem;
            }

            .video-container {
                height: 280px;
            }
        }

        /* Animações */
        @keyframes pulse-glow {
            0%, 100% {
                box-shadow: 0 0 15px rgba(0, 240, 160, 0.4);
            }
            50% {
                box-shadow: 0 0 25px rgba(0, 240, 160, 0.8);
            }
        }

        .upload-item:hover {
            animation: pulse-glow 2s infinite;
        }

        /* Melhorias visuais */
        .status-message hr {
            border-color: currentColor;
            opacity: 0.3;
            margin: 20px 0;
        }

        .info-row {
            transition: all 0.2s ease;
        }

        .info-row:hover {
            background: rgba(0, 240, 160, 0.05);
            border-radius: 8px;
            padding: 8px 12px;
            margin: 2px -12px;
        }

        /* Loading states */
        .loading {
            position: relative;
            overflow: hidden;
        }

        .loading::after {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(0, 240, 160, 0.2), transparent);
            animation: loading-shimmer 1.5s infinite;
        }

        @keyframes loading-shimmer {
            0% { left: -100%; }
            100% { left: 100%; }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="verification-card">
            <div class="verification-header">
                <h1 class="verification-title">
                    <i class="fas fa-id-card me-2"></i>Verificação KYC
                </h1>
                <p class="verification-subtitle">Sistema de Verificação de Identidade</p>
            </div>

            <div class="user-info">
                <h4><i class="fas fa-user me-2"></i>Informações da Verificação</h4>
                <div class="info-row">
                    <span class="info-label">Nome:</span>
                    <strong class="info-value"><?php echo htmlspecialchars($verification['name']); ?></strong>
                </div>
                <div class="info-row">
                    <span class="info-label">Documento:</span>
                    <strong class="info-value"><?php echo $documentTypeText; ?> - <?php echo htmlspecialchars($verification['document_number']); ?></strong>
                </div>
                <div class="info-row">
                    <span class="info-label">Expira em:</span>
                    <strong class="info-value"><?php echo date('d/m/Y H:i', strtotime($verification['expires_at'])); ?></strong>
                </div>
            </div>

            <?php if ($pageStatus == 'expired'): ?>
                <div class="status-message status-expired">
                    <i class="fas fa-clock fa-3x"></i>
                    <h4>Verificação Expirada</h4>
                    <p>O prazo de 24 horas para envio dos documentos expirou.<br>
                    Entre em contato com o suporte para solicitar uma nova verificação.</p>
                </div>

            <?php elseif ($pageStatus == 'completed'): ?>
                <div class="status-message status-completed">
                    <i class="fas fa-hourglass-half fa-3x"></i>
                    <h4>Documentos Enviados</h4>
                    <p>Seus documentos foram enviados com sucesso e estão sendo analisados pela nossa equipe.<br>
                    Você será notificado sobre o resultado em breve.</p>
                </div>

            <?php elseif ($pageStatus == 'approved'): ?>
                <div class="status-message status-approved">
                    <i class="fas fa-check-circle fa-3x"></i>
                    <h4>Verificação Aprovada</h4>
                    <p>Parabéns! Sua verificação KYC foi aprovada com sucesso.<br>
                    Sua conta está agora totalmente verificada.</p>
                    <?php if ($verification['admin_notes']): ?>
                        <hr>
                        <p><strong>Observações do Administrador:</strong><br>
                        <?php echo htmlspecialchars($verification['admin_notes']); ?></p>
                    <?php endif; ?>
                </div>

            <?php elseif ($pageStatus == 'rejected'): ?>
                <div class="status-message status-rejected">
                    <i class="fas fa-times-circle fa-3x"></i>
                    <h4>Verificação Rejeitada</h4>
                    <p>Infelizmente, sua verificação foi rejeitada.<br>
                    Entre em contato com o suporte para mais informações sobre como proceder.</p>
                    <?php if ($verification['admin_notes']): ?>
                        <hr>
                        <p><strong>Motivo da Rejeição:</strong><br>
                        <?php echo htmlspecialchars($verification['admin_notes']); ?></p>
                    <?php endif; ?>
                </div>

            <?php else: ?>
                <!-- Timer de expiração -->
                <div class="timer">
                    <i class="fas fa-clock"></i>
                    <strong>Tempo restante para envio: <span id="countdown"></span></strong>
                </div>

                <!-- Instruções -->
                <div class="instructions">
                    <h5><i class="fas fa-info-circle me-2"></i>Instruções Importantes</h5>
                    <ul>
                        <li>Certifique-se de que há boa iluminação no ambiente</li>
                        <li>Mantenha todos os dados do documento visíveis e legíveis</li>
                        <li>Na selfie, segure o documento próximo ao rosto</li>
                        <li>Use preferencialmente a câmera traseira para documentos</li>
                        <li>Evite reflexos, sombras ou borrões nas fotos</li>
                    </ul>
                </div>

                <!-- Seção de upload -->
                <div class="upload-section">
                    <div class="upload-item" id="uploadSelfie">
                        <i class="fas fa-camera fa-3x text-success mb-3"></i>
                        <h5>1. Selfie com Documento</h5>
                        <p>Tire uma selfie segurando o <?php echo $documentTypeText; ?> ao lado do rosto, 
                           garantindo que tanto seu rosto quanto o documento estejam claramente visíveis</p>
                        <button class="btn-camera" onclick="openCamera('selfie', 'user')">
                            <i class="fas fa-camera me-2"></i>Tirar Selfie
                        </button>
                    </div>

                    <div class="upload-item" id="uploadFront">
                        <i class="fas fa-id-card fa-3x text-success mb-3"></i>
                        <h5>2. Frente do Documento</h5>
                        <p>Fotografe a parte frontal do seu <?php echo $documentTypeText; ?>, 
                           garantindo que todos os dados estejam legíveis</p>
                        <button class="btn-camera" onclick="openCamera('front', 'environment')">
                            <i class="fas fa-camera me-2"></i>Fotografar Frente
                        </button>
                    </div>

                    <div class="upload-item" id="uploadBack">
                        <i class="fas fa-id-badge fa-3x text-success mb-3"></i>
                        <h5>3. Verso do Documento</h5>
                        <p>Fotografe a parte de trás do seu <?php echo $documentTypeText; ?>, 
                           mantendo todos os dados visíveis</p>
                        <button class="btn-camera" onclick="openCamera('back', 'environment')">
                            <i class="fas fa-camera me-2"></i>Fotografar Verso
                        </button>
                    </div>
                </div>

                <button class="btn-camera" id="finishBtn" onclick="finishVerification()" style="display: none;">
                    <i class="fas fa-check me-2"></i>Finalizar Verificação
                </button>
            <?php endif; ?>
        </div>
    </div>

    <!-- Modal da câmera -->
    <div class="modal fade" id="cameraModal" tabindex="-1" data-bs-backdrop="static" data-bs-keyboard="false">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="cameraModalTitle">
                        <i class="fas fa-camera me-2"></i>Capturar Documento
                    </h5>
                    <button type="button" class="btn-close" onclick="closeCamera()"></button>
                </div>
                <div class="modal-body">
                    <div class="video-container">
                        <video id="video" playsinline autoplay muted></video>
                        <canvas id="canvas" style="display:none;"></canvas>
                    </div>
                    <div class="camera-controls">
                        <button class="btn-control btn-switch" id="switchBtn" onclick="switchCamera()" style="display:none;">
                            <i class="fas fa-sync-alt me-1"></i>Virar Câmera
                        </button>
                        <button class="btn-control btn-capture" id="captureBtn" onclick="capturePhoto()" style="display:none;">
                            <i class="fas fa-camera me-1"></i>Capturar
                        </button>
                        <button class="btn-control btn-retake" id="retakeBtn" onclick="retakePhoto()" style="display:none;">
                            <i class="fas fa-redo me-1"></i>Refazer
                        </button>
                        <button class="btn-control btn-send" id="sendBtn" onclick="sendPhoto()" style="display:none;">
                            <i class="fas fa-check me-1"></i>Enviar
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        let stream;
        let currentDocumentType;
        let currentFacingMode = 'environment';
        let capturedImages = { selfie: null, front: null, back: null };
        
        const token = '<?php echo $token; ?>';
        const expiresAt = new Date('<?php echo $verification['expires_at']; ?>');

        function updateCountdown() {
            const now = new Date();
            const timeLeft = expiresAt - now;
            
            if (timeLeft <= 0) {
                document.getElementById('countdown').textContent = 'EXPIRADO';
                setTimeout(() => location.reload(), 1000);
                return;
            }
            
            const hours = Math.floor(timeLeft / (1000 * 60 * 60));
            const minutes = Math.floor((timeLeft % (1000 * 60 * 60)) / (1000 * 60));
            const seconds = Math.floor((timeLeft % (1000 * 60)) / 1000);
            
            document.getElementById('countdown').textContent = 
                `${hours.toString().padStart(2, '0')}:${minutes.toString().padStart(2, '0')}:${seconds.toString().padStart(2, '0')}`;
        }

        <?php if ($pageStatus == 'upload'): ?>
        setInterval(updateCountdown, 1000);
        updateCountdown();
        <?php endif; ?>

        function updateProgress() {
            const completed = Object.values(capturedImages).filter(img => img !== null).length;
            
            if (completed === 3) {
                document.getElementById('finishBtn').style.display = 'block';
                document.getElementById('finishBtn').scrollIntoView({ behavior: 'smooth' });
            }
        }

        async function openCamera(docType, facingMode) {
            currentDocumentType = docType;
            currentFacingMode = facingMode;
            
            const modal = new bootstrap.Modal(document.getElementById('cameraModal'));
            modal.show();
            
            const titles = {
                selfie: 'Selfie com Documento',
                front: 'Frente do Documento', 
                back: 'Verso do Documento'
            };
            document.getElementById('cameraModalTitle').innerHTML = 
                `<i class="fas fa-camera me-2"></i>${titles[docType]}`;
            
            try {
                await startCamera();
            } catch (error) {
                console.error('Erro ao acessar câmera:', error);
                alert('Erro ao acessar a câmera. Verifique as permissões do navegador.');
                closeCamera();
            }
        }

        async function startCamera() {
            if (stream) {
                stream.getTracks().forEach(track => track.stop());
            }
            
            try {
                stream = await navigator.mediaDevices.getUserMedia({
                    video: { 
                        facingMode: currentFacingMode,
                        width: { ideal: 1280 },
                        height: { ideal: 720 }
                    }
                });
                
                const video = document.getElementById('video');
                video.srcObject = stream;
                
                video.onloadedmetadata = () => {
                    document.getElementById('switchBtn').style.display = 'inline-block';
                    document.getElementById('captureBtn').style.display = 'inline-block';
                };
            } catch (error) {
                throw error;
            }
        }

        async function switchCamera() {
            currentFacingMode = currentFacingMode === 'user' ? 'environment' : 'user';
            try {
                await startCamera();
            } catch (error) {
                console.error('Erro ao trocar câmera:', error);
                alert('Erro ao trocar a câmera.');
            }
        }

        function capturePhoto() {
            const video = document.getElementById('video');
            const canvas = document.getElementById('canvas');
            
            canvas.width = video.videoWidth;
            canvas.height = video.videoHeight;
            
            const ctx = canvas.getContext('2d');
            ctx.drawImage(video, 0, 0);
            
            video.style.display = 'none';
            canvas.style.display = 'block';
            
            document.getElementById('captureBtn').style.display = 'none';
            document.getElementById('switchBtn').style.display = 'none';
            document.getElementById('retakeBtn').style.display = 'inline-block';
            document.getElementById('sendBtn').style.display = 'inline-block';
        }

        function retakePhoto() {
            const video = document.getElementById('video');
            const canvas = document.getElementById('canvas');
            
            video.style.display = 'block';
            canvas.style.display = 'none';
            
            document.getElementById('captureBtn').style.display = 'inline-block';
            document.getElementById('switchBtn').style.display = 'inline-block';
            document.getElementById('retakeBtn').style.display = 'none';
            document.getElementById('sendBtn').style.display = 'none';
        }

        async function sendPhoto() {
            const canvas = document.getElementById('canvas');
            const imageData = canvas.toDataURL('image/jpeg', 0.8);
            
            // Adicionar loading ao botão
            const sendBtn = document.getElementById('sendBtn');
            const originalText = sendBtn.innerHTML;
            sendBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i>Enviando...';
            sendBtn.disabled = true;
            
            try {
                const response = await fetch('kyc_upload.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        token: token,
                        document_type: currentDocumentType,
                        image_data: imageData
                    })
                });
                
                const result = await response.json();
                
                if (result.success) {
                    capturedImages[currentDocumentType] = imageData;
                    
                    // Atualizar UI do item de upload
                    const uploadItem = document.getElementById('upload' + 
                        currentDocumentType.charAt(0).toUpperCase() + currentDocumentType.slice(1));
                    uploadItem.classList.add('completed');
                    uploadItem.querySelector('i').className = 'fas fa-check fa-3x text-success mb-3';
                    
                    const button = uploadItem.querySelector('.btn-camera');
                    button.innerHTML = '<i class="fas fa-check me-2"></i>Documento Enviado';
                    button.disabled = true;
                    
                    updateProgress();
                    alert('Documento enviado com sucesso!');
                    closeCamera();
                } else {
                    alert('Erro ao enviar documento: ' + (result.message || 'Erro desconhecido'));
                }
            } catch (error) {
                console.error('Erro na comunicação:', error);
                alert('Erro de comunicação. Tente novamente.');
            } finally {
                sendBtn.innerHTML = originalText;
                sendBtn.disabled = false;
            }
        }

        function closeCamera() {
            if (stream) {
                stream.getTracks().forEach(track => track.stop());
                stream = null;
            }
            
            const modal = bootstrap.Modal.getInstance(document.getElementById('cameraModal'));
            if (modal) {
                modal.hide();
            }
            
            // Reset UI
            document.getElementById('video').style.display = 'block';
            document.getElementById('canvas').style.display = 'none';
            document.getElementById('captureBtn').style.display = 'none';
            document.getElementById('retakeBtn').style.display = 'none';
            document.getElementById('sendBtn').style.display = 'none';
            document.getElementById('switchBtn').style.display = 'none';
        }

        function finishVerification() {
            if (Object.values(capturedImages).filter(img => img !== null).length === 3) {
                alert('Verificação completa! Todos os documentos foram enviados para análise. Você será notificado sobre o resultado em breve.');
                setTimeout(() => location.reload(), 1000);
            } else {
                alert('Por favor, envie todos os 3 documentos antes de finalizar.');
            }
        }

        // Cleanup quando a página é fechada
        window.addEventListener('beforeunload', () => {
            if (stream) {
                stream.getTracks().forEach(track => track.stop());
            }
        });

        // Melhorar UX com animações
        document.addEventListener('DOMContentLoaded', function() {
            // Animar entrada dos elementos
            const elements = document.querySelectorAll('.upload-item, .status-message, .user-info');
            elements.forEach((el, index) => {
                el.style.opacity = '0';
                el.style.transform = 'translateY(20px)';
                setTimeout(() => {
                    el.style.transition = 'all 0.5s ease';
                    el.style.opacity = '1';
                    el.style.transform = 'translateY(0)';
                }, index * 100);
            });
        });
    </script>
</body>
</html>