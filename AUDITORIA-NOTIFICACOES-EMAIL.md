# Auditoria da correção de notificações por e-mail

**Data:** 11 de dezembro de 2026  
**Status:** correção implementada, pronta para revisão  
**Commit/PR:** não realizado

## Objetivo

Garantir que usuários inativos não recebam notificações por e-mail relacionadas a:

- criação ou edição de ordens de serviço;
- envio manual de ordens de serviço;
- criação de ordens de serviço pela área do cliente;
- criação de ordens de serviço pela API;
- cadastro de novos clientes.

## Resultado da auditoria

A causa raiz foi confirmada: os fluxos consultavam todos os usuários por meio de `getAll()` ou buscavam o técnico por `getById()`, sem aplicar `usuarios.situacao = 1`.

A correção centraliza a seleção de usuários elegíveis em consultas específicas para usuários ativos e padroniza o tratamento dos destinatários antes da inclusão na fila.

## Alterações realizadas

### Seleção de usuários ativos

Em [Usuarios_model.php](application/models/Usuarios_model.php):

- `getAtivos()` retorna somente usuários com `situacao = 1`;
- `getAtivoById()` retorna um usuário somente quando ele está ativo.

Esses métodos são usados nos fluxos de notificações de OS e cadastro de cliente.

### Notificações de OS

Os seguintes controladores passaram a consultar o técnico ativo:

- [Os.php](application/controllers/Os.php);
- [Mine.php](application/controllers/Mine.php);
- [OsController.php](application/controllers/api/v1/OsController.php).

Isso vale para notificações automáticas, envio manual, área do cliente e API.

### Cadastro de novo cliente

Em [Mine.php](application/controllers/Mine.php), o método `enviarEmailTecnicoNotificaClienteNovo()`:

- consulta somente usuários ativos;
- valida o e-mail do emitente;
- valida o e-mail do cliente;
- normaliza os destinatários;
- remove e-mails vazios, inválidos e duplicados;
- envia uma única notificação por endereço, sem diferenciar maiúsculas e minúsculas.

### Normalização dos destinatários

Em [general_helper.php](application/helpers/general_helper.php), `emailsDestinatarios()`:

- remove espaços no início e no fim;
- descarta valores não textuais;
- descarta e-mails vazios;
- valida o formato com `FILTER_VALIDATE_EMAIL`;
- elimina duplicidades usando a versão em minúsculas do endereço.

Os três métodos `enviarOsPorEmail()` usam essa regra comum.

## Cenários auditados

| Cenário | Resultado esperado | Resultado |
|---|---|---|
| Técnico ativo | Recebe a notificação | Coberto |
| Técnico inativo | Não recebe | Coberto |
| Administrador ativo | Recebe conforme as regras | Coberto |
| Administrador inativo | Não recebe | Coberto |
| E-mail vazio | Não entra na fila | Coberto |
| E-mail inválido | Não entra na fila | Coberto |
| E-mails duplicados | Gera uma única entrada | Coberto |
| Novo cliente cadastrado | Somente usuários ativos são notificados | Coberto |
| OS criada pela API | Respeita a situação do usuário | Implementado; sem teste específico da rota |

## Testes adicionados

Em [UsuariosPermissoesTest.php](tests/Unit/UsuariosPermissoesTest.php):

- `testNotificacoesSoBuscamUsuariosAtivos`;
- `testDestinatariosDeNotificacaoSaoValidosUnicosETrimados`.

Em [AreaDoClienteTest.php](tests/Unit/AreaDoClienteTest.php):

- `testNovoClienteNotificaSomenteUsuariosAtivosComEmailsValidosEUnicos`.

## Resultados da validação

| Validação | Resultado |
|---|---|
| Testes da área do cliente | 18 testes, 192 assertions aprovadas |
| Testes dos filtros de destinatários | 2 testes, 5 assertions aprovadas |
| Teste do fluxo de novo cliente | 1 teste, 2 assertions aprovadas |
| PHPStan | Sem erros |
| PHP CS Fixer | Aprovado |
| `git diff --check` | Aprovado |

## Observações

- O arquivo [package-lock.json](package-lock.json) já estava alterado antes desta correção e foi preservado sem alterações relacionadas ao trabalho.
- Não foi executada uma validação integral da suíte de testes; a validação foi focada nos fluxos afetados.
- Não foi criado commit nem Pull Request.
- A correção é genérica e não depende de personalizações específicas da Ytech.

## Conclusão

A correção elimina o envio para usuários inativos nos fluxos auditados e impede que destinatários vazios, inválidos ou duplicados sejam incluídos na fila. O comportamento está coberto por testes focados e a análise estática não encontrou erros.
