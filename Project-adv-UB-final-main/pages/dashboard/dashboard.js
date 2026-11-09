// Painel: todos os números vêm de dashboard.php (dados reais do banco)
(async function () {
  await App.iniciar({ titulo: "Painel" });
  App.avisoSemAcesso();

  const u = App.estado.usuario;
  document.getElementById("saudacao").textContent = "Olá, " + u.nome.split(" ")[0] + ". Veja como está o escritório hoje.";

  const d = await App.api("dashboard.php");
  const pref = App.estado.preferencias;
  const $ = (id) => document.getElementById(id);

  // ----- alertas de prazos e audiências (podem ser desligados em Configurações) -----
  const alertas = [];
  if (pref.alertaPrazosAtivo && d.prazos) {
    if (d.prazos.vencidos > 0) alertas.push('<div class="aviso aviso--perigo">' + d.prazos.vencidos + (d.prazos.vencidos === 1 ? " prazo vencido." : " prazos vencidos.") + ' <a href="../prazos/index.html?alerta=vencidos">Ver prazos</a></div>');
    if (d.prazos.proximos > 0) alertas.push('<div class="aviso aviso--atencao">' + d.prazos.proximos + (d.prazos.proximos === 1 ? " prazo vence" : " prazos vencem") + " nos próximos " + d.prazos.dias + ' dias. <a href="../prazos/index.html?alerta=proximos">Ver prazos</a></div>');
  }
  if (pref.alertaAudienciasAtivo && d.audiencias && d.audiencias.proximas > 0) {
    alertas.push('<div class="aviso aviso--info">' + d.audiencias.proximas + (d.audiencias.proximas === 1 ? " audiência marcada" : " audiências marcadas") + " nos próximos " + d.audiencias.dias + ' dias. <a href="../audiencias/index.html">Ver audiências</a></div>');
  }
  $("alertas").innerHTML = alertas.join("");

  // ----- indicadores -----
  const kpi = (rotulo, valor, cor, dica, link) =>
    "<" + (link ? 'a href="' + link + '"' : "div") + ' class="kpi kpi--' + cor + '"><div class="kpi__rotulo">' + rotulo + '</div><div class="kpi__valor">' + valor + '</div><div class="kpi__dica">' + dica + "</div></" + (link ? "a" : "div") + ">";
  const cards = [];
  if (d.processos) {
    cards.push(kpi("Processos ativos", d.processos.ativos, "verde", "de " + d.processos.total + " cadastrados", "../processos/index.html"));
    cards.push(kpi("Processos arquivados", d.processos.arquivados, "", "encerrados", "../processos/index.html?situacao=Arquivado"));
  }
  if (d.prazos) {
    cards.push(kpi("Prazos próximos", d.prazos.proximos, "amarelo", "nos próximos " + d.prazos.dias + " dias", "../prazos/index.html?alerta=proximos"));
    cards.push(kpi("Prazos vencidos", d.prazos.vencidos, "vermelho", "ainda pendentes", "../prazos/index.html?alerta=vencidos"));
  }
  if (d.audiencias) cards.push(kpi("Audiências hoje", d.audiencias.hoje, "azul", d.audiencias.proximas + " nos próximos " + d.audiencias.dias + " dias", "../audiencias/index.html"));
  if (d.clientes) cards.push(kpi("Clientes", d.clientes.total, "", "cadastrados", "../clientes/index.html"));
  $("kpis").innerHTML = cards.length ? cards.join("") : App.estadoVazio("Nada para mostrar", "Seu perfil não tem acesso a indicadores.");

  // ----- processos por situação -----
  if (d.processos) {
    $("cardDistribuicao").hidden = false;
    const total = d.processos.total;
    $("distribuicao").innerHTML = total
      ? '<div class="barras">' + d.distribuicao.map((i) => {
          const pct = Math.round((i.total / total) * 100);
          return '<div><div class="barra__linha"><span>' + App.esc(i.situacao) + "</span><span>" + i.total + " (" + pct + '%)</span></div><div class="barra__trilho"><div class="barra__valor" data-pct="' + pct + '"></div></div></div>';
        }).join("") + "</div>"
      : App.estadoVazio("Nenhum processo cadastrado");
    document.querySelectorAll(".barra__valor").forEach((b) => { b.style.width = b.dataset.pct + "%"; });

    $("cardMovimentacoes").hidden = false;
    $("movimentacoes").innerHTML = d.movimentacoesRecentes.length
      ? '<ul class="lista-simples">' + d.movimentacoesRecentes.map((m) =>
          '<li><div><a href="../processos/index.html?id=' + m.processo_id + '">' + App.esc(m.numero_cnj) + "</a><div>" + App.esc(m.descricao.length > 110 ? m.descricao.slice(0, 110) + "…" : m.descricao) + '</div><div class="secundario">' + App.esc(m.usuario_nome) + "</div></div><div class=\"secundario\">" + App.dataHora(m.data_hora) + "</div></li>").join("") + "</ul>"
      : App.estadoVazio("Nenhuma movimentação encontrada");
  }

  // ----- prazos -----
  if (d.prazos) {
    $("cardPrazos").hidden = false;
    $("prazosProximos").innerHTML = d.prazosProximos.length
      ? '<ul class="lista-simples">' + d.prazosProximos.map((p) =>
          "<li><div><strong>" + App.esc(p.titulo) + '</strong><div class="secundario">' + App.esc(p.numero_cnj) + " · " + App.esc(p.responsavel_nome) + "</div></div><div>" + App.etiqueta(Number(p.vencido) ? "vencido" : "proximo") + '<div class="secundario">' + App.data(p.data_vencimento) + "</div></div></li>").join("") + "</ul>"
      : App.estadoVazio("Nenhum prazo registrado", "Não há prazos vencidos nem próximos do vencimento.");
  }

  // ----- audiências -----
  if (d.audiencias) {
    $("cardAudiencias").hidden = false;
    $("audiencias").innerHTML = d.audienciasProximas.length
      ? '<ul class="lista-simples">' + d.audienciasProximas.map((a) =>
          "<li><div><strong>" + App.esc(a.tipo) + '</strong><div class="secundario">' + App.esc(a.numero_cnj || "Sem processo") + " · " + App.esc(a.local_vara) + '</div></div><div class="secundario">' + App.dataHora(a.data_hora) + "</div></li>").join("") + "</ul>"
      : App.estadoVazio("Nenhuma audiência marcada");
  }

  // ----- atividade dos usuários (só master) -----
  if (d.atividades) {
    $("cardAtividades").hidden = false;
    $("atividadesRecentes").innerHTML = d.atividades.recentes.length
      ? '<ul class="lista-simples">' + d.atividades.recentes.map((a) =>
          "<li><div>" + App.esc(a.descricao) + '<div class="secundario">' + App.esc(a.usuario_nome) + '</div></div><div class="secundario">' + App.dataHora(a.criado_em) + "</div></li>").join("") + "</ul>"
      : App.estadoVazio("Nenhuma atividade registrada");
    $("atividadesPorUsuario").innerHTML = d.atividades.porUsuario.length
      ? '<ul class="lista-simples">' + d.atividades.porUsuario.map((a) => "<li><span>" + App.esc(a.usuario_nome) + "</span><strong>" + a.total + "</strong></li>").join("") + "</ul>"
      : App.estadoVazio("Nenhuma atividade registrada");
  }
})().catch((e) => App.toast(e.message, "erro"));
