<?php

if (! defined('BASEPATH')) {
    exit('No direct script access allowed');
}

class Conecte_model extends CI_Model
{
    /**
     * Colunas de `usuarios` que podem ser expostas na área do cliente.
     *
     * As consultas desta model fazem join com `usuarios`; um `SELECT *` traria
     * junto o hash da senha do técnico para dentro da resposta ao cliente.
     */
    private const USUARIO_CAMPOS_PUBLICOS = 'usuarios.idUsuarios, usuarios.nome, usuarios.email, usuarios.telefone, usuarios.celular';

    public function add($table, $data, $returnId = false)
    {
        $this->db->insert($table, $data);
        if ($this->db->affected_rows() == '1') {
            if ($returnId == true) {
                return $this->db->insert_id($table);
            }

            return true;
        }

        return false;
    }

    public function getLastOs($cliente, int $limite = 10)
    {
        $this->db->select('os.*, ' . OS_STATUS_CAMPOS . ', ' . self::USUARIO_CAMPOS_PUBLICOS);
        $this->db->from('os');
        $this->db->join('usuarios', 'os.usuarios_id = usuarios.idUsuarios', 'left');
        osStatusJuntar($this->db);
        $this->db->where('clientes_id', $cliente);
        $this->db->limit($limite);
        $this->db->order_by('idOs', 'desc');

        return $this->db->get()->result();
    }

    public function getLastCompras($cliente, int $limite = 10)
    {
        $this->db->select('vendas.*,usuarios.nome');
        $this->db->from('vendas');
        $this->db->join('usuarios', 'usuarios.idUsuarios = vendas.usuarios_id');
        $this->db->order_by('idVendas', 'desc');
        $this->db->where('clientes_id', $cliente);
        $this->db->limit($limite);
        $this->db->order_by('idVendas', 'desc');

        return $this->db->get()->result();
    }

    public function getCompras($table, $fields, $where, $perpage, $start, $one, $array, $cliente)
    {
        // $fields costuma vir como '*', o que traria usuarios.senha pelo join.
        $this->db->select($fields === '*' ? 'vendas.*, ' . self::USUARIO_CAMPOS_PUBLICOS : $fields);
        $this->db->from($table);
        $this->db->join('usuarios', 'vendas.usuarios_id = usuarios.idUsuarios', 'left');
        $this->db->order_by('idVendas', 'desc');
        $this->db->where('clientes_id', $cliente);
        $this->db->limit($perpage, $start);
        $this->db->order_by('idVendas', 'desc');
        if ($where) {
            $this->db->where($where);
        }

        $query = $this->db->get();

        $result = ! $one ? $query->result() : $query->row();

        return $result;
    }

    public function getCobrancas($table, $fields, $where, $perpage, $start, $one, $array, $cliente)
    {
        // $fields costuma vir como '*', o que traria clientes.senha pelo join.
        $this->db->select($fields === '*'
            ? 'cobrancas.*, clientes.idClientes, clientes.nomeCliente, clientes.documento,
               clientes.telefone, clientes.celular, clientes.email, clientes.rua, clientes.numero,
               clientes.complemento, clientes.bairro, clientes.cidade, clientes.estado, clientes.cep'
            : $fields);
        $this->db->from($table);
        $this->db->join('clientes', 'cobrancas.clientes_id = clientes.idClientes', 'left');
        $this->db->where('clientes_id', $cliente);
        $this->db->order_by('expire_at', 'desc');
        $this->db->limit($perpage, $start);
        $this->db->order_by('idCobranca', 'desc');
        if ($where) {
            $this->db->where($where);
        }

        $query = $this->db->get();

        $result = ! $one ? $query->result() : $query->row();

        return $result;
    }

    public function getOs($table, $fields, $where, $perpage, $start, $one, $array, $cliente)
    {
        // $fields costuma vir como '*', o que traria usuarios.senha pelo join.
        $this->db->select($fields === '*' ? 'os.*, ' . OS_STATUS_CAMPOS . ', ' . self::USUARIO_CAMPOS_PUBLICOS : $fields);
        $this->db->from($table);
        $this->db->join('usuarios', 'os.usuarios_id = usuarios.idUsuarios', 'left');
        osStatusJuntar($this->db);
        $this->db->where('clientes_id', $cliente);
        $this->db->limit($perpage, $start);
        $this->db->order_by('idOs', 'desc');
        if ($where) {
            $this->db->where($where);
        }

        $query = $this->db->get();

        $result = ! $one ? $query->result() : $query->row();

        return $result;
    }

    public function count($table, $cliente)
    {
        $this->db->where('clientes_id', $cliente);

        return $this->db->count_all_results($table);
    }

    /**
     * OS do cliente que ainda não terminaram: fora das etapas finalizada,
     * faturada e cancelada (como na v5, conta os orçamentos).
     */
    public function contarOsEmAndamento($cliente): int
    {
        return (int) $this->db->where('clientes_id', $cliente)
            ->where_not_in('status_id', osStatusIdsDasEtapas('finalizada', 'faturada', 'cancelada') ?: [0])
            ->count_all_results('os');
    }

    public function getDados()
    {
        $this->db->where('idclientes', $this->session->userdata('cliente_id'));
        $this->db->limit(1);

        return $this->db->get('clientes')->row();
    }

    public function edit($table, $data, $fieldID, $ID)
    {
        $this->db->where($fieldID, $ID);
        $this->db->update($table, $data);

        if ($this->db->affected_rows() >= 0) {
            if ($table === 'clientes' && $fieldID === 'idClientes' && isset($data['senha'])) {
                $this->load->library('Api_sessoes');
                $this->api_sessoes->encerrarDoCliente((int) $ID);
            }

            return true;
        }

        return false;
    }
}

/* End of file conecte_model.php */
/* Location: ./application/models/conecte_model.php */
