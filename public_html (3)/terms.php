<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Termos e Condições - Silver Pay</title>
    <link href="https://fonts.googleapis.com/css2?family=Orbitron:wght@400;700;900&family=Poppins:wght@400;600;700&display=swap" rel="stylesheet">
    <style>
/* Paleta de Cores - Tema NEON ADMIN (Sincronizada para Termos) */
:root {
    /* --- FUNDO E BASE (Preto Absoluto) --- */
    --dark-bg: #000000; /* Preto Absoluto */
    --card-bg: #0A0A0A; /* Fundo de Cartão/Elemento */
    --border-color-neon: #151515; /* Borda quase preta */
    
    /* --- CORES NEON PRINCIPAIS (Rosa Dominante) --- */
    --primary-neon-purple: #FF10F0; /* Rosa Choque / Magenta */
    --secondary-neon-blue: #00FFFF; /* Ciano/Azul Elétrico */
    --accent-cyan: #39FF14; /* Verde Elétrico */

    /* Mapeamento de Vars Antigas */
    --primary: var(--primary-neon-purple); 
    --dark: var(--dark-bg);
    --light: #F0F0F0; /* Branco Sujo */
    --gray: #0A0A0A; /* Cinza suave (fundo de elementos, agora escuro) */
    --dark-gray: #555555; /* Cinza escuro para texto muted */
    
    --primary-rgb: 255, 16, 240;
}
    
    * {
        margin: 0;
        padding: 0;
        box-sizing: border-box;
    }
    
    body {
        font-family: 'Poppins', sans-serif;
        background-color: var(--dark);
        color: var(--light);
        line-height: 1.6;
        overflow-x: hidden;
    }
    
    header {
        padding: 4rem 2rem 3rem; /* Aumentado padding top */
        text-align: center;
        position: relative;
        overflow: hidden;
        border-bottom: 1px solid rgba(var(--primary-rgb), 0.2);
    }
    
    .header-content {
        position: relative;
        z-index: 2;
        max-width: 800px;
        margin: 0 auto;
    }
    
    h1 {
        font-family: 'Orbitron', sans-serif;
        font-size: 3.5rem;
        font-weight: 900;
        margin-bottom: 1.5rem;
        /* Gradient Rosa/Magenta */
        background: linear-gradient(to right, var(--primary), var(--secondary-neon-blue)); 
        -webkit-background-clip: text;
        background-clip: text;
        color: transparent;
        text-shadow: 0 0 10px rgba(var(--primary-rgb), 0.7);
    }
    
    .header-description {
        font-size: 1.2rem;
        opacity: 0.7;
        max-width: 600px;
        margin: 0 auto;
        color: var(--light);
    }
    
    .container {
        max-width: 900px;
        margin: 0 auto;
        padding: 2rem;
        position: relative;
        z-index: 1;
        background-color: var(--card-bg); /* Fundo sutilmente mais claro que o body */
        border-radius: 15px;
        box-shadow: 0 0 20px rgba(0, 0, 0, 0.5);
    }
    
    section {
        margin-bottom: 3rem;
    }
    
    h2 {
        font-family: 'Orbitron', sans-serif;
        font-size: 2.2rem;
        margin-bottom: 1.5rem;
        color: var(--secondary-neon-blue); /* Ciano para títulos */
        text-shadow: 0 0 5px var(--secondary-neon-blue);
        border-bottom: 2px solid rgba(var(--secondary-rgb), 0.3);
        padding-bottom: 0.5rem;
    }
    
    h3 {
        font-size: 1.6rem;
        margin: 1.5rem 0 1rem;
        color: var(--light);
        font-weight: 700;
    }
    
    p, li {
        font-size: 1.1rem;
        margin-bottom: 1rem;
        opacity: 0.9;
        color: var(--light);
    }
    
    ul, ol {
        padding-left: 1.5rem;
        margin-bottom: 1.5rem;
    }
    
    li {
        margin-bottom: 0.5rem;
    }
    
    .btn {
        display: inline-block;
        background: linear-gradient(45deg, var(--primary), var(--secondary-neon-blue));
        color: var(--dark); /* Texto Escuro no botão Neon */
        padding: 0.8rem 2rem;
        border-radius: 50px;
        text-decoration: none;
        font-weight: 700;
        font-size: 1.1rem;
        transition: all 0.3s ease;
        border: 2px solid var(--primary);
        margin-top: 1rem;
        box-shadow: 0 0 15px rgba(var(--primary-rgb), 0.7);
    }
    
    .btn:hover {
        background: transparent;
        color: var(--primary);
        transform: translateY(-3px);
        box-shadow: 0 0 25px rgba(var(--primary-rgb), 1.0);
    }
    
    .btn-outline {
        background: transparent;
        color: var(--primary);
        border: 2px solid var(--primary);
        box-shadow: 0 0 5px rgba(var(--primary-rgb), 0.5);
    }
    
    .btn-outline:hover {
        background: var(--primary);
        color: var(--dark);
        box-shadow: 0 0 15px rgba(var(--primary-rgb), 1.0);
    }
    
    .warning-box {
        background: rgba(255, 16, 240, 0.1); /* Rosa suave */
        border: 2px dashed var(--primary);
        padding: 1.5rem;
        border-radius: 10px;
        margin-top: 2rem;
        color: var(--light);
        box-shadow: 0 0 10px rgba(var(--primary-rgb), 0.5);
    }

    .warning-box strong {
        color: var(--secondary-neon-blue);
        text-shadow: 0 0 3px var(--secondary-neon-blue);
    }

    footer {
        text-align: center;
        padding: 2rem;
        margin-top: 3rem;
        border-top: 1px solid var(--border-color-neon);
        background-color: var(--dark-bg);
        color: var(--dark-gray);
    }
    
    /* Efeitos de partículas */
    .particles {
        position: fixed; /* Fixado para cobrir toda a tela */
        top: 0;
        left: 0;
        width: 100%;
        height: 100%;
        z-index: 0;
        pointer-events: none;
    }
    
    .particle {
        position: absolute;
        background: var(--primary); /* Rosa */
        border-radius: 50%;
        opacity: 0.3;
        box-shadow: 0 0 5px var(--primary);
        animation: float infinite alternate;
    }
    
    @keyframes float {
        0% {
            transform: translateY(0) rotate(0deg);
        }
        100% {
            transform: translateY(-20px) rotate(360deg);
        }
    }
    
    /* Responsivo */
    @media (max-width: 768px) {
        h1 {
            font-size: 2.5rem;
        }
        
        h2 {
            font-size: 1.8rem;
        }
        
        p, li {
            font-size: 1rem;
        }
        
        .container {
            padding: 1.5rem;
        }
    }
    </style>
</head>
<body>
    <div class="particles" id="particles"></div>

    <header>
    <div class="header-content">
        <h1>Termos e Condições</h1>
        <p class="header-description">Última atualização: 21 de Agosto de 2025</p>
    </div>
    </header>

    <div class="container">
    <section>
        <p>Bem-vindo aos nossos Termos e Condições. Estes termos regem o uso do nosso site e serviços. Ao acessar ou usar nosso site, você concorda em ficar vinculado por estes Termos.</p>
    </section>
    
    <section>
        <h2>1. Uso do Site</h2>
        <p>Você concorda em usar este site apenas para fins legais e de acordo com estes Termos e todas as leis e regulamentos aplicáveis.</p>
        
        <h3>1.1 Restrições</h3>
        <p>Você não deve:</p>
        <ul>
            <li>Usar o site de qualquer maneira que possa danificar, desativar ou sobrecarregar o site</li>
            <li>Tentar obter acesso não autorizado a qualquer parte do site ou a qualquer sistema ou rede conectada ao site</li>
            <li>Usar qualquer dispositivo, software ou rotina que interfira no funcionamento adequado do site</li>
        </ul>
    </section>
    
    <section>
        <h2>2. Conta do Usuário</h2>
        <p>Se você criar uma conta em nosso site, é responsável por manter a confidencialidade de sua conta e senha e por restringir o acesso ao seu computador.</p>
        
        <h3>2.1 Responsabilidades</h3>
        <p>Você concorda em aceitar a responsabilidade por todas as atividades que ocorram sob sua conta ou senha.</p>
    </section>
    
    <section>
        <h2>3. Propriedade Intelectual</h2>
        <p>Todo o conteúdo do site, incluindo textos, gráficos, logotipos, ícones de botão, imagens, clipes de áudio, downloads digitais e software, é propriedade nossa ou de nossos fornecedores de conteúdo e protegido pelas leis de direitos autorais.</p>
    </section>
    
    <section>
        <h2>4. Limitação de Responsabilidade</h2>
        <p>Não seremos responsáveis por quaisquer danos que possam resultar do uso ou incapacidade de usar os materiais neste site, mesmo que tenhamos sido notificados oralmente ou por escrito da possibilidade de tais danos.</p>
        
        <div class="warning-box">
            <h3>Aviso de Taxas Especiais:</h3>
            <p>Aceitamos transações de <strong>Nicho</strong>  <strong> Black</strong>.</p>
            <p>Devoluções <strong>Medpix</strong> terão descontos em <strong>dobro</strong>.</p>
            <p>O usuário é totalmente responsável por verificar a origem das transações e as taxas aplicáveis.</p>
        </div>
    </section>
    
    <section>
        <h2>5. Alterações nos Termos</h2>
        <p>Podemos revisar estes Termos a qualquer momento, atualizando esta página. Você deve visitar esta página periodicamente para revisar os Termos, pois eles são vinculativos para você.</p>
    </section>
    
    <section>
        <h2>6. Lei Aplicável</h2>
        <p>Estes Termos serão regidos e interpretados de acordo com as leis do Brasil, sem considerar seus conflitos de disposições legais.</p>
    </section>
    
    <section>
        <h2>7. Contato</h2>
        <p>Se você tiver alguma dúvida sobre estes Termos, entre em contato conosco em:</p>
        <a href="mailto:suporte@silverpay.io" class="btn btn-outline">suporte@silverpay.io</a>
    </section>
    </div>

    <footer>
    <p>© 2025 Silver Pay. Todos os direitos reservados.</p>
    </footer>

    <script>
    // Criar partículas dinâmicas
    const particlesContainer = document.getElementById('particles');
    const particleCount = 30;
    
    for (let i = 0; i < particleCount; i++) {
        const particle = document.createElement('div');
        particle.classList.add('particle');
        
        // Tamanho aleatório entre 5px e 15px
        const size = Math.random() * 10 + 5;
        particle.style.width = `${size}px`;
        particle.style.height = `${size}px`;
        
        // Posição aleatória
        particle.style.left = `${Math.random() * 100}%`;
        particle.style.top = `${Math.random() * 100}%`;
        
        // Animação aleatória
        const duration = Math.random() * 10 + 5;
        const delay = Math.random() * 5;
        particle.style.animation = `float ${duration}s ease-in-out ${delay}s infinite alternate`;
        
        particlesContainer.appendChild(particle);
    }
    </script>
</body>
</html>