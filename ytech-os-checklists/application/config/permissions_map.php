<?php

defined('BASEPATH') or exit('No direct script access allowed');

/*
| -------------------------------------------------------------------------
| Mapa de permissões das rotas do painel
| -------------------------------------------------------------------------
|
| Todo controller que estende MY_Controller passa por este mapa antes de o
| método rodar. Método público que não está aqui é negado, então criar uma
| rota nova exige declarar quem pode acessá-la.
|
| Chaves: nome do controller => nome do método, como aparecem no código. A
| comparação ignora maiúsculas e minúsculas, do mesmo jeito que o roteador do
| CodeIgniter.
|
| Valores aceitos:
|
|   'vCliente'                       exige essa permissão
|   ['aOs', 'eOs']                   exige qualquer uma das permissões
|   ['todas' => ['rVenda', 'rOs']]   exige todas as permissões
|   '*'                              qualquer usuário logado
|   false                            não é rota: método público usado só
|                                    internamente, negado quando chamado
|                                    pela URL
|
| As checagens dentro de cada método continuam no lugar. Este mapa é a
| primeira barreira, não a única. tests/Unit/PermissionsMapTest.php confere
| que todo método público está mapeado e que a regra daqui bate com a
| checagem que o método já faz.
*/

$config['permissions_map'] = [
    'Arquivos' => [
        'index' => 'vArquivo',
        'gerenciar' => 'vArquivo',
        'adicionar' => 'aArquivo',
        'editar' => 'eArquivo',
        'download' => 'vArquivo',
        'excluir' => 'dArquivo',
    ],

    // O construtor exige cAuditoria para todos os métodos.
    'Auditoria' => [
        'index' => 'cAuditoria',
        'clean' => 'cAuditoria',
    ],

    'Clientes' => [
        'index' => 'vCliente',
        'gerenciar' => 'vCliente',
        'adicionar' => 'aCliente',
        'cadastroRapido' => 'aCliente',
        'editar' => 'eCliente',
        'visualizar' => 'vCliente',
        'excluir' => 'dCliente',
    ],

    // Catálogo da biblioteca de componentes. O construtor responde 404 fora
    // de development, antes da checagem de login.
    'Componentes' => [
        'index' => '*',
    ],

    'Cobrancas' => [
        'index' => 'vCobranca',
        'cobrancas' => 'vCobranca',
        'visualizar' => 'vCobranca',
        'enviarEmail' => 'eCobranca',
        'adicionar' => 'aCobranca',
        'atualizar' => 'eCobranca',
        'confirmarPagamento' => 'eCobranca',
        'cancelar' => 'eCobranca',
        'excluir' => 'dCobranca',
    ],

    'Financeiro' => [
        'index' => 'vLancamento',
        'lancamentos' => 'vLancamento',
        'adicionar' => 'aLancamento',
        'editar' => 'eLancamento',
        'excluirLancamento' => 'dLancamento',
        'autoCompleteClienteFornecedor' => ['vLancamento', 'aLancamento', 'eLancamento'],
    ],

    'Checklists' => [
        'index' => 'cChecklist',
        'modelos' => 'cChecklist',
        'adicionarModelo' => 'cChecklist',
        'editarModelo' => 'cChecklist',
        'excluirModelo' => 'cChecklist',
        'categorias' => 'cChecklist',
        'alternarCategoria' => 'cChecklist',
        'daOs' => ['todas' => ['vChecklist', 'vOs']],
        'iniciar' => ['todas' => ['aChecklist', 'vOs']],
        'preencher' => ['todas' => ['eChecklist', 'vOs']],
        'visualizar' => ['todas' => ['vChecklist', 'vOs']],
        'imprimir' => ['todas' => ['vChecklist', 'vOs']],
        'pdf' => ['todas' => ['vChecklist', 'vOs']],
        'foto' => ['todas' => ['vChecklist', 'vOs']],
        'enviarFoto' => ['todas' => ['eChecklist', 'vOs']],
        'excluirFoto' => ['todas' => ['eChecklist', 'vOs']],
        'excluir' => ['todas' => ['dChecklist', 'vOs']],
    ],
    'Garantias' => [
        'index' => 'vGarantia',
        'gerenciar' => 'vGarantia',
        'visualizar' => 'vGarantia',
        'imprimir' => 'vGarantia',
        'imprimirGarantiaOs' => 'vGarantia',
        'adicionar' => 'aGarantia',
        'editar' => 'eGarantia',
        'excluir' => 'dGarantia',
    ],

    'Mapos' => [
        // Painel, conta do próprio usuário e busca. A busca filtra cada grupo
        // de resultado pela permissão de visualização correspondente.
        'index' => '*',
        'minhaConta' => '*',
        'alterarSenha' => '*',
        'salvarTemaModo' => '*',
        'salvarTemaCor' => '*',
        'doisFatores' => '*',
        'ativarDoisFatores' => '*',
        'novosCodigosDoisFatores' => '*',
        'desativarDoisFatores' => '*',
        'pesquisar' => '*',
        'buscaRapida' => '*',
        'calendario' => 'vOs',
        'painelOs' => 'vOs',
        'painelVendas' => 'vVenda',
        'painelGraficoOs' => 'vOs',
        'uploadUserImage' => 'cUsuario',
        'backup' => 'cBackup',
        // Cadastrar, editar e trocar o logo do emitente são POST em emitente.
        'emitente' => 'cEmitente',
        'emails' => 'cEmail',
        'excluirEmail' => 'cEmail',
        'configurar' => 'cSistema',
        'atualizarBanco' => 'cSistema',
        'atualizacao' => 'cSistema',
        'atualizarMapos' => 'cSistema',
    ],

    'Os' => [
        'index' => 'vOs',
        'gerenciar' => 'vOs',
        'visualizar' => 'vOs',
        'imprimir' => 'vOs',
        'imprimirTermica' => 'vOs',
        'enviar_email' => 'eOs',
        'downloadanexo' => 'vOs',
        'anexo' => 'vOs',
        'adicionar' => 'aOs',
        'editar' => 'eOs',
        // Itens, anexos, anotações, desconto e faturamento da tela da OS (JSON).
        'adicionarProduto' => 'eOs',
        'excluirProduto' => 'eOs',
        'descontoProduto' => 'eOs',
        'descontoServico' => 'eOs',
        'adicionarServico' => 'eOs',
        'excluirServico' => 'eOs',
        'anexar' => 'eOs',
        'excluirAnexo' => 'eOs',
        'adicionarDesconto' => 'eOs',
        'faturar' => 'eOs',
        'adicionarAnotacao' => 'eOs',
        'excluirAnotacao' => 'eOs',
        'excluir' => 'dOs',
        'autoCompleteProduto' => ['aOs', 'eOs'],
        'autoCompleteTermoGarantia' => ['aOs', 'eOs'],
        'autoCompleteServico' => ['aOs', 'eOs'],
        'autoCompleteProdutoSaida' => ['aOs', 'eOs', 'aVenda', 'eVenda'],
        'autoCompleteCliente' => ['aOs', 'eOs', 'rOs', 'aVenda', 'eVenda', 'rVenda'],
        'autoCompleteUsuario' => ['aOs', 'eOs', 'rOs', 'aVenda', 'eVenda', 'rVenda'],
        // Auxiliares da geração do QR Code do PIX, chamados por visualizar()
        // e imprimir(). Não são rotas.
        'validarCPF' => false,
        'validarCNPJ' => false,
        'formatarChave' => false,
    ],

    // O construtor exige cPermissao para todos os métodos.
    'Permissoes' => [
        'index' => 'cPermissao',
        'gerenciar' => 'cPermissao',
        'adicionar' => 'cPermissao',
        'editar' => 'cPermissao',
        'desativar' => 'cPermissao',
    ],

    'Produtos' => [
        'index' => 'vProduto',
        'gerenciar' => 'vProduto',
        'visualizar' => 'vProduto',
        'adicionar' => 'aProduto',
        'editar' => 'eProduto',
        'atualizar_estoque' => 'eProduto',
        'excluir' => 'dProduto',
    ],

    'Relatorios' => [
        // index() só redireciona para o painel.
        'index' => '*',
        'clientes' => 'rCliente',
        'clientesCustom' => 'rCliente',
        'clientesRapid' => 'rCliente',
        'produtos' => 'rProduto',
        'produtosRapid' => 'rProduto',
        'produtosRapidMin' => 'rProduto',
        'produtosCustom' => 'rProduto',
        // Hoje não verifica permissão nenhuma. Mantido como está para não
        // mudar comportamento neste PR; ver a descrição do #2866.
        'produtosEtiquetas' => 'rProduto',
        'sku' => ['todas' => ['rVenda', 'rOs']],
        'skuRapid' => ['todas' => ['rVenda', 'rOs']],
        'skuCustom' => ['todas' => ['rVenda', 'rOs']],
        'servicos' => 'rServico',
        'servicosCustom' => 'rServico',
        'servicosRapid' => 'rServico',
        'os' => 'rOs',
        'osRapid' => 'rOs',
        'osCustom' => 'rOs',
        'financeiro' => 'rFinanceiro',
        'financeiroRapid' => 'rFinanceiro',
        'financeiroCustom' => 'rFinanceiro',
        'receitasBrutasMei' => 'rFinanceiro',
        'receitasBrutasRapid' => 'rFinanceiro',
        'receitasBrutasCustom' => 'rFinanceiro',
        'vendas' => 'rVenda',
        'vendasRapid' => 'rVenda',
        'vendasCustom' => 'rVenda',
    ],

    'Servicos' => [
        'index' => 'vServico',
        'gerenciar' => 'vServico',
        'adicionar' => 'aServico',
        'editar' => 'eServico',
        'excluir' => 'dServico',
    ],

    // O construtor exige cUsuario para todos os métodos.
    'Usuarios' => [
        'index' => 'cUsuario',
        'gerenciar' => 'cUsuario',
        'adicionar' => 'cUsuario',
        'editar' => 'cUsuario',
        'excluir' => 'cUsuario',
        'redefinirDoisFatores' => 'cUsuario',
    ],

    'Vendas' => [
        'index' => 'vVenda',
        'gerenciar' => 'vVenda',
        'visualizar' => 'vVenda',
        'imprimir' => 'vVenda',
        'imprimirTermica' => 'vVenda',
        'imprimirVendaOrcamento' => 'vVenda',
        'adicionar' => 'aVenda',
        'editar' => 'eVenda',
        // Produtos, desconto e faturamento da tela da venda (JSON). Os
        // autocompletes de produto, cliente e vendedor são os de
        // os/autoComplete*, que aceitam aVenda e eVenda.
        'adicionarProduto' => 'eVenda',
        'excluirProduto' => 'eVenda',
        'descontoProduto' => 'eVenda',
        'adicionarDesconto' => 'eVenda',
        'faturar' => 'eVenda',
        'excluir' => 'dVenda',
        // Auxiliares da geração do QR Code do PIX. Não são rotas.
        'validarCPF' => false,
        'validarCNPJ' => false,
        'formatarChave' => false,
    ],
];
