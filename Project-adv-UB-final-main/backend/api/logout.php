<?php
/** POST logout.php: encerra a sessão e registra a saída. */
require_once __DIR__ . '/../config/api.php';

if (metodoHttp() !== 'POST') {
    erro('Método não permitido.', 405);
}
exigirCsrf();

$usuario = usuarioAtual();
if ($usuario !== null) {
    registrarAuditoria('logout', 'usuario', $usuario['id'], 'Logout realizado');
}
encerrarSessaoAtual();

respostaJson(['sucesso' => true, 'mensagem' => 'Você saiu do sistema.']);
