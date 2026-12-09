# Juris Gestor (ADV UB)

Sistema web para um escritório de advocacia controlar processos, clientes, prazos, audiências, documentos e relatórios. Foi feito como projeto da faculdade (Análise e Desenvolvimento de Sistemas) e funciona com PHP, MySQL e JavaScript puro, sem framework.

Este README explica como instalar, rodar e usar o sistema. Se algo não funcionar, olha a parte de **Problemas comuns** no final.

## Objetivo

Deixar no mesmo lugar o que um escritório precisa no dia a dia:

- cadastro de clientes e histórico de contato com cada um;
- cadastro de processos (número CNJ, tribunal, comarca, vara, partes, advogado, fase e situação);
- movimentações do processo, sempre registradas como evento novo;
- prazos com alerta de vencimento;
- agenda em calendário e lista de audiências;
- documentos enviados e ligados a processos e clientes;
- relatórios com filtro e exportação em CSV;
- dois tipos de usuário (Master Admin e Estagiário) e um histórico de auditoria que mostra quem fez o quê.

## Tecnologias

- **PHP 8.0 ou mais novo** (backend, em forma de API que devolve JSON)
- **MySQL 5.7+ ou MariaDB 10.3+** (banco de dados, acesso com PDO e prepared statements)
- **HTML, CSS e JavaScript** puros no frontend (sem biblioteca externa e sem CDN, funciona até sem internet)
- **Node.js 18+** só para rodar os testes automáticos (opcional)

## Estrutura de pastas

```
.
├── index.html                 abre a tela de login
├── router.php                 usado só pelo servidor embutido do PHP
├── .env.example               modelo das configurações (copie para .env)
├── assets/
│   ├── global.css             todas as cores, fontes e componentes visuais
│   └── images/logo.png
├── Components/
│   ├── app.js                 comunicação com a API, modais, avisos, formatação
│   └── sidebar/               menu lateral (sidebar.js e sidebar.css)
├── pages/                     uma pasta por tela (index.html + arquivo .js)
│   ├── login/  setup/  dashboard/  processos/  clientes/  prazos/
│   └── agenda/  audiencias/  documentos/  relatorios/  auditoria/  configuracoes/
├── backend/
│   ├── api/                   endpoints PHP (um por assunto)
│   ├── config/                conexão, sessão, permissões, auditoria e funções de apoio
│   ├── scripts/               criar_admin.php e atualizar_banco.php (rodam no terminal)
│   └── uploads/documentos/    onde ficam os arquivos enviados
├── database/
│   ├── schema.sql             cria o banco inteiro
│   └── atualizacoes/          mudanças futuras do banco
└── tests/                     testes automáticos
```

O frontend não fala direto com o banco. Toda tela chama um arquivo de `backend/api/`, e é lá que o PHP confere login, permissão, valida os dados e grava a auditoria.

## O que precisa ter instalado

Pra quem nunca usou PHP: o jeito mais fácil no Windows é o **XAMPP**, que já traz Apache, PHP e MySQL juntos.

1. Baixe o XAMPP em https://www.apachefriends.org (versão com PHP 8.0 ou mais nova) e instale.
2. Abra o **XAMPP Control Panel** e clique em **Start** nos módulos **Apache** e **MySQL**.
3. (Opcional) Instale o Node.js em https://nodejs.org se quiser rodar os testes.

No Linux ou Mac também dá para usar PHP e MySQL instalados pelo gerenciador de pacotes, e depois usar o servidor embutido (explicado abaixo).

## Instalação passo a passo

### 1. Colocar o projeto no lugar certo

Descompacte o ZIP e copie a pasta do projeto para dentro de `htdocs` do XAMPP. Exemplo no Windows:

```
C:\xampp\htdocs\juris-gestor
```

### 2. Criar o banco de dados

**Pelo phpMyAdmin (mais fácil):**

1. Abra http://localhost/phpmyadmin
2. Clique na aba **Importar**
3. Escolha o arquivo `database/schema.sql` e clique em **Importar**

O arquivo já cria o banco `advub` com todas as tabelas. Ele não coloca nenhum cliente, processo ou usuário, o sistema começa vazio.

**Pelo terminal (alternativa):**

```
mysql -u root -p < database/schema.sql
```

No XAMPP do Windows o `mysql` fica em `C:\xampp\mysql\bin\mysql.exe`.

Se você já tinha uma versão antiga deste projeto com dados de demonstração, apague o banco antigo antes (`DROP DATABASE advub;` no phpMyAdmin, aba SQL) e importe de novo. A estrutura mudou bastante e o banco antigo só tinha dados de exemplo.

### 3. Configurar a conexão com o banco

1. Na raiz do projeto, copie o arquivo `.env.example` e renomeie a cópia para `.env`
2. Abra o `.env` num editor de texto e confira:

```
DB_HOST=localhost
DB_PORT=3306
DB_NAME=advub
DB_USER=root
DB_PASS=
SETUP_TOKEN=coloque-aqui-um-codigo-grande-que-so-voce-sabe
```

No XAMPP o usuário é `root` e a senha fica vazia. Se você colocou senha no MySQL, preencha `DB_PASS`.

O `SETUP_TOKEN` é um código que você inventa. Ele serve para criar o primeiro administrador pelo navegador (passo seguinte) e impede que um desconhecido faça isso antes de você. O `.env` não deve ser enviado para o GitHub nem compartilhado (o `.gitignore` já ignora ele).

### 3.1. Configurar o e-mail do "Esqueci minha senha"

Na tela de login existe o link **Esqueci minha senha**. O usuário digita o e-mail, recebe um código de 6 números (válido por 15 minutos), digita o código e cria uma nova senha. O envio é feito pelo Gmail via SMTP, que é gratuito (limite de cerca de 500 e-mails por dia numa conta comum).

1. Entre na conta do Gmail que vai enviar os e-mails e ative a **Verificação em duas etapas** (Conta Google > Segurança).
2. Abra https://myaccount.google.com/apppasswords, crie uma senha de app (nome: "Juris Gestor") e copie as 16 letras.
3. No `.env`, preencha:

```
SMTP_HOST=smtp.gmail.com
SMTP_PORTA=465
SMTP_USUARIO=conta-do-sistema@gmail.com
SMTP_SENHA=as 16 letras da senha de app
SMTP_NOME=Juris Gestor
```

Use a senha de app, nunca a senha normal da conta. Sem essas variáveis, o pedido de código mostra "Não conseguimos enviar o e-mail agora" e o motivo fica no log de erros do PHP.

Proteções do fluxo: o código é guardado só como hash; 5 tentativas erradas cancelam o código; cada usuário pode pedir 1 código por minuto e 5 por hora; a resposta é a mesma para e-mails cadastrados ou não; ao trocar a senha, a conta é desbloqueada e todas as sessões abertas são encerradas. Tudo fica registrado na auditoria (`recuperacao_senha` e `senha_redefinida`).

### 4. Ajustar o PHP para aceitar arquivos de 10 MB

O XAMPP vem limitado a uploads de 2 MB. Abra o `php.ini` (no XAMPP Control Panel: Apache > Config > PHP (php.ini)) e mude:

```
upload_max_filesize = 10M
post_max_size = 12M
```

Salve e reinicie o Apache.

### 5. Abrir o sistema

No navegador: http://localhost/juris-gestor/ (o nome é o da pasta que você usou em `htdocs`).

**Sem XAMPP, com o servidor embutido do PHP:** abra o terminal na pasta do projeto e rode

```
php -S localhost:8000 router.php
```

e acesse http://localhost:8000. Use sempre o `router.php`, porque ele bloqueia o acesso às pastas internas (o `.htaccess` só funciona no Apache).

## Criando o primeiro MASTER ADMIN

O sistema não vem com nenhum usuário nem senha padrão. Você cria o primeiro administrador de um destes jeitos.

**Jeito 1, pelo navegador:**

1. Confirme que o `SETUP_TOKEN` está preenchido no `.env`
2. Abra `http://localhost/juris-gestor/pages/setup/index.html`
3. Digite o token, seu nome, e-mail e uma senha (mínimo de 8 caracteres, com letras e números)
4. Depois é só entrar pela tela de login

Esse formulário só funciona enquanto não existir nenhum administrador. Depois que o primeiro é criado ele para de funcionar.

**Jeito 2, pelo terminal:**

```
php backend/scripts/criar_admin.php
```

O script pergunta nome, e-mail e senha. A senha não fica guardada em arquivo nenhum (no Linux e no Mac ela também não aparece na tela, no Windows ela pode aparecer enquanto você digita).

Se esquecer a senha do único administrador, a solução é apagar a linha dele na tabela `usuarios` pelo phpMyAdmin e criar de novo por um dos dois jeitos acima. Isso só funciona se ele ainda não for advogado responsável de nenhum processo, senão o banco recusa a exclusão. Nesse caso, apague o banco e instale de novo, ou peça ajuda a quem desenvolveu.

## Cadastrando estagiários

Só o Master Admin cria usuários (não existe "Criar conta" na tela de login).

1. Entre como Master Admin
2. Vá em **Configurações > Usuários > Novo usuário**
3. Preencha nome, e-mail, perfil **Estagiário** e uma senha inicial
4. Passe a senha para a pessoa, que pode trocar em **Alterar senha** (canto inferior do menu)

Aí também dá para editar, desativar e redefinir senha. Quem já fez alguma coisa no sistema não pode ser excluído, só desativado, para o histórico continuar correto. O sistema também não deixa o administrador desativar a si mesmo nem ficar sem nenhum Master Admin ativo.

O link "Esqueci minha senha" da tela de login está desativado. O código dele continua comentado no `pages/login/index.html`, para poder ser reativado depois.

## Diferenças entre os perfis

| Ação | Master Admin | Estagiário |
|---|---|---|
| Consultar processos, clientes, prazos, agenda e documentos | Sim | Sim |
| Ver o histórico de movimentações | Sim | Sim |
| Registrar movimentação (andamento) em um processo | Sim | Sim |
| Registrar contato com o cliente | Sim | Sim |
| Cadastrar clientes, processos e prazos | Sim | Não |
| Editar dados de clientes e processos | Sim | Não |
| Excluir processos, clientes, documentos e movimentações | Sim | Não |
| Enviar documentos | Sim | Só se o admin liberar |
| Marcar prazo como cumprido | Sim | Só se o admin liberar |
| Cadastrar compromissos e audiências | Sim | Só se o admin liberar |
| Ver relatórios | Sim | Só se o admin liberar |
| Documentos marcados como restritos | Sim | Não |
| Auditoria, usuários, permissões, sessões e configurações gerais | Sim | Não |
| Consultar os próprios dados e trocar a própria senha | Sim | Sim |

Ponto importante: **movimentar não é o mesmo que editar**. O estagiário registra uma movimentação nova e ela entra no histórico com o nome dele, mas não consegue alterar nem apagar uma movimentação que já existe. As movimentações não têm edição para ninguém. Se o admin lançar algo errado, ele exclui e registra de novo, e as duas ações ficam na auditoria.

As permissões são conferidas no PHP em cada requisição, não só escondendo botão. Se um estagiário tentar chamar a API direto, ele recebe erro 403 e a tentativa fica registrada na auditoria.

Em **Configurações > Permissões** o admin pode liberar para o estagiário as ações marcadas como "concedíveis" (por exemplo, enviar documentos). Editar, excluir e administrar nunca podem ser liberados.

## Usando o sistema

### Cadastrar um cliente (Master Admin)
**Clientes > Novo cliente.** O CPF ou CNPJ é formatado e validado (incluindo os dígitos verificadores) e não pode repetir. Telefone e UF também são validados. Clicando num cliente você vê os dados, os processos dele e o histórico de contatos.

### Cadastrar um processo (Master Admin)
1. Cadastre antes o cliente
2. **Processos > Novo processo**
3. Preencha número CNJ (formato `0000000-00.0000.0.00.0000`), cliente, área, tribunal, vara, advogado responsável, fase, situação e data de distribuição
4. Ao salvar, o sistema cria sozinho a primeira movimentação ("Processo cadastrado no sistema")

### Movimentar um processo (Master Admin e Estagiário)
1. **Processos**, clique no processo e abra a aba **Movimentações**
2. Escolha o tipo, escreva a descrição, ajuste data e hora se precisar
3. Se o processo mudou de fase, escolha a nova fase no campo "Mudar a fase para"
4. Clique em **Registrar**

### Prazos
**Prazos** mostra os pendentes primeiro. Vencidos aparecem em vermelho e os que vencem em poucos dias em amarelo. O Master Admin cadastra e edita. Quem tiver permissão marca como cumprido. Os alertas também aparecem no Painel.

### Agenda e audiências
A **Agenda** mostra um calendário do mês com compromissos, audiências e prazos pendentes. Clique no dia para ver os eventos. A tela **Audiências** tem a lista com filtros por período, status e vara.

### Documentos
**Documentos > Enviar documento.** Aceita PDF, Word, Excel, PowerPoint, imagens, RTF e texto, até 10 MB. O sistema confere o conteúdo do arquivo, não só a extensão. Os arquivos ficam em `backend/uploads/documentos` com nome aleatório e só são baixados pelo PHP, depois de conferir a permissão. Cada download fica na auditoria. Documento "restrito" só o Master Admin vê.

### Relatórios
Escolha o relatório (processos, clientes, movimentações, prazos ou atividades dos usuários), filtre por período, responsável e status, clique em **Gerar**. Dá para **Exportar CSV** (abre direto no Excel) ou **Imprimir**. O relatório de atividades dos usuários é só do Master Admin.

### Auditoria (Master Admin)
Lista tudo o que aconteceu: quem fez, quando, tipo da operação, o registro afetado e, nas edições, os valores de antes e depois (botão **Detalhes**). Os registros não podem ser alterados nem apagados, nem pelo sistema, porque o próprio banco bloqueia UPDATE e DELETE nessa tabela. Quando um processo é excluído, uma cópia dele, com movimentações, prazos e lista de documentos, fica guardada na auditoria. A identidade de quem fez a ação vem sempre da sessão no servidor, nunca de um campo do formulário.

### Configurações
O Estagiário pode consultar seus próprios dados, alterar a própria senha e escolher um tema pessoal em **Configurações > Preferências**. O tema pessoal vale só para a conta; escolhendo **Padrão do sistema**, usa o tema definido pelo administrador. Essa tela não dá acesso às configurações do escritório, aos usuários, às permissões nem às sessões de outras pessoas.

### Configurações gerais (Master Admin)
- **Escritório:** nome e dados institucionais (o nome aparece no menu e na tela de login)
- **Preferências e alertas:** itens por página, dias de aviso para prazos e audiências e tema padrão do sistema
- **Segurança:** tempo de inatividade da sessão, tamanho mínimo da senha, tentativas de login antes do bloqueio e tempo de bloqueio
- **Usuários**, **Permissões** e **Sessões** (dá para encerrar a sessão de outra pessoa)

Tudo é gravado no banco e usado de verdade pelo sistema. Os alertas aparecem só dentro do sistema. Envio de e-mail não foi feito.

## Atualizações do banco

O banco guarda sua versão na tabela `versao_banco`. Quando alguém criar uma mudança, ela vem como um arquivo numerado em `database/atualizacoes` (por exemplo `002_novo_campo.sql`). Para aplicar o que estiver pendente:

```
php backend/scripts/atualizar_banco.php
```

A atualização mais recente é a `004_preferencias_usuario.sql` (preferências pessoais de tema). O `database/atualizacoes/LEIAME.txt` explica como escrever uma.

## Segurança, em resumo

- senhas guardadas com `password_hash` (nada de senha em texto puro ou padrão no código)
- bloqueio temporário de 5 minutos depois de várias senhas erradas, com cronômetro na tela de login
- recuperação de senha por código enviado ao e-mail, com validade curta e limite de tentativas
- proteção CSRF em toda operação que altera dados
- PDO com prepared statements e validação dos dados no backend
- textos que vêm do banco passam por escape antes de entrar na página (contra XSS) e as páginas têm uma política CSP
- sessão com ID renovado no login, cookie HttpOnly e controle no banco (por isso o admin consegue encerrar sessões)
- upload com lista de extensões, conferência do conteúdo e nome aleatório
- erros do PHP vão para o log e não aparecem na tela
- `.env`, `database/`, `backend/config/` e `backend/uploads/` ficam bloqueados para acesso direto pelo navegador (arquivos `.htaccess` no Apache e `router.php` no servidor embutido)

Para colocar em um servidor de verdade seria preciso usar HTTPS e fazer backup do banco e da pasta `backend/uploads` com frequência.

## Testes

Os testes automáticos conferem regras do projeto (todas as telas com CSP, todo endpoint protegido por login, auditoria em toda operação que altera dados, ausência de senha fixa e de dados fictícios etc.):

```
npm test
```

Eles são estáticos e não precisam de banco. O sistema completo (PHP com MySQL) precisa ser testado à mão: entrar com os dois perfis, cadastrar cliente e processo, movimentar, conferir a auditoria, testar os relatórios e tentar com o estagiário ações que ele não pode fazer.

## Problemas comuns

**"Não foi possível conectar ao banco de dados"**
O MySQL não está ligado, o banco `advub` não foi importado ou os dados do `.env` estão errados. Confira os três.

**Tela em branco ou "Erro interno do servidor"**
Veja o log de erros do PHP. No XAMPP fica em `C:\xampp\php\logs\php_error_log` ou `C:\xampp\apache\logs\error.log`. Confira também se o PHP é 8.0 ou mais novo e se a extensão `pdo_mysql` está ativa (no XAMPP já vem).

**"O servidor respondeu algo inesperado"**
Quase sempre é um erro de PHP. Veja o log, como acima.

**Abri a tela e deu 404**
O caminho depende do nome da pasta dentro do `htdocs`. Se a pasta se chama `juris-gestor`, o endereço é `http://localhost/juris-gestor/`.

**"Token de instalação incorreto" ou "A instalação pelo navegador está desligada"**
O `SETUP_TOKEN` do `.env` está vazio ou diferente do que você digitou. Depois de editar o `.env` não precisa reiniciar nada, só tentar de novo. Se preferir, use o `criar_admin.php`.

**"A página ficou desatualizada. Recarregue e tente de novo"**
O token CSRF da sessão não confere. Recarregue a página (F5). Acontece depois que a sessão expira.

**"Muitas tentativas erradas"**
A conta ficou bloqueada. Espere o tempo definido em Configurações > Segurança, ou peça para o Master Admin redefinir a senha da conta (isso também desbloqueia).

**Upload falha com arquivo grande**
Ajuste `upload_max_filesize` e `post_max_size` no `php.ini` e reinicie o Apache (passo 4 da instalação).

**Ao importar o schema.sql aparece erro nos triggers**
O usuário do MySQL precisa de permissão para criar triggers (o `root` do XAMPP tem). Os triggers são o que impede alterar a auditoria, então o sistema não deve ser usado sem eles.

**Sistema pede login toda hora**
O tempo de inatividade da sessão (padrão: 60 minutos) pode ser aumentado em Configurações > Segurança.

## Limitações

- Não há consulta automática a tribunais nem integração com serviços externos. Os dados processuais são digitados pelo escritório.
- Não há envio de e-mail (alertas só aparecem dentro do sistema).
- A recuperação de senha e o autocadastro estão desativados de propósito.
