<?php
/**
 * API de Configurações do sistema (só master).
 *
 * GET configuracoes.php   devolve todas as configurações
 * PUT configuracoes.php   { chave: valor, ... } salva só as chaves enviadas
 *
 * Estas configurações são usadas de verdade: paginação, alertas, tempo de sessão,
 * bloqueio de login, tamanho mínimo de senha e dados do escritório.
 */
require_once __DIR__ . '/../config/api.php';

$usuario = exigirLogin();
exigirPermissao('configuracoes.gerenciar');
$pdo = getConexao();
$metodo = metodoHttp();

// Aqui ficam as configurações gerais do escritório e as regras de cada uma
function regrasConfiguracoes(): array
{
    return [
        'escritorio_nome'     => ['rotulo' => 'Nome do escritório', 'max' => 150, 'obrigatorio' => true],
        'escritorio_cnpj'     => ['rotulo' => 'CNPJ', 'max' => 18],
        'escritorio_oab'      => ['rotulo' => 'Registro na OAB', 'max' => 60],
        'escritorio_endereco' => ['rotulo' => 'Endereço', 'max' => 200],
        'escritorio_telefone' => ['rotulo' => 'Telefone', 'tipo' => 'telefone'],
        'escritorio_email'    => ['rotulo' => 'E-mail', 'tipo' => 'email'],
        'escritorio_site'     => ['rotulo' => 'Site', 'tipo' => 'url', 'max' => 150],
        'itens_por_pagina'    => ['rotulo' => 'Itens por página', 'tipo' => 'int', 'min' => 5, 'max' => 100],
        'prazo_alerta_dias'   => ['rotulo' => 'Dias de alerta de prazos', 'tipo' => 'int', 'min' => 1, 'max' => 60],
        'alerta_prazos_ativo' => ['rotulo' => 'Alerta de prazos', 'tipo' => 'bool'],
        'alerta_audiencias_ativo' => ['rotulo' => 'Alerta de audiências', 'tipo' => 'bool'],
        'alerta_audiencias_dias'  => ['rotulo' => 'Dias de alerta de audiências', 'tipo' => 'int', 'min' => 1, 'max' => 60],
        'tema' => ['rotulo' => 'Tema do sistema', 'tipo' => 'enum', 'opcoes' => ['claro', 'escuro']],
        'sessao_timeout_min'  => ['rotulo' => 'Tempo de inatividade da sessão', 'tipo' => 'int', 'min' => 5, 'max' => 1440],
        'login_max_tentativas' => ['rotulo' => 'Tentativas de login', 'tipo' => 'int', 'min' => 3, 'max' => 20],
        'login_bloqueio_min'  => ['rotulo' => 'Minutos de bloqueio', 'tipo' => 'int', 'min' => 1, 'max' => 1440],
        'senha_min_tamanho'   => ['rotulo' => 'Tamanho mínimo da senha', 'tipo' => 'int', 'min' => 6, 'max' => 64],
    ];
}

if ($metodo === 'GET') {
    $valores = [];
    $atuais = todasConfiguracoes(true);
    foreach (array_keys(regrasConfiguracoes()) as $chave) {
        $valores[$chave] = $atuais[$chave] ?? '';
    }
    respostaJson(['sucesso' => true, 'configuracoes' => $valores]);
}

if ($metodo === 'PUT') {
    $entrada = lerCorpoJson();
    $regras = regrasConfiguracoes();

    // Só aceita chaves conhecidas; qualquer outra é recusada
    $enviadas = [];
    foreach ($entrada as $chave => $valor) {
        if (!isset($regras[$chave])) {
            erro('Configuração desconhecida: ' . (is_string($chave) ? mb_substr($chave, 0, 40) : ''));
        }
        $enviadas[$chave] = $regras[$chave];
    }
    if (!$enviadas) {
        erro('Nenhuma configuração enviada.');
    }

    $validos = validarCampos($entrada, $enviadas);
    if (array_key_exists('escritorio_cnpj', $validos) && $validos['escritorio_cnpj'] !== null) {
        $cnpj = soNumeros($validos['escritorio_cnpj']);
        if (!cnpjValido($cnpj)) {
            erro('Informe um CNPJ válido, com 14 dígitos.');
        }
        $validos['escritorio_cnpj'] = $cnpj;
    }
    $antes = todasConfiguracoes(true);

    $novos = [];
    foreach ($validos as $chave => $valor) {
        $novos[$chave] = $valor === null ? '' : (string) $valor;
    }

    emTransacao($pdo, function () use ($pdo, $usuario, $novos, $antes) {
        $stmt = $pdo->prepare('INSERT INTO configuracoes (chave, valor, atualizado_por) VALUES (:c, :v, :u)
            ON DUPLICATE KEY UPDATE valor = VALUES(valor), atualizado_por = VALUES(atualizado_por)');
        foreach ($novos as $chave => $valor) {
            $stmt->execute(['c' => $chave, 'v' => $valor, 'u' => $usuario['id']]);
        }
        [$a, $d] = diferencaAuditoria($antes, $novos);
        if ($d) {
            registrarAuditoria('editar', 'configuracoes', null, 'Configurações alteradas: ' . implode(', ', array_keys($d)), $a, $d);
        }
    });

    todasConfiguracoes(true);
    respostaJson(['sucesso' => true, 'mensagem' => 'Configurações salvas.']);
}

erro('Método não permitido.', 405);
