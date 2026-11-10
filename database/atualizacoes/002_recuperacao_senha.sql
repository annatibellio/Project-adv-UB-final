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
