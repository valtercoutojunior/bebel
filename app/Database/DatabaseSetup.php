<?php

namespace App\Database;

use PDO;
use PDOException;
use Exception;

class DatabaseSetup
{
    use ProgressoInterface;

    private string $host = DB_HOST;
    private string $user = DB_USER;
    private string $pass = DB_PASS;
    private string $database = DB_NAME;
    private string $port = '3306';

    private const ENGINE = "ENGINE=InnoDB";
    private const CHARSET = "DEFAULT CHARSET=utf8mb4";
    private const COLLATION = "COLLATE=utf8mb4_unicode_ci";

    public function __construct(?string $host = null, ?string $database = null, ?string $user = null, ?string $pass = null, string|int|null $port = null)
    {
        $this->host     = $host ?? $this->host;
        $this->database = $database ?? $this->database;
        $this->user     = $user ?? $this->user;
        $this->pass     = $pass ?? $this->pass;
        $this->port     = $port !== null
            ? (string) $port
            : (defined('DB_PORT') ? (string) DB_PORT : $this->port);
    }

    public function criarBancoDados(): void
    {
        $this->iniciarInterface('Criando o banco de dados', 'Configurando as tabelas do blog, aguarde um momento...');

        try {
            $this->mensagem("Conectando ao servidor MySQL...", "info");
            $pdo = $this->conectar();

            $this->mensagem("Criando o banco de dados {$this->database}...", "info");
            $this->criarBanco($pdo);
            $pdo->exec("USE {$this->database}");

            $this->mensagem("Criando a tabela usuarios...", "info");
            $this->criarTabelaUsuarios($pdo);
            $this->mensagem("Criando a tabela niveis_acesso...", "info");
            $this->criarTabelaNiveisAcesso($pdo);
            $this->mensagem("Criando a tabela permissoes...", "info");
            $this->criarTabelaPermissoes($pdo);
            $this->mensagem("Criando a tabela nivel_permissoes...", "info");
            $this->criarTabelaNivelPermissoes($pdo);
            $this->mensagem("Criando a tabela usuario_niveis...", "info");
            $this->criarTabelaUsuarioNiveis($pdo);
            $this->mensagem("Criando a tabela categorias...", "info");
            $this->criarTabelaCategorias($pdo);
            $this->mensagem("Criando a tabela posts_status...", "info");
            $this->criarTabelaPostsStatus($pdo);

            // Continuação
            $this->mensagem("Criando a tabela posts...", "info");
            $this->criarTabelaPosts($pdo);
            $this->mensagem("Criando a tabela tags...", "info");
            $this->criarTabelaTags($pdo);
            $this->mensagem("Criando a tabela post_categoria...", "info");
            $this->criarTabelaPostCategorias($pdo);
            $this->mensagem("Criando a tabela post_tags...", "info");
            $this->criarTabelaPostTags($pdo);
            $this->mensagem("Criando a tabela midias...", "info");
            $this->criarTabelaMidias($pdo);
            $this->mensagem("Criando a tabela post_midias...", "info");
            $this->criarTabelaPostMidias($pdo);
            $this->mensagem("Criando a tabela seo...", "info");
            $this->criarTabelaSeo($pdo);
            $this->mensagem("Criando a tabela contatos...", "info");
            $this->criarTabelaContatos($pdo);
            $this->mensagem("Criando a tabela notificacoes...", "info");
            $this->criarTabelaNotificacoes($pdo);
            $this->mensagem("Criando a tabela paginas...", "info");
            $this->criarTabelaPaginas($pdo);
            $this->mensagem("Criando a tabela configuracoes...", "info");
            $this->criarTabelaConfiguracoes($pdo);
            $this->mensagem("Criando a tabela logs_atividade...", "info");
            $this->criarTabelaLogs($pdo);

            //Novas tabelas
            $this->mensagem("Criando a tabela comentarios...", "info");
            $this->criarTabelaComentarios($pdo);
            $this->mensagem("Criando a tabela menus...", "info");
            $this->criarTabelaMenus($pdo);
            $this->mensagem("Criando a tabela menus_itens...", "info");
            $this->criarTabelaMenusItens($pdo);
            $this->mensagem("Garantindo colunas de ícones nos menus...", "info");
            $this->garantirColunasIconeMenus($pdo);
            $this->mensagem("Garantindo coluna cpf em usuarios...", "info");
            $this->garantirColunaCpfUsuarios($pdo);
            $this->mensagem("Garantindo coluna de validação em usuarios...", "info");
            $this->garantirColunaTokenValidacaoUsuarios($pdo);
            $this->mensagem("Garantindo colunas de recuperação de senha...", "info");
            $this->garantirColunaTokenRecuperacaoUsuarios($pdo);
            $this->mensagem("Garantindo coluna de troca de senha obrigatória...", "info");
            $this->garantirColunaPrecisaTrocarSenhaUsuarios($pdo);
            $this->mensagem("Criando a tabela carousels...", "info");
            $this->criarTabelaCarousels($pdo);
            $this->mensagem("Criando a tabela redes_sociais...", "info");
            $this->criarTabelaRedesSociais($pdo);
            $this->mensagem("Criando a tabela newsletter...", "info");
            $this->criarTabelaNewsletter($pdo);
            $this->mensagem("Criando a tabela auditoria...", "info");
            $this->criarTabelaAuditoria($pdo);
            $this->mensagem("Criando a tabela favoritos...", "info");
            $this->criarTabelaFavoritos($pdo);
            $this->mensagem("Criando a tabela anexos...", "info");
            $this->criarTabelaAnexos($pdo);
            $this->mensagem("Criando a tabela historico_posts...", "info");
            $this->criarTabelaHistoricoPosts($pdo);
            $this->mensagem("Criando a tabela historico_posts_eventos...", "info");
            $this->criarTabelaHistoricoPostsEventos($pdo);
            $this->mensagem("Criando a tabela post_revisoes...", "info");
            $this->criarTabelaPostRevisoes($pdo);

            $this->mensagem("Banco de dados e tabelas criados com sucesso!", "success");
            $this->sucesso = true;
            $this->mensagemSucesso = 'Parabéns! O banco de dados foi criado e pronto para uso.';
        } catch (Exception $e) {
            $this->mensagem("Erro ao criar o banco de dados: " . $e->getMessage(), "error");
        }

        $this->finalizarInterface();
    }

    private function conectar(): PDO
    {
        $initCommand = PHP_VERSION_ID >= 80500
            ? \Pdo\Mysql::ATTR_INIT_COMMAND
            : PDO::MYSQL_ATTR_INIT_COMMAND;

        $pdo = new PDO(
            "mysql:host={$this->host};port={$this->port}",
            $this->user,
            $this->pass,
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                $initCommand => "SET NAMES utf8mb4"
            ]
        );

        return $pdo;
    }

    private function criarBanco(PDO $pdo): void
    {
        $sql = "CREATE DATABASE IF NOT EXISTS {$this->database} CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci";
        $this->executar($pdo, $sql);
    }

    private function executar(PDO $pdo, string $sql): void
    {
        try {
            $pdo->exec($sql);
        } catch (PDOException $e) {
            throw new Exception($e->getMessage() . PHP_EOL . PHP_EOL . $sql);
        }
    }


    //========================================================================================
    // ======= Criação das tabelas
    //========================================================================================

    /**
     * Cria a tabela usuarios
     *
     * @param PDO $pdo
     * @return void
     */
    private function criarTabelaUsuarios(PDO $pdo): void
    {
        $sql = "CREATE TABLE IF NOT EXISTS usuarios (
                    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    nome VARCHAR(150) NOT NULL,
                    email VARCHAR(150) NOT NULL,
                    senha VARCHAR(255) NOT NULL,
                    telefone VARCHAR(20),
                    cpf VARCHAR(14),
                    avatar VARCHAR(255),
                    biografia TEXT,
                    cep VARCHAR(9) NULL,
                    endereco VARCHAR(150) NULL,
                    numero VARCHAR(10) NULL,
                    bairro VARCHAR(100) NULL,
                    cidade VARCHAR(100) NULL,
                    uf CHAR(2) NULL,
                    complemento VARCHAR(150) NULL,
                    observacao TEXT NULL,
                    token_validacao VARCHAR(255) NULL,
                    token_recuperacao VARCHAR(255) NULL,
                    token_recuperacao_expira_em DATETIME NULL,
                    email_verificado_em DATETIME NULL,
                    ultimo_login DATETIME NULL,
                    precisa_trocar_senha TINYINT(1) NOT NULL DEFAULT 0,
                    status ENUM('ativo', 'inativo', 'bloqueado') DEFAULT 'ativo',
                    cadastrado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    atualizado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP
                    ON UPDATE CURRENT_TIMESTAMP,
                    deletado_em TIMESTAMP NULL,
                    CONSTRAINT uk_usuario_email  UNIQUE(email),
                    CONSTRAINT uk_usuario_cpf   UNIQUE(cpf),
                    INDEX idx_usuario_nome(nome),
                    INDEX idx_usuario_status(status),
                    INDEX idx_usuario_deletado(deletado_em)    )

                    " . self::ENGINE . "
                    " . self::CHARSET . "
                    " . self::COLLATION . ";
            ";
        $this->executar($pdo, $sql);
    }


    /**
     * Cria a tabela de níveis de acesso (Roles).
     *
     * Exemplo:
     * Administrador
     * Gerente
     * Editor
     * Autor
     * Colaborador
     * Assinante
     */
    private function criarTabelaNiveisAcesso(PDO $pdo): void
    {
        $sql = "CREATE TABLE IF NOT EXISTS niveis_acesso (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    nome VARCHAR(100) NOT NULL,
                    slug VARCHAR(100) NOT NULL,
                    descricao VARCHAR(255),
                    cadastrado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    atualizado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    deletado_em TIMESTAMP NULL,

                    CONSTRAINT uk_nivel_slug UNIQUE(slug),
                    CONSTRAINT uk_nivel_nome UNIQUE(nome),

                    INDEX idx_nivel_deletado(deletado_em)
    )

    " . self::ENGINE . "
    " . self::CHARSET . "
    " . self::COLLATION . ";
    ";

        $this->executar($pdo, $sql);
    }


    /**
     * Cria a tabela de permissões do sistema.
     *
     * Esta tabela armazena todas as permissões disponíveis no CMS.
     * Cada permissão pode ser vinculada a um ou mais níveis de acesso
     * através da tabela nivel_permissoes.
     *
     * Exemplos:
     *  - usuarios.index
     *  - usuarios.create
     *  - posts.edit
     *  - configuracoes.update
     */
    private function criarTabelaPermissoes(PDO $pdo): void
    {
        $sql = "CREATE TABLE IF NOT EXISTS permissoes (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(150) NOT NULL,
    slug VARCHAR(150) NOT NULL,
    label_slug VARCHAR(150) NOT NULL,
    modulo VARCHAR(100) NOT NULL,
    descricao VARCHAR(255) NULL,
    cadastrado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT uk_permissoes_slug UNIQUE(slug),
    INDEX idx_permissoes_modulo(modulo),
    INDEX idx_permissoes_nome(nome)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ";
        $this->executar($pdo, $sql);
    }


    /**
     * Relaciona níveis de acesso com permissões.
     */
    private function criarTabelaNivelPermissoes(PDO $pdo): void
    {
        $sql = "

    CREATE TABLE IF NOT EXISTS nivel_permissoes(

        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,

        nivel_id INT UNSIGNED NOT NULL,

        permissao_id INT UNSIGNED NOT NULL,

        cadastrado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

        CONSTRAINT uk_nivel_permissao
            UNIQUE(nivel_id,permissao_id),

        CONSTRAINT fk_np_nivel
            FOREIGN KEY(nivel_id)
            REFERENCES niveis_acesso(id)
            ON DELETE CASCADE,

        CONSTRAINT fk_np_permissao
            FOREIGN KEY(permissao_id)
            REFERENCES permissoes(id)
            ON DELETE CASCADE,

        INDEX idx_np_nivel(nivel_id),

        INDEX idx_np_permissao(permissao_id)

    )

    " . self::ENGINE . "

    " . self::CHARSET . "

    " . self::COLLATION . ";

    ";

        $this->executar($pdo, $sql);
    }






    /**
     * Relaciona usuários com níveis.
     */
    private function criarTabelaUsuarioNiveis(PDO $pdo): void
    {
        $sql = "

    CREATE TABLE IF NOT EXISTS usuario_niveis(

        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,

        usuario_id INT UNSIGNED NOT NULL,

        nivel_id INT UNSIGNED NOT NULL,

        cadastrado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

        CONSTRAINT uk_usuario_nivel
            UNIQUE(usuario_id,nivel_id),

        CONSTRAINT fk_un_usuario
            FOREIGN KEY(usuario_id)
            REFERENCES usuarios(id)
            ON DELETE CASCADE,

        CONSTRAINT fk_un_nivel
            FOREIGN KEY(nivel_id)
            REFERENCES niveis_acesso(id)
            ON DELETE CASCADE,

        INDEX idx_un_usuario(usuario_id),

        INDEX idx_un_nivel(nivel_id)

    )

    " . self::ENGINE . "

    " . self::CHARSET . "

    " . self::COLLATION . ";

    ";

        $this->executar($pdo, $sql);
    }

    private function criarTabelaCategorias(PDO $pdo): void
    {
        $sql = "
                CREATE TABLE IF NOT EXISTS categorias(
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                nome VARCHAR(150) NOT NULL,
                slug VARCHAR(150) NOT NULL,
                descricao TEXT,
                icone VARCHAR(100),
                status ENUM('ativa','inativa') DEFAULT 'ativa',
                cadastrado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                atualizado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                deletado_em TIMESTAMP NULL,
                CONSTRAINT uk_categoria_slug UNIQUE(slug),
                INDEX idx_categoria_nome(nome),
                INDEX idx_categoria_status(status)

    )

    " . self::ENGINE . "

    " . self::CHARSET . "

    " . self::COLLATION . ";

    ";

        $this->executar($pdo, $sql);
    }



    /**
     * Cria a tabela de status dos posts.
     *
     * Esta tabela substitui completamente o uso de ENUM na tabela posts,
     * permitindo adicionar novos status sem alterar a estrutura do banco.
     *
     * Exemplos:
     * - Publicado
     * - Rascunho
     * - Em Revisão
     * - Agendado
     * - Arquivado
     * - Lixeira
     */
    private function criarTabelaPostsStatus(PDO $pdo): void
    {
        $sql = "

    CREATE TABLE IF NOT EXISTS posts_status (

        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,

        nome VARCHAR(100) NOT NULL,

        slug VARCHAR(100) NOT NULL,

        descricao VARCHAR(255) NULL,

        cor VARCHAR(20) DEFAULT '#6c757d',

        icone VARCHAR(100) NULL,

        ordem SMALLINT UNSIGNED DEFAULT 0,

        visivel TINYINT(1) DEFAULT 1,

        editorial TINYINT(1) NOT NULL DEFAULT 0,

        status ENUM(
            'ativo',
            'inativo'
        ) DEFAULT 'ativo',

        cadastrado_em TIMESTAMP NOT NULL
            DEFAULT CURRENT_TIMESTAMP,

        atualizado_em TIMESTAMP NOT NULL
            DEFAULT CURRENT_TIMESTAMP
            ON UPDATE CURRENT_TIMESTAMP,

        deletado_em TIMESTAMP NULL DEFAULT NULL,

        CONSTRAINT uk_posts_status_nome
            UNIQUE(nome),

        CONSTRAINT uk_posts_status_slug
            UNIQUE(slug),

        INDEX idx_posts_status_ordem(ordem),

        INDEX idx_posts_status_visivel(visivel),

        INDEX idx_posts_status_status(status),

        INDEX idx_posts_status_deletado(deletado_em)

    )

    " . self::ENGINE . "

    " . self::CHARSET . "

    " . self::COLLATION . ";

    ";

        $this->executar($pdo, $sql);
    }

    //====================================================================================
    // Cria tabelas do CMS
    //====================================================================================
    /**
     * Cria a tabela de posts.
     *
     * Esta tabela armazena todo o conteúdo do blog.
     */
    private function criarTabelaPosts(PDO $pdo): void
    {
        $sql = "

    CREATE TABLE IF NOT EXISTS posts (

        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,

        usuario_id INT UNSIGNED NOT NULL,

        categoria_id INT UNSIGNED NULL,

        status_id INT UNSIGNED NOT NULL,

        titulo VARCHAR(255) NOT NULL,

        slug VARCHAR(255) NOT NULL,

        resumo TEXT,

        conteudo LONGTEXT NOT NULL,

        imagem_destacada VARCHAR(255),

        visualizacoes INT UNSIGNED DEFAULT 0,

        permitir_comentarios TINYINT(1) DEFAULT 1,

        destaque TINYINT(1) DEFAULT 0,

        publicado_em DATETIME NULL,

        publicado_por INT UNSIGNED NULL,

        arquivar_em DATETIME NULL,

        enviado_revisao_em DATETIME NULL,

        aprovado_por INT UNSIGNED NULL,

        aprovado_em DATETIME NULL,

        rejeitado_por INT UNSIGNED NULL,

        rejeitado_em DATETIME NULL,

        motivo_rejeicao TEXT NULL,

        revisao_pendente TINYINT(1) NOT NULL DEFAULT 0,

        versao_publicada INT UNSIGNED NOT NULL DEFAULT 0,

        cadastrado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

        atualizado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            ON UPDATE CURRENT_TIMESTAMP,

        deletado_em TIMESTAMP NULL,

        CONSTRAINT uk_post_slug
            UNIQUE(slug),

        CONSTRAINT fk_post_usuario
            FOREIGN KEY(usuario_id)
            REFERENCES usuarios(id)
            ON DELETE RESTRICT,

        CONSTRAINT fk_post_categoria
            FOREIGN KEY(categoria_id)
            REFERENCES categorias(id)
            ON DELETE SET NULL,

        CONSTRAINT fk_post_status
            FOREIGN KEY(status_id)
            REFERENCES posts_status(id)
            ON DELETE RESTRICT,

        CONSTRAINT fk_post_aprovado_por
            FOREIGN KEY(aprovado_por)
            REFERENCES usuarios(id)
            ON DELETE SET NULL,

        CONSTRAINT fk_post_rejeitado_por
            FOREIGN KEY(rejeitado_por)
            REFERENCES usuarios(id)
            ON DELETE SET NULL,

        CONSTRAINT fk_post_publicado_por
            FOREIGN KEY(publicado_por)
            REFERENCES usuarios(id)
            ON DELETE SET NULL,

        INDEX idx_post_usuario(usuario_id),

        INDEX idx_post_categoria(categoria_id),

        INDEX idx_post_status(status_id),

        INDEX idx_post_publicado(publicado_em),

        INDEX idx_post_enviado_revisao(enviado_revisao_em),

        INDEX idx_post_revisao_pendente(revisao_pendente),

        INDEX idx_post_aprovado_por(aprovado_por),

        INDEX idx_post_destaque(destaque),

        INDEX idx_post_visualizacoes(visualizacoes),

        INDEX idx_post_deletado(deletado_em),

        FULLTEXT INDEX ft_posts(
            titulo,
            resumo,
            conteudo
        )

    )

    " . self::ENGINE . "

    " . self::CHARSET . "

    " . self::COLLATION . ";

    ";

        $this->executar($pdo, $sql);
    }

    /**
     * Tags utilizadas nos posts.
     */
    private function criarTabelaTags(PDO $pdo): void
    {
        $sql = "

    CREATE TABLE IF NOT EXISTS tags(

        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,

        nome VARCHAR(100) NOT NULL,

        slug VARCHAR(120) NOT NULL,

        descricao TEXT,

        cadastrado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

        atualizado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            ON UPDATE CURRENT_TIMESTAMP,

        deletado_em TIMESTAMP NULL,

        CONSTRAINT uk_tag_slug UNIQUE(slug),

        CONSTRAINT uk_tag_nome UNIQUE(nome),

        INDEX idx_tag_nome(nome)

    )

    " . self::ENGINE . "

    " . self::CHARSET . "

    " . self::COLLATION . ";

    ";

        $this->executar($pdo, $sql);
    }

    private function criarTabelaPostCategorias(PDO $pdo): void
    {
        $sql = "

    CREATE TABLE IF NOT EXISTS post_categoria(

        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,

        post_id INT UNSIGNED NOT NULL,

        categoria_id INT UNSIGNED NOT NULL,

        cadastrado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

        CONSTRAINT uk_post_categoria
            UNIQUE(post_id,categoria_id),

        CONSTRAINT fk_pc_post
            FOREIGN KEY(post_id)
            REFERENCES posts(id)
            ON DELETE CASCADE,

        CONSTRAINT fk_pc_categoria
            FOREIGN KEY(categoria_id)
            REFERENCES categorias(id)
            ON DELETE CASCADE,

        INDEX idx_pc_post(post_id),

        INDEX idx_pc_categoria(categoria_id)

    )

    " . self::ENGINE . "

    " . self::CHARSET . "

    " . self::COLLATION . ";

    ";

        $this->executar($pdo, $sql);
    }

    private function criarTabelaPostTags(PDO $pdo): void
    {
        $sql = "CREATE TABLE IF NOT EXISTS post_tags(
                    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    post_id INT UNSIGNED NOT NULL,
                    tag_id INT UNSIGNED NOT NULL,
                    cadastrado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    CONSTRAINT uk_post_tag UNIQUE(post_id,tag_id),
                    CONSTRAINT fk_pt_post FOREIGN KEY(post_id) REFERENCES posts(id) ON DELETE CASCADE,
                    CONSTRAINT fk_pt_tag FOREIGN KEY(tag_id) REFERENCES tags(id) ON DELETE CASCADE,
                    INDEX idx_pt_post(post_id),
                    INDEX idx_pt_tag(tag_id)
                    )
                " . self::ENGINE . "
                " . self::CHARSET . "
                " . self::COLLATION . ";

    ";

        $this->executar($pdo, $sql);
    }

    /**
     * Biblioteca de mídias.
     */
    private function criarTabelaMidias(PDO $pdo): void
    {
        $sql = "

    CREATE TABLE IF NOT EXISTS midias(

        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,

        usuario_id INT UNSIGNED NOT NULL,

        nome_original VARCHAR(255) NOT NULL,

        nome_arquivo VARCHAR(255) NOT NULL,

        caminho VARCHAR(255) NOT NULL,

        extensao VARCHAR(20),

        mime_type VARCHAR(100),

        tamanho INT UNSIGNED,

        largura INT UNSIGNED NULL,

        altura INT UNSIGNED NULL,

        legenda VARCHAR(255),

        texto_alternativo VARCHAR(255),

        hash VARCHAR(64),

        cadastrado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

        atualizado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            ON UPDATE CURRENT_TIMESTAMP,

        deletado_em TIMESTAMP NULL,

        CONSTRAINT fk_midia_usuario
            FOREIGN KEY(usuario_id)
            REFERENCES usuarios(id)
            ON DELETE CASCADE,

        INDEX idx_midia_usuario(usuario_id),

        INDEX idx_midia_hash(hash),

        INDEX idx_midia_nome(nome_arquivo)

    )

    " . self::ENGINE . "

    " . self::CHARSET . "

    " . self::COLLATION . ";

    ";

        $this->executar($pdo, $sql);
    }

    private function criarTabelaPostMidias(PDO $pdo): void
    {
        $sql = "

    CREATE TABLE IF NOT EXISTS post_midias(

        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,

        post_id INT UNSIGNED NOT NULL,

        midia_id INT UNSIGNED NOT NULL,

        ordem INT DEFAULT 0,

        cadastrado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

        CONSTRAINT uk_post_midia
            UNIQUE(post_id,midia_id),

        CONSTRAINT fk_pm_post
            FOREIGN KEY(post_id)
            REFERENCES posts(id)
            ON DELETE CASCADE,

        CONSTRAINT fk_pm_midia
            FOREIGN KEY(midia_id)
            REFERENCES midias(id)
            ON DELETE CASCADE

    )

    " . self::ENGINE . "

    " . self::CHARSET . "

    " . self::COLLATION . ";

    ";

        $this->executar($pdo, $sql);
    }

    private function criarTabelaSeo(PDO $pdo): void
    {
        $sql = "

    CREATE TABLE IF NOT EXISTS seo(

        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,

        entidade VARCHAR(50) NOT NULL,

        entidade_id INT UNSIGNED NOT NULL,

        meta_title VARCHAR(255),

        meta_description TEXT,

        keywords TEXT,

        canonical VARCHAR(255),

        robots VARCHAR(50),

        og_title VARCHAR(255),

        og_description TEXT,

        og_image VARCHAR(255),

        twitter_title VARCHAR(255),

        twitter_description TEXT,

        twitter_image VARCHAR(255),

        INDEX idx_seo(entidade,entidade_id)

    )

    " . self::ENGINE . "

    " . self::CHARSET . "

    " . self::COLLATION . ";

    ";

        $this->executar($pdo, $sql);
    }
    private function criarTabelaContatos(PDO $pdo): void
    {
        $sql = "

    CREATE TABLE IF NOT EXISTS contatos(

        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,

        nome VARCHAR(150),

        email VARCHAR(150),

        telefone VARCHAR(30),

        assunto VARCHAR(255),

        mensagem TEXT,

        lido TINYINT(1) DEFAULT 0,

        cadastrado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

        INDEX idx_contato_lido(lido),

        INDEX idx_contato_email(email)

    )

    " . self::ENGINE . "

    " . self::CHARSET . "

    " . self::COLLATION . ";

    ";

        $this->executar($pdo, $sql);
    }

    private function criarTabelaNotificacoes(PDO $pdo): void
    {
        $sql = "
    CREATE TABLE IF NOT EXISTS notificacoes (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        usuario_id INT UNSIGNED NULL DEFAULT NULL,
        criado_por_id INT UNSIGNED NULL DEFAULT NULL,
        titulo VARCHAR(150) NOT NULL,
        mensagem TEXT NOT NULL,
        tipo ENUM('primary', 'info', 'success', 'warning', 'danger') NOT NULL DEFAULT 'info',
        icone VARCHAR(100) NOT NULL DEFAULT 'bi bi-bell-fill',
        url VARCHAR(255) NULL DEFAULT NULL,
        lido TINYINT(1) NOT NULL DEFAULT 0,
        cadastrado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        atualizado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        deletado_em TIMESTAMP NULL DEFAULT NULL,
        CONSTRAINT fk_notificacao_usuario
            FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
            ON DELETE SET NULL,
        CONSTRAINT fk_notificacao_criador
            FOREIGN KEY (criado_por_id) REFERENCES usuarios(id)
            ON DELETE SET NULL,
        INDEX idx_notificacao_usuario (usuario_id),
        INDEX idx_notificacao_lido (lido),
        INDEX idx_notificacao_tipo (tipo),
        INDEX idx_notificacao_cadastrado (cadastrado_em),
        INDEX idx_notificacao_deletado (deletado_em)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ";

        $this->executar($pdo, $sql);
    }


    private function criarTabelaPaginas(PDO $pdo): void
    {
        $sql = "

    CREATE TABLE IF NOT EXISTS paginas(

        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,

        usuario_id INT UNSIGNED,

        titulo VARCHAR(255),

        slug VARCHAR(255),

        resumo TEXT,

        conteudo LONGTEXT,

        template VARCHAR(100),

        ordem INT DEFAULT 0,

        status ENUM(
            'rascunho',
            'publicado'
        ) DEFAULT 'rascunho',

        cadastrado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

        atualizado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            ON UPDATE CURRENT_TIMESTAMP,

        CONSTRAINT uk_pagina_slug
            UNIQUE(slug),

        CONSTRAINT fk_pagina_usuario
            FOREIGN KEY(usuario_id)
            REFERENCES usuarios(id)
            ON DELETE SET NULL

    )

    " . self::ENGINE . "

    " . self::CHARSET . "

    " . self::COLLATION . ";

    ";

        $this->executar($pdo, $sql);
    }


    private function criarTabelaConfiguracoes(PDO $pdo): void
    {
        $sql = "

    CREATE TABLE IF NOT EXISTS configuracoes(

        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,

        grupo VARCHAR(80),

        chave VARCHAR(120),

        valor LONGTEXT,

        tipo VARCHAR(50),

        descricao TEXT,

        autoload TINYINT(1) DEFAULT 1,

        CONSTRAINT uk_config
            UNIQUE(chave)

    )

    " . self::ENGINE . "

    " . self::CHARSET . "

    " . self::COLLATION . ";

    ";

        $this->executar($pdo, $sql);
    }

    private function criarTabelaLogs(PDO $pdo): void
    {
        $sql = "

    CREATE TABLE IF NOT EXISTS logs_atividade(

        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,

        usuario_id INT UNSIGNED,

        modulo VARCHAR(100),

        ip VARCHAR(45),

        navegador VARCHAR(255),

        acao VARCHAR(150),

        entidade VARCHAR(100),

        entidade_id INT UNSIGNED,

        detalhes JSON,

        resultado VARCHAR(20),

        cadastrado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

        CONSTRAINT fk_log_usuario
            FOREIGN KEY(usuario_id)
            REFERENCES usuarios(id)
            ON DELETE SET NULL,

        INDEX idx_log_usuario(usuario_id),

        INDEX idx_log_acao(acao),

        INDEX idx_log_entidade(entidade, entidade_id),

        INDEX idx_log_data(cadastrado_em),

        INDEX idx_log_usuario_data(usuario_id, cadastrado_em),

        INDEX idx_log_modulo_data(modulo, cadastrado_em)

    )

    " . self::ENGINE . "

    " . self::CHARSET . "

    " . self::COLLATION . ";

    ";

        $this->executar($pdo, $sql);
    }

    /**
     * Cria a tabela de comentários.
     *
     * Permite:
     * - Comentários de usuários autenticados;
     * - Comentários de visitantes;
     * - Respostas (comentários aninhados);
     * - Aprovação/moderação;
     * - Curtidas;
     * - Denúncias;
     * - Soft Delete.
     */
    private function criarTabelaComentarios(PDO $pdo): void
    {
        $sql = "CREATE TABLE IF NOT EXISTS comentarios (
                    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    post_id INT UNSIGNED NOT NULL,
                    usuario_id INT UNSIGNED NULL,
                    comentario_pai_id INT UNSIGNED NULL,
                    nome VARCHAR(150) NULL,
                    email VARCHAR(150) NULL,
                    site VARCHAR(255) NULL,
                    comentario TEXT NOT NULL,
                    ip VARCHAR(45) NULL,
                    user_agent VARCHAR(500) NULL,
                    curtidas INT UNSIGNED DEFAULT 0,
                    denuncias INT UNSIGNED DEFAULT 0,
                    aprovado TINYINT(1) DEFAULT 0,
                    fixado TINYINT(1) DEFAULT 0,
                    status ENUM('pendente', 'aprovado', 'rejeitado', 'spam') DEFAULT 'pendente',
                    cadastrado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    atualizado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    deletado_em TIMESTAMP NULL DEFAULT NULL,
        CONSTRAINT fk_comentario_post FOREIGN KEY (post_id) REFERENCES posts(id) ON DELETE CASCADE,
        CONSTRAINT fk_comentario_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE SET NULL,
        CONSTRAINT fk_comentario_pai FOREIGN KEY (comentario_pai_id) REFERENCES comentarios(id) ON DELETE CASCADE,
        INDEX idx_comentario_post(post_id),
        INDEX idx_comentario_usuario(usuario_id),
        INDEX idx_comentario_pai(comentario_pai_id),
        INDEX idx_comentario_status(status),
        INDEX idx_comentario_aprovado(aprovado),
        INDEX idx_comentario_data(cadastrado_em),
        FULLTEXT INDEX ft_comentario(comentario)
    )

    " . self::ENGINE . "

    " . self::CHARSET . "

    " . self::COLLATION . ";

    ";

        $this->executar($pdo, $sql);
    }


    /**
     * Cria a tabela de menus.
     *
     * Um menu representa um conjunto de itens.
     *
     * Exemplos:
     * - Principal
     * - Rodapé
     * - Sidebar
     * - Menu Mobile
     */
    private function criarTabelaMenus(PDO $pdo): void
    {
        $sql = "CREATE TABLE IF NOT EXISTS menus (
                    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    nome VARCHAR(150) NOT NULL,
                    slug VARCHAR(150) NOT NULL,
                    descricao VARCHAR(255) NULL,
                    localizacao VARCHAR(100) NULL,
                    icone VARCHAR(100) NULL,
                    status ENUM('ativo', 'inativo') DEFAULT 'inativo',
                    cadastrado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    atualizado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    deletado_em TIMESTAMP NULL,
                CONSTRAINT uk_menu_nome UNIQUE(nome),
                CONSTRAINT uk_menu_slug UNIQUE(slug),
        INDEX idx_menu_status(status),
        INDEX idx_menu_localizacao(localizacao)
    )
    " . self::ENGINE . " " . self::CHARSET . " " . self::COLLATION . ";
    ";
        $this->executar($pdo, $sql);
    }

    /**
     * Cria a tabela de itens de menus.
     */
    private function criarTabelaMenusItens(PDO $pdo): void
    {
        $sql = "CREATE TABLE IF NOT EXISTS menus_itens (
                    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    menu_id INT UNSIGNED NOT NULL,
                    parent_id INT UNSIGNED NULL,
                    titulo VARCHAR(150) NOT NULL,
                    url VARCHAR(255) NULL,
                    target VARCHAR(20) DEFAULT '_self',
                    classe_css VARCHAR(100) NULL,
                    icone VARCHAR(100) NULL,
                    ordem INT DEFAULT 0,
                    cadastrado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    atualizado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    deletado_em TIMESTAMP NULL,
                CONSTRAINT fk_mi_menu FOREIGN KEY (menu_id) REFERENCES menus (id) ON DELETE CASCADE,
                CONSTRAINT fk_mi_parent FOREIGN KEY (parent_id) REFERENCES menus_itens (id) ON DELETE SET NULL,
            INDEX idx_mi_menu (menu_id),
            INDEX idx_mi_parent (parent_id),
            INDEX idx_mi_ordem (ordem)
    ) " . self::ENGINE . " " . self::CHARSET . " " . self::COLLATION . ";";
        $this->executar($pdo, $sql);
    }

    private function garantirColunasIconeMenus(PDO $pdo): void
    {
        $this->adicionarColunaSeNaoExistir($pdo, 'menus', 'icone', "ALTER TABLE menus ADD COLUMN icone VARCHAR(100) NULL AFTER localizacao");
        $this->adicionarColunaSeNaoExistir($pdo, 'menus_itens', 'icone', "ALTER TABLE menus_itens ADD COLUMN icone VARCHAR(100) NULL AFTER classe_css");
    }

    private function adicionarColunaSeNaoExistir(PDO $pdo, string $tabela, string $coluna, string $sql): void
    {
        $stmt = $pdo->query("SHOW COLUMNS FROM {$tabela} LIKE '{$coluna}'");
        if ($stmt->fetch() === false) {
            $this->executar($pdo, $sql);
        }
    }

    /**
     * Garante a existência da coluna cpf (única e opcional) na tabela usuarios.
     *
     * Em bancos já existentes, adiciona a coluna e o índice UNIQUE quando necessário.
     */
    private function garantirColunaCpfUsuarios(PDO $pdo): void
    {
        $this->adicionarColunaSeNaoExistir(
            $pdo,
            'usuarios',
            'cpf',
            "ALTER TABLE usuarios ADD COLUMN cpf VARCHAR(14) NULL AFTER telefone"
        );

        $this->adicionarIndiceSeNaoExistir(
            $pdo,
            'usuarios',
            'uk_usuario_cpf',
            "ALTER TABLE usuarios ADD CONSTRAINT uk_usuario_cpf UNIQUE(cpf)"
        );
    }

    private function adicionarIndiceSeNaoExistir(PDO $pdo, string $tabela, string $indice, string $sql): void
    {
        $stmt = $pdo->query("SHOW INDEX FROM {$tabela} WHERE Key_name = '{$indice}'");
        if ($stmt->fetch() === false) {
            $this->executar($pdo, $sql);
        }
    }

    /**
     * Garante a existência da coluna token_validacao na tabela usuarios,
     * usada no auto-cadastro para validar o e-mail.
     */
    private function garantirColunaTokenValidacaoUsuarios(PDO $pdo): void
    {
        $this->adicionarColunaSeNaoExistir(
            $pdo,
            'usuarios',
            'token_validacao',
            "ALTER TABLE usuarios ADD COLUMN token_validacao VARCHAR(255) NULL AFTER token_lembrar"
        );
    }

    /**
     * Garante a existência das colunas de recuperação de senha
     * (token_recuperacao e token_recuperacao_expira_em) na tabela usuarios.
     */
    private function garantirColunaTokenRecuperacaoUsuarios(PDO $pdo): void
    {
        $this->adicionarColunaSeNaoExistir(
            $pdo,
            'usuarios',
            'token_recuperacao',
            "ALTER TABLE usuarios ADD COLUMN token_recuperacao VARCHAR(255) NULL AFTER token_validacao"
        );

        $this->adicionarColunaSeNaoExistir(
            $pdo,
            'usuarios',
            'token_recuperacao_expira_em',
            "ALTER TABLE usuarios ADD COLUMN token_recuperacao_expira_em DATETIME NULL AFTER token_recuperacao"
        );
    }

    /**
     * Garante a existência da coluna precisa_trocar_senha na tabela usuarios.
     *
     * Quando marcada como 1, o usuário é obrigado a trocar a senha no próximo
     * login (usada para contas criadas pelo seeder com senha padrão).
     */
    private function garantirColunaPrecisaTrocarSenhaUsuarios(PDO $pdo): void
    {
        $this->adicionarColunaSeNaoExistir(
            $pdo,
            'usuarios',
            'precisa_trocar_senha',
            "ALTER TABLE usuarios ADD COLUMN precisa_trocar_senha TINYINT(1) NOT NULL DEFAULT 0 AFTER ultimo_login"
        );
    }

    /**
     * Cria a tabela de carousels.
     */
    private function criarTabelaCarousels(PDO $pdo): void
    {
        $sql = "CREATE TABLE IF NOT EXISTS carousels (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        titulo VARCHAR(255) NULL,
        mostrar_titulo TINYINT(1) NOT NULL DEFAULT 1,
        titulo_cor VARCHAR(50) NULL DEFAULT 'text-white',
        titulo_posicao VARCHAR(50) NULL DEFAULT 'text-center',
        subtitulo VARCHAR(255) NULL,
        mostrar_subtitulo TINYINT(1) NOT NULL DEFAULT 1,
        subtitulo_cor VARCHAR(50) NULL DEFAULT 'text-light',
        subtitulo_posicao VARCHAR(50) NULL DEFAULT 'text-center',
        descricao TEXT NULL,
        imagem VARCHAR(255) NOT NULL,
        url VARCHAR(255) NULL,
        ordem INT DEFAULT 0,
        status ENUM('ativo', 'inativo') DEFAULT 'ativo',
        inicio_publicacao DATETIME NULL,
        fim_publicacao DATETIME NULL,
        botao VARCHAR(100) NULL,
        mostrar_botao TINYINT(1) NOT NULL DEFAULT 1,
        botao_cor VARCHAR(50) NULL DEFAULT 'btn-primary',
        botao_posicao VARCHAR(50) NULL DEFAULT 'text-center',
        cadastrado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        atualizado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        deletado_em TIMESTAMP NULL,
        INDEX idx_carousel_status (status),
        INDEX idx_carousel_ordem (ordem)
    ) " . self::ENGINE . " " . self::CHARSET . " " . self::COLLATION . ";";

        $this->executar($pdo, $sql);
    }

    /**
     * Cria a tabela de redes sociais.
     */
    private function criarTabelaRedesSociais(PDO $pdo): void
    {
        $sql = "CREATE TABLE IF NOT EXISTS redes_sociais (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        nome VARCHAR(100) NOT NULL,
        slug VARCHAR(100) NOT NULL,
        url VARCHAR(255) NOT NULL,
        icone VARCHAR(100) NULL,
        ordem INT DEFAULT 0,
        status ENUM('ativo', 'inativo') DEFAULT 'ativo',
        cadastrado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        atualizado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        deletado_em TIMESTAMP NULL,
        CONSTRAINT uk_rede_social_slug UNIQUE (slug),
        CONSTRAINT uk_rede_social_nome UNIQUE (nome),
        INDEX idx_rede_social_status (status),
        INDEX idx_rede_social_ordem (ordem)
    ) " . self::ENGINE . " " . self::CHARSET . " " . self::COLLATION . ";";

        $this->executar($pdo, $sql);
    }

    /**
     * Cria a tabela de newsletter.
     */
    private function criarTabelaNewsletter(PDO $pdo): void
    {
        $sql = "CREATE TABLE IF NOT EXISTS newsletter (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        nome VARCHAR(150) NULL,
        email VARCHAR(150) NOT NULL,
        status ENUM('ativo', 'inativo', 'cancelado') DEFAULT 'ativo',
        token_cancelamento VARCHAR(255) NULL,
        cadastrado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        atualizado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        deletado_em TIMESTAMP NULL,
        CONSTRAINT uk_newsletter_email UNIQUE (email),
        INDEX idx_newsletter_status (status)
    ) " . self::ENGINE . " " . self::CHARSET . " " . self::COLLATION . ";";

        $this->executar($pdo, $sql);
    }

    /**
     * Cria a tabela de auditoria.
     */
    private function criarTabelaAuditoria(PDO $pdo): void
    {
        $sql = "CREATE TABLE IF NOT EXISTS auditoria (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        usuario_id INT UNSIGNED NULL,
        ip VARCHAR(45) NULL,
        evento VARCHAR(100) NOT NULL,
        tabela VARCHAR(100) NOT NULL,
        registro_id INT UNSIGNED NOT NULL,
        antes JSON NULL,
        depois JSON NULL,
        cadastrado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        CONSTRAINT fk_auditoria_usuario
            FOREIGN KEY (usuario_id)
            REFERENCES usuarios (id)
            ON DELETE SET NULL,
        INDEX idx_auditoria_usuario (usuario_id),
        INDEX idx_auditoria_evento (evento),
        INDEX idx_auditoria_tabela_registro (tabela, registro_id),
        INDEX idx_auditoria_data (cadastrado_em),
        INDEX idx_auditoria_tabela_data (tabela, cadastrado_em),
        INDEX idx_auditoria_registro_data (tabela, registro_id, cadastrado_em)
    ) " . self::ENGINE . " " . self::CHARSET . " " . self::COLLATION . ";";

        $this->executar($pdo, $sql);
    }

    /**
     * Cria a tabela de favoritos.
     */
    private function criarTabelaFavoritos(PDO $pdo): void
    {
        $sql = "CREATE TABLE IF NOT EXISTS favoritos (
                    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    usuario_id INT UNSIGNED NOT NULL,
                    post_id INT UNSIGNED NOT NULL,
                    cadastrado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                CONSTRAINT uk_favorito UNIQUE (usuario_id, post_id),
                CONSTRAINT fk_favorito_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id) ON DELETE CASCADE,
                CONSTRAINT fk_favorito_post FOREIGN KEY (post_id) REFERENCES posts (id) ON DELETE CASCADE,
                INDEX idx_favorito_usuario (usuario_id),
                INDEX idx_favorito_post (post_id)
            ) " . self::ENGINE . " " . self::CHARSET . " " . self::COLLATION . ";";
        $this->executar($pdo, $sql);
    }

    /**
     * Cria a tabela de anexos.
     */
    private function criarTabelaAnexos(PDO $pdo): void
    {
        $sql = "CREATE TABLE IF NOT EXISTS anexos (
                    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    post_id INT UNSIGNED NOT NULL,
                    usuario_id INT UNSIGNED NOT NULL,
                    nome_original VARCHAR(255) NOT NULL,
                    nome_arquivo VARCHAR(255) NOT NULL,
                    caminho VARCHAR(255) NOT NULL,
                    extensao VARCHAR(20) NULL,
                    mime_type VARCHAR(100) NULL,
                    tamanho INT UNSIGNED NULL,
                    downloads INT UNSIGNED DEFAULT 0,
                    cadastrado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    atualizado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    deletado_em TIMESTAMP NULL,
                CONSTRAINT fk_anexo_post FOREIGN KEY (post_id) REFERENCES posts (id) ON DELETE CASCADE,
                CONSTRAINT fk_anexo_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id) ON DELETE CASCADE,
                INDEX idx_anexo_post (post_id),
                INDEX idx_anexo_usuario (usuario_id)
            ) " . self::ENGINE . " " . self::CHARSET . " " . self::COLLATION . ";";
        $this->executar($pdo, $sql);
    }

    /**
     * Cria a tabela de histórico de revisões dos posts.
     */
    private function criarTabelaHistoricoPosts(PDO $pdo): void
    {
        $sql = "CREATE TABLE IF NOT EXISTS historico_posts (
                    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    post_id INT UNSIGNED NOT NULL,
                    usuario_id INT UNSIGNED NOT NULL,
                    titulo VARCHAR(255) NOT NULL,
                    resumo TEXT NULL,
                    conteudo LONGTEXT NOT NULL,
                    versao INT UNSIGNED DEFAULT 1,
                    cadastrado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                CONSTRAINT fk_historico_post FOREIGN KEY (post_id) REFERENCES posts (id) ON DELETE CASCADE,
                CONSTRAINT fk_historico_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id) ON DELETE CASCADE,
                    INDEX idx_historico_post (post_id),
                    INDEX idx_historico_usuario (usuario_id)
            ) " . self::ENGINE . " " . self::CHARSET . " " . self::COLLATION . ";";
        $this->executar($pdo, $sql);
    }

    /**
     * Cria a tabela de HISTÓRICO EDITORIAL dos posts.
     *
     * Registra cada ação do fluxo (criação, envio para revisão, aprovação,
     * rejeição, publicação, arquivamento, exclusão) com o status anterior e
     * o novo. É separada de `historico_posts`, que guarda o snapshot das
     * VERSÕES do conteúdo.
     */
    private function criarTabelaHistoricoPostsEventos(PDO $pdo): void
    {
        $sql = "CREATE TABLE IF NOT EXISTS historico_posts_eventos (
                    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    post_id INT UNSIGNED NOT NULL,
                    usuario_id INT UNSIGNED NULL,
                    acao VARCHAR(100) NOT NULL,
                    status_anterior VARCHAR(50) NULL,
                    status_novo VARCHAR(50) NULL,
                    observacao TEXT NULL,
                    dados_anteriores JSON NULL,
                    dados_novos JSON NULL,
                    ip VARCHAR(45) NULL,
                    user_agent VARCHAR(255) NULL,
                    cadastrado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                CONSTRAINT fk_hpe_post FOREIGN KEY (post_id) REFERENCES posts (id) ON DELETE RESTRICT,
                CONSTRAINT fk_hpe_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id) ON DELETE SET NULL,
                    INDEX idx_hpe_post (post_id),
                    INDEX idx_hpe_usuario (usuario_id),
                    INDEX idx_hpe_acao (acao),
                    INDEX idx_hpe_post_data (post_id, cadastrado_em),
                    INDEX idx_hpe_data (cadastrado_em)
            ) " . self::ENGINE . " " . self::CHARSET . " " . self::COLLATION . ";";
        $this->executar($pdo, $sql);
    }

    /**
     * Cria a tabela de REVISÕES DE TRABALHO dos posts já publicados.
     *
     * Enquanto houver revisão com estado 'pendente', a versão pública do post
     * permanece no ar. Só a aprovação copia o conteúdo da revisão para o post.
     */
    private function criarTabelaPostRevisoes(PDO $pdo): void
    {
        $sql = "CREATE TABLE IF NOT EXISTS post_revisoes (
                    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    post_id INT UNSIGNED NOT NULL,
                    autor_id INT UNSIGNED NULL,
                    titulo VARCHAR(255) NOT NULL,
                    resumo TEXT NULL,
                    conteudo LONGTEXT NOT NULL,
                    slug VARCHAR(255) NOT NULL,
                    imagem_destacada VARCHAR(255) NULL,
                    categoria_id INT UNSIGNED NULL,
                    versao INT UNSIGNED NOT NULL DEFAULT 1,
                    estado ENUM('pendente','aprovada','rejeitada','descartada') NOT NULL DEFAULT 'pendente',
                    observacao TEXT NULL,
                    criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    revisado_por INT UNSIGNED NULL,
                    revisado_em DATETIME NULL,
                CONSTRAINT fk_pr_post FOREIGN KEY (post_id) REFERENCES posts (id) ON DELETE CASCADE,
                CONSTRAINT fk_pr_autor FOREIGN KEY (autor_id) REFERENCES usuarios (id) ON DELETE SET NULL,
                CONSTRAINT fk_pr_categoria FOREIGN KEY (categoria_id) REFERENCES categorias (id) ON DELETE SET NULL,
                CONSTRAINT fk_pr_revisor FOREIGN KEY (revisado_por) REFERENCES usuarios (id) ON DELETE SET NULL,
                    INDEX idx_pr_post (post_id),
                    INDEX idx_pr_post_estado (post_id, estado),
                    INDEX idx_pr_autor (autor_id),
                    INDEX idx_pr_estado (estado)
            ) " . self::ENGINE . " " . self::CHARSET . " " . self::COLLATION . ";";
        $this->executar($pdo, $sql);
    }
}
