<?php

if (! defined('BASEPATH')) {
    exit('No direct script access allowed');
}

/**
 * Configurações > Status da OS: cadastro, ordem e as regras (status de uma
 * OS nova e status do Faturar). Cada status pertence a uma etapa, que decide
 * o que ele faz (os_status_helper.php). Tudo exige cSistema.
 */
class Os_status extends MY_Controller
{
    public function __construct()
    {
        parent::__construct();

        $this->load->model('os_status_model');
    }

    public function index()
    {
        $this->gerenciar();
    }

    /**
     * Listagem na ordem configurada, com as regras no topo.
     *
     * @param  array<string, string>  $errosRegras  erros do formulário de regras (regras())
     * @param  array<string, string>|null  $regras  valores enviados nas regras, para mostrar de novo
     */
    public function gerenciar(array $errosRegras = [], ?array $regras = null)
    {
        if (! $this->permission->checkPermission($this->session->userdata('permissao'), 'cSistema')) {
            $this->session->set_flashdata('error', 'Você não tem permissão para configurar os status da OS.');
            redirect(base_url());
        }

        $status = $this->carregar();
        $inicial = $this->inicialId();
        $faturar = $this->faturarId();

        $this->data['results'] = $status;
        $this->data['inicial'] = (string) ($regras['os_status_inicial'] ?? $inicial);
        $this->data['faturar'] = (string) ($regras['os_status_faturar'] ?? $faturar);
        $this->data['erros_regras'] = $errosRegras;
        $papeis = [];
        $papeis[$inicial][] = 'OS nova';
        $papeis[$faturar][] = 'Faturar';
        $this->data['papeis'] = $papeis;
        $this->data['topbar_acao'] = ['label' => 'Novo status', 'icon' => 'plus', 'href' => site_url('os_status/adicionar')];
        $this->data['view'] = 'os_status/os_status';

        return $this->layout();
    }

    public function adicionar()
    {
        if (! $this->permission->checkPermission($this->session->userdata('permissao'), 'cSistema')) {
            $this->session->set_flashdata('error', 'Você não tem permissão para configurar os status da OS.');
            redirect(base_url());
        }
        $this->carregar();

        return $this->formulario(null);
    }

    public function editar()
    {
        if (! $this->permission->checkPermission($this->session->userdata('permissao'), 'cSistema')) {
            $this->session->set_flashdata('error', 'Você não tem permissão para configurar os status da OS.');
            redirect(base_url());
        }
        $this->carregar();

        $status = is_numeric($this->uri->segment(3)) ? osStatusPorId((int) $this->uri->segment(3)) : null;
        if ($status === null) {
            $this->session->set_flashdata('error', 'Status não encontrado.');

            return redirect('os_status');
        }

        return $this->formulario($status);
    }

    /**
     * Formulário de status, no padrão dos formulários (#2851). O id editado é
     * o da URL; a etapa não muda enquanto houver OS no status.
     */
    private function formulario(?object $status)
    {
        $erros = [];
        $osNoStatus = $status === null ? 0 : $this->os_status_model->contarOs($status->id);
        $post = $this->input->method() === 'post' ? $this->input->post() : null;

        if (is_array($post)) {
            $dados = $this->dadosDoFormulario($status);
            $erros = $this->validarFormulario('os_status') + osStatusValidar($dados, $status, $osNoStatus, $this->inicialId(), $this->faturarId());

            if ($erros === []) {
                $linha = [
                    'nome' => trim($dados['nome']),
                    'etapa' => $dados['etapa'],
                    'cor' => $dados['cor'],
                    'listar' => $dados['listar'] ? 1 : 0,
                    'ativo' => $dados['ativo'] ? 1 : 0,
                ];

                if ($status === null) {
                    $id = $this->os_status_model->inserir($linha);
                    $this->auditar("Cadastrou o status de OS \"{$linha['nome']}\" (ID {$id}, etapa {$linha['etapa']}).");
                    $this->session->set_flashdata('success', 'Status cadastrado.');

                    return redirect('os_status');
                }

                if ($this->os_status_model->atualizar($status->id, $linha)) {
                    $mudancas = $this->mudancas($status, $linha);
                    if ($mudancas !== '') {
                        $this->auditar("Alterou o status de OS ID {$status->id}: {$mudancas}.");
                    }
                    $this->session->set_flashdata('success', 'Alterações salvas.');

                    return redirect('os_status');
                }

                $erros['_geral'] = 'Não foi possível salvar. Tente de novo.';
            }
        }

        $this->data['status'] = $status;
        $this->data['os_no_status'] = $osNoStatus;
        $this->data['valores'] = is_array($post) ? [
            'nome' => (string) ($post['nome'] ?? ''),
            'etapa' => (string) ($post['etapa'] ?? ''),
            'cor' => (string) ($post['cor'] ?? ''),
            'listar' => ! empty($post['listar']),
            'ativo' => ! empty($post['ativo']),
        ] : [
            'nome' => $status->nome ?? '',
            'etapa' => $status->etapa ?? 'aberta',
            'cor' => $status->cor ?? 'neutral',
            'listar' => $status->listar ?? true,
            'ativo' => $status->ativo ?? true,
        ];
        $this->data['erros'] = $erros;
        $this->data['view'] = 'os_status/formulario';

        return $this->layout();
    }

    /**
     * Só os campos do formulário. A etapa de um status com OS fica como está
     * quando o campo vem desabilitado (o navegador não envia).
     *
     * @return array{nome: string, etapa: string, cor: string, listar: bool, ativo: bool}
     */
    private function dadosDoFormulario(?object $status): array
    {
        return [
            'nome' => trim((string) $this->input->post('nome')),
            'etapa' => (string) ($this->input->post('etapa') ?? $status->etapa ?? ''),
            'cor' => (string) $this->input->post('cor'),
            'listar' => (bool) $this->input->post('listar'),
            'ativo' => (bool) $this->input->post('ativo'),
        ];
    }

    /** Muda a posição na ordem (POST alvo = "id:subir" ou "id:descer", do botão da linha). */
    public function mover()
    {
        if (! $this->permission->checkPermission($this->session->userdata('permissao'), 'cSistema')) {
            $this->session->set_flashdata('error', 'Você não tem permissão para configurar os status da OS.');
            redirect(base_url());
        }

        [$id, $direcao] = array_pad(explode(':', (string) $this->input->post('alvo'), 2), 2, '');
        $id = (int) $id;
        $direcao = $direcao === 'subir' ? 'subir' : 'descer';
        $status = $this->os_status_model->getById($id);

        if ($status && $this->os_status_model->mover($id, $direcao)) {
            $this->auditar("Moveu o status de OS \"{$status->nome}\" (ID {$id}) para " . ($direcao === 'subir' ? 'cima' : 'baixo') . ' na ordem.');
        }

        return redirect('os_status');
    }

    /** Exclui um status sem OS e sem histórico (POST id). */
    public function excluir()
    {
        if (! $this->permission->checkPermission($this->session->userdata('permissao'), 'cSistema')) {
            $this->session->set_flashdata('error', 'Você não tem permissão para configurar os status da OS.');
            redirect(base_url());
        }
        $this->carregar();

        $status = osStatusPorId((int) $this->input->post('id'));
        if ($status === null) {
            $this->session->set_flashdata('error', 'Status não encontrado.');

            return redirect('os_status');
        }

        $motivo = osStatusMotivoParaNaoExcluir($status, $this->os_status_model->contarOs($status->id), $this->os_status_model->contarHistorico($status->id), $this->inicialId(), $this->faturarId());
        if ($motivo !== null) {
            $this->session->set_flashdata('error', "Não dá para excluir \"{$status->nome}\": {$motivo}");

            return redirect('os_status');
        }

        if ($this->os_status_model->excluir($status->id)) {
            $this->auditar("Excluiu o status de OS \"{$status->nome}\" (ID {$status->id}).");
            $this->session->set_flashdata('success', 'Status excluído.');
        } else {
            $this->session->set_flashdata('error', 'Não foi possível excluir o status. Tente de novo.');
        }

        return redirect('os_status');
    }

    /** Salva as regras: status de uma OS nova e status do Faturar. */
    public function regras()
    {
        if (! $this->permission->checkPermission($this->session->userdata('permissao'), 'cSistema')) {
            $this->session->set_flashdata('error', 'Você não tem permissão para configurar os status da OS.');
            redirect(base_url());
        }
        $this->carregar();

        $valores = [
            'os_status_inicial' => (string) $this->input->post('os_status_inicial'),
            'os_status_faturar' => (string) $this->input->post('os_status_faturar'),
        ];
        $erros = $this->validarFormulario('os_status_regras') + osStatusValidarRegras($valores['os_status_inicial'], $valores['os_status_faturar']);
        if ($erros !== []) {
            return $this->gerenciar($erros, $valores);
        }

        $antes = ['os_status_inicial' => $this->inicialId(), 'os_status_faturar' => $this->faturarId()];
        $this->load->model('mapos_model');
        if (! $this->mapos_model->saveConfiguracao(['os_status_inicial' => (int) $valores['os_status_inicial'], 'os_status_faturar' => (int) $valores['os_status_faturar']])) {
            return $this->gerenciar(['_geral' => 'Não foi possível salvar. Tente de novo.'], $valores);
        }

        $rotulos = ['os_status_inicial' => 'status de uma OS nova', 'os_status_faturar' => 'status do Faturar'];
        foreach ($rotulos as $chave => $rotulo) {
            if ($antes[$chave] !== (int) $valores[$chave]) {
                $this->auditar("Alterou o {$rotulo}: \"" . (osStatusPorId($antes[$chave])->nome ?? $antes[$chave]) . '" → "' . osStatusPorId($valores[$chave])->nome . '".');
            }
        }
        $this->session->set_flashdata('success', 'Regras salvas.');

        return redirect('os_status');
    }

    /**
     * Lê a tabela e carrega o registro desta requisição (a validação e os
     * selects usam a lista atual).
     *
     * @return list<object> linhas com total_os
     */
    private function carregar(): array
    {
        $linhas = $this->os_status_model->listar();
        osStatusDefinir($linhas);

        return $linhas;
    }

    /** Registra na Auditoria. */
    protected function auditar(string $tarefa): void
    {
        log_info($tarefa);
    }

    private function inicialId(): int
    {
        return osStatusInicialId($this->data['configuration']['os_status_inicial'] ?? null);
    }

    private function faturarId(): int
    {
        return osStatusFaturarId($this->data['configuration']['os_status_faturar'] ?? null);
    }

    /** "nome: A → B, cor: x → y" dos campos que mudaram, para a Auditoria. */
    private function mudancas(object $antes, array $depois): string
    {
        $partes = [];
        foreach ($depois as $campo => $valor) {
            $anterior = is_bool($antes->{$campo}) ? (int) $antes->{$campo} : $antes->{$campo};
            if ((string) $anterior !== (string) $valor) {
                $partes[] = "{$campo}: {$anterior} → {$valor}";
            }
        }

        return implode(', ', $partes);
    }
}
