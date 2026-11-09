<?php
/**
 * API da Agenda (calendário).
 *
 * GET    agenda.php?inicio=AAAA-MM-DD&fim=AAAA-MM-DD   junta compromissos, audiências e prazos do período
 * POST   agenda.php        cadastra compromisso (agenda.registrar)
 * PUT    agenda.php?id=1   edita compromisso (só master)
 * DELETE agenda.php?id=1   exclui compromisso (só master)
 *
 * Audiências e prazos são cadastrados nas telas deles; aqui só aparecem no calendário.
 */
require_once __DIR__ . '/../config/api.php';

$usuario = exigirLogin();
$pdo = getConexao();
$listas = listasSistema();
$metodo = metodoHttp();

function validarCompromisso(PDO $pdo, array $listas, array $entrada): array
{
    $c = validarCampos($entrada, [
        'titulo'      => ['rotulo' => 'Título', 'max' => 200, 'obrigatorio' => true],
        'tipo'        => ['rotulo' => 'Tipo', 'tipo' => 'enum', 'opcoes' => $listas['tiposCompromisso'], 'obrigatorio' => true],
        'data'        => ['rotulo' => 'Data', 'tipo' => 'data', 'obrigatorio' => true],
        'hora'        => ['rotulo' => 'Hora', 'tipo' => 'hora'],
        'processo_id' => ['rotulo' => 'Processo', 'tipo' => 'int', 'min' => 1],
        'descricao'   => ['rotulo' => 'Descrição', 'max' => 3000],
    ]);
    if ($c['processo_id'] !== null && !existeRegistro($pdo, 'processos', $c['processo_id'])) {
        erro('O processo escolhido não existe.');
    }
    return $c;
}

if ($metodo === 'GET') {
    exigirPermissao('agenda.ver');

    $inicio = dataValida($_GET['inicio'] ?? '') ? $_GET['inicio'] : date('Y-m-01');
    $fim    = dataValida($_GET['fim'] ?? '') ? $_GET['fim'] : date('Y-m-t');
    $eventos = [];

    $s = $pdo->prepare('SELECT id, titulo, tipo, data, hora, descricao, processo_id FROM compromissos WHERE data BETWEEN :i AND :f');
    $s->execute(['i' => $inicio, 'f' => $fim]);
    foreach ($s->fetchAll() as $c) {
        $eventos[] = ['origem' => 'compromisso', 'id' => (int) $c['id'], 'titulo' => $c['titulo'], 'tipo' => $c['tipo'],
            'data' => $c['data'], 'hora' => $c['hora'] ? substr($c['hora'], 0, 5) : null, 'detalhe' => $c['descricao'],
            'processo_id' => $c['processo_id'] !== null ? (int) $c['processo_id'] : null];
    }

    $s = $pdo->prepare("SELECT a.id, a.tipo, a.data_hora, a.local_vara, a.status, p.numero_cnj
        FROM audiencias a LEFT JOIN processos p ON p.id = a.processo_id
        WHERE a.data_hora BETWEEN :i AND :f AND a.status <> 'Cancelada'");
    $s->execute(['i' => $inicio . ' 00:00:00', 'f' => $fim . ' 23:59:59']);
    foreach ($s->fetchAll() as $a) {
        $eventos[] = ['origem' => 'audiencia', 'id' => (int) $a['id'], 'titulo' => 'Audiência: ' . $a['tipo'], 'tipo' => 'Audiência',
            'data' => substr($a['data_hora'], 0, 10), 'hora' => substr($a['data_hora'], 11, 5),
            'detalhe' => trim(($a['numero_cnj'] ?? '') . ' ' . $a['local_vara'])];
    }

    // Prazos pendentes aparecem no dia do vencimento (só para quem pode ver prazos)
    if (temPermissao('prazos.ver')) {
        $s = $pdo->prepare("SELECT z.id, z.titulo, z.data_vencimento, p.numero_cnj
            FROM prazos z JOIN processos p ON p.id = z.processo_id
            WHERE z.status = 'pendente' AND z.data_vencimento BETWEEN :i AND :f");
        $s->execute(['i' => $inicio, 'f' => $fim]);
        foreach ($s->fetchAll() as $z) {
            $eventos[] = ['origem' => 'prazo', 'id' => (int) $z['id'], 'titulo' => 'Prazo: ' . $z['titulo'], 'tipo' => 'Prazo',
                'data' => $z['data_vencimento'], 'hora' => null, 'detalhe' => $z['numero_cnj']];
        }
    }

    usort($eventos, function ($a, $b) {
        return strcmp($a['data'] . ($a['hora'] ?? '00:00'), $b['data'] . ($b['hora'] ?? '00:00'));
    });
    respostaJson(['sucesso' => true, 'eventos' => $eventos]);
}

if ($metodo === 'POST') {
    exigirPermissao('agenda.registrar');
    $c = validarCompromisso($pdo, $listas, lerCorpoJson());

    $id = emTransacao($pdo, function () use ($pdo, $usuario, $c) {
        $stmt = $pdo->prepare('INSERT INTO compromissos (titulo, tipo, data, hora, processo_id, descricao, criado_por)
            VALUES (:titulo, :tipo, :data, :hora, :processo_id, :descricao, :criado_por)');
        $stmt->execute($c + ['criado_por' => $usuario['id']]);
        $novo = (int) $pdo->lastInsertId();
        registrarAuditoria('criar', 'compromisso', $novo, 'Compromisso cadastrado: ' . $c['titulo'], null, $c);
        return $novo;
    });
    respostaJson(['sucesso' => true, 'mensagem' => 'Compromisso salvo com sucesso.', 'id' => $id], 201);
}

if ($metodo === 'PUT') {
    exigirPermissao('agenda.editar');
    $id = idDaUrl();
    $antes = buscarOuFalhar($pdo, 'compromissos', $id, 'Compromisso não encontrado.');
    $c = validarCompromisso($pdo, $listas, lerCorpoJson());

    emTransacao($pdo, function () use ($pdo, $id, $c, $antes) {
        $stmt = $pdo->prepare('UPDATE compromissos SET titulo = :titulo, tipo = :tipo, data = :data, hora = :hora,
            processo_id = :processo_id, descricao = :descricao WHERE id = :id');
        $stmt->execute($c + ['id' => $id]);
        [$a, $d] = diferencaAuditoria($antes, $c);
        registrarAuditoria('editar', 'compromisso', $id, 'Compromisso atualizado: ' . $c['titulo'], $a, $d);
    });
    respostaJson(['sucesso' => true, 'mensagem' => 'Compromisso atualizado.']);
}

if ($metodo === 'DELETE') {
    exigirPermissao('agenda.excluir');
    $id = idDaUrl();
    $antes = buscarOuFalhar($pdo, 'compromissos', $id, 'Compromisso não encontrado.');
    emTransacao($pdo, function () use ($pdo, $id, $antes) {
        $pdo->prepare('DELETE FROM compromissos WHERE id = :id')->execute(['id' => $id]);
        registrarAuditoria('excluir', 'compromisso', $id, 'Compromisso excluído: ' . $antes['titulo'], $antes, null);
    });
    respostaJson(['sucesso' => true, 'mensagem' => 'Compromisso excluído.']);
}

erro('Método não permitido.', 405);
