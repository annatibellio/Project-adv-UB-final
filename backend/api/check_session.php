<?php
/**
 * GET check_session.php
 * Diz se há alguém logado e entrega ao front-end o que ele precisa para montar a tela:
 * token CSRF, permissões, listas de opções e preferências do escritório.
 */
require_once __DIR__ . '/../config/api.php';

// Confere a sessão antes de gerar o token (uma sessão expirada é reiniciada aqui)
$usuario = usuarioAtual();

$cfg = todasConfiguracoes();
$resposta = [
    'sucesso'    => true,
    'logado'     => false,
    'csrf'       => tokenCsrf(),
    'escritorio' => ['nome' => $cfg['escritorio_nome'] ?? 'Juris Gestor'],
    'listas'     => listasSistema(),
];

if ($usuario === null) {
    // Na tela de login: avisa se ainda não existe nenhum administrador
    $total = (int) getConexao()->query("SELECT COUNT(*) FROM usuarios WHERE perfil = 'master_admin'")->fetchColumn();
    $resposta['semAdministrador'] = ($total === 0);
    respostaJson($resposta);
}

$resposta['logado']     = true;
$resposta['usuario']    = $usuario;
$resposta['permissoes'] = permissoesDoPerfil($usuario['perfil']);
$resposta['preferencias'] = [
    'itensPorPagina'       => (int) configuracao('itens_por_pagina', 10),
    'prazoAlertaDias'      => (int) configuracao('prazo_alerta_dias', 5),
    'alertaPrazosAtivo'    => configuracao('alerta_prazos_ativo', '1') === '1',
    'alertaAudienciasAtivo' => configuracao('alerta_audiencias_ativo', '1') === '1',
    'alertaAudienciasDias' => (int) configuracao('alerta_audiencias_dias', 7),
    'tema'                 => configuracao('tema', 'claro'),
];
respostaJson($resposta);
