<?php
/**
 * Funções de apoio usadas pelos endpoints (respostas, validações, upload, CSV).
 * Este arquivo não envia cabeçalhos nem abre sessão, isso é feito em api.php.
 */

require_once __DIR__ . '/database.php';

const UPLOAD_MAX_BYTES = 10 * 1024 * 1024;

// Erro "esperado" (validação, permissão, não encontrado). O api.php transforma em resposta JSON.
class ErroApi extends Exception
{
    public int $status;

    public function __construct(string $mensagem, int $status = 400)
    {
        parent::__construct($mensagem);
        $this->status = $status;
    }
}

function erro(string $mensagem, int $status = 400)
{
    throw new ErroApi($mensagem, $status);
}

function respostaJson($dados, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

// Lê o corpo da requisição (o front-end manda JSON)
function lerCorpoJson(): array
{
    $dados = json_decode(file_get_contents('php://input'), true);
    return is_array($dados) ? $dados : [];
}

function metodoHttp(): string
{
    return $_SERVER['REQUEST_METHOD'] ?? 'GET';
}

function idDaUrl(string $nome = 'id'): int
{
    return (int) ($_GET[$nome] ?? 0);
}

// Listas fixas usadas em formulários, filtros e validações (o front recebe por check_session.php)
function listasSistema(): array
{
    return [
        'areas'            => ['Cível', 'Trabalhista', 'Criminal', 'Tributário', 'Família', 'Previdenciário', 'Empresarial', 'Consumidor', 'Administrativo'],
        'situacoes'        => ['Em andamento', 'Aguardando', 'Suspenso', 'Concluso', 'Arquivado'],
        'fases'            => ['Inicial', 'Conhecimento', 'Instrução', 'Sentença', 'Recursal', 'Execução', 'Encerrado'],
        'tiposMovimentacao' => ['Movimentação', 'Despacho', 'Decisão', 'Petição', 'Publicação', 'Observação', 'Atividade interna'],
        'tiposDocumento'   => ['Petição', 'Procuração', 'Contrato', 'Sentença', 'Decisão', 'Comprovante', 'Documento pessoal', 'Outros'],
        'tiposCompromisso' => ['Reunião', 'Compromisso', 'Outros'],
        'tiposAudiencia'   => ['Conciliação', 'Instrução', 'Instrução e julgamento', 'Una', 'Interrogatório', 'Outra'],
        'statusAudiencia'  => ['Agendada', 'Confirmada', 'Realizada', 'Cancelada'],
        'statusPrazo'      => ['pendente', 'cumprido', 'cancelado'],
        'tiposInteracao'   => ['Ligação', 'Reunião', 'E-mail', 'Mensagem', 'Outro'],
        'ufs'              => ['AC', 'AL', 'AP', 'AM', 'BA', 'CE', 'DF', 'ES', 'GO', 'MA', 'MT', 'MS', 'MG', 'PA', 'PB', 'PR', 'PE', 'PI', 'RJ', 'RN', 'RS', 'RO', 'RR', 'SC', 'SP', 'SE', 'TO'],
        'perfis'           => ['master_admin' => 'Master Admin', 'estagiario' => 'Estagiário'],
    ];
}

// ------------------------------------------------------------
// Configurações do escritório (tabela configuracoes)
// ------------------------------------------------------------
function todasConfiguracoes(bool $recarregar = false): array
{
    static $cache = null;
    if ($cache === null || $recarregar) {
        $cache = [];
        $linhas = getConexao()->query('SELECT chave, valor FROM configuracoes')->fetchAll();
        foreach ($linhas as $l) {
            $cache[$l['chave']] = $l['valor'];
        }
    }
    return $cache;
}

function configuracao(string $chave, $padrao = null)
{
    $todas = todasConfiguracoes();
    return array_key_exists($chave, $todas) && $todas[$chave] !== null && $todas[$chave] !== '' ? $todas[$chave] : $padrao;
}

// ------------------------------------------------------------
// Validação de entrada (sempre feita no backend)
// ------------------------------------------------------------

/** Mantém só os números de um texto (CPF, CNPJ, telefone). */
function soNumeros(string $valor): string
{
    return preg_replace('/\D+/', '', $valor);
}

function cpfValido(string $cpf): bool
{
    $cpf = soNumeros($cpf);
    if (strlen($cpf) !== 11 || preg_match('/^(\d)\1{10}$/', $cpf)) {
        return false;
    }
    for ($t = 9; $t < 11; $t++) {
        $soma = 0;
        for ($i = 0; $i < $t; $i++) {
            $soma += (int) $cpf[$i] * (($t + 1) - $i);
        }
        $digito = ((10 * $soma) % 11) % 10;
        if ((int) $cpf[$t] !== $digito) {
            return false;
        }
    }
    return true;
}

function cnpjValido(string $cnpj): bool
{
    $cnpj = soNumeros($cnpj);
    if (strlen($cnpj) !== 14 || preg_match('/^(\d)\1{13}$/', $cnpj)) {
        return false;
    }
    foreach ([12, 13] as $tamanho) {
        $soma = 0;
        $peso = $tamanho - 7;
        for ($i = 0; $i < $tamanho; $i++) {
            $soma += (int) $cnpj[$i] * $peso;
            $peso = ($peso === 2) ? 9 : $peso - 1;
        }
        $digito = ($soma % 11) < 2 ? 0 : 11 - ($soma % 11);
        if ((int) $cnpj[$tamanho] !== $digito) {
            return false;
        }
    }
    return true;
}

function dataValida($data): bool
{
    if (!is_string($data) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $data)) {
        return false;
    }
    [$a, $m, $d] = array_map('intval', explode('-', $data));
    return checkdate($m, $d, $a);
}

function horaValida($hora): bool
{
    return is_string($hora) && (bool) preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $hora);
}

function telefoneValido(string $telefone): bool
{
    $digitos = soNumeros($telefone);
    return (bool) preg_match('/^(?:\d{10,11}|55\d{10,11})$/', $digitos);
}

/**
 * Valida os campos de um formulário seguindo uma lista de regras.
 * Exemplo de regra: 'nome' => ['rotulo' => 'Nome', 'tipo' => 'texto', 'max' => 150, 'obrigatorio' => true]
 * Tipos: texto, email, telefone, url, data, hora, int, decimal, bool, enum (com 'opcoes').
 * Campos opcionais vazios voltam como null.
 */
function validarCampos(array $entrada, array $regras): array
{
    $saida = [];

    foreach ($regras as $campo => $r) {
        $rotulo = $r['rotulo'] ?? $campo;
        $tipo   = $r['tipo'] ?? 'texto';
        $valor  = $entrada[$campo] ?? null;

        if (is_string($valor)) {
            $valor = trim($valor);
        }

        if ($valor === null || $valor === '') {
            if (!empty($r['obrigatorio'])) {
                erro("Preencha o campo \"$rotulo\".");
            }
            $saida[$campo] = ($tipo === 'bool') ? 0 : null;
            continue;
        }

        switch ($tipo) {
            case 'texto':
                if (!is_string($valor) && !is_numeric($valor)) {
                    erro("O campo \"$rotulo\" está inválido.");
                }
                $valor = (string) $valor;
                if (mb_strlen($valor) > ($r['max'] ?? 255)) {
                    erro("O campo \"$rotulo\" aceita no máximo " . ($r['max'] ?? 255) . ' caracteres.');
                }
                break;

            case 'email':
                if (!is_string($valor) || !filter_var($valor, FILTER_VALIDATE_EMAIL) || mb_strlen($valor) > 150) {
                    erro("Digite um e-mail válido em \"$rotulo\".");
                }
                $valor = mb_strtolower($valor);
                break;

            case 'telefone':
                if (!is_string($valor) || mb_strlen($valor) > 22 || !telefoneValido($valor)) {
                    erro("Digite um telefone com DDD válido em \"$rotulo\".");
                }
                break;

            case 'url':
                if (!is_string($valor) || mb_strlen($valor) > ($r['max'] ?? 255) || !filter_var($valor, FILTER_VALIDATE_URL)) {
                    erro("Digite um endereço de site válido em \"$rotulo\".");
                }
                break;

            case 'data':
                if (!dataValida($valor)) {
                    erro("A data do campo \"$rotulo\" está inválida.");
                }
                break;

            case 'hora':
                if (!horaValida($valor)) {
                    erro("A hora do campo \"$rotulo\" está inválida.");
                }
                break;

            case 'int':
                $n = filter_var($valor, FILTER_VALIDATE_INT);
                if ($n === false || $n < ($r['min'] ?? 0)) {
                    erro("O campo \"$rotulo\" está inválido.");
                }
                if (isset($r['max']) && $n > $r['max']) {
                    erro("O campo \"$rotulo\" deve ser no máximo {$r['max']}.");
                }
                $valor = $n;
                break;

            case 'decimal':
                $n = filter_var($valor, FILTER_VALIDATE_FLOAT);
                if ($n === false || $n < 0 || $n > 999999999999) {
                    erro("O valor do campo \"$rotulo\" está inválido.");
                }
                $valor = round($n, 2);
                break;

            case 'bool':
                $valor = in_array($valor, [true, 1, '1', 'true', 'on'], true) ? 1 : 0;
                break;

            case 'enum':
                if (!in_array($valor, $r['opcoes'], true)) {
                    erro("Escolha uma opção válida em \"$rotulo\".");
                }
                break;

            default:
                erro('Regra de validação desconhecida.', 500);
        }

        $saida[$campo] = $valor;
    }

    return $saida;
}

// ------------------------------------------------------------
// Paginação e respostas de lista
// ------------------------------------------------------------

/** Devolve [página, itens por página, deslocamento]. Sem por_pagina na URL usa a configuração do escritório. */
function parametrosPagina(): array
{
    $porPagina = (int) ($_GET['por_pagina'] ?? 0);
    if ($porPagina <= 0) {
        $porPagina = (int) configuracao('itens_por_pagina', 10);
    }
    $porPagina = min(max($porPagina, 5), 200);
    $pagina = max(1, (int) ($_GET['pagina'] ?? 1));
    return [$pagina, $porPagina, ($pagina - 1) * $porPagina];
}

function paginacaoResposta(int $total, int $pagina, int $porPagina): array
{
    return [
        'total'      => $total,
        'pagina'     => $pagina,
        'porPagina'  => $porPagina,
        'totalPaginas' => max(1, (int) ceil($total / $porPagina)),
    ];
}

// Escapa os coringas do LIKE para a busca não virar curinga sem querer
function termoLike(string $termo): string
{
    return '%' . addcslashes($termo, '%_\\') . '%';
}

// ------------------------------------------------------------
// Exportação CSV (abre direto no Excel em português)
// ------------------------------------------------------------
function enviarCsv(string $nomeArquivo, array $cabecalho, array $linhas): void
{
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9_.-]/', '_', $nomeArquivo) . '"');

    $saida = fopen('php://output', 'w');
    fwrite($saida, "\xEF\xBB\xBF");
    fputcsv($saida, $cabecalho, ';');
    foreach ($linhas as $linha) {
        $limpa = [];
        foreach ($linha as $celula) {
            $celula = (string) ($celula ?? '');
            // evita que o Excel execute fórmulas escritas pelo usuário
            if ($celula !== '' && strpos("=+-@\t\r", $celula[0]) !== false) {
                $celula = "'" . $celula;
            }
            $limpa[] = $celula;
        }
        fputcsv($saida, $limpa, ';');
    }
    fclose($saida);
    exit;
}

// ------------------------------------------------------------
// Upload de arquivos
// ------------------------------------------------------------

// Extensões aceitas e como reconhecer o conteúdo real do arquivo (não só o nome)
function tiposDeArquivoPermitidos(): array
{
    return [
        'pdf'  => 'pdf',  'png' => 'png', 'jpg' => 'jpeg', 'jpeg' => 'jpeg',
        'doc'  => 'ole',  'xls' => 'ole', 'ppt' => 'ole',
        'docx' => 'zip',  'xlsx' => 'zip', 'pptx' => 'zip', 'odt' => 'zip',
        'rtf'  => 'rtf',  'txt' => 'txt',
    ];
}

function conteudoCombinaComTipo(string $arquivoTemp, string $tipo): bool
{
    $inicio = (string) file_get_contents($arquivoTemp, false, null, 0, 8);
    switch ($tipo) {
        case 'pdf':  return strncmp($inicio, '%PDF', 4) === 0;
        case 'png':  return strncmp($inicio, "\x89PNG", 4) === 0;
        case 'jpeg': return strncmp($inicio, "\xFF\xD8\xFF", 3) === 0;
        case 'ole':  return strncmp($inicio, "\xD0\xCF\x11\xE0", 4) === 0;
        case 'zip':  return strncmp($inicio, 'PK', 2) === 0;
        case 'rtf':  return strncmp($inicio, '{\\rtf', 5) === 0;
        case 'txt':  return strpos((string) file_get_contents($arquivoTemp, false, null, 0, 4096), "\0") === false;
    }
    return false;
}

/**
 * Valida e guarda o arquivo enviado em $_FILES[$campo].
 * Devolve [nomeOriginal, caminhoRelativo, tamanho, hash].
 */
function salvarUpload(string $campo, string $subpasta): array
{
    if (empty($_FILES[$campo]) || !is_array($_FILES[$campo]) || is_array($_FILES[$campo]['name'])) {
        erro('Escolha um arquivo antes de salvar.');
    }

    $arq = $_FILES[$campo];
    if ($arq['error'] === UPLOAD_ERR_INI_SIZE || $arq['error'] === UPLOAD_ERR_FORM_SIZE) {
        erro('O arquivo é maior que 10 MB.', 413);
    }
    if ($arq['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($arq['tmp_name'])) {
        erro('Não foi possível receber o arquivo. Tente de novo.');
    }
    if ($arq['size'] > UPLOAD_MAX_BYTES) {
        erro('O arquivo é maior que 10 MB.', 413);
    }

    $nomeOriginal = mb_substr(basename($arq['name']), 0, 200);
    $extensao = strtolower(pathinfo($nomeOriginal, PATHINFO_EXTENSION));
    $permitidos = tiposDeArquivoPermitidos();
    if (!isset($permitidos[$extensao])) {
        erro('Tipo de arquivo não permitido. Aceitos: ' . implode(', ', array_keys($permitidos)) . '.');
    }
    if (!conteudoCombinaComTipo($arq['tmp_name'], $permitidos[$extensao])) {
        erro('O conteúdo do arquivo não corresponde à extensão ".' . $extensao . '".');
    }

    $pasta = __DIR__ . '/../uploads/' . $subpasta;
    if (!is_dir($pasta) && !mkdir($pasta, 0755, true)) {
        erro('Não foi possível criar a pasta de uploads.', 500);
    }

    // O nome guardado no disco é aleatório, o nome original fica só no banco
    $nomeArmazenado = bin2hex(random_bytes(16)) . '.' . $extensao;
    if (!move_uploaded_file($arq['tmp_name'], $pasta . '/' . $nomeArmazenado)) {
        erro('Falha ao salvar o arquivo no servidor.', 500);
    }

    $caminho = 'uploads/' . $subpasta . '/' . $nomeArmazenado;
    return [$nomeOriginal, $caminho, (int) $arq['size'], hash_file('sha256', $pasta . '/' . $nomeArmazenado)];
}

// Resolve o caminho de um upload garantindo que está dentro de backend/uploads
function caminhoSeguroUpload(?string $relativo): ?string
{
    if (empty($relativo)) {
        return null;
    }
    $base = realpath(__DIR__ . '/../uploads');
    $caminho = realpath(__DIR__ . '/../' . $relativo);
    if ($base === false || $caminho === false || strpos($caminho, $base . DIRECTORY_SEPARATOR) !== 0 || !is_file($caminho)) {
        return null;
    }
    return $caminho;
}

function enviarDownload(string $caminhoRelativo, string $nomeExibicao): void
{
    $caminho = caminhoSeguroUpload($caminhoRelativo);
    if ($caminho === null) {
        erro('O arquivo não foi encontrado no servidor.', 404);
    }

    $nomeSeguro = str_replace(['"', "\r", "\n", '\\', '/'], '_', $nomeExibicao);
    header('Content-Type: application/octet-stream');
    header('Content-Disposition: attachment; filename="' . $nomeSeguro . '"; filename*=UTF-8\'\'' . rawurlencode($nomeExibicao));
    header('Content-Length: ' . filesize($caminho));
    readfile($caminho);
    exit;
}

function apagarArquivoUpload(?string $relativo): void
{
    $caminho = caminhoSeguroUpload($relativo);
    if ($caminho !== null) {
        unlink($caminho);
    }
}

// ------------------------------------------------------------
// Consulta paginada genérica
// ------------------------------------------------------------

/**
 * Roda um SELECT com contagem total e LIMIT/OFFSET.
 * $from, $where e $ordem vêm sempre do código (nunca da URL); os valores vão em $params.
 * Obs.: com prepared statements reais cada nome de parâmetro só pode aparecer uma vez na consulta.
 */
function listarPaginado(PDO $pdo, string $colunas, string $from, string $where, array $params, string $ordem): array
{
    [$pagina, $porPagina, $offset] = parametrosPagina();

    $conta = $pdo->prepare("SELECT COUNT(*) FROM $from $where");
    $conta->execute($params);
    $total = (int) $conta->fetchColumn();

    $stmt = $pdo->prepare("SELECT $colunas FROM $from $where ORDER BY $ordem LIMIT :lim_pg OFFSET :off_pg");
    foreach ($params as $nome => $valor) {
        $stmt->bindValue(':' . $nome, $valor, is_int($valor) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $stmt->bindValue(':lim_pg', $porPagina, PDO::PARAM_INT);
    $stmt->bindValue(':off_pg', $offset, PDO::PARAM_INT);
    $stmt->execute();

    return ['itens' => $stmt->fetchAll(), 'paginacao' => paginacaoResposta($total, $pagina, $porPagina)];
}

// Pega um registro pelo id ou responde 404
function buscarOuFalhar(PDO $pdo, string $tabela, int $id, string $mensagem = 'Registro não encontrado.'): array
{
    $stmt = $pdo->prepare("SELECT * FROM $tabela WHERE id = :id");
    $stmt->execute(['id' => $id]);
    $linha = $stmt->fetch();
    if (!$linha) {
        erro($mensagem, 404);
    }
    return $linha;
}

// Confirma que o registro existe (para chaves estrangeiras vindas do formulário)
function existeRegistro(PDO $pdo, string $tabela, int $id, string $condicaoExtra = ''): bool
{
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM $tabela WHERE id = :id $condicaoExtra");
    $stmt->execute(['id' => $id]);
    return (int) $stmt->fetchColumn() > 0;
}

// Erro de chave duplicada (código 23000 do MySQL) vira mensagem amigável
function tratarDuplicado(PDOException $e, string $mensagem): void
{
    if ($e->getCode() === '23000' && strpos($e->getMessage(), '1062') !== false) {
        erro($mensagem, 409);
    }
    throw $e;
}
