<?php
/**
 * API de Prazos processuais.
 *
 * GET    prazos.php                lista (filtros: status, responsavel_id, processo_id, alerta, inicio, fim)
 * POST   prazos.php                cadastra (só master)
 * PUT    prazos.php?id=1           edita (só master)
 * PUT    prazos.php?id=1&acao=concluir   marca como cumprido (quem tiver a permissão)
 * PUT    prazos.php?id=1&acao=reabrir    volta para pendente (só master)
 * DELETE prazos.php?id=1           exclui (só master)
 */
require_once __DIR__ . '/../config/api.php';

$usuario = exigirLogin();
$pdo = getConexao();
$listas = listasSistema();
$metodo = metodoHttp();

function regrasPrazo(array $listas): array
{
    return [
        'processo_id'     => ['rotulo' => 'Processo', 'tipo' => 'int', 'min' => 1, 'obrigatorio' => true],
        'titulo'          => ['rotulo' => 'Título', 'max' => 200, 'obrigatorio' => true],
        'descricao'       => ['rotulo' => 'Descrição', 'max' => 3000],
        'data_vencimento' => ['rotulo' => 'Data de vencimento', 'tipo' => 'data', 'obrigatorio' => true],
        'responsavel_id'  => ['rotulo' => 'Responsável', 'tipo' => 'int', 'min' => 1, 'obrigatorio' => true],
        'status'          => ['rotulo' => 'Status', 'tipo' => 'enum', 'opcoes' => $listas['statusPrazo']],
    ];
}

function validarPrazo(PDO $pdo, array $listas, array $entrada): array
{
    $p = validarCampos($entrada, regrasPrazo($listas));
    if (!existeRegistro($pdo, 'processos', $p['processo_id'])) {
        erro('O processo escolhido não existe.');
    }
    if (!existeRegistro($pdo, 'usuarios', $p['responsavel_id'], 'AND ativo = 1')) {
        erro('O responsável precisa ser um usuário ativo.');
    }
    $p['status'] = $p['status'] ?? 'pendente';
    return $p;
}

if ($metodo === 'GET') {
    exigirPermissao('prazos.ver');
    $diasAlerta = (int) configuracao('prazo_alerta_dias', 5);

    $where = [];
    $params = [];
    foreach (['status' => 'z.status'] as $filtro => $coluna) {
        $v = trim((string) ($_GET[$filtro] ?? ''));
        if ($v !== '') {
            $where[] = "$coluna = :$filtro";
            $params[$filtro] = $v;
        }
    }
    foreach (['responsavel_id' => 'z.responsavel_id', 'processo_id' => 'z.processo_id'] as $filtro => $coluna) {
        if (!empty($_GET[$filtro])) {
            $where[] = "$coluna = :$filtro";
            $params[$filtro] = (int) $_GET[$filtro];
        }
    }
    if (dataValida($_GET['inicio'] ?? '')) {
        $where[] = 'z.data_vencimento >= :inicio';
        $params['inicio'] = $_GET['inicio'];
    }
    if (dataValida($_GET['fim'] ?? '')) {
        $where[] = 'z.data_vencimento <= :fim';
        $params['fim'] = $_GET['fim'];
    }
    // alerta=vencidos (pendentes com data passada) ou alerta=proximos (vencem nos próximos N dias)
    $alerta = $_GET['alerta'] ?? '';
    if ($alerta === 'vencidos') {
        $where[] = "z.status = 'pendente' AND z.data_vencimento < CURDATE()";
    } elseif ($alerta === 'proximos') {
        $where[] = "z.status = 'pendente' AND z.data_vencimento BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL $diasAlerta DAY)";
    }

    $r = listarPaginado($pdo,
        "z.id, z.processo_id, z.titulo, z.descricao, z.data_vencimento, z.status, z.concluido_em, z.responsavel_id,
         p.numero_cnj, c.nome AS cliente_nome, u.nome AS responsavel_nome,
         CASE WHEN z.status = 'pendente' AND z.data_vencimento < CURDATE() THEN 'vencido'
              WHEN z.status = 'pendente' AND z.data_vencimento <= DATE_ADD(CURDATE(), INTERVAL $diasAlerta DAY) THEN 'proximo'
              ELSE 'normal' END AS alerta",
        'prazos z JOIN processos p ON p.id = z.processo_id JOIN clientes c ON c.id = p.cliente_id JOIN usuarios u ON u.id = z.responsavel_id',
        $where ? 'WHERE ' . implode(' AND ', $where) : '',
        $params,
        "(z.status = 'pendente') DESC, z.data_vencimento ASC, z.id ASC");

    respostaJson(['sucesso' => true, 'prazos' => $r['itens'], 'paginacao' => $r['paginacao'], 'diasAlerta' => $diasAlerta]);
}

if ($metodo === 'POST') {
    exigirPermissao('prazos.criar');
    $p = validarPrazo($pdo, $listas, lerCorpoJson());

    $id = emTransacao($pdo, function () use ($pdo, $usuario, $p) {
        $stmt = $pdo->prepare('INSERT INTO prazos (processo_id, titulo, descricao, data_vencimento, responsavel_id, status, criado_por)
            VALUES (:processo_id, :titulo, :descricao, :data_vencimento, :responsavel_id, :status, :criado_por)');
        $stmt->execute($p + ['criado_por' => $usuario['id']]);
        $novo = (int) $pdo->lastInsertId();
        registrarAuditoria('criar', 'prazo', $novo, 'Prazo cadastrado: ' . $p['titulo'], null, $p);
        return $novo;
    });
    respostaJson(['sucesso' => true, 'mensagem' => 'Prazo cadastrado com sucesso.', 'id' => $id], 201);
}

if ($metodo === 'PUT') {
    $id = idDaUrl();
    $antes = buscarOuFalhar($pdo, 'prazos', $id, 'Prazo não encontrado.');
    $acao = $_GET['acao'] ?? '';

    if ($acao === 'concluir') {
        exigirPermissao('prazos.concluir');
        if ($antes['status'] !== 'pendente') {
            erro('Este prazo não está pendente.', 409);
        }
        emTransacao($pdo, function () use ($pdo, $usuario, $id, $antes) {
            $up = $pdo->prepare("UPDATE prazos SET status = 'cumprido', concluido_em = NOW(), concluido_por = :u WHERE id = :id");
            $up->execute(['u' => $usuario['id'], 'id' => $id]);
            registrarAuditoria('editar', 'prazo', $id, 'Prazo marcado como cumprido: ' . $antes['titulo'], ['status' => $antes['status']], ['status' => 'cumprido']);
        });
        respostaJson(['sucesso' => true, 'mensagem' => 'Prazo marcado como cumprido.']);
    }

    exigirPermissao('prazos.editar');

    if ($acao === 'reabrir') {
        emTransacao($pdo, function () use ($pdo, $id, $antes) {
            $pdo->prepare("UPDATE prazos SET status = 'pendente', concluido_em = NULL, concluido_por = NULL WHERE id = :id")->execute(['id' => $id]);
            registrarAuditoria('editar', 'prazo', $id, 'Prazo reaberto: ' . $antes['titulo'], ['status' => $antes['status']], ['status' => 'pendente']);
        });
        respostaJson(['sucesso' => true, 'mensagem' => 'Prazo reaberto.']);
    }

    $p = validarPrazo($pdo, $listas, lerCorpoJson());
    emTransacao($pdo, function () use ($pdo, $id, $p, $antes) {
        // quando o status sai de "pendente", guarda quando foi concluído; quando volta, limpa
        $concluido = $p['status'] === 'pendente' ? null : ($antes['concluido_em'] ?? date('Y-m-d H:i:s'));
        $stmt = $pdo->prepare('UPDATE prazos SET processo_id = :processo_id, titulo = :titulo, descricao = :descricao,
            data_vencimento = :data_vencimento, responsavel_id = :responsavel_id, status = :status, concluido_em = :concluido
            WHERE id = :id');
        $stmt->execute($p + ['concluido' => $concluido, 'id' => $id]);
        [$a, $d] = diferencaAuditoria($antes, $p);
        registrarAuditoria('editar', 'prazo', $id, 'Prazo atualizado: ' . $p['titulo'], $a, $d);
    });
    respostaJson(['sucesso' => true, 'mensagem' => 'Prazo atualizado com sucesso.']);
}

if ($metodo === 'DELETE') {
    exigirPermissao('prazos.excluir');
    $id = idDaUrl();
    $antes = buscarOuFalhar($pdo, 'prazos', $id, 'Prazo não encontrado.');
    emTransacao($pdo, function () use ($pdo, $id, $antes) {
        $pdo->prepare('DELETE FROM prazos WHERE id = :id')->execute(['id' => $id]);
        registrarAuditoria('excluir', 'prazo', $id, 'Prazo excluído: ' . $antes['titulo'], $antes, null);
    });
    respostaJson(['sucesso' => true, 'mensagem' => 'Prazo excluído.']);
}

erro('Método não permitido.', 405);
