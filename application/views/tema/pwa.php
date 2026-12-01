<?php
/**
 * Tags do aplicativo instalável no <head> (docs/pwa.md): o manifest do
 * contexto, o service worker (módulo pwa/registrar, ligado ao próprio
 * <link rel="manifest">), a cor da barra e o ícone do iOS.
 *
 * Incluído por tema/topo.php (painel), entrada/inicio.php (logins) e
 * conecte/template.php (área do cliente):
 *
 *     $pwaContexto = 'painel'; // ou 'cliente'
 *     $pwaNomeSistema = $nomeSistema;
 *     include APPPATH . 'views/tema/pwa.php';
 *
 * @var string $pwaContexto
 * @var string $pwaNomeSistema
 */
if (! pwaContextoValido($pwaContexto ?? null)) {
    throw new InvalidArgumentException('views/tema/pwa.php: $pwaContexto deve ser painel ou cliente.');
}

$pwaCoresDoTema = pwaCores(FCPATH);
$pwaUrlSw = site_url('pwa/sw') . '?v=' . rawurlencode((string) config_item('app_version'));
?>
<link rel="manifest" href="<?= e(site_url('pwa/manifest/' . $pwaContexto)) ?>" <?= js_module('pwa/registrar') ?> data-sw="<?= e($pwaUrlSw) ?>" data-escopo="<?= e(pwaEscopo(base_url())) ?>">
<?php if (isset($pwaCoresDoTema['theme_color'])) { ?>
<meta name="theme-color" content="<?= e($pwaCoresDoTema['theme_color']) ?>">
<?php } ?>
<link rel="apple-touch-icon" href="<?= e(base_url(PWA_PASTA . 'apple-touch-icon.png')) ?>">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="<?= e($pwaContexto === 'painel' ? (trim((string) ($pwaNomeSistema ?? '')) ?: 'Map-OS') : 'Área do cliente') ?>">
