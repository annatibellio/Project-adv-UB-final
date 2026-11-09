<?php
/**
 * API de Movimentações.
 *
 * GET    movimentacoes.php?processo_id=1   histórico do processo
 * POST   movimentacoes.php                 registra uma NOVA movimentação
 * DELETE movimentacoes.php?id=5            exclui (só master, fica na auditoria)
 *
 * Não existe edição: uma movimentação registrada não muda. Se algo foi lançado
 * errado, o master exclui e registra de novo, e a auditoria guarda os dois fatos.
 */
require_once __DIR__ . '/../config/api.php';

$usuario = exigirLogin();
$pdo = getConexao();
$listas = listasSistema();
$metodo = metodoHttp();

if ($metodo === 'GET') {
    exigirPermissao('processos.ver');
    $processoId = idDaUrl('processo_id');
    if ($processoId <= 0) {
        erro('Informe o processo.');
    }
    $stmt = $pdo->prepare('SELECT id, tipo, descricao, fase_anterior, fase_nova, data_hora, usuario_nome, criado_em
        FROM movimentacoes WHERE processo_id = :id ORDER BY data_hora DESC, id DESC');
    $stmt->execute(['id' => $processoId]);
    respostaJson(['sucesso' => true, 'movimentacoes' => $stmt->fetchAll()]);
}

if ($metodo === 'POST') {
    exigirPermissao('movimentacoes.registrar');

    // O responsável NÃO vem do formulário: é sempre o usuário logado
    $d = validarCampos(lerCorpoJson(), [
        'processo_id' => ['rotulo' => 'Processo', 'tipo' => 'int', 'min' => 1, 'obrigatorio' => true],
        'tipo'        => ['rotulo' => 'Tipo', 'tipo' => 'enum', 'opcoes' => $listas['tiposMovimentacao'], 'obrigatorio' => true],
        'descricao'   => ['rotulo' => 'Descrição', 'max' => 5000, 'obrigatorio' => true],
        'data'        => ['rotulo' => 'Data', 'tipo' => 'data'],
        'hora'        => ['rotulo' => 'Hora', 'tipo' => 'hora'],
        'fase_nova'   => ['rotulo' => 'Nova fase', 'tipo' => 'enum', 'opcoes' => $listas['fases']],
    ]);
    $processo = buscarOuFalhar($pdo, 'processos', $d['processo_id'], 'Processo não encontrado.');

    $dataHora = ($d['data'] ?? date('Y-m-d')) . ' ' . ($d['hora'] ?? date('H:i')) . ':00';
    if (strtotime($dataHora) > time() + 3600) {
        erro('A data e a hora da movimentação não podem estar no futuro.');
    }

    // Só guarda a fase se ela realmente mudou
    $faseNova = ($d['fase_nova'] !== null && $d['fase_nova'] !== $processo['fase']) ? $d['fase_nova'] : null;

    $id = emTransacao($pdo, function () use ($pdo, $usuario, $d, $processo, $dataHora, $faseNova) {
        // Salva a nova movimentação sem alterar o histórico anterior
        $stmt = $pdo->prepare('INSERT INTO movimentacoes (processo_id, tipo, descricao, fase_anterior, fase_nova, data_hora, usuario_id, usuario_nome)
            VALUES (:p, :tipo, :descricao, :fa, :fn, :data_hora, :uid, :unome)');
        $stmt->execute([
            'p' => $processo['id'], 'tipo' => $d['tipo'], 'descricao' => $d['descricao'],
            'fa' => $faseNova !== null ? $processo['fase'] : null, 'fn' => $faseNova,
            'data_hora' => $dataHora, 'uid' => $usuario['id'], 'unome' => $usuario['nome'],
        ]);
        $novo = (int) $pdo->lastInsertId();

        // Atualiza a fase atual (se mudou) e a data de última atualização do processo
        if ($faseNova !== null) {
            $up = $pdo->prepare('UPDATE processos SET fase = :f, atualizado_em = NOW() WHERE id = :id');
            $up->execute(['f' => $faseNova, 'id' => $processo['id']]);
        } else {
            $pdo->prepare('UPDATE processos SET atualizado_em = NOW() WHERE id = :id')->execute(['id' => $processo['id']]);
        }

        registrarAuditoria('movimentar', 'movimentacao', $novo,
            'Movimentação registrada no processo ' . $processo['numero_cnj'],
            $faseNova !== null ? ['fase' => $processo['fase']] : null,
            ['processo_id' => (int) $processo['id'], 'tipo' => $d['tipo'], 'descricao' => $d['descricao'], 'data_hora' => $dataHora]
                + ($faseNova !== null ? ['fase' => $faseNova] : []));
        return $novo;
    });

    respostaJson(['sucesso' => true, 'mensagem' => 'Movimentação registrada.', 'id' => $id], 201);
}

if ($metodo === 'PUT' || $metodo === 'PATCH') {
    erro('Movimentações registradas não podem ser editadas. Registre uma nova movimentação.', 405);
}

if ($metodo === 'DELETE') {
    exigirPermissao('movimentacoes.excluir');
    $id = idDaUrl();
    $antes = buscarOuFalhar($pdo, 'movimentacoes', $id, 'Movimentação não encontrada.');

    emTransacao($pdo, function () use ($pdo, $id, $antes) {
        $pdo->prepare('DELETE FROM movimentacoes WHERE id = :id')->execute(['id' => $id]);
        registrarAuditoria('excluir', 'movimentacao', $id, 'Movimentação excluída do processo ' . $antes['processo_id'], $antes, null);
    });

    respostaJson(['sucesso' => true, 'mensagem' => 'Movimentação excluída.']);
}

erro('Método não permitido.', 405);
