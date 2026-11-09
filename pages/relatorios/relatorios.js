// Relatórios. A consulta e o CSV vêm de relatorios.php, que confere as permissões.
(async function () {
  await App.iniciar({ titulo: "Relatórios", permissao: "relatorios.ver" });
  const L = App.estado.listas;
  const $ = (id) => document.getElementById(id);

  // cada relatório mostra só o que o usuário pode ver
  const TIPOS = [
    { valor: "processos", texto: "Processos", perm: "processos.ver", rotuloStatus: "Situação", status: L.situacoes, resp: "Advogado" },
    { valor: "clientes", texto: "Clientes", perm: "clientes.ver", rotuloStatus: "Situação", status: [{ valor: "ativo", texto: "Ativos" }, { valor: "inativo", texto: "Inativos" }], resp: "Cadastrado por" },
    { valor: "movimentacoes", texto: "Movimentações", perm: "processos.ver", rotuloStatus: "Tipo", status: L.tiposMovimentacao.concat(["Sistema"]), resp: "Responsável" },
    { valor: "prazos", texto: "Prazos", perm: "prazos.ver", rotuloStatus: "Situação", status: [{ valor: "vencido", texto: "Vencidos" }, { valor: "pendente", texto: "Pendentes" }, { valor: "cumprido", texto: "Cumpridos" }, { valor: "cancelado", texto: "Cancelados" }], resp: "Responsável" },
    { valor: "atividades", texto: "Atividades dos usuários", master: true, rotuloStatus: "Ação", status: [], resp: "Usuário" },
  ].filter((t) => (t.master ? App.ehMaster() : App.pode(t.perm)));

  if (!TIPOS.length) { $("formRelatorio").hidden = true; return; }
  App.preencherSelect("rTipo", TIPOS.map((t) => ({ valor: t.valor, texto: t.texto })));
  const usuarios = await App.carregarUsuarios();
  App.preencherSelect("rResp", usuarios.map((u) => ({ valor: u.id, texto: u.nome })), "Todos");

  let acoesAuditoria = null;
  async function ajustarFiltros() {
    const t = TIPOS.find((x) => x.valor === $("rTipo").value);
    $("rotuloStatus").textContent = t.rotuloStatus;
    $("rotuloResp").textContent = t.resp;
    let opcoes = t.status;
    if (t.valor === "atividades") {
      if (!acoesAuditoria) acoesAuditoria = (await App.api("auditoria.php?filtros=1")).acoes;
      opcoes = acoesAuditoria;
    }
    App.preencherSelect("rStatus", opcoes, "Todos");
  }
  $("rTipo").addEventListener("change", ajustarFiltros);
  await ajustarFiltros();

  const filtros = () => ({ tipo: $("rTipo").value, inicio: $("rInicio").value, fim: $("rFim").value, responsavel_id: $("rResp").value, status: $("rStatus").value });

  function formatar(coluna, valor) {
    if (valor === null || valor === undefined || valor === "") return "—";
    if (coluna.tipo === "data") return App.data(valor);
    if (coluna.tipo === "datahora") return App.dataHora(valor);
    if (coluna.chave === "cpf_cnpj") return App.cpfCnpj(valor);
    return App.esc(valor);
  }

  async function gerar(pagina) {
    $("tabela").innerHTML = '<tr><td class="carregando">Carregando...</td></tr>';
    try {
      const r = await App.api("relatorios.php" + App.query(Object.assign(filtros(), { pagina: pagina || 1 })));
      $("tituloRelatorio").textContent = TIPOS.find((t) => t.valor === r.tipo).texto;
      $("cabecalho").innerHTML = "<tr>" + r.colunas.map((c) => "<th>" + App.esc(c.rotulo) + "</th>").join("") + "</tr>";
      $("tabela").innerHTML = r.linhas.length
        ? r.linhas.map((l) => "<tr>" + r.colunas.map((c) => "<td>" + formatar(c, l[c.chave]) + "</td>").join("") + "</tr>").join("")
        : '<tr><td colspan="' + r.colunas.length + '">' + App.estadoVazio("Nenhum registro encontrado", "Ajuste os filtros e tente de novo.") + "</td></tr>";
      $("resumo").textContent = App.resumoPagina(r.paginacao, r.linhas.length);
      App.desenharPaginacao("paginacao", r.paginacao, gerar);
      $("btnCsv").disabled = false;
      $("btnImprimir").disabled = false;
    } catch (e) {
      $("tabela").innerHTML = '<tr><td><div class="erro-form">' + App.esc(e.message) + "</div></td></tr>";
    }
  }

  $("formRelatorio").addEventListener("submit", (e) => { e.preventDefault(); gerar(1); });
  $("btnCsv").addEventListener("click", () => App.baixar("relatorios.php" + App.query(Object.assign(filtros(), { formato: "csv" })), "relatorio.csv"));
  $("btnImprimir").addEventListener("click", () => window.print());
})().catch((e) => App.toast(e.message, "erro"));
