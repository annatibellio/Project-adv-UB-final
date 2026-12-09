// Configurações gerais do administrador e dados pessoais do Estagiário.
(async function () {
  await App.iniciar({ titulo: "Configurações" });
  const L = App.estado.listas;
  const $ = (id) => document.getElementById(id);
  const carregados = {};

  // ----- abas -----
  function mostrarAba(aba) {
    document.querySelectorAll("#abas button").forEach((b) => b.classList.toggle("ativa", b.dataset.aba === aba));
    document.querySelectorAll("[data-painel]").forEach((p) => { p.hidden = p.dataset.painel !== aba; });
    if (aba === "usuarios" && !carregados.usuarios) carregarUsuarios();
    if (aba === "permissoes" && !carregados.permissoes) carregarPermissoes();
    if (aba === "sessoes") carregarSessoes();
  }
  $("abas").addEventListener("click", (e) => { const b = e.target.closest("button[data-aba]"); if (b) mostrarAba(b.dataset.aba); });

  if (!App.ehMaster()) {
    const usuario = App.estado.usuario;
    $("subtituloConfiguracoes").textContent = "Consulte sua conta, altere sua senha e ajuste suas preferências pessoais.";
    $("contaNome").textContent = usuario.nome;
    $("contaEmail").textContent = usuario.email;
    $("contaPerfil").textContent = L.perfis[usuario.perfil] || usuario.perfil;
    $("contaOab").textContent = usuario.oab || "—";
    $("abas").querySelector('[data-conta-tab]').hidden = false;
    $("abas").querySelector('[data-preferencias-tab]').hidden = false;
    mostrarAba("conta");

    $("formSenhaEstagiario").addEventListener("submit", async (e) => {
      e.preventDefault();
      const atual = $("senhaAtualConta").value;
      const nova = $("senhaNovaConta").value;
      if (nova !== $("senhaConfirmaConta").value) {
        App.erroNoForm(e.target, "A confirmação não é igual à nova senha.");
        return;
      }
      const botao = e.target.querySelector('button[type="submit"]');
      botao.disabled = true;
      try {
        const r = await App.api("alterar_senha.php", { metodo: "POST", corpo: { senha_atual: atual, nova_senha: nova } });
        e.target.reset();
        App.erroNoForm(e.target, "");
        App.toast(r.mensagem, "sucesso");
      } catch (err) {
        App.erroNoForm(e.target, err.message);
      } finally {
        botao.disabled = false;
      }
    });

    const formPreferencias = $("formPreferenciasEstagiario");
    formPreferencias.addEventListener("submit", async (e) => {
      e.preventDefault();
      const botao = e.target.querySelector('button[type="submit"]');
      botao.disabled = true;
      try {
        const r = await App.api("preferencias_usuario.php", {
          metodo: "PUT",
          corpo: { tema: $("temaPessoal").value },
        });
        App.aplicarTema(r.temaEfetivo);
        App.toast(r.mensagem, "sucesso");
        App.erroNoForm(formPreferencias, "");
      } catch (err) {
        App.erroNoForm(formPreferencias, err.message);
      } finally {
        botao.disabled = false;
      }
    });

    try {
      const preferencias = await App.api("preferencias_usuario.php");
      $("temaPessoal").value = preferencias.tema || "";
    } catch (err) {
      App.erroNoForm(formPreferencias, err.message);
    }
    return;
  }

  document.querySelectorAll("[data-admin-only]").forEach((el) => { el.hidden = false; });
  $("abas").querySelector("[data-conta-tab]").hidden = true;
  mostrarAba("escritorio");

  // ----- configurações gerais (três formulários com data-config) -----
  const cfg = (await App.api("configuracoes.php")).configuracoes;
  document.querySelectorAll("[data-config]").forEach((campo) => {
    const v = cfg[campo.dataset.config];
    if (campo.type === "checkbox") campo.checked = v === "1"; else campo.value = v ?? "";
  });
  App.configurarDocumentoFiscal($("c_escritorio_cnpj"));
  $("c_escritorio_cnpj").dispatchEvent(new Event("input"));
  App.configurarTelefone($("c_escritorio_telefone"));
  $("c_escritorio_telefone").dispatchEvent(new Event("input"));
  document.querySelectorAll("[data-form-config]").forEach((form) => {
    form.addEventListener("submit", async (e) => {
      e.preventDefault();
      const corpo = {};
      form.querySelectorAll("[data-config]").forEach((c) => { corpo[c.dataset.config] = c.type === "checkbox" ? (c.checked ? 1 : 0) : c.value; });
      const botao = form.querySelector("button[type=submit]");
      botao.disabled = true;
      try {
        const r = await App.api("configuracoes.php", { metodo: "PUT", corpo });
        App.toast(r.mensagem, "sucesso");
        if (Object.prototype.hasOwnProperty.call(corpo, "tema")) App.aplicarTema(corpo.tema);
        if (corpo.escritorio_nome) document.querySelectorAll(".sidebar__marca strong, .sidebar-barra__titulo").forEach((el) => { el.textContent = corpo.escritorio_nome; });
      } catch (err) { App.erroNoForm(form, err.message); } finally { botao.disabled = false; }
    });
  });

  // ----- usuários -----
  let listaUsuarios = [];
  let editandoUsuario = null;
  App.preencherSelect("uPerfil", Object.keys(L.perfis).map((k) => ({ valor: k, texto: L.perfis[k] })));

  async function carregarUsuarios() {
    try {
      listaUsuarios = (await App.api("usuarios.php")).usuarios;
      carregados.usuarios = true;
      const agora = Date.now();
      $("tabelaUsuarios").innerHTML = listaUsuarios.length
        ? listaUsuarios.map((u) => {
            const bloqueado = u.bloqueado_ate && new Date(u.bloqueado_ate.replace(" ", "T")).getTime() > agora;
            return "<tr><td><strong>" + App.esc(u.nome) + "</strong>" + (u.oab ? '<div class="ajuda">' + App.esc(u.oab) + "</div>" : "") + "</td><td>" + App.esc(u.email) + "</td><td>" + App.esc(L.perfis[u.perfil]) + "</td><td>" + App.dataHora(u.ultimo_login) + "</td><td>" +
              App.etiqueta(Number(u.ativo) ? "Ativo" : "Inativo") + (bloqueado ? " " + App.etiqueta("Bloqueado", "vermelha") : "") +
              '</td><td class="col-acoes"><button class="btn btn--texto btn--pequeno" data-editar="' + u.id + '">Editar</button>' +
              (u.id !== App.estado.usuario.id ? '<button class="btn btn--texto btn--pequeno" data-excluir="' + u.id + '">Excluir</button>' : "") + "</td></tr>";
          }).join("")
        : '<tr><td colspan="6">' + App.estadoVazio("Nenhum usuário cadastrado") + "</td></tr>";
    } catch (e) { $("tabelaUsuarios").innerHTML = '<tr><td colspan="6"><div class="erro-form">' + App.esc(e.message) + "</div></td></tr>"; }
  }

  function abrirUsuario(u) {
    editandoUsuario = u ? u.id : null;
    $("tituloUsuario").textContent = u ? "Editar usuário" : "Novo usuário";
    $("rotuloSenha").textContent = u ? "Nova senha" : "Senha *";
    $("ajudaSenha").textContent = u ? "Deixe em branco para manter a senha atual." : "Mínimo de " + (cfg.senha_min_tamanho || 8) + " caracteres, com letras e números.";
    App.erroNoForm($("formUsuario"), "");
    $("uNome").value = u ? u.nome : "";
    $("uEmail").value = u ? u.email : "";
    $("uOab").value = u ? u.oab || "" : "";
    $("uPerfil").value = u ? u.perfil : "estagiario";
    $("uSenha").value = "";
    $("uSenha").required = !u;
    $("uAtivo").checked = u ? Number(u.ativo) === 1 : true;
    App.abrirModal("modalUsuario");
  }
  $("btnNovoUsuario").addEventListener("click", () => abrirUsuario(null));

  $("tabelaUsuarios").addEventListener("click", async (e) => {
    const b = e.target.closest("button");
    if (!b) return;
    if (b.dataset.editar) abrirUsuario(listaUsuarios.find((u) => String(u.id) === b.dataset.editar));
    if (b.dataset.excluir) {
      const u = listaUsuarios.find((x) => String(x.id) === b.dataset.excluir);
      if (!(await App.confirmar("Excluir o usuário " + u.nome + "? Quem já tem histórico no sistema só pode ser desativado.", { titulo: "Excluir usuário", botao: "Excluir", perigo: true }))) return;
      try { const r = await App.api("usuarios.php?id=" + u.id, { metodo: "DELETE" }); App.toast(r.mensagem, "sucesso"); App.estado.listaUsuarios = null; carregarUsuarios(); } catch (err) { App.toast(err.message, "erro"); }
    }
  });

  $("formUsuario").addEventListener("submit", async (e) => {
    e.preventDefault();
    const corpo = { nome: $("uNome").value, email: $("uEmail").value, oab: $("uOab").value, perfil: $("uPerfil").value, ativo: $("uAtivo").checked ? 1 : 0, senha: $("uSenha").value };
    if (!editandoUsuario && !corpo.senha) return App.erroNoForm($("formUsuario"), "Defina uma senha para o novo usuário.");
    const botao = e.target.querySelector("button[type=submit]");
    botao.disabled = true;
    try {
      const r = await App.api("usuarios.php" + (editandoUsuario ? "?id=" + editandoUsuario : ""), { metodo: editandoUsuario ? "PUT" : "POST", corpo });
      App.fecharModal("modalUsuario"); App.toast(r.mensagem, "sucesso"); App.estado.listaUsuarios = null; carregarUsuarios();
    } catch (err) { App.erroNoForm($("formUsuario"), err.message); } finally { botao.disabled = false; }
  });

  // ----- permissões do estagiário -----
  async function carregarPermissoes() {
    const r = await App.api("permissoes.php");
    carregados.permissoes = true;
    const grupos = {};
    r.catalogo.filter((p) => p.concedivel).forEach((p) => { (grupos[p.grupo] = grupos[p.grupo] || []).push(p); });
    $("listaPermissoes").innerHTML = Object.keys(grupos).map((g) =>
      '<div class="permissoes-grupo"><h3>' + App.esc(g) + "</h3>" + grupos[g].map((p) =>
        '<label class="marcador"><input type="checkbox" value="' + App.esc(p.chave) + '"' + (r.estagiario.indexOf(p.chave) !== -1 ? " checked" : "") + "> " + App.esc(p.rotulo) + "</label>").join("") + "</div>").join("");
  }
  $("formPermissoes").addEventListener("submit", async (e) => {
    e.preventDefault();
    const marcadas = Array.from(document.querySelectorAll("#listaPermissoes input:checked")).map((i) => i.value);
    try { const r = await App.api("permissoes.php", { metodo: "PUT", corpo: { permissoes: marcadas } }); App.toast(r.mensagem, "sucesso"); } catch (err) { App.erroNoForm($("formPermissoes"), err.message); }
  });

  // ----- sessões abertas -----
  async function carregarSessoes() {
    try {
      const r = await App.api("sessoes.php");
      $("tabelaSessoes").innerHTML = r.sessoes.length
        ? r.sessoes.map((s) =>
            "<tr><td><strong>" + App.esc(s.nome) + "</strong>" + (Number(s.atual) ? " " + App.etiqueta("Sua sessão", "verde") : "") + '<div class="ajuda">' + App.esc(s.email) + "</div></td><td>" + App.esc(s.ip || "—") +
            '</td><td class="col-longa">' + App.esc((s.user_agent || "—").slice(0, 70)) + "</td><td>" + App.dataHora(s.criado_em) + "</td><td>" + App.dataHora(s.ultimo_acesso) + '</td><td class="col-acoes">' +
            (Number(s.atual) ? "" : '<button class="btn btn--secundario btn--pequeno" data-encerrar="' + s.id + '">Encerrar</button>') + "</td></tr>").join("")
        : '<tr><td colspan="6">' + App.estadoVazio("Nenhuma sessão aberta") + "</td></tr>";
    } catch (e) { $("tabelaSessoes").innerHTML = '<tr><td colspan="6"><div class="erro-form">' + App.esc(e.message) + "</div></td></tr>"; }
  }
  $("btnAtualizarSessoes").addEventListener("click", carregarSessoes);
  $("tabelaSessoes").addEventListener("click", async (e) => {
    const b = e.target.closest("[data-encerrar]");
    if (!b) return;
    if (!(await App.confirmar("Encerrar esta sessão? O usuário precisará entrar de novo.", { titulo: "Encerrar sessão", botao: "Encerrar", perigo: true }))) return;
    try { const r = await App.api("sessoes.php?id=" + b.dataset.encerrar, { metodo: "DELETE" }); App.toast(r.mensagem, "sucesso"); carregarSessoes(); } catch (err) { App.toast(err.message, "erro"); }
  });
})().catch((e) => App.toast(e.message, "erro"));
