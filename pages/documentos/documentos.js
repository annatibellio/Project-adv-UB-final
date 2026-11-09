// Tela de Documentos. Os arquivos são baixados pelo PHP, que confere a permissão de cada um.
(async function () {
  await App.iniciar({ titulo: "Documentos", permissao: "documentos.ver" });
  const L = App.estado.listas;
  const $ = (id) => document.getElementById(id);

  let paginaAtual = 1;
  let editandoId = null;
  let lista = [];

  App.preencherSelect("fTipo", L.tiposDocumento, "Todos os tipos");
  App.preencherSelect("dTipo", L.tiposDocumento);
  const busca = App.buscaProcesso($("dProcesso"), $("dProcessoId"), $("listaProcessos"));
  if (App.pode("documentos.enviar")) $("btnNovo").hidden = false;
  // só quem acessa documentos restritos pode criar um
  $("campoNivel").hidden = !App.pode("documentos.restritos");

  async function carregar(pagina) {
    paginaAtual = pagina || 1;
    $("tabela").innerHTML = '<tr><td colspan="6" class="carregando">Carregando...</td></tr>';
    try {
      const r = await App.api("documentos.php" + App.query({ pagina: paginaAtual, q: $("fBusca").value.trim(), tipo: $("fTipo").value }));
      lista = r.documentos;
      $("tabela").innerHTML = lista.length
        ? lista.map((d) =>
            '<tr><td class="col-longa"><strong>' + App.esc(d.nome) + "</strong> " + (d.nivel_acesso === "restrito" ? App.etiqueta("restrito") : "") + '<div class="ajuda">' + App.esc(d.arquivo_nome) + " · " + App.tamanho(d.tamanho) + "</div></td><td>" + App.esc(d.tipo) + "</td><td>" +
            (d.processo_id ? '<a href="../processos/index.html?id=' + d.processo_id + '">' + App.esc(d.numero_cnj) + "</a>" : "") + (d.cliente_nome ? '<div class="ajuda">' + App.esc(d.cliente_nome) + "</div>" : "") + (!d.processo_id && !d.cliente_nome ? "—" : "") +
            "</td><td>" + App.esc(d.enviado_por_nome) + "</td><td>" + App.dataHora(d.criado_em) + '</td><td class="col-acoes"><button class="btn btn--secundario btn--pequeno" data-baixar="' + d.id + '">Baixar</button>' +
            (App.pode("documentos.editar") ? ' <button class="btn btn--texto btn--pequeno" data-editar="' + d.id + '">Editar</button>' : "") +
            (App.pode("documentos.excluir") ? ' <button class="btn btn--texto btn--pequeno" data-excluir="' + d.id + '">Excluir</button>' : "") + "</td></tr>").join("")
        : '<tr><td colspan="6">' + App.estadoVazio("Nenhum documento encontrado", "Quando houver documentos, eles aparecem aqui.") + "</td></tr>";
      $("resumo").textContent = App.resumoPagina(r.paginacao, lista.length);
      App.desenharPaginacao("paginacao", r.paginacao, carregar);
    } catch (e) {
      $("tabela").innerHTML = '<tr><td colspan="6"><div class="erro-form">' + App.esc(e.message) + "</div></td></tr>";
    }
  }

  $("formFiltros").addEventListener("submit", (e) => { e.preventDefault(); carregar(1); });
  $("btnLimpar").addEventListener("click", () => { $("formFiltros").reset(); carregar(1); });

  async function carregarClientes() {
    try {
      const r = await App.api("clientes.php?opcoes=1");
      App.preencherSelect("dCliente", r.clientes.map((c) => ({ valor: c.id, texto: c.nome })), "Nenhum");
    } catch (e) { App.preencherSelect("dCliente", [], "Nenhum"); }  // sem permissão de ver clientes
  }

  async function abrirForm(d) {
    editandoId = d ? d.id : null;
    $("tituloForm").textContent = d ? "Editar documento" : "Enviar documento";
    $("campoArquivo").hidden = !!d;   // ao editar só mudam os dados, o arquivo continua o mesmo
    $("dArquivo").required = !d;
    $("dArquivo").disabled = !!d;
    App.erroNoForm($("formDoc"), "");
    await carregarClientes();
    $("dNome").value = d ? d.nome : "";
    $("dTipo").value = d ? d.tipo : L.tiposDocumento[0];
    $("dNivel").value = d ? d.nivel_acesso : "equipe";
    $("dCliente").value = d && d.cliente_id ? d.cliente_id : "";
    if (d && d.processo_id) busca.definir(d.processo_id, d.numero_cnj + (d.cliente_nome ? " | " + d.cliente_nome : "")); else busca.limpar();
    $("dArquivo").value = "";
    App.abrirModal("modalDoc");
  }
  $("btnNovo").addEventListener("click", () => abrirForm(null));

  $("tabela").addEventListener("click", async (e) => {
    const b = e.target.closest("button");
    if (!b) return;
    if (b.dataset.baixar) App.baixar("documentos.php?download=" + b.dataset.baixar);
    if (b.dataset.editar) abrirForm(lista.find((x) => String(x.id) === b.dataset.editar));
    if (b.dataset.excluir && (await App.confirmar("Excluir este documento e o arquivo? A exclusão fica registrada na auditoria.", { titulo: "Excluir documento", botao: "Excluir", perigo: true }))) {
      try { const r = await App.api("documentos.php?id=" + b.dataset.excluir, { metodo: "DELETE" }); App.toast(r.mensagem, "sucesso"); carregar(paginaAtual); } catch (err) { App.toast(err.message, "erro"); }
    }
  });

  $("formDoc").addEventListener("submit", async (e) => {
    e.preventDefault();
    const botao = e.target.querySelector("button[type=submit]");
    botao.disabled = true;
    try {
      let r;
      if (editandoId) {
        r = await App.api("documentos.php?id=" + editandoId, { metodo: "PUT", corpo: {
          nome: $("dNome").value, tipo: $("dTipo").value, processo_id: $("dProcessoId").value, cliente_id: $("dCliente").value, nivel_acesso: $("dNivel").value } });
      } else {
        const arquivo = $("dArquivo").files[0];
        if (!arquivo || arquivo.size > 10 * 1024 * 1024) {
          App.erroNoForm($("formDoc"), arquivo ? "O arquivo deve ter no máximo 10 MB." : "Selecione um arquivo.");
          return;
        }
        const f = new FormData();
        f.append("nome", $("dNome").value); f.append("tipo", $("dTipo").value); f.append("processo_id", $("dProcessoId").value);
        f.append("cliente_id", $("dCliente").value); f.append("nivel_acesso", $("campoNivel").hidden ? "equipe" : $("dNivel").value);
        f.append("arquivo", arquivo);
        r = await App.api("documentos.php", { metodo: "POST", formData: f });
      }
      App.fecharModal("modalDoc"); App.toast(r.mensagem, "sucesso"); carregar(paginaAtual);
    } catch (err) { App.erroNoForm($("formDoc"), err.message); } finally { botao.disabled = false; }
  });

  carregar(1);
})().catch((e) => App.toast(e.message, "erro"));
