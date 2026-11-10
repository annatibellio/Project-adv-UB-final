// Recuperação de senha em 3 passos: e-mail -> código de 6 números -> nova senha -> concluído.
// Toda a validação de verdade acontece no servidor (recuperar_senha.php); aqui só guiamos o usuário.
(async function () {
  const dados = await App.iniciar({ publica: true, titulo: "Recuperar senha" }).catch(() => null);
  if (!dados) return;

  const $ = (id) => document.getElementById(id);
  $("nomeEscritorio").textContent = App.estado.escritorio.nome;

  const ORDEM = ["email", "codigo", "senha", "concluido"];
  const ESPERA_REENVIO = 60;
  let emailAtual = "";
  let relogioReenvio = null;

  // ---------- troca de etapa ----------
  function mostrar(etapa) {
    document.querySelectorAll(".etapa").forEach((el) => { el.hidden = el.dataset.etapa !== etapa; });
    const pos = ORDEM.indexOf(etapa);
    document.querySelectorAll(".passos__item").forEach((li) => {
      const i = ORDEM.indexOf(li.dataset.passo);
      li.classList.toggle("ativo", i === pos);
      li.classList.toggle("feito", i < pos);
    });
    $("passos").hidden = etapa === "concluido";
    const foco = {
      email: $("email"),
      codigo: caixas[0],
      senha: $("novaSenha"),
      concluido: $("tituloConcluido"),
    }[etapa];
    if (foco) setTimeout(() => foco.focus(), 50);
  }

  function mostrarErro(id, texto) { $(id).textContent = texto; $(id).hidden = !texto; }

  function carregando(botao, ligado, textoCarregando) {
    if (ligado) { botao.dataset.texto = botao.textContent; botao.textContent = textoCarregando; botao.disabled = true; }
    else { botao.textContent = botao.dataset.texto || botao.textContent; botao.disabled = false; }
  }

  // ---------- passo 1: pedir o código ----------
  async function pedirCodigo() {
    const r = await App.api("recuperar_senha.php", { metodo: "POST", corpo: { acao: "solicitar", email: emailAtual } });
    $("validade").textContent = r.validadeMinutos || 15;
    iniciarEsperaReenvio();
  }

  $("etapaEmail").addEventListener("submit", async (e) => {
    e.preventDefault();
    mostrarErro("erroEmail", "");
    const email = $("email").value.trim().toLowerCase();
    if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) { mostrarErro("erroEmail", "Digite um e-mail válido."); return; }

    emailAtual = email;
    carregando($("btnEnviar"), true, "Enviando...");
    try {
      await pedirCodigo();
      $("emailMostrado").textContent = email;
      limparCodigo();
      mostrarErro("erroCodigo", "");
      mostrar("codigo");
    } catch (err) {
      mostrarErro("erroEmail", err.message);
    } finally {
      carregando($("btnEnviar"), false);
    }
  });

  // ---------- passo 2: código de 6 números ----------
  const caixas = Array.from(document.querySelectorAll("#codigo input"));
  const codigoDigitado = () => caixas.map((c) => c.value).join("");

  function atualizarCaixas() {
    caixas.forEach((c) => c.classList.toggle("cheio", c.value !== ""));
    $("btnVerificar").disabled = codigoDigitado().length !== 6;
    $("codigo").classList.remove("errado");
  }

  function limparCodigo() { caixas.forEach((c) => { c.value = ""; }); atualizarCaixas(); }

  // Espalha vários números pelas caixas (colar ou preenchimento automático do celular)
  function distribuir(inicio, texto) {
    const numeros = texto.replace(/\D/g, "").slice(0, 6 - inicio).split("");
    numeros.forEach((n, i) => { caixas[inicio + i].value = n; });
    atualizarCaixas();
    const proxima = Math.min(inicio + numeros.length, 5);
    caixas[proxima].focus();
    if (codigoDigitado().length === 6) $("etapaCodigo").requestSubmit();
  }

  caixas.forEach((caixa, i) => {
    caixa.addEventListener("input", () => {
      const valor = caixa.value;
      caixa.value = "";
      if (valor) distribuir(i, valor); else atualizarCaixas();
    });
    caixa.addEventListener("keydown", (e) => {
      if (e.key === "Backspace" && !caixa.value && i > 0) { caixas[i - 1].value = ""; caixas[i - 1].focus(); atualizarCaixas(); e.preventDefault(); }
      if (e.key === "ArrowLeft" && i > 0) { caixas[i - 1].focus(); e.preventDefault(); }
      if (e.key === "ArrowRight" && i < 5) { caixas[i + 1].focus(); e.preventDefault(); }
    });
    caixa.addEventListener("paste", (e) => {
      e.preventDefault();
      distribuir(i, (e.clipboardData || window.clipboardData).getData("text"));
    });
    caixa.addEventListener("focus", () => caixa.select());
  });

  $("etapaCodigo").addEventListener("submit", async (e) => {
    e.preventDefault();
    const codigo = codigoDigitado();
    if (codigo.length !== 6 || $("btnVerificar").dataset.ocupado) return;
    mostrarErro("erroCodigo", "");
    $("btnVerificar").dataset.ocupado = "1";
    carregando($("btnVerificar"), true, "Conferindo...");
    try {
      const r = await App.api("recuperar_senha.php", { metodo: "POST", corpo: { acao: "verificar", email: emailAtual, codigo: codigo } });
      if (r.csrf) App.estado.csrf = r.csrf;
      pararEsperaReenvio();
      mostrar("senha");
    } catch (err) {
      mostrarErro("erroCodigo", err.message);
      // reinicia a animação de "tremida"
      $("codigo").classList.remove("errado"); void $("codigo").offsetWidth; $("codigo").classList.add("errado");
      if (err.status === 410) { caixas.forEach((c) => { c.value = ""; c.classList.remove("cheio"); }); $("btnReenviar").disabled = false; $("btnReenviar").textContent = "Pedir novo código"; pararEsperaReenvio(); }
      setTimeout(() => caixas[0].focus(), 400);
    } finally {
      carregando($("btnVerificar"), false);
      delete $("btnVerificar").dataset.ocupado;
      $("btnVerificar").disabled = codigoDigitado().length !== 6;
    }
  });

  // Reenviar só depois de 60 segundos
  function iniciarEsperaReenvio() {
    pararEsperaReenvio();
    let falta = ESPERA_REENVIO;
    const botao = $("btnReenviar");
    botao.disabled = true;
    const tick = () => {
      botao.textContent = "Reenviar em " + falta + "s";
      if (falta-- <= 0) { pararEsperaReenvio(); botao.disabled = false; botao.textContent = "Reenviar código"; }
    };
    tick();
    relogioReenvio = setInterval(tick, 1000);
  }
  function pararEsperaReenvio() { clearInterval(relogioReenvio); relogioReenvio = null; }

  $("btnReenviar").addEventListener("click", async () => {
    mostrarErro("erroCodigo", "");
    carregando($("btnReenviar"), true, "Enviando...");
    try {
      await pedirCodigo();
      limparCodigo();
      caixas[0].focus();
      App.toast && App.toast("Enviamos um novo código. O anterior deixou de valer.", "sucesso");
    } catch (err) {
      mostrarErro("erroCodigo", err.message);
      $("btnReenviar").disabled = false;
      $("btnReenviar").textContent = "Reenviar código";
    }
  });

  $("btnTrocarEmail").addEventListener("click", () => { pararEsperaReenvio(); mostrarErro("erroEmail", ""); mostrar("email"); });

  // ---------- passo 3: nova senha ----------
  const regras = {
    tamanho: (s) => s.length >= 8,
    letra: (s) => /[A-Za-z]/.test(s),
    numero: (s) => /\d/.test(s),
    igual: (s, c) => s !== "" && s === c,
  };

  function conferirRegras() {
    const s = $("novaSenha").value;
    const c = $("confirmaSenha").value;
    let todas = true;
    document.querySelectorAll("#regras li").forEach((li) => {
      const ok = regras[li.dataset.regra](s, c);
      li.classList.toggle("ok", ok);
      todas = todas && ok;
    });
    $("btnSalvar").disabled = !todas;
    return todas;
  }
  $("novaSenha").addEventListener("input", conferirRegras);
  $("confirmaSenha").addEventListener("input", conferirRegras);

  document.querySelectorAll(".alternar-senha").forEach((botao) => {
    botao.addEventListener("click", () => {
      const campo = $(botao.dataset.alvo);
      const mostrando = campo.type === "text";
      campo.type = mostrando ? "password" : "text";
      botao.textContent = mostrando ? "Mostrar" : "Ocultar";
      botao.setAttribute("aria-pressed", String(!mostrando));
    });
  });

  $("etapaSenha").addEventListener("submit", async (e) => {
    e.preventDefault();
    if (!conferirRegras()) return;
    mostrarErro("erroSenha", "");
    carregando($("btnSalvar"), true, "Salvando...");
    try {
      const r = await App.api("recuperar_senha.php", {
        metodo: "POST",
        corpo: { acao: "redefinir", nova_senha: $("novaSenha").value, confirmacao: $("confirmaSenha").value },
      });
      $("novaSenha").value = ""; $("confirmaSenha").value = "";
      if (r.nome) $("tituloConcluido").textContent = "Prontinho, " + r.nome + "!";
      mostrar("concluido");
      contagemParaLogin(10);
    } catch (err) {
      carregando($("btnSalvar"), false);
      if (err.status === 401 || err.status === 410) {
        // A liberação expirou: volta para o começo explicando o motivo
        mostrar("email");
        mostrarErro("erroEmail", err.message);
      } else {
        mostrarErro("erroSenha", err.message);
      }
    }
  });

  // ---------- concluído ----------
  function contagemParaLogin(segundos) {
    let falta = segundos;
    const tick = () => {
      $("contagem").textContent = "Voltando para o login em " + falta + "s...";
      if (falta-- <= 0) { clearInterval(relogio); window.location.href = "../login/index.html"; }
    };
    tick();
    const relogio = setInterval(tick, 1000);
  }

  mostrar("email");
})();
