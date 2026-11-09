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

  form.addEventListener("submit", async (e) => {
    e.preventDefault();
    erro.hidden = true;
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
      botao.disabled = false;
      botao.textContent = "Entrar";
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
  // (Configurações > Usuários). O link "Esqueci minha senha" está desativado no HTML.
})();
