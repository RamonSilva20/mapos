<?php

if (! defined('BASEPATH')) {
    exit('No direct script access allowed');
}

/**
 * Checklists técnicos (Ytech-OS).
 *
 * Permissões: cChecklist gerencia modelos e categorias (sem programação);
 * vChecklist vê e imprime; aChecklist inicia um checklist na OS; eChecklist
 * preenche (salva rascunho e conclui); dChecklist exclui rascunhos. Os checklists que pertencem a uma OS exigem também vOs, para
 * quem não pode ver a OS não ler dados dela por aqui.
 *
 * O preenchimento usa sempre o snapshot gravado ao iniciar (ver
 * helpers/checklist_helper.php), nunca o modelo atual.
 */
class Checklists extends MY_Controller
{
    /** Filtros da listagem de modelos, na query string (listagemFiltros()). */
    public const FILTROS = [
        'pesquisa' => 'texto',
        'categoria' => 'texto',
        'etapa' => ['qualquer', 'entrada', 'diagnostico', 'saida'],
        'situacao' => ['ativo', 'inativo'],
    ];

    public function __construct()
    {
        parent::__construct();

        $this->load->model('checklists_model');
        $this->load->helper('checklist');
        $this->data['menuChecklists'] = 'checklists';
    }

    public function index()
    {
        return $this->modelos();
    }

    // ------------------------------------------------------------------
    // Modelos
    // ------------------------------------------------------------------

    public function modelos()
    {
        if (! $this->permission->checkPermission($this->session->userdata('permissao'), 'cChecklist')) {
            return $this->semPermissao('gerenciar os modelos de checklist');
        }

        $filtros = listagemFiltros(self::FILTROS, $this->input->get());
        $offset = (int) $this->uri->segment(3);
        $total = $this->checklists_model->contarModelos($filtros);

        $this->data['filtros'] = $filtros;
        $this->data['total'] = $total;
        $this->data['results'] = $this->checklists_model->listarModelos($filtros, (int) $this->data['configuration']['per_page'], $offset);
        $this->data['paginacao'] = $this->paginacao(site_url('checklists/modelos'), $total, $offset, null, $filtros);
        $this->data['categorias'] = $this->checklists_model->categorias();
        $this->data['topbar_acao'] = ['label' => 'Novo modelo', 'icon' => 'plus', 'href' => site_url('checklists/adicionarModelo')];
        $this->data['view'] = 'checklists/modelos';

        return $this->layout();
    }

    public function adicionarModelo()
    {
        if (! $this->permission->checkPermission($this->session->userdata('permissao'), 'cChecklist')) {
            return $this->semPermissao('criar modelos de checklist');
        }

        return $this->formularioModelo(null);
    }

    public function editarModelo()
    {
        if (! $this->permission->checkPermission($this->session->userdata('permissao'), 'cChecklist')) {
            return $this->semPermissao('editar modelos de checklist');
        }

        $modelo = $this->modeloDaUrl();
        if (! $modelo) {
            $this->session->set_flashdata('error', 'Modelo não encontrado ou parâmetro inválido.');

            return redirect('checklists/modelos');
        }

        return $this->formularioModelo($modelo);
    }

    public function excluirModelo()
    {
        if (! $this->permission->checkPermission($this->session->userdata('permissao'), 'cChecklist')) {
            return $this->semPermissao('excluir modelos de checklist');
        }

        $id = $this->idDoPost();
        if ($this->input->method() !== 'post' || $id <= 0) {
            $this->session->set_flashdata('error', 'Não foi possível excluir o modelo.');

            return redirect('checklists/modelos');
        }

        if ($this->checklists_model->excluirModelo($id)) {
            log_info('Removeu um modelo de checklist. ID ' . $id);
            $this->session->set_flashdata('success', 'Modelo excluído.');
        } else {
            $this->session->set_flashdata('error', 'Este modelo já foi usado em ordens de serviço e não pode ser excluído. Desative-o para tirá-lo da lista de novos checklists.');
        }

        return redirect('checklists/modelos');
    }

    private function modeloDaUrl(): ?object
    {
        $id = $this->uri->segment(3);

        return is_numeric($id) ? $this->checklists_model->getModelo((int) $id) : null;
    }

    private function formularioModelo(?object $modelo)
    {
        $erros = [];
        $errosItens = [];
        $postado = $this->input->method() === 'post';
        $itensPost = null;

        if ($postado) {
            [$erros, $errosItens, $itensPost, $id] = $this->salvarModelo($modelo);
            if ($erros === [] && $errosItens === []) {
                $this->session->set_flashdata('success', $modelo === null ? 'Modelo criado com sucesso!' : 'Modelo atualizado.');

                return redirect('checklists/editarModelo/' . $id);
            }
        }

        $this->data['modelo'] = $modelo;
        $this->data['valores'] = [
            'nomeModelo' => $postado ? trim((string) $this->input->post('nomeModelo')) : (string) ($modelo->nomeModelo ?? ''),
            'etapa' => $postado ? (string) $this->input->post('etapa') : (string) ($modelo->etapa ?? 'qualquer'),
            'categoria' => $postado ? trim((string) $this->input->post('categoria')) : (string) ($modelo->tipoEquipamento ?? ''),
            'descricao' => $postado ? trim((string) $this->input->post('descricao')) : (string) ($modelo->descricao ?? ''),
            'ativo' => $postado ? (bool) $this->input->post('ativo') : ($modelo === null || (int) $modelo->ativo === 1),
        ];
        $this->data['itens'] = $itensPost ?? $this->itensParaATela($modelo);
        $this->data['erros'] = $erros;
        $this->data['errosItens'] = $errosItens;
        $this->data['categorias'] = $this->checklists_model->categorias(true);
        $this->data['view'] = 'checklists/formulario_modelo';

        return $this->layout();
    }

    /**
     * @return array{0: array<string, string>, 1: array<int|string, mixed>, 2: list<array<string, mixed>>, 3: int|null}
     *                                                                                                                  erros dos campos, erros dos itens, itens como a tela os mostra e id gravado
     */
    private function salvarModelo(?object $modelo): array
    {
        $erros = $this->validarFormulario('checklist_modelo');

        $categoria = trim((string) $this->input->post('categoria'));
        if ($categoria !== '' && ! isset($erros['categoria'])) {
            $nomes = array_map(static fn ($c) => (string) $c->nome, $this->checklists_model->categorias(true));
            // A categoria que o modelo já tinha continua valendo mesmo se foi desativada depois.
            if (! in_array($categoria, $nomes, true) && $categoria !== (string) ($modelo->tipoEquipamento ?? '')) {
                $erros['categoria'] = 'Escolha uma das categorias cadastradas.';
            }
        }

        $normalizado = checklistItensDoPost($this->input->post('itens'));
        $errosItens = $normalizado['erros'];
        $itensTela = array_map(static fn (array $i) => [
            'posicao' => $i['posicao'],
            'id' => $i['id'],
            'nome' => $i['nome'],
            'tipo' => $i['tipo'],
            'opcoes' => implode("\n", $i['opcoes']),
            'grupo' => (string) ($i['grupo'] ?? ''),
            'obrigatorio' => $i['obrigatorio'],
            'visivelCliente' => $i['visivelCliente'],
            'permiteFoto' => $i['permiteFoto'],
            'ordem' => $i['ordem'],
        ], $normalizado['itens']);

        if ($erros !== [] || $errosItens !== []) {
            return [$erros, $errosItens, $itensTela, null];
        }

        $id = $this->checklists_model->salvarModelo($modelo ? (int) $modelo->idChecklist : null, [
            'nome' => trim((string) $this->input->post('nomeModelo')),
            'etapa' => (string) $this->input->post('etapa'),
            'categoria' => $categoria === '' ? null : $categoria,
            'descricao' => trim((string) $this->input->post('descricao')) ?: null,
            'ativo' => (bool) $this->input->post('ativo'),
        ], $normalizado['itens']);

        if ($id === null) {
            return [['_geral' => 'Não foi possível salvar o modelo. Tente novamente.'], [], $itensTela, null];
        }

        log_info($modelo === null ? 'Criou um modelo de checklist. ID ' . $id : 'Alterou um modelo de checklist. ID ' . $id);

        return [[], [], $itensTela, $id];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function itensParaATela(?object $modelo): array
    {
        if ($modelo === null) {
            return [];
        }

        $linhas = [];
        foreach ($this->checklists_model->getItens((int) $modelo->idChecklist) as $posicao => $item) {
            $linhas[] = [
                'posicao' => $posicao,
                'id' => (int) $item['idItem'],
                'nome' => (string) $item['nomeItem'],
                'tipo' => (string) $item['tipoResposta'],
                'opcoes' => (string) ($item['opcoesResposta'] ?? ''),
                'grupo' => (string) ($item['grupo'] ?? ''),
                'obrigatorio' => (bool) $item['obrigatorio'],
                'visivelCliente' => (bool) $item['visivelCliente'],
                'permiteFoto' => (bool) ($item['permiteFoto'] ?? false),
                'ordem' => (int) $item['ordem'],
            ];
        }

        return $linhas;
    }

    // ------------------------------------------------------------------
    // Categorias de equipamento
    // ------------------------------------------------------------------

    public function categorias()
    {
        if (! $this->permission->checkPermission($this->session->userdata('permissao'), 'cChecklist')) {
            return $this->semPermissao('gerenciar as categorias de checklist');
        }

        $erro = null;
        if ($this->input->method() === 'post') {
            $nome = trim((string) $this->input->post('nome'));
            if ($nome === '') {
                $erro = 'Informe o nome da categoria.';
            } elseif (mb_strlen($nome) > 100) {
                $erro = 'Use até 100 caracteres.';
            } elseif ($this->checklists_model->adicionarCategoria($nome) === null) {
                $erro = 'Já existe uma categoria com esse nome.';
            } else {
                log_info('Criou uma categoria de checklist: ' . $nome);
                $this->session->set_flashdata('success', 'Categoria criada.');

                return redirect('checklists/categorias');
            }
        }

        $this->data['categorias'] = $this->checklists_model->categorias();
        $this->data['erro'] = $erro;
        $this->data['nomeDigitado'] = $erro === null ? '' : trim((string) $this->input->post('nome'));
        $this->data['view'] = 'checklists/categorias';

        return $this->layout();
    }

    public function alternarCategoria()
    {
        if (! $this->permission->checkPermission($this->session->userdata('permissao'), 'cChecklist')) {
            return $this->semPermissao('alterar as categorias de checklist');
        }

        $id = $this->idDoPost();
        if ($this->input->method() === 'post' && $id > 0 && $this->checklists_model->alternarCategoria($id)) {
            log_info('Alterou a situação de uma categoria de checklist. ID ' . $id);
            $this->session->set_flashdata('success', 'Situação da categoria alterada.');
        } else {
            $this->session->set_flashdata('error', 'Não foi possível alterar a categoria.');
        }

        return redirect('checklists/categorias');
    }

    // ------------------------------------------------------------------
    // Checklists de uma OS
    // ------------------------------------------------------------------

    /**
     * Tela da OS com os checklists de entrada, diagnóstico e saída, o
     * histórico de preenchimentos e o início de um novo.
     */
    public function daOs()
    {
        if (! $this->permission->checkPermission($this->session->userdata('permissao'), 'vChecklist')) {
            return $this->semPermissao('visualizar checklists');
        }
        if (! $this->permission->checkPermission($this->session->userdata('permissao'), 'vOs')) {
            return $this->semPermissao('visualizar ordens de serviço');
        }

        $os = $this->osDaUrl();
        if (! $os) {
            $this->session->set_flashdata('error', 'Ordem de serviço não encontrada ou parâmetro inválido.');

            return redirect('os');
        }

        $podeIniciar = $this->permite('aChecklist');
        $podeEditar = $this->permite('eChecklist');
        $porEtapa = array_fill_keys(array_keys(CHECKLIST_ETAPAS), []) + ['outras' => []];
        foreach ($this->checklists_model->daOs((int) $os->idOs) as $checklist) {
            // Registros do sistema antigo não têm etapa conhecida: aparecem em "outras", nunca somem da tela.
            $porEtapa[isset(CHECKLIST_ETAPAS[$checklist->etapa]) ? $checklist->etapa : 'outras'][] = $checklist;
        }

        $modelos = [];
        if ($podeIniciar) {
            foreach (array_keys(CHECKLIST_ETAPAS) as $etapa) {
                $modelos[$etapa] = $this->checklists_model->modelosDaEtapa($etapa);
            }
        }

        $this->data['os'] = $os;
        $this->data['porEtapa'] = $porEtapa;
        $this->data['modelos'] = $modelos;
        $this->data['pode'] = [
            'iniciar' => $podeIniciar,
            'editar' => $podeEditar,
            'excluir' => $this->permite('dChecklist'),
            'modelos' => $this->permite('cChecklist'),
        ];
        $this->data['view'] = 'checklists/os';

        return $this->layout();
    }

    public function iniciar()
    {
        if (! $this->permission->checkPermission($this->session->userdata('permissao'), 'aChecklist')) {
            return $this->semPermissao('iniciar checklists');
        }
        if (! $this->permission->checkPermission($this->session->userdata('permissao'), 'vOs')) {
            return $this->semPermissao('visualizar ordens de serviço');
        }

        $idOs = (int) $this->input->post('idOs');
        $etapa = (string) $this->input->post('etapa');
        $idModelo = (int) $this->input->post('idChecklist');

        $this->load->model('os_model');
        if ($this->input->method() !== 'post' || ! isset(CHECKLIST_ETAPAS[$etapa]) || $idOs <= 0 || ! $this->os_model->getById($idOs)) {
            $this->session->set_flashdata('error', 'Não foi possível iniciar o checklist.');

            return redirect($idOs > 0 ? 'checklists/daOs/' . $idOs : 'os');
        }

        $id = $this->checklists_model->iniciar(
            $idOs,
            $idModelo,
            $etapa,
            (int) $this->session->userdata('id_admin'),
            (string) $this->session->userdata('nome_admin')
        );

        if ($id === null) {
            $this->session->set_flashdata('error', 'Escolha um modelo ativo, com perguntas, para esta etapa.');

            return redirect('checklists/daOs/' . $idOs);
        }

        log_info('Iniciou o checklist de ' . CHECKLIST_ETAPAS[$etapa] . ' na OS ' . $idOs . '. ID ' . $id);

        return redirect('checklists/preencher/' . $id);
    }

    // ------------------------------------------------------------------
    // Preenchimento, visualização e impressão
    // ------------------------------------------------------------------

    /**
     * Preenche o checklist iniciado. "Salvar rascunho" grava o que foi
     * respondido e deixa continuar depois; "Concluir" exige as perguntas
     * obrigatórias e fecha o checklist, que passa a ser só de consulta.
     */
    public function preencher()
    {
        if (! $this->permission->checkPermission($this->session->userdata('permissao'), 'eChecklist')) {
            return $this->semPermissao('preencher checklists');
        }
        if (! $this->permission->checkPermission($this->session->userdata('permissao'), 'vOs')) {
            return $this->semPermissao('visualizar ordens de serviço');
        }

        $carregado = $this->preenchimentoDaUrl(false);
        if ($carregado === null) {
            $this->session->set_flashdata('error', 'Checklist não encontrado ou parâmetro inválido.');

            return redirect('os');
        }
        [$preenchimento, $snapshot] = $carregado;

        if ($preenchimento->status !== 'rascunho') {
            $this->session->set_flashdata('error', 'Este checklist já foi concluído e não pode mais ser alterado.');

            return redirect('checklists/visualizar/' . (int) $preenchimento->idOsChecklist);
        }

        $erros = [];
        $errosItens = [];
        $postado = $this->input->method() === 'post';
        $respostas = $this->respostasParaATela((int) $preenchimento->idOsChecklist);
        $observacoes = (string) ($preenchimento->observacoes ?? '');

        if ($postado) {
            $concluir = $this->input->post('acao') === 'concluir';
            $observacoes = trim((string) $this->input->post('observacoes'));
            $validado = checklistRespostasDoPost($snapshot['itens'], $this->input->post('resp'), $this->input->post('obs'), $concluir, $this->input->post('obsCliente'));
            $errosItens = $validado['erros'];

            if (mb_strlen($observacoes) > CHECKLIST_LIMITES['texto']) {
                $erros['observacoes'] = 'Use até ' . CHECKLIST_LIMITES['texto'] . ' caracteres.';
            }

            if ($errosItens === [] && $erros === []) {
                $gravou = $this->checklists_model->salvarPreenchimento(
                    (int) $preenchimento->idOsChecklist,
                    $validado['respostas'],
                    $observacoes === '' ? null : $observacoes,
                    $concluir,
                    (string) $this->session->userdata('nome_admin')
                );

                if ($gravou) {
                    log_info(($concluir ? 'Concluiu' : 'Salvou') . ' o checklist ID ' . (int) $preenchimento->idOsChecklist . ' da OS ' . (int) $preenchimento->idOs);
                    $this->session->set_flashdata('success', $concluir ? 'Checklist concluído.' : 'Rascunho salvo. Você pode continuar depois.');

                    return redirect($concluir ? 'checklists/visualizar/' . (int) $preenchimento->idOsChecklist : 'checklists/preencher/' . (int) $preenchimento->idOsChecklist);
                }

                $erros['_geral'] = 'Não foi possível salvar. Se o checklist foi concluído em outra tela, abra-o de novo.';
            }

            $respostas = $this->respostasDoPostParaATela($snapshot['itens']);
        }

        $this->data['preenchimento'] = $preenchimento;
        $this->data['snapshot'] = $snapshot;
        $this->data['respostas'] = $respostas;
        $this->data['fotosPorLocal'] = checklistFotosPorLocal($this->checklists_model->fotosDoChecklist((int) $preenchimento->idOsChecklist));
        $this->data['observacoesGerais'] = $observacoes;
        $this->data['erros'] = $erros;
        $this->data['errosItens'] = $errosItens;
        $this->data['view'] = 'checklists/preencher';

        return $this->layout();
    }

    public function visualizar()
    {
        if (! $this->permission->checkPermission($this->session->userdata('permissao'), 'vChecklist')) {
            return $this->semPermissao('visualizar checklists');
        }
        if (! $this->permission->checkPermission($this->session->userdata('permissao'), 'vOs')) {
            return $this->semPermissao('visualizar ordens de serviço');
        }

        $carregado = $this->preenchimentoDaUrl();
        if ($carregado === null) {
            $this->session->set_flashdata('error', 'Checklist não encontrado ou parâmetro inválido.');

            return redirect('os');
        }
        [$preenchimento, $snapshot] = $carregado;

        $this->data['preenchimento'] = $preenchimento;
        $this->data['snapshot'] = $snapshot;
        $this->data['respostas'] = $this->checklists_model->getRespostas((int) $preenchimento->idOsChecklist);
        $this->data['resumo'] = checklistResumo($snapshot['itens'], $this->data['respostas']);
        $this->data['fotosPorLocal'] = checklistFotosPorLocal($this->checklists_model->fotosDoChecklist((int) $preenchimento->idOsChecklist));
        $this->data['pode'] = ['preencher' => $this->permite('eChecklist'), 'excluir' => $this->permite('dChecklist')];
        $this->data['view'] = 'checklists/visualizar';

        return $this->layout();
    }

    /**
     * Impressão no navegador. Com ?via=cliente sai a via do cliente: só as
     * perguntas marcadas como visíveis a ele, as fotos dessas perguntas e
     * nenhuma observação geral interna nem foto geral.
     */
    public function imprimir()
    {
        if (! $this->permission->checkPermission($this->session->userdata('permissao'), 'vChecklist')) {
            return $this->semPermissao('imprimir checklists');
        }
        if (! $this->permission->checkPermission($this->session->userdata('permissao'), 'vOs')) {
            return $this->semPermissao('visualizar ordens de serviço');
        }

        $dados = $this->dadosDoDocumento();
        if ($dados === null) {
            $this->session->set_flashdata('error', 'Checklist não encontrado ou parâmetro inválido.');

            return redirect('os');
        }

        return $this->load->view('checklists/imprimir', $dados);
    }

    /**
     * PDF gerado no servidor (mPDF), com as fotos incorporadas. Mesma regra
     * de via do cliente da impressão.
     */
    public function pdf()
    {
        if (! $this->permission->checkPermission($this->session->userdata('permissao'), 'vChecklist')) {
            return $this->semPermissao('baixar o PDF do checklist');
        }
        if (! $this->permission->checkPermission($this->session->userdata('permissao'), 'vOs')) {
            return $this->semPermissao('visualizar ordens de serviço');
        }

        $dados = $this->dadosDoDocumento();
        if ($dados === null) {
            $this->session->set_flashdata('error', 'Checklist não encontrado ou parâmetro inválido.');

            return redirect('os');
        }

        $this->load->helper('mpdf');

        $preenchimento = $dados['preenchimento'];
        $nome = sprintf(
            'checklist-os-%s-%s%s',
            str_pad((string) (int) $preenchimento->idOs, 4, '0', STR_PAD_LEFT),
            $preenchimento->etapa,
            $dados['viaCliente'] ? '-cliente' : ''
        );

        $html = $this->load->view('checklists/pdf', $dados, true);

        return pdf_create($html, $nome, true);
    }

    /**
     * Tudo o que a impressão e o PDF mostram, já filtrado para a via
     * escolhida. Devolve null se o checklist não existe.
     *
     * @return array<string, mixed>|null
     */
    private function dadosDoDocumento(): ?array
    {
        $carregado = $this->preenchimentoDaUrl();
        if ($carregado === null) {
            return null;
        }
        [$preenchimento, $snapshot] = $carregado;

        $this->load->model('os_model');
        $this->load->model('mapos_model');
        $viaCliente = $this->input->get('via') === 'cliente';

        // O que é interno não chega à via do cliente nem como dado: a view só recebe o filtrado.
        $via = checklistMontarVia(
            $preenchimento,
            $snapshot,
            $this->checklists_model->getRespostas((int) $preenchimento->idOsChecklist),
            $this->checklists_model->fotosDoChecklist((int) $preenchimento->idOsChecklist),
            $viaCliente
        );

        // Caminho no disco, para o mPDF incorporar a foto sem passar pela rede.
        foreach ($via['fotos'] as $foto) {
            $foto->arquivoNoDisco = armazenamentoArquivoDoAnexo($foto);
        }

        return [
            'os' => $this->os_model->getById((int) $preenchimento->idOs),
            'emitente' => $this->mapos_model->getEmitente(),
            'preenchimento' => $via['preenchimento'],
            'snapshot' => $snapshot,
            'itens' => $via['itens'],
            'respostas' => $via['respostas'],
            'fotosPorLocal' => checklistFotosPorLocal($via['fotos']),
            'viaCliente' => $viaCliente,
        ];
    }

    // ------------------------------------------------------------------
    // Fotografias (JSON, usadas pelo módulo JS checklists/fotos)
    // ------------------------------------------------------------------

    /**
     * Recebe uma ou mais fotos (fotos[]) de uma pergunta do rascunho, ou do
     * checklist em geral (idItem vazio). JPG e PNG; o maior lado é reduzido a
     * CHECKLIST_LIMITES['fotoLado'] e é gerada uma miniatura. Os arquivos ficam
     * em STORAGE_PATH/checklists, fora de assets/.
     */
    public function enviarFoto()
    {
        if (! $this->permission->checkPermission($this->session->userdata('permissao'), 'eChecklist')) {
            return $this->responderJson(403, ['result' => false, 'message' => 'Você não tem permissão para enviar fotos.']);
        }
        if (! $this->permission->checkPermission($this->session->userdata('permissao'), 'vOs')) {
            return $this->responderJson(403, ['result' => false, 'message' => 'Você não tem permissão para visualizar ordens de serviço.']);
        }

        $idChecklist = (int) $this->input->post('id');
        $preenchimento = $idChecklist > 0 ? $this->checklists_model->getPreenchimento($idChecklist) : null;
        $snapshot = $preenchimento ? checklistSnapshotDecodificar($preenchimento->snapshot) : null;
        if (! $preenchimento || $snapshot === null) {
            return $this->responderJson(404, ['result' => false, 'message' => 'Checklist não encontrado.']);
        }
        if ($preenchimento->status !== 'rascunho') {
            return $this->responderJson(403, ['result' => false, 'message' => 'Checklist concluído não aceita novas fotos.']);
        }

        $bruto = $this->input->post('idItem');
        $idItem = ($bruto === null || $bruto === '') ? null : (is_numeric($bruto) ? (int) $bruto : 0);

        $arquivos = $_FILES['fotos'] ?? null;
        if (! is_array($arquivos) || ! is_array($arquivos['name'] ?? null)) {
            return $this->responderJson(422, ['result' => false, 'message' => 'Escolha pelo menos uma foto.']);
        }
        $chaves = array_keys(array_filter($arquivos['name'], static fn ($nome) => (string) $nome !== ''));
        if ($chaves === []) {
            return $this->responderJson(422, ['result' => false, 'message' => 'Escolha pelo menos uma foto.']);
        }

        $motivo = checklistFotoPodeReceber(
            $snapshot['itens'],
            $idItem,
            $this->checklists_model->contarFotos($idChecklist, $idItem),
            $this->checklists_model->contarFotos($idChecklist),
            count($chaves)
        );
        if ($motivo !== null) {
            return $this->responderJson(422, ['result' => false, 'message' => $motivo, 'html' => $this->htmlDasFotos($idChecklist, $idItem)]);
        }

        $this->load->library('upload');
        $this->load->library('image_lib');

        $pasta = 'checklists/' . date('m-Y') . '/OS-' . (int) $preenchimento->idOs;
        $diretorio = armazenamentoPasta($pasta . '/thumbs') !== null ? armazenamentoPasta($pasta) : null;
        if ($diretorio === null) {
            return $this->responderJson(500, ['result' => false, 'message' => 'Não foi possível preparar a pasta das fotos no servidor.']);
        }

        $enviadas = 0;
        $falhas = [];
        foreach ($chaves as $chave) {
            $nomeOriginal = (string) $arquivos['name'][$chave];
            $_FILES['foto_unica'] = [
                'name' => $arquivos['name'][$chave],
                'type' => $arquivos['type'][$chave],
                'tmp_name' => $arquivos['tmp_name'][$chave],
                'error' => $arquivos['error'][$chave],
                'size' => $arquivos['size'][$chave],
            ];

            // Uma configuração limpa por arquivo: o CI_Upload guarda o estado do envio anterior.
            $this->upload->initialize(armazenamentoConfigUpload($diretorio, ['jpg', 'jpeg', 'png']));

            if (! armazenamentoReceber($this->upload, 'foto_unica')) {
                $falhas[] = $nomeOriginal . ': ' . strip_tags((string) $this->upload->display_errors('', ''));

                continue;
            }

            $arquivo = $this->upload->data();

            // Confere conteúdo x extensão e o limite de pixels; em caso de erro já apaga o arquivo.
            $erroDoArquivo = armazenamentoValidarEnvio($arquivo);
            if ($erroDoArquivo !== null) {
                $falhas[] = $nomeOriginal . ': ' . $erroDoArquivo;

                continue;
            }

            $this->reduzirFoto($arquivo['full_path']);
            $miniatura = $this->gerarMiniatura($arquivo['full_path'], $diretorio . DIRECTORY_SEPARATOR . 'thumbs', $arquivo['file_name']);

            $id = $this->checklists_model->adicionarFoto([
                'idOsChecklist' => $idChecklist,
                'idItem' => $idItem,
                'anexo' => $arquivo['file_name'],
                'thumb' => $miniatura,
                'path' => $pasta,
                'enviadoPor' => (int) $this->session->userdata('id_admin'),
                'enviadoPorNome' => (string) $this->session->userdata('nome_admin'),
            ]);

            if ($id === null) {
                @unlink($arquivo['full_path']);
                if ($miniatura !== '') {
                    @unlink($diretorio . DIRECTORY_SEPARATOR . 'thumbs' . DIRECTORY_SEPARATOR . $miniatura);
                }
                $falhas[] = $nomeOriginal . ': não foi possível registrar a foto.';

                continue;
            }

            $enviadas++;
        }

        if ($enviadas > 0) {
            log_info('Enviou ' . $enviadas . ' foto(s) ao checklist ID ' . $idChecklist . ' da OS ' . (int) $preenchimento->idOs);
        }

        $resposta = ['result' => $falhas === [], 'html' => $this->htmlDasFotos($idChecklist, $idItem)];
        if ($falhas === []) {
            return $this->responderJson(200, $resposta + ['message' => $enviadas === 1 ? 'Foto enviada.' : $enviadas . ' fotos enviadas.']);
        }

        return $this->responderJson(422, $resposta + ['message' => implode(' ', $falhas), 'erros' => $falhas]);
    }

    public function excluirFoto()
    {
        if (! $this->permission->checkPermission($this->session->userdata('permissao'), 'eChecklist')) {
            return $this->responderJson(403, ['result' => false, 'message' => 'Você não tem permissão para excluir fotos.']);
        }
        if (! $this->permission->checkPermission($this->session->userdata('permissao'), 'vOs')) {
            return $this->responderJson(403, ['result' => false, 'message' => 'Você não tem permissão para visualizar ordens de serviço.']);
        }

        $foto = $this->checklists_model->getFoto((int) $this->input->post('idAnexo'));
        $preenchimento = $foto ? $this->checklists_model->getPreenchimento((int) $foto->idOsChecklist) : null;
        if (! $foto || ! $preenchimento) {
            return $this->responderJson(404, ['result' => false, 'message' => 'Foto não encontrada.']);
        }
        if ($preenchimento->status !== 'rascunho') {
            return $this->responderJson(403, ['result' => false, 'message' => 'Checklist concluído não permite excluir fotos.']);
        }

        if (! $this->checklists_model->excluirFoto((int) $foto->idAnexo, (int) $foto->idOsChecklist)) {
            return $this->responderJson(500, ['result' => false, 'message' => 'Não foi possível excluir a foto.']);
        }

        checklistApagarArquivosDasFotos([$foto]);
        log_info('Removeu uma foto do checklist ID ' . (int) $foto->idOsChecklist . ' da OS ' . (int) $preenchimento->idOs);

        return $this->responderJson(200, [
            'result' => true,
            'message' => 'Foto excluída.',
            'html' => $this->htmlDasFotos((int) $foto->idOsChecklist, $foto->idItem === null ? null : (int) $foto->idItem),
        ]);
    }

    /**
     * Entrega a foto (ou, com /thumb, a miniatura) por trás de permissão.
     * Os arquivos ficam fora de assets/ e não têm URL pública.
     */
    public function foto($id = null, $parte = null)
    {
        if (! $this->permission->checkPermission($this->session->userdata('permissao'), 'vChecklist')) {
            return $this->semPermissao('visualizar fotos de checklist');
        }
        if (! $this->permission->checkPermission($this->session->userdata('permissao'), 'vOs')) {
            return $this->semPermissao('visualizar ordens de serviço');
        }

        $foto = is_numeric($id) ? $this->checklists_model->getFoto((int) $id) : null;
        if (! $foto) {
            return show_404();
        }

        $arquivo = armazenamentoArquivoDoAnexo($foto, $parte === 'thumb');
        if ($arquivo === null) {
            return show_404();
        }

        return armazenamentoEnviar($arquivo, 'foto-' . (int) $foto->idAnexo . '.' . strtolower(pathinfo($arquivo, PATHINFO_EXTENSION)), false);
    }

    /** Reduz a foto ao maior lado permitido; foto menor não é tocada. */
    private function reduzirFoto(string $caminho): void
    {
        $tamanho = @getimagesize($caminho);
        $lado = CHECKLIST_LIMITES['fotoLado'];
        if (! is_array($tamanho) || max($tamanho[0], $tamanho[1]) <= $lado) {
            return;
        }

        $this->image_lib->clear();
        $this->image_lib->initialize(['image_library' => 'gd2', 'source_image' => $caminho, 'maintain_ratio' => true, 'width' => $lado, 'height' => $lado]);
        $this->image_lib->resize();
    }

    /** Miniatura em /thumbs. Devolve o nome do arquivo, ou '' se não foi possível gerar. */
    private function gerarMiniatura(string $origem, string $pastaDasMiniaturas, string $nome): string
    {
        $this->image_lib->clear();
        $this->image_lib->initialize([
            'image_library' => 'gd2',
            'source_image' => $origem,
            'new_image' => $pastaDasMiniaturas . DIRECTORY_SEPARATOR . 'thumb_' . $nome,
            'width' => 200,
            'height' => 125,
        ]);

        return $this->image_lib->resize() ? 'thumb_' . $nome : '';
    }

    /** O conteúdo do contêiner de fotos de um lugar, como a tela de preenchimento o mostra. */
    private function htmlDasFotos(int $idChecklist, ?int $idItem): string
    {
        $todas = $this->checklists_model->fotosDoChecklist($idChecklist);
        $aqui = checklistFotosPorLocal($todas)[$idItem ?? 'geral'] ?? [];
        $restantes = max(0, min(CHECKLIST_LIMITES['fotosPorLocal'] - count($aqui), CHECKLIST_LIMITES['fotosTotal'] - count($todas)));

        return $this->load->view('checklists/partes/fotos', ['fotos' => $aqui, 'editavel' => true, 'restantes' => $restantes], true);
    }

    private function responderJson(int $status, array $dados)
    {
        return $this->output
            ->set_status_header($status)
            ->set_content_type('application/json', 'utf-8')
            ->set_output(json_encode($dados, JSON_UNESCAPED_UNICODE));
    }

    public function excluir()
    {
        if (! $this->permission->checkPermission($this->session->userdata('permissao'), 'dChecklist')) {
            return $this->semPermissao('excluir checklists');
        }
        if (! $this->permission->checkPermission($this->session->userdata('permissao'), 'vOs')) {
            return $this->semPermissao('visualizar ordens de serviço');
        }

        $id = $this->idDoPost();
        $preenchimento = $id > 0 ? $this->checklists_model->getPreenchimento($id) : null;

        if ($this->input->method() !== 'post' || ! $preenchimento) {
            $this->session->set_flashdata('error', 'Não foi possível excluir o checklist.');

            return redirect('os');
        }

        $destino = 'checklists/daOs/' . (int) $preenchimento->idOs;

        // Linhas das fotos e respostas saem na mesma transação; os arquivos, só depois do sucesso.
        $fotos = $this->checklists_model->excluirRascunho($id);
        if ($fotos !== null) {
            checklistApagarArquivosDasFotos($fotos);
            log_info('Removeu o rascunho do checklist ID ' . $id . ' da OS ' . (int) $preenchimento->idOs);
            $this->session->set_flashdata('success', 'Rascunho excluído.');
        } else {
            $this->session->set_flashdata('error', 'Só é possível excluir rascunhos. Checklists concluídos ficam no histórico da OS.');
        }

        return redirect($destino);
    }

    // ------------------------------------------------------------------
    // Auxiliares
    // ------------------------------------------------------------------

    private function semPermissao(string $acao)
    {
        $this->session->set_flashdata('error', 'Você não tem permissão para ' . $acao . '.');

        return redirect(base_url());
    }

    /** O id das ações de escrita vem do POST; o das telas, da URL. */
    private function idDoPost(): int
    {
        $id = $this->input->post('id');

        return is_numeric($id) ? (int) $id : 0;
    }

    private function osDaUrl(): ?object
    {
        $id = $this->uri->segment(3);
        if (! is_numeric($id)) {
            return null;
        }

        $this->load->model('os_model');

        return $this->os_model->getById((int) $id) ?: null;
    }

    /**
     * Preenchimento da URL com o snapshot (reconstruído, para os do sistema
     * antigo, quando $reconstruir; o preenchimento passa false porque só
     * rascunho com snapshot gravado pode ser preenchido).
     *
     * @return array{0: object, 1: array{modelo: array<string, mixed>, itens: list<array<string, mixed>>}}|null
     */
    private function preenchimentoDaUrl(bool $reconstruir = true): ?array
    {
        $id = $this->uri->segment(3);
        if (! is_numeric($id)) {
            return null;
        }

        $preenchimento = $this->checklists_model->getPreenchimento((int) $id);
        if (! $preenchimento) {
            return null;
        }

        // Checklist do sistema antigo (sem snapshot) abre reconstruído e avisado, nunca some.
        $snapshot = $this->checklists_model->snapshotDoPreenchimento($preenchimento, $reconstruir);

        return $snapshot === null ? null : [$preenchimento, $snapshot];
    }

    /**
     * Respostas gravadas, no formato que a tela de preenchimento usa
     * (selecao_multipla volta como lista).
     *
     * @return array<int, array{resposta: string|list<string>, observacao: string, observacaoCliente: bool}>
     */
    private function respostasParaATela(int $idOsChecklist): array
    {
        $saida = [];
        foreach ($this->checklists_model->getRespostas($idOsChecklist) as $idItem => $linha) {
            $saida[$idItem] = [
                'resposta' => (string) $linha['resposta'],
                'observacao' => (string) ($linha['observacao'] ?? ''),
                'observacaoCliente' => ! empty($linha['observacaoCliente']),
            ];
        }

        return $saida;
    }

    /**
     * O que foi digitado, para a tela voltar como o técnico deixou quando há erro.
     *
     * @param  list<array<string, mixed>>  $itens
     * @return array<int, array{resposta: string|list<string>, observacao: string, observacaoCliente: bool}>
     */
    private function respostasDoPostParaATela(array $itens): array
    {
        $resp = $this->input->post('resp');
        $obs = $this->input->post('obs');
        $obsCliente = $this->input->post('obsCliente');
        $resp = is_array($resp) ? $resp : [];
        $obs = is_array($obs) ? $obs : [];
        $obsCliente = is_array($obsCliente) ? $obsCliente : [];

        $saida = [];
        foreach ($itens as $item) {
            $id = (int) $item['id'];
            $valor = $resp[$id] ?? '';
            $saida[$id] = [
                'resposta' => is_array($valor) ? array_values(array_filter($valor, 'is_string')) : (is_string($valor) ? $valor : ''),
                'observacao' => isset($obs[$id]) && is_string($obs[$id]) ? $obs[$id] : '',
                'observacaoCliente' => ! empty($obsCliente[$id]),
            ];
        }

        return $saida;
    }
}
