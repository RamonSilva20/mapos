<?php

if (! defined('BASEPATH')) {
    exit('No direct script access allowed');
}

/**
 * Cadastro dos status da OS (tabela os_status). As regras de cada status vêm
 * da etapa dele (os_status_helper.php); aqui ficam só a leitura e a gravação.
 */
class Os_status_model extends CI_Model
{
    /**
     * Todos os status, na ordem, com quantas OS estão em cada um (total_os).
     *
     * @return list<object>
     */
    public function listar(): array
    {
        return $this->db
            ->select('os_status.*, (SELECT COUNT(*) FROM os WHERE os.status_id = os_status.id) AS total_os', false)
            ->order_by('ordem')->order_by('id')
            ->get('os_status')->result();
    }

    public function getById(int $id): ?object
    {
        return $this->db->where('id', $id)->get('os_status')->row() ?: null;
    }

    /** Quantas OS estão no status. */
    public function contarOs(int $id): int
    {
        return $this->db->where('status_id', $id)->count_all_results('os');
    }

    /** Quantas mudanças do histórico citam o status (de ou para). */
    public function contarHistorico(int $id): int
    {
        return $this->db->group_start()->where('status_anterior_id', $id)->or_where('status_novo_id', $id)->group_end()
            ->count_all_results('os_historico');
    }

    /** Cadastra no fim da ordem e devolve o id. */
    public function inserir(array $dados): int
    {
        $ordem = (int) $this->db->select_max('ordem')->get('os_status')->row('ordem');
        $this->db->insert('os_status', $dados + ['ordem' => $ordem + 1]);

        return (int) $this->db->insert_id();
    }

    public function atualizar(int $id, array $dados): bool
    {
        return (bool) $this->db->where('id', $id)->update('os_status', $dados);
    }

    public function excluir(int $id): bool
    {
        $this->db->where('id', $id)->delete('os_status');

        return $this->db->affected_rows() === 1;
    }

    /**
     * Troca o status de lugar com o vizinho de cima ('subir') ou de baixo
     * ('descer') e renumera a ordem de 1 em diante. false se já está na ponta.
     */
    public function mover(int $id, string $direcao): bool
    {
        $ids = array_map('intval', array_column($this->db->select('id')->order_by('ordem')->order_by('id')->get('os_status')->result_array(), 'id'));
        $posicao = array_search($id, $ids, true);
        $vizinho = $posicao === false ? false : $posicao + ($direcao === 'subir' ? -1 : 1);
        if ($vizinho === false || ! isset($ids[$vizinho])) {
            return false;
        }

        [$ids[$posicao], $ids[$vizinho]] = [$ids[$vizinho], $ids[$posicao]];

        $this->db->trans_start();
        foreach ($ids as $i => $idStatus) {
            $this->db->where('id', $idStatus)->update('os_status', ['ordem' => $i + 1]);
        }
        $this->db->trans_complete();

        return $this->db->trans_status() !== false;
    }
}
