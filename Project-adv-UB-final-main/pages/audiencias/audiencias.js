// Tela de Audiências. Quem pode registrar cadastra; só o master edita e exclui.
(async function () {
  await App.iniciar({ titulo: "Audiências", permissao: "agenda.ver" });
  const L = App.estado.listas;
  const $ = (id) => document.getElementById(id);

  let paginaAtual = 1;
  let editandoId = null;
  let lista = [];

  App.preencherSelect("fStatus", L.statusAudiencia, "Todos");
  App.preencherSelect("aTipo", L.tiposAudiencia);
  App.preencherSelect("aStatus", L.statusAudiencia);
  const busca = App.buscaProcesso($("aProcesso"), $("aProcessoId"), $("listaProcessos"));
  if (App.pode("agenda.registrar")) $("btnNovo").hidden = false;

  async function carregar(pagina) {
    paginaAtual = pagina || 1;
    $("tabela").innerHTML = '<tr><td colspan="6" class="carregando">Carregando...</td></tr>';
    try {
      const r = await App.api("audiencias.php" + App.query({ pagina: paginaAtual, inicio: $("fInicio").value, fim: $("fFim").value, status: $("fStatus").value, vara: $("fVara").value.trim() }));
      lista = r.audiencias;
      $("tabela").innerHTML = lista.length
        ? lista.map((a) =>
            "<tr><td>" + App.dataHora(a.data_hora) + "</td><td>" + App.esc(a.tipo) + "</td><td>" +
            (a.processo_id ? '<a href="../processos/index.html?id=' + a.processo_id + '">' + App.esc(a.numero_cnj) + '</a><div class="ajuda">' + App.esc(a.cliente_nome) + "</div>" : "—") +
            "</td><td>" + App.esc(a.local_vara) + "</td><td>" + App.etiqueta(a.status) + '</td><td class="col-acoes">' +
            (App.pode("agenda.editar") ? '<button class="btn btn--texto btn--pequeno" data-editar="' + a.id + '">Editar</button>' : "") +
            (App.pode("agenda.excluir") ? '<button class="btn btn--texto btn--pequeno" data-excluir="' + a.id + '">Excluir</button>' : "") + "</td></tr>").join("")
        : '<tr><td colspan="6">' + App.estadoVazio("Nenhuma audiência marcada", "Quando houver audiências, elas aparecem aqui.") + "</td></tr>";
      $("resumo").textContent = App.resumoPagina(r.paginacao, lista.length);
      App.desenharPaginacao("paginacao", r.paginacao, carregar);
    } catch (e) {
      $("tabela").innerHTML = '<tr><td colspan="6"><div class="erro-form">' + App.esc(e.message) + "</div></td></tr>";
    }
  }

  $("formFiltros").addEventListener("submit", (e) => { e.preventDefault(); carregar(1); });
  $("btnLimpar").addEventListener("click", () => { $("formFiltros").reset(); carregar(1); });

  function abrirForm(a) {
    editandoId = a ? a.id : null;
    $("tituloForm").textContent = a ? "Editar audiência" : "Nova audiência";
    App.erroNoForm($("formAudiencia"), "");
    if (a && a.processo_id) busca.definir(a.processo_id, a.numero_cnj + " | " + a.cliente_nome); else busca.limpar();
    $("aData").value = a ? a.data_hora.slice(0, 10) : "";
    $("aHora").value = a ? a.data_hora.slice(11, 16) : "";
    $("aTipo").value = a ? a.tipo : L.tiposAudiencia[0];
    $("aStatus").value = a ? a.status : "Agendada";
    $("aLocal").value = a ? a.local_vara : "";
    $("aParte").value = a ? a.parte_adversa || "" : "";
    $("aObs").value = a ? a.observacoes || "" : "";
    App.abrirModal("modalAudiencia");
  }
  $("btnNovo").addEventListener("click", () => abrirForm(null));

  $("tabela").addEventListener("click", async (e) => {
    const b = e.target.closest("button");
    if (!b) return;
    if (b.dataset.editar) abrirForm(lista.find((x) => String(x.id) === b.dataset.editar));
    if (b.dataset.excluir && (await App.confirmar("Excluir esta audiência? A exclusão fica registrada na auditoria.", { titulo: "Excluir audiência", botao: "Excluir", perigo: true }))) {
      try { const r = await App.api("audiencias.php?id=" + b.dataset.excluir, { metodo: "DELETE" }); App.toast(r.mensagem, "sucesso"); carregar(paginaAtual); } catch (err) { App.toast(err.message, "erro"); }
    }
  });

  $("formAudiencia").addEventListener("submit", async (e) => {
    e.preventDefault();
    const corpo = { processo_id: $("aProcessoId").value, data: $("aData").value, hora: $("aHora").value, tipo: $("aTipo").value, status: $("aStatus").value, local_vara: $("aLocal").value, parte_adversa: $("aParte").value, observacoes: $("aObs").value };
    const botao = e.target.querySelector("button[type=submit]");
    botao.disabled = true;
    try {
      const r = await App.api("audiencias.php" + (editandoId ? "?id=" + editandoId : ""), { metodo: editandoId ? "PUT" : "POST", corpo });
      App.fecharModal("modalAudiencia"); App.toast(r.mensagem, "sucesso"); carregar(paginaAtual);
    } catch (err) { App.erroNoForm($("formAudiencia"), err.message); } finally { botao.disabled = false; }
  });

  carregar(1);
})().catch((e) => App.toast(e.message, "erro"));
