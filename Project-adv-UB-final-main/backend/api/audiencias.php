<?php
/**
 * API de Audiências.
 *
 * GET    audiencias.php        lista (filtros: inicio, fim, status, vara, processo_id)
 * POST   audiencias.php        cadastra (agenda.registrar)
 * PUT    audiencias.php?id=1   edita (só master)
 * DELETE audiencias.php?id=1   exclui (só master)
 */
require_once __DIR__ . '/../config/api.php';

$usuario = exigirLogin();
$pdo = getConexao();
$listas = listasSistema();
$metodo = metodoHttp();

function validarAudiencia(PDO $pdo, array $listas, array $entrada): array
{
    $a = validarCampos($entrada, [
        'processo_id'   => ['rotulo' => 'Processo', 'tipo' => 'int', 'min' => 1],
        'data'          => ['rotulo' => 'Data', 'tipo' => 'data', 'obrigatorio' => true],
        'hora'          => ['rotulo' => 'Hora', 'tipo' => 'hora', 'obrigatorio' => true],
        'tipo'          => ['rotulo' => 'Tipo', 'tipo' => 'enum', 'opcoes' => $listas['tiposAudiencia'], 'obrigatorio' => true],
        'local_vara'    => ['rotulo' => 'Local ou vara', 'max' => 150, 'obrigatorio' => true],
        'parte_adversa' => ['rotulo' => 'Parte adversa', 'max' => 150],
        'status'        => ['rotulo' => 'Status', 'tipo' => 'enum', 'opcoes' => $listas['statusAudiencia']],
        'observacoes'   => ['rotulo' => 'Observações', 'max' => 3000],
    ]);
    if ($a['processo_id'] !== null && !existeRegistro($pdo, 'processos', $a['processo_id'])) {
        erro('O processo escolhido não existe.');
    }
    $a['status'] = $a['status'] ?? 'Agendada';
    $a['data_hora'] = $a['data'] . ' ' . $a['hora'] . ':00';
    unset($a['data'], $a['hora']);
    return $a;
}

if ($metodo === 'GET') {
    exigirPermissao('agenda.ver');

    $where = [];
    $params = [];
    if (dataValida($_GET['inicio'] ?? '')) {
        $where[] = 'a.data_hora >= :inicio';
        $params['inicio'] = $_GET['inicio'] . ' 00:00:00';
    }
    if (dataValida($_GET['fim'] ?? '')) {
        $where[] = 'a.data_hora <= :fim';
        $params['fim'] = $_GET['fim'] . ' 23:59:59';
    }
    if (!empty($_GET['status'])) {
        $where[] = 'a.status = :status';
        $params['status'] = (string) $_GET['status'];
    }
    if (!empty($_GET['vara'])) {
        $where[] = 'a.local_vara LIKE :vara';
        $params['vara'] = termoLike((string) $_GET['vara']);
    }
    if (!empty($_GET['processo_id'])) {
        $where[] = 'a.processo_id = :processo_id';
        $params['processo_id'] = (int) $_GET['processo_id'];
    }

    $r = listarPaginado($pdo,
        'a.*, p.numero_cnj, c.nome AS cliente_nome',
        'audiencias a LEFT JOIN processos p ON p.id = a.processo_id LEFT JOIN clientes c ON c.id = p.cliente_id',
        $where ? 'WHERE ' . implode(' AND ', $where) : '',
        $params,
        'a.data_hora ASC, a.id ASC');

    respostaJson(['sucesso' => true, 'audiencias' => $r['itens'], 'paginacao' => $r['paginacao']]);
}

if ($metodo === 'POST') {
    exigirPermissao('agenda.registrar');
    $a = validarAudiencia($pdo, $listas, lerCorpoJson());

    $id = emTransacao($pdo, function () use ($pdo, $usuario, $a) {
        $stmt = $pdo->prepare('INSERT INTO audiencias (processo_id, data_hora, tipo, local_vara, parte_adversa, status, observacoes, criado_por)
            VALUES (:processo_id, :data_hora, :tipo, :local_vara, :parte_adversa, :status, :observacoes, :criado_por)');
        $stmt->execute($a + ['criado_por' => $usuario['id']]);
        $novo = (int) $pdo->lastInsertId();
        registrarAuditoria('criar', 'audiencia', $novo, 'Audiência cadastrada para ' . $a['data_hora'], null, $a);
        return $novo;
    });
    respostaJson(['sucesso' => true, 'mensagem' => 'Audiência cadastrada com sucesso.', 'id' => $id], 201);
}

if ($metodo === 'PUT') {
    exigirPermissao('agenda.editar');
    $id = idDaUrl();
    $antes = buscarOuFalhar($pdo, 'audiencias', $id, 'Audiência não encontrada.');
    $a = validarAudiencia($pdo, $listas, lerCorpoJson());

    emTransacao($pdo, function () use ($pdo, $id, $a, $antes) {
        $stmt = $pdo->prepare('UPDATE audiencias SET processo_id = :processo_id, data_hora = :data_hora, tipo = :tipo,
            local_vara = :local_vara, parte_adversa = :parte_adversa, status = :status, observacoes = :observacoes WHERE id = :id');
        $stmt->execute($a + ['id' => $id]);
        [$x, $y] = diferencaAuditoria($antes, $a);
        registrarAuditoria('editar', 'audiencia', $id, 'Audiência atualizada', $x, $y);
    });
    respostaJson(['sucesso' => true, 'mensagem' => 'Audiência atualizada com sucesso.']);
}

if ($metodo === 'DELETE') {
    exigirPermissao('agenda.excluir');
    $id = idDaUrl();
    $antes = buscarOuFalhar($pdo, 'audiencias', $id, 'Audiência não encontrada.');
    emTransacao($pdo, function () use ($pdo, $id, $antes) {
        $pdo->prepare('DELETE FROM audiencias WHERE id = :id')->execute(['id' => $id]);
        registrarAuditoria('excluir', 'audiencia', $id, 'Audiência excluída', $antes, null);
    });
    respostaJson(['sucesso' => true, 'mensagem' => 'Audiência excluída.']);
}

erro('Método não permitido.', 405);
