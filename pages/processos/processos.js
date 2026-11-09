// Tela de Processos: lista, cadastro/edição (master) e detalhes com movimentações.
(async function () {
  await App.iniciar({ titulo: "Processos", permissao: "processos.ver" });
  const L = App.estado.listas;
  const $ = (id) => document.getElementById(id);
  App.configurarNumeroCnj($("fNumero"));

  let paginaAtual = 1;
  let editandoId = null;     // id do processo no formulário (null = novo)
  let detalhe = null;        // processo aberto no modal de detalhes
  let abaAtual = "resumo";

  // ----- preenche os selects fixos -----
  App.preencherSelect("fAreaBusca", L.areas, "Todas as áreas");
  App.preencherSelect("fFaseBusca", L.fases, "Todas as fases");
  App.preencherSelect("fSituacaoBusca", L.situacoes, "Todas as situações");
  App.preencherSelect("fArea", L.areas, "Selecione");
  App.preencherSelect("fFase", L.fases);
  App.preencherSelect("fSituacao", L.situacoes);

  if (App.pode("processos.criar")) $("btnNovo").hidden = false;

  // filtros vindos da URL (links do painel)
  const params = new URLSearchParams(location.search);
  if (params.get("situacao")) $("fSituacaoBusca").value = params.get("situacao");
  const clienteIdFiltro = params.get("cliente_id") || "";

  // ----- lista -----
  async function carregar(pagina) {
    paginaAtual = pagina || 1;
    $("tabela").innerHTML = '<tr><td colspan="6" class="carregando">Carregando...</td></tr>';
    try {
      const r = await App.api("processos.php" + App.query({
        pagina: paginaAtual, numero: $("fNumeroBusca").value.trim(), cliente: $("fClienteBusca").value.trim(),
        area: $("fAreaBusca").value, fase: $("fFaseBusca").value, situacao: $("fSituacaoBusca").value, cliente_id: clienteIdFiltro,
      }));
      if (!r.processos.length) {
        $("tabela").innerHTML = '<tr><td colspan="6">' + App.estadoVazio("Nenhum processo cadastrado", "Quando houver processos, eles aparecem aqui.") + "</td></tr>";
      } else {
        $("tabela").innerHTML = r.processos.map((p) =>
          '<tr class="clicavel" data-id="' + p.id + '" tabindex="0"><td class="nao-quebra"><strong>' + App.esc(p.numero_cnj) + "</strong></td><td>" + App.esc(p.cliente_nome) + "</td><td>" + App.esc(p.area) +
          "</td><td>" + App.esc(p.fase) + "</td><td>" + App.etiqueta(p.situacao) + "</td><td>" + App.dataHora(p.ultima_movimentacao || p.atualizado_em) + "</td></tr>").join("");
      }
      $("resumo").textContent = App.resumoPagina(r.paginacao, r.processos.length);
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

  // ----- formulário de cadastro e edição (só master) -----
  async function carregarOpcoesDoForm() {
    const [clientes, usuarios] = await Promise.all([App.api("clientes.php?opcoes=1"), App.carregarUsuarios()]);
    App.preencherSelect("fCliente", clientes.clientes.map((c) => ({ valor: c.id, texto: c.nome + " (" + App.cpfCnpj(c.cpf_cnpj) + ")" })), "Selecione o cliente");
    App.preencherSelect("fAdvogado", usuarios.map((u) => ({ valor: u.id, texto: u.nome + (u.oab ? " - " + u.oab : "") })), "Selecione o advogado");
    return clientes.clientes.length;
  }

  async function abrirForm(processo) {
    editandoId = processo ? processo.id : null;
    $("tituloForm").textContent = processo ? "Editar processo" : "Novo processo";
    App.erroNoForm($("formProcesso"), "");
    try {
      const qtdClientes = await carregarOpcoesDoForm();
      if (!qtdClientes && !processo) { App.toast("Cadastre um cliente antes de criar o processo.", "erro"); return; }
    } catch (e) { App.toast(e.message, "erro"); return; }

    const p = processo || {};
    $("fNumero").value = p.numero_cnj || "";
    $("fNumero").dispatchEvent(new Event("input"));
    $("fCliente").value = p.cliente_id || "";
    $("fArea").value = p.area || "";
    $("fTribunal").value = p.tribunal || "";
    $("fComarca").value = p.comarca || "";
    $("fVara").value = p.vara || "";
    $("fParteContraria").value = p.parte_contraria || "";
    $("fAdvogado").value = p.advogado_id || "";
    $("fFase").value = p.fase || L.fases[0];
    $("fSituacao").value = p.situacao || L.situacoes[0];
    $("fData").value = p.data_distribuicao || "";
    $("fValor").value = p.valor_causa || "";
    $("fPartes").value = p.partes_envolvidas || "";
    $("fObs").value = p.observacoes || "";
    App.abrirModal("modalProcesso");
  }
  $("btnNovo").addEventListener("click", () => abrirForm(null));

  $("formProcesso").addEventListener("submit", async (e) => {
    e.preventDefault();
    const corpo = {
      numero_cnj: $("fNumero").value, cliente_id: $("fCliente").value, area: $("fArea").value, tribunal: $("fTribunal").value,
      comarca: $("fComarca").value, vara: $("fVara").value, parte_contraria: $("fParteContraria").value, advogado_id: $("fAdvogado").value,
      fase: $("fFase").value, situacao: $("fSituacao").value, data_distribuicao: $("fData").value, valor_causa: $("fValor").value,
      partes_envolvidas: $("fPartes").value, observacoes: $("fObs").value,
    };
    const botao = e.target.querySelector("button[type=submit]");
    botao.disabled = true;
    try {
      const r = await App.api("processos.php" + (editandoId ? "?id=" + editandoId : ""), { metodo: editandoId ? "PUT" : "POST", corpo });
      App.fecharModal("modalProcesso");
      App.toast(r.mensagem, "sucesso");
      carregar(paginaAtual);
      if (editandoId && detalhe) abrirDetalhe(editandoId);
    } catch (err) {
      App.erroNoForm($("formProcesso"), err.message);
    } finally { botao.disabled = false; }
  });

  // ----- detalhes -----
  async function abrirDetalhe(id, aba) {
    try {
      detalhe = (await App.api("processos.php?id=" + id)).processo;
    } catch (e) { App.toast(e.message, "erro"); return; }
    $("tituloDetalhe").textContent = detalhe.numero_cnj;
    mostrarAba(aba || "resumo");
    if ($("modalDetalhe").hidden) App.abrirModal("modalDetalhe");
  }

  $("abas").addEventListener("click", (e) => { const b = e.target.closest("button[data-aba]"); if (b) mostrarAba(b.dataset.aba); });

  function mostrarAba(aba) {
    abaAtual = aba;
    document.querySelectorAll("#abas button").forEach((b) => b.classList.toggle("ativa", b.dataset.aba === aba));
    ({ resumo: abaResumo, movimentacoes: abaMovimentacoes, prazos: abaPrazos, documentos: abaDocumentos })[aba]();
  }

  function abaResumo() {
    const p = detalhe;
    const dado = (rotulo, valor, cheio) => '<div' + (cheio ? ' class="cheio"' : "") + "><dt>" + rotulo + "</dt><dd>" + (valor || "—") + "</dd></div>";
    let html = '<dl class="lista-dados">' +
      dado("Cliente", '<a href="../clientes/index.html?id=' + p.cliente_id + '">' + App.esc(p.cliente_nome) + "</a>") +
      dado("CPF/CNPJ", App.esc(App.cpfCnpj(p.cliente_cpf_cnpj))) + dado("Área", App.esc(p.area)) +
      dado("Tribunal", App.esc(p.tribunal)) + dado("Comarca", App.esc(p.comarca)) + dado("Vara", App.esc(p.vara)) +
      dado("Parte contrária", App.esc(p.parte_contraria)) + dado("Advogado responsável", App.esc(p.advogado_nome) + (p.advogado_oab ? " (" + App.esc(p.advogado_oab) + ")" : "")) +
      dado("Fase", App.esc(p.fase)) + dado("Situação", App.etiqueta(p.situacao)) + dado("Distribuição", App.data(p.data_distribuicao)) +
      dado("Valor da causa", App.moeda(p.valor_causa)) +
      dado("Partes envolvidas", App.esc(p.partes_envolvidas), true) + dado("Observações", App.esc(p.observacoes), true) + "</dl>";
    if (App.pode("processos.editar") || App.pode("processos.excluir")) {
      html += '<div class="acoes-fim">' +
        (App.pode("processos.excluir") ? '<button class="btn btn--perigo" id="btnExcluir">Excluir processo</button>' : "") +
        (App.pode("processos.editar") ? '<button class="btn btn--primario" id="btnEditar">Editar dados</button>' : "") + "</div>";
    }
    $("conteudoAba").innerHTML = html;

    if ($("btnEditar")) $("btnEditar").addEventListener("click", () => abrirForm(detalhe));
    if ($("btnExcluir")) $("btnExcluir").addEventListener("click", async () => {
      const ok = await App.confirmar("Excluir o processo " + detalhe.numero_cnj + "? As movimentações, prazos e documentos dele também serão removidos. Uma cópia fica guardada na auditoria.", { titulo: "Excluir processo", botao: "Excluir", perigo: true });
      if (!ok) return;
      try {
        const r = await App.api("processos.php?id=" + detalhe.id, { metodo: "DELETE" });
        App.fecharModal("modalDetalhe");
        App.toast(r.mensagem, "sucesso");
        carregar(1);
      } catch (e) { App.toast(e.message, "erro"); }
    });
  }

  function abaMovimentacoes() {
    const p = detalhe;
    let html = "";
    // O estagiário também registra movimentação: cada uma entra como evento novo
    if (App.pode("movimentacoes.registrar")) {
      html += '<form class="bloco-form" id="formMov" novalidate><h3>Registrar movimentação</h3><div class="form-grid">' +
        '<div class="campo"><label for="mTipo">Tipo *</label><select id="mTipo" required></select></div>' +
        '<div class="campo"><label for="mFase">Mudar a fase para</label><select id="mFase"></select></div>' +
        '<div class="campo"><label for="mData">Data</label><input type="date" id="mData"></div>' +
        '<div class="campo"><label for="mHora">Hora</label><input type="time" id="mHora"></div>' +
        '<div class="campo campo--cheio"><label for="mDescricao">Descrição *</label><textarea id="mDescricao" maxlength="5000" required></textarea>' +
        '<span class="ajuda">O registro entra no histórico com o seu nome. Depois de salvo, ele não pode ser editado.</span></div></div>' +
        '<div class="acoes-fim"><button type="submit" class="btn btn--primario">Registrar</button></div></form>';
    }
    html += p.movimentacoes.length
      ? '<ul class="linha-do-tempo">' + p.movimentacoes.map((m) =>
          '<li><div class="quando">' + App.dataHora(m.data_hora) + " · " + App.esc(m.usuario_nome) + " · " + App.etiqueta(m.tipo, "") + "</div>" +
          '<div class="texto">' + App.esc(m.descricao) + "</div>" +
          (m.fase_nova ? '<div class="quando">Fase: ' + App.esc(m.fase_anterior || "—") + " → " + App.esc(m.fase_nova) + "</div>" : "") +
          (App.pode("movimentacoes.excluir") ? '<button class="btn btn--texto btn--pequeno" data-excluir-mov="' + m.id + '">Excluir</button>' : "") + "</li>").join("") + "</ul>"
      : App.estadoVazio("Nenhuma movimentação encontrada");
    $("conteudoAba").innerHTML = html;

    if ($("formMov")) {
      App.preencherSelect("mTipo", L.tiposMovimentacao);
      App.preencherSelect("mFase", L.fases, "Manter a fase atual (" + p.fase + ")");
      $("mData").value = App.hoje();
      $("mHora").value = App.agoraHora();
      $("formMov").addEventListener("submit", async (e) => {
        e.preventDefault();
        const botao = e.target.querySelector("button[type=submit]");
        botao.disabled = true;
        try {
          await App.api("movimentacoes.php", { metodo: "POST", corpo: {
            processo_id: p.id, tipo: $("mTipo").value, descricao: $("mDescricao").value,
            data: $("mData").value, hora: $("mHora").value, fase_nova: $("mFase").value,
          } });
          App.toast("Movimentação registrada.", "sucesso");
          await abrirDetalhe(p.id, "movimentacoes");
          carregar(paginaAtual);
        } catch (err) { App.erroNoForm($("formMov"), err.message); botao.disabled = false; }
      });
    }
    document.querySelectorAll("[data-excluir-mov]").forEach((b) => b.addEventListener("click", async () => {
      if (!(await App.confirmar("Excluir esta movimentação? A exclusão fica registrada na auditoria.", { titulo: "Excluir movimentação", botao: "Excluir", perigo: true }))) return;
      try {
        await App.api("movimentacoes.php?id=" + b.dataset.excluirMov, { metodo: "DELETE" });
        App.toast("Movimentação excluída.", "sucesso");
        abrirDetalhe(p.id, "movimentacoes");
      } catch (e) { App.toast(e.message, "erro"); }
    }));
  }

  function abaPrazos() {
    const lista = detalhe.prazos;
    $("conteudoAba").innerHTML = lista.length
      ? '<ul class="lista-simples">' + lista.map((z) => "<li><div><strong>" + App.esc(z.titulo) + '</strong><div class="secundario">Responsável: ' + App.esc(z.responsavel_nome) + "</div></div><div>" + App.etiqueta(z.status) + '<div class="secundario">' + App.data(z.data_vencimento) + "</div></div></li>").join("") + "</ul>" +
        '<p class="ajuda topo-ajuda"><a href="../prazos/index.html?processo_id=' + detalhe.id + '">Abrir na tela de prazos</a></p>'
      : App.estadoVazio("Nenhum prazo registrado", "Os prazos deste processo aparecem aqui.");
  }

  function abaDocumentos() {
    const lista = detalhe.documentos;
    let html = "";
    if (App.pode("documentos.enviar")) {
      html += '<form class="bloco-form" id="formDoc" novalidate><h3>Enviar documento</h3><div class="form-grid">' +
        '<div class="campo"><label for="dNome">Nome *</label><input type="text" id="dNome" maxlength="200" required></div>' +
        '<div class="campo"><label for="dTipo">Tipo *</label><select id="dTipo" required></select></div>' +
        '<div class="campo campo--cheio"><label for="dArquivo">Arquivo *</label><input type="file" id="dArquivo" required><span class="ajuda">Até 10 MB. PDF, Word, Excel, imagens e texto.</span></div></div>' +
        '<div class="acoes-fim"><button type="submit" class="btn btn--primario">Enviar</button></div></form>';
    }
    html += lista.length
      ? '<div class="tabela-rolagem"><table class="tabela"><thead><tr><th>Documento</th><th>Tipo</th><th>Enviado por</th><th>Data</th><th></th></tr></thead><tbody>' +
        lista.map((d) => "<tr><td>" + App.esc(d.nome) + '<div class="ajuda">' + App.esc(d.arquivo_nome) + " · " + App.tamanho(d.tamanho) + "</div></td><td>" + App.esc(d.tipo) + "</td><td>" + App.esc(d.enviado_por_nome) + "</td><td>" + App.data(d.criado_em) +
          '</td><td class="col-acoes"><button class="btn btn--secundario btn--pequeno" data-baixar="' + d.id + '">Baixar</button></td></tr>').join("") + "</tbody></table></div>"
      : App.estadoVazio("Nenhum documento anexado");
    $("conteudoAba").innerHTML = html;

    if ($("formDoc")) {
      App.preencherSelect("dTipo", L.tiposDocumento);
      $("formDoc").addEventListener("submit", async (e) => {
        e.preventDefault();
        const arquivo = $("dArquivo").files[0];
        if (!arquivo || arquivo.size > 10 * 1024 * 1024) {
          App.erroNoForm($("formDoc"), arquivo ? "O arquivo deve ter no máximo 10 MB." : "Selecione um arquivo.");
          return;
        }
        const f = new FormData();
        f.append("nome", $("dNome").value); f.append("tipo", $("dTipo").value); f.append("processo_id", detalhe.id);
        f.append("arquivo", arquivo);
        const botao = e.target.querySelector("button[type=submit]");
        botao.disabled = true;
        try {
          await App.api("documentos.php", { metodo: "POST", formData: f });
          App.toast("Documento enviado.", "sucesso");
          abrirDetalhe(detalhe.id, "documentos");
        } catch (err) { App.erroNoForm($("formDoc"), err.message); botao.disabled = false; }
      });
    }
    document.querySelectorAll("[data-baixar]").forEach((b) => b.addEventListener("click", () => App.baixar("documentos.php?download=" + b.dataset.baixar)));
  }

  await carregar(1);
  // link direto para um processo (ex.: vindo do painel): ?id=12
  if (params.get("id")) abrirDetalhe(Number(params.get("id")));
})().catch((e) => App.toast(e.message, "erro"));
