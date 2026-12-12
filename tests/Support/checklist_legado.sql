-- Estrutura (sem dados) das tabelas de checklist do banco antigo da Ytech, extraída do dump de referência.
-- Usada por ChecklistMigrationTest para simular um banco com as tabelas antigas. Não contém nenhum registro.

CREATE TABLE `checklist_models` (
  `idChecklist` int(11) NOT NULL,
  `nomeModelo` varchar(255) NOT NULL,
  `ativo` tinyint(1) NOT NULL DEFAULT 1,
  `tipoServico` varchar(255) DEFAULT NULL,
  `tipoEquipamento` varchar(255) DEFAULT NULL,
  `dataCadastro` datetime NOT NULL,
  `dataModificacao` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `checklist_items` (
  `idItem` int(11) NOT NULL,
  `idChecklist` int(11) NOT NULL,
  `nomeItem` varchar(255) NOT NULL,
  `tipoResposta` enum('boolean','texto','numero','selecao_unica','selecao_multipla') NOT NULL,
  `opcoesResposta` text DEFAULT NULL,
  `obrigatorio` tinyint(1) NOT NULL DEFAULT 0,
  `ordem` int(11) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `os_checklist` (
  `idOsChecklist` int(11) NOT NULL,
  `idOs` int(11) NOT NULL,
  `idChecklist` int(11) NOT NULL,
  `dataPreenchimento` datetime NOT NULL,
  `preenchidoPor` int(11) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `os_checklist_respostas` (
  `idResposta` int(11) NOT NULL,
  `idOsChecklist` int(11) NOT NULL,
  `idItem` int(11) NOT NULL,
  `resposta` text NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

ALTER TABLE `checklist_models`
  ADD PRIMARY KEY (`idChecklist`);

ALTER TABLE `checklist_models`
  MODIFY `idChecklist` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `checklist_items`
  ADD PRIMARY KEY (`idItem`),
  ADD KEY `fk_checklist_items_model` (`idChecklist`);

ALTER TABLE `checklist_items`
  MODIFY `idItem` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `checklist_items`
  ADD CONSTRAINT `fk_checklist_items_model` FOREIGN KEY (`idChecklist`) REFERENCES `checklist_models` (`idChecklist`) ON DELETE CASCADE ON UPDATE CASCADE;

ALTER TABLE `os_checklist`
  ADD PRIMARY KEY (`idOsChecklist`),
  ADD KEY `fk_os_checklist_os` (`idOs`),
  ADD KEY `fk_os_checklist_model` (`idChecklist`),
  ADD KEY `fk_os_checklist_user` (`preenchidoPor`);

ALTER TABLE `os_checklist`
  MODIFY `idOsChecklist` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `os_checklist`
  ADD CONSTRAINT `fk_os_checklist_model` FOREIGN KEY (`idChecklist`) REFERENCES `checklist_models` (`idChecklist`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_os_checklist_os` FOREIGN KEY (`idOs`) REFERENCES `os` (`idOs`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_os_checklist_user` FOREIGN KEY (`preenchidoPor`) REFERENCES `usuarios` (`idUsuarios`) ON DELETE CASCADE ON UPDATE CASCADE;

ALTER TABLE `os_checklist_respostas`
  ADD PRIMARY KEY (`idResposta`),
  ADD KEY `fk_resposta_os_checklist` (`idOsChecklist`),
  ADD KEY `fk_resposta_item` (`idItem`);

ALTER TABLE `os_checklist_respostas`
  MODIFY `idResposta` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `os_checklist_respostas`
  ADD CONSTRAINT `fk_resposta_item` FOREIGN KEY (`idItem`) REFERENCES `checklist_items` (`idItem`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_resposta_os_checklist` FOREIGN KEY (`idOsChecklist`) REFERENCES `os_checklist` (`idOsChecklist`) ON DELETE CASCADE ON UPDATE CASCADE;
