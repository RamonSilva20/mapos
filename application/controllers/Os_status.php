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
                    $this->registrar("Cadastrou status de OS ID {$id}: \"{$linha['nome']}\" (" . (OS_ETAPAS[$linha['etapa']] ?? $linha['etapa']) . ')');
                    $this->session->set_flashdata('success', 'Status cadastrado.');

                    return redirect('os_status');
                }

                if ($this->os_status_model->atualizar($status->id, $linha)) {
                    $this->auditarMudancas($status, $linha);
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
            $this->registrar("Moveu o status de OS ID {$id} para " . ($direcao === 'subir' ? 'cima' : 'baixo'), " (\"{$status->nome}\")");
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
            $this->registrar("Excluiu o status de OS ID {$status->id}: \"{$status->nome}\"");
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

        $rotulos = ['os_status_inicial' => 'de uma OS nova', 'os_status_faturar' => 'do Faturar'];
        foreach ($rotulos as $chave => $rotulo) {
            if ($antes[$chave] !== (int) $valores[$chave]) {
                $this->registrarTroca(
                    "Alterou o status {$rotulo} para \"" . (osStatusPorId($valores[$chave])->nome ?? $valores[$chave]) . '"',
                    "Status anterior {$rotulo}",
                    osStatusPorId($antes[$chave])->nome ?? "ID {$antes[$chave]}",
                );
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

    /**
     * Um registro na Auditoria por campo que mudou, com o rótulo da etapa e da
     * cor (o que a tela mostra) e sim/não nos campos de marcar. O nome do
     * status vai como contexto, cortado se faltar espaço (osStatusAuditoriaTexto).
     *
     * @param  array{nome: string, etapa: string, cor: string, listar: int, ativo: int}  $depois
     */
    private function auditarMudancas(object $antes, array $depois): void
    {
        $id = (int) $antes->id;
        $contexto = " (\"{$depois['nome']}\")";

        if ($antes->nome !== $depois['nome']) {
            $this->registrarTroca("Renomeou o status de OS ID {$id} para \"{$depois['nome']}\"", "Nome anterior do status de OS ID {$id}", $antes->nome);
        }
        if ($antes->etapa !== $depois['etapa']) {
            $this->registrar("Etapa do status de OS ID {$id}: " . (OS_ETAPAS[$antes->etapa] ?? $antes->etapa) . ' → ' . (OS_ETAPAS[$depois['etapa']] ?? $depois['etapa']), $contexto);
        }
        if ($antes->cor !== $depois['cor']) {
            $this->registrar("Cor do status de OS ID {$id}: " . (OS_STATUS_CORES_ROTULOS[$antes->cor] ?? $antes->cor) . ' → ' . (OS_STATUS_CORES_ROTULOS[$depois['cor']] ?? $depois['cor']), $contexto);
        }
        if ((bool) $antes->listar !== (bool) $depois['listar']) {
            $this->registrar("Listagem sem filtro do status de OS ID {$id}: " . ($antes->listar ? 'sim' : 'não') . ' → ' . ($depois['listar'] ? 'sim' : 'não'), $contexto);
        }
        if ((bool) $antes->ativo !== (bool) $depois['ativo']) {
            $this->registrar(($depois['ativo'] ? 'Ativou' : 'Desativou') . " o status de OS ID {$id}", $contexto);
        }
    }

    /** Registra na Auditoria um texto que sempre cabe em logs.tarefa (osStatusAuditoriaTexto). */
    private function registrar(string $principal, string $acessorio = ''): void
    {
        $this->auditar(osStatusAuditoriaTexto($principal, $acessorio));
    }

    /**
     * Registra um valor que mudou: o novo no principal e o antigo junto
     * ("(era ...)") se os dois couberem em 100 caracteres; senão o antigo vai
     * em um segundo registro, para nenhum dos dois ser cortado.
     */
    private function registrarTroca(string $principal, string $rotuloDoAnterior, string $anterior): void
    {
        $completo = $principal . " (era \"{$anterior}\")";
        if (mb_strlen($completo) <= OS_STATUS_AUDITORIA_LIMITE) {
            $this->registrar($completo);

            return;
        }

        $this->registrar($principal);
        $this->registrar("{$rotuloDoAnterior}: \"{$anterior}\"");
    }
}
