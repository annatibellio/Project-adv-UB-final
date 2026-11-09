<?php
/**
 * Registro de auditoria.
 * Toda operação importante chama registrarAuditoria() dentro da mesma transação
 * da alteração. Se o registro falhar, a alteração inteira é desfeita.
 */

// Campos que nunca podem aparecer na auditoria
const AUDITORIA_CAMPOS_SECRETOS = ['senha', 'senha_hash', 'nova_senha', 'senha_atual'];

function limparDadosAuditoria(?array $dados): ?array
{
    if ($dados === null) {
        return null;
    }
    foreach (AUDITORIA_CAMPOS_SECRETOS as $campo) {
        unset($dados[$campo]);
    }
    return $dados;
}

/**
 * Compara dois arrays e devolve só o que mudou: [antes, depois].
 * Assim a auditoria mostra "o que foi alterado" sem repetir o registro inteiro.
 */
function diferencaAuditoria(array $antes, array $depois): array
{
    $a = [];
    $d = [];
    foreach ($depois as $campo => $valor) {
        $anterior = $antes[$campo] ?? null;
        if ((string) $anterior !== (string) $valor) {
            $a[$campo] = $anterior;
            $d[$campo] = $valor;
        }
    }
    return [$a, $d];
}

/**
 * Grava uma linha na tabela auditoria.
 * O usuário vem da sessão (nunca do front-end). Só eventos especiais, como
 * login falho ou a criação do primeiro admin, passam o $usuario manualmente.
 */
function registrarAuditoria(
    string $acao,
    string $entidade,
    ?int $entidadeId,
    string $descricao,
    ?array $antes = null,
    ?array $depois = null,
    ?array $usuario = null
): void {
    $u = $usuario ?? usuarioAtual();
    if ($u === null) {
        // Sem responsável identificado a operação não pode seguir
        throw new RuntimeException('Operação sem usuário identificado.');
    }

    $antes  = limparDadosAuditoria($antes);
    $depois = limparDadosAuditoria($depois);

    $stmt = getConexao()->prepare('INSERT INTO auditoria
        (usuario_id, usuario_nome, usuario_perfil, acao, entidade, entidade_id, descricao, dados_antes, dados_depois, ip, user_agent)
        VALUES (:uid, :nome, :perfil, :acao, :entidade, :eid, :descricao, :antes, :depois, :ip, :ua)');
    $stmt->execute([
        'uid'       => $u['id'] ?? null,
        'nome'      => mb_substr((string) $u['nome'], 0, 150),
        'perfil'    => $u['perfil'] ?? null,
        'acao'      => $acao,
        'entidade'  => $entidade,
        'eid'       => $entidadeId,
        'descricao' => mb_substr($descricao, 0, 500),
        'antes'     => $antes === null ? null : json_encode($antes, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE),
        'depois'    => $depois === null ? null : json_encode($depois, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE),
        'ip'        => $_SERVER['REMOTE_ADDR'] ?? null,
        'ua'        => isset($_SERVER['HTTP_USER_AGENT']) ? mb_substr($_SERVER['HTTP_USER_AGENT'], 0, 255) : null,
    ]);
}

// Roda a função dentro de uma transação (tudo ou nada)
function emTransacao(PDO $pdo, callable $fn)
{
    $pdo->beginTransaction();
    try {
        $resultado = $fn();
        $pdo->commit();
        return $resultado;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}
