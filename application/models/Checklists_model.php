<?php

if (! defined('BASEPATH')) {
    exit('No direct script access allowed');
}

/**
 * Acesso a dados dos checklists técnicos (Ytech-OS).
 *
 * Tabelas: checklist_categorias, checklist_models, checklist_items,
 * os_checklist e os_checklist_respostas (migration 20261209100000).
 * Regras puras de validação e do snapshot ficam em helpers/checklist_helper.php.
 */
class Checklists_model extends CI_Model
{
    public function __construct()
    {
        parent::__construct();
        $this->load->helper('checklist');
    }

    // ------------------------------------------------------------------
    // Infraestrutura
    // ------------------------------------------------------------------

    /**
     * Roda $trabalho numa transação. Confirma só se ele devolver algo diferente
     * de false e nenhuma consulta falhou; senão desfaz tudo. Erro de consulta
     * não derruba a requisição (db_debug fica desligado durante a transação):
     * vira retorno false, e o chamador mostra a mensagem. Exceções também
     * desfazem.
     *
     * @param  callable(): mixed  $trabalho
     */
    private function transacao(callable $trabalho): bool
    {
        $debug = $this->db->db_debug;
        $this->db->db_debug = false;

        try {
            $this->db->trans_begin();
            $resultado = $trabalho();

            if ($resultado !== false && $this->db->trans_status() !== false) {
                $this->db->trans_commit();

                return true;
            }

            $this->db->trans_rollback();

            return false;
        } catch (Throwable $erro) {
            $this->db->trans_rollback();
            if (function_exists('log_message')) {
                log_message('error', 'Checklists_model: transação desfeita: ' . $erro->getMessage());
            }

            return false;
        } finally {
            $this->db->db_debug = $debug;
        }
    }

    /** O MySQL/MariaDB trava a linha com FOR UPDATE; o SQLite dos testes não tem (nem precisa). */
    private function sufixoDeTravaDeLinha(): string
    {
        return str_starts_with((string) $this->db->dbdriver, 'mysql') ? ' FOR UPDATE' : '';
    }

    // ------------------------------------------------------------------
    // Categorias de equipamento
    // ------------------------------------------------------------------

    /**
     * @return list<object>
     */
    public function categorias(bool $apenasAtivas = false): array
    {
        if ($apenasAtivas) {
            $this->db->where('ativo', 1);
        }

        return $this->db->order_by('ordem', 'ASC')->order_by('nome', 'ASC')->get('checklist_categorias')->result();
    }

    /**
     * Cria a categoria. Devolve o id, ou null quando o nome já existe.
     */
    public function adicionarCategoria(string $nome): ?int
    {
        $existe = $this->db->where('nome', $nome)->count_all_results('checklist_categorias') > 0;
        if ($existe) {
            return null;
        }

        $ordem = (int) ($this->db->select_max('ordem')->get('checklist_categorias')->row()->ordem ?? 0) + 1;
        $this->db->insert('checklist_categorias', ['nome' => $nome, 'ativo' => 1, 'ordem' => $ordem]);

        return $this->db->affected_rows() > 0 ? (int) $this->db->insert_id() : null;
    }

    public function alternarCategoria(int $id): bool
    {
        $categoria = $this->db->where('idCategoria', $id)->get('checklist_categorias')->row();
        if (! $categoria) {
            return false;
        }

        $this->db->where('idCategoria', $id)->update('checklist_categorias', ['ativo' => (int) $categoria->ativo === 1 ? 0 : 1]);

        return true;
    }

    // ------------------------------------------------------------------
    // Modelos e itens
    // ------------------------------------------------------------------

    /**
     * @param  array<string, string>  $filtros  pesquisa, categoria, etapa, situacao (ativo|inativo)
     */
    public function contarModelos(array $filtros): int
    {
        $this->aplicarFiltrosDeModelos($filtros);

        return (int) $this->db->count_all_results('checklist_models m');
    }

    /**
     * @param  array<string, string>  $filtros
     * @return list<object>  com itens (total de perguntas) e usos (checklists iniciados)
     */
    public function listarModelos(array $filtros, int $limite, int $offset): array
    {
        $this->aplicarFiltrosDeModelos($filtros);

        return $this->db
            ->select('m.*, (SELECT COUNT(*) FROM checklist_items i WHERE i.idChecklist = m.idChecklist) AS itens, (SELECT COUNT(*) FROM os_checklist o WHERE o.idChecklist = m.idChecklist) AS usos', false)
            ->order_by('m.ativo', 'DESC')
            ->order_by('m.nomeModelo', 'ASC')
            ->limit($limite, $offset)
            ->get('checklist_models m')
            ->result();
    }

    private function aplicarFiltrosDeModelos(array $filtros): void
    {
        if (! empty($filtros['pesquisa'])) {
            $this->db->group_start()
                ->like('m.nomeModelo', $filtros['pesquisa'])
                ->or_like('m.descricao', $filtros['pesquisa'])
                ->group_end();
        }
        if (! empty($filtros['categoria'])) {
            $this->db->where('m.tipoEquipamento', $filtros['categoria']);
        }
        if (! empty($filtros['etapa'])) {
            $this->db->where('m.etapa', $filtros['etapa']);
        }
        if (($filtros['situacao'] ?? '') === 'ativo') {
            $this->db->where('m.ativo', 1);
        } elseif (($filtros['situacao'] ?? '') === 'inativo') {
            $this->db->where('m.ativo', 0);
        }
    }

    public function getModelo(int $id): ?object
    {
        return $this->db->where('idChecklist', $id)->limit(1)->get('checklist_models')->row();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getItens(int $idModelo): array
    {
        return $this->db->where('idChecklist', $idModelo)->order_by('ordem', 'ASC')->order_by('idItem', 'ASC')->get('checklist_items')->result_array();
    }

    /**
     * Modelos ativos que servem a uma etapa (a própria ou "qualquer").
     *
     * @return list<object>
     */
    public function modelosDaEtapa(string $etapa): array
    {
        return $this->db
            ->where('ativo', 1)
            ->where_in('etapa', [$etapa, 'qualquer'])
            ->order_by('tipoEquipamento', 'ASC')
            ->order_by('nomeModelo', 'ASC')
            ->get('checklist_models')
            ->result();
    }

    public function modeloEmUso(int $id): bool
    {
        return $this->db->where('idChecklist', $id)->count_all_results('os_checklist') > 0;
    }

    /**
     * Cria ($id null) ou atualiza o modelo e substitui os itens, numa
     * transação. Itens com id do próprio modelo são atualizados; os sem id
     * entram; os que sumiram do formulário saem. Checklists já iniciados não
     * mudam: eles usam o snapshot. Se qualquer gravação falhar, nada é salvo.
     *
     * @param  array{nome: string, etapa: string, categoria: ?string, descricao: ?string, ativo: bool}  $dados
     * @param  list<array<string, mixed>>  $itens  saída de checklistItensDoPost()
     * @return int|null id do modelo, ou null se a gravação falhou
     */
    public function salvarModelo(?int $id, array $dados, array $itens): ?int
    {
        $agora = date('Y-m-d H:i:s');
        $linha = [
            'nomeModelo' => $dados['nome'],
            'etapa' => $dados['etapa'],
            'tipoEquipamento' => $dados['categoria'],
            'descricao' => $dados['descricao'],
            'ativo' => $dados['ativo'] ? 1 : 0,
            'dataModificacao' => $agora,
        ];
        $idGravado = $id;

        $gravou = $this->transacao(function () use (&$idGravado, $linha, $agora, $itens): bool {
            if ($idGravado === null) {
                if (! $this->db->insert('checklist_models', $linha + ['dataCadastro' => $agora, 'versao' => 1])) {
                    return false;
                }
                $idGravado = (int) $this->db->insert_id();
            } else {
                $this->db->set('versao', 'versao + 1', false)->where('idChecklist', $idGravado);
                if (! $this->db->update('checklist_models', $linha)) {
                    return false;
                }
            }

            $existentes = array_map('intval', array_column($this->getItens($idGravado), 'idItem'));
            $mantidos = [];

            foreach ($itens as $item) {
                $campos = [
                    'nomeItem' => $item['nome'],
                    'tipoResposta' => $item['tipo'],
                    'opcoesResposta' => $item['opcoes'] === [] ? null : implode("\n", $item['opcoes']),
                    'obrigatorio' => $item['obrigatorio'] ? 1 : 0,
                    'ordem' => $item['ordem'],
                    'grupo' => $item['grupo'],
                    'visivelCliente' => $item['visivelCliente'] ? 1 : 0,
                    'permiteFoto' => $item['permiteFoto'] ? 1 : 0,
                ];

                if ($item['id'] !== null && in_array($item['id'], $existentes, true)) {
                    if (! $this->db->where('idItem', $item['id'])->where('idChecklist', $idGravado)->update('checklist_items', $campos)) {
                        return false;
                    }
                    $mantidos[] = $item['id'];
                } elseif (! $this->db->insert('checklist_items', $campos + ['idChecklist' => $idGravado])) {
                    return false;
                }
            }

            $remover = array_values(array_diff($existentes, $mantidos));

            return $remover === [] || $this->db->where('idChecklist', $idGravado)->where_in('idItem', $remover)->delete('checklist_items');
        });

        return $gravou ? $idGravado : null;
    }

    /**
     * Modelo usado em algum checklist não é excluído (só desativado), para o
     * histórico continuar apontando para ele.
     */
    public function excluirModelo(int $id): bool
    {
        if ($this->modeloEmUso($id)) {
            return false;
        }

        $this->db->where('idChecklist', $id)->delete('checklist_models');

        return $this->db->affected_rows() > 0;
    }

    // ------------------------------------------------------------------
    // Preenchimentos por OS
    // ------------------------------------------------------------------

    /**
     * Checklists da OS, do mais recente para o mais antigo.
     *
     * @return list<object>
     */
    public function daOs(int $idOs): array
    {
        return $this->db
            ->select('idOsChecklist, idOs, idChecklist, etapa, status, modeloNome, tecnicoNome, concluidoPorNome, dataPreenchimento, dataAtualizacao, dataConclusao')
            ->where('idOs', $idOs)
            ->order_by('idOsChecklist', 'DESC')
            ->get('os_checklist')
            ->result();
    }

    public function getPreenchimento(int $id): ?object
    {
        return $this->db->where('idOsChecklist', $id)->limit(1)->get('os_checklist')->row();
    }

    /**
     * Respostas por idItem do snapshot.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getRespostas(int $idOsChecklist): array
    {
        $respostas = [];
        foreach ($this->db->where('idOsChecklist', $idOsChecklist)->get('os_checklist_respostas')->result_array() as $linha) {
            $respostas[(int) $linha['idItem']] = $linha;
        }

        return $respostas;
    }

    /**
     * Inicia o checklist na OS, copiando o modelo e as perguntas para o
     * snapshot. Já havendo um rascunho da mesma etapa e do mesmo modelo, devolve
     * o dele, para o técnico continuar de onde parou em vez de duplicar.
     *
     * @return int|null id do preenchimento, ou null se o modelo não existe, está inativo ou não serve à etapa
     */
    public function iniciar(int $idOs, int $idModelo, string $etapa, int $idUsuario, string $nomeUsuario): ?int
    {
        $modelo = $this->getModelo($idModelo);
        if (! $modelo || (int) $modelo->ativo !== 1 || ! in_array($modelo->etapa, [$etapa, 'qualquer'], true)) {
            return null;
        }

        $rascunho = $this->db
            ->select('idOsChecklist')
            ->where(['idOs' => $idOs, 'idChecklist' => $idModelo, 'etapa' => $etapa, 'status' => 'rascunho'])
            ->limit(1)
            ->get('os_checklist')
            ->row();
        if ($rascunho) {
            return (int) $rascunho->idOsChecklist;
        }

        $itens = $this->getItens($idModelo);
        if ($itens === []) {
            return null;
        }

        $agora = date('Y-m-d H:i:s');
        $snapshot = checklistSnapshot((array) $modelo, $itens);

        $this->db->insert('os_checklist', [
            'idOs' => $idOs,
            'idChecklist' => $idModelo,
            'etapa' => $etapa,
            'status' => 'rascunho',
            'dataPreenchimento' => $agora,
            'dataAtualizacao' => $agora,
            'preenchidoPor' => $idUsuario,
            'tecnicoNome' => mb_substr($nomeUsuario, 0, 100),
            'modeloNome' => $modelo->nomeModelo,
            'snapshot' => json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
        ]);

        return $this->db->affected_rows() > 0 ? (int) $this->db->insert_id() : null;
    }

    /**
     * Grava as respostas validadas do rascunho (substituindo as anteriores)
     * e, com $concluir, fecha o checklist. Tudo numa transação: se algo falhar,
     * nem a resposta nem o status mudam.
     *
     * Não usa affected_rows() para saber se deu certo: o MySQL devolve 0 quando
     * o UPDATE não altera nenhum valor, e isso acontece ao salvar duas vezes no
     * mesmo segundo sem mudar nada. A linha é travada e o status conferido
     * antes (preenchimento concluído nunca muda, mesmo com duas telas abertas);
     * o UPDATE ainda leva status = 'rascunho' no WHERE.
     *
     * @param  array<int, array{resposta: string, observacao: string|null, observacaoCliente?: bool}>  $respostas
     */
    public function salvarPreenchimento(int $id, array $respostas, ?string $observacoes, bool $concluir, string $nomeUsuario): bool
    {
        $agora = date('Y-m-d H:i:s');
        $campos = ['dataAtualizacao' => $agora, 'observacoes' => $observacoes];
        if ($concluir) {
            $campos += ['status' => 'concluido', 'dataConclusao' => $agora, 'concluidoPorNome' => mb_substr($nomeUsuario, 0, 100)];
        }

        return $this->transacao(function () use ($id, $respostas, $campos, $agora): bool {
            $consulta = $this->db->query('SELECT status FROM os_checklist WHERE idOsChecklist = ?' . $this->sufixoDeTravaDeLinha(), [$id]);
            $linha = $consulta === false ? null : $consulta->row();
            if (! $linha || $linha->status !== 'rascunho') {
                return false;
            }

            if (! $this->db->where(['idOsChecklist' => $id, 'status' => 'rascunho'])->update('os_checklist', $campos)) {
                return false;
            }
            if (! $this->db->where('idOsChecklist', $id)->delete('os_checklist_respostas')) {
                return false;
            }

            $linhas = [];
            foreach ($respostas as $idItem => $dado) {
                $linhas[] = [
                    'idOsChecklist' => $id,
                    'idItem' => $idItem,
                    'resposta' => $dado['resposta'],
                    'observacao' => $dado['observacao'],
                    'observacaoCliente' => ! empty($dado['observacaoCliente']) ? 1 : 0,
                    'dataResposta' => $agora,
                ];
            }

            return $linhas === [] || $this->db->insert_batch('os_checklist_respostas', $linhas) !== false;
        });
    }

    /**
     * Exclui um rascunho com as respostas e as linhas das fotos, numa
     * transação. Concluído nunca é excluído. Devolve as fotos removidas, para
     * quem chama apagar os arquivos do disco depois do sucesso, ou null se não
     * excluiu.
     *
     * @return list<object>|null
     */
    public function excluirRascunho(int $id): ?array
    {
        $fotos = [];

        $excluiu = $this->transacao(function () use ($id, &$fotos): bool {
            $consulta = $this->db->query('SELECT status FROM os_checklist WHERE idOsChecklist = ?' . $this->sufixoDeTravaDeLinha(), [$id]);
            $linha = $consulta === false ? null : $consulta->row();
            if (! $linha || $linha->status !== 'rascunho') {
                return false;
            }

            $fotos = $this->fotosDoChecklist($id);

            return $this->db->where('idOsChecklist', $id)->delete('os_checklist_anexos')
                && $this->db->where('idOsChecklist', $id)->delete('os_checklist_respostas')
                && $this->db->where(['idOsChecklist' => $id, 'status' => 'rascunho'])->delete('os_checklist');
        });

        return $excluiu ? $fotos : null;
    }

    /**
     * Só leitura. Mensagem de bloqueio quando alguma das OS tem checklist
     * concluído, que é histórico e impede a exclusão; null quando pode
     * prosseguir. Chamar antes de alterar qualquer coisa na exclusão.
     *
     * A chave os_checklist.idOs é RESTRICT: sem esta checagem a exclusão
     * falharia no banco; com ela, a falha é uma mensagem clara.
     *
     * @param  list<int|string>  $idsOs
     */
    public function bloqueioDeExclusaoDeOs(array $idsOs): ?string
    {
        $ids = $this->idsValidos($idsOs);
        if ($ids === []) {
            return null;
        }

        $comConcluido = $this->db->select('idOs')->distinct()->where_in('idOs', $ids)->where('status', 'concluido')->order_by('idOs', 'ASC')->get('os_checklist')->result();
        if ($comConcluido === []) {
            return null;
        }

        $lista = implode(', ', array_map(static fn ($linha) => '#' . str_pad((string) (int) $linha->idOs, 4, '0', STR_PAD_LEFT), $comConcluido));

        return 'Há checklists concluídos, que fazem parte do histórico, na OS ' . $lista . '. Cancele a OS em vez de excluí-la.';
    }

    /**
     * Remove os rascunhos de checklist das OS (rascunho não é histórico), com
     * respostas, linhas das fotos e arquivos. Chamar logo antes de apagar a OS,
     * depois das outras verificações. Devolve a mensagem de erro, ou null.
     * Se alguma das OS tiver checklist concluído, não remove nada e devolve a
     * mesma mensagem de bloqueio.
     *
     * @param  list<int|string>  $idsOs
     */
    public function removerRascunhosDasOs(array $idsOs): ?string
    {
        $bloqueio = $this->bloqueioDeExclusaoDeOs($idsOs);
        if ($bloqueio !== null) {
            return $bloqueio;
        }

        $ids = $this->idsValidos($idsOs);
        $rascunhos = $ids === [] ? [] : array_map('intval', array_column($this->db->select('idOsChecklist')->where_in('idOs', $ids)->get('os_checklist')->result_array(), 'idOsChecklist'));
        if ($rascunhos === []) {
            return null;
        }

        $fotos = [];
        $removeu = $this->transacao(function () use ($rascunhos, &$fotos): bool {
            $fotos = $this->db->where_in('idOsChecklist', $rascunhos)->get('os_checklist_anexos')->result();

            return $this->db->where_in('idOsChecklist', $rascunhos)->delete('os_checklist_anexos')
                && $this->db->where_in('idOsChecklist', $rascunhos)->delete('os_checklist_respostas')
                && $this->db->where_in('idOsChecklist', $rascunhos)->where('status', 'rascunho')->delete('os_checklist');
        });

        if (! $removeu) {
            return 'Não foi possível remover os rascunhos de checklist desta OS. Nada foi excluído.';
        }

        checklistApagarArquivosDasFotos($fotos);

        return null;
    }

    /**
     * @param  list<int|string>  $idsOs
     * @return list<int>
     */
    private function idsValidos(array $idsOs): array
    {
        return array_values(array_unique(array_filter(array_map('intval', $idsOs), static fn (int $id) => $id > 0)));
    }

    /**
     * Snapshot do checklist. Os criados por este módulo trazem o snapshot
     * gravado. Os do sistema antigo (sem snapshot) são reconstruídos na hora
     * a partir do modelo atual, marcados como reconstruídos, para nunca
     * ficarem inacessíveis; nada é gravado por aqui.
     *
     * @return array{modelo: array<string, mixed>, itens: list<array<string, mixed>>}|null  null para rascunho sem snapshot
     */
    public function snapshotDoPreenchimento(object $preenchimento, bool $reconstruir = true): ?array
    {
        $snapshot = checklistSnapshotDecodificar($preenchimento->snapshot ?? null);
        if ($snapshot !== null) {
            return $snapshot;
        }

        // Só o que já foi concluído pode ser mostrado reconstruído; um rascunho sem snapshot não é preenchido.
        if (! $reconstruir || $preenchimento->status !== 'concluido') {
            return null;
        }

        $modelo = $this->getModelo((int) $preenchimento->idChecklist);
        $itens = $modelo ? $this->getItens((int) $modelo->idChecklist) : [];
        $ids = array_column($this->db->select('idItem')->where('idOsChecklist', (int) $preenchimento->idOsChecklist)->get('os_checklist_respostas')->result_array(), 'idItem');

        return checklistSnapshotReconstruido($modelo ? (array) $modelo : null, $itens, $ids);
    }

    // ------------------------------------------------------------------
    // Fotografias
    // ------------------------------------------------------------------

    /**
     * Todas as fotos do checklist, na ordem de envio (agrupe com
     * checklistFotosPorLocal()).
     *
     * @return list<object>
     */
    public function fotosDoChecklist(int $idOsChecklist): array
    {
        return $this->db->where('idOsChecklist', $idOsChecklist)->order_by('idAnexo', 'ASC')->get('os_checklist_anexos')->result();
    }

    public function contarFotos(int $idOsChecklist, int|string|null $local = '*'): int
    {
        $this->db->where('idOsChecklist', $idOsChecklist);
        if ($local === null) {
            $this->db->where('idItem IS NULL', null, false);
        } elseif ($local !== '*') {
            $this->db->where('idItem', (int) $local);
        }

        return (int) $this->db->count_all_results('os_checklist_anexos');
    }

    public function getFoto(int $id): ?object
    {
        return $this->db->where('idAnexo', $id)->limit(1)->get('os_checklist_anexos')->row();
    }

    /**
     * @param  array{idOsChecklist: int, idItem: ?int, anexo: string, thumb: string, path: string, enviadoPor: int, enviadoPorNome: string}  $dados
     */
    public function adicionarFoto(array $dados): ?int
    {
        $this->db->insert('os_checklist_anexos', [
            'idOsChecklist' => $dados['idOsChecklist'],
            'idItem' => $dados['idItem'],
            'anexo' => $dados['anexo'],
            'thumb' => $dados['thumb'] === '' ? null : $dados['thumb'],
            'path' => $dados['path'],
            'enviadoPor' => $dados['enviadoPor'],
            'enviadoPorNome' => mb_substr($dados['enviadoPorNome'], 0, 100),
            'dataEnvio' => date('Y-m-d H:i:s'),
        ]);

        return $this->db->affected_rows() > 0 ? (int) $this->db->insert_id() : null;
    }

    /**
     * Remove o registro da foto, que precisa ser do checklist informado.
     * O arquivo em disco é apagado por quem chama, depois do sucesso.
     */
    public function excluirFoto(int $idAnexo, int $idOsChecklist): bool
    {
        $this->db->where(['idAnexo' => $idAnexo, 'idOsChecklist' => $idOsChecklist])->delete('os_checklist_anexos');

        return $this->db->affected_rows() > 0;
    }
}
