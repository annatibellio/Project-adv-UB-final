<?php
/**
 * GET relatorios.php?tipo=processos|clientes|movimentacoes|prazos|atividades
 *     &inicio=AAAA-MM-DD &fim=AAAA-MM-DD &responsavel_id=N &status=...
 *     &formato=json (padrão) ou csv
 *
 * Todos os dados vêm do banco. O relatório "atividades" é a auditoria e
 * só o master acessa. A exportação CSV também fica registrada na auditoria.
 */
require_once __DIR__ . '/../config/api.php';

exigirLogin();
if (metodoHttp() !== 'GET') {
    erro('Método não permitido.', 405);
}
$pdo = getConexao();

$tipo = (string) ($_GET['tipo'] ?? '');
if (!in_array($tipo, ['processos', 'clientes', 'movimentacoes', 'prazos', 'atividades'], true)) {
    erro('Escolha um tipo de relatório válido.');
}
exigirPermissao($tipo === 'atividades' ? 'auditoria.ver' : 'relatorios.ver');

// Os relatórios de dados de processo também respeitam as áreas que o usuário pode ver
$areaNecessaria = ['processos' => 'processos.ver', 'clientes' => 'clientes.ver', 'movimentacoes' => 'processos.ver', 'prazos' => 'prazos.ver'];
if (isset($areaNecessaria[$tipo])) {
    exigirPermissao($areaNecessaria[$tipo]);
}

$inicio = dataValida($_GET['inicio'] ?? '') ? $_GET['inicio'] : null;
$fim    = dataValida($_GET['fim'] ?? '') ? $_GET['fim'] : null;
$resp   = !empty($_GET['responsavel_id']) ? (int) $_GET['responsavel_id'] : null;
$status = trim((string) ($_GET['status'] ?? ''));

$where = [];
$params = [];

// Cada relatório diz de onde vêm os dados, quais colunas mostra e como filtra
switch ($tipo) {
    case 'processos':
        $colunas = 'p.numero_cnj, c.nome AS cliente, p.area, p.tribunal, p.vara, p.fase, p.situacao, u.nome AS advogado, p.data_distribuicao';
        $from = 'processos p JOIN clientes c ON c.id = p.cliente_id JOIN usuarios u ON u.id = p.advogado_id';
        $ordem = 'p.data_distribuicao DESC, p.id DESC';
        $campoData = 'p.data_distribuicao'; $dataComHora = false;
        $campoResp = 'p.advogado_id'; $campoStatus = 'p.situacao';
        $cabecalho = [
            ['numero_cnj', 'Número CNJ', 'texto'], ['cliente', 'Cliente', 'texto'], ['area', 'Área', 'texto'],
            ['tribunal', 'Tribunal', 'texto'], ['vara', 'Vara', 'texto'], ['fase', 'Fase', 'texto'],
            ['situacao', 'Situação', 'texto'], ['advogado', 'Advogado', 'texto'], ['data_distribuicao', 'Distribuição', 'data'],
        ];
        break;

    case 'clientes':
        $colunas = "c.nome, IF(c.tipo_pessoa = 'PF', 'Pessoa física', 'Pessoa jurídica') AS tipo, c.cpf_cnpj, c.email, c.telefone,
            CONCAT_WS('/', c.cidade, c.uf) AS cidade_uf, IF(c.ativo = 1, 'Ativo', 'Inativo') AS situacao,
            (SELECT COUNT(*) FROM processos p WHERE p.cliente_id = c.id) AS total_processos, c.criado_em";
        $from = 'clientes c';
        $ordem = 'c.nome ASC';
        $campoData = 'c.criado_em'; $dataComHora = true;
        $campoResp = 'c.criado_por'; $campoStatus = null;
        if ($status === 'ativo' || $status === 'inativo') {
            $where[] = 'c.ativo = :st_ativo';
            $params['st_ativo'] = $status === 'ativo' ? 1 : 0;
        }
        $cabecalho = [
            ['nome', 'Nome', 'texto'], ['tipo', 'Tipo', 'texto'], ['cpf_cnpj', 'CPF/CNPJ', 'texto'], ['email', 'E-mail', 'texto'],
            ['telefone', 'Telefone', 'texto'], ['cidade_uf', 'Cidade/UF', 'texto'], ['situacao', 'Situação', 'texto'],
            ['total_processos', 'Processos', 'numero'], ['criado_em', 'Cadastro', 'datahora'],
        ];
        break;

    case 'movimentacoes':
        $colunas = 'm.data_hora, p.numero_cnj, c.nome AS cliente, m.tipo, m.descricao, m.usuario_nome AS responsavel';
        $from = 'movimentacoes m JOIN processos p ON p.id = m.processo_id JOIN clientes c ON c.id = p.cliente_id';
        $ordem = 'm.data_hora DESC, m.id DESC';
        $campoData = 'm.data_hora'; $dataComHora = true;
        $campoResp = 'm.usuario_id'; $campoStatus = 'm.tipo';
        $cabecalho = [
            ['data_hora', 'Data', 'datahora'], ['numero_cnj', 'Processo', 'texto'], ['cliente', 'Cliente', 'texto'],
            ['tipo', 'Tipo', 'texto'], ['descricao', 'Descrição', 'texto'], ['responsavel', 'Responsável', 'texto'],
        ];
        break;

    case 'prazos':
        $colunas = "z.data_vencimento, z.titulo, p.numero_cnj, c.nome AS cliente, u.nome AS responsavel,
            CASE WHEN z.status = 'pendente' AND z.data_vencimento < CURDATE() THEN 'Vencido'
                 WHEN z.status = 'pendente' THEN 'Pendente'
                 WHEN z.status = 'cumprido' THEN 'Cumprido' ELSE 'Cancelado' END AS situacao";
        $from = 'prazos z JOIN processos p ON p.id = z.processo_id JOIN clientes c ON c.id = p.cliente_id JOIN usuarios u ON u.id = z.responsavel_id';
        $ordem = 'z.data_vencimento ASC, z.id ASC';
        $campoData = 'z.data_vencimento'; $dataComHora = false;
        $campoResp = 'z.responsavel_id'; $campoStatus = null;
        if ($status === 'vencido') {
            $where[] = "z.status = 'pendente' AND z.data_vencimento < CURDATE()";
        } elseif (in_array($status, ['pendente', 'cumprido', 'cancelado'], true)) {
            $where[] = 'z.status = :st_prazo';
            $params['st_prazo'] = $status;
        }
        $cabecalho = [
            ['data_vencimento', 'Vencimento', 'data'], ['titulo', 'Prazo', 'texto'], ['numero_cnj', 'Processo', 'texto'],
            ['cliente', 'Cliente', 'texto'], ['responsavel', 'Responsável', 'texto'], ['situacao', 'Situação', 'texto'],
        ];
        break;

    default: // atividades
        $colunas = 'a.criado_em, a.usuario_nome, a.acao, a.entidade, a.descricao, a.ip';
        $from = 'auditoria a';
        $ordem = 'a.id DESC';
        $campoData = 'a.criado_em'; $dataComHora = true;
        $campoResp = 'a.usuario_id'; $campoStatus = 'a.acao';
        $cabecalho = [
            ['criado_em', 'Data', 'datahora'], ['usuario_nome', 'Usuário', 'texto'], ['acao', 'Ação', 'texto'],
            ['entidade', 'Registro', 'texto'], ['descricao', 'Descrição', 'texto'], ['ip', 'IP', 'texto'],
        ];
}

// Filtros comuns de período, responsável e status
if ($inicio !== null) {
    $where[] = "$campoData >= :f_inicio";
    $params['f_inicio'] = $dataComHora ? $inicio . ' 00:00:00' : $inicio;
}
if ($fim !== null) {
    $where[] = "$campoData <= :f_fim";
    $params['f_fim'] = $dataComHora ? $fim . ' 23:59:59' : $fim;
}
if ($resp !== null) {
    $where[] = "$campoResp = :f_resp";
    $params['f_resp'] = $resp;
}
if ($status !== '' && $campoStatus !== null) {
    $where[] = "$campoStatus = :f_status";
    $params['f_status'] = $status;
}
$clausula = $where ? 'WHERE ' . implode(' AND ', $where) : '';

// Exportação: manda todas as linhas (até 50 mil) em CSV
if (($_GET['formato'] ?? 'json') === 'csv') {
    $stmt = $pdo->prepare("SELECT $colunas FROM $from $clausula ORDER BY $ordem LIMIT 50000");
    $stmt->execute($params);
    $linhas = $stmt->fetchAll();

    registrarAuditoria('exportar', 'relatorio', null, "Relatório de $tipo exportado em CSV (" . count($linhas) . ' linhas)', null, ['filtros' => $_GET]);

    $chaves = array_column($cabecalho, 0);
    $saida = [];
    foreach ($linhas as $l) {
        $linha = [];
        foreach ($chaves as $k) {
            $linha[] = $l[$k] ?? '';
        }
        $saida[] = $linha;
    }
    enviarCsv('relatorio_' . $tipo . '_' . date('Y-m-d') . '.csv', array_column($cabecalho, 1), $saida);
}

$r = listarPaginado($pdo, $colunas, $from, $clausula, $params, $ordem);
respostaJson([
    'sucesso'   => true,
    'tipo'      => $tipo,
    'colunas'   => array_map(function ($c) {
        return ['chave' => $c[0], 'rotulo' => $c[1], 'tipo' => $c[2]];
    }, $cabecalho),
    'linhas'    => $r['itens'],
    'paginacao' => $r['paginacao'],
]);
