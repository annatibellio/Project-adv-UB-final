<?php
/**
 * API de Usuários.
 *
 * GET    usuarios.php?opcoes=1   lista simples de usuários ativos (para selects, qualquer usuário logado)
 * GET    usuarios.php            lista completa (só master)
 * POST   usuarios.php            cria usuário (só master)
 * PUT    usuarios.php?id=1       edita; se vier "senha", redefine a senha (só master)
 * DELETE usuarios.php?id=1       exclui, desde que o usuário não tenha histórico (só master)
 *
 * O cadastro de novos usuários é feito só aqui, pelo MASTER ADMIN.
 */
require_once __DIR__ . '/../config/api.php';

$usuario = exigirLogin();
$pdo = getConexao();
$metodo = metodoHttp();

// Quantos masters ativos existem, sem contar o usuário informado
function outrosMastersAtivos(PDO $pdo, int $exceto): int
{
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM usuarios WHERE perfil = 'master_admin' AND ativo = 1 AND id <> :id");
    $stmt->execute(['id' => $exceto]);
    return (int) $stmt->fetchColumn();
}

function validarUsuario(array $entrada): array
{
    return validarCampos($entrada, [
        'nome'   => ['rotulo' => 'Nome', 'max' => 150, 'obrigatorio' => true],
        'email'  => ['rotulo' => 'E-mail', 'tipo' => 'email', 'obrigatorio' => true],
        'oab'    => ['rotulo' => 'OAB', 'max' => 30],
        'perfil' => ['rotulo' => 'Perfil', 'tipo' => 'enum', 'opcoes' => [PERFIL_MASTER, PERFIL_ESTAGIARIO], 'obrigatorio' => true],
        'ativo'  => ['rotulo' => 'Ativo', 'tipo' => 'bool'],
    ]);
}

// Dados do usuário que podem ir para a auditoria (nunca a senha)
function dadosPublicosUsuario(array $u): array
{
    return ['nome' => $u['nome'], 'email' => $u['email'], 'oab' => $u['oab'], 'perfil' => $u['perfil'], 'ativo' => (int) $u['ativo']];
}

if ($metodo === 'GET' && isset($_GET['opcoes'])) {
    $stmt = $pdo->query('SELECT id, nome, oab, perfil FROM usuarios WHERE ativo = 1 ORDER BY nome');
    respostaJson(['sucesso' => true, 'usuarios' => $stmt->fetchAll()]);
}

// Daqui para baixo é só para quem gerencia usuários
exigirPermissao('usuarios.gerenciar');

if ($metodo === 'GET') {
    $stmt = $pdo->query('SELECT id, nome, email, oab, perfil, ativo, ultimo_login, criado_em, bloqueado_ate FROM usuarios ORDER BY ativo DESC, nome ASC');
    respostaJson(['sucesso' => true, 'usuarios' => $stmt->fetchAll()]);
}

if ($metodo === 'POST') {
    $entrada = lerCorpoJson();
    $u = validarUsuario($entrada);
    $senha = (string) ($entrada['senha'] ?? '');
    validarSenhaNova($senha);
    if (!array_key_exists('ativo', $entrada)) {
        $u['ativo'] = 1;
    }

    $id = emTransacao($pdo, function () use ($pdo, $u, $senha) {
        $stmt = $pdo->prepare('INSERT INTO usuarios (nome, email, senha_hash, oab, perfil, ativo)
            VALUES (:nome, :email, :hash, :oab, :perfil, :ativo)');
        try {
            $stmt->execute($u + ['hash' => password_hash($senha, PASSWORD_DEFAULT)]);
        } catch (PDOException $e) {
            tratarDuplicado($e, 'Já existe um usuário com este e-mail.');
        }
        $novo = (int) $pdo->lastInsertId();
        registrarAuditoria('criar', 'usuario', $novo, 'Usuário criado: ' . $u['nome'], null, $u);
        return $novo;
    });
    respostaJson(['sucesso' => true, 'mensagem' => 'Usuário criado com sucesso.', 'id' => $id], 201);
}

if ($metodo === 'PUT') {
    $id = idDaUrl();
    $antes = buscarOuFalhar($pdo, 'usuarios', $id, 'Usuário não encontrado.');
    $entrada = lerCorpoJson();
    $u = validarUsuario($entrada);
    if (!array_key_exists('ativo', $entrada)) {
        $u['ativo'] = (int) $antes['ativo'];
    }

    $novaSenha = (string) ($entrada['senha'] ?? '');
    if ($novaSenha !== '') {
        validarSenhaNova($novaSenha);
    }

    // Proteções: o admin não se tranca para fora e o sistema nunca fica sem master ativo
    if ($id === $usuario['id'] && ($u['perfil'] !== PERFIL_MASTER || !$u['ativo'])) {
        erro('Você não pode tirar o seu próprio acesso de administrador.', 409);
    }
    $eraMasterAtivo = $antes['perfil'] === PERFIL_MASTER && (int) $antes['ativo'] === 1;
    $continuaMasterAtivo = $u['perfil'] === PERFIL_MASTER && $u['ativo'] === 1;
    if ($eraMasterAtivo && !$continuaMasterAtivo && outrosMastersAtivos($pdo, $id) === 0) {
        erro('O sistema precisa ter pelo menos um MASTER ADMIN ativo.', 409);
    }

    emTransacao($pdo, function () use ($pdo, $id, $u, $antes, $novaSenha) {
        $stmt = $pdo->prepare('UPDATE usuarios SET nome = :nome, email = :email, oab = :oab, perfil = :perfil, ativo = :ativo WHERE id = :id');
        try {
            $stmt->execute($u + ['id' => $id]);
        } catch (PDOException $e) {
            tratarDuplicado($e, 'Já existe outro usuário com este e-mail.');
        }

        $encerrarSessoes = false;
        if ($novaSenha !== '') {
            // senha redefinida pelo admin: também limpa bloqueio por tentativas
            $pdo->prepare('UPDATE usuarios SET senha_hash = :h, tentativas_falhas = 0, bloqueado_ate = NULL WHERE id = :id')
                ->execute(['h' => password_hash($novaSenha, PASSWORD_DEFAULT), 'id' => $id]);
            $encerrarSessoes = true;
        }
        // desativou ou mudou o perfil: derruba as sessões abertas
        if (!$u['ativo'] || $u['perfil'] !== $antes['perfil']) {
            $encerrarSessoes = true;
        }
        if ($encerrarSessoes) {
            $pdo->prepare('DELETE FROM sessoes_usuario WHERE usuario_id = :id')->execute(['id' => $id]);
        }

        [$a, $d] = diferencaAuditoria(dadosPublicosUsuario($antes), $u);
        if ($novaSenha !== '') {
            $d['senha'] = 'redefinida';   // só registra que mudou, nunca o valor
            $a['senha'] = '(não exibida)';
        }
        registrarAuditoria('editar', 'usuario', $id, 'Usuário atualizado: ' . $u['nome'], $a, $d);
    });
    respostaJson(['sucesso' => true, 'mensagem' => 'Usuário atualizado com sucesso.']);
}

if ($metodo === 'DELETE') {
    $id = idDaUrl();
    $antes = buscarOuFalhar($pdo, 'usuarios', $id, 'Usuário não encontrado.');

    if ($id === $usuario['id']) {
        erro('Você não pode excluir o seu próprio usuário.', 409);
    }
    if ($antes['perfil'] === PERFIL_MASTER && (int) $antes['ativo'] === 1 && outrosMastersAtivos($pdo, $id) === 0) {
        erro('O sistema precisa ter pelo menos um MASTER ADMIN ativo.', 409);
    }

    // Quem já fez alguma coisa no sistema fica no histórico: nesse caso só pode ser desativado
    $h = $pdo->prepare('SELECT COUNT(*) FROM auditoria WHERE usuario_id = :id');
    $h->execute(['id' => $id]);
    if ((int) $h->fetchColumn() > 0) {
        erro('Este usuário tem histórico no sistema. Desative o acesso em vez de excluir.', 409);
    }

    try {
        emTransacao($pdo, function () use ($pdo, $id, $antes) {
            $pdo->prepare('DELETE FROM usuarios WHERE id = :id')->execute(['id' => $id]);
            registrarAuditoria('excluir', 'usuario', $id, 'Usuário excluído: ' . $antes['nome'], dadosPublicosUsuario($antes), null);
        });
    } catch (PDOException $e) {
        if ($e->getCode() === '23000') {
            erro('Este usuário está ligado a processos ou prazos. Desative o acesso em vez de excluir.', 409);
        }
        throw $e;
    }
    respostaJson(['sucesso' => true, 'mensagem' => 'Usuário excluído.']);
}

erro('Método não permitido.', 405);
