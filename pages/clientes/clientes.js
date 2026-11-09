// Tela de Clientes. O master cadastra e edita; o estagiário consulta e registra contatos.
(async function () {
  await App.iniciar({ titulo: "Clientes", permissao: "clientes.ver" });
  const L = App.estado.listas;
  const $ = (id) => document.getElementById(id);

  let paginaAtual = 1;
  let editandoId = null;
  let cliente = null;

  if (App.pode("clientes.criar")) $("btnNovo").hidden = false;
  App.preencherSelect("cUf", L.ufs, "Selecione");
  App.configurarDocumentoFiscal($("cDoc"), "cTipo");
  App.configurarTelefone($("cTelefone"));

  async function carregar(pagina) {
    paginaAtual = pagina || 1;
    $("tabela").innerHTML = '<tr><td colspan="6" class="carregando">Carregando...</td></tr>';
    try {
      const r = await App.api("clientes.php" + App.query({ pagina: paginaAtual, q: $("fBusca").value.trim(), ativo: $("fAtivo").value }));
      $("tabela").innerHTML = r.clientes.length
        ? r.clientes.map((c) =>
            '<tr class="clicavel" data-id="' + c.id + '" tabindex="0"><td><strong>' + App.esc(c.nome) + "</strong></td><td>" + App.esc(App.cpfCnpj(c.cpf_cnpj)) + "</td><td>" + App.esc(c.telefone || "—") +
            "</td><td>" + App.esc(c.email || "—") + "</td><td>" + c.total_processos + "</td><td>" + App.etiqueta(Number(c.ativo) ? "Ativo" : "Inativo") + "</td></tr>").join("")
        : '<tr><td colspan="6">' + App.estadoVazio("Nenhum cliente cadastrado", "Quando houver clientes, eles aparecem aqui.") + "</td></tr>";
      $("resumo").textContent = App.resumoPagina(r.paginacao, r.clientes.length);
      App.desenharPaginacao("paginacao", r.paginacao, carregar);
    } catch (e) {
      $("tabela").innerHTML = '<tr><td colspan="6"><div class="erro-form">' + App.esc(e.message) + "</div></td></tr>";
    }
  }

  $("formFiltros").addEventListener("submit", (e) => { e.preventDefault(); carregar(1); });
  $("btnLimpar").addEventListener("click", () => { $("formFiltros").reset(); carregar(1); });
  const abrirLinha = (e) => { const tr = e.target.closest("tr[data-id]"); if (tr) abrirDetalhe(Number(tr.dataset.id)); };
  $("tabela").addEventListener("click", abrirLinha);
  $("tabela").addEventListener("keydown", (e) => { if (e.key === "Enter") abrirLinha(e); });

  // ----- formulário (só master) -----
  $("cTipo").addEventListener("change", () => { $("rotuloDoc").textContent = ($("cTipo").value === "PF" ? "CPF" : "CNPJ") + " *"; });

  function abrirForm(c) {
    editandoId = c ? c.id : null;
    $("tituloForm").textContent = c ? "Editar cliente" : "Novo cliente";
    App.erroNoForm($("formCliente"), "");
    $("formCliente").reset();
    const v = c || {};
    $("cTipo").value = v.tipo_pessoa || "PF";
    $("cTipo").dispatchEvent(new Event("change"));
    $("cDoc").value = v.cpf_cnpj ? App.cpfCnpj(v.cpf_cnpj) : "";
    $("cDoc").dispatchEvent(new Event("input"));
    $("cNome").value = v.nome || "";
    $("cEmail").value = v.email || "";
    $("cTelefone").value = v.telefone || "";
    $("cTelefone").dispatchEvent(new Event("input"));
    $("cEndereco").value = v.endereco || "";
    $("cCidade").value = v.cidade || "";
    $("cUf").value = v.uf || "";
    $("cObs").value = v.observacoes || "";
    $("cAtivo").checked = c ? Number(c.ativo) === 1 : true;
    App.abrirModal("modalCliente");
  }
  $("btnNovo").addEventListener("click", () => abrirForm(null));

  $("formCliente").addEventListener("submit", async (e) => {
    e.preventDefault();
    const corpo = {
      tipo_pessoa: $("cTipo").value, cpf_cnpj: $("cDoc").value, nome: $("cNome").value, email: $("cEmail").value, telefone: $("cTelefone").value,
      endereco: $("cEndereco").value, cidade: $("cCidade").value, uf: $("cUf").value, observacoes: $("cObs").value, ativo: $("cAtivo").checked ? 1 : 0,
    };
    const botao = e.target.querySelector("button[type=submit]");
    botao.disabled = true;
    try {
      const r = await App.api("clientes.php" + (editandoId ? "?id=" + editandoId : ""), { metodo: editandoId ? "PUT" : "POST", corpo });
      App.fecharModal("modalCliente");
      App.toast(r.mensagem, "sucesso");
      carregar(paginaAtual);
      if (editandoId) abrirDetalhe(editandoId);
    } catch (err) { App.erroNoForm($("formCliente"), err.message); } finally { botao.disabled = false; }
  });

  // ----- detalhes -----
  async function abrirDetalhe(id, aba) {
    try { cliente = (await App.api("clientes.php?id=" + id)).cliente; } catch (e) { App.toast(e.message, "erro"); return; }
    $("tituloDetalhe").textContent = cliente.nome;
    mostrarAba(aba || "dados");
    if ($("modalDetalhe").hidden) App.abrirModal("modalDetalhe");
  }
  $("abas").addEventListener("click", (e) => { const b = e.target.closest("button[data-aba]"); if (b) mostrarAba(b.dataset.aba); });

  function mostrarAba(aba) {
    document.querySelectorAll("#abas button").forEach((b) => b.classList.toggle("ativa", b.dataset.aba === aba));
    ({ dados: abaDados, processos: abaProcessos, historico: abaHistorico })[aba]();
  }

  function abaDados() {
    const c = cliente;
    const dado = (r, v, cheio) => "<div" + (cheio ? ' class="cheio"' : "") + "><dt>" + r + "</dt><dd>" + (v || "—") + "</dd></div>";
    let html = '<dl class="lista-dados">' + dado(c.tipo_pessoa === "PF" ? "CPF" : "CNPJ", App.esc(App.cpfCnpj(c.cpf_cnpj))) + dado("Situação", App.etiqueta(Number(c.ativo) ? "Ativo" : "Inativo")) +
      dado("E-mail", App.esc(c.email)) + dado("Telefone", App.esc(c.telefone)) + dado("Endereço", App.esc(c.endereco), true) +
      dado("Cidade/UF", App.esc([c.cidade, c.uf].filter(Boolean).join("/"))) + dado("Cadastrado em", App.dataHora(c.criado_em)) + dado("Observações", App.esc(c.observacoes), true) + "</dl>";
    if (App.pode("clientes.editar") || App.pode("clientes.excluir")) {
      html += '<div class="acoes-fim">' + (App.pode("clientes.excluir") ? '<button class="btn btn--perigo" id="btnExcluir">Excluir cliente</button>' : "") +
        (App.pode("clientes.editar") ? '<button class="btn btn--primario" id="btnEditar">Editar dados</button>' : "") + "</div>";
    }
    $("conteudoAba").innerHTML = html;
    if ($("btnEditar")) $("btnEditar").addEventListener("click", () => abrirForm(cliente));
    if ($("btnExcluir")) $("btnExcluir").addEventListener("click", async () => {
      if (!(await App.confirmar("Excluir o cliente " + cliente.nome + "? Esta ação fica registrada na auditoria.", { titulo: "Excluir cliente", botao: "Excluir", perigo: true }))) return;
      try {
        const r = await App.api("clientes.php?id=" + cliente.id, { metodo: "DELETE" });
        App.fecharModal("modalDetalhe"); App.toast(r.mensagem, "sucesso"); carregar(1);
      } catch (e) { App.toast(e.message, "erro"); }
    });
  }

  function abaProcessos() {
    const lista = cliente.processos;
    $("conteudoAba").innerHTML = lista.length
      ? '<ul class="lista-simples">' + lista.map((p) => '<li><div><a href="../processos/index.html?id=' + p.id + '"><strong>' + App.esc(p.numero_cnj) + '</strong></a><div class="secundario">' + App.esc(p.area) + " · " + App.esc(p.fase) + " · distribuído em " + App.data(p.data_distribuicao) + "</div></div><div>" + App.etiqueta(p.situacao) + "</div></li>").join("") + "</ul>"
      : App.estadoVazio("Nenhum processo vinculado", "Este cliente ainda não tem processos.");
  }

  function abaHistorico() {
    let html = "";
    if (App.pode("clientes.interacoes")) {
      html += '<form class="bloco-form" id="formInteracao" novalidate><h3>Registrar contato</h3><div class="form-grid">' +
        '<div class="campo"><label for="iTipo">Tipo *</label><select id="iTipo" required></select></div>' +
        '<div class="campo"><label for="iData">Data</label><input type="date" id="iData"></div>' +
        '<div class="campo campo--cheio"><label for="iDescricao">O que foi tratado *</label><textarea id="iDescricao" maxlength="3000" required></textarea></div></div>' +
        '<div class="acoes-fim"><button type="submit" class="btn btn--primario">Registrar</button></div></form>';
    }
    html += cliente.interacoes.length
      ? '<ul class="linha-do-tempo">' + cliente.interacoes.map((i) => '<li><div class="quando">' + App.dataHora(i.data_hora) + " · " + App.esc(i.usuario_nome) + " · " + App.etiqueta(i.tipo, "") + '</div><div class="texto">' + App.esc(i.descricao) + "</div></li>").join("") + "</ul>"
      : App.estadoVazio("Nenhum contato registrado");
    $("conteudoAba").innerHTML = html;
    if ($("formInteracao")) {
      App.preencherSelect("iTipo", L.tiposInteracao);
      $("iData").value = App.hoje();
      $("formInteracao").addEventListener("submit", async (e) => {
        e.preventDefault();
        const botao = e.target.querySelector("button[type=submit]");
        botao.disabled = true;
        try {
          await App.api("clientes.php?acao=interacao&id=" + cliente.id, { metodo: "POST", corpo: { tipo: $("iTipo").value, descricao: $("iDescricao").value, data: $("iData").value, hora: App.agoraHora() } });
          App.toast("Contato registrado.", "sucesso");
          abrirDetalhe(cliente.id, "historico");
        } catch (err) { App.erroNoForm($("formInteracao"), err.message); botao.disabled = false; }
      });
    }
  }

  await carregar(1);
  const idUrl = new URLSearchParams(location.search).get("id");
  if (idUrl) abrirDetalhe(Number(idUrl));
})().catch((e) => App.toast(e.message, "erro"));
