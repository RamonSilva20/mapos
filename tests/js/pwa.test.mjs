// Aplicativo instalável (docs/pwa.md): service worker (assets/js/pwa/sw.js),
// registro e botão de instalar (assets/js/modules/pwa/registrar.js) e as cores
// geradas por scripts/build-pwa.mjs.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';

import { ligarInstalacao, mostrarBotoes, registrarServiceWorker } from '../../assets/js/modules/pwa/registrar.js';
import { lerCores } from '../../scripts/build-pwa.mjs';

const ORIGEM = 'https://empresa.com.br';
const CONFIG = {
  versao: '6.0.0',
  offline: '/mapos/index.php/pwa/offline',
  precache: ['/mapos/index.php/pwa/offline', '/mapos/assets/dist/app.css?v=6.0.0', '/mapos/assets/vendor/lucide/sprite.svg'],
};

/** Carrega o sw.js num contexto falso de service worker. */
function carregarServiceWorker({ rede = async () => new Response('rede'), cachesIniciais = {} } = {}) {
  const ouvintes = {};
  const armazem = new Map(Object.entries(cachesIniciais).map(([nome, itens]) => [nome, new Map(Object.entries(itens))]));
  const chave = (url) => {
    const endereco = new URL(typeof url === 'string' ? url : url.url, `${ORIGEM}/mapos/index.php/pwa/sw`);
    return endereco.pathname + endereco.search;
  };

  const caches = {
    async open(nome) {
      if (!armazem.has(nome)) {
        armazem.set(nome, new Map());
      }
      const itens = armazem.get(nome);
      return {
        async add(url) {
          itens.set(chave(url), new Response(`cache:${chave(url)}`));
        },
        async match(url) {
          return itens.get(chave(url));
        },
      };
    },
    async keys() {
      return [...armazem.keys()];
    },
    async delete(nome) {
      return armazem.delete(nome);
    },
  };

  const self = {
    MAPOS_PWA: CONFIG,
    location: new URL(`${ORIGEM}/mapos/index.php/pwa/sw?v=6.0.0`),
    addEventListener: (tipo, funcao) => {
      ouvintes[tipo] = funcao;
    },
    skipWaiting: async () => {},
    clients: { claim: async () => {} },
  };

  const contexto = vm.createContext({ self, caches, fetch: rede, Response, URL, Promise, console });
  vm.runInContext(readFileSync(new URL('../../assets/js/pwa/sw.js', import.meta.url), 'utf8'), contexto);

  async function disparar(tipo, dados = {}) {
    let resposta;
    let espera = Promise.resolve();
    ouvintes[tipo]({
      ...dados,
      respondWith: (promessa) => {
        resposta = promessa;
      },
      waitUntil: (promessa) => {
        espera = promessa;
      },
    });
    await espera;
    return resposta === undefined ? undefined : await resposta;
  }

  return { disparar, armazem };
}

function requisicao(caminho, { method = 'GET', mode = 'no-cors' } = {}) {
  return { url: `${ORIGEM}${caminho}`, method, mode };
}

test('sw: a instalação guarda só a página offline e os arquivos dela', async () => {
  const { disparar, armazem } = carregarServiceWorker();
  await disparar('install');

  assert.deepEqual([...armazem.keys()], ['mapos-pwa-6.0.0']);
  assert.deepEqual([...armazem.get('mapos-pwa-6.0.0').keys()].sort(), [...CONFIG.precache].sort());
});

test('sw: navegação vai para a rede e não é guardada', async () => {
  const { disparar, armazem } = carregarServiceWorker({ rede: async () => new Response('tela da OS') });
  await disparar('install');

  const resposta = await disparar('fetch', { request: requisicao('/mapos/index.php/os/visualizar/1', { mode: 'navigate' }) });

  assert.equal(await resposta.text(), 'tela da OS');
  assert.ok(![...armazem.get('mapos-pwa-6.0.0').keys()].some((url) => url.includes('/os/')), 'Tela com dados não vai para o cache.');
});

test('sw: sem rede, a navegação recebe a página offline', async () => {
  const { disparar } = carregarServiceWorker({
    rede: async () => {
      throw new TypeError('Failed to fetch');
    },
  });
  await disparar('install').catch(() => {});

  const resposta = await disparar('fetch', { request: requisicao('/mapos/index.php/mapos', { mode: 'navigate' }) });
  assert.equal(await resposta.text(), 'cache:/mapos/index.php/pwa/offline');
});

test('sw: POST, AJAX, API e outros arquivos passam direto', async () => {
  const { disparar } = carregarServiceWorker();

  for (const pedido of [
    requisicao('/mapos/index.php/login/verificarLogin', { method: 'POST', mode: 'navigate' }),
    requisicao('/mapos/index.php/os/adicionarProduto', { method: 'POST', mode: 'cors' }),
    requisicao('/mapos/index.php/api/v1/os', { mode: 'cors' }),
    requisicao('/mapos/assets/js/app.js?v=6.0.0'),
    requisicao('/mapos/index.php/arquivos/download/3'),
  ]) {
    assert.equal(await disparar('fetch', { request: pedido }), undefined, `${pedido.method} ${pedido.url}`);
  }
});

test('sw: arquivo da página offline vem do cache só sem rede', async () => {
  let online = true;
  const { disparar } = carregarServiceWorker({
    rede: async () => {
      if (!online) {
        throw new TypeError('offline');
      }
      return new Response('css da rede');
    },
  });
  await disparar('install');

  const css = requisicao('/mapos/assets/dist/app.css?v=6.0.0');
  assert.equal(await (await disparar('fetch', { request: css })).text(), 'css da rede');
  online = false;
  assert.equal(await (await disparar('fetch', { request: css })).text(), 'cache:/mapos/assets/dist/app.css?v=6.0.0');
});

test('sw: a ativação apaga só os caches de versões antigas do Map-OS', async () => {
  const { disparar, armazem } = carregarServiceWorker({
    cachesIniciais: { 'mapos-pwa-5.4.0': {}, 'mapos-pwa-6.0.0': {}, 'outro-app': {} },
  });
  await disparar('activate');

  assert.deepEqual([...armazem.keys()].sort(), ['mapos-pwa-6.0.0', 'outro-app']);
});

test('registrar: usa a URL e o escopo do <link>', async () => {
  const chamadas = [];
  const navegador = { serviceWorker: { register: async (url, opcoes) => chamadas.push([url, opcoes]) } };

  await registrarServiceWorker(navegador, '/mapos/index.php/pwa/sw?v=6', '/mapos/');
  assert.deepEqual(chamadas, [['/mapos/index.php/pwa/sw?v=6', { scope: '/mapos/' }]]);
});

test('registrar: sem suporte ou com falha não quebra a página', async () => {
  assert.equal(await registrarServiceWorker({}, '/sw', '/'), null);
  assert.equal(await registrarServiceWorker(undefined, '/sw', '/'), null);
  const falha = { serviceWorker: { register: async () => { throw new DOMException('SecurityError'); } } };
  assert.equal(await registrarServiceWorker(falha, '/sw', '/'), null);
});

function botaoFalso() {
  const classes = new Set(['hidden']);
  return {
    classList: { toggle: (nome, ligado) => (ligado ? classes.add(nome) : classes.delete(nome)) },
    visivel: () => classes.has('flex') && !classes.has('hidden'),
    closest: function (seletor) {
      return seletor === '[data-pwa-instalar]' ? this : null;
    },
  };
}

test('instalar: o botão só aparece quando o navegador oferece e some depois', async () => {
  const ouvintes = {};
  const botao = botaoFalso();
  const janela = { addEventListener: (tipo, f) => (ouvintes[tipo] = f) };
  const documento = { querySelectorAll: () => [botao], addEventListener: (tipo, f) => (ouvintes[`doc:${tipo}`] = f) };
  ligarInstalacao(janela, documento);

  assert.equal(botao.visivel(), false);
  await ouvintes['doc:click']({ target: botao });
  assert.equal(botao.visivel(), false, 'Sem o aviso do navegador, clicar não faz nada.');

  let pediu = 0;
  let cancelado = false;
  ouvintes.beforeinstallprompt({ preventDefault: () => (cancelado = true), prompt: async () => pediu++, userChoice: Promise.resolve({ outcome: 'accepted' }) });
  assert.ok(cancelado, 'Segura o banner automático para usar o botão do menu.');
  assert.equal(botao.visivel(), true);

  await ouvintes['doc:click']({ target: botao });
  assert.equal(pediu, 1);
  assert.equal(botao.visivel(), false);

  await ouvintes['doc:click']({ target: botao });
  assert.equal(pediu, 1, 'O pedido do navegador só vale uma vez.');
});

test('instalar: appinstalled esconde o botão', () => {
  const ouvintes = {};
  const botao = botaoFalso();
  ligarInstalacao({ addEventListener: (t, f) => (ouvintes[t] = f) }, { querySelectorAll: () => [botao], addEventListener() {} });

  mostrarBotoes([botao], true);
  ouvintes.appinstalled();
  assert.equal(botao.visivel(), false);
});

test('build-pwa: cores.json bate com o tema padrão de tokens.css', () => {
  const tokens = readFileSync(new URL('../../assets/src/tokens.css', import.meta.url), 'utf8');
  const gerado = JSON.parse(readFileSync(new URL('../../assets/img/pwa/cores.json', import.meta.url), 'utf8'));
  const cores = lerCores(tokens);

  assert.equal(cores.primary, '#f37338', 'O ícone usa o laranja da marca, não a cor de um tema.');
  assert.deepEqual(gerado, { theme_color: cores.canvas_dark, background_color: cores.canvas_dark }, 'Rode npm run build:pwa.');
});
