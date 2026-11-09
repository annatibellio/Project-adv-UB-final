// Configuração inicial: cria o primeiro MASTER ADMIN (precisa do SETUP_TOKEN do arquivo .env)
(async function () {
  const dados = await App.iniciar({ publica: true, titulo: "Configuração inicial" }).catch(() => null);
  if (!dados) return;

  const status = await App.api("setup.php");
  const form = document.getElementById("formSetup");
  const aviso = document.getElementById("avisoSetup");

  if (!status.necessario) {
    form.hidden = true;
    aviso.hidden = false;
    aviso.className = "aviso aviso--info";
    aviso.innerHTML = 'O administrador já foi criado. <a href="../login/index.html">Ir para o login</a>';
    return;
  }
  if (!status.tokenConfigurado) {
    form.hidden = true;
    aviso.hidden = false;
    aviso.className = "aviso aviso--atencao";
    aviso.innerHTML = "Para usar esta tela, defina SETUP_TOKEN no arquivo .env. Se preferir, rode no terminal: <strong>php backend/scripts/criar_admin.php</strong>";
    return;
  }

  form.addEventListener("submit", async (e) => {
    e.preventDefault();
    App.erroNoForm(form, "");
    const v = (id) => document.getElementById(id).value;
    if (v("senha") !== v("confirmar")) return App.erroNoForm(form, "A confirmação da senha não confere.");

    const botao = form.querySelector("button[type=submit]");
    botao.disabled = true;
    try {
      await App.api("setup.php", { metodo: "POST", corpo: { token: v("token"), nome: v("nome"), email: v("email"), oab: v("oab"), senha: v("senha") } });
      App.toast("Administrador criado. Entre com o e-mail e a senha.", "sucesso");
      setTimeout(() => { window.location.href = "../login/index.html"; }, 1200);
    } catch (err) {
      App.erroNoForm(form, err.message);
      botao.disabled = false;
    }
  });
})();
