<?php
/**
 * API de Sessões ativas (só master).
 *
 * GET    sessoes.php                 lista as sessões abertas
 * DELETE sessoes.php?id=3            encerra uma sessão
 * DELETE sessoes.php?usuario_id=2    encerra todas as sessões de um usuário
 */
require_once __DIR__ . '/../config/api.php';

$usuario = exigirLogin();
exigirPermissao('sessoes.gerenciar');
$pdo = getConexao();
$metodo = metodoHttp();
$meuHash = hash('sha256', session_id());
$limite = (int) configuracao('sessao_timeout_min', 60);

if ($metodo === 'GET') {
    $stmt = $pdo->prepare('SELECT s.id, s.usuario_id, u.nome, u.email, u.perfil, s.ip, s.user_agent, s.criado_em, s.ultimo_acesso,
        (s.sessao_hash = :meu) AS atual
        FROM sessoes_usuario s JOIN usuarios u ON u.id = s.usuario_id
        WHERE s.revogada = 0 AND s.ultimo_acesso >= DATE_SUB(NOW(), INTERVAL :lim MINUTE)
        ORDER BY s.ultimo_acesso DESC');
    $stmt->bindValue(':meu', $meuHash);
    $stmt->bindValue(':lim', $limite, PDO::PARAM_INT);
    $stmt->execute();
    respostaJson(['sucesso' => true, 'sessoes' => $stmt->fetchAll()]);
}

if ($metodo === 'DELETE') {
    if (!empty($_GET['usuario_id'])) {
        $alvo = (int) $_GET['usuario_id'];
        emTransacao($pdo, function () use ($pdo, $alvo, $meuHash) {
            $stmt = $pdo->prepare('UPDATE sessoes_usuario SET revogada = 1 WHERE usuario_id = :u AND sessao_hash <> :meu AND revogada = 0');
            $stmt->execute(['u' => $alvo, 'meu' => $meuHash]);
            registrarAuditoria('encerrar_sessao', 'usuario', $alvo, 'Sessões do usuário encerradas pelo administrador (' . $stmt->rowCount() . ')');
        });
        respostaJson(['sucesso' => true, 'mensagem' => 'Sessões encerradas.']);
    }

    $id = idDaUrl();
    $sessao = buscarOuFalhar($pdo, 'sessoes_usuario', $id, 'Sessão não encontrada.');
    if (hash_equals($meuHash, $sessao['sessao_hash'])) {
        erro('Esta é a sua sessão atual. Use o botão Sair.', 409);
    }
    emTransacao($pdo, function () use ($pdo, $id, $sessao) {
        $pdo->prepare('UPDATE sessoes_usuario SET revogada = 1 WHERE id = :id')->execute(['id' => $id]);
        registrarAuditoria('encerrar_sessao', 'usuario', (int) $sessao['usuario_id'], 'Sessão encerrada pelo administrador');
    });
    respostaJson(['sucesso' => true, 'mensagem' => 'Sessão encerrada.']);
}

erro('Método não permitido.', 405);
