<?php
/**
 * Recuperação de senha ("Esqueci minha senha"). Endpoint público, sempre POST com CSRF.
 *
 * POST recuperar_senha.php { acao: "solicitar", email }
 *      Gera um código de 6 dígitos e envia para o e-mail. A resposta é sempre a mesma,
 *      exista ou não o e-mail, para ninguém descobrir quem é usuário do sistema.
 * POST recuperar_senha.php { acao: "verificar", email, codigo }
 *      Confere o código. Se estiver certo, libera a troca de senha nesta sessão por 10 minutos.
 * POST recuperar_senha.php { acao: "redefinir", nova_senha, confirmacao }
 *      Grava a nova senha, desbloqueia a conta e encerra todas as sessões abertas do usuário.
 *
 * Limites: o código vale 15 minutos e aceita 5 tentativas; cada usuário pode pedir
 * no máximo 1 código por minuto e 5 por hora.
 */
require_once __DIR__ . '/../config/api.php';
require_once __DIR__ . '/../config/email.php';

const RECUPERACAO_VALIDADE_MIN   = 15;
const RECUPERACAO_MAX_TENTATIVAS = 5;
const RECUPERACAO_MAX_POR_HORA   = 5;
const RECUPERACAO_MAX_POR_IP     = 20;
const RECUPERACAO_LIBERADA_SEG   = 600;

if (metodoHttp() !== 'POST') {
    erro('Método não permitido.', 405);
}
exigirCsrf();

$dados = lerCorpoJson();
$acao  = (string) ($dados['acao'] ?? '');
$pdo   = getConexao();
$visitante = ['id' => null, 'nome' => '(não autenticado)', 'perfil' => null];

function emailDaRequisicao(array $dados): string
{
    $email = mb_strtolower(trim((string) ($dados['email'] ?? '')));
    if ($email === '' || mb_strlen($email) > 150 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        erro('Digite um e-mail válido.');
    }
    return $email;
}

function emailDoCodigo(string $nome, string $codigo): array
{
    $escritorio = (string) configuracao('escritorio_nome', 'Juris Gestor');
    $primeiro   = explode(' ', trim($nome))[0] ?: 'Olá';
    $e = fn ($t) => htmlspecialchars($t, ENT_QUOTES, 'UTF-8');
    $digitos = implode('', array_map(fn ($d) =>
        '<td style="width:44px;height:56px;background:#f1f5f9;border:1px solid #cbd5e1;border-radius:10px;'
        . 'font:700 28px Segoe UI,Arial,sans-serif;color:#0f172a;text-align:center;">' . $d . '</td><td style="width:6px"></td>', str_split($codigo)));

    $html = '<!doctype html><html lang="pt-BR"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"></head><body style="margin:0;background:#f1f5f9;font-family:Segoe UI,Arial,sans-serif;color:#0f172a;">'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="padding:32px 12px;"><tr><td align="center">'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:480px;background:#ffffff;border-radius:14px;overflow:hidden;border:1px solid #e2e8f0;">'
        . '<tr><td style="background:#0f172a;padding:22px 28px;color:#ffffff;font:700 20px Georgia,serif;">' . $e($escritorio)
        . '<div style="font:400 13px Segoe UI,Arial,sans-serif;color:#94a3b8;margin-top:4px;">Recuperação de senha</div></td></tr>'
        . '<tr><td style="padding:28px;">'
        . '<p style="margin:0 0 12px;font-size:16px;">Oi, ' . $e($primeiro) . '!</p>'
        . '<p style="margin:0 0 20px;font-size:15px;line-height:1.5;color:#475569;">Recebemos um pedido para criar uma nova senha. Digite este código na tela do sistema:</p>'
        . '<table role="presentation" cellpadding="0" cellspacing="0" style="margin:0 auto 20px;"><tr>' . $digitos . '</tr></table>'
        . '<p style="margin:0 0 20px;text-align:center;font-size:13px;color:#15803d;font-weight:600;">Válido por ' . RECUPERACAO_VALIDADE_MIN . ' minutos</p>'
        . '<p style="margin:0;padding:14px 16px;background:#fef3c7;border-radius:10px;font-size:13px;line-height:1.5;color:#92400e;">'
        . 'Não pediu isso? Pode ignorar este e-mail: sua senha continua a mesma. Nunca compartilhe este código com ninguém.</p>'
        . '</td></tr></table>'
        . '<p style="font-size:12px;color:#64748b;margin:16px 0 0;">Mensagem automática do ' . $e($escritorio) . '. Não responda este e-mail.</p>'
        . '</td></tr></table></body></html>';

    $texto = "Oi, $primeiro!\n\nSeu código para criar uma nova senha no $escritorio é: $codigo\n\n"
        . 'Ele vale por ' . RECUPERACAO_VALIDADE_MIN . " minutos.\n\n"
        . "Não pediu isso? Ignore este e-mail: sua senha continua a mesma.\n";

    return [$html, $texto];
}

switch ($acao) {
    // ------------------------------------------------------------
    // 1) Pedir o código
    // ------------------------------------------------------------
    case 'solicitar':
        $email = emailDaRequisicao($dados);
        unset($_SESSION['recuperacao']);
        $respostaPadrao = [
            'sucesso'  => true,
            'mensagem' => 'Se este e-mail estiver cadastrado, enviamos um código de 6 dígitos para ele.',
            'validadeMinutos' => RECUPERACAO_VALIDADE_MIN,
        ];

        $ip = $_SERVER['REMOTE_ADDR'] ?? null;
        $porIp = $pdo->prepare('SELECT COUNT(*) FROM recuperacao_senha WHERE ip = :ip AND criado_em > DATE_SUB(NOW(), INTERVAL 1 HOUR)');
        $porIp->execute(['ip' => $ip]);
        if ((int) $porIp->fetchColumn() >= RECUPERACAO_MAX_POR_IP) {
            erro('Muitos pedidos de recuperação a partir desta rede. Tente de novo mais tarde.', 429);
        }

        $stmt = $pdo->prepare('SELECT id, nome, email, perfil, ativo FROM usuarios WHERE email = :email LIMIT 1');
        $stmt->execute(['email' => $email]);
        $usuario = $stmt->fetch();

        if (!$usuario || !$usuario['ativo']) {
            registrarAuditoria('recuperacao_senha', 'usuario', $usuario ? (int) $usuario['id'] : null,
                'Pedido de recuperação de senha para e-mail ' . ($usuario ? 'de usuário desativado' : 'não cadastrado') . ': ' . $email,
                null, null, $visitante);
            respostaJson($respostaPadrao);
        }

        // Limite por usuário: quem pediu há menos de 1 minuto (ou já pediu 5 na última hora)
        // recebe a mesma resposta, mas nenhum e-mail novo é enviado
        $lim = $pdo->prepare('SELECT COUNT(*) AS na_hora, COALESCE(SUM(criado_em > DATE_SUB(NOW(), INTERVAL 1 MINUTE)), 0) AS no_minuto
            FROM recuperacao_senha WHERE usuario_id = :id AND criado_em > DATE_SUB(NOW(), INTERVAL 1 HOUR)');
        $lim->execute(['id' => $usuario['id']]);
        $l = $lim->fetch();
        if ((int) $l['no_minuto'] > 0 || (int) $l['na_hora'] >= RECUPERACAO_MAX_POR_HORA) {
            respostaJson($respostaPadrao);
        }

        $codigo = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $registroId = emTransacao($pdo, function () use ($pdo, $usuario, $codigo, $ip, $visitante) {
            // Só o código mais novo vale
            $pdo->prepare('UPDATE recuperacao_senha SET usado_em = NOW() WHERE usuario_id = :id AND usado_em IS NULL')
                ->execute(['id' => $usuario['id']]);
            $ins = $pdo->prepare('INSERT INTO recuperacao_senha (usuario_id, codigo_hash, expira_em, ip)
                VALUES (:id, :h, DATE_ADD(NOW(), INTERVAL ' . RECUPERACAO_VALIDADE_MIN . ' MINUTE), :ip)');
            $ins->execute(['id' => $usuario['id'], 'h' => password_hash($codigo, PASSWORD_DEFAULT), 'ip' => $ip]);
            registrarAuditoria('recuperacao_senha', 'usuario', (int) $usuario['id'],
                'Código de recuperação de senha enviado para ' . $usuario['email'], null, null, $visitante);
            return (int) $pdo->lastInsertId();
        });

        try {
            [$html, $texto] = emailDoCodigo($usuario['nome'], $codigo);
            enviarEmail($usuario['email'], 'Seu código de recuperação: ' . $codigo, $html, $texto);
        } catch (Throwable $e) {
            error_log('Recuperação de senha: falha ao enviar e-mail. ' . $e->getMessage());
            $pdo->prepare('UPDATE recuperacao_senha SET usado_em = NOW() WHERE id = :id')->execute(['id' => $registroId]);
            erro('Não conseguimos enviar o e-mail agora. Tente de novo em alguns minutos ou fale com o administrador.', 503);
        }

        respostaJson($respostaPadrao);

    // ------------------------------------------------------------
    // 2) Conferir o código
    // ------------------------------------------------------------
    case 'verificar':
        $email  = emailDaRequisicao($dados);
        $codigo = preg_replace('/\D/', '', (string) ($dados['codigo'] ?? ''));
        if (strlen($codigo) !== 6) {
            erro('Digite os 6 números do código.');
        }

        $resultado = emTransacao($pdo, function () use ($pdo, $email, $codigo, $visitante) {
            $stmt = $pdo->prepare('SELECT r.id, r.codigo_hash, r.tentativas, u.id AS usuario_id
                FROM recuperacao_senha r JOIN usuarios u ON u.id = r.usuario_id
                WHERE u.email = :email AND u.ativo = 1 AND r.usado_em IS NULL AND r.expira_em > NOW()
                ORDER BY r.id DESC LIMIT 1 FOR UPDATE');
            $stmt->execute(['email' => $email]);
            $registro = $stmt->fetch();

            if (!$registro) {
                // Mesmo custo de tempo de um código conferido de verdade
                password_verify($codigo, password_hash(bin2hex(random_bytes(8)), PASSWORD_DEFAULT));
                return ['erro' => 'Este código expirou ou não é mais válido. Peça um novo código.', 'status' => 410];
            }

            if (!password_verify($codigo, $registro['codigo_hash'])) {
                $tentativas = (int) $registro['tentativas'] + 1;
                if ($tentativas >= RECUPERACAO_MAX_TENTATIVAS) {
                    $pdo->prepare('UPDATE recuperacao_senha SET tentativas = :t, usado_em = NOW() WHERE id = :id')
                        ->execute(['t' => $tentativas, 'id' => $registro['id']]);
                    registrarAuditoria('login_bloqueio', 'usuario', (int) $registro['usuario_id'],
                        'Código de recuperação cancelado após ' . RECUPERACAO_MAX_TENTATIVAS . ' tentativas erradas', null, null, $visitante);
                    return ['erro' => 'Você errou o código muitas vezes e ele foi cancelado. Peça um novo código.', 'status' => 410];
                }

                $pdo->prepare('UPDATE recuperacao_senha SET tentativas = :t WHERE id = :id')
                    ->execute(['t' => $tentativas, 'id' => $registro['id']]);
                $restam = RECUPERACAO_MAX_TENTATIVAS - $tentativas;
                return ['erro' => "Código incorreto. Você ainda tem $restam tentativa" . ($restam > 1 ? 's' : '') . '.'];
            }

            return ['registro' => $registro];
        });

        if (isset($resultado['erro'])) {
            erro($resultado['erro'], $resultado['status'] ?? 400);
        }
        $registro = $resultado['registro'];

        session_regenerate_id(true);
        $_SESSION['recuperacao'] = [
            'registro' => (int) $registro['id'],
            'usuario'  => (int) $registro['usuario_id'],
            'ate'      => time() + RECUPERACAO_LIBERADA_SEG,
        ];
        respostaJson(['sucesso' => true, 'csrf' => tokenCsrf()]);

    // ------------------------------------------------------------
    // 3) Gravar a nova senha
    // ------------------------------------------------------------
    case 'redefinir':
        $liberacao = $_SESSION['recuperacao'] ?? null;
        if (!is_array($liberacao) || ($liberacao['ate'] ?? 0) < time()) {
            unset($_SESSION['recuperacao']);
            erro('O tempo para criar a nova senha acabou. Comece de novo pedindo outro código.', 401);
        }

        $nova  = (string) ($dados['nova_senha'] ?? '');
        $conf  = (string) ($dados['confirmacao'] ?? '');
        if ($nova === '' || $conf === '') {
            erro('Preencha a nova senha e a confirmação.');
        }
        if (!hash_equals($nova, $conf)) {
            erro('As duas senhas não são iguais.');
        }
        validarSenhaNova($nova);

        $stmt = $pdo->prepare('SELECT u.id, u.nome, u.perfil FROM recuperacao_senha r JOIN usuarios u ON u.id = r.usuario_id
            WHERE r.id = :r AND r.usuario_id = :u AND r.usado_em IS NULL AND u.ativo = 1');
        $stmt->execute(['r' => $liberacao['registro'], 'u' => $liberacao['usuario']]);
        $usuario = $stmt->fetch();
        if (!$usuario) {
            unset($_SESSION['recuperacao']);
            erro('Este pedido de recuperação não é mais válido. Peça um novo código.', 410);
        }

        emTransacao($pdo, function () use ($pdo, $usuario, $nova) {
            $pdo->prepare('UPDATE usuarios SET senha_hash = :h, tentativas_falhas = 0, bloqueado_ate = NULL WHERE id = :id')
                ->execute(['h' => password_hash($nova, PASSWORD_DEFAULT), 'id' => $usuario['id']]);
            $pdo->prepare('UPDATE recuperacao_senha SET usado_em = NOW() WHERE usuario_id = :id AND usado_em IS NULL')
                ->execute(['id' => $usuario['id']]);
            // Quem estiver logado com a senha antiga em outro lugar é desconectado
            $pdo->prepare('UPDATE sessoes_usuario SET revogada = 1 WHERE usuario_id = :id')
                ->execute(['id' => $usuario['id']]);
            registrarAuditoria('senha_redefinida', 'usuario', (int) $usuario['id'],
                'Senha redefinida pelo "Esqueci minha senha" (código enviado por e-mail)', null, null, [
                    'id' => (int) $usuario['id'], 'nome' => $usuario['nome'], 'perfil' => $usuario['perfil'],
                ]);
        });

        unset($_SESSION['recuperacao']);
        respostaJson(['sucesso' => true, 'nome' => explode(' ', trim($usuario['nome']))[0]]);

    default:
        erro('Ação inválida.');
}
