<?php

class Permissoes_model extends CI_Model
{
    public function __construct()
    {
        parent::__construct();
    }

    /**
     * Grupos de permissão com quantos usuários usam cada um, para a listagem
     * da v5 (#2846). São poucos: sem paginação.
     */
    public function listarComUsuarios(): array
    {
        return $this->db
            ->select('permissoes.idPermissao, permissoes.nome, permissoes.data, permissoes.situacao')
            ->select('(SELECT COUNT(*) FROM usuarios WHERE usuarios.permissoes_id = permissoes.idPermissao) AS usuarios', false)
            ->from('permissoes')
            ->order_by('permissoes.nome', 'ASC')
            ->get()
            ->result();
    }

    public function getActive($table, $fields)
    {
        $this->db->select($fields);
        $this->db->from($table);
        $this->db->where('situacao', 1);
        $query = $this->db->get();

        return $query->result();
    }

    public function getById($id)
    {
        $this->db->where('idPermissao', $id);
        $this->db->limit(1);

        return $this->db->get('permissoes')->row();
    }

    public function add($table, $data)
    {
        $this->db->insert($table, $data);
        if ($this->db->affected_rows() == '1') {
            return true;
        }

        return false;
    }

    public function edit($table, $data, $fieldID, $ID)
    {
        $this->db->where($fieldID, $ID);
        $this->db->update($table, $data);

        if ($this->db->affected_rows() >= 0) {
            return true;
        }

        return false;
    }
}

/* End of file permissoes_model.php */
/* Location: ./application/models/permissoes_model.php */
