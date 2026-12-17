# Guia de download e instalação

Passo a passo para baixar, configurar e executar o projeto em desenvolvimento ou
produção.

Repositório: <https://github.com/valtercoutojunior/bebel.git>

## 1. Requisitos

- **PHP >= 8.5** com as extensões:
  `pdo_mysql`, `mbstring`, `curl`, `json`, `gd`, `openssl`, `fileinfo`.
  A extensão `exif` é opcional (corrige a orientação de fotos JPEG no upload).
- **MySQL 5.7+** ou **MariaDB 10.3+**.
- **Composer 2**.
- **Apache com `mod_rewrite`** (WAMP, XAMPP, Laragon ou servidor Linux) ou o
  servidor embutido do PHP para desenvolvimento.

Confira as versões:

```powershell
php -v
composer --version
php -m | Select-String -Pattern "pdo_mysql|mbstring|curl|gd|openssl|fileinfo|exif|json"
```

No Linux/macOS, use `php -m | grep -E "pdo_mysql|mbstring|curl|gd|openssl|fileinfo|exif|json"`.

## 2. Baixar o projeto

### Com Git

```powershell
# Escolha uma pasta servida pelo Apache (no WAMP, por exemplo, C:\wamp64\www)
Set-Location C:\wamp64\www
git clone https://github.com/valtercoutojunior/bebel.git
Set-Location bebel
```

### Sem Git

1. Acesse o repositório no GitHub.
2. Clique em **Code → Download ZIP**.
3. Extraia o conteúdo para a pasta do servidor web, por exemplo
   `C:\wamp64\www\bebel` ou `/var/www/bebel`.

## 3. Instalar as dependências

Na raiz do projeto:

```powershell
composer install
```

Isso lê o `composer.lock`, instala os pacotes em `vendor/` e gera o autoload
PSR-4 do namespace `App\`.

## 4. Permissões de escrita

O projeto precisa gravar em:

- `storage/` (logs, throttle, backups, estado da instalação);
- `uploads/` (avatares, capas de posts, carousels e mídias);
- a raiz do projeto durante o assistente web, para criar/atualizar o `.env`.

No Windows/WAMP as pastas do `www` normalmente já permitem escrita pelo Apache.
No Linux:

```bash
sudo chown -R www-data:www-data storage uploads
sudo chmod -R 775 storage uploads
```

Garanta que as pastas existam:

```powershell
New-Item -ItemType Directory -Force -Path storage\logs, storage\throttle, storage\backups | Out-Null
```

## 5. Configurar o ambiente

Há duas opções. Escolha **uma** delas.

### Opção A — Assistente web (`/setup`)

1. Inicie o Apache/MySQL no WAMP (ou outro servidor web).
2. Acesse `http://localhost/bebel/setup` (ajuste o caminho conforme a pasta).
3. Preencha as abas:
   - **Projeto:** nome, descrição, ambiente (`development`/`production`), URL de
     produção, URL de desenvolvimento e `BASE_PATH` (deixe vazio para detectar
     automaticamente em `localhost`).
   - **Banco de dados:** host, porta, nome do banco, usuário e senha. Use o botão
     **Testar conexão**; o banco é criado se ainda não existir.
   - **Administrador:** nome, e-mail e senha do superadministrador.
   - **E-mail:** remetente, e-mail de contato e dados SMTP (transporte `smtp` ou
     `mail`).
4. Clique em **Próxima etapa** e aguarde a criação do banco, das tabelas, das
   migrations e do usuário administrador.
5. Ao concluir, acesse `/admin` e faça login com o e-mail/senha cadastrados.

O assistente grava o `.env`, o `storage/instalacao.json` e um token temporário
em `storage/`. Depois de instalado, `/setup` redireciona para o login do painel.
Esses arquivos são ignorados pelo Git.

> Para executar com o servidor embutido do PHP, ajuste no `.env`:
> `URL_DESENVOLVIMENTO=http://localhost:8000` e `BASE_PATH=` vazio, depois rode
> `php -S localhost:8000 index.php`. O servidor embutido não usa `.htaccess`.

### Opção B — Instalação pela linha de comando

1. Crie o `.env` a partir do modelo:

   ```powershell
   Copy-Item .env.example .env
   ```

   No Linux/macOS: `cp .env.example .env`.

2. Edite o `.env`:

   | Variável | Descrição |
   |---|---|
   | `APP_ENV` | `development`, `production` ou `testing` |
   | `SITE_NOME` / `SITE_DESCRICAO` | Identidade do site |
   | `URL_DESENVOLVIMENTO` / `URL_PRODUCAO` | URLs completas, com caminho se estiver em subpasta |
   | `BASE_PATH` | Subdiretório (`/bebel`) ou vazio para detecção automática |
   | `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS` | Conexão MySQL/MariaDB |
   | `EMAIL_REMETENTE`, `EMAIL_CONTATO`, `MAIL_*` | Remetente e SMTP |
   | `SEEDER_ADMIN_NOME`, `SEEDER_ADMIN_EMAIL`, `SEEDER_ADMIN_SENHA` | Administrador criado pelo seeder |
   | `SEEDER_ADMIN_TROCAR_SENHA` | `1` obriga a trocar a senha no primeiro login |

   Exemplo mínimo para desenvolvimento local:

   ```dotenv
   APP_ENV=development
   SITE_NOME=Meu Blog
   SITE_DESCRICAO=Blog de desenvolvimento e tecnologia
   URL_DESENVOLVIMENTO=http://localhost/bebel
   URL_PRODUCAO=https://www.seu-dominio.com.br
   BASE_PATH=

   DB_HOST=localhost
   DB_PORT=3306
   DB_NAME=meu_blog
   DB_USER=root
   DB_PASS=

   MAIL_TRANSPORT=smtp
   MAIL_HOST=smtp.seu-provedor.com.br
   MAIL_PORT=587
   MAIL_USERNAME=seu-usuario-smtp
   MAIL_PASSWORD=sua-senha-smtp
   MAIL_ENCRYPTION=tls
   MAIL_AUTH=true

   SEEDER_ADMIN_NOME=Administrador
   SEEDER_ADMIN_EMAIL=admin@seu-dominio.com.br
   SEEDER_ADMIN_SENHA=troque-esta-senha
   SEEDER_ADMIN_TROCAR_SENHA=1
   ```

3. Crie o banco, as tabelas e registre o baseline:

   ```powershell
   php migrations/executar.php --criar
   ```

   O script cria o banco `DB_NAME` (o usuário precisa ter permissão), cria todas
   as tabelas via `DatabaseSetup`, registra o baseline `0000` e aplica os
   arquivos `.sql` de `migrations/arquivos/`.

   Para aplicar apenas migrations novas depois:

   ```powershell
   php migrations/executar.php
   ```

4. Popule o banco:

   ```powershell
   # Produção: apenas dados essenciais (RBAC, menus, páginas) + superadmin
   php scripts/seeder.php --producao

   # Desenvolvimento: dados demo completos (faz TRUNCATE nas tabelas)
   php scripts/seeder.php

   # Opcional: gera imagens demo para posts, carousels e avatares (requer GD)
   php scripts/seeder.php --imagens

   # Opcional: gera apenas as imagens, sem repopular o banco
   php scripts/seeder.php --somente-imagens
   ```

   > **Atenção:** o modo demo (`php scripts/seeder.php` sem `--producao`) faz
   > `TRUNCATE` nas tabelas. Nunca rode em banco com dados reais.

5. Acesse `/admin` com `SEEDER_ADMIN_EMAIL` e `SEEDER_ADMIN_SENHA`.

## 6. Apache e URLs amigáveis

O `.htaccess` da raiz:

- bloqueia acesso direto a `app/`, `rotas/`, `storage/`, `vendor/`,
  `migrations/`, `scripts/`, `.env` e `composer.*`;
- reescreve as requisições para `index.php`;
- aplica headers de segurança.

No WAMP:

1. Menu do WAMP → **Apache → httpd.conf**.
2. Confirme `LoadModule rewrite_module modules/mod_rewrite.so`.
3. Em `<Directory "C:/wamp64/www/">`, use `AllowOverride All`.
4. Reinicie o Apache.

Se o projeto estiver em um subdiretório (ex.: `http://localhost/bebel`), deixe
`BASE_PATH` vazio para detecção automática ou defina `BASE_PATH=/bebel`. Em um
domínio na raiz, use `BASE_PATH=` vazio.

## 7. E-mail (SMTP)

Configure `MAIL_TRANSPORT=smtp` e os dados do provedor:

```dotenv
MAIL_HOST=smtp.seu-provedor.com.br
MAIL_PORT=587
MAIL_USERNAME=seu-usuario-smtp
MAIL_PASSWORD=sua-senha-smtp
MAIL_ENCRYPTION=tls
MAIL_AUTH=true
```

Variáveis de e-mail vazias ou com valores de exemplo não enviam mensagens. Em
desenvolvimento, você pode usar um serviço de teste SMTP (como Mailtrap) com
credenciais próprias; em produção, use o SMTP real do domínio.

## 8. Rodar os testes

Os testes usam o banco configurado no `.env` e limpam os registros que criam.

```powershell
vendor\bin\phpunit
vendor\bin\phpunit --testsuite Unidade
vendor\bin\phpunit tests\Unidade\PostStatusModelTest.php
```

No Linux/macOS, use `vendor/bin/phpunit`.

## 9. Reexecutar o assistente de instalação

O sistema considera que já está instalado quando existem o `.env` e o
`storage/instalacao.json` com `instalado_em` preenchido. Para forçar o assistente
novamente, faça backup e remova esses dois arquivos (e `storage/instalacao.token`,
se existir). **Isso não apaga o banco**, mas permite que o assistente seja
executado de novo; se o banco já tiver tabelas do sistema, o assistente pedirá
confirmação antes de substituir os dados.

## 10. Problemas comuns

| Sintoma | Causa provável | Solução |
|---|---|---|
| `404` em todas as rotas | `mod_rewrite` desligado ou `AllowOverride None` | Habilite o módulo e `AllowOverride All` |
| CSS/links quebrados em subpasta | `BASE_PATH` incorreto | Ajuste `BASE_PATH` no `.env` ou a detecção automática |
| `could not find driver` | `pdo_mysql` desativado | Ative no `php.ini` e reinicie o Apache |
| Erro de conexão MySQL | `DB_*` incorreto ou MySQL parado | Confira o `.env` e inicie o MySQL |
| Upload de imagem falha | `gd`/`fileinfo` ausentes ou pasta sem escrita | Ative as extensões e verifique `uploads/` |
| Erros não aparecem no navegador | `APP_ENV=production` | Use `development` ou consulte `storage/logs/erros.log` |
| Login admin não funciona | Credenciais do seeder | Use as variáveis `SEEDER_ADMIN_*` do `.env` |

Para criar um projeto novo usando o mesmo stack, consulte
[GUIA-NOVO-PROJETO.md](GUIA-NOVO-PROJETO.md).
