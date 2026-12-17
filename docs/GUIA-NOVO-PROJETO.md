# Guia: iniciar um novo projeto com este stack

Documentação passo a passo para criar/configurar um novo site usando o mesmo
stack deste blog: **PHP 8.x + PDO/MySQL + Twig + bebel/router +
PHPMailer + PHPUnit**, no ambiente **WAMP (Windows/Apache)**.

Cada bloco traz o comando e o comentário explicando o que ele faz. Comandos
marcados como PowerShell (`pwsh`) rodam no terminal do Windows; quando houver
diferença relevante para Linux/servidor, isso é indicado.

---

## 1. Visão geral do stack

| Peça | Para que serve |
|------|----------------|
| PHP 8.5+ | Linguagem base (o `composer.json` exige `>=8.5`) |
| PDO + MySQL/MariaDB | Acesso ao banco com prepared statements |
| Twig 4 | Renderização dos templates (`templates/`) |
| bebel/router | Roteamento (`rotas/web.php`) |
| PHPMailer | Envio de e-mail via SMTP |
| Composer | Autoload PSR-4 e dependências |
| PHPUnit 11 | Testes automatizados (`tests/`) |
| Apache + mod_rewrite | URLs amigáveis via `.htaccess` |

---

## 2. Requisitos de ambiente

### 2.1. Software

- **WAMP** instalado e com os serviços **Apache** e **MySQL/MariaDB** iniciados.
- **PHP 8.5+** (neste ambiente: PHP 8.6) com as extensões:
  `pdo_mysql`, `mbstring`, `curl`, `json`, `gd`, `openssl`, `fileinfo`.
- **Composer 2** disponível no PATH.
- **MySQL 5.7+ / MariaDB 10.3+**.

Verifique as versões instaladas:

```powershell
# Versão do PHP em uso (precisa ser >= 8.5)
php -v

# Versão do Composer (precisa ser 2.x)
composer --version

# Versão do MySQL (opcional; o mysqldump/mysql pode não estar no PATH)
mysql --version
```

Se `mysql`/`mysqldump` não forem reconhecidos, use o caminho completo, por
exemplo `C:\wamp64\bin\mysql\mysql8.x.x\bin\mysql.exe`, ou adicione essa pasta
ao `PATH`.

### 2.2. Habilitar extensões no `php.ini`

Edite o `php.ini` usado pelo WAMP (ícone do WAMP → PHP → `php.ini`) e garanta
as linhas sem `;` no início:

```ini
extension=pdo_mysql
extension=mbstring
extension=curl
extension=gd
extension=openssl
extension=fileinfo
```

Depois reinicie o Apache pelo menu do WAMP.

Confirme pelo terminal que as extensões estão ativas:

```powershell
# Lista as extensões carregadas e filtra as necessárias
php -m | Select-String -Pattern "pdo_mysql|mbstring|curl|gd|openssl|fileinfo|json"
```

---

## 3. Estrutura de diretórios do projeto

```
app/                 Núcleo da aplicação
  Controllers/       Controladores (site e admin)
  Core/              Sessão, CSRF, Throttle, ErroHandler, Container, Email...
  Database/          Conexao, DatabaseSetup (tabelas), DatabaseSeeder (dados)
  Models/            Modelos PDO
  Requests/          Validação de formulários
  Services/          Regras de negócio
  Suporte/           Helpers e Template (Twig)
rotas/web.php        Todas as rotas do site e do admin
templates/           Views Twig
migrations/          Executor de migrations e arquivos .sql
scripts/             Backup, restauração e seeder
storage/             Logs, throttle, backups, migrations (não acessível via URL)
uploads/             Arquivos enviados (protegido por .htaccess)
tests/               Testes PHPUnit
vendor/              Dependências do Composer (gerado)
```

---

## 4. Passo a passo para um novo projeto

### Passo 1 — Criar a pasta do projeto

Coloque sempre o projeto dentro da raiz servida pelo WAMP (`C:\wamp64\www`).

```powershell
# Cria a pasta do novo site dentro da raiz do WAMP
New-Item -ItemType Directory -Path "C:\wamp64\www\novo-site"

# Entra na pasta (no opencode use o parâmetro workdir em vez de cd)
Set-Location "C:\wamp64\www\novo-site"
```

> Alternativa: copie o projeto atual como template
> (`Copy-Item -Recurse C:\wamp64\www\meu-blog C:\wamp64\www\novo-site`) e depois
> **não** copie `vendor/`, `.env` nem `storage/*` de produção.

### Passo 2 — Inicializar o Composer e o autoload

Se for começar do zero, crie o `composer.json`. O trecho essencial é o
autoload PSR-4 do namespace `App\` apontando para `app/`:

```powershell
# Inicializa o projeto Composer de forma não interativa
composer init --name="seu-usuario/novo-site" --type=project --license=MIT --no-interaction
```

Edite o `composer.json` para incluir (igual ao deste projeto):

```json
{
    "autoload": {
        "psr-4": { "App\\": "app/" },
        "files": [ "app/configuracoes.php" ]
    },
    "autoload-dev": {
        "psr-4": { "Tests\\": "tests/" }
    },
    "minimum-stability": "dev",
    "require": {
        "php": ">=8.5",
        "ext-pdo": "*",
        "ext-mbstring": "*",
        "ext-curl": "*",
        "ext-json": "*",
        "ext-gd": "*"
    }
}
```

- `psr-4`: mapeia `App\Qualquer\Classe` para `app/Qualquer/Classe.php`.
- `files`: carrega `app/configuracoes.php` em **toda** requisição (define as
  constantes lidas do `.env`).
- `minimum-stability: dev`: necessário porque os pacotes abaixo usam branches
  `dev-master`/`4.x-dev`.

### Passo 3 — Instalar as dependências

```powershell
# Define a estabilidade mínima como dev (exigência dos pacotes em branch)
composer config minimum-stability dev

# Router, template engine e envio de e-mail
composer require bebel/router twig/twig:4.x-dev phpmailer/phpmailer:dev-master

# PHPUnit apenas para desenvolvimento/testes
composer require --dev phpunit/phpunit:11.5.50

# Lê o composer.lock, instala tudo em vendor/ e gera o autoload otimizado
composer install
```

Se já existir `composer.lock` (projeto clonado), basta:

```powershell
composer install   # instala exatamente as versões travadas no lock
```

### Passo 4 — Criar e configurar o `.env`

O arquivo `.env` guarda credenciais e **nunca** deve ser versionado (já está
no `.gitignore`). Copie o modelo:

```powershell
# Cria o .env a partir do exemplo
Copy-Item .env.example .env
```

Edite o `.env` com os valores do ambiente. Campos essenciais:

```dotenv
# development | production | testing
APP_ENV=development

# Informações do site
SITE_NOME=Meu Novo Site
SITE_DESCRICAO=Descrição curta do site
URL_DESENVOLVIMENTO=http://localhost/novo-site
URL_PRODUCAO=https://www.seu-dominio.com.br
# BASE_PATH=            # deixe vazio para detectar automático; ou "/novo-site"

# Banco de dados
DB_HOST=localhost
DB_PORT=3306
DB_NAME=database_novo_site
DB_USER=root
DB_PASS=

# E-mail (em dev, use Mailtrap; em produção, o SMTP real)
MAIL_TRANSPORT=smtp
MAIL_HOST=sandbox.smtp.mailtrap.io
MAIL_PORT=2525
MAIL_USERNAME=seu-usuario
MAIL_PASSWORD=suas-senha
MAIL_ENCRYPTION=tls
MAIL_AUTH=true

# Seeder (dados demo) — senha do admin criado pelo seeder
SEEDER_ADMIN_SENHA=uma-senha-forte
SEEDER_ADMIN_EMAIL=admin@seu-dominio.com.br
```

Como o `.env` é lido:

- `app/configuracoes.php` define a função `env()` que lê o arquivo.
- `APP_ENV=development` liga a exibição de erros e a detecção do `BASE_PATH`
  via `localhost` (`URL_DESENVOLVIMENTO`).
- `DB_*` alimentam as constantes usadas por `Conexao` e `DatabaseSetup`.

> Segurança: use senha forte em `DB_PASS` e `SEEDER_ADMIN_SENHA`. Nunca
> commite o `.env`.

### Passo 5 — Criar o banco e as tabelas

O banco **não precisa** ser criado manualmente: o `DatabaseSetup` executa
`CREATE DATABASE IF NOT EXISTS` e cria todas as tabelas. Basta o usuário do
`.env` ter permissão de criar banco e tabelas.

```powershell
# --criar: executa o baseline inicial (DatabaseSetup) e registra como migration 0000.
# Também aplica os arquivos .sql de migrations/arquivos/ ainda não executados.
php migrations/executar.php --criar
```

O script:

1. Conecta ao MySQL com `DB_HOST/DB_USER/DB_PASS`.
2. Cria o banco `DB_NAME` em `utf8mb4`.
3. Cria todas as tabelas (usuários, posts, permissões, menus, etc.).
4. Cria a tabela de controle `migrations` e registra cada arquivo aplicado.

Depois da primeira vez, para aplicar apenas novas migrations:

```powershell
# Aplica somente os .sql novos de migrations/arquivos/, em ordem alfabética
php migrations/executar.php
```

> Se preferir criar o banco manualmente:
> `CREATE DATABASE database_novo_site CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;`
> e depois rode `php migrations/executar.php --criar`.

### Passo 6 — Popular o banco (seeder)

**Em desenvolvimento** (popula dados demo: posts, usuários, categorias,
comentários, etc.):

```powershell
# Executa DatabaseSeeder em modo demo (producao = false)
php scripts/seeder.php
```

O administrador demo é criado com o e-mail `SEEDER_ADMIN_EMAIL` e senha
`SEEDER_ADMIN_SENHA` do `.env`. O sistema **obriga a trocar a senha** no
primeiro login.

**Em produção** (apenas estrutura essencial + um admin, sem dados fake):

```powershell
# Roda o seeder em modo produção (NÃO insere posts/comentários demo)
php -r "require 'vendor/autoload.php'; (new App\Database\DatabaseSeeder())->preencherBancoDados(true);"
```

> **Atenção:** o seeder de demonstração faz `TRUNCATE` nas tabelas. Nunca rode
> `php scripts/seeder.php` em um banco com dados reais.

### Passo 7 — Configurar o Apache e a URL

O projeto usa `.htaccess` na raiz para:

- Bloquear acesso via URL a `app/`, `rotas/`, `storage/`, `vendor/`,
  `migrations/`, `scripts/`, `.env`, `composer.*`.
- Reescrever tudo para `index.php` (front controller de `rotas/web.php`).
- Aplicar headers de segurança.

Para o `.htaccess` funcionar no WAMP:

1. Menu do WAMP → Apache → `httpd.conf`.
2. Garanta `LoadModule rewrite_module modules/mod_rewrite.so` habilitado.
3. No `<Directory "C:/wamp64/www/">`, defina `AllowOverride All`.

Se o site ficar em subdiretório (ex.: `http://localhost/novo-site`):

- Deixe `BASE_PATH` vazio (detecção automática) **ou** defina
  `BASE_PATH=/novo-site` no `.env`.
- Opcionalmente descomente `# RewriteBase /novo-site` no `.htaccess`.

Se estiver na raiz de um domínio/virtual host, `BASE_PATH` fica vazio e as
rotas ficam como `/` e `/admin`.

### Passo 8 — Permissões de escrita

As pastas abaixo precisam de escrita pelo usuário do Apache:

```powershell
# Garante que as pastas de runtime existam
New-Item -ItemType Directory -Force -Path storage\logs, storage\throttle, storage\backups | Out-Null

# No Windows/WAMP as pastas do www normalmente já têm escrita.
# Em Linux/servidor, ajuste o dono/grupo do Apache:
#   sudo chown -R www-data:www-data storage uploads
#   sudo chmod -R 775 storage uploads
```

O `.htaccess` dentro de `uploads/` impede execução de scripts enviados.

### Passo 9 — Rodar o site

**Opção A — WAMP/Apache (recomendado):**

```text
http://localhost/novo-site
```

**Opção B — servidor embutido do PHP (sem Apache):**

```powershell
# Sobe um servidor local na porta 8000 usando index.php como front controller.
# Antes, ajuste no .env: URL_DESENVOLVIMENTO=http://localhost:8000 e BASE_PATH vazio.
php -S localhost:8000 index.php
```

> Observação: o servidor embutido não lê `.htaccess` e não resolve o
> subdiretório `BASE_PATH`; por isso a URL de desenvolvimento deve apontar para
> a raiz da porta (`http://localhost:8000`). Prefira o Apache no dia a dia.

### Passo 10 — E-mail (SMTP)

Em desenvolvimento use o **Mailtrap**; em produção, o SMTP real
(`MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`,
`MAIL_ENCRYPTION`, `MAIL_AUTH`). O transporte é escolhido em
`MAIL_TRANSPORT` (`smtp` ou `mail`).

### Passo 11 — Rodar os testes

Os testes usam o banco configurado no `.env` e limpam os registros criados.

```powershell
# Executa toda a suíte definida em phpunit.xml (tests/Unidade e tests/FluxoEditorial)
vendor\bin\phpunit

# Executar apenas uma suíte
vendor\bin\phpunit --testsuite Unidade

# Executar apenas um arquivo de teste
vendor\bin\phpunit tests\Unidade\PostStatusModelTest.php
```

No Linux/servidor, use `vendor/bin/phpunit` (barra normal).

### Passo 12 — Backup e restauração (Windows/WAMP)

Os scripts `.bat` usam `mysqldump`/`mysql`. Ajuste as variáveis no topo de
cada arquivo (`DB_HOST`, `DB_USER`, `DB_PASS`, `DB_NAME`, `DB_PORT`).

```powershell
# Gera backup em storage\backups\backup_<banco>_<data>_<hora>.sql
scripts\backup.bat

# Restaura um backup (passe o caminho do .sql)
scripts\restaurar.bat storage\backups\backup_database_novo_site_20260101_120000.sql
```

Equivalente manual (se `mysqldump` estiver no PATH):

```powershell
# Exporta o banco inteiro
mysqldump -h localhost -P 3306 -u root -p --single-transaction --routines --triggers database_novo_site > backup.sql

# Importa de volta
mysql -h localhost -P 3306 -u root -p database_novo_site < backup.sql
```

---

## 5. Migration nova (mudança de estrutura)

Toda alteração de banco vira um arquivo SQL numerado em
`migrations/arquivos/` (nunca edite um arquivo já aplicado):

```powershell
# Cria um novo arquivo de migration (numeração crescente)
New-Item migrations\arquivos\0001_adicionar_coluna_exemplo.sql
```

Conteúdo (apenas SQL):

```sql
ALTER TABLE usuarios ADD COLUMN exemplo VARCHAR(100) NULL;
```

Aplique:

```powershell
# Executa somente os arquivos ainda não registrados na tabela migrations
php migrations/executar.php
```

---

## 6. Deploy para produção — checklist

1. No servidor, `APP_ENV=production` no `.env`.
2. Defina `URL_PRODUCAO` com o domínio real e `BASE_PATH` conforme a raiz.
3. Configurar SMTP real (sem Mailtrap).
4. `composer install --no-dev --optimize-autoloader`.
5. Criar estrutura: `php migrations/executar.php --criar`.
6. Semear só produção: `php -r "require 'vendor/autoload.php'; (new App\Database\DatabaseSeeder())->preencherBancoDados(true);"`.
7. Permissões de escrita em `storage/` e `uploads/` para o usuário do Apache.
8. HTTPS habilitado (Let's Encrypt) — o `index.php` redireciona para HTTPS em
   produção automaticamente.
9. Trocar a senha do admin no primeiro login e remover usuários demo.
10. Agendar backup (cron no Linux; Agendador de Tarefas com `backup.bat` no
    Windows).

```powershell
# Instalação otimizada sem dependências de desenvolvimento
composer install --no-dev --optimize-autoloader
```

---

## 7. Resumo dos comandos (cheat sheet)

```powershell
# 1. Criar pasta no WAMP
New-Item -ItemType Directory -Path "C:\wamp64\www\novo-site"

# 2. Dependências
composer init --name="seu-usuario/novo-site" --type=project --license=MIT --no-interaction
composer config minimum-stability dev
composer require bebel/router twig/twig:4.x-dev phpmailer/phpmailer:dev-master
composer require --dev phpunit/phpunit:11.5.50
composer install

# 3. Ambiente
Copy-Item .env.example .env      # depois edite DB_* e SMTP

# 4. Banco de dados (cria banco + tabelas + migrations)
php migrations/executar.php --criar

# 5. Dados demo (somente em desenvolvimento!)
php scripts/seeder.php

# 6. Testes
vendor\bin\phpunit

# 7. Backup / restauração
scripts\backup.bat
scripts\restaurar.bat storage\backups\arquivo.sql
```

---

## 8. Solução de problemas

| Sintoma | Causa provável | Como resolver |
|---------|----------------|----------------|
| `404` em todas as rotas | `mod_rewrite` desligado ou `AllowOverride None` | Habilitar `mod_rewrite` e `AllowOverride All` no Apache |
| CSS/links quebrados em subpasta | `BASE_PATH` incorreto | Definir `BASE_PATH=/novo-site` no `.env` ou `RewriteBase` |
| `Erro de conexão:: SQLSTATE[...]` | `DB_*` errado ou MySQL parado | Conferir `.env` e iniciar o MySQL no WAMP |
| `could not find driver` | extensão `pdo_mysql` desativada | Habilitar no `php.ini` e reiniciar o Apache |
| `Unknown collation utf8mb4_unicode_ci` | MySQL muito antigo | Atualizar MySQL/MariaDB (5.7+/10.3+) |
| Erros somem no navegador | `APP_ENV=production` | Usar `APP_ENV=development` e checar `storage/logs/erros.log` |
| `mysqldump não é reconhecido` | bin não está no PATH | Usar caminho completo ou adicionar ao PATH |
| Seeder apagou dados | rodou `scripts/seeder.php` em banco real | Restaurar backup e usar `preencherBancoDados(true)` |
| Login admin não funciona | senha do seeder | Usar `SEEDER_ADMIN_EMAIL`/`SEEDER_ADMIN_SENHA` do `.env` e trocar no 1º login |

---

## 9. Observações específicas deste projeto

- A configuração do banco é feita **apenas via CLI**
  (`php migrations/executar.php --criar`); não há rota de navegador.
- O `composer.json` exige `php >=8.5`; no servidor confirme a versão antes do
  deploy.
- `storage/` e `uploads/` já têm `.htaccess` de proteção; mantenha-os.
- `APP_ENV=development` é o que ativa mensagens de erro detalhadas e a
  detecção automática do caminho base em `localhost`.
