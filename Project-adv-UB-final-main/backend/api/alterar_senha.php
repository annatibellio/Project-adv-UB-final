<?php
/**
 * POST alterar_senha.php  { senha_atual, nova_senha }
 * O próprio usuário troca a senha. As outras sessões dele são encerradas.
 */
require_once __DIR__ . '/../config/api.php';

if (metodoHttp() !== 'POST') {
    erro('Método não permitido.', 405);
}
$usuario = exigirLogin();

$d = lerCorpoJson();
$atual = (string) ($d['senha_atual'] ?? '');
$nova  = (string) ($d['nova_senha'] ?? '');
if ($atual === '' || $nova === '') {
    erro('Preencha a senha atual e a nova senha.');
}
validarSenhaNova($nova);

$pdo = getConexao();
$stmt = $pdo->prepare('SELECT senha_hash FROM usuarios WHERE id = :id');
$stmt->execute(['id' => $usuario['id']]);
$hashAtual = $stmt->fetchColumn();

if (!$hashAtual || !password_verify($atual, $hashAtual)) {
    erro('A senha atual está incorreta.', 403);
}
if (password_verify($nova, $hashAtual)) {
    erro('A nova senha precisa ser diferente da atual.');
}

emTransacao($pdo, function () use ($pdo, $usuario, $nova) {
    $up = $pdo->prepare('UPDATE usuarios SET senha_hash = :h WHERE id = :id');
    $up->execute(['h' => password_hash($nova, PASSWORD_DEFAULT), 'id' => $usuario['id']]);

    // encerra as outras sessões deste usuário
    $rev = $pdo->prepare('UPDATE sessoes_usuario SET revogada = 1 WHERE usuario_id = :id AND sessao_hash <> :h');
    $rev->execute(['id' => $usuario['id'], 'h' => hash('sha256', session_id())]);

    registrarAuditoria('editar', 'usuario', $usuario['id'], 'Usuário alterou a própria senha');
});

respostaJson(['sucesso' => true, 'mensagem' => 'Senha alterada com sucesso.']);
