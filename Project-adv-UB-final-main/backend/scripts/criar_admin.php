<?php
/**
 * Cria o primeiro MASTER ADMIN pelo terminal.
 *
 *   php backend/scripts/criar_admin.php
 *
 * O script pergunta nome, e-mail e senha. A senha nunca é passada na linha
 * de comando nem guardada em arquivo. Só funciona se ainda não existir nenhum admin.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Rode este script pelo terminal.\n");
}

require_once __DIR__ . '/../config/env.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/audit.php';

function perguntar(string $texto): string
{
    echo $texto;
    return trim((string) fgets(STDIN));
}

// Lê a senha sem mostrar na tela (no Windows sem stty ela aparece digitada)
function perguntarSenha(string $texto): string
{
    echo $texto;
    $escondeu = false;
    if (DIRECTORY_SEPARATOR === '/' && function_exists('shell_exec')) {
        shell_exec('stty -echo 2>/dev/null');
        $escondeu = true;
    }
    $senha = trim((string) fgets(STDIN));
    if ($escondeu) {
        shell_exec('stty echo 2>/dev/null');
        echo "\n";
    }
    return $senha;
}

try {
    $pdo = getConexao();
    $total = (int) $pdo->query("SELECT COUNT(*) FROM usuarios WHERE perfil = 'master_admin'")->fetchColumn();
    if ($total > 0) {
        exit("Já existe um MASTER ADMIN. Novos usuários são criados pelo sistema, em Configurações > Usuários.\n");
    }

    echo "Criação do primeiro MASTER ADMIN\n\n";
    $nome  = perguntar('Nome completo: ');
    $email = mb_strtolower(perguntar('E-mail: '));
    $oab   = perguntar('OAB (opcional): ');
    $senha = perguntarSenha('Senha: ');
    $conf  = perguntarSenha('Repita a senha: ');

    if ($nome === '' || mb_strlen($nome) > 150) {
        exit("Nome inválido.\n");
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        exit("E-mail inválido.\n");
    }
    if ($senha !== $conf) {
        exit("As senhas não conferem.\n");
    }
    validarSenhaNova($senha);

    $pdo->beginTransaction();
    $stmt = $pdo->prepare("INSERT INTO usuarios (nome, email, senha_hash, oab, perfil, ativo) VALUES (:n, :e, :h, :o, 'master_admin', 1)");
    $stmt->execute(['n' => $nome, 'e' => $email, 'h' => password_hash($senha, PASSWORD_DEFAULT), 'o' => $oab !== '' ? $oab : null]);
    $id = (int) $pdo->lastInsertId();
    registrarAuditoria('criar', 'usuario', $id, 'Primeiro MASTER ADMIN criado pelo terminal', null,
        ['nome' => $nome, 'email' => $email, 'perfil' => 'master_admin'],
        ['id' => null, 'nome' => 'Instalação do sistema', 'perfil' => null]);
    $pdo->commit();

    echo "\nPronto! Administrador criado. Entre no sistema com o e-mail $email.\n";
} catch (ErroApi $e) {
    exit($e->getMessage() . "\n");
} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    exit('Não foi possível criar o administrador: ' . $e->getMessage() . "\n");
}
