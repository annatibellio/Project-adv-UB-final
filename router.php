<?php
// Roteador para o servidor embutido do PHP:  php -S localhost:8000 router.php
// No XAMPP ele não é usado. Aqui só bloqueamos o que não deve ser aberto pelo navegador.
$caminho = rawurldecode((string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));

$bloqueados = ['/database/', '/backend/config/', '/backend/scripts/', '/backend/uploads/', '/tests/', '/node_modules/'];
$bloqueiaArquivo = preg_match('#(^|/)\.env#', $caminho) || preg_match('#\.(sql|md)$#i', $caminho) || $caminho === '/package.json' || $caminho === '/router.php';

foreach ($bloqueados as $pasta) {
    if (strpos($caminho, $pasta) === 0) {
        $bloqueiaArquivo = true;
    }
}
if ($bloqueiaArquivo) {
    http_response_code(403);
    echo 'Acesso negado.';
    return true;
}

if ($caminho === '/') {
    header('Location: /pages/login/index.html');
    return true;
}

return false; // o resto o servidor entrega normalmente
