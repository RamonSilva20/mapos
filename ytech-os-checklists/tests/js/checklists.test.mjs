// Módulos JS dos checklists (Ytech-OS): formulário do modelo e fotos.
// Rodam com o runner nativo do Node: npm run test:js
import test from 'node:test';
import assert from 'node:assert/strict';

import { ErroHttp } from '../../assets/js/lib/http.js';
import iniciarFotos from '../../assets/js/modules/checklists/fotos.js';
import { proximaOrdem, proximoIndice, tipoTemOpcoes, trocarMarcador } from '../../assets/js/modules/checklists/modelo.js';

// --- Formulário do modelo ---------------------------------------------------

test('só os tipos de seleção mostram o campo de opções', () => {
    assert.equal(tipoTemOpcoes('selecao_unica'), true);
    assert.equal(tipoTemOpcoes('selecao_multipla'), true);
    for (const tipo of ['conformidade', 'boolean', 'texto', 'numero', '', undefined]) {
        assert.equal(tipoTemOpcoes(tipo), false, `não deveria mostrar opções para ${tipo}`);
    }
});

test('próximo índice da pergunta passa do maior existente, mesmo com buracos', () => {
    assert.equal(proximoIndice([]), 0);
    assert.equal(proximoIndice(['itens[0][nome]', 'itens[1][tipo]']), 2);
    assert.equal(proximoIndice(['itens[0][nome]', 'itens[7][nome]', 'itens[3][nome]']), 8);
    assert.equal(proximoIndice(['nomeModelo', 'etapa', 'itens[__I__][nome]']), 0, 'ignora o que não é índice numérico');
});

test('próxima ordem é a maior digitada mais um', () => {
    assert.equal(proximaOrdem([]), 1);
    assert.equal(proximaOrdem(['1', '2', '3']), 4);
    assert.equal(proximaOrdem(['5', '', 'abc', '2']), 6);
    assert.equal(proximaOrdem(['0', '-4']), 1);
});

test('o marcador do template é trocado em todas as ocorrências', () => {
    assert.equal(trocarMarcador('itens[__I__][nome]', 4), 'itens[4][nome]');
    assert.equal(trocarMarcador('item-__I__-nome item-__I__-ajuda', 12), 'item-12-nome item-12-ajuda');
    assert.equal(trocarMarcador('sem marcador', 3), 'sem marcador');
});

// --- Fotos ------------------------------------------------------------------

function ambiente({ dataset = { checklist: '77', urlEnviar: '/checklists/enviarFoto', urlExcluir: '/checklists/excluirFoto' }, resposta, confirma = true } = {}) {
    const ouvintes = {};
    const chamadas = { envios: [], avisos: [], confirmacoes: [] };
    const ocupacoes = [];

    const campo = { disabled: false };
    const zona = {
        dataset: { fotosItem: '12' },
        innerHTML: '<p>antes</p>',
        isConnected: true,
        setAttribute: (nome, valor) => ocupacoes.push([nome, valor]),
        querySelectorAll: () => [campo],
    };
    const raiz = {
        dataset,
        addEventListener: (tipo, funcao) => {
            ouvintes[tipo] = funcao;
        },
    };

    iniciarFotos(raiz, {
        enviar: async (url, dados) => {
            chamadas.envios.push({ url, dados, campoDesabilitadoDuranteOEnvio: campo.disabled });
            if (resposta instanceof Error) {
                throw resposta;
            }

            return resposta;
        },
        avisar: (mensagem, variante) => chamadas.avisos.push([mensagem, variante]),
        confirmar: (texto) => {
            chamadas.confirmacoes.push(texto);

            return confirma;
        },
    });

    return { ouvintes, chamadas, zona, campo, ocupacoes };
}

const arquivoDeFoto = (nome = 'a.jpg') => new File(['conteudo'], nome, { type: 'image/jpeg' });

const eventoDeEscolha = (zona, arquivos) => ({
    target: { matches: (seletor) => seletor === '[data-foto-input]', files: arquivos, closest: () => zona },
});

const eventoDeExclusao = (zona, idDaFoto) => ({
    target: {
        closest: (seletor) => (seletor === '[data-foto-excluir]' ? { dataset: { fotoExcluir: idDaFoto }, closest: () => zona } : null),
    },
});

test('sem os atributos data-*, o módulo não liga nada', () => {
    const { ouvintes } = ambiente({ dataset: {} });

    assert.deepEqual(Object.keys(ouvintes), []);
});

test('escolher fotos envia o checklist, a pergunta e os arquivos, e troca o HTML da zona', async () => {
    const ambienteDeTeste = ambiente({ resposta: { result: true, message: '2 fotos enviadas.', html: '<p>depois</p>' } });
    const { ouvintes, chamadas, zona } = ambienteDeTeste;

    await ouvintes.change(eventoDeEscolha(zona, [arquivoDeFoto('a.jpg'), arquivoDeFoto('b.jpg')]));

    assert.equal(chamadas.envios.length, 1);
    const { url, dados, campoDesabilitadoDuranteOEnvio } = chamadas.envios[0];
    assert.equal(url, '/checklists/enviarFoto');
    assert.equal(dados.get('id'), '77');
    assert.equal(dados.get('idItem'), '12');
    assert.deepEqual(dados.getAll('fotos[]').map((arquivo) => arquivo.name), ['a.jpg', 'b.jpg']);
    assert.equal(campoDesabilitadoDuranteOEnvio, true, 'campos travados durante o envio');
    assert.equal(zona.innerHTML, '<p>depois</p>');
    assert.deepEqual(chamadas.avisos, [['2 fotos enviadas.', 'success']]);
});

test('fotos gerais saem com idItem vazio', async () => {
    const { ouvintes, chamadas, zona } = ambiente({ resposta: { html: '<p>x</p>' } });
    zona.dataset = {};

    await ouvintes.change(eventoDeEscolha(zona, [arquivoDeFoto()]));

    assert.equal(chamadas.envios[0].dados.get('idItem'), '');
});

test('escolher nenhum arquivo, ou outro campo, não envia nada', async () => {
    const { ouvintes, chamadas, zona } = ambiente({ resposta: {} });

    await ouvintes.change(eventoDeEscolha(zona, []));
    await ouvintes.change({ target: { matches: () => false, files: [arquivoDeFoto()], closest: () => zona } });

    assert.equal(chamadas.envios.length, 0);
});

test('erro 422 com parte das fotos aceitas ainda atualiza a zona e avisa o motivo', async () => {
    const erro = new ErroHttp(422, 'b.jpg: o conteúdo não é uma imagem.', { html: '<p>só a primeira entrou</p>' });
    const { ouvintes, chamadas, zona, campo } = ambiente({ resposta: erro });

    await ouvintes.change(eventoDeEscolha(zona, [arquivoDeFoto()]));

    assert.equal(zona.innerHTML, '<p>só a primeira entrou</p>');
    assert.deepEqual(chamadas.avisos, [['b.jpg: o conteúdo não é uma imagem.', 'danger']]);
    assert.equal(campo.disabled, false, 'campos liberados depois da falha');
});

test('erro sem HTML mantém a zona como estava', async () => {
    const { ouvintes, chamadas, zona } = ambiente({ resposta: new ErroHttp(403, 'Checklist concluído não aceita novas fotos.', { result: false }) });

    await ouvintes.change(eventoDeEscolha(zona, [arquivoDeFoto()]));

    assert.equal(zona.innerHTML, '<p>antes</p>');
    assert.deepEqual(chamadas.avisos, [['Checklist concluído não aceita novas fotos.', 'danger']]);
});

test('falha de rede mostra uma mensagem genérica e libera os campos', async () => {
    const { ouvintes, chamadas, zona, campo } = ambiente({ resposta: new TypeError('Failed to fetch') });

    await ouvintes.change(eventoDeEscolha(zona, [arquivoDeFoto()]));

    assert.equal(chamadas.avisos.length, 1);
    assert.equal(chamadas.avisos[0][1], 'danger');
    assert.match(chamadas.avisos[0][0], /conexão/);
    assert.equal(campo.disabled, false);
    assert.equal(zona.innerHTML, '<p>antes</p>');
});

test('excluir foto pede confirmação e só então envia o id da foto', async () => {
    const { ouvintes, chamadas, zona } = ambiente({ resposta: { message: 'Foto excluída.', html: '<p>sem a foto</p>' } });

    await ouvintes.click(eventoDeExclusao(zona, '31'));

    assert.equal(chamadas.confirmacoes.length, 1);
    assert.equal(chamadas.envios[0].url, '/checklists/excluirFoto');
    assert.equal(chamadas.envios[0].dados.get('id'), '77');
    assert.equal(chamadas.envios[0].dados.get('idAnexo'), '31');
    assert.equal(zona.innerHTML, '<p>sem a foto</p>');
    assert.deepEqual(chamadas.avisos, [['Foto excluída.', 'success']]);
});

test('cancelar a confirmação não exclui nada', async () => {
    const { ouvintes, chamadas, zona } = ambiente({ resposta: {}, confirma: false });

    await ouvintes.click(eventoDeExclusao(zona, '31'));

    assert.equal(chamadas.envios.length, 0);
    assert.equal(zona.innerHTML, '<p>antes</p>');
});

test('clique fora de um botão de excluir é ignorado', async () => {
    const { ouvintes, chamadas, zona } = ambiente({ resposta: {} });

    await ouvintes.click({ target: { closest: () => null } });

    assert.equal(chamadas.envios.length, 0);
    assert.equal(chamadas.confirmacoes.length, 0);
    assert.equal(zona.innerHTML, '<p>antes</p>');
});
