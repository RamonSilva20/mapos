<?php
/**
 * Área do cliente enquanto o banco tem migrations pendentes: o administrador
 * trocou os arquivos do sistema e ainda não atualizou o banco. É avulsa (sem
 * layout e sem consultas): precisa abrir com o esquema antigo. A área do
 * cliente fica nas cores da marca, então não carrega tema do painel.
 */
$raiz = rtrim(str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/index.php'))), '/') . '/';
$titulo = 'Sistema em atualização';
?><!DOCTYPE html>
<html lang="pt-br" data-tema-modo="sistema">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title><?= e($titulo) ?></title>
    <link rel="icon" type="image/png" href="<?= e($raiz . 'assets/img/favicon.png') ?>">
    <script src="<?= e($raiz . 'assets/js/tema.js') ?>"></script>
    <link rel="stylesheet" href="<?= e($raiz . 'assets/dist/app.css') ?>">
</head>

<body class="min-h-screen bg-bg text-text">
    <main class="mx-auto flex min-h-screen w-full max-w-xl flex-col items-start justify-center gap-4 px-6 py-12">
        <h1 class="font-display text-heading-xl text-text"><?= e($titulo) ?></h1>
        <p class="text-body-lg text-muted">Estamos atualizando o sistema. Tente novamente em alguns minutos.</p>
    </main>
</body>

</html>
