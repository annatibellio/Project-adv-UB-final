// Testes estáticos do projeto (rodam com: npm test). Não precisam de PHP nem de banco.
// Eles conferem regras que não podem ser quebradas por engano: segurança, auditoria e dados fictícios.
const test = require("node:test");
const assert = require("node:assert");
const fs = require("node:fs");
const path = require("node:path");

const raiz = path.join(__dirname, "..");
const ler = (p) => fs.readFileSync(path.join(raiz, p), "utf8");
const listar = (dir, ext) =>
  fs.readdirSync(path.join(raiz, dir)).filter((f) => f.endsWith(ext)).map((f) => path.join(dir, f));

const apis = listar("backend/api", ".php");
const paginas = fs.readdirSync(path.join(raiz, "pages")).filter((d) => fs.existsSync(path.join(raiz, "pages", d, "index.html")));

test("todas as páginas têm CSP, usam o CSS global e não têm script inline", () => {
  assert.ok(paginas.length >= 12);
  for (const p of paginas) {
    const html = ler(`pages/${p}/index.html`);
    assert.match(html, /Content-Security-Policy/, `${p} sem CSP`);
    assert.match(html, /assets\/global\.css/, `${p} sem global.css`);
    assert.doesNotMatch(html.replace(/<!--[\s\S]*?-->/g, ""), /<script(?![^>]*\bsrc=)[^>]*>/, `${p} tem script inline`);
    assert.doesNotMatch(html, /\son(click|load|submit|change)=/i, `${p} tem evento inline`);
  }
});

test("scripts e estilos referenciados nas páginas existem", () => {
  for (const p of paginas) {
    const html = ler(`pages/${p}/index.html`);
    for (const m of html.matchAll(/(?:src|href)="(\.\.?\/[^"#?]+\.(?:js|css|png))"/g)) {
      assert.ok(fs.existsSync(path.join(raiz, "pages", p, m[1])), `${p}: arquivo ${m[1]} não existe`);
    }
  }
});

test("todo endpoint protegido exige login (exceto os públicos)", () => {
  const publicos = ["login.php", "logout.php", "check_session.php", "setup.php", "recuperar_senha.php"];
  for (const f of apis) {
    if (publicos.includes(path.basename(f))) continue;
    assert.match(ler(f), /exigirLogin\(\)/, `${f} sem exigirLogin`);
  }
});

test("endpoints que alteram dados passam por permissão e auditoria", () => {
  const escrita = ["clientes", "processos", "movimentacoes", "prazos", "audiencias", "agenda", "documentos", "usuarios", "permissoes", "configuracoes", "sessoes"];
  for (const nome of escrita) {
    const php = ler(`backend/api/${nome}.php`);
    assert.match(php, /exigirPermissao\(/, `${nome} sem exigirPermissao`);
    assert.match(php, /registrarAuditoria\(/, `${nome} sem auditoria`);
    assert.match(php, /emTransacao\(/, `${nome} sem transação`);
  }
});

test("a auditoria só tem leitura e o banco bloqueia alterações nela", () => {
  const php = ler("backend/api/auditoria.php");
  assert.doesNotMatch(php, /UPDATE\s+auditoria|DELETE\s+FROM\s+auditoria/i);
  const sql = ler("database/schema.sql");
  assert.match(sql, /BEFORE UPDATE ON `auditoria`/);
  assert.match(sql, /BEFORE DELETE ON `auditoria`/);
  assert.match(sql, /BEFORE UPDATE ON `movimentacoes`/);
});

test("movimentações não têm rota de edição", () => {
  const php = ler("backend/api/movimentacoes.php");
  assert.doesNotMatch(php, /UPDATE\s+movimentacoes/i);
});

test("o usuário da auditoria nunca vem do front-end", () => {
  for (const f of apis) {
    const php = ler(f);
    assert.doesNotMatch(php, /usuario_id'\]?\s*\)?\s*\?\?\s*\$_(GET|POST)/, `${f} aceita usuário do cliente`);
  }
  const front = [...listar("Components", ".js"), ...paginas.flatMap((p) => listar(`pages/${p}`, ".js"))].map((f) => ler(f)).join("\n");
  assert.doesNotMatch(front, /usuario_nome\s*:/, "o front-end não deve enviar usuario_nome");
});

test("consultas usam prepared statements (sem variável de URL dentro do SQL)", () => {
  for (const f of [...apis, ...listar("backend/config", ".php")]) {
    const php = ler(f);
    assert.doesNotMatch(php, /(query|exec|prepare)\(\s*["'][^"']*\$_(GET|POST|REQUEST)/, `${f} concatena entrada no SQL`);
  }
});

test("não há segredos nem dados de demonstração no projeto", () => {
  const arquivos = [...apis, ...listar("backend/config", ".php"), ...listar("database", ".sql"), ".env.example", "README.md"];
  for (const f of arquivos) {
    const t = ler(f);
    assert.doesNotMatch(t, /password_hash\(\s*['"][^'"]+['"]/, `${f} tem senha fixa`);
    assert.doesNotMatch(t, /admin123|123456|senha123/i, `${f} tem senha padrão`);
  }
  const sql = ler("database/schema.sql");
  assert.doesNotMatch(sql, /INSERT\s+(IGNORE\s+)?INTO\s+`?(clientes|processos|movimentacoes|documentos|usuarios)`?/i, "schema não deve inserir dados fictícios");
  assert.ok(!fs.existsSync(path.join(raiz, ".env")), ".env não pode ir junto");
});

test("login: 'Esqueci minha senha' usa o fluxo interno e não existe 'Criar conta'", () => {
  const html = ler("pages/login/index.html").replace(/<!--[\s\S]*?-->/g, "");
  assert.match(html, /href="\.\.\/recuperar-senha\/index\.html"[^>]*>Esqueci minha senha</);
  assert.doesNotMatch(html, /href="https?:\/\//, "o login não deve mandar o usuário para sites externos");
  assert.doesNotMatch(html, /Criar conta/i);
});

test("login: serializa tentativas simultâneas por usuário", () => {
  const php = ler("backend/api/login.php");
  assert.match(php, /emTransacao\(\$pdo, function \(\) use \(\$pdo, \$email, \$senha, \$visitante\)/);
  assert.match(php, /FROM usuarios WHERE email = :email LIMIT 1 FOR UPDATE/);
});

test("login: bloqueia por cinco minutos e informa o tempo restante para o cronômetro", () => {
  const php = ler("backend/api/login.php");
  assert.match(php, /configuracao\('login_bloqueio_min', 5\)/);
  assert.match(php, /'segundosRestantes'\s*=>\s*\$segundosRestantes/);
  assert.match(php, /'segundosRestantes'\s*=>\s*\$bloqueio \* 60/);
  assert.match(ler("database/schema.sql"), /'login_bloqueio_min', '5'/);
  assert.match(ler("database/atualizacoes/003_bloqueio_login_5_minutos.sql"), /UPDATE valor = '5'/);

  const app = ler("Components/app.js");
  assert.match(app, /erro\.segundosRestantes = dados\.segundosRestantes/);
  const login = ler("pages/login/login.js");
  assert.match(login, /setInterval\(atualizar, 1000\)/);
  assert.match(login, /campos\.forEach\(\(campo\) => \{ campo\.disabled = true; \}\)/);
  assert.match(ler("pages/login/index.html"), /id="tempoBloqueio" role="timer"/);
});

test("recuperação de senha: código com hash, prazo, limite de tentativas e resposta neutra", () => {
  const php = ler("backend/api/recuperar_senha.php");
  assert.match(php, /exigirCsrf\(\)/);
  assert.match(php, /random_int\(/, "o código precisa vir de um gerador seguro");
  assert.match(php, /password_hash\(\$codigo/, "o código não pode ser guardado em texto puro");
  assert.match(php, /expira_em > NOW\(\)/);
  assert.match(php, /RECUPERACAO_MAX_TENTATIVAS/);
  assert.match(php, /emTransacao\(\$pdo, function \(\) use \(\$pdo, \$email, \$codigo, \$visitante\)/);
  assert.match(php, /ORDER BY r\.id DESC LIMIT 1 FOR UPDATE/);
  assert.match(php, /validarSenhaNova\(/);
  assert.match(php, /UPDATE sessoes_usuario SET revogada = 1/);
  assert.match(php, /registrarAuditoria\(/);
  assert.match(ler("database/schema.sql"), /CREATE TABLE IF NOT EXISTS `recuperacao_senha`/);
});

test("front-end não usa localStorage nem confirm/alert do navegador", () => {
  const front = [...listar("Components", ".js"), ...paginas.flatMap((p) => listar(`pages/${p}`, ".js"))].map((f) => ler(f)).join("\n");
  assert.doesNotMatch(front, /localStorage|sessionStorage/);
  assert.doesNotMatch(front, /\b(window\.)?(confirm|alert)\(/);
});

test("o CSS das páginas usa as variáveis globais (sem cores soltas)", () => {
  for (const f of ["pages/login/login.css", "Components/sidebar/sidebar.css"]) {
    const css = ler(f).replace(/rgb\([^)]*\)/g, "");
    assert.doesNotMatch(css, /#[0-9a-fA-F]{3,6}\b/, `${f} usa cor fixa fora das variáveis`);
  }
});

test("modo escuro usa cinza discreto no hover do calendário e dos indicadores", () => {
  const css = ler("assets/global.css");
  assert.match(css, /--cor-superficie-hover:\s*#1e293b;/);
  assert.match(css, /a\.kpi:hover \{ background: var\(--cor-superficie-hover\); \}/);
  assert.match(css, /\.calendario__dia:hover \{ background: var\(--cor-superficie-hover\); \}/);
  assert.match(css, /\.calendario__dia--fora \{ background: var\(--cor-superficie-hover\);/);
  assert.match(css, /\.calendario__dia \{[^}]*color: var\(--cor-texto\)/);
});

test("documentos, telefones, CNJ e UF têm validação de formulário e no servidor", () => {
  const app = ler("Components/app.js");
  assert.match(app, /App\.validarCpf/);
  assert.match(app, /App\.validarCnpj/);
  assert.match(app, /App\.configurarNumeroCnj/);
  assert.match(app, /form\.reportValidity\(\)/);
  assert.match(ler("backend/config/helpers.php"), /function telefoneValido/);
  assert.match(ler("backend/config/helpers.php"), /'ufs'\s*=>/);
  assert.match(ler("backend/api/clientes.php"), /cpfValido\(\$c\['cpf_cnpj'\]\)/);
  assert.match(ler("backend/api/clientes.php"), /'tipo'\s*=>\s*'telefone'/);
  assert.match(ler("pages/clientes/index.html"), /<select id="cUf"/);
  assert.match(ler("pages/processos/index.html"), /id="fNumero"[^>]*required/);
});

test("modais aninhados ficam na ordem correta para editar e salvar", () => {
  const app = ler("Components/app.js");
  assert.match(app, /function ordenarModais/);
  assert.match(app, /modal\.style\.zIndex = String\(200 \+ indice\)/);
  assert.match(ler("pages/clientes/clientes.js"), /App\.abrirModal\("modalCliente"\)/);
});

test("configurações do estagiário são limitadas e a senha continua persistida pela API", () => {
  const js = ler("pages/configuracoes/configuracoes.js");
  const html = ler("pages/configuracoes/index.html");
  assert.match(js, /if \(!App\.ehMaster\(\)\)/);
  assert.match(js, /alterar_senha\.php/);
  assert.match(html, /data-painel="conta"/);
  assert.match(ler("backend/api/configuracoes.php"), /exigirPermissao\('configuracoes\.gerenciar'\)/);
});

test("preferência pessoal de tema é salva por usuário e prevalece sobre o tema global", () => {
  const endpoint = ler("backend/api/preferencias_usuario.php");
  assert.match(endpoint, /exigirLogin\(\)/);
  assert.match(endpoint, /exigirCsrf\(\)/);
  assert.match(endpoint, /emTransacao\(/);
  assert.match(endpoint, /registrarAuditoria\(/);
  assert.match(endpoint, /\$usuario\['id'\]/);
  assert.match(ler("backend/api/check_session.php"), /preferencias_usuario/);
  assert.match(ler("pages/configuracoes/index.html"), /data-aba="preferencias-pessoais"/);
  assert.match(ler("pages/configuracoes/index.html"), /<option value="escuro">Escuro<\/option>/);
  assert.match(ler("database/schema.sql"), /CREATE TABLE IF NOT EXISTS `preferencias_usuario`/);
  assert.match(ler("database/atualizacoes/004_preferencias_usuario.sql"), /FOREIGN KEY \(`usuario_id`\)/);
});
