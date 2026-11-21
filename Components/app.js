// Núcleo do front-end: todas as páginas carregam este arquivo primeiro.
// Aqui ficam a comunicação com a API, o controle de login, os avisos,
// os modais e as funções de formatação.
(function () {
  "use strict";

  // Pasta da API vista de qualquer página dentro de /pages/<nome>/
  const BASE_API = "../../backend/api/";
  const PAGINA_LOGIN = "../login/index.html";

  const App = {
    estado: { usuario: null, permissoes: [], csrf: "", listas: {}, preferencias: {}, escritorio: { nome: "Juris Gestor" } },
    pronto: null,
  };

  // O menu lateral carrega antes do script de cada página, então a promessa
  // já existe desde o começo e só é resolvida quando App.iniciar() termina
  let resolverPronto, rejeitarPronto;
  App.pronto = new Promise((ok, falha) => { resolverPronto = ok; rejeitarPronto = falha; });

  // ---------- texto seguro ----------
  // Todo texto que vem do servidor passa por aqui antes de entrar no HTML (evita XSS)
  App.esc = function (valor) {
    return String(valor ?? "")
      .replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;")
      .replace(/"/g, "&quot;").replace(/'/g, "&#39;");
  };

  // ---------- chamadas à API ----------
  // Devolve o JSON da resposta. Em caso de erro lança uma Error com a mensagem do servidor.
  App.api = async function (caminho, opcoes) {
    const o = opcoes || {};
    const metodo = (o.metodo || "GET").toUpperCase();
    const cabecalhos = {};
    let corpo;

    if (metodo !== "GET") cabecalhos["X-CSRF-Token"] = App.estado.csrf;
    if (o.formData) {
      corpo = o.formData; // o navegador define o Content-Type do multipart
    } else if (o.corpo !== undefined) {
      cabecalhos["Content-Type"] = "application/json";
      corpo = JSON.stringify(o.corpo);
    }

    let resposta;
    try {
      resposta = await fetch(BASE_API + caminho, { method: metodo, headers: cabecalhos, body: corpo, credentials: "same-origin" });
    } catch (e) {
      throw new Error("Não foi possível conectar ao servidor. Confira se o Apache e o MySQL estão ligados.");
    }

    let dados;
    try {
      dados = await resposta.json();
    } catch (e) {
      throw new Error("O servidor respondeu algo inesperado. Veja o log de erros do PHP.");
    }

    if (resposta.status === 401 && dados.sessaoExpirada && !App.publica) {
      window.location.href = PAGINA_LOGIN;
      throw new Error(dados.mensagem);
    }
    if (!resposta.ok || dados.sucesso === false) {
      const erro = new Error(dados.mensagem || "Não foi possível concluir a operação.");
      erro.status = resposta.status;
      erro.segundosRestantes = dados.segundosRestantes;
      throw erro;
    }
    return dados;
  };

  // Baixa um arquivo (documento ou CSV) mostrando o erro num aviso se algo falhar
  App.baixar = async function (caminho, nomePadrao) {
    let resposta;
    try {
      resposta = await fetch(BASE_API + caminho, { credentials: "same-origin" });
    } catch (e) {
      App.toast("Não foi possível conectar ao servidor.", "erro");
      return;
    }
    if (!resposta.ok) {
      let msg = "Não foi possível baixar o arquivo.";
      try { msg = (await resposta.json()).mensagem || msg; } catch (e) { /* mantém a mensagem padrão */ }
      App.toast(msg, "erro");
      return;
    }
    let nome = nomePadrao || "arquivo";
    const cd = resposta.headers.get("Content-Disposition") || "";
    const m = /filename\*=UTF-8''([^;]+)/i.exec(cd);
    if (m) { try { nome = decodeURIComponent(m[1]); } catch (e) { /* usa o nome padrão */ } }

    const url = URL.createObjectURL(await resposta.blob());
    const a = document.createElement("a");
    a.href = url; a.download = nome;
    document.body.appendChild(a); a.click(); a.remove();
    setTimeout(() => URL.revokeObjectURL(url), 2000);
  };

  // Monta uma query string ignorando valores vazios
  App.query = function (obj) {
    const p = new URLSearchParams();
    Object.keys(obj).forEach((k) => { if (obj[k] !== undefined && obj[k] !== null && obj[k] !== "") p.set(k, obj[k]); });
    const s = p.toString();
    return s ? "?" + s : "";
  };

  // ---------- permissões ----------
  App.pode = function (permissao) { return App.estado.permissoes.indexOf(permissao) !== -1; };
  App.ehMaster = function () { return !!App.estado.usuario && App.estado.usuario.perfil === "master_admin"; };

  // ---------- formatação ----------
  const doisDigitos = (n) => String(n).padStart(2, "0");
  App.data = function (valor) {
    if (!valor) return "—";
    const [a, m, d] = String(valor).slice(0, 10).split("-");
    return d + "/" + m + "/" + a;
  };
  App.dataHora = function (valor) {
    if (!valor) return "—";
    const t = String(valor).replace("T", " ");
    return App.data(t) + " " + t.slice(11, 16);
  };
  App.moeda = function (v) {
    if (v === null || v === undefined || v === "") return "—";
    return Number(v).toLocaleString("pt-BR", { style: "currency", currency: "BRL" });
  };
  App.cpfCnpj = function (v) {
    const n = String(v || "").replace(/\D/g, "");
    if (n.length === 11) return n.replace(/(\d{3})(\d{3})(\d{3})(\d{2})/, "$1.$2.$3-$4");
    if (n.length === 14) return n.replace(/(\d{2})(\d{3})(\d{3})(\d{4})(\d{2})/, "$1.$2.$3/$4-$5");
    return v || "—";
  };
  App.tamanho = function (bytes) {
    const b = Number(bytes) || 0;
    if (b < 1024) return b + " B";
    if (b < 1048576) return (b / 1024).toFixed(0) + " KB";
    return (b / 1048576).toFixed(1) + " MB";
  };
  App.hoje = function () {
    const d = new Date();
    return d.getFullYear() + "-" + doisDigitos(d.getMonth() + 1) + "-" + doisDigitos(d.getDate());
  };
  App.agoraHora = function () {
    const d = new Date();
    return doisDigitos(d.getHours()) + ":" + doisDigitos(d.getMinutes());
  };

  App.validarCpf = function (valor) {
    const cpf = String(valor || "").replace(/\D/g, "");
    if (cpf.length !== 11 || /^(\d)\1{10}$/.test(cpf)) return false;
    for (let tamanho = 9; tamanho < 11; tamanho++) {
      let soma = 0;
      for (let i = 0; i < tamanho; i++) soma += Number(cpf[i]) * (tamanho + 1 - i);
      if (Number(cpf[tamanho]) !== ((soma * 10) % 11) % 10) return false;
    }
    return true;
  };

  App.validarCnpj = function (valor) {
    const cnpj = String(valor || "").replace(/\D/g, "");
    if (cnpj.length !== 14 || /^(\d)\1{13}$/.test(cnpj)) return false;
    for (const tamanho of [12, 13]) {
      let soma = 0;
      let peso = tamanho - 7;
      for (let i = 0; i < tamanho; i++) {
        soma += Number(cnpj[i]) * peso;
        peso = peso === 2 ? 9 : peso - 1;
      }
      const digito = soma % 11 < 2 ? 0 : 11 - (soma % 11);
      if (Number(cnpj[tamanho]) !== digito) return false;
    }
    return true;
  };

  App.configurarDocumentoFiscal = function (campo, seletorTipo) {
    const tipo = seletorTipo ? document.getElementById(seletorTipo) : null;
    campo.dataset.validacao = tipo ? "cpf-cnpj" : "cnpj";
    if (tipo) campo.dataset.tipoPessoa = seletorTipo;
    const atualizar = () => {
      const pessoa = tipo ? tipo.value : "PJ";
      const maxDigitos = pessoa === "PF" ? 11 : 14;
      const digitos = campo.value.replace(/\D/g, "").slice(0, maxDigitos);
      campo.maxLength = pessoa === "PF" ? 14 : 18;
      campo.placeholder = pessoa === "PF" ? "000.000.000-00" : "00.000.000/0000-00";
      let formatado = digitos;
      if (pessoa === "PF") {
        formatado = digitos.replace(/^(\d{3})(\d)/, "$1.$2").replace(/^(\d{3})\.(\d{3})(\d)/, "$1.$2.$3").replace(/^(\d{3})\.(\d{3})\.(\d{3})(\d)/, "$1.$2.$3-$4");
      } else {
        formatado = digitos.replace(/^(\d{2})(\d)/, "$1.$2").replace(/^(\d{2})\.(\d{3})(\d)/, "$1.$2.$3").replace(/^(\d{2})\.(\d{3})\.(\d{3})(\d)/, "$1.$2.$3/$4").replace(/^(\d{2})\.(\d{3})\.(\d{3})\/(\d{4})(\d)/, "$1.$2.$3/$4-$5");
      }
      campo.value = formatado;
      campo.setCustomValidity(!digitos || (pessoa === "PF" ? App.validarCpf(digitos) : App.validarCnpj(digitos))
        ? ""
        : (pessoa === "PF" ? "Informe um CPF válido, com 11 dígitos." : "Informe um CNPJ válido, com 14 dígitos."));
    };
    campo.addEventListener("input", atualizar);
    if (tipo) tipo.addEventListener("change", atualizar);
    atualizar();
  };

  App.configurarTelefone = function (campo) {
    campo.dataset.validacao = "telefone";
    campo.maxLength = 22;
    campo.addEventListener("input", () => {
      const internacional = /^\s*\+55/.test(campo.value);
      let digitos = campo.value.replace(/\D/g, "").slice(0, internacional ? 13 : 11);
      if (internacional) digitos = digitos.slice(2);
      const ddd = digitos.slice(0, 2);
      const local = digitos.slice(2);
      let formatado = ddd ? "(" + ddd + (digitos.length >= 2 ? ") " : "") : "";
      if (local.length > 4) {
        formatado += local.slice(0, local.length > 8 ? 5 : 4) + "-" + local.slice(local.length > 8 ? 5 : 4);
      } else {
        formatado += local;
      }
      campo.value = (internacional ? "+55 " : "") + formatado;
    });
  };

  App.configurarNumeroCnj = function (campo) {
    campo.dataset.validacao = "cnj";
    campo.maxLength = 25;
    campo.addEventListener("input", () => {
      const d = campo.value.replace(/\D/g, "").slice(0, 20);
      campo.value = d
        .replace(/^(\d{7})(\d)/, "$1-$2")
        .replace(/^(\d{7}-\d{2})(\d)/, "$1.$2")
        .replace(/^(\d{7}-\d{2}\.\d{4})(\d)/, "$1.$2")
        .replace(/^(\d{7}-\d{2}\.\d{4}\.\d)(\d)/, "$1.$2")
        .replace(/^(\d{7}-\d{2}\.\d{4}\.\d\.\d{2})(\d)/, "$1.$2");
    });
  };

  document.addEventListener("submit", (evento) => {
    const form = evento.target;
    if (!(form instanceof HTMLFormElement)) return;
    form.querySelectorAll("[data-validacao]").forEach((campo) => {
      const valor = campo.value.trim();
      let mensagem = "";
      if (valor && campo.dataset.validacao === "cpf-cnpj") {
        const ehCpf = document.getElementById(campo.dataset.tipoPessoa).value === "PF";
        if (!(ehCpf ? App.validarCpf(valor) : App.validarCnpj(valor))) mensagem = ehCpf ? "Informe um CPF válido, com 11 dígitos." : "Informe um CNPJ válido, com 14 dígitos.";
      } else if (valor && campo.dataset.validacao === "cnpj" && !App.validarCnpj(valor)) {
        mensagem = "Informe um CNPJ válido, com 14 dígitos.";
      } else if (valor && campo.dataset.validacao === "cnj" && !/^\d{7}-\d{2}\.\d{4}\.\d\.\d{2}\.\d{4}$/.test(valor)) {
        mensagem = "Informe o número CNJ completo no formato indicado.";
      } else if (valor && campo.dataset.validacao === "telefone") {
        const digitos = valor.replace(/\D/g, "");
        if (!/^(?:\d{10,11}|55\d{10,11})$/.test(digitos)) mensagem = "Informe um telefone com DDD e 10 ou 11 dígitos.";
      } else if (valor && campo.dataset.validacao === "processo" && !document.getElementById(campo.dataset.idRelacionado).value) {
        mensagem = "Escolha um processo da lista.";
      }
      campo.setCustomValidity(mensagem);
    });
    if (!form.reportValidity()) {
      evento.preventDefault();
      evento.stopImmediatePropagation();
    }
  }, true);

  // Etiqueta colorida para status
  const CORES_STATUS = {
    "Em andamento": "verde", "Aguardando": "amarela", "Suspenso": "amarela", "Concluso": "azul", "Arquivado": "",
    pendente: "amarela", cumprido: "verde", cancelado: "", vencido: "vermelha", proximo: "amarela",
    Agendada: "azul", Confirmada: "verde", Realizada: "", Cancelada: "vermelha",
    Ativo: "verde", Inativo: "", equipe: "", restrito: "vermelha",
  };
  const ROTULOS_STATUS = { pendente: "Pendente", cumprido: "Cumprido", cancelado: "Cancelado", vencido: "Vencido", proximo: "Vence em breve", equipe: "Equipe", restrito: "Restrito" };
  App.etiqueta = function (valor, cor) {
    const c = cor !== undefined ? cor : CORES_STATUS[valor] || "";
    return '<span class="etiqueta' + (c ? " etiqueta--" + c : "") + '">' + App.esc(ROTULOS_STATUS[valor] || valor) + "</span>";
  };

  // ---------- avisos rápidos ----------
  App.toast = function (mensagem, tipo) {
    let caixa = document.querySelector(".toasts");
    if (!caixa) {
      caixa = document.createElement("div");
      caixa.className = "toasts";
      caixa.setAttribute("role", "status");
      document.body.appendChild(caixa);
    }
    const t = document.createElement("div");
    t.className = "toast" + (tipo ? " toast--" + tipo : "");
    t.textContent = mensagem;
    caixa.appendChild(t);
    setTimeout(() => t.remove(), tipo === "erro" ? 6500 : 3800);
  };

  // ---------- modais ----------
  // Um modal é um <div class="modal-fundo" hidden> com um <div class="modal"> dentro.
  const modaisAbertos = [];
  function atualizarRolagem() { document.body.classList.toggle("sem-rolagem", modaisAbertos.length > 0); }
  function ordenarModais() {
    modaisAbertos.forEach((modal, indice) => { modal.style.zIndex = String(200 + indice); });
  }

  App.abrirModal = function (el) {
    if (typeof el === "string") el = document.getElementById(el);
    el.hidden = false;
    const existente = modaisAbertos.indexOf(el);
    if (existente !== -1) modaisAbertos.splice(existente, 1);
    modaisAbertos.push(el);
    ordenarModais();
    atualizarRolagem();
    const foco = el.querySelector("input:not([type=hidden]):not([disabled]), select, textarea");
    if (foco) setTimeout(() => foco.focus(), 30);
  };
  App.fecharModal = function (el) {
    if (typeof el === "string") el = document.getElementById(el);
    el.hidden = true;
    const i = modaisAbertos.indexOf(el);
    if (i !== -1) modaisAbertos.splice(i, 1);
    el.style.zIndex = "";
    ordenarModais();
    atualizarRolagem();
  };
  document.addEventListener("click", (e) => {
    const fundo = e.target.classList && e.target.classList.contains("modal-fundo") ? e.target : null;
    const botao = e.target.closest ? e.target.closest("[data-fechar]") : null;
    if (botao) App.fecharModal(botao.closest(".modal-fundo"));
    else if (fundo) App.fecharModal(fundo);
  });
  document.addEventListener("keydown", (e) => {
    if (e.key === "Escape" && modaisAbertos.length) App.fecharModal(modaisAbertos[modaisAbertos.length - 1]);
  });

  // Caixa de confirmação (no lugar da janela padrão do navegador). Devolve true ou false.
  App.confirmar = function (mensagem, opcoes) {
    const o = Object.assign({ titulo: "Confirmar", botao: "Confirmar", perigo: false }, opcoes || {});
    return new Promise((resolver) => {
      const fundo = document.createElement("div");
      fundo.className = "modal-fundo";
      fundo.hidden = true;
      fundo.innerHTML =
        '<div class="modal modal--pequeno" role="alertdialog" aria-modal="true">' +
        '<div class="modal__cabecalho"><h2>' + App.esc(o.titulo) + "</h2></div>" +
        '<div class="modal__corpo"><p>' + App.esc(mensagem) + "</p></div>" +
        '<div class="modal__rodape"><button class="btn btn--secundario" data-nao>Cancelar</button>' +
        '<button class="btn ' + (o.perigo ? "btn--perigo" : "btn--primario") + '" data-sim>' + App.esc(o.botao) + "</button></div></div>";
      document.body.appendChild(fundo);
      const encerrar = (resp) => { App.fecharModal(fundo); fundo.remove(); resolver(resp); };
      fundo.querySelector("[data-sim]").addEventListener("click", () => encerrar(true));
      fundo.querySelector("[data-nao]").addEventListener("click", () => encerrar(false));
      fundo.addEventListener("click", (e) => { if (e.target === fundo) encerrar(false); });
      App.abrirModal(fundo);
      fundo.querySelector("[data-nao]").focus();
    });
  };

  // ---------- tabelas e paginação ----------
  // Desenha os botões de página. aoMudar(numero) é chamado ao clicar.
  App.desenharPaginacao = function (alvo, pag, aoMudar) {
    if (typeof alvo === "string") alvo = document.getElementById(alvo);
    if (!alvo) return;
    const total = pag.totalPaginas;
    let html = "";
    if (total > 1) {
      const botoes = [];
      const ini = Math.max(1, Math.min(pag.pagina - 2, total - 4));
      const fim = Math.min(total, ini + 4);
      botoes.push('<button data-p="' + (pag.pagina - 1) + '"' + (pag.pagina <= 1 ? " disabled" : "") + ' aria-label="Página anterior">&lsaquo;</button>');
      for (let i = ini; i <= fim; i++) botoes.push('<button data-p="' + i + '"' + (i === pag.pagina ? ' class="ativa" aria-current="page"' : "") + ">" + i + "</button>");
      botoes.push('<button data-p="' + (pag.pagina + 1) + '"' + (pag.pagina >= total ? " disabled" : "") + ' aria-label="Próxima página">&rsaquo;</button>');
      html = botoes.join("");
    }
    alvo.innerHTML = html;
    alvo.onclick = (e) => {
      const b = e.target.closest("button[data-p]");
      if (b && !b.disabled) aoMudar(Number(b.dataset.p));
    };
  };

  // Texto "Mostrando 1 a 10 de 35"
  App.resumoPagina = function (pag, qtdNaPagina) {
    if (!pag.total) return "Nenhum resultado";
    const ini = (pag.pagina - 1) * pag.porPagina + 1;
    return "Mostrando " + ini + " a " + (ini + qtdNaPagina - 1) + " de " + pag.total;
  };

  App.estadoVazio = function (titulo, texto) {
    return '<div class="vazio"><strong>' + App.esc(titulo) + "</strong>" + App.esc(texto || "") + "</div>";
  };

  // Preenche um <select> com uma lista de textos ou de {valor, texto}
  App.preencherSelect = function (select, itens, primeiraOpcao) {
    if (typeof select === "string") select = document.getElementById(select);
    let html = primeiraOpcao !== undefined ? '<option value="">' + App.esc(primeiraOpcao) + "</option>" : "";
    itens.forEach((i) => {
      const v = typeof i === "object" ? i.valor : i;
      const t = typeof i === "object" ? i.texto : i;
      html += '<option value="' + App.esc(v) + '">' + App.esc(t) + "</option>";
    });
    select.innerHTML = html;
  };

  // Carrega usuários ativos (para os selects de responsável e advogado)
  App.carregarUsuarios = async function () {
    if (!App.estado.listaUsuarios) App.estado.listaUsuarios = (await App.api("usuarios.php?opcoes=1")).usuarios;
    return App.estado.listaUsuarios;
  };

  // Campo de busca de processo: o usuário digita parte do número ou do cliente e escolhe na lista.
  // Guarda o id escolhido no input hidden.
  App.buscaProcesso = function (input, oculto, datalist) {
    input.dataset.validacao = "processo";
    input.dataset.idRelacionado = oculto.id;
    const achados = {};
    let tempo = null;
    input.addEventListener("input", () => {
      oculto.value = achados[input.value] || "";
      clearTimeout(tempo);
      const q = input.value.trim();
      if (q.length < 2) return;
      tempo = setTimeout(async () => {
        try {
          const r = await App.api("processos.php" + App.query({ por_pagina: 10, [/\d/.test(q) ? "numero" : "cliente"]: q }));
          datalist.innerHTML = "";
          r.processos.forEach((p) => {
            const rotulo = p.numero_cnj + " | " + p.cliente_nome;
            achados[rotulo] = p.id;
            const op = document.createElement("option");
            op.value = rotulo;
            datalist.appendChild(op);
          });
          oculto.value = achados[input.value] || "";
        } catch (e) { /* sem permissão ou sem conexão: a lista só fica vazia */ }
      }, 250);
    });
    return { definir(id, rotulo) { achados[rotulo] = id; input.value = rotulo; oculto.value = id; }, limpar() { input.value = ""; oculto.value = ""; } };
  };

  // Mostra erro dentro de um formulário
  App.erroNoForm = function (form, mensagem) {
    let caixa = form.querySelector(".erro-form");
    if (!caixa) {
      caixa = document.createElement("div");
      caixa.className = "erro-form";
      caixa.setAttribute("role", "alert");
      form.appendChild(caixa);
    }
    caixa.textContent = mensagem || "";
    caixa.hidden = !mensagem;
  };

  App.aplicarTema = function (tema) {
    const valor = tema === "escuro" ? "escuro" : "claro";
    document.body.dataset.theme = valor;
    document.documentElement.dataset.theme = valor;
    App.estado.preferencias = App.estado.preferencias || {};
    App.estado.preferencias.tema = valor;
  };

  // ---------- inicialização ----------
  // opcoes.publica: página sem login (login e instalação)
  // opcoes.permissao: permissão necessária para abrir a página
  // opcoes.somenteMaster: página exclusiva do administrador
  App.iniciar = function (opcoes) {
    const o = opcoes || {};
    App.publica = !!o.publica;
    const carregamento = (async function () {
      const dados = await App.api("check_session.php");
      Object.assign(App.estado, {
        csrf: dados.csrf, listas: dados.listas, escritorio: dados.escritorio,
        usuario: dados.usuario || null, permissoes: dados.permissoes || [], preferencias: dados.preferencias || {},
      });
      App.aplicarTema(App.estado.preferencias.tema || "claro");
      App.estado.semAdministrador = !!dados.semAdministrador;

      if (!App.publica) {
        if (!dados.logado) { window.location.href = PAGINA_LOGIN; return new Promise(() => {}); }
        if ((o.somenteMaster && !App.ehMaster()) || (o.permissao && !App.pode(o.permissao))) {
          window.location.href = "../dashboard/index.html?sem_acesso=1";
          return new Promise(() => {});
        }
      }
      document.title = (o.titulo ? o.titulo + " | " : "") + (dados.escritorio.nome || "Juris Gestor");
      return dados;
    })();
    carregamento.then(resolverPronto, rejeitarPronto);
    App.pronto.catch((e) => {
      const main = document.querySelector(".app-conteudo") || document.body;
      main.insertAdjacentHTML("afterbegin", '<div class="aviso aviso--perigo" role="alert">' + App.esc(e.message) + "</div>");
    });
    return App.pronto;
  };

  // Sair do sistema
  App.sair = async function () {
    try { await App.api("logout.php", { metodo: "POST", corpo: {} }); } catch (e) { /* mesmo com erro, volta ao login */ }
    window.location.href = PAGINA_LOGIN;
  };

  // Mostra um alerta no topo da página quando o usuário foi barrado por falta de permissão
  App.avisoSemAcesso = function () {
    if (new URLSearchParams(location.search).get("sem_acesso")) App.toast("Você não tem acesso a essa área.", "erro");
  };

  window.App = App;
})();
