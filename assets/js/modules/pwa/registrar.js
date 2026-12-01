// Aplicativo instalável (docs/pwa.md).
//
// Anexado ao <link rel="manifest"> do <head> (views/tema/pwa.php), que traz:
// - data-sw: URL do service worker (index.php/pwa/sw?v=<versão>);
// - data-escopo: raiz da instalação ("/" ou "/mapos/").
//
// Registra o service worker e liga os botões [data-pwa-instalar] (item
// "Instalar aplicativo" do menu do usuário): eles começam escondidos e só
// aparecem quando o navegador avisa que dá para instalar (beforeinstallprompt).
// Somem de novo depois de instalado. No iOS o evento não existe; lá a
// instalação é pelo "Adicionar à Tela de Início" do Safari.

const ESCONDIDO = 'hidden';
const VISIVEL = 'flex';

export function mostrarBotoes(botoes, visivel) {
    for (const botao of botoes) {
        botao.classList.toggle(ESCONDIDO, !visivel);
        botao.classList.toggle(VISIVEL, visivel);
    }
}

export async function registrarServiceWorker(navegador, url, escopo) {
    if (!url || !navegador?.serviceWorker?.register) {
        return null;
    }

    try {
        return await navegador.serviceWorker.register(url, { scope: escopo || undefined });
    } catch {
        // Sem HTTPS (fora de localhost), em janela anônima com restrições ou
        // com o service worker bloqueado: o sistema segue funcionando, só não
        // fica instalável/offline.
        return null;
    }
}

export function ligarInstalacao(janela, documento) {
    let pedido = null;
    const botoes = () => documento.querySelectorAll('[data-pwa-instalar]');

    janela.addEventListener('beforeinstallprompt', (evento) => {
        evento.preventDefault();
        pedido = evento;
        mostrarBotoes(botoes(), true);
    });

    janela.addEventListener('appinstalled', () => {
        pedido = null;
        mostrarBotoes(botoes(), false);
    });

    documento.addEventListener('click', async (evento) => {
        const botao = evento.target.closest?.('[data-pwa-instalar]');
        if (!botao || !pedido) {
            return;
        }

        // O pedido do navegador só serve uma vez: aceito ou recusado, o botão
        // some e só volta se o navegador oferecer de novo.
        const atual = pedido;
        pedido = null;
        mostrarBotoes(botoes(), false);
        await atual.prompt();
    });
}

export default function iniciar(elemento) {
    ligarInstalacao(window, document);
    registrarServiceWorker(navigator, elemento.dataset.sw, elemento.dataset.escopo);
}
