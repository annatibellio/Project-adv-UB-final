<?php
/**
 * Criação do primeiro MASTER ADMIN pelo navegador.
 *
 * GET  setup.php  -> diz se a instalação inicial ainda é necessária
 * POST setup.php  { token, nome, email, senha } -> cria o administrador
 *
 * Só funciona se (1) ainda não existe nenhum MASTER ADMIN e
 * (2) SETUP_TOKEN foi definido no arquivo .env. O token impede que
 * outra pessoa crie o administrador antes de você.
 */
require_once __DIR__ . '/../config/api.php';

$pdo = getConexao();
$contar = function () use ($pdo): int {
    return (int) $pdo->query("SELECT COUNT(*) FROM usuarios WHERE perfil = 'master_admin'")->fetchColumn();
};
$tokenConfigurado = (string) env('SETUP_TOKEN', '');

if (metodoHttp() === 'GET') {
    respostaJson([
        'sucesso'    => true,
        'necessario' => $contar() === 0,
        'tokenConfigurado' => $tokenConfigurado !== '',
    ]);
}

if (metodoHttp() !== 'POST') {
    erro('Método não permitido.', 405);
}
exigirCsrf();

if ($tokenConfigurado === '') {
    erro('A instalação pelo navegador está desligada. Defina SETUP_TOKEN no arquivo .env ou use o comando criar_admin.php (veja o README).', 403);
}

$d = lerCorpoJson();
$tokenEnviado = (string) ($d['token'] ?? '');
if (!hash_equals($tokenConfigurado, $tokenEnviado)) {
    erro('Token de instalação incorreto.', 403);
}

$campos = validarCampos($d, [
    'nome'  => ['rotulo' => 'Nome', 'max' => 150, 'obrigatorio' => true],
    'email' => ['rotulo' => 'E-mail', 'tipo' => 'email', 'obrigatorio' => true],
    'oab'   => ['rotulo' => 'OAB', 'max' => 30],
]);
$senha = (string) ($d['senha'] ?? '');
validarSenhaNova($senha);

$id = emTransacao($pdo, function () use ($pdo, $campos, $senha) {
    // Trava a tabela de admins para duas requisições não criarem dois "primeiros" admins
    $total = (int) $pdo->query("SELECT COUNT(*) FROM usuarios WHERE perfil = 'master_admin' FOR UPDATE")->fetchColumn();
    if ($total > 0) {
        erro('Já existe um administrador cadastrado.', 409);
    }

    $stmt = $pdo->prepare("INSERT INTO usuarios (nome, email, senha_hash, oab, perfil, ativo)
        VALUES (:nome, :email, :hash, :oab, 'master_admin', 1)");
    try {
        $stmt->execute([
            'nome'  => $campos['nome'],
            'email' => $campos['email'],
            'hash'  => password_hash($senha, PASSWORD_DEFAULT),
            'oab'   => $campos['oab'],
        ]);
    } catch (PDOException $e) {
        if ($e->getCode() === '23000') {
            erro('Já existe um usuário com este e-mail.', 409);
        }
        throw $e;
    }
    $novoId = (int) $pdo->lastInsertId();

    registrarAuditoria('criar', 'usuario', $novoId, 'Primeiro MASTER ADMIN criado na instalação',
        null, ['nome' => $campos['nome'], 'email' => $campos['email'], 'perfil' => 'master_admin'],
        ['id' => null, 'nome' => 'Instalação do sistema', 'perfil' => null]);

    return $novoId;
});

respostaJson(['sucesso' => true, 'mensagem' => 'Administrador criado. Agora é só entrar com o e-mail e a senha.', 'id' => $id], 201);
