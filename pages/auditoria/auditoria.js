// Consulta da auditoria (só leitura, só master)
(async function () {
  await App.iniciar({ titulo: "Auditoria", somenteMaster: true });
  const $ = (id) => document.getElementById(id);
  let paginaAtual = 1;

  const f = await App.api("auditoria.php?filtros=1");
  App.preencherSelect("fUsuario", f.usuarios.map((u) => ({ valor: u.usuario_id, texto: u.usuario_nome })), "Todos");
  App.preencherSelect("fAcao", f.acoes, "Todas");
  App.preencherSelect("fEntidade", f.entidades, "Todos");

  const COR_ACAO = { criar: "verde", editar: "azul", excluir: "vermelha", movimentar: "verde", registrar: "verde", login_falha: "amarela", login_bloqueio: "vermelha", acesso_negado: "vermelha", recuperacao_senha: "amarela", senha_redefinida: "azul", exportar: "azul", baixar: "azul" };

  async function carregar(pagina) {
    paginaAtual = pagina || 1;
    $("tabela").innerHTML = '<tr><td colspan="7" class="carregando">Carregando...</td></tr>';
    try {
      const r = await App.api("auditoria.php" + App.query({
        pagina: paginaAtual, usuario_id: $("fUsuario").value, acao: $("fAcao").value, entidade: $("fEntidade").value,
        inicio: $("fInicio").value, fim: $("fFim").value, q: $("fBusca").value.trim(), por_pagina: 25,
      }));
      $("tabela").innerHTML = r.registros.length
        ? r.registros.map((a) =>
            "<tr><td>" + App.dataHora(a.criado_em) + "</td><td>" + App.esc(a.usuario_nome) + "</td><td>" + App.etiqueta(a.acao, COR_ACAO[a.acao] || "") + "</td><td>" + App.esc(a.entidade) + (a.entidade_id ? " #" + a.entidade_id : "") +
            '</td><td class="col-longa">' + App.esc(a.descricao) + "</td><td>" + App.esc(a.ip || "—") + '</td><td class="col-acoes">' +
            (Number(a.tem_dados) ? '<button class="btn btn--secundario btn--pequeno" data-ver="' + a.id + '">Detalhes</button>' : "") + "</td></tr>").join("")
        : '<tr><td colspan="7">' + App.estadoVazio("Nenhum registro encontrado", "Ajuste os filtros para ver mais resultados.") + "</td></tr>";
      $("resumo").textContent = App.resumoPagina(r.paginacao, r.registros.length);
      App.desenharPaginacao("paginacao", r.paginacao, carregar);
    } catch (e) {
      $("tabela").innerHTML = '<tr><td colspan="7"><div class="erro-form">' + App.esc(e.message) + "</div></td></tr>";
    }
  }

  $("formFiltros").addEventListener("submit", (e) => { e.preventDefault(); carregar(1); });
  $("btnLimpar").addEventListener("click", () => { $("formFiltros").reset(); carregar(1); });

  // Mostra os dados de antes e depois lado a lado
  const valor = (v) => (v !== null && typeof v === "object" ? JSON.stringify(v) : v === null || v === undefined ? "—" : String(v));
  $("tabela").addEventListener("click", async (e) => {
    const b = e.target.closest("[data-ver]");
    if (!b) return;
    try {
      const reg = (await App.api("auditoria.php?id=" + b.dataset.ver)).registro;
      const antes = reg.dados_antes || {}, depois = reg.dados_depois || {};
      const campos = Array.from(new Set(Object.keys(antes).concat(Object.keys(depois))));
      $("tituloDetalhe").textContent = reg.acao + " · " + reg.entidade + (reg.entidade_id ? " #" + reg.entidade_id : "");
      $("corpoDetalhe").innerHTML = '<p class="ajuda">' + App.esc(reg.descricao) + " Feito por " + App.esc(reg.usuario_nome) + " em " + App.dataHora(reg.criado_em) + '.</p><div class="tabela-rolagem topo-ajuda"><table class="diff"><thead><tr><th>Campo</th><th>Antes</th><th>Depois</th></tr></thead><tbody>' +
        campos.map((c) => "<tr><td>" + App.esc(c) + "</td><td>" + App.esc(valor(antes[c])) + "</td><td>" + App.esc(valor(depois[c])) + "</td></tr>").join("") + "</tbody></table></div>" +
        (reg.user_agent ? '<p class="ajuda topo-ajuda">Navegador: ' + App.esc(reg.user_agent) + "</p>" : "");
      App.abrirModal("modalDetalhe");
    } catch (err) { App.toast(err.message, "erro"); }
  });

  carregar(1);
})().catch((e) => App.toast(e.message, "erro"));
