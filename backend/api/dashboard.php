<?php
/**
 * GET dashboard.php
 * Indicadores do painel, todos calculados com o que existe no banco.
 * Cada bloco só vem preenchido se o usuário tiver permissão para aquela área.
 */
require_once __DIR__ . '/../config/api.php';

exigirLogin();
if (metodoHttp() !== 'GET') {
    erro('Método não permitido.', 405);
}
$pdo = getConexao();

$diasPrazo = (int) configuracao('prazo_alerta_dias', 5);
$diasAudiencia = (int) configuracao('alerta_audiencias_dias', 7);

$resposta = [
    'sucesso' => true,
    'processos' => null, 'prazos' => null, 'audiencias' => null, 'clientes' => null,
    'distribuicao' => [], 'movimentacoesRecentes' => [], 'prazosProximos' => [], 'audienciasProximas' => [],
    'atividades' => null,
];

if (temPermissao('processos.ver')) {
    $t = $pdo->query("SELECT COUNT(*) AS total,
        SUM(situacao <> 'Arquivado') AS ativos,
        SUM(situacao = 'Arquivado') AS arquivados FROM processos")->fetch();
    $resposta['processos'] = [
        'total' => (int) $t['total'], 'ativos' => (int) $t['ativos'], 'arquivados' => (int) $t['arquivados'],
    ];
    $resposta['distribuicao'] = $pdo->query('SELECT situacao, COUNT(*) AS total FROM processos GROUP BY situacao ORDER BY total DESC')->fetchAll();

    // Últimas movimentações registradas
    $resposta['movimentacoesRecentes'] = $pdo->query('SELECT m.id, m.tipo, m.descricao, m.data_hora, m.usuario_nome, p.id AS processo_id, p.numero_cnj
        FROM movimentacoes m JOIN processos p ON p.id = m.processo_id
        ORDER BY m.criado_em DESC, m.id DESC LIMIT 8')->fetchAll();
}

if (temPermissao('prazos.ver')) {
    $t = $pdo->query("SELECT
        COALESCE(SUM(status = 'pendente' AND data_vencimento < CURDATE()), 0) AS vencidos,
        COALESCE(SUM(status = 'pendente' AND data_vencimento BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL $diasPrazo DAY)), 0) AS proximos,
        COALESCE(SUM(status = 'pendente'), 0) AS pendentes
        FROM prazos")->fetch();
    $resposta['prazos'] = [
        'vencidos' => (int) $t['vencidos'], 'proximos' => (int) $t['proximos'], 'pendentes' => (int) $t['pendentes'], 'dias' => $diasPrazo,
    ];
    $resposta['prazosProximos'] = $pdo->query("SELECT z.id, z.titulo, z.data_vencimento, p.numero_cnj, u.nome AS responsavel_nome,
        (z.data_vencimento < CURDATE()) AS vencido
        FROM prazos z JOIN processos p ON p.id = z.processo_id JOIN usuarios u ON u.id = z.responsavel_id
        WHERE z.status = 'pendente' AND z.data_vencimento <= DATE_ADD(CURDATE(), INTERVAL $diasPrazo DAY)
        ORDER BY z.data_vencimento ASC LIMIT 6")->fetchAll();
}

if (temPermissao('agenda.ver')) {
    $t = $pdo->query("SELECT
        COALESCE(SUM(DATE(data_hora) = CURDATE()), 0) AS hoje,
        COALESCE(SUM(DATE(data_hora) BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL $diasAudiencia DAY)), 0) AS proximas
        FROM audiencias WHERE status IN ('Agendada','Confirmada')")->fetch();
    $resposta['audiencias'] = ['hoje' => (int) $t['hoje'], 'proximas' => (int) $t['proximas'], 'dias' => $diasAudiencia];
    $resposta['audienciasProximas'] = $pdo->query("SELECT a.id, a.tipo, a.data_hora, a.local_vara, p.numero_cnj
        FROM audiencias a LEFT JOIN processos p ON p.id = a.processo_id
        WHERE a.status IN ('Agendada','Confirmada') AND a.data_hora >= NOW()
        ORDER BY a.data_hora ASC LIMIT 5")->fetchAll();
}

if (temPermissao('clientes.ver')) {
    $resposta['clientes'] = ['total' => (int) $pdo->query('SELECT COUNT(*) FROM clientes')->fetchColumn()];
}

// Atividade dos usuários: só para quem pode consultar a auditoria
if (temPermissao('auditoria.ver')) {
    $resposta['atividades'] = [
        'recentes' => $pdo->query("SELECT usuario_nome, acao, entidade, descricao, criado_em FROM auditoria
            WHERE acao NOT IN ('login','logout') ORDER BY id DESC LIMIT 8")->fetchAll(),
        'porUsuario' => $pdo->query("SELECT usuario_nome, COUNT(*) AS total FROM auditoria
            WHERE criado_em >= DATE_SUB(NOW(), INTERVAL 30 DAY) AND usuario_id IS NOT NULL AND acao NOT IN ('login','logout','login_falha')
            GROUP BY usuario_id, usuario_nome ORDER BY total DESC LIMIT 6")->fetchAll(),
    ];
}

respostaJson($resposta);
