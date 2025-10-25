<?php
session_start();

if (!isset($_SESSION['user_id'])) {
 header('Location: ./login');
 exit;
}

use Dotenv\Dotenv;

require __DIR__ . '/vendor/autoload.php';

$dotenv = Dotenv::createImmutable(__DIR__);
$dotenv->load();

try {
 $dbHost = $_ENV['DB_HOST'];
 $dbName = $_ENV['DB_NAME'];
 $dbUser = $_ENV['DB_USER'];
 $dbPass = $_ENV['DB_PASS'];

 $dsn = "mysql:host=$dbHost;dbname=$dbName;charset=utf8";
 $pdo = new PDO($dsn, $dbUser , $dbPass);
 $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
 die("Erro ao conectar ao banco de dados: " . $e->getMessage());
}

$user_id = $_SESSION['user_id'];
$notifications = [];
$successMessage = '';
$errorMessage = '';

// Definir o fuso horário para Brasília
$brazilTimezone = new DateTimeZone('America/Sao_Paulo');


// --- Lógica para Marcar Notificação como Lida ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'mark_as_read') {
 $notificationId = (int)$_POST['notification_id'];

 try {
  // Verifica se a notificação já foi marcada como lida por este usuário
  $stmtCheck = $pdo->prepare("SELECT COUNT(*) FROM user_notification_reads WHERE user_id = :user_id AND notification_id = :notification_id");
  $stmtCheck->execute([
   ':user_id' => $user_id,
   ':notification_id' => $notificationId
  ]);
  $alreadyRead = $stmtCheck->fetchColumn();

  // Obter a data e hora atual no fuso horário de Brasília
  $now = new DateTime('now', $brazilTimezone);
  $readAt = $now->format('Y-m-d H:i:s');


  if (!$alreadyRead) {
   // Insere o registro de leitura para este usuário e notificação
   $stmtInsertRead = $pdo->prepare("INSERT INTO user_notification_reads (user_id, notification_id, is_read, read_at) VALUES (:user_id, :notification_id, TRUE, :read_at)");
   $stmtInsertRead->execute([
    ':user_id' => $user_id,
    ':notification_id' => $notificationId,
    ':read_at' => $readAt
   ]);
   $successMessage = 'Notificação marcada como lida.';
  } else {
   // Se já leu, apenas atualiza o `read_at` caso queira.
   $stmtUpdateRead = $pdo->prepare("UPDATE user_notification_reads SET is_read = TRUE, read_at = :read_at WHERE user_id = :user_id AND notification_id = :notification_id");
   $stmtUpdateRead->execute([
    ':user_id' => $user_id,
    ':notification_id' => $notificationId,
    ':read_at' => $readAt
   ]);
   $successMessage = 'Notificação já estava marcada como lida e foi atualizada.';
  }
 } catch (PDOException $e) {
  $errorMessage = "Erro ao marcar notificação como lida: " . $e->getMessage();
 }
}
// --- Fim da Lógica para Marcar Notificação como Lida ---


try {
 // Buscar notificações para o usuário atual OU notificações destinadas a 'todos' (user_id IS NULL)
 // Usando LEFT JOIN para verificar o status de leitura individual
 // Adicionamos 'sender_name' à seleção, assumindo que você terá uma coluna 'sender_name' na tabela 'notifications'
 // Se não tiver, pode definir um valor padrão no PHP
 $stmt = $pdo->prepare("
  SELECT
   n.id,
   n.message,
   n.image_path,
   n.created_at,
   COALESCE(n.sender_name, 'Sistema') AS sender_name, -- Pega o nome do remetente da notificação, ou 'Sistema' como padrão
   COALESCE(unr.is_read, FALSE) AS is_read_by_user,
   unr.read_at
  FROM
   notifications n
  LEFT JOIN
   user_notification_reads unr ON n.id = unr.notification_id AND unr.user_id = :user_id
  WHERE
   n.user_id = :user_id OR n.user_id IS NULL
  ORDER BY
   n.created_at DESC
 ");
 $stmt->execute([':user_id' => $user_id]);
 $notifications = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
 $errorMessage = "Erro ao carregar notificações: " . $e->getMessage();
}
?>
<!DOCTYPE html>
<html lang="pt-BR" data-theme-mode="dark">
<head>
 <meta charset="UTF-8">
 <meta name="viewport" content="width=device-width, initial-scale=1.0">
 <title>Minhas Notificações</title>
 <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
 <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
 <link href="https://fonts.googleapis.com/css2?family=Orbitron:wght@400;500;600;700;800&family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
 <style>
/* Paleta de Cores e Fontes - Tema NEON ADMIN (Sincronizada - V20) */
:root {
    /* --- FUNDO E BASE (Preto Absoluto) --- */
    --dark-bg: #000000; /* Preto Absoluto */
    --card-bg: #0A0A0A; /* Fundo de Cartão/Elemento */
    --border-color-neon: #151515; /* Borda quase preta */
    
    /* --- CORES NEON PRINCIPAIS (Rosa Dominante) --- */
    --primary-neon-green: #FF10F0; /* TROCADO: Rosa Choque / Magenta */
    --secondary-neon-blue: #00FFFF; /* Ciano/Azul Elétrico */
    --accent-purple: #FF10F0; /* Rosa Choque / Magenta */
    
    /* --- TEXTO E ESTADOS --- */
    --text-light: #F0F0F0; /* Branco Sujo */
    --text-muted: #555555; /* Cinza escuro */
    --danger-neon: #FF4D4D; /* Vermelho Neon */
    --warning-neon: #FFFF00; /* Amarelo Elétrico / Limão (Padrão Admin) */
    
    /* --- RGB para Efeitos de Sombra/Brilho (Glow) --- */
    --primary-rgb: 255, 16, 240; /* RGB para o Magenta/Roxo Neon (Rosa!) */
    --secondary-rgb: 0, 255, 255; /* RGB para o Azul/Ciano Elétrico */
}

  body {
   font-family: 'Poppins', sans-serif;
   background-color: var(--dark-bg);
   color: var(--text-light);
   padding-top: 20px;
  }

  h1, h2, h3, h4, h5, h6 {
   font-family: 'Orbitron', sans-serif !important;
  }

  .notification-card {
   background-color: var(--card-bg);
   border-radius: 12px;
   box-shadow: 0 4px 15px rgba(0, 0, 0, 0.2);
   margin-bottom: 15px;
   padding: 20px;
   border-left: 5px solid var(--primary-neon-green);
   display: flex;
   align-items: flex-start;
   position: relative;
   transition: all 0.3s ease;
  }

  .notification-card:hover {
   box-shadow: 0 4px 20px rgba(0, 240, 160, 0.4);
   transform: translateY(-3px);
  }

  .notification-card.read {
   opacity: 0.7;
   border-left-color: var(--border-color-neon);
  }

  .notification-card .content-wrapper {
   flex-grow: 1;
  }

  .notification-card .sender {
   font-size: 0.85rem;
   color: var(--secondary-neon-blue);
   font-weight: 600;
   margin-bottom: 5px;
  }

  .notification-card .message {
   font-size: 0.95rem;
   line-height: 1.5;
   color: var(--text-light);
   margin-bottom: 10px;
  }

  .notification-card .notification-image {
   max-width: 100px;
   height: auto;
   border-radius: 8px;
   margin-right: 15px;
   object-fit: cover;
   border: 1px solid var(--border-color-neon);
   transition: all 0.3s ease;
  }

  .notification-card .notification-image:hover {
   box-shadow: 0 0 10px rgba(0, 240, 160, 0.5);
  }

  .notification-card .timestamp {
   font-size: 0.75rem;
   color: var(--text-muted);
   text-align: right;
   margin-top: 5px;
  }

  .header {
   background: linear-gradient(135deg, var(--secondary-neon-blue), var(--primary-neon-green));
   color: var(--dark-bg);
   padding: 20px;
   border-radius: 12px;
   margin-bottom: 25px;
   box-shadow: 0 4px 10px rgba(0, 240, 160, 0.3);
   position: relative; /* Para posicionar o botão de voltar */
   text-align: center;
  }
    
  .header h1 {
   margin: 0;
   font-size: 2rem;
   font-weight: 700;
  }

  .header p {
   color: #ffffff;
   margin: 0;
  }
    
    /* Estilos do botão de voltar */
    .back-button {
        position: absolute;
        top: 15px; /* Subi um pouco mais, antes era 50% e translateY(-50%) */
        left: 20px; /* Alinha à esquerda */
        background: none;
        border: none;
        font-size: 1.8rem; /* Um pouco menor, mantendo visibilidade */
        color: var(--dark-bg); /* Cor escura para contraste no gradiente */
        cursor: pointer;
        transition: transform 0.2s ease, color 0.2s ease;
        text-decoration: none; /* Remover sublinhado do link */
        display: flex; /* Para centralizar o ícone verticalmente caso mude o padding */
        align-items: center;
    }
    
    .back-button:hover {
        transform: scale(1.1); /* Apenas o scale, sem translate */
        color: #fff; /* Fica branco no hover para destaque */
    }
    /* Removido o estilo para span pois não haverá texto */


  .mark-read-btn {
   position: absolute;
   top: 15px;
   right: 15px;
   background: none;
   border: none;
   color: var(--secondary-neon-blue);
   font-size: 0.85rem;
   cursor: pointer;
   transition: color 0.2s ease, text-shadow 0.2s ease;
  }

  .mark-read-btn:hover {
   color: var(--primary-neon-green);
   text-decoration: underline;
   text-shadow: 0 0 5px rgba(0, 240, 160, 0.5);
  }

  .mark-read-btn.read-status {
   color: var(--primary-neon-green);
   pointer-events: none;
   cursor: default;
  }

  .mark-read-btn.read-status:hover {
   color: var(--primary-neon-green);
   text-decoration: none;
   text-shadow: none;
  }

  .alert-success {
   background-color: rgba(var(--primary-rgb), 0.2);
   border-color: var(--primary-neon-green);
   color: var(--primary-neon-green);
  }

  .alert-danger {
   background-color: rgba(255, 77, 138, 0.2);
   border-color: var(--danger-neon);
   color: var(--danger-neon);
  }

  .alert-info {
   background-color: rgba(77, 124, 255, 0.2);
   border-color: var(--secondary-neon-blue);
   color: var(--secondary-neon-blue);
  }
 
  .alert .btn-close {
   filter: invert(1) grayscale(100%) brightness(200%);
  }
 </style>
</head>
<body>
 <div class="container">
    <div class="header">
        <a href="./" class="back-button" title="Voltar para o Dashboard">
            <i class="fas fa-arrow-left"></i>
        </a>
        <h1>Minhas Notificações</h1>
        <p>Todas as suas mensagens importantes</p>
    </div>

  <?php if ($successMessage): ?>
   <div class="alert alert-success alert-dismissible fade show" role="alert">
    <?php echo $successMessage; ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
   </div>
  <?php endif; ?>

  <?php if ($errorMessage): ?>
   <div class="alert alert-danger alert-dismissible fade show" role="alert">
    <?php echo $errorMessage; ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
   </div>
  <?php endif; ?>

  <?php if (empty($notifications)): ?>
   <div class="alert alert-info text-center" role="alert">
    Você não tem nenhuma notificação no momento.
   </div>
  <?php else: ?>
   <?php foreach ($notifications as $notification): ?>
    <div class="notification-card <?php echo $notification['is_read_by_user'] ? 'read' : ''; ?>">
     <?php if (!empty($notification['image_path'])): ?>
      <img src="./<?php echo htmlspecialchars($notification['image_path']); ?>" alt="Imagem da Notificação" class="notification-image">
     <?php endif; ?>
     <div class="content-wrapper">
      <div class="sender">De: <?php echo htmlspecialchars($notification['sender_name']); ?></div>
      <div class="message">
       <?php echo nl2br(htmlspecialchars($notification['message'])); ?>
      </div>
      <div class="timestamp">
       <?php
        // Converte a data de criação para o fuso horário de Brasília
        $createdAt = new DateTime($notification['created_at']);
        $createdAt->setTimezone($brazilTimezone);
        echo 'Recebido em: ' . $createdAt->format('d/m/Y H:i');
       ?>
       <?php if ($notification['is_read_by_user'] && $notification['read_at']): ?>
        <br>
        <?php
         // Converte a data de leitura para o fuso horário de Brasília
         $readAt = new DateTime($notification['read_at']);
         $readAt->setTimezone($brazilTimezone);
         echo 'Lida em: ' . $readAt->format('d/m/Y H:i');
        ?>
       <?php endif; ?>
      </div>
     </div>
     <?php if (!$notification['is_read_by_user']): ?>
      <form method="POST" style="display:inline;">
       <input type="hidden" name="action" value="mark_as_read">
       <input type="hidden" name="notification_id" value="<?php echo $notification['id']; ?>">
       <button type="submit" class="mark-read-btn">
        Marcar como lida
       </button>
      </form>
     <?php else: ?>
      <span class="mark-read-btn read-status">
       <i class="fas fa-check-circle"></i> Lida
      </span>
     <?php endif; ?>
    </div>
   <?php endforeach; ?>
  <?php endif; ?>


 </div>

 <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>