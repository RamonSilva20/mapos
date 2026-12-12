<?php

/**
 * Corrige bancos onde a migration 20261209110000 já foi registrada antes da
 * coluna observacaoCliente ser acrescentada ao módulo de checklists.
 */
class Migration_add_observacao_cliente_checklist extends CI_Migration
{
    public function up()
    {
        if (! $this->db->field_exists('observacaoCliente', 'os_checklist_respostas')) {
            $this->db->query('ALTER TABLE `os_checklist_respostas` ADD COLUMN `observacaoCliente` TINYINT(1) NOT NULL DEFAULT 0 AFTER `observacao`');
        }

        if (! $this->db->field_exists('observacaoCliente', 'os_checklist_respostas')) {
            throw new RuntimeException('Não foi possível adicionar observacaoCliente às respostas dos checklists; veja o log da aplicação.');
        }
    }

    public function down()
    {
        if ($this->db->field_exists('observacaoCliente', 'os_checklist_respostas')) {
            $this->db->query('ALTER TABLE `os_checklist_respostas` DROP COLUMN `observacaoCliente`');
        }
    }
}
