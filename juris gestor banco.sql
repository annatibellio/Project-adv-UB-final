-- ============================================================
-- JURIS GESTOR (ADV UB) - banco de dados para o phpMyAdmin
--
-- COMO USAR (phpMyAdmin local, XAMPP/WAMP/Laragon):
--  1) Abra o phpMyAdmin, clique na aba "Importar" (pode ser na tela inicial).
--  2) Escolha este arquivo e clique em Executar.
--     Ele cria o banco "advub" sozinho e já cria tudo dentro dele.
--  3) No arquivo .env do projeto, deixe DB_NAME=advub, DB_USER=root e DB_PASS vazio
--     (ou o usuário e senha que você usa no seu MySQL).
--  4) Entre no sistema com o administrador inicial (veja mais abaixo no arquivo).
--
-- Este arquivo NÃO insere clientes nem processos. Só cria o administrador inicial
-- (admin@advub.com / Admin@2026).
-- ============================================================

CREATE DATABASE IF NOT EXISTS `advub`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `advub`;

SET NAMES utf8mb4;

-- ------------------------------------------------------------
-- Usuários do sistema (MASTER ADMIN e ESTAGIÁRIO)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `usuarios` (
  `id`                INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `nome`              VARCHAR(150) NOT NULL,
  `email`             VARCHAR(150) NOT NULL UNIQUE,
  `senha_hash`        VARCHAR(255) NOT NULL,
  `oab`               VARCHAR(30)  NULL,
  `perfil`            ENUM('master_admin','estagiario') NOT NULL DEFAULT 'estagiario',
  `ativo`             TINYINT(1)   NOT NULL DEFAULT 1,
  `tentativas_falhas` INT UNSIGNED NOT NULL DEFAULT 0,
  `bloqueado_ate`     DATETIME     NULL,
  `ultimo_login`      DATETIME     NULL,
  `criado_em`         DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `atualizado_em`     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- Preferências pessoais (NULL significa usar a configuração geral do sistema)
CREATE TABLE IF NOT EXISTS `preferencias_usuario` (
  `usuario_id`    INT UNSIGNED NOT NULL PRIMARY KEY,
  `tema`          ENUM('claro','escuro') NULL DEFAULT NULL,
  `atualizado_em` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT `fk_preferencias_usuario` FOREIGN KEY (`usuario_id`) REFERENCES `usuarios` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- Configurações gerais (chave e valor)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `configuracoes` (
  `chave`         VARCHAR(60) NOT NULL PRIMARY KEY,
  `valor`         TEXT        NULL,
  `atualizado_em` DATETIME    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `atualizado_por` INT UNSIGNED NULL
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- Permissões do perfil estagiário (o MASTER ADMIN sempre pode tudo)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `permissoes_perfil` (
  `perfil`    VARCHAR(30) NOT NULL,
  `permissao` VARCHAR(60) NOT NULL,
  PRIMARY KEY (`perfil`, `permissao`)
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- Sessões abertas (permite ao administrador encerrar acessos)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `sessoes_usuario` (
  `id`            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `sessao_hash`   CHAR(64)     NOT NULL UNIQUE,
  `usuario_id`    INT UNSIGNED NOT NULL,
  `ip`            VARCHAR(45)  NULL,
  `user_agent`    VARCHAR(255) NULL,
  `criado_em`     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `ultimo_acesso` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `revogada`      TINYINT(1)   NOT NULL DEFAULT 0,
  KEY `idx_sessao_usuario` (`usuario_id`),
  CONSTRAINT `fk_sessao_usuario` FOREIGN KEY (`usuario_id`) REFERENCES `usuarios` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- Códigos de recuperação de senha ("Esqueci minha senha")
-- O código fica guardado só como hash e vale por 15 minutos.
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `recuperacao_senha` (
  `id`          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `usuario_id`  INT UNSIGNED     NOT NULL,
  `codigo_hash` VARCHAR(255)     NOT NULL,
  `tentativas`  TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `expira_em`   DATETIME         NOT NULL,
  `usado_em`    DATETIME         NULL,
  `ip`          VARCHAR(45)      NULL,
  `criado_em`   DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY `idx_rec_usuario` (`usuario_id`, `criado_em`),
  KEY `idx_rec_ip` (`ip`, `criado_em`),
  CONSTRAINT `fk_rec_usuario` FOREIGN KEY (`usuario_id`) REFERENCES `usuarios` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- Clientes
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `clientes` (
  `id`            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `tipo_pessoa`   ENUM('PF','PJ') NOT NULL DEFAULT 'PF',
  `nome`          VARCHAR(150) NOT NULL,
  `cpf_cnpj`      VARCHAR(14)  NOT NULL UNIQUE,   -- só números
  `email`         VARCHAR(150) NULL,
  `telefone`      VARCHAR(30)  NULL,
  `endereco`      VARCHAR(200) NULL,
  `cidade`        VARCHAR(80)  NULL,
  `uf`            CHAR(2)      NULL,
  `observacoes`   TEXT         NULL,
  `ativo`         TINYINT(1)   NOT NULL DEFAULT 1,
  `criado_por`    INT UNSIGNED NULL,
  `criado_em`     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `atualizado_em` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY `idx_cliente_nome` (`nome`),
  CONSTRAINT `fk_cliente_criador` FOREIGN KEY (`criado_por`) REFERENCES `usuarios` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB;

-- Histórico de relacionamento com o cliente (só inclui, nunca altera)
CREATE TABLE IF NOT EXISTS `cliente_interacoes` (
  `id`           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `cliente_id`   INT UNSIGNED NOT NULL,
  `tipo`         VARCHAR(30)  NOT NULL,
  `descricao`    TEXT         NOT NULL,
  `data_hora`    DATETIME     NOT NULL,
  `usuario_id`   INT UNSIGNED NULL,
  `usuario_nome` VARCHAR(150) NOT NULL,
  `criado_em`    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY `idx_interacao_cliente` (`cliente_id`),
  CONSTRAINT `fk_interacao_cliente` FOREIGN KEY (`cliente_id`) REFERENCES `clientes` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_interacao_usuario` FOREIGN KEY (`usuario_id`) REFERENCES `usuarios` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- Processos
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `processos` (
  `id`                  INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `numero_cnj`          VARCHAR(30)  NOT NULL UNIQUE,
  `cliente_id`          INT UNSIGNED NOT NULL,
  `area`                VARCHAR(40)  NOT NULL,
  `tribunal`            VARCHAR(80)  NOT NULL,
  `comarca`             VARCHAR(100) NULL,
  `vara`                VARCHAR(150) NOT NULL,
  `parte_contraria`     VARCHAR(150) NULL,
  `partes_envolvidas`   TEXT         NULL,
  `advogado_id`         INT UNSIGNED NOT NULL,
  `fase`                VARCHAR(40)  NOT NULL,
  `situacao`            VARCHAR(30)  NOT NULL,
  `data_distribuicao`   DATE         NOT NULL,
  `valor_causa`         DECIMAL(14,2) NULL,
  `observacoes`         TEXT         NULL,
  `criado_por`          INT UNSIGNED NULL,
  `criado_em`           DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `atualizado_em`       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY `idx_processo_cliente` (`cliente_id`),
  KEY `idx_processo_situacao` (`situacao`),
  CONSTRAINT `fk_processo_cliente`  FOREIGN KEY (`cliente_id`)  REFERENCES `clientes` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_processo_advogado` FOREIGN KEY (`advogado_id`) REFERENCES `usuarios` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_processo_criador`  FOREIGN KEY (`criado_por`)  REFERENCES `usuarios` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- Movimentações: cada uma é um evento novo, o histórico não é reescrito
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `movimentacoes` (
  `id`            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `processo_id`   INT UNSIGNED NOT NULL,
  `tipo`          VARCHAR(30)  NOT NULL,
  `descricao`     TEXT         NOT NULL,
  `fase_anterior` VARCHAR(40)  NULL,
  `fase_nova`     VARCHAR(40)  NULL,
  `data_hora`     DATETIME     NOT NULL,
  `usuario_id`    INT UNSIGNED NULL,
  `usuario_nome`  VARCHAR(150) NOT NULL,
  `criado_em`     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY `idx_mov_processo` (`processo_id`, `data_hora`),
  CONSTRAINT `fk_mov_processo` FOREIGN KEY (`processo_id`) REFERENCES `processos` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_mov_usuario`  FOREIGN KEY (`usuario_id`)  REFERENCES `usuarios` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- Prazos processuais
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `prazos` (
  `id`              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `processo_id`     INT UNSIGNED NOT NULL,
  `titulo`          VARCHAR(200) NOT NULL,
  `descricao`       TEXT         NULL,
  `data_vencimento` DATE         NOT NULL,
  `responsavel_id`  INT UNSIGNED NOT NULL,
  `status`          ENUM('pendente','cumprido','cancelado') NOT NULL DEFAULT 'pendente',
  `concluido_em`    DATETIME     NULL,
  `concluido_por`   INT UNSIGNED NULL,
  `criado_por`      INT UNSIGNED NULL,
  `criado_em`       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `atualizado_em`   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY `idx_prazo_venc` (`status`, `data_vencimento`),
  CONSTRAINT `fk_prazo_processo`    FOREIGN KEY (`processo_id`)    REFERENCES `processos` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_prazo_responsavel` FOREIGN KEY (`responsavel_id`) REFERENCES `usuarios` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_prazo_concluidor`  FOREIGN KEY (`concluido_por`)  REFERENCES `usuarios` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_prazo_criador`     FOREIGN KEY (`criado_por`)     REFERENCES `usuarios` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- Audiências
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `audiencias` (
  `id`            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `processo_id`   INT UNSIGNED NULL,
  `data_hora`     DATETIME     NOT NULL,
  `tipo`          VARCHAR(60)  NOT NULL,
  `local_vara`    VARCHAR(150) NOT NULL,
  `parte_adversa` VARCHAR(150) NULL,
  `status`        ENUM('Agendada','Confirmada','Realizada','Cancelada') NOT NULL DEFAULT 'Agendada',
  `observacoes`   TEXT         NULL,
  `criado_por`    INT UNSIGNED NULL,
  `criado_em`     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `atualizado_em` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY `idx_audiencia_data` (`data_hora`),
  CONSTRAINT `fk_audiencia_processo` FOREIGN KEY (`processo_id`) REFERENCES `processos` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_audiencia_criador`  FOREIGN KEY (`criado_por`)  REFERENCES `usuarios` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- Compromissos da agenda (reuniões e outros)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `compromissos` (
  `id`            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `titulo`        VARCHAR(200) NOT NULL,
  `tipo`          VARCHAR(40)  NOT NULL DEFAULT 'Compromisso',
  `data`          DATE         NOT NULL,
  `hora`          TIME         NULL,
  `processo_id`   INT UNSIGNED NULL,
  `descricao`     TEXT         NULL,
  `criado_por`    INT UNSIGNED NULL,
  `criado_em`     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `atualizado_em` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY `idx_compromisso_data` (`data`),
  CONSTRAINT `fk_compromisso_processo` FOREIGN KEY (`processo_id`) REFERENCES `processos` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_compromisso_criador`  FOREIGN KEY (`criado_por`)  REFERENCES `usuarios` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- Documentos (podem ou não estar ligados a processo e cliente)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `documentos` (
  `id`            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `nome`          VARCHAR(200) NOT NULL,
  `tipo`          VARCHAR(40)  NOT NULL,
  `processo_id`   INT UNSIGNED NULL,
  `cliente_id`    INT UNSIGNED NULL,
  `arquivo_nome`  VARCHAR(255) NOT NULL,
  `arquivo_path`  VARCHAR(255) NOT NULL,
  `mime`          VARCHAR(100) NULL,
  `tamanho`       INT UNSIGNED NOT NULL DEFAULT 0,
  `hash_sha256`   CHAR(64)     NULL,
  `nivel_acesso`  ENUM('equipe','restrito') NOT NULL DEFAULT 'equipe',
  `enviado_por`   INT UNSIGNED NULL,
  `enviado_por_nome` VARCHAR(150) NOT NULL,
  `criado_em`     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `atualizado_em` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY `idx_doc_processo` (`processo_id`),
  KEY `idx_doc_cliente` (`cliente_id`),
  CONSTRAINT `fk_doc_processo` FOREIGN KEY (`processo_id`) REFERENCES `processos` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_doc_cliente`  FOREIGN KEY (`cliente_id`)  REFERENCES `clientes` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_doc_usuario`  FOREIGN KEY (`enviado_por`) REFERENCES `usuarios` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- Auditoria: sem chave estrangeira de propósito, para o histórico
-- continuar existindo mesmo se o usuário ou o registro forem excluídos
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `auditoria` (
  `id`            BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `usuario_id`    INT UNSIGNED NULL,
  `usuario_nome`  VARCHAR(150) NOT NULL,
  `usuario_perfil` VARCHAR(30) NULL,
  `acao`          VARCHAR(30)  NOT NULL,
  `entidade`      VARCHAR(40)  NOT NULL,
  `entidade_id`   INT UNSIGNED NULL,
  `descricao`     VARCHAR(500) NOT NULL,
  `dados_antes`   LONGTEXT     NULL,
  `dados_depois`  LONGTEXT     NULL,
  `ip`            VARCHAR(45)  NULL,
  `user_agent`    VARCHAR(255) NULL,
  `criado_em`     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY `idx_aud_data` (`criado_em`),
  KEY `idx_aud_usuario` (`usuario_id`),
  KEY `idx_aud_entidade` (`entidade`, `entidade_id`)
) ENGINE=InnoDB;

-- Controle de versão do banco (usado pelo script de atualização)
CREATE TABLE IF NOT EXISTS `versao_banco` (
  `versao`      INT UNSIGNED NOT NULL PRIMARY KEY,
  `descricao`   VARCHAR(200) NOT NULL,
  `aplicado_em` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- Dados técnicos iniciais (não são dados de clientes nem de processos)
-- ------------------------------------------------------------
INSERT IGNORE INTO `versao_banco` (`versao`, `descricao`) VALUES
(1, 'Estrutura inicial'),
(2, '002_recuperacao_senha'),
(3, '003_bloqueio_login_5_minutos'),
(4, '004_preferencias_usuario');

INSERT IGNORE INTO `configuracoes` (`chave`, `valor`) VALUES
('escritorio_nome', 'Juris Gestor'),
('escritorio_cnpj', ''),
('escritorio_oab', ''),
('escritorio_endereco', ''),
('escritorio_telefone', ''),
('escritorio_email', ''),
('escritorio_site', ''),
('itens_por_pagina', '10'),
('prazo_alerta_dias', '5'),
('alerta_prazos_ativo', '1'),
('alerta_audiencias_ativo', '1'),
('alerta_audiencias_dias', '7'),
('tema', 'claro'),
('sessao_timeout_min', '60'),
('login_max_tentativas', '5'),
('login_bloqueio_min', '5'),
('senha_min_tamanho', '8');

-- O que o estagiário pode fazer no começo (o administrador pode mudar em Configurações)
INSERT IGNORE INTO `permissoes_perfil` (`perfil`, `permissao`) VALUES
('estagiario', 'clientes.ver'),
('estagiario', 'clientes.interacoes'),
('estagiario', 'processos.ver'),
('estagiario', 'movimentacoes.registrar'),
('estagiario', 'prazos.ver'),
('estagiario', 'agenda.ver'),
('estagiario', 'documentos.ver');

-- ------------------------------------------------------------
-- Administrador inicial (já vem pronto para você entrar)
--   E-mail: admin@advub.com
--   Senha:  Admin@2026
-- TROQUE A SENHA no primeiro acesso (botão "Alterar senha" no menu lateral).
-- Depois, em Usuários, o administrador cadastra os outros (advogados e estagiários).
-- ------------------------------------------------------------
INSERT IGNORE INTO `usuarios` (`nome`, `email`, `senha_hash`, `perfil`, `ativo`) VALUES
('Administrador', 'admin@advub.com', '$2y$12$WCMmUjp1noN7CZveBi69X.ecfoIWsWOwxj111A3yBpz6jpaKa7Qrm', 'master_admin', 1);

-- ------------------------------------------------------------
-- Travas no próprio banco: auditoria só aceita inclusão e
-- movimentação registrada não pode ser editada
-- ------------------------------------------------------------
DROP TRIGGER IF EXISTS `auditoria_sem_update`;
DROP TRIGGER IF EXISTS `auditoria_sem_delete`;
DROP TRIGGER IF EXISTS `movimentacoes_sem_update`;

DELIMITER $$
CREATE TRIGGER `auditoria_sem_update` BEFORE UPDATE ON `auditoria`
FOR EACH ROW
BEGIN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Registros de auditoria nao podem ser alterados';
END$$

CREATE TRIGGER `auditoria_sem_delete` BEFORE DELETE ON `auditoria`
FOR EACH ROW
BEGIN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Registros de auditoria nao podem ser excluidos';
END$$

CREATE TRIGGER `movimentacoes_sem_update` BEFORE UPDATE ON `movimentacoes`
FOR EACH ROW
BEGIN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Movimentacoes registradas nao podem ser alteradas';
END$$
DELIMITER ;
