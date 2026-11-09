// Tela de Prazos. Cadastro e edição são do master; quem tiver a permissão marca como cumprido.
(async function () {
  await App.iniciar({ titulo: "Prazos", permissao: "prazos.ver" });
  const L = App.estado.listas;
  const $ = (id) => document.getElementById(id);

  let paginaAtual = 1;
  let editandoId = null;
  const params = new URLSearchParams(location.search);
  const processoFiltro = params.get("processo_id") || "";

  App.preencherSelect("fStatus", L.statusPrazo.map((s) => ({ valor: s, texto: s.charAt(0).toUpperCase() + s.slice(1) })), "Todos");
  App.preencherSelect("zStatus", L.statusPrazo.map((s) => ({ valor: s, texto: s.charAt(0).toUpperCase() + s.slice(1) })));
  if (params.get("alerta")) $("fAlerta").value = params.get("alerta");
  if (App.pode("prazos.criar")) $("btnNovo").hidden = false;

  const usuarios = await App.carregarUsuarios();
  App.preencherSelect("fResp", usuarios.map((u) => ({ valor: u.id, texto: u.nome })), "Todos");
  App.preencherSelect("zResp", usuarios.map((u) => ({ valor: u.id, texto: u.nome })), "Selecione");
  const busca = App.buscaProcesso($("zProcesso"), $("zProcessoId"), $("listaProcessos"));

  async function carregar(pagina) {
    paginaAtual = pagina || 1;
    $("tabela").innerHTML = '<tr><td colspan="6" class="carregando">Carregando...</td></tr>';
    try {
      const r = await App.api("prazos.php" + App.query({
        pagina: paginaAtual, alerta: $("fAlerta").value, status: $("fStatus").value, responsavel_id: $("fResp").value,
        inicio: $("fInicio").value, fim: $("fFim").value, processo_id: processoFiltro,
      }));
      window.prazosCarregados = r.prazos;
      $("tabela").innerHTML = r.prazos.length
        ? r.prazos.map((z) => {
            const situacao = z.status === "pendente" && z.alerta !== "normal" ? App.etiqueta(z.alerta) : App.etiqueta(z.status);
            let acoes = "";
            if (z.status === "pendente" && App.pode("prazos.concluir")) acoes += '<button class="btn btn--secundario btn--pequeno" data-concluir="' + z.id + '">Concluir</button> ';
            if (z.status !== "pendente" && App.pode("prazos.editar")) acoes += '<button class="btn btn--texto btn--pequeno" data-reabrir="' + z.id + '">Reabrir</button> ';
            if (App.pode("prazos.editar")) acoes += '<button class="btn btn--texto btn--pequeno" data-editar="' + z.id + '">Editar</button> ';
            if (App.pode("prazos.excluir")) acoes += '<button class="btn btn--texto btn--pequeno" data-excluir="' + z.id + '">Excluir</button>';
            return "<tr><td>" + App.data(z.data_vencimento) + '</td><td class="col-longa"><strong>' + App.esc(z.titulo) + "</strong>" + (z.descricao ? '<div class="ajuda">' + App.esc(z.descricao) + "</div>" : "") +
              '</td><td><a href="../processos/index.html?id=' + z.processo_id + '">' + App.esc(z.numero_cnj) + '</a><div class="ajuda">' + App.esc(z.cliente_nome) + "</div></td><td>" + App.esc(z.responsavel_nome) + "</td><td>" + situacao + '</td><td class="col-acoes">' + acoes + "</td></tr>";
          }).join("")
        : '<tr><td colspan="6">' + App.estadoVazio("Nenhum prazo registrado", "Quando houver prazos, eles aparecem aqui.") + "</td></tr>";
      $("resumo").textContent = App.resumoPagina(r.paginacao, r.prazos.length);
      App.desenharPaginacao("paginacao", r.paginacao, carregar);
    } catch (e) {
      $("tabela").innerHTML = '<tr><td colspan="6"><div class="erro-form">' + App.esc(e.message) + "</div></td></tr>";
    }
  }

  $("formFiltros").addEventListener("submit", (e) => { e.preventDefault(); carregar(1); });
  $("btnLimpar").addEventListener("click", () => { $("formFiltros").reset(); carregar(1); });

  async function acao(id, url, metodo, msgConfirma, opcoes) {
    if (msgConfirma && !(await App.confirmar(msgConfirma, opcoes))) return;
    try {
      const r = await App.api("prazos.php?id=" + id + url, { metodo });
      App.toast(r.mensagem, "sucesso");
      carregar(paginaAtual);
    } catch (e) { App.toast(e.message, "erro"); }
  }

  $("tabela").addEventListener("click", (e) => {
    const b = e.target.closest("button");
    if (!b) return;
    if (b.dataset.concluir) acao(b.dataset.concluir, "&acao=concluir", "PUT", "Marcar este prazo como cumprido?", { titulo: "Concluir prazo", botao: "Concluir" });
    else if (b.dataset.reabrir) acao(b.dataset.reabrir, "&acao=reabrir", "PUT");
    else if (b.dataset.excluir) acao(b.dataset.excluir, "", "DELETE", "Excluir este prazo? A exclusão fica registrada na auditoria.", { titulo: "Excluir prazo", botao: "Excluir", perigo: true });
    else if (b.dataset.editar) abrirForm(window.prazosCarregados.find((z) => String(z.id) === b.dataset.editar));
  });

  function abrirForm(z) {
    editandoId = z ? z.id : null;
    $("tituloForm").textContent = z ? "Editar prazo" : "Novo prazo";
    App.erroNoForm($("formPrazo"), "");
    $("campoStatus").hidden = !z;
    if (z) {
      busca.definir(z.processo_id, z.numero_cnj + " | " + z.cliente_nome);
      $("zStatus").value = z.status;
    } else busca.limpar();
    $("zTitulo").value = z ? z.titulo : "";
    $("zData").value = z ? z.data_vencimento : "";
    $("zResp").value = z ? z.responsavel_id : "";
    $("zDescricao").value = z ? z.descricao || "" : "";
    App.abrirModal("modalPrazo");
  }
  $("btnNovo").addEventListener("click", () => abrirForm(null));

  $("formPrazo").addEventListener("submit", async (e) => {
    e.preventDefault();
    if (!$("zProcessoId").value) return App.erroNoForm($("formPrazo"), "Escolha um processo da lista.");
    const corpo = { processo_id: $("zProcessoId").value, titulo: $("zTitulo").value, data_vencimento: $("zData").value, responsavel_id: $("zResp").value, descricao: $("zDescricao").value };
    if (editandoId) corpo.status = $("zStatus").value;
    const botao = e.target.querySelector("button[type=submit]");
    botao.disabled = true;
    try {
      const r = await App.api("prazos.php" + (editandoId ? "?id=" + editandoId : ""), { metodo: editandoId ? "PUT" : "POST", corpo });
      App.fecharModal("modalPrazo"); App.toast(r.mensagem, "sucesso"); carregar(paginaAtual);
    } catch (err) { App.erroNoForm($("formPrazo"), err.message); } finally { botao.disabled = false; }
  });

  carregar(1);
})().catch((e) => App.toast(e.message, "erro"));
