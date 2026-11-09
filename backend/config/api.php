<?php
/**
 * Inclua este arquivo no começo de todo endpoint da API.
 * Carrega as configurações, abre a sessão e define como erros viram resposta JSON.
 */

require_once __DIR__ . '/env.php';
require_once __DIR__ . '/database.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/audit.php';

// Erros do PHP não aparecem na tela (podem expor caminhos e dados), vão para o log
ini_set('display_errors', '0');

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: same-origin');
header('Cache-Control: no-store');
header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");

set_exception_handler(function (Throwable $e): void {
    if ($e instanceof ErroApi) {
        respostaJson(['sucesso' => false, 'mensagem' => $e->getMessage()], $e->status);
    }
    error_log((string) $e);
    $mensagem = 'Erro interno do servidor.';
    // mensagem amigável quando o problema é a conexão com o banco
    if ($e instanceof RuntimeException && strpos($e->getMessage(), 'banco de dados') !== false) {
        $mensagem = $e->getMessage();
    }
    if (!headers_sent()) {
        header('Content-Type: application/json; charset=utf-8');
    }
    respostaJson(['sucesso' => false, 'mensagem' => $mensagem], 500);
});

iniciarSessaoSegura();
