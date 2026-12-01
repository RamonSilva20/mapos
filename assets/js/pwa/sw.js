// Service worker do Map-OS (docs/pwa.md).
//
// Servido por index.php/pwa/sw (controller Pwa), que põe na frente deste
// arquivo a configuração da instalação:
//
//     self.MAPOS_PWA = { versao, offline, precache: [caminhos] };
//
// Ele existe só para o aplicativo instalado não cair na tela de erro do
// navegador quando a rede cai. Regras:
// - Só a página offline e os arquivos dela (CSS, sprite de ícones, fundo) vão
//   para o cache, na instalação. Nenhuma página do sistema é guardada: o
//   painel e a área do cliente mostram dados de clientes, que não podem
//   ficar no aparelho depois do logout.
// - Navegação (GET de uma página): sempre a rede; se a rede falhar, a página
//   offline do cache.
// - Os arquivos da página offline: a rede e, sem rede, o cache.
// - Todo o resto (POST, AJAX, downloads, API, outros assets) passa direto,
//   sem o service worker tocar.
//
// Script clássico (não módulo): é o que todos os navegadores aceitam para
// service worker.

const config = self.MAPOS_PWA || { versao: '0', offline: '', precache: [] };
const PREFIXO = 'mapos-pwa-';
const CACHE = PREFIXO + config.versao;

function caminho(url) {
  const endereco = new URL(url, self.location.href);
  return endereco.origin === self.location.origin ? endereco.pathname + endereco.search : null;
}

function ehNavegacao(requisicao) {
  return requisicao.method === 'GET' && requisicao.mode === 'navigate';
}

function ehArquivoDaPaginaOffline(requisicao) {
  return requisicao.method === 'GET' && config.precache.includes(caminho(requisicao.url));
}

async function instalar() {
  const cache = await caches.open(CACHE);
  // A página offline é obrigatória; sem ela a instalação falha e o navegador
  // tenta de novo depois. Os arquivos dela são opcionais.
  await cache.add(config.offline);
  await Promise.allSettled(config.precache.filter((url) => url !== config.offline).map((url) => cache.add(url)));
}

async function ativar() {
  const nomes = await caches.keys();
  await Promise.all(nomes.filter((nome) => nome.startsWith(PREFIXO) && nome !== CACHE).map((nome) => caches.delete(nome)));
  await self.clients.claim();
}

async function navegar(requisicao) {
  try {
    return await fetch(requisicao);
  } catch {
    const cache = await caches.open(CACHE);
    return (await cache.match(config.offline)) || Response.error();
  }
}

async function arquivoDaPaginaOffline(requisicao) {
  try {
    return await fetch(requisicao);
  } catch {
    const cache = await caches.open(CACHE);
    return (await cache.match(requisicao)) || Response.error();
  }
}

self.addEventListener('install', (evento) => {
  evento.waitUntil(instalar().then(() => self.skipWaiting()));
});

self.addEventListener('activate', (evento) => {
  evento.waitUntil(ativar());
});

self.addEventListener('fetch', (evento) => {
  const requisicao = evento.request;

  if (ehNavegacao(requisicao)) {
    evento.respondWith(navegar(requisicao));
  } else if (ehArquivoDaPaginaOffline(requisicao)) {
    evento.respondWith(arquivoDaPaginaOffline(requisicao));
  }
});
