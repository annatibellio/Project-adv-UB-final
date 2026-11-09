<?php
/**
 * API de Clientes.
 *
 * GET    clientes.php               lista (filtros: q, ativo, pagina, por_pagina)
 * GET    clientes.php?opcoes=1      lista leve para os selects de outras telas
 * GET    clientes.php?id=1          cliente com processos e histórico de contatos
 * POST   clientes.php               cadastra (só master)
 * POST   clientes.php?acao=interacao&id=1   registra um contato no histórico
 * PUT    clientes.php?id=1          edita (só master)
 * DELETE clientes.php?id=1          exclui (só master, se não tiver processos)
 */
require_once __DIR__ . '/../config/api.php';

$usuario = exigirLogin();
$pdo = getConexao();

function regrasCliente(): array
{
    return [
        'tipo_pessoa' => ['rotulo' => 'Tipo de pessoa', 'tipo' => 'enum', 'opcoes' => ['PF', 'PJ'], 'obrigatorio' => true],
        'nome'        => ['rotulo' => 'Nome', 'max' => 150, 'obrigatorio' => true],
        'cpf_cnpj'    => ['rotulo' => 'CPF/CNPJ', 'max' => 18, 'obrigatorio' => true],
        'email'       => ['rotulo' => 'E-mail', 'tipo' => 'email'],
        'telefone'    => ['rotulo' => 'Telefone', 'tipo' => 'telefone'],
        'endereco'    => ['rotulo' => 'Endereço', 'max' => 200],
        'cidade'      => ['rotulo' => 'Cidade', 'max' => 80],
        'uf'          => ['rotulo' => 'UF', 'tipo' => 'enum', 'opcoes' => listasSistema()['ufs']],
        'observacoes' => ['rotulo' => 'Observações', 'max' => 5000],
        'ativo'       => ['rotulo' => 'Ativo', 'tipo' => 'bool'],
    ];
}

// Valida o formulário e confere o CPF ou CNPJ conforme o tipo de pessoa
function validarCliente(array $entrada): array
{
    if (isset($entrada['uf']) && !is_string($entrada['uf'])) {
        erro('Escolha uma UF válida.');
    }
    $entrada['uf'] = strtoupper(trim((string) ($entrada['uf'] ?? '')));
    $c = validarCampos($entrada, regrasCliente());
    $c['cpf_cnpj'] = soNumeros($c['cpf_cnpj']);

    if ($c['tipo_pessoa'] === 'PF' && !cpfValido($c['cpf_cnpj'])) {
        erro('CPF inválido.');
    }
    if ($c['tipo_pessoa'] === 'PJ' && !cnpjValido($c['cpf_cnpj'])) {
        erro('CNPJ inválido.');
    }
    if ($c['uf'] !== null) {
        $c['uf'] = strtoupper($c['uf']);
        if (!preg_match('/^[A-Z]{2}$/', $c['uf'])) {
            erro('A UF deve ter duas letras.');
        }
    }
    if (!array_key_exists('ativo', $entrada)) {
        $c['ativo'] = 1;
    }
    return $c;
}

$metodo = metodoHttp();

if ($metodo === 'GET') {
    exigirPermissao('clientes.ver');

    // Lista simples para preencher selects (ex.: novo processo)
    if (isset($_GET['opcoes'])) {
        $stmt = $pdo->query('SELECT id, nome, cpf_cnpj FROM clientes WHERE ativo = 1 ORDER BY nome LIMIT 1000');
        respostaJson(['sucesso' => true, 'clientes' => $stmt->fetchAll()]);
    }

    if (isset($_GET['id'])) {
        $id = idDaUrl();
        $cliente = buscarOuFalhar($pdo, 'clientes', $id, 'Cliente não encontrado.');

        $p = $pdo->prepare('SELECT id, numero_cnj, area, fase, situacao, data_distribuicao FROM processos WHERE cliente_id = :id ORDER BY data_distribuicao DESC');
        $p->execute(['id' => $id]);
        $cliente['processos'] = temPermissao('processos.ver') ? $p->fetchAll() : [];

        $i = $pdo->prepare('SELECT id, tipo, descricao, data_hora, usuario_nome FROM cliente_interacoes WHERE cliente_id = :id ORDER BY data_hora DESC, id DESC');
        $i->execute(['id' => $id]);
        $cliente['interacoes'] = $i->fetchAll();

        respostaJson(['sucesso' => true, 'cliente' => $cliente]);
    }

    // Lista com busca e paginação
    $where = [];
    $params = [];
    $q = trim((string) ($_GET['q'] ?? ''));
    if ($q !== '') {
        $where[] = '(c.nome LIKE :q1 OR c.cpf_cnpj LIKE :q2 OR c.email LIKE :q3)';
        $params['q1'] = termoLike($q);
        $params['q2'] = termoLike(soNumeros($q) !== '' ? soNumeros($q) : $q);
        $params['q3'] = termoLike($q);
    }
    if (isset($_GET['ativo']) && $_GET['ativo'] !== '') {
        $where[] = 'c.ativo = :ativo';
        $params['ativo'] = (int) $_GET['ativo'];
    }

    $r = listarPaginado($pdo,
        'c.*, (SELECT COUNT(*) FROM processos p WHERE p.cliente_id = c.id) AS total_processos',
        'clientes c',
        $where ? 'WHERE ' . implode(' AND ', $where) : '',
        $params,
        'c.nome ASC');

    respostaJson(['sucesso' => true, 'clientes' => $r['itens'], 'paginacao' => $r['paginacao']]);
}

if ($metodo === 'POST' && ($_GET['acao'] ?? '') === 'interacao') {
    // Registro de contato: só inclui, não existe edição
    exigirPermissao('clientes.interacoes');
    $clienteId = idDaUrl();
    $cliente = buscarOuFalhar($pdo, 'clientes', $clienteId, 'Cliente não encontrado.');

    $d = validarCampos(lerCorpoJson(), [
        'tipo'      => ['rotulo' => 'Tipo', 'tipo' => 'enum', 'opcoes' => listasSistema()['tiposInteracao'], 'obrigatorio' => true],
        'descricao' => ['rotulo' => 'Descrição', 'max' => 3000, 'obrigatorio' => true],
        'data'      => ['rotulo' => 'Data', 'tipo' => 'data'],
        'hora'      => ['rotulo' => 'Hora', 'tipo' => 'hora'],
    ]);
    $dataHora = ($d['data'] ?? date('Y-m-d')) . ' ' . ($d['hora'] ?? date('H:i')) . ':00';

    $id = emTransacao($pdo, function () use ($pdo, $usuario, $cliente, $d, $dataHora) {
        $stmt = $pdo->prepare('INSERT INTO cliente_interacoes (cliente_id, tipo, descricao, data_hora, usuario_id, usuario_nome)
            VALUES (:cliente, :tipo, :descricao, :data_hora, :uid, :unome)');
        $stmt->execute([
            'cliente' => $cliente['id'], 'tipo' => $d['tipo'], 'descricao' => $d['descricao'],
            'data_hora' => $dataHora, 'uid' => $usuario['id'], 'unome' => $usuario['nome'],
        ]);
        $novo = (int) $pdo->lastInsertId();
        registrarAuditoria('registrar', 'cliente_interacao', $novo, 'Contato registrado com o cliente ' . $cliente['nome'],
            null, ['cliente_id' => (int) $cliente['id'], 'tipo' => $d['tipo'], 'descricao' => $d['descricao']]);
        return $novo;
    });

    respostaJson(['sucesso' => true, 'mensagem' => 'Contato registrado.', 'id' => $id], 201);
}

if ($metodo === 'POST') {
    exigirPermissao('clientes.criar');
    $c = validarCliente(lerCorpoJson());

    $id = emTransacao($pdo, function () use ($pdo, $usuario, $c) {
        $stmt = $pdo->prepare('INSERT INTO clientes (tipo_pessoa, nome, cpf_cnpj, email, telefone, endereco, cidade, uf, observacoes, ativo, criado_por)
            VALUES (:tipo_pessoa, :nome, :cpf_cnpj, :email, :telefone, :endereco, :cidade, :uf, :observacoes, :ativo, :criado_por)');
        try {
            $stmt->execute($c + ['criado_por' => $usuario['id']]);
        } catch (PDOException $e) {
            tratarDuplicado($e, 'Já existe um cliente com este CPF/CNPJ.');
        }
        $novo = (int) $pdo->lastInsertId();
        registrarAuditoria('criar', 'cliente', $novo, 'Cliente cadastrado: ' . $c['nome'], null, $c);
        return $novo;
    });

    respostaJson(['sucesso' => true, 'mensagem' => 'Cliente cadastrado com sucesso.', 'id' => $id], 201);
}

if ($metodo === 'PUT') {
    exigirPermissao('clientes.editar');
    $id = idDaUrl();
    $antes = buscarOuFalhar($pdo, 'clientes', $id, 'Cliente não encontrado.');
    $c = validarCliente(lerCorpoJson());

    emTransacao($pdo, function () use ($pdo, $id, $c, $antes) {
        $stmt = $pdo->prepare('UPDATE clientes SET tipo_pessoa = :tipo_pessoa, nome = :nome, cpf_cnpj = :cpf_cnpj, email = :email,
            telefone = :telefone, endereco = :endereco, cidade = :cidade, uf = :uf, observacoes = :observacoes, ativo = :ativo
            WHERE id = :id');
        try {
            $stmt->execute($c + ['id' => $id]);
        } catch (PDOException $e) {
            tratarDuplicado($e, 'Já existe outro cliente com este CPF/CNPJ.');
        }
        [$a, $d] = diferencaAuditoria($antes, $c);
        registrarAuditoria('editar', 'cliente', $id, 'Cliente atualizado: ' . $c['nome'], $a, $d);
    });

    respostaJson(['sucesso' => true, 'mensagem' => 'Cliente atualizado com sucesso.']);
}

if ($metodo === 'DELETE') {
    exigirPermissao('clientes.excluir');
    $id = idDaUrl();
    $antes = buscarOuFalhar($pdo, 'clientes', $id, 'Cliente não encontrado.');

    $n = $pdo->prepare('SELECT COUNT(*) FROM processos WHERE cliente_id = :id');
    $n->execute(['id' => $id]);
    if ((int) $n->fetchColumn() > 0) {
        erro('Este cliente tem processos vinculados. Desative o cadastro em vez de excluir.', 409);
    }

    emTransacao($pdo, function () use ($pdo, $id, $antes) {
        $pdo->prepare('DELETE FROM clientes WHERE id = :id')->execute(['id' => $id]);
        registrarAuditoria('excluir', 'cliente', $id, 'Cliente excluído: ' . $antes['nome'], $antes, null);
    });

    respostaJson(['sucesso' => true, 'mensagem' => 'Cliente excluído.']);
}

erro('Método não permitido.', 405);
