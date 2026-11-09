// Menu lateral. Usa <app-sidebar current="processos"></app-sidebar> nas páginas.
// Os itens mudam conforme as permissões do usuário logado (App.estado.permissoes).
(function () {
  "use strict";

  const ICONES = {
    painel: '<rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/>',
    processos: '<rect x="2" y="7" width="20" height="14" rx="2"/><path d="M16 7V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v2"/>',
    clientes: '<path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
    prazos: '<circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/>',
    agenda: '<rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/>',
    audiencias: '<line x1="3" y1="22" x2="21" y2="22"/><line x1="6" y1="18" x2="6" y2="11"/><line x1="10" y1="18" x2="10" y2="11"/><line x1="14" y1="18" x2="14" y2="11"/><line x1="18" y1="18" x2="18" y2="11"/><polygon points="12 2 20 7 4 7"/>',
    documentos: '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/>',
    relatorios: '<line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/>',
    configuracoes: '<line x1="4" y1="21" x2="4" y2="14"/><line x1="4" y1="10" x2="4" y2="3"/><line x1="12" y1="21" x2="12" y2="12"/><line x1="12" y1="8" x2="12" y2="3"/><line x1="20" y1="21" x2="20" y2="16"/><line x1="20" y1="12" x2="20" y2="3"/><line x1="1" y1="14" x2="7" y2="14"/><line x1="9" y1="8" x2="15" y2="8"/><line x1="17" y1="16" x2="23" y2="16"/>',
    auditoria: '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>',
  };

  // permissao: só aparece se o usuário tiver; master: só para o administrador
  const ITENS = [
    { chave: "dashboard", rotulo: "Painel", icone: "painel" },
    { chave: "processos", rotulo: "Processos", icone: "processos", permissao: "processos.ver" },
    { chave: "clientes", rotulo: "Clientes", icone: "clientes", permissao: "clientes.ver" },
    { chave: "prazos", rotulo: "Prazos", icone: "prazos", permissao: "prazos.ver" },
    { chave: "agenda", rotulo: "Agenda", icone: "agenda", permissao: "agenda.ver" },
    { chave: "audiencias", rotulo: "Audiências", icone: "audiencias", permissao: "agenda.ver" },
    { chave: "documentos", rotulo: "Documentos", icone: "documentos", permissao: "documentos.ver" },
    { chave: "relatorios", rotulo: "Relatórios", icone: "relatorios", permissao: "relatorios.ver" },
    { chave: "auditoria", rotulo: "Auditoria", icone: "auditoria", master: true },
    { chave: "configuracoes", rotulo: "Configurações", icone: "configuracoes", master: true },
  ];

  const svg = (nome) => '<svg class="sidebar__icone" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + ICONES[nome] + "</svg>";

  class AppSidebar extends HTMLElement {
    connectedCallback() {
      // Enquanto a sessão não carrega, só reserva o espaço do menu
      this.innerHTML = '<div class="sidebar-shell"><aside class="sidebar"></aside></div>';
      window.App.pronto.then((dados) => { if (dados && dados.logado) this.montar(); }).catch(() => {});
    }

    montar() {
      const App = window.App;
      const atual = this.getAttribute("current") || "";
      const itens = ITENS.filter((i) => (i.master ? App.ehMaster() : !i.permissao || App.pode(i.permissao)));
      const links = itens.map((i) =>
        '<a class="sidebar__link' + (i.chave === atual ? " is-active" : "") + '" href="../' + i.chave + '/index.html"' + (i.chave === atual ? ' aria-current="page"' : "") + ">" + svg(i.icone) + "<span>" + i.rotulo + "</span></a>"
      ).join("");
      const u = App.estado.usuario;
      const perfil = App.estado.listas.perfis[u.perfil] || u.perfil;

      this.innerHTML =
        '<div class="sidebar-shell">' +
        '<div class="sidebar-barra"><button class="sidebar-toggle" type="button" aria-label="Abrir menu" aria-expanded="false" aria-controls="menu-lateral"><span></span><span></span><span></span></button>' +
        '<span class="sidebar-barra__titulo">' + App.esc(App.estado.escritorio.nome) + "</span></div>" +
        '<div class="sidebar-fundo" hidden></div>' +
        '<aside class="sidebar" id="menu-lateral" aria-label="Menu principal">' +
        '<div class="sidebar__topo"><div class="sidebar__marca"><img src="../../assets/images/logo.png" alt="" class="sidebar__logo"><div><strong>' + App.esc(App.estado.escritorio.nome) + "</strong><small>Gestão jurídica</small></div></div>" +
        '<button class="sidebar__fechar" type="button" aria-label="Fechar menu">&times;</button></div>' +
        '<nav class="sidebar__nav">' + links + "</nav>" +
        '<div class="sidebar__usuario"><div class="sidebar__usuario-nome" title="' + App.esc(u.email) + '">' + App.esc(u.nome) + "</div><div class=\"sidebar__usuario-perfil\">" + App.esc(perfil) + "</div>" +
        '<div class="sidebar__usuario-acoes"><button type="button" data-senha>Alterar senha</button><button type="button" data-sair>Sair</button></div></div>' +
        "</aside></div>";

      this.ligarEventos();
    }

    ligarEventos() {
      const App = window.App;
      const corpo = document.body;
      const concha = this.querySelector(".sidebar-shell");
      const botao = this.querySelector(".sidebar-toggle");
      const fundo = this.querySelector(".sidebar-fundo");
      const abrir = (aberto) => {
        concha.classList.toggle("aberto", aberto);
        fundo.hidden = !aberto;
        botao.setAttribute("aria-expanded", String(aberto));
        corpo.classList.toggle("sem-rolagem", aberto);
      };
      botao.addEventListener("click", () => abrir(!concha.classList.contains("aberto")));
      fundo.addEventListener("click", () => abrir(false));
      this.querySelector(".sidebar__fechar").addEventListener("click", () => abrir(false));
      document.addEventListener("keydown", (e) => { if (e.key === "Escape" && concha.classList.contains("aberto")) abrir(false); });
      window.matchMedia("(min-width: 901px)").addEventListener("change", (e) => { if (e.matches) abrir(false); });

      this.querySelector("[data-sair]").addEventListener("click", async () => {
        if (await App.confirmar("Deseja realmente sair do sistema?", { titulo: "Sair", botao: "Sair" })) App.sair();
      });
      this.querySelector("[data-senha]").addEventListener("click", () => this.abrirTrocaSenha());
    }

    // Janela para o próprio usuário trocar a senha
    abrirTrocaSenha() {
      const App = window.App;
      const fundo = document.createElement("div");
      fundo.className = "modal-fundo";
      fundo.hidden = true;
      fundo.innerHTML =
        '<div class="modal modal--pequeno"><form novalidate><div class="modal__cabecalho"><h2>Alterar senha</h2><button type="button" class="modal__fechar" data-fechar aria-label="Fechar">&times;</button></div>' +
        '<div class="modal__corpo"><div class="form-grid">' +
        '<div class="campo campo--cheio"><label for="sa-atual">Senha atual</label><input type="password" id="sa-atual" autocomplete="current-password"></div>' +
        '<div class="campo campo--cheio"><label for="sa-nova">Nova senha</label><input type="password" id="sa-nova" autocomplete="new-password"></div>' +
        '<div class="campo campo--cheio"><label for="sa-conf">Repita a nova senha</label><input type="password" id="sa-conf" autocomplete="new-password"></div>' +
        '</div></div><div class="modal__rodape"><button type="button" class="btn btn--secundario" data-fechar>Cancelar</button><button type="submit" class="btn btn--primario">Salvar senha</button></div></form></div>';
      document.body.appendChild(fundo);
      const form = fundo.querySelector("form");
      form.addEventListener("submit", async (e) => {
        e.preventDefault();
        const atual = form.querySelector("#sa-atual").value, nova = form.querySelector("#sa-nova").value, conf = form.querySelector("#sa-conf").value;
        if (!atual || !nova) return App.erroNoForm(form, "Preencha a senha atual e a nova senha.");
        if (nova !== conf) return App.erroNoForm(form, "A confirmação não é igual à nova senha.");
        try {
          await App.api("alterar_senha.php", { metodo: "POST", corpo: { senha_atual: atual, nova_senha: nova } });
          App.fecharModal(fundo); fundo.remove();
          App.toast("Senha alterada.", "sucesso");
        } catch (err) { App.erroNoForm(form, err.message); }
      });
      App.abrirModal(fundo);
    }
  }

  if (!customElements.get("app-sidebar")) customElements.define("app-sidebar", AppSidebar);
})();
