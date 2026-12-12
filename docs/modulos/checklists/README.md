# Módulo Checklists técnicos

## O que faz

- Administrador (`cChecklist`) cria **categorias** de equipamento e **modelos** com perguntas, sem programação.
- Tipos de resposta: Conforme / Não conforme / Não testado / Não aplicável; Sim ou não; texto livre; número; escolher uma opção; escolher várias.
- Cada pergunta: ordem, seção (agrupamento), obrigatória, e se aparece na via do cliente.
- Na OS (aba **Checklists**), o técnico inicia um checklist de **entrada**, **diagnóstico** ou **saída**, salva **rascunho** e continua depois, e **conclui**. Concluído vira só consulta.
- Histórico de preenchimentos por OS, com técnico, data e hora.
- **Fotos:** cada pergunta pode aceitar fotos (opção no modelo). Há também fotos gerais do equipamento. O envio é feito ao escolher o arquivo, sem perder as respostas da tela, e só no rascunho. JPG ou PNG, até 8 por pergunta e 40 por checklist; o maior lado é reduzido a 1600 px e é gerada uma miniatura.
- Impressão A4, **PDF gerado no servidor** (mPDF, com as fotos incorporadas) e **via do cliente**. A via do cliente traz só as perguntas marcadas como visíveis a ele e as fotos dessas perguntas; observações gerais e fotos gerais ficam só na via interna.

## Permissões

| Código | Faz |
|---|---|
| `cChecklist` | modelos e categorias |
| `vChecklist` | ver e imprimir |
| `aChecklist` | iniciar um checklist na OS |
| `eChecklist` | preencher (rascunho e conclusão) |
| `dChecklist` | excluir **rascunhos** |

Todas as ações que leem ou alteram um checklist de OS (ver, iniciar, preencher, imprimir, PDF, fotos e excluir) exigem também `vOs`.

## Rotas

`checklists/modelos`, `adicionarModelo`, `editarModelo/{id}`, `excluirModelo` (POST), `categorias`, `alternarCategoria` (POST), `daOs/{os}`, `iniciar` (POST), `preencher/{id}`, `visualizar/{id}`, `imprimir/{id}[?via=cliente]`, `pdf/{id}[?via=cliente]`, `enviarFoto` (POST, JSON), `excluirFoto` (POST, JSON), `foto/{idFoto}[/thumb]`, `excluir` (POST).

## Regras que não podem quebrar

1. O preenchimento usa o snapshot, nunca o modelo atual.
2. Concluído não se altera nem se exclui.
3. Modelo usado em OS não se exclui (desativa-se).
4. Valor inválido é erro mesmo no rascunho; pergunta obrigatória só exige resposta ao concluir.
5. Nada de `<script>` em view; tudo escapado com `e()`.
6. Observação de pergunta é interna por padrão; só vai ao cliente se o técnico marcar. A via do cliente é montada por `checklistMontarVia()` e a view nunca recebe o que é interno.
7. Salvar rascunho nunca depende de `affected_rows()`: roda em transação, com a linha travada e o status conferido.
8. Foto só entra e sai no rascunho, e só sai do disco por `Checklists::foto`, com permissão (nunca por URL pública).

## Observações e via do cliente

- Cada pergunta tem uma observação opcional. Ela é **interna**. Em perguntas visíveis ao cliente, o técnico pode marcar "Mostrar esta observação na via do cliente".
- A via do cliente traz apenas: perguntas marcadas como visíveis a ele, a resposta delas, as observações marcadas e as fotos dessas perguntas. Não saem as perguntas internas (nem resposta nem observação), as observações gerais do checklist nem as fotos gerais.

## Registros do sistema antigo

O sistema antigo não guardava o modelo da época. Por isso:

- Os checklists antigos ganham um snapshot **reconstruído** do modelo atual (migration e, por segurança, leitura), com **só as perguntas que têm resposta**. Perguntas sem resposta não entram: não há como saber se existiam.
- Resposta cuja pergunta já não existe aparece como "Pergunta não encontrada no modelo atual (ID n)".
- Etapa fica "não informada", a versão do modelo "não informada", e nada é marcado como visível ao cliente. Datas, técnico e respostas ficam como estavam.
- A tela avisa que o registro é reconstruído e o texto das perguntas pode ter mudado. Na tela da OS eles aparecem em "Registros do sistema antigo".
- Registro antigo é tratado como **concluído**: o sistema antigo não tinha rascunho.

## Exclusão de OS e histórico

A chave de `os_checklist.idOs` é `RESTRICT`. Checklist concluído é histórico: a exclusão da OS (pela tela, pela API) e a exclusão do cliente dono dela são recusadas com uma mensagem; cancele a OS. Rascunhos saem com a OS, com respostas, fotos e arquivos. Ver `docs/auditoria/REVISAO_2_CORRECOES.md` (decisão a homologar).

## Migrations

`20261209100000_create_checklists` e `20261209110000_add_checklist_fotos`. Tabelas criadas levam uma marca no `COMMENT`; o `down()` só apaga as marcadas e vazias, e nunca as do banco antigo. Se algo falhar, a migration lança exceção, a versão não é gravada e ela pode ser repetida. Antes de criar o índice único das respostas, ela procura duplicidades e, havendo, para sem alterar dados.

## Testes

| Arquivo | O que cobre | Como roda |
|---|---|---|
| `tests/Unit/ChecklistHelperTest.php` | regras puras, via do cliente, registros antigos | PHPUnit |
| `tests/Unit/ChecklistModelTest.php` | salvamentos, conclusão, rollback, exclusão, proteção do histórico (SQLite) | PHPUnit |
| `tests/Unit/ChecklistPermissoesTest.php` | permissões e vOs; ordem das proteções no núcleo | PHPUnit |
| `tests/Unit/ChecklistMigrationTest.php` | migrations em banco vazio e com tabelas antigas | PHPUnit **com** `MAPOS_TEST_MYSQL_HOST/USER/PASS` (MariaDB/MySQL de teste); sem isso, pulado |
| `tests/js/checklists.test.mjs` | módulos `modelo.js` e `fotos.js` | `npm run test:js` |

## Fora do escopo desta entrega (pendente)

- Entrega do documento na área do cliente.
- Anexos que não são imagem (PDF, documentos).
- Importação dos dados reais do banco antigo para além da reconstrução descrita (o dump enviado não tem dados).
