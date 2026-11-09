// Agenda em formato de calendário mensal. Mostra compromissos, audiências e prazos.
(async function () {
  await App.iniciar({ titulo: "Agenda", permissao: "agenda.ver" });
  const L = App.estado.listas;
  const $ = (id) => document.getElementById(id);
  const MESES = ["janeiro", "fevereiro", "março", "abril", "maio", "junho", "julho", "agosto", "setembro", "outubro", "novembro", "dezembro"];
  const SEMANA = ["Dom", "Seg", "Ter", "Qua", "Qui", "Sex", "Sáb"];
  const doisDig = (n) => String(n).padStart(2, "0");
  const iso = (d) => d.getFullYear() + "-" + doisDig(d.getMonth() + 1) + "-" + doisDig(d.getDate());

  let mes = new Date(); mes.setDate(1);
  let escolhido = App.hoje();
  let eventos = [];
  let editandoId = null;

  App.preencherSelect("kTipo", L.tiposCompromisso);
  const busca = App.buscaProcesso($("kProcesso"), $("kProcessoId"), $("listaProcessos"));
  if (App.pode("agenda.registrar")) $("btnNovo").hidden = false;

  async function carregarMes() {
    // o calendário mostra semanas completas, então busca do primeiro domingo ao último sábado exibidos
    const ini = new Date(mes); ini.setDate(1 - ini.getDay());
    const fim = new Date(mes.getFullYear(), mes.getMonth() + 1, 0); fim.setDate(fim.getDate() + (6 - fim.getDay()));
    $("tituloMes").textContent = MESES[mes.getMonth()] + " de " + mes.getFullYear();
    try {
      eventos = (await App.api("agenda.php" + App.query({ inicio: iso(ini), fim: iso(fim) }))).eventos;
    } catch (e) { App.toast(e.message, "erro"); eventos = []; }
    desenhar(ini, fim);
    listarDia();
  }

  function desenhar(ini, fim) {
    const porDia = {};
    eventos.forEach((ev) => { (porDia[ev.data] = porDia[ev.data] || []).push(ev); });
    let html = SEMANA.map((s) => '<div class="calendario__semana">' + s + "</div>").join("");
    for (let d = new Date(ini); d <= fim; d.setDate(d.getDate() + 1)) {
      const chave = iso(d);
      const lista = porDia[chave] || [];
      const classes = ["calendario__dia"];
      if (d.getMonth() !== mes.getMonth()) classes.push("calendario__dia--fora");
      if (chave === App.hoje()) classes.push("calendario__dia--hoje");
      if (chave === escolhido) classes.push("calendario__dia--escolhido");
      html += '<button type="button" class="' + classes.join(" ") + '" data-dia="' + chave + '" aria-label="Dia ' + d.getDate() + ", " + lista.length + ' eventos"><span class="calendario__numero">' + d.getDate() + "</span>" +
        lista.slice(0, 2).map((ev) => '<span class="evento evento--' + ev.origem + '">' + App.esc((ev.hora ? ev.hora + " " : "") + ev.titulo) + "</span>").join("") +
        (lista.length > 2 ? '<div class="evento-mais">+' + (lista.length - 2) + " mais</div>" : "") + "</button>";
    }
    $("calendario").innerHTML = html;
  }

  function listarDia() {
    $("tituloDia").textContent = "Eventos de " + App.data(escolhido);
    const lista = eventos.filter((e) => e.data === escolhido);
    $("listaDia").innerHTML = lista.length
      ? '<ul class="lista-simples">' + lista.map((ev) =>
          "<li><div><strong>" + App.esc(ev.titulo) + '</strong><div class="secundario">' + App.esc(ev.detalhe || "") + "</div></div><div>" + (ev.hora ? App.esc(ev.hora) + " " : "") +
          '<span class="etiqueta etiqueta--' + ({ prazo: "vermelha", audiencia: "azul", compromisso: "verde" })[ev.origem] + '">' + App.esc(ev.tipo) + "</span> " +
          (ev.origem === "compromisso" && App.pode("agenda.editar") ? '<button class="btn btn--texto btn--pequeno" data-editar="' + ev.id + '">Editar</button>' : "") +
          (ev.origem === "compromisso" && App.pode("agenda.excluir") ? '<button class="btn btn--texto btn--pequeno" data-excluir="' + ev.id + '">Excluir</button>' : "") +
          (ev.origem === "audiencia" ? '<a class="btn btn--texto btn--pequeno" href="../audiencias/index.html">Abrir</a>' : "") +
          (ev.origem === "prazo" ? '<a class="btn btn--texto btn--pequeno" href="../prazos/index.html">Abrir</a>' : "") + "</div></li>").join("") + "</ul>"
      : App.estadoVazio("Nenhum compromisso neste dia");
  }

  $("calendario").addEventListener("click", (e) => {
    const b = e.target.closest("[data-dia]");
    if (!b) return;
    escolhido = b.dataset.dia;
    document.querySelectorAll(".calendario__dia--escolhido").forEach((x) => x.classList.remove("calendario__dia--escolhido"));
    b.classList.add("calendario__dia--escolhido");
    listarDia();
  });
  $("btnAnterior").addEventListener("click", () => { mes.setMonth(mes.getMonth() - 1); carregarMes(); });
  $("btnProximo").addEventListener("click", () => { mes.setMonth(mes.getMonth() + 1); carregarMes(); });
  $("btnHoje").addEventListener("click", () => { mes = new Date(); mes.setDate(1); escolhido = App.hoje(); carregarMes(); });

  // ----- formulário de compromisso -----
  function abrirForm(ev) {
    editandoId = ev ? ev.id : null;
    $("tituloForm").textContent = ev ? "Editar compromisso" : "Novo compromisso";
    App.erroNoForm($("formCompromisso"), "");
    $("kTitulo").value = ev ? ev.titulo : "";
    $("kTipo").value = ev ? ev.tipo : L.tiposCompromisso[0];
    $("kData").value = ev ? ev.data : escolhido;
    $("kHora").value = ev && ev.hora ? ev.hora : "";
    $("kDescricao").value = ev && ev.detalhe ? ev.detalhe : "";
    if (ev && ev.processo_id) busca.definir(ev.processo_id, "Processo vinculado (#" + ev.processo_id + ")"); else busca.limpar();
    App.abrirModal("modalCompromisso");
  }
  $("btnNovo").addEventListener("click", () => abrirForm(null));

  $("listaDia").addEventListener("click", async (e) => {
    const b = e.target.closest("button");
    if (!b) return;
    if (b.dataset.editar) abrirForm(eventos.find((x) => x.origem === "compromisso" && String(x.id) === b.dataset.editar));
    if (b.dataset.excluir && (await App.confirmar("Excluir este compromisso?", { titulo: "Excluir compromisso", botao: "Excluir", perigo: true }))) {
      try { const r = await App.api("agenda.php?id=" + b.dataset.excluir, { metodo: "DELETE" }); App.toast(r.mensagem, "sucesso"); carregarMes(); } catch (err) { App.toast(err.message, "erro"); }
    }
  });

  $("formCompromisso").addEventListener("submit", async (e) => {
    e.preventDefault();
    const corpo = { titulo: $("kTitulo").value, tipo: $("kTipo").value, data: $("kData").value, hora: $("kHora").value, processo_id: $("kProcessoId").value, descricao: $("kDescricao").value };
    const botao = e.target.querySelector("button[type=submit]");
    botao.disabled = true;
    try {
      const r = await App.api("agenda.php" + (editandoId ? "?id=" + editandoId : ""), { metodo: editandoId ? "PUT" : "POST", corpo });
      App.fecharModal("modalCompromisso"); App.toast(r.mensagem, "sucesso");
      escolhido = corpo.data;
      const d = new Date(corpo.data + "T00:00:00"); mes = new Date(d.getFullYear(), d.getMonth(), 1);
      carregarMes();
    } catch (err) { App.erroNoForm($("formCompromisso"), err.message); } finally { botao.disabled = false; }
  });

  carregarMes();
})().catch((e) => App.toast(e.message, "erro"));
