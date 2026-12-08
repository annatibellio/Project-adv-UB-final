<?php
/**
 * POST login.php  { email, senha }
 * Confere a senha, bloqueia por excesso de tentativas e abre a sessão.
 */
require_once __DIR__ . '/../config/api.php';

if (metodoHttp() !== 'POST') {
    erro('Método não permitido.', 405);
}
exigirCsrf();

$dados = lerCorpoJson();
$email = trim((string) ($dados['email'] ?? ''));
$senha = (string) ($dados['senha'] ?? '');

if ($email === '' || $senha === '') {
    erro('Preencha o e-mail e a senha.');
}
if (mb_strlen($email) > 150 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    erro('Digite um e-mail válido.');
}
if (mb_strlen($senha) > 100) {
    erro('A senha excede o limite permitido.');
}
$email = mb_strtolower($email);

$pdo = getConexao();
$visitante = ['id' => null, 'nome' => '(não autenticado)', 'perfil' => null];

$resultado = emTransacao($pdo, function () use ($pdo, $email, $senha, $visitante) {
    $stmt = $pdo->prepare('SELECT id, nome, email, senha_hash, perfil, ativo, tentativas_falhas, bloqueado_ate
        FROM usuarios WHERE email = :email LIMIT 1 FOR UPDATE');
    $stmt->execute(['email' => $email]);
    $usuario = $stmt->fetch();

    if (!$usuario) {
        // Faz uma conta de senha mesmo assim, para o tempo de resposta não revelar se o e-mail existe
        password_verify($senha, password_hash(bin2hex(random_bytes(8)), PASSWORD_DEFAULT));
        registrarAuditoria('login_falha', 'usuario', null, 'Tentativa de login com e-mail não cadastrado: ' . $email, null, null, $visitante);
        return ['erro' => 'E-mail ou senha inválidos.', 'status' => 401];
    }

    // O bloqueio da linha serializa tentativas simultâneas para esta conta.
    if (!empty($usuario['bloqueado_ate']) && strtotime($usuario['bloqueado_ate']) > time()) {
        $segundosRestantes = max(1, strtotime($usuario['bloqueado_ate']) - time());
        return [
            'erro' => 'Muitas tentativas erradas. Aguarde o cronômetro para tentar novamente.',
            'status' => 429,
            'bloqueado' => true,
            'segundosRestantes' => $segundosRestantes,
        ];
    }

    if (!password_verify($senha, $usuario['senha_hash'])) {
        $max = (int) configuracao('login_max_tentativas', 5);
        $falhas = (int) $usuario['tentativas_falhas'] + 1;

        if ($falhas >= $max) {
            $bloqueio = (int) configuracao('login_bloqueio_min', 5);
            $up = $pdo->prepare('UPDATE usuarios SET tentativas_falhas = 0, bloqueado_ate = DATE_ADD(NOW(), INTERVAL :min MINUTE) WHERE id = :id');
            $up->execute(['min' => $bloqueio, 'id' => $usuario['id']]);
            registrarAuditoria('login_bloqueio', 'usuario', (int) $usuario['id'], "Conta bloqueada por $max tentativas erradas: " . $email, null, null, $visitante);
            return [
                'erro' => 'Muitas tentativas erradas. Sua conta foi bloqueada temporariamente.',
                'status' => 429,
                'bloqueado' => true,
                'segundosRestantes' => $bloqueio * 60,
            ];
        } else {
            $up = $pdo->prepare('UPDATE usuarios SET tentativas_falhas = :f WHERE id = :id');
            $up->execute(['f' => $falhas, 'id' => $usuario['id']]);
            registrarAuditoria('login_falha', 'usuario', (int) $usuario['id'], 'Senha incorreta para ' . $email, null, null, $visitante);
        }
        return ['erro' => 'E-mail ou senha inválidos.', 'status' => 401];
    }

    if (!$usuario['ativo']) {
        return ['erro' => 'Este usuário está desativado. Fale com o administrador.', 'status' => 403];
    }

    $up = $pdo->prepare('UPDATE usuarios SET tentativas_falhas = 0, bloqueado_ate = NULL, ultimo_login = NOW() WHERE id = :id');
    $up->execute(['id' => $usuario['id']]);
    abrirSessaoDoUsuario($usuario);
    registrarAuditoria('login', 'usuario', (int) $usuario['id'], 'Login realizado', null, null, [
        'id' => (int) $usuario['id'], 'nome' => $usuario['nome'], 'perfil' => $usuario['perfil'],
    ]);

    return ['usuario' => $usuario];
});

if (isset($resultado['erro'])) {
    if (!empty($resultado['bloqueado'])) {
        respostaJson([
            'sucesso' => false,
            'mensagem' => $resultado['erro'],
            'segundosRestantes' => $resultado['segundosRestantes'],
        ], $resultado['status']);
    }
    erro($resultado['erro'], $resultado['status']);
}
$usuario = $resultado['usuario'];

// Cada perfil começa em uma tela: o admin no painel, o estagiário nos processos
respostaJson([
    'sucesso' => true,
    'usuario' => ['id' => (int) $usuario['id'], 'nome' => $usuario['nome'], 'perfil' => $usuario['perfil']],
    'destino' => $usuario['perfil'] === PERFIL_MASTER ? '../dashboard/index.html' : '../processos/index.html',
]);
