<?php
// Lê o arquivo .env da raiz do projeto (se ele existir).
// As configurações sensíveis (senha do banco, token de instalação) ficam lá
// e não no código. O arquivo .env.example mostra quais variáveis existem.

date_default_timezone_set('America/Sao_Paulo');

function carregarEnv(): array
{
    static $vars = null;
    if ($vars !== null) {
        return $vars;
    }

    $vars = [];
    $arquivo = dirname(__DIR__, 2) . '/.env';
    if (!is_file($arquivo)) {
        return $vars;
    }

    $linhas = file($arquivo, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($linhas as $linha) {
        $linha = trim(ltrim($linha, "\xEF\xBB\xBF"));
        if ($linha === '' || $linha[0] === '#' || strpos($linha, '=') === false) {
            continue;
        }
        [$chave, $valor] = explode('=', $linha, 2);
        $chave = trim($chave);
        $valor = trim($valor);
        // remove aspas em volta do valor, se tiver
        if (strlen($valor) >= 2 && ($valor[0] === '"' || $valor[0] === "'") && substr($valor, -1) === $valor[0]) {
            $valor = substr($valor, 1, -1);
        }
        $vars[$chave] = $valor;
    }

    return $vars;
}

// Busca uma variável: primeiro no .env, depois no ambiente do sistema
function env(string $chave, ?string $padrao = null): ?string
{
    $vars = carregarEnv();
    if (array_key_exists($chave, $vars)) {
        return $vars[$chave];
    }
    $valor = getenv($chave);
    return $valor !== false ? $valor : $padrao;
}
