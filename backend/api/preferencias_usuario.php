<?php
/**
 * GET preferencias_usuario.php
 * PUT preferencias_usuario.php { tema: "", "claro" ou "escuro" }
 * A preferência vazia herda o tema geral do sistema.
 */
require_once __DIR__ . '/../config/api.php';

$usuario = exigirLogin();
$pdo = getConexao();
$metodo = metodoHttp();

if ($metodo === 'GET') {
    $stmt = $pdo->prepare('SELECT tema FROM preferencias_usuario WHERE usuario_id = :id');
    $stmt->execute(['id' => $usuario['id']]);
    $tema = $stmt->fetchColumn();
    respostaJson(['sucesso' => true, 'tema' => $tema === false ? null : $tema]);
}

if ($metodo === 'PUT') {
    exigirCsrf();
    $dados = lerCorpoJson();
    if (!isset($dados['tema']) || !is_string($dados['tema'])) {
        erro('Escolha um tema válido.');
    }
    $tema = trim($dados['tema']);
    if (!in_array($tema, ['', 'claro', 'escuro'], true)) {
        erro('Escolha um tema válido.');
    }
    $temaSalvo = $tema === '' ? null : $tema;

    $stmt = $pdo->prepare('SELECT tema FROM preferencias_usuario WHERE usuario_id = :id');
    $stmt->execute(['id' => $usuario['id']]);
    $anterior = $stmt->fetchColumn();
    if ($anterior === false) {
        $anterior = null;
    }

    emTransacao($pdo, function () use ($pdo, $usuario, $temaSalvo, $anterior) {
        if ($temaSalvo === null) {
            $pdo->prepare('DELETE FROM preferencias_usuario WHERE usuario_id = :id')
                ->execute(['id' => $usuario['id']]);
        } else {
            $pdo->prepare('INSERT INTO preferencias_usuario (usuario_id, tema) VALUES (:id, :tema)
                ON DUPLICATE KEY UPDATE tema = VALUES(tema)')
                ->execute(['id' => $usuario['id'], 'tema' => $temaSalvo]);
        }

        if ($anterior !== $temaSalvo) {
            registrarAuditoria('editar', 'preferencias_usuario', (int) $usuario['id'],
                'Preferência pessoal de tema alterada',
                ['tema' => $anterior ?? 'padrão do sistema'],
                ['tema' => $temaSalvo ?? 'padrão do sistema']);
        }
    });

    $temaSistema = configuracao('tema', 'claro') === 'escuro' ? 'escuro' : 'claro';
    respostaJson([
        'sucesso' => true,
        'mensagem' => 'Preferências salvas.',
        'tema' => $temaSalvo,
        'temaEfetivo' => $temaSalvo ?? $temaSistema,
    ]);
}

erro('Método não permitido.', 405);
