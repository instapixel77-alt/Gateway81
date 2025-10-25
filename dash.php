<?php
// public/6177.php
// Este arquivo é um atalho para a página de login do administrador.
// Ele não contém lógica de autenticação nem processa dados sensíveis.

// Redireciona o navegador para a página de login do administrador.
// O 'admin' aqui refere-se à pasta 'admin' dentro de 'public'.
header('Location: admin/admin_login');
exit; // É crucial chamar exit() após um header('Location') para garantir que o script pare de executar.
?>