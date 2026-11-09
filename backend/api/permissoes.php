<?php
/**
 * API de Permissões do perfil estagiário (RBAC).
 *
 * GET permissoes.php   catálogo de permissões e o que o estagiário tem hoje
 * PUT permissoes.php   { permissoes: ["clientes.ver", ...] } substitui a lista
 *
 * Só as permissões marcadas como "concedíveis" no catálogo podem ser liberadas.
 * Editar, excluir e administrar continuam sendo exclusivos do master.
 */
require_once __DIR__ . '/../config/api.php';

exigirLogin();
exigirPermissao('permissoes.gerenciar');
$pdo = getConexao();
$metodo = metodoHttp();

function permissoesAtuaisDoEstagiario(PDO $pdo): array
{
    $stmt = $pdo->prepare('SELECT permissao FROM permissoes_perfil WHERE perfil = :p ORDER BY permissao');
    $stmt->execute(['p' => PERFIL_ESTAGIARIO]);
    return $stmt->fetchAll(PDO::FETCH_COLUMN);
}

if ($metodo === 'GET') {
    $catalogo = [];
    foreach (catalogoPermissoes() as $chave => $info) {
        $catalogo[] = ['chave' => $chave, 'rotulo' => $info[0], 'grupo' => $info[1], 'concedivel' => $info[2]];
    }
    respostaJson(['sucesso' => true, 'catalogo' => $catalogo, 'estagiario' => permissoesAtuaisDoEstagiario($pdo)]);
}

if ($metodo === 'PUT') {
    $d = lerCorpoJson();
    if (!isset($d['permissoes']) || !is_array($d['permissoes'])) {
        erro('Envie a lista de permissões.');
    }

    $catalogo = catalogoPermissoes();
    $novas = [];
    foreach ($d['permissoes'] as $p) {
        if (!is_string($p) || !isset($catalogo[$p]) || $catalogo[$p][2] !== true) {
            erro('Há uma permissão que não pode ser liberada para o estagiário.');
        }
        $novas[$p] = true;
    }
    $novas = array_keys($novas);
    sort($novas);

    $antes = permissoesAtuaisDoEstagiario($pdo);

    emTransacao($pdo, function () use ($pdo, $novas, $antes) {
        $pdo->prepare('DELETE FROM permissoes_perfil WHERE perfil = :p')->execute(['p' => PERFIL_ESTAGIARIO]);
        $ins = $pdo->prepare('INSERT INTO permissoes_perfil (perfil, permissao) VALUES (:perfil, :perm)');
        foreach ($novas as $p) {
            $ins->execute(['perfil' => PERFIL_ESTAGIARIO, 'perm' => $p]);
        }
        registrarAuditoria('editar', 'permissoes', null, 'Permissões do perfil estagiário alteradas',
            ['liberadas' => $antes], ['liberadas' => $novas]);
    });

    respostaJson(['sucesso' => true, 'mensagem' => 'Permissões salvas. Elas valem já na próxima ação de cada estagiário.']);
}

erro('Método não permitido.', 405);
