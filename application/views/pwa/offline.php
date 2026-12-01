<?php
/**
 * Página "Sem conexão" do aplicativo instalado (docs/pwa.md). O service
 * worker guarda esta página na instalação e a mostra quando uma navegação
 * falha por falta de rede. É estática: nada de dados de usuário ou cliente,
 * porque fica no cache do aparelho.
 *
 * Superfície de entrada (como o login), sem o manifest ('pwa' => false) e sem
 * JavaScript: "Tentar de novo" é um link que recarrega a página pedida.
 */
$entrada = [
    'titulo' => 'Sem conexão',
    'pwa' => false,
];
include APPPATH . 'views/entrada/inicio.php';
?>
    <main class="mx-auto flex w-full max-w-md flex-1 items-center px-4 py-8">
        <section class="superficie-entrada w-full rounded-xxl border border-hairline-violet bg-night p-6 text-text sm:p-8" aria-labelledby="titulo-offline">
            <span class="mb-4 inline-flex size-12 items-center justify-center rounded-full bg-surface-subtle text-muted"><?= icon('wifi-off', ['class' => 'size-6']) ?></span>
            <h1 id="titulo-offline" class="font-display text-heading-md text-text">Sem conexão</h1>
            <p class="mt-2 mb-6 text-caption text-muted">Não foi possível falar com o servidor. Confira a internet do aparelho e tente de novo.</p>

            <?= component('button', [
                'label' => 'Tentar de novo',
                // Vazio: recarrega a própria página que falhou (o endereço continua
                // o dela; o service worker só trocou a resposta).
                'href' => '',
                'size' => 'lg',
                'icon' => 'refresh-cw',
                'class' => 'w-full',
            ]) ?>
        </section>
    </main>
<?php include APPPATH . 'views/entrada/fim.php'; ?>
