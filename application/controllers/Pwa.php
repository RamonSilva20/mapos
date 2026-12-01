<?php

if (! defined('BASEPATH')) {
    exit('No direct script access allowed');
}

/**
 * Aplicativo instalável (PWA): manifest, service worker e página offline.
 *
 * Não estende MY_Controller: o navegador busca o manifest e o service worker
 * sem a sessão de login (inclusive na tela de login e na área do cliente).
 * Nada aqui lê ou devolve dados de usuário ou cliente, só o nome do sistema.
 * Estas requisições não abrem sessão (config/autoload.php), para não gravar
 * uma linha em ci_sessions a cada busca do manifest.
 *
 * Rotas: pwa/manifest/painel, pwa/manifest/cliente, pwa/sw e pwa/offline.
 * Ver docs/pwa.md.
 */
class Pwa extends CI_Controller
{
    public function manifest($contexto = 'painel')
    {
        if (! pwaContextoValido($contexto)) {
            show_404();
        }

        $manifest = pwaManifest((string) $contexto, $this->nomeDoSistema(), 'site_url', base_url(), pwaCores(FCPATH));

        $this->output
            ->set_content_type('application/manifest+json', 'utf-8')
            ->set_header('Cache-Control: no-cache')
            ->set_output(json_encode($manifest, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    /**
     * O service worker sai por aqui (e não direto de assets/) para levar o
     * cabeçalho Service-Worker-Allowed: com ele o script, que mora em
     * index.php/pwa/sw, pode controlar a instalação inteira.
     */
    public function sw()
    {
        $codigo = (string) file_get_contents(FCPATH . 'assets/js/pwa/sw.js');
        $versao = (string) config_item('app_version');

        $this->output
            ->set_content_type('text/javascript', 'utf-8')
            ->set_header('Cache-Control: no-cache')
            ->set_header('Service-Worker-Allowed: ' . pwaEscopo(base_url()))
            ->set_output(pwaServiceWorker($codigo, [
                'versao' => $versao,
                'offline' => pwaCaminho(site_url('pwa/offline')),
                'precache' => [
                    pwaCaminho(site_url('pwa/offline')),
                    pwaCaminho(assetUrl('assets/dist/app.css')),
                    pwaCaminho(base_url('assets/vendor/lucide/sprite.svg')),
                    pwaCaminho(base_url('assets/img/entrada/estrelas.svg')),
                    pwaCaminho(base_url('assets/img/favicon.png')),
                ],
            ]));
    }

    /** Página mostrada pelo service worker quando a rede cai. */
    public function offline()
    {
        $this->output->set_header('Cache-Control: no-cache');
        $this->load->view('pwa/offline');
    }

    /**
     * Nome do sistema das Configurações (o mesmo do título do painel), ou o
     * APP_NAME do .env, ou Map-OS.
     */
    private function nomeDoSistema(): string
    {
        $linha = null;
        if ($this->db->table_exists('configuracoes')) {
            $linha = $this->db->select('valor')->where('config', 'app_name')->limit(1)->get('configuracoes')->row();
        }

        $nome = trim((string) ($linha->valor ?? ''));

        return $nome !== '' ? $nome : ((string) config_item('app_name') ?: 'Map-OS');
    }
}
