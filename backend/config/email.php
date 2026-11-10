<?php
/**
 * Envio de e-mail por SMTP (Gmail ou outro provedor), sem bibliotecas externas.
 *
 * Configuração no .env:
 *   SMTP_HOST=smtp.gmail.com
 *   SMTP_PORTA=465            (465 = SSL direto; 587 = STARTTLS)
 *   SMTP_USUARIO=conta@gmail.com
 *   SMTP_SENHA=senha de app de 16 letras gerada no Google
 *   SMTP_NOME=Juris Gestor    (nome que aparece como remetente)
 *
 * Em caso de falha lança RuntimeException (a mensagem vai só para o log).
 */

require_once __DIR__ . '/env.php';

function emailConfigurado(): bool
{
    return trim((string) env('SMTP_USUARIO', '')) !== '' && trim((string) env('SMTP_SENHA', '')) !== '';
}

// Codifica um texto com acentos para cabeçalho de e-mail (assunto, nome do remetente)
function cabecalhoUtf8(string $texto): string
{
    $texto = str_replace(["\r", "\n"], '', $texto);
    return '=?UTF-8?B?' . base64_encode($texto) . '?=';
}

function enviarEmail(string $para, string $assunto, string $html, string $texto): void
{
    $para = str_replace(["\r", "\n"], '', $para);
    if (!filter_var($para, FILTER_VALIDATE_EMAIL)) {
        throw new RuntimeException('Destinatário de e-mail inválido.');
    }
    if (!emailConfigurado()) {
        throw new RuntimeException('Envio de e-mail não configurado: preencha SMTP_USUARIO e SMTP_SENHA no .env.');
    }

    $host    = (string) env('SMTP_HOST', 'smtp.gmail.com');
    $porta   = (int) env('SMTP_PORTA', '465');
    $usuario = trim((string) env('SMTP_USUARIO'));
    // O Google mostra a senha de app com espaços ("abcd efgh ijkl mnop"); os espaços não fazem parte dela
    $senha   = str_replace(' ', '', (string) env('SMTP_SENHA'));
    $nome    = (string) env('SMTP_NOME', 'Juris Gestor');

    $endereco = ($porta === 465 ? 'ssl://' : 'tcp://') . $host . ':' . $porta;
    $contexto = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true]]);
    $smtp = @stream_socket_client($endereco, $codErro, $msgErro, 20, STREAM_CLIENT_CONNECT, $contexto);
    if (!$smtp) {
        throw new RuntimeException("Não foi possível conectar ao servidor SMTP ($endereco): $msgErro");
    }
    stream_set_timeout($smtp, 20);

    // Lê a resposta do servidor (pode ter várias linhas) e confere o código esperado
    $esperar = function (array $codigos) use ($smtp): string {
        $resposta = '';
        while (($linha = fgets($smtp, 1024)) !== false) {
            $resposta .= $linha;
            if (strlen($linha) < 4 || $linha[3] !== '-') {
                break;
            }
        }
        if (!in_array((int) substr($resposta, 0, 3), $codigos, true)) {
            throw new RuntimeException('Resposta inesperada do servidor SMTP: ' . trim($resposta));
        }
        return $resposta;
    };
    $comando = function (string $linha, array $codigos) use ($smtp, $esperar): string {
        fwrite($smtp, $linha . "\r\n");
        return $esperar($codigos);
    };

    try {
        $esperar([220]);
        $comando('EHLO juris-gestor.local', [250]);
        if ($porta !== 465) {
            $comando('STARTTLS', [220]);
            if (!stream_socket_enable_crypto($smtp, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT)) {
                throw new RuntimeException('Falha ao iniciar a conexão segura (STARTTLS).');
            }
            $comando('EHLO juris-gestor.local', [250]);
        }
        $comando('AUTH LOGIN', [334]);
        $comando(base64_encode($usuario), [334]);
        try {
            $comando(base64_encode($senha), [235]);
        } catch (RuntimeException $e) {
            throw new RuntimeException('O Gmail recusou o usuário/senha do SMTP. Confira se SMTP_SENHA é uma senha de app válida. ' . $e->getMessage());
        }
        $comando("MAIL FROM:<$usuario>", [250]);
        $comando("RCPT TO:<$para>", [250, 251]);
        $comando('DATA', [354]);

        $separador = 'jg-' . bin2hex(random_bytes(12));
        $dominio = substr(strrchr($usuario, '@'), 1) ?: 'localhost';
        $mensagem = implode("\r\n", [
            'Date: ' . date('r'),
            'From: ' . cabecalhoUtf8($nome) . " <$usuario>",
            "To: <$para>",
            'Subject: ' . cabecalhoUtf8($assunto),
            'Message-ID: <' . bin2hex(random_bytes(16)) . "@$dominio>",
            'MIME-Version: 1.0',
            "Content-Type: multipart/alternative; boundary=\"$separador\"",
            '',
            "--$separador",
            'Content-Type: text/plain; charset=UTF-8',
            'Content-Transfer-Encoding: base64',
            '',
            rtrim(chunk_split(base64_encode($texto), 76, "\r\n")),
            "--$separador",
            'Content-Type: text/html; charset=UTF-8',
            'Content-Transfer-Encoding: base64',
            '',
            rtrim(chunk_split(base64_encode($html), 76, "\r\n")),
            "--$separador--",
        ]);
        // Em base64 nenhuma linha começa com ".", então não é preciso duplicar pontos
        $comando($mensagem . "\r\n.", [250]);
        fwrite($smtp, "QUIT\r\n");
    } finally {
        fclose($smtp);
    }
}
