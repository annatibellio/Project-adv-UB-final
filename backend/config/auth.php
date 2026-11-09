<?php
/**
 * Sessão, login, CSRF e permissões (RBAC).
 * Perfis: master_admin (pode tudo) e estagiario (só o que estiver liberado).
 */

const PERFIL_MASTER     = 'master_admin';
const PERFIL_ESTAGIARIO = 'estagiario';

// ------------------------------------------------------------
// Catálogo de permissões.
// 'concedivel' = o administrador pode liberar para o estagiário.
// As que não são concedíveis (editar, excluir, usuários...) ficam só com o master.
// ------------------------------------------------------------
function catalogoPermissoes(): array
{
    return [
        'clientes.ver'            => ['Consultar clientes', 'Clientes', true],
        'clientes.interacoes'     => ['Registrar contatos com o cliente', 'Clientes', true],
        'clientes.criar'          => ['Cadastrar clientes', 'Clientes', false],
        'clientes.editar'         => ['Editar dados de clientes', 'Clientes', false],
        'clientes.excluir'        => ['Excluir clientes', 'Clientes', false],

        'processos.ver'           => ['Consultar processos e histórico', 'Processos', true],
        'processos.criar'         => ['Cadastrar processos', 'Processos', false],
        'processos.editar'        => ['Editar dados do processo', 'Processos', false],
        'processos.excluir'       => ['Excluir processos', 'Processos', false],
        'movimentacoes.registrar' => ['Registrar movimentações', 'Processos', true],
        'movimentacoes.excluir'   => ['Excluir movimentações', 'Processos', false],

        'prazos.ver'              => ['Consultar prazos', 'Prazos', true],
        'prazos.concluir'         => ['Marcar prazos como cumpridos', 'Prazos', true],
        'prazos.criar'            => ['Cadastrar prazos', 'Prazos', false],
        'prazos.editar'           => ['Editar prazos', 'Prazos', false],
        'prazos.excluir'          => ['Excluir prazos', 'Prazos', false],

        'agenda.ver'              => ['Consultar agenda e audiências', 'Agenda', true],
        'agenda.registrar'        => ['Cadastrar compromissos e audiências', 'Agenda', true],
        'agenda.editar'           => ['Editar compromissos e audiências', 'Agenda', false],
        'agenda.excluir'          => ['Excluir compromissos e audiências', 'Agenda', false],

        'documentos.ver'          => ['Consultar e baixar documentos', 'Documentos', true],
        'documentos.enviar'       => ['Enviar documentos', 'Documentos', true],
        'documentos.restritos'    => ['Acessar documentos restritos', 'Documentos', false],
        'documentos.editar'       => ['Editar dados de documentos', 'Documentos', false],
        'documentos.excluir'      => ['Excluir documentos', 'Documentos', false],

        'relatorios.ver'          => ['Ver relatórios', 'Relatórios', true],
        'usuarios.gerenciar'      => ['Gerenciar usuários', 'Administração', false],
        'permissoes.gerenciar'    => ['Alterar permissões', 'Administração', false],
        'configuracoes.gerenciar' => ['Alterar configurações', 'Administração', false],
        'sessoes.gerenciar'       => ['Encerrar sessões de outros usuários', 'Administração', false],
        'auditoria.ver'           => ['Consultar auditoria e atividades', 'Administração', false],
    ];
}

// ------------------------------------------------------------
// Sessão
// ------------------------------------------------------------
function iniciarSessaoSegura(): void
{
    if (session_status() !== PHP_SESSION_NONE) {
        return;
    }
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_name('JGSESSID');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    ]);
    session_start();
}

// Apaga a sessão atual (cookie, dados e registro no banco)
function encerrarSessaoAtual(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        try {
            $stmt = getConexao()->prepare('DELETE FROM sessoes_usuario WHERE sessao_hash = :h');
            $stmt->execute(['h' => hash('sha256', session_id())]);
        } catch (Throwable $e) {
            error_log('Falha ao remover sessão: ' . $e->getMessage());
        }
    }
    // Esvazia a sessão e troca o ID (o cookie antigo deixa de valer)
    $_SESSION = [];
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_regenerate_id(true);
    }
}

/**
 * Descobre quem está logado. Confere no banco se a sessão ainda vale
 * (não expirou, não foi encerrada pelo admin e o usuário continua ativo).
 * Devolve null se não houver usuário válido.
 */
function usuarioAtual(): ?array
{
    static $cache = false;
    if ($cache !== false) {
        return $cache;
    }

    if (empty($_SESSION['usuario_id'])) {
        return $cache = null;
    }

    $pdo = getConexao();
    $stmt = $pdo->prepare('SELECT s.ultimo_acesso, s.revogada, u.id, u.nome, u.email, u.perfil, u.oab, u.ativo
        FROM sessoes_usuario s
        JOIN usuarios u ON u.id = s.usuario_id
        WHERE s.sessao_hash = :h AND s.usuario_id = :id');
    $stmt->execute(['h' => hash('sha256', session_id()), 'id' => (int) $_SESSION['usuario_id']]);
    $linha = $stmt->fetch();

    $limite = (int) configuracao('sessao_timeout_min', 60) * 60;
    $expirou = $linha && (time() - strtotime($linha['ultimo_acesso'])) > $limite;

    if (!$linha || $linha['revogada'] || !$linha['ativo'] || $expirou) {
        encerrarSessaoAtual();
        return $cache = null;
    }

    // Atualiza o "último acesso" no máximo uma vez por minuto
    if ((time() - strtotime($linha['ultimo_acesso'])) > 60) {
        $up = $pdo->prepare('UPDATE sessoes_usuario SET ultimo_acesso = NOW() WHERE sessao_hash = :h');
        $up->execute(['h' => hash('sha256', session_id())]);
    }

    return $cache = [
        'id'     => (int) $linha['id'],
        'nome'   => $linha['nome'],
        'email'  => $linha['email'],
        'perfil' => $linha['perfil'],
        'oab'    => $linha['oab'],
    ];
}

// Abre uma sessão nova depois que a senha foi conferida
function abrirSessaoDoUsuario(array $usuario): void
{
    session_regenerate_id(true);   // evita session fixation
    $_SESSION['usuario_id'] = (int) $usuario['id'];

    $pdo = getConexao();
    // limpa sessões muito antigas para a tabela não crescer sem fim
    $pdo->exec('DELETE FROM sessoes_usuario WHERE ultimo_acesso < DATE_SUB(NOW(), INTERVAL 7 DAY)');

    $stmt = $pdo->prepare('INSERT INTO sessoes_usuario (sessao_hash, usuario_id, ip, user_agent)
        VALUES (:h, :u, :ip, :ua)');
    $stmt->execute([
        'h'  => hash('sha256', session_id()),
        'u'  => (int) $usuario['id'],
        'ip' => $_SERVER['REMOTE_ADDR'] ?? null,
        'ua' => isset($_SERVER['HTTP_USER_AGENT']) ? mb_substr($_SERVER['HTTP_USER_AGENT'], 0, 255) : null,
    ]);
}

// ------------------------------------------------------------
// CSRF: o front-end manda o token no cabeçalho X-CSRF-Token
// ------------------------------------------------------------
function tokenCsrf(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function exigirCsrf(): void
{
    $enviado = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (empty($_SESSION['csrf_token']) || !is_string($enviado) || !hash_equals($_SESSION['csrf_token'], $enviado)) {
        erro('A página ficou desatualizada. Recarregue e tente de novo.', 403);
    }
}

// ------------------------------------------------------------
// Proteção dos endpoints
// ------------------------------------------------------------

// Todo endpoint interno começa com isto: exige login e, em POST/PUT/DELETE, o token CSRF
function exigirLogin(): array
{
    $usuario = usuarioAtual();
    if ($usuario === null) {
        respostaJson(['sucesso' => false, 'mensagem' => 'Sua sessão expirou. Entre novamente.', 'sessaoExpirada' => true], 401);
    }
    if (!in_array(metodoHttp(), ['GET', 'HEAD', 'OPTIONS'], true)) {
        exigirCsrf();
    }
    return $usuario;
}

function permissoesDoPerfil(string $perfil): array
{
    static $cache = [];
    if (isset($cache[$perfil])) {
        return $cache[$perfil];
    }
    if ($perfil === PERFIL_MASTER) {
        return $cache[$perfil] = array_keys(catalogoPermissoes());
    }
    $stmt = getConexao()->prepare('SELECT permissao FROM permissoes_perfil WHERE perfil = :p');
    $stmt->execute(['p' => $perfil]);
    $lista = $stmt->fetchAll(PDO::FETCH_COLUMN);
    // só vale o que existe no catálogo e pode ser concedido
    $catalogo = catalogoPermissoes();
    $lista = array_values(array_filter($lista, function ($p) use ($catalogo) {
        return isset($catalogo[$p]) && $catalogo[$p][2] === true;
    }));
    return $cache[$perfil] = $lista;
}

function temPermissao(string $permissao): bool
{
    $u = usuarioAtual();
    return $u !== null && in_array($permissao, permissoesDoPerfil($u['perfil']), true);
}

// Verifica se o usuário tem permissão para acessar essa parte. Tentativas negadas ficam na auditoria.
function exigirPermissao(string $permissao): void
{
    if (temPermissao($permissao)) {
        return;
    }
    try {
        registrarAuditoria('acesso_negado', 'sistema', null, "Tentativa sem permissão ($permissao) em " . ($_SERVER['REQUEST_URI'] ?? ''));
    } catch (Throwable $e) {
        error_log('Falha ao auditar acesso negado: ' . $e->getMessage());
    }
    erro('Você não tem permissão para fazer isso.', 403);
}

function ehMaster(): bool
{
    $u = usuarioAtual();
    return $u !== null && $u['perfil'] === PERFIL_MASTER;
}

// ------------------------------------------------------------
// Senhas
// ------------------------------------------------------------

// Regras: tamanho mínimo configurável, com ao menos uma letra e um número
function validarSenhaNova(string $senha): void
{
    $min = (int) configuracao('senha_min_tamanho', 8);
    if (mb_strlen($senha) < $min) {
        erro("A senha precisa ter pelo menos $min caracteres.");
    }
    if (!preg_match('/[A-Za-z]/', $senha) || !preg_match('/\d/', $senha)) {
        erro('A senha precisa ter pelo menos uma letra e um número.');
    }
    if (mb_strlen($senha) > 100) {
        erro('A senha é muito longa (máximo de 100 caracteres).');
    }
}
