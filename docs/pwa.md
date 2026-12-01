# Aplicativo instalável (PWA)

O painel e a área do cliente podem ser instalados como aplicativos no celular e no computador: ganham um ícone na tela inicial (ou no menu do sistema) e abrem numa janela própria, sem a barra do navegador. São dois aplicativos separados:

| Aplicativo | Abre em | Nome |
| --- | --- | --- |
| Painel | `index.php` (vai para o login se não houver sessão) | o "Nome do sistema" das Configurações |
| Área do cliente | `index.php/mine` | "<Nome do sistema> — Área do cliente" |

Não precisa configurar nada: basta o Map-OS estar em **HTTPS** (o navegador só instala e só registra o service worker em HTTPS ou em `localhost`). Funciona na raiz do domínio ou numa subpasta, com ou sem o `index.php` na URL.

## Como instalar

- **Chrome e Edge (Windows, macOS, Linux, Android):** menu do usuário › **Instalar aplicativo** (aparece quando o navegador permite), ou o ícone de instalar na barra de endereço. No Android também aparece em ⋮ › **Instalar app**.
- **Safari no iPhone/iPad:** botão Compartilhar › **Adicionar à Tela de Início**.
- **Safari no macOS:** Arquivo › **Adicionar ao Dock**.

Para remover, desinstale como qualquer aplicativo (ou, no Chrome, ⋮ › Desinstalar dentro da janela do aplicativo).

## O que funciona sem internet

Nada do sistema funciona sem conexão com o servidor: as telas mostram dados do banco. Quando a rede cai, o aplicativo mostra a página **Sem conexão** com o botão **Tentar de novo**, em vez da tela de erro do navegador.

O service worker guarda no aparelho **só** essa página e os arquivos dela (CSS, ícones e fundo). Nenhuma tela do painel ou da área do cliente vai para o cache: elas trazem dados de clientes, que não podem ficar no aparelho depois do logout. Formulários, AJAX, downloads e a API passam direto pelo service worker, sem cache.

## Como funciona

| Endereço | O que é |
| --- | --- |
| `index.php/pwa/manifest/painel` e `.../cliente` | Web App Manifest de cada aplicativo (nome, ícones, cores, URL inicial e escopo) |
| `index.php/pwa/sw` | Service worker (`assets/js/pwa/sw.js` com a configuração da instalação na frente). Vai com `Service-Worker-Allowed`, que permite controlar a instalação inteira mesmo o script estando em `index.php/pwa/` |
| `index.php/pwa/offline` | Página "Sem conexão" |

- O controller `Pwa` é público (não estende `MY_Controller`) e não abre sessão: o navegador busca o manifest e o service worker sem cookie. Ele não lê nem devolve dados de usuários ou clientes, só o nome do sistema.
- As tags ficam em `application/views/tema/pwa.php`, incluído no layout do painel, nas telas de entrada (login, 2FA, recuperação de senha) e na área do cliente. O módulo `assets/js/modules/pwa/registrar.js` registra o service worker e controla o item **Instalar aplicativo** do menu do usuário.
- A cada atualização do Map-OS a versão muda o service worker, e o navegador instala o novo e apaga o cache da versão anterior.

## Ícones

Os ícones são o logo do `DESIGN.md` (o quadrado laranja com a chave) e saem do build: `npm run build:pwa` (parte do `npm run build`) lê as cores de `assets/src/tokens.css` e a chave do Lucide e gera `assets/img/pwa/` (ícones 192, 512, *maskable* 512, `apple-touch-icon` 180, SVG e `cores.json`). A pasta é commitada; quem instala não precisa de Node.

## Servidor web

Nada a fazer: tudo passa pelo `index.php` e por `assets/`, as duas únicas coisas que o servidor entrega ([servidor-web.md](servidor-web.md)). A CSP (`default-src 'self'`) já permite o manifest e o service worker da própria instalação.
