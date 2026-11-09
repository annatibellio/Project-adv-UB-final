<?php
/**
 * API de Processos.
 *
 * GET    processos.php            lista com filtros e paginação
 * GET    processos.php?id=1       processo completo (movimentações, prazos, documentos)
 * POST   processos.php            cadastra (só master)
 * PUT    processos.php?id=1       edita os dados do processo (só master)
 * DELETE processos.php?id=1       exclui (só master). A auditoria guarda uma cópia.
 *
 * O estagiário não passa por aqui para alterar nada: ele registra
 * andamento pelo endpoint movimentacoes.php.
 */
require_once __DIR__ . '/../config/api.php';

$usuario = exigirLogin();
$pdo = getConexao();
$listas = listasSistema();

function regrasProcesso(array $listas): array
{
    return [
        'numero_cnj'        => ['rotulo' => 'Número CNJ', 'max' => 30, 'obrigatorio' => true],
        'cliente_id'        => ['rotulo' => 'Cliente', 'tipo' => 'int', 'min' => 1, 'obrigatorio' => true],
        'area'              => ['rotulo' => 'Área', 'tipo' => 'enum', 'opcoes' => $listas['areas'], 'obrigatorio' => true],
        'tribunal'          => ['rotulo' => 'Tribunal', 'max' => 80, 'obrigatorio' => true],
        'comarca'           => ['rotulo' => 'Comarca', 'max' => 100],
        'vara'              => ['rotulo' => 'Vara', 'max' => 150, 'obrigatorio' => true],
        'parte_contraria'   => ['rotulo' => 'Parte contrária', 'max' => 150],
        'partes_envolvidas' => ['rotulo' => 'Partes envolvidas', 'max' => 5000],
        'advogado_id'       => ['rotulo' => 'Advogado responsável', 'tipo' => 'int', 'min' => 1, 'obrigatorio' => true],
        'fase'              => ['rotulo' => 'Fase processual', 'tipo' => 'enum', 'opcoes' => $listas['fases'], 'obrigatorio' => true],
        'situacao'          => ['rotulo' => 'Situação', 'tipo' => 'enum', 'opcoes' => $listas['situacoes'], 'obrigatorio' => true],
        'data_distribuicao' => ['rotulo' => 'Data de distribuição', 'tipo' => 'data', 'obrigatorio' => true],
        'valor_causa'       => ['rotulo' => 'Valor da causa', 'tipo' => 'decimal'],
        'observacoes'       => ['rotulo' => 'Observações', 'max' => 5000],
    ];
}

// Valida o formulário e confere se cliente e advogado existem
function validarProcesso(PDO $pdo, array $listas, array $entrada): array
{
    $p = validarCampos($entrada, regrasProcesso($listas));

    // formato do número único: 0000000-00.0000.0.00.0000
    if (!preg_match('/^\d{7}-\d{2}\.\d{4}\.\d\.\d{2}\.\d{4}$/', $p['numero_cnj'])) {
        erro('O número do processo deve seguir o padrão CNJ: 0000000-00.0000.0.00.0000');
    }
    if (!existeRegistro($pdo, 'clientes', $p['cliente_id'])) {
        erro('O cliente escolhido não existe.');
    }
    if (!existeRegistro($pdo, 'usuarios', $p['advogado_id'], 'AND ativo = 1')) {
        erro('O advogado responsável precisa ser um usuário ativo.');
    }
    return $p;
}

// Insere uma movimentação gerada pelo próprio sistema (ex.: cadastro do processo)
function movimentacaoDoSistema(PDO $pdo, array $usuario, int $processoId, string $descricao, ?string $faseAnterior = null, ?string $faseNova = null): void
{
    $stmt = $pdo->prepare("INSERT INTO movimentacoes (processo_id, tipo, descricao, fase_anterior, fase_nova, data_hora, usuario_id, usuario_nome)
        VALUES (:p, 'Sistema', :d, :fa, :fn, NOW(), :uid, :unome)");
    $stmt->execute(['p' => $processoId, 'd' => $descricao, 'fa' => $faseAnterior, 'fn' => $faseNova, 'uid' => $usuario['id'], 'unome' => $usuario['nome']]);
}

$metodo = metodoHttp();

if ($metodo === 'GET') {
    exigirPermissao('processos.ver');

    // Processo completo
    if (isset($_GET['id'])) {
        $id = idDaUrl();
        $stmt = $pdo->prepare('SELECT p.*, c.nome AS cliente_nome, c.cpf_cnpj AS cliente_cpf_cnpj, u.nome AS advogado_nome, u.oab AS advogado_oab
            FROM processos p
            JOIN clientes c ON c.id = p.cliente_id
            JOIN usuarios u ON u.id = p.advogado_id
            WHERE p.id = :id');
        $stmt->execute(['id' => $id]);
        $processo = $stmt->fetch();
        if (!$processo) {
            erro('Processo não encontrado.', 404);
        }

        $m = $pdo->prepare('SELECT id, tipo, descricao, fase_anterior, fase_nova, data_hora, usuario_nome, criado_em
            FROM movimentacoes WHERE processo_id = :id ORDER BY data_hora DESC, id DESC');
        $m->execute(['id' => $id]);
        $processo['movimentacoes'] = $m->fetchAll();

        if (temPermissao('prazos.ver')) {
            $pz = $pdo->prepare('SELECT z.id, z.titulo, z.data_vencimento, z.status, u.nome AS responsavel_nome
                FROM prazos z JOIN usuarios u ON u.id = z.responsavel_id
                WHERE z.processo_id = :id ORDER BY z.data_vencimento ASC');
            $pz->execute(['id' => $id]);
            $processo['prazos'] = $pz->fetchAll();
        } else {
            $processo['prazos'] = [];
        }

        // Documentos: quem não tem acesso a restritos não vê esses arquivos
        if (temPermissao('documentos.ver')) {
            $restritos = temPermissao('documentos.restritos') ? '' : "AND nivel_acesso = 'equipe'";
            $dc = $pdo->prepare("SELECT id, nome, tipo, arquivo_nome, tamanho, nivel_acesso, enviado_por_nome, criado_em
                FROM documentos WHERE processo_id = :id $restritos ORDER BY criado_em DESC");
            $dc->execute(['id' => $id]);
            $processo['documentos'] = $dc->fetchAll();
        } else {
            $processo['documentos'] = [];
        }

        respostaJson(['sucesso' => true, 'processo' => $processo]);
    }

    // Lista com filtros
    $where = [];
    $params = [];
    $texto = ['numero' => 'p.numero_cnj', 'cliente' => 'c.nome'];
    foreach ($texto as $filtro => $coluna) {
        $v = trim((string) ($_GET[$filtro] ?? ''));
        if ($v !== '') {
            $where[] = "$coluna LIKE :$filtro";
            $params[$filtro] = termoLike($v);
        }
    }
    $cpf = soNumeros((string) ($_GET['cpf'] ?? ''));
    if ($cpf !== '') {
        $where[] = 'c.cpf_cnpj LIKE :cpf';
        $params['cpf'] = termoLike($cpf);
    }
    foreach (['area' => 'p.area', 'situacao' => 'p.situacao', 'fase' => 'p.fase'] as $filtro => $coluna) {
        $v = trim((string) ($_GET[$filtro] ?? ''));
        if ($v !== '') {
            $where[] = "$coluna = :$filtro";
            $params[$filtro] = $v;
        }
    }
    foreach (['advogado_id' => 'p.advogado_id', 'cliente_id' => 'p.cliente_id'] as $filtro => $coluna) {
        if (!empty($_GET[$filtro])) {
            $where[] = "$coluna = :$filtro";
            $params[$filtro] = (int) $_GET[$filtro];
        }
    }

    $r = listarPaginado($pdo,
        'p.id, p.numero_cnj, p.area, p.tribunal, p.vara, p.fase, p.situacao, p.data_distribuicao, p.atualizado_em,
         c.id AS cliente_id, c.nome AS cliente_nome, u.nome AS advogado_nome,
         (SELECT MAX(m.data_hora) FROM movimentacoes m WHERE m.processo_id = p.id) AS ultima_movimentacao',
        'processos p JOIN clientes c ON c.id = p.cliente_id JOIN usuarios u ON u.id = p.advogado_id',
        $where ? 'WHERE ' . implode(' AND ', $where) : '',
        $params,
        'p.atualizado_em DESC, p.id DESC');

    respostaJson(['sucesso' => true, 'processos' => $r['itens'], 'paginacao' => $r['paginacao']]);
}

if ($metodo === 'POST') {
    exigirPermissao('processos.criar');
    $p = validarProcesso($pdo, $listas, lerCorpoJson());

    $id = emTransacao($pdo, function () use ($pdo, $usuario, $p) {
        $stmt = $pdo->prepare('INSERT INTO processos
            (numero_cnj, cliente_id, area, tribunal, comarca, vara, parte_contraria, partes_envolvidas, advogado_id, fase, situacao, data_distribuicao, valor_causa, observacoes, criado_por)
            VALUES (:numero_cnj, :cliente_id, :area, :tribunal, :comarca, :vara, :parte_contraria, :partes_envolvidas, :advogado_id, :fase, :situacao, :data_distribuicao, :valor_causa, :observacoes, :criado_por)');
        try {
            $stmt->execute($p + ['criado_por' => $usuario['id']]);
        } catch (PDOException $e) {
            tratarDuplicado($e, 'Já existe um processo com este número.');
        }
        $novo = (int) $pdo->lastInsertId();

        // Primeira movimentação do histórico
        movimentacaoDoSistema($pdo, $usuario, $novo, 'Processo cadastrado no sistema', null, $p['fase']);
        registrarAuditoria('criar', 'processo', $novo, 'Processo criado: ' . $p['numero_cnj'], null, $p);
        return $novo;
    });

    respostaJson(['sucesso' => true, 'mensagem' => 'Processo cadastrado com sucesso.', 'id' => $id], 201);
}

if ($metodo === 'PUT') {
    exigirPermissao('processos.editar');
    $id = idDaUrl();
    $antes = buscarOuFalhar($pdo, 'processos', $id, 'Processo não encontrado.');
    $p = validarProcesso($pdo, $listas, lerCorpoJson());

    emTransacao($pdo, function () use ($pdo, $usuario, $id, $p, $antes) {
        $stmt = $pdo->prepare('UPDATE processos SET numero_cnj = :numero_cnj, cliente_id = :cliente_id, area = :area, tribunal = :tribunal,
            comarca = :comarca, vara = :vara, parte_contraria = :parte_contraria, partes_envolvidas = :partes_envolvidas,
            advogado_id = :advogado_id, fase = :fase, situacao = :situacao, data_distribuicao = :data_distribuicao,
            valor_causa = :valor_causa, observacoes = :observacoes WHERE id = :id');
        try {
            $stmt->execute($p + ['id' => $id]);
        } catch (PDOException $e) {
            tratarDuplicado($e, 'Já existe outro processo com este número.');
        }

        // Mudança de fase ou situação aparece na linha do tempo
        if ($antes['fase'] !== $p['fase']) {
            movimentacaoDoSistema($pdo, $usuario, $id, 'Fase alterada pelo administrador', $antes['fase'], $p['fase']);
        }
        if ($antes['situacao'] !== $p['situacao']) {
            movimentacaoDoSistema($pdo, $usuario, $id, 'Situação alterada de "' . $antes['situacao'] . '" para "' . $p['situacao'] . '"');
        }

        [$a, $d] = diferencaAuditoria($antes, $p);
        registrarAuditoria('editar', 'processo', $id, 'Processo atualizado: ' . $p['numero_cnj'], $a, $d);
    });

    respostaJson(['sucesso' => true, 'mensagem' => 'Processo atualizado com sucesso.']);
}

if ($metodo === 'DELETE') {
    exigirPermissao('processos.excluir');
    $id = idDaUrl();
    $antes = buscarOuFalhar($pdo, 'processos', $id, 'Processo não encontrado.');

    // Antes de apagar, guarda na auditoria tudo o que existia sobre o processo
    $arquivos = [];
    emTransacao($pdo, function () use ($pdo, $id, $antes, &$arquivos) {
        $copia = $antes;
        foreach (['movimentacoes', 'prazos'] as $tabela) {
            $s = $pdo->prepare("SELECT * FROM $tabela WHERE processo_id = :id");
            $s->execute(['id' => $id]);
            $copia[$tabela] = $s->fetchAll();
        }
        $s = $pdo->prepare('SELECT id, nome, tipo, arquivo_nome, arquivo_path, nivel_acesso, enviado_por_nome, criado_em FROM documentos WHERE processo_id = :id');
        $s->execute(['id' => $id]);
        $copia['documentos'] = $s->fetchAll();
        foreach ($copia['documentos'] as $doc) {
            $arquivos[] = $doc['arquivo_path'];
        }

        $pdo->prepare('DELETE FROM processos WHERE id = :id')->execute(['id' => $id]);
        registrarAuditoria('excluir', 'processo', $id, 'Processo excluído: ' . $antes['numero_cnj'], $copia, null);
    });

    // Os arquivos só saem do disco depois que a transação deu certo
    foreach ($arquivos as $caminho) {
        apagarArquivoUpload($caminho);
    }

    respostaJson(['sucesso' => true, 'mensagem' => 'Processo excluído.']);
}

erro('Método não permitido.', 405);
