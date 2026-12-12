/**
 * Fotos do checklist em preenchimento: envia ao escolher o arquivo e exclui
 * por botão, sem recarregar a página (as respostas ainda não salvas ficam
 * como estão).
 *
 * Uso na view: <div data-module="checklists/fotos"
 *                   data-checklist="ID" data-url-enviar="..." data-url-excluir="...">
 * Cada lugar de fotos é um [data-fotos][data-fotos-item="ID da pergunta"] (vazio
 * = fotos gerais) com um <input data-foto-input> e botões [data-foto-excluir="ID da foto"].
 * O servidor devolve o HTML novo do contêiner em `html`, inclusive nos erros 422
 * (quando parte das fotos entrou).
 */
import { ErroHttp, post } from '../../lib/http.js';
import { mostrarToast } from '../../lib/toast.js';

export default function iniciar(raiz, {
    enviar = post,
    avisar = (mensagem, variante) => mostrarToast({ mensagem, variante }),
    confirmar = (texto) => window.confirm(texto),
} = {}) {
    const { checklist, urlEnviar, urlExcluir } = raiz.dataset;

    if (!checklist || !urlEnviar || !urlExcluir) {
        return;
    }

    const aviso = avisar;

    const trocar = (zona, corpo) => {
        if (typeof corpo?.html === 'string') {
            zona.innerHTML = corpo.html;
        }
    };

    const ocupado = (zona, valor) => {
        zona.setAttribute('aria-busy', valor ? 'true' : 'false');
        zona.querySelectorAll('input, button').forEach((campo) => {
            campo.disabled = valor;
        });
    };

    async function chamar(zona, url, dados, sucesso) {
        ocupado(zona, true);

        try {
            const resposta = await enviar(url, dados);
            trocar(zona, resposta);
            aviso(resposta?.message ?? sucesso, 'success');
        } catch (erro) {
            if (erro instanceof ErroHttp) {
                trocar(zona, erro.corpo);
                aviso(erro.message, 'danger');
            } else {
                aviso('Não foi possível concluir. Verifique a conexão e tente de novo.', 'danger');
            }
        } finally {
            // Quando o HTML foi trocado, os campos novos já nascem habilitados.
            if (zona.isConnected) {
                ocupado(zona, false);
            }
        }
    }

    raiz.addEventListener('change', (evento) => {
        const campo = evento.target;
        if (!campo.matches?.('[data-foto-input]') || campo.files.length === 0) {
            return;
        }

        const zona = campo.closest('[data-fotos]');
        const dados = new FormData();
        dados.set('id', checklist);
        dados.set('idItem', zona.dataset.fotosItem ?? '');
        [...campo.files].forEach((arquivo) => dados.append('fotos[]', arquivo));

        chamar(zona, urlEnviar, dados, 'Fotos enviadas.');
    });

    raiz.addEventListener('click', (evento) => {
        const botao = evento.target.closest?.('[data-foto-excluir]');
        if (!botao) {
            return;
        }

        if (!confirmar('Excluir esta foto? Essa ação não pode ser desfeita.')) {
            return;
        }

        const zona = botao.closest('[data-fotos]');
        const dados = new FormData();
        dados.set('id', checklist);
        dados.set('idAnexo', botao.dataset.fotoExcluir);

        chamar(zona, urlExcluir, dados, 'Foto excluída.');
    });
}
