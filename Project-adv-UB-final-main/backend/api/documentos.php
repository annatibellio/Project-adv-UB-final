<?php
/**
 * API de Documentos.
 *
 * GET    documentos.php                lista (filtros: q, tipo, processo_id, cliente_id)
 * GET    documentos.php?download=5     baixa o arquivo (fica registrado na auditoria)
 * POST   documentos.php (multipart)    envia um novo documento
 * PUT    documentos.php?id=5           edita nome, tipo, vínculo e acesso (só master)
 * DELETE documentos.php?id=5           exclui (só master)
 *
 * Documentos com acesso "restrito" só aparecem para quem tem a permissão documentos.restritos
 * (por padrão, só o master). Os arquivos ficam em backend/uploads, que o servidor não abre direto.
 */
require_once __DIR__ . '/../config/api.php';

$usuario = exigirLogin();
$pdo = getConexao();
$listas = listasSistema();
$metodo = metodoHttp();

function regrasDocumento(array $listas): array
{
    return [
        'nome'         => ['rotulo' => 'Nome', 'max' => 200, 'obrigatorio' => true],
        'tipo'         => ['rotulo' => 'Tipo', 'tipo' => 'enum', 'opcoes' => $listas['tiposDocumento'], 'obrigatorio' => true],
        'processo_id'  => ['rotulo' => 'Processo', 'tipo' => 'int', 'min' => 1],
        'cliente_id'   => ['rotulo' => 'Cliente', 'tipo' => 'int', 'min' => 1],
        'nivel_acesso' => ['rotulo' => 'Acesso', 'tipo' => 'enum', 'opcoes' => ['equipe', 'restrito']],
    ];
}

function validarVinculos(PDO $pdo, array $d): array
{
    if ($d['processo_id'] !== null && !existeRegistro($pdo, 'processos', $d['processo_id'])) {
        erro('O processo escolhido não existe.');
    }
    if ($d['cliente_id'] !== null && !existeRegistro($pdo, 'clientes', $d['cliente_id'])) {
        erro('O cliente escolhido não existe.');
    }
    $d['nivel_acesso'] = $d['nivel_acesso'] ?? 'equipe';
    return $d;
}

// Documento restrito é escondido (404) de quem não pode ver
function carregarDocumentoVisivel(PDO $pdo, int $id): array
{
    $doc = buscarOuFalhar($pdo, 'documentos', $id, 'Documento não encontrado.');
    if ($doc['nivel_acesso'] === 'restrito' && !temPermissao('documentos.restritos')) {
        erro('Documento não encontrado.', 404);
    }
    return $doc;
}

if ($metodo === 'GET' && isset($_GET['download'])) {
    exigirPermissao('documentos.ver');
    $doc = carregarDocumentoVisivel($pdo, (int) $_GET['download']);

    // Quem baixou o quê fica registrado (LGPD)
    registrarAuditoria('baixar', 'documento', (int) $doc['id'], 'Download do documento: ' . $doc['nome']);
    enviarDownload($doc['arquivo_path'], $doc['arquivo_nome']);
}

if ($metodo === 'GET') {
    exigirPermissao('documentos.ver');

    $where = [];
    $params = [];
    if (!temPermissao('documentos.restritos')) {
        $where[] = "d.nivel_acesso = 'equipe'";
    }
    $q = trim((string) ($_GET['q'] ?? ''));
    if ($q !== '') {
        $where[] = '(d.nome LIKE :q1 OR d.arquivo_nome LIKE :q2 OR p.numero_cnj LIKE :q3)';
        $params['q1'] = termoLike($q);
        $params['q2'] = termoLike($q);
        $params['q3'] = termoLike($q);
    }
    if (!empty($_GET['tipo'])) {
        $where[] = 'd.tipo = :tipo';
        $params['tipo'] = (string) $_GET['tipo'];
    }
    foreach (['processo_id' => 'd.processo_id', 'cliente_id' => 'd.cliente_id'] as $filtro => $coluna) {
        if (!empty($_GET[$filtro])) {
            $where[] = "$coluna = :$filtro";
            $params[$filtro] = (int) $_GET[$filtro];
        }
    }

    $r = listarPaginado($pdo,
        'd.id, d.nome, d.tipo, d.arquivo_nome, d.tamanho, d.nivel_acesso, d.enviado_por_nome, d.criado_em,
         d.processo_id, d.cliente_id, p.numero_cnj, c.nome AS cliente_nome',
        'documentos d LEFT JOIN processos p ON p.id = d.processo_id LEFT JOIN clientes c ON c.id = d.cliente_id',
        $where ? 'WHERE ' . implode(' AND ', $where) : '',
        $params,
        'd.criado_em DESC, d.id DESC');

    respostaJson(['sucesso' => true, 'documentos' => $r['itens'], 'paginacao' => $r['paginacao']]);
}

if ($metodo === 'POST') {
    exigirPermissao('documentos.enviar');

    // O envio é multipart: os campos de texto chegam em $_POST
    $d = validarVinculos($pdo, validarCampos($_POST, regrasDocumento($listas)));
    if ($d['nivel_acesso'] === 'restrito' && !temPermissao('documentos.restritos')) {
        erro('Você não pode criar documentos restritos.', 403);
    }

    [$nomeOriginal, $caminho, $tamanho, $hash] = salvarUpload('arquivo', 'documentos');

    try {
        $id = emTransacao($pdo, function () use ($pdo, $usuario, $d, $nomeOriginal, $caminho, $tamanho, $hash) {
            $stmt = $pdo->prepare('INSERT INTO documentos (nome, tipo, processo_id, cliente_id, arquivo_nome, arquivo_path, tamanho, hash_sha256, nivel_acesso, enviado_por, enviado_por_nome)
                VALUES (:nome, :tipo, :processo_id, :cliente_id, :arquivo_nome, :arquivo_path, :tamanho, :hash, :nivel, :uid, :unome)');
            $stmt->execute([
                'nome' => $d['nome'], 'tipo' => $d['tipo'], 'processo_id' => $d['processo_id'], 'cliente_id' => $d['cliente_id'],
                'arquivo_nome' => $nomeOriginal, 'arquivo_path' => $caminho, 'tamanho' => $tamanho, 'hash' => $hash,
                'nivel' => $d['nivel_acesso'], 'uid' => $usuario['id'], 'unome' => $usuario['nome'],
            ]);
            $novo = (int) $pdo->lastInsertId();
            registrarAuditoria('criar', 'documento', $novo, 'Documento enviado: ' . $d['nome'], null,
                $d + ['arquivo_nome' => $nomeOriginal, 'tamanho' => $tamanho, 'hash_sha256' => $hash]);
            return $novo;
        });
    } catch (Throwable $e) {
        // se o banco falhou, não deixa o arquivo solto no disco
        apagarArquivoUpload($caminho);
        throw $e;
    }

    respostaJson(['sucesso' => true, 'mensagem' => 'Documento enviado com sucesso.', 'id' => $id], 201);
}

if ($metodo === 'PUT') {
    exigirPermissao('documentos.editar');
    $id = idDaUrl();
    $antes = buscarOuFalhar($pdo, 'documentos', $id, 'Documento não encontrado.');
    $d = validarVinculos($pdo, validarCampos(lerCorpoJson(), regrasDocumento($listas)));

    emTransacao($pdo, function () use ($pdo, $id, $d, $antes) {
        $stmt = $pdo->prepare('UPDATE documentos SET nome = :nome, tipo = :tipo, processo_id = :processo_id,
            cliente_id = :cliente_id, nivel_acesso = :nivel_acesso WHERE id = :id');
        $stmt->execute($d + ['id' => $id]);
        [$a, $b] = diferencaAuditoria($antes, $d);
        registrarAuditoria('editar', 'documento', $id, 'Documento atualizado: ' . $d['nome'], $a, $b);
    });
    respostaJson(['sucesso' => true, 'mensagem' => 'Documento atualizado.']);
}

if ($metodo === 'DELETE') {
    exigirPermissao('documentos.excluir');
    $id = idDaUrl();
    $antes = buscarOuFalhar($pdo, 'documentos', $id, 'Documento não encontrado.');

    emTransacao($pdo, function () use ($pdo, $id, $antes) {
        $pdo->prepare('DELETE FROM documentos WHERE id = :id')->execute(['id' => $id]);
        registrarAuditoria('excluir', 'documento', $id, 'Documento excluído: ' . $antes['nome'], $antes, null);
    });
    apagarArquivoUpload($antes['arquivo_path']);
    respostaJson(['sucesso' => true, 'mensagem' => 'Documento excluído.']);
}

erro('Método não permitido.', 405);
