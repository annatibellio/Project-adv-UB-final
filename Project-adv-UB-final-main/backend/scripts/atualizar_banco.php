<?php
/**
 * Aplica as atualizações pendentes do banco.
 *
 *   php backend/scripts/atualizar_banco.php
 *
 * Procura arquivos numerados em database/atualizacoes (ex.: 002_novo_campo.sql),
 * roda na ordem os que ainda não foram aplicados e anota na tabela versao_banco.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Rode este script pelo terminal.\n");
}

require_once __DIR__ . '/../config/env.php';
require_once __DIR__ . '/../config/database.php';

try {
    $pdo = getConexao();
    $atual = (int) $pdo->query('SELECT COALESCE(MAX(versao), 0) FROM versao_banco')->fetchColumn();

    $pendentes = [];
    foreach (glob(__DIR__ . '/../../database/atualizacoes/*.sql') as $arquivo) {
        if (preg_match('/^(\d+)_/', basename($arquivo), $m) && (int) $m[1] > $atual) {
            $pendentes[(int) $m[1]] = $arquivo;
        }
    }
    ksort($pendentes);

    if (!$pendentes) {
        exit("O banco já está atualizado (versão $atual).\n");
    }

    foreach ($pendentes as $versao => $arquivo) {
        echo 'Aplicando ' . basename($arquivo) . "...\n";
        // separa os comandos pelo ponto e vírgula no fim da linha
        $comandos = preg_split('/;\s*[\r\n]+/', (string) file_get_contents($arquivo));
        foreach ($comandos as $comando) {
            $comando = trim($comando);
            if ($comando !== '' && strpos($comando, '--') !== 0) {
                $pdo->exec($comando);
            }
        }
        $pdo->prepare('INSERT INTO versao_banco (versao, descricao) VALUES (:v, :d)')
            ->execute(['v' => $versao, 'd' => basename($arquivo, '.sql')]);
    }
    echo "Atualização concluída.\n";
} catch (Throwable $e) {
    exit('Erro ao atualizar o banco: ' . $e->getMessage() . "\n");
}
