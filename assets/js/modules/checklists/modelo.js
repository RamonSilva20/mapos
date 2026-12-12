/**
 * Formulário do modelo de checklist: adiciona e remove perguntas e mostra o
 * campo de opções só nos tipos de seleção.
 *
 * Uso na view: <div data-module="checklists/modelo"> com
 *   [data-modelo-linhas]    contêiner das perguntas
 *   [data-modelo-modelo]    <template> de uma pergunta nova (índice __I__)
 *   [data-modelo-adicionar] botão de adicionar
 *   [data-modelo-remover]   botão de remover, dentro de cada [data-modelo-linha]
 *   [data-modelo-tipo]      <select> do tipo de resposta
 *   [data-modelo-opcoes]    bloco das opções, escondido fora dos tipos de seleção
 */
const TIPOS_COM_OPCOES = ['selecao_unica', 'selecao_multipla'];

/** Só os tipos de seleção têm o campo de opções. */
export const tipoTemOpcoes = (tipo) => TIPOS_COM_OPCOES.includes(tipo);

/** Próximo índice dos nomes itens[n][...]: um a mais que o maior que existe, mesmo com buracos. */
export function proximoIndice(nomes) {
    let maior = -1;
    for (const nome of nomes) {
        const encontrado = /^itens\[(\d+)\]/.exec(nome);
        if (encontrado) {
            maior = Math.max(maior, Number(encontrado[1]));
        }
    }

    return maior + 1;
}

/** Próximo número de ordem: um a mais que o maior valor digitado (vazio ou inválido conta 0). */
export function proximaOrdem(valores) {
    let maior = 0;
    for (const valor of valores) {
        maior = Math.max(maior, Number(valor) || 0);
    }

    return maior + 1;
}

/** Troca o marcador __I__ do <template> pelo índice da pergunta nova. */
export const trocarMarcador = (valor, indice) => valor.replaceAll('__I__', String(indice));

export default function iniciar(raiz) {
    const contêiner = raiz.querySelector('[data-modelo-linhas]');
    const modelo = raiz.querySelector('[data-modelo-modelo]');
    const adicionar = raiz.querySelector('[data-modelo-adicionar]');

    if (!contêiner || !modelo || !adicionar) {
        return;
    }

    const linhas = () => [...contêiner.querySelectorAll('[data-modelo-linha]')];

    const indiceNovo = () => proximoIndice([...contêiner.querySelectorAll('[name^="itens["]')].map((campo) => campo.name));
    const ordemNova = () => proximaOrdem([...contêiner.querySelectorAll('input[name$="[ordem]"]')].map((campo) => campo.value));

    const ajustarOpcoes = (linha) => {
        const tipo = linha.querySelector('[data-modelo-tipo]');
        const opcoes = linha.querySelector('[data-modelo-opcoes]');
        if (tipo && opcoes) {
            opcoes.hidden = !tipoTemOpcoes(tipo.value);
        }
    };

    adicionar.addEventListener('click', () => {
        const indice = indiceNovo();
        const fragmento = modelo.content.cloneNode(true);
        const linha = fragmento.querySelector('[data-modelo-linha]');

        linha.querySelectorAll('[name], [id], [for], [aria-describedby]').forEach((elemento) => {
            ['name', 'id', 'for', 'aria-describedby'].forEach((atributo) => {
                const valor = elemento.getAttribute(atributo);
                if (valor && valor.includes('__I__')) {
                    elemento.setAttribute(atributo, trocarMarcador(valor, indice));
                }
            });
        });

        const ordem = linha.querySelector('input[name$="[ordem]"]');
        if (ordem) {
            ordem.value = String(ordemNova());
        }

        contêiner.appendChild(fragmento);
        ajustarOpcoes(linha);
        linha.querySelector('input[name$="[nome]"]')?.focus();
    });

    contêiner.addEventListener('click', (evento) => {
        const botao = evento.target.closest('[data-modelo-remover]');
        if (!botao) {
            return;
        }

        const linha = botao.closest('[data-modelo-linha]');
        // Sempre fica uma pergunta: o servidor exige pelo menos uma.
        if (linha && linhas().length > 1) {
            linha.remove();
        }
    });

    contêiner.addEventListener('change', (evento) => {
        if (evento.target.matches('[data-modelo-tipo]')) {
            ajustarOpcoes(evento.target.closest('[data-modelo-linha]'));
        }
    });
}
