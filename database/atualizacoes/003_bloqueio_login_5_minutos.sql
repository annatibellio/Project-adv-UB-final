INSERT INTO configuracoes (chave, valor) VALUES ('login_bloqueio_min', '5')
ON DUPLICATE KEY UPDATE valor = '5';
