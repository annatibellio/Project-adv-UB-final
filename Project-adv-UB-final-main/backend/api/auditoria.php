<?php
/**
 * API de Auditoria (só master, somente leitura).
 *
 * GET auditoria.php            lista com filtros: usuario_id, acao, entidade, inicio, fim, q
 * GET auditoria.php?id=10      um registro com os dados de antes e depois
 * GET auditoria.php?filtros=1  opções para os filtros da tela
 *
 * Não existe POST, PUT nem DELETE: o histórico não pode ser alterado por aqui
 * e o banco ainda bloqueia UPDATE e DELETE nesta tabela com triggers.
 */
require_once __DIR__ . '/../config/api.php';

exigirLogin();
exigirPermissao('auditoria.ver');
$pdo = getConexao();

if (metodoHttp() !== 'GET') {
    erro('O histórico de auditoria não pode ser alterado.', 405);
}

if (isset($_GET['filtros'])) {
    respostaJson([
        'sucesso'   => true,
        'acoes'     => $pdo->query('SELECT DISTINCT acao FROM auditoria ORDER BY acao')->fetchAll(PDO::FETCH_COLUMN),
        'entidades' => $pdo->query('SELECT DISTINCT entidade FROM auditoria ORDER BY entidade')->fetchAll(PDO::FETCH_COLUMN),
        'usuarios'  => $pdo->query('SELECT DISTINCT usuario_id, usuario_nome FROM auditoria WHERE usuario_id IS NOT NULL ORDER BY usuario_nome')->fetchAll(),
    ]);
}

if (isset($_GET['id'])) {
    $stmt = $pdo->prepare('SELECT * FROM auditoria WHERE id = :id');
    $stmt->execute(['id' => idDaUrl()]);
    $r = $stmt->fetch();
    if (!$r) {
        erro('Registro não encontrado.', 404);
    }
    $r['dados_antes']  = $r['dados_antes'] !== null ? json_decode($r['dados_antes'], true) : null;
    $r['dados_depois'] = $r['dados_depois'] !== null ? json_decode($r['dados_depois'], true) : null;
    respostaJson(['sucesso' => true, 'registro' => $r]);
}

$where = [];
$params = [];
if (!empty($_GET['usuario_id'])) {
    $where[] = 'usuario_id = :usuario_id';
    $params['usuario_id'] = (int) $_GET['usuario_id'];
}
foreach (['acao', 'entidade'] as $campo) {
    if (!empty($_GET[$campo])) {
        $where[] = "$campo = :$campo";
        $params[$campo] = (string) $_GET[$campo];
    }
}
if (dataValida($_GET['inicio'] ?? '')) {
    $where[] = 'criado_em >= :inicio';
    $params['inicio'] = $_GET['inicio'] . ' 00:00:00';
}
if (dataValida($_GET['fim'] ?? '')) {
    $where[] = 'criado_em <= :fim';
    $params['fim'] = $_GET['fim'] . ' 23:59:59';
}
$q = trim((string) ($_GET['q'] ?? ''));
if ($q !== '') {
    $where[] = '(descricao LIKE :q1 OR usuario_nome LIKE :q2)';
    $params['q1'] = termoLike($q);
    $params['q2'] = termoLike($q);
}

$r = listarPaginado($pdo,
    'id, usuario_id, usuario_nome, usuario_perfil, acao, entidade, entidade_id, descricao, ip, criado_em,
     (dados_antes IS NOT NULL OR dados_depois IS NOT NULL) AS tem_dados',
    'auditoria',
    $where ? 'WHERE ' . implode(' AND ', $where) : '',
    $params,
    'id DESC');

respostaJson(['sucesso' => true, 'registros' => $r['itens'], 'paginacao' => $r['paginacao']]);
