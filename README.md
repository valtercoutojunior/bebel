# Bebel — Blog MVC em PHP

Sistema de blog e painel administrativo em PHP 8.5+ (PDO/MySQL, Twig,
bebel/router, PHPMailer) com micro framework MVC, RBAC, fluxo editorial,
posts, categorias, mídias, comentários, banners, newsletter e agenda.

Repositório: <https://github.com/valtercoutojunior/bebel.git>

## Documentação

- [Guia de download e instalação](docs/INSTALACAO.md) — do clone ao primeiro login.
- [CRUD de usuários e upload de imagens](docs/CRUD-USUARIOS-UPLOAD.md) — rotas, validações, avatar e segurança.
- [Guia para iniciar um novo projeto com este stack](docs/GUIA-NOVO-PROJETO.md) — criar outro projeto do zero.
- [Migrations](migrations/README.md) — controle de versão do banco.

## Requisitos

- PHP >= 8.5 com as extensões `pdo_mysql`, `mbstring`, `curl`, `json`, `gd`,
  `openssl` e `fileinfo` (`exif` é opcional e melhora a orientação de fotos JPEG).
- MySQL 5.7+ ou MariaDB 10.3+.
- Composer 2.
- Apache com `mod_rewrite` (ou o servidor embutido do PHP para desenvolvimento).

## Instalação rápida

```bash
git clone https://github.com/valtercoutojunior/bebel.git
cd bebel
composer install
```

Há duas formas de preparar o ambiente:

1. **Assistente web (recomendado):** acesse `/setup` no navegador e preencha os
   dados do site, banco, administrador e SMTP. O assistente cria o banco, as
   tabelas, o usuário superadministrador e grava o `.env` e o
   `storage/instalacao.json`.
2. **CLI:** copie `.env.example` para `.env`, ajuste as variáveis e execute:

   ```bash
   php migrations/executar.php --criar
   php scripts/seeder.php --producao   # somente admin e dados essenciais
   # ou, em desenvolvimento:
   # php scripts/seeder.php                  # dados de demonstração (faz TRUNCATE)
   # php scripts/seeder.php --imagens        # dados demo + imagens
   # php scripts/seeder.php --somente-imagens # apenas gera imagens demo
   ```

Depois acesse o site em `URL_DESENVOLVIMENTO` (ou `URL_PRODUCAO`) e o painel em
`/admin`. Em uma instalação CLI, use o e-mail e a senha definidos em
`SEEDER_ADMIN_EMAIL` e `SEEDER_ADMIN_SENHA`; o sistema solicita a troca da senha
quando `SEEDER_ADMIN_TROCAR_SENHA=1`.

> Nunca versione o `.env`, `storage/instalacao.json`, backups, logs ou uploads
> de usuários. O `.gitignore` já cobre esses arquivos.

## Estrutura

```text
app/
  Bibliotecas/     Upload e utilitários de arquivos
  Controllers/     Controladores do site, do painel e do admin
  Core/            Sessão, CSRF, Throttle, ErroHandler, Container, Email, Instalador
  Database/        DatabaseSetup (tabelas) e DatabaseSeeder (dados)
  Models/          Modelos PDO
  Requests/        Validação de formulários
  Services/        Regras de negócio
  Suporte/         Helpers e Template (Twig)
rotas/web.php      Rotas do site e do admin
templates/         Views Twig
migrations/        Executor de migrations e arquivos .sql
scripts/           Backup, restauração e seeder
storage/           Logs, throttle, backups e estado da instalação (não acessível via URL)
uploads/           Uploads protegidos por .htaccess
tests/             Testes PHPUnit
```

## Uploads e imagens

- Avatares ficam em `uploads/avatares/` e são convertidos para WebP (320×320,
  até 3 MB) usando `App\Bibliotecas\Upload`.
- Capas de posts ficam em `uploads/posts/post-{id}/`; carousels em
  `uploads/carousels/`; mídias em `uploads/midias/`.
- Os fallbacks `uploads/avatares/no-avatar.png`, `uploads/posts/sem-imagem.png`
  e `templates/assets/imagens/no_image.png` são versionados.
- O `.htaccess` de `uploads/` bloqueia execução de scripts; mantenha-o.

Detalhes do fluxo de avatar em [docs/CRUD-USUARIOS-UPLOAD.md](docs/CRUD-USUARIOS-UPLOAD.md).

## Testes

```powershell
# Windows
vendor\bin\phpunit
```

```bash
# Linux/macOS
vendor/bin/phpunit
```

Os dados de teste são definidos em `phpunit.xml` e em `tests/TestCase.php`.

## Produção

1. `APP_ENV=production` no `.env`.
2. `composer install --no-dev --optimize-autoloader`.
3. Configure banco, SMTP real, `URL_PRODUCAO` e `BASE_PATH` conforme o domínio.
4. Crie a estrutura com `php migrations/executar.php --criar` e rode o seeder em
   modo produção (sem dados demo).
5. Garanta escrita em `storage/` e `uploads/` para o usuário do Apache e negue
   acesso web a `storage/` (o `.htaccess` já faz isso).
6. Ative HTTPS; em produção o `index.php` redireciona requisições HTTP para
   HTTPS fora de `localhost`.
7. Troque a senha do administrador e remova usuários de demonstração.
8. Agende backups com `scripts/backup.bat` (Windows/WAMP) ou `mysqldump` via cron.

Passo a passo completo em [docs/INSTALACAO.md](docs/INSTALACAO.md).
