// Tela de login. A senha é conferida no servidor (login.php), aqui só enviamos o formulário.
(async function () {
  const dados = await App.iniciar({ publica: true, titulo: "Entrar" }).catch(() => null);
  if (!dados) return;

  document.getElementById("nomeEscritorio").textContent = App.estado.escritorio.nome;

  // Quem já está logado vai direto para a tela inicial do perfil
  if (dados.logado) {
    window.location.href = dados.usuario.perfil === "master_admin" ? "../dashboard/index.html" : "../processos/index.html";
    return;
  }

  // Sistema recém-instalado, ainda sem administrador
  if (App.estado.semAdministrador) {
    const aviso = document.getElementById("avisoAdmin");
    aviso.hidden = false;
    aviso.innerHTML = 'Ainda não existe nenhum administrador. <a href="../setup/index.html">Fazer a configuração inicial</a>';
  }

  const form = document.getElementById("formLogin");
  const erro = document.getElementById("erroLogin");
  const botao = document.getElementById("btnEntrar");
  const tempoBloqueio = document.getElementById("tempoBloqueio");

  function iniciarCronometro(segundos) {
    const campos = Array.from(form.querySelectorAll("input"));
    const desbloqueioEm = Date.now() + segundos * 1000;
    let cronometro = null;
    campos.forEach((campo) => { campo.disabled = true; });
    botao.disabled = true;
    botao.textContent = "Aguarde...";
    tempoBloqueio.hidden = false;

    const atualizar = () => {
      const restante = Math.max(0, Math.ceil((desbloqueioEm - Date.now()) / 1000));
      const minutos = String(Math.floor(restante / 60)).padStart(2, "0");
      const segundosRestantes = String(restante % 60).padStart(2, "0");
      tempoBloqueio.textContent = restante > 0
        ? `Você poderá tentar novamente em ${minutos}:${segundosRestantes}.`
        : "Bloqueio encerrado. Você já pode tentar novamente.";

      if (restante === 0) {
        if (cronometro !== null) clearInterval(cronometro);
        campos.forEach((campo) => { campo.disabled = false; });
        botao.disabled = false;
        botao.textContent = "Entrar";
      }
    };

    atualizar();
    if (Date.now() < desbloqueioEm) cronometro = setInterval(atualizar, 1000);
  }

  form.addEventListener("submit", async (e) => {
    e.preventDefault();
    erro.hidden = true;
    tempoBloqueio.hidden = true;
    const email = document.getElementById("email").value.trim();
    const senha = document.getElementById("senha").value;

    if (!email || !senha) { erro.textContent = "Preencha o e-mail e a senha."; erro.hidden = false; return; }

    botao.disabled = true;
    botao.textContent = "Entrando...";
    try {
      const r = await App.api("login.php", { metodo: "POST", corpo: { email: email, senha: senha } });
      window.location.href = r.destino;
    } catch (err) {
      erro.textContent = err.message;
      erro.hidden = false;
      if (err.status === 429 && Number.isFinite(err.segundosRestantes) && err.segundosRestantes > 0) {
        iniciarCronometro(err.segundosRestantes);
      } else {
        botao.disabled = false;
        botao.textContent = "Entrar";
      }
    }
  });

  // Mostrar ou esconder a senha digitada
  const campoSenha = document.getElementById("senha");
  const alternar = document.getElementById("mostrarSenha");
  alternar.addEventListener("click", () => {
    const mostrando = campoSenha.type === "text";
    campoSenha.type = mostrando ? "password" : "text";
    alternar.textContent = mostrando ? "Mostrar" : "Ocultar";
    alternar.setAttribute("aria-pressed", String(!mostrando));
  });

  // Não existe "Criar conta" nesta tela: os usuários são cadastrados só pelo MASTER ADMIN
  // (Configurações > Usuários).
})();
