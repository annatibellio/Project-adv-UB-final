CREATE TABLE IF NOT EXISTS `preferencias_usuario` (
  `usuario_id`    INT UNSIGNED NOT NULL PRIMARY KEY,
  `tema`          ENUM('claro','escuro') NULL DEFAULT NULL,
  `atualizado_em` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT `fk_preferencias_usuario` FOREIGN KEY (`usuario_id`) REFERENCES `usuarios` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

INSERT IGNORE INTO `configuracoes` (`chave`, `valor`) VALUES ('tema', 'claro');
