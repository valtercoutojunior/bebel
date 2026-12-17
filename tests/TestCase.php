<?php

namespace Tests;

use App\Database\Conexao;
use App\Models\PostStatusModel;
use App\Suporte\Ator;
use PDO;
use PHPUnit\Framework\TestCase as BaseTestCase;

/**
 * Base dos testes.
 *
 * Os testes rodam contra o banco configurado no `.env`. Para não sujar o
 * ambiente de desenvolvimento, tudo que é criado é marcado com o prefixo
 * `PHPUNIT` e removido no `tearDown`.
 */
abstract class TestCase extends BaseTestCase
{
    /** Prefixos usados para identificar os registros criados pelos testes. */
    protected const MARCA = 'PHPUNIT';

    /** @var array<int, int> ids de posts criados durante o teste */
    protected array $postsCriados = [];

    /** @var array<int, int> ids de usuários criados durante o teste */
    protected array $usuariosCriados = [];

    protected function tearDown(): void
    {
        $this->limparPosts();
        $this->limparUsuarios();

        PostStatusModel::limparCache();

        parent::tearDown();
    }

    /* ---------------------------------------------------------------------
     |  Banco
     | -------------------------------------------------------------------- */

    protected function db(): PDO
    {
        return Conexao::getInstancia();
    }

    /**
     * Executa uma consulta com parâmetros vinculados.
     *
     * @param array<string, mixed> $params
     * @return array<int, array<string, mixed>>
     */
    protected function consultar(string $sql, array $params = []): array
    {
        $stmt = $this->db()->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Primeira coluna da primeira linha (ou null).
     *
     * @param array<string, mixed> $params
     */
    protected function valor(string $sql, array $params = []): mixed
    {
        $stmt = $this->db()->prepare($sql);
        $stmt->execute($params);

        $resultado = $stmt->fetch(PDO::FETCH_NUM);

        return $resultado === false ? null : $resultado[0];
    }

    /* ---------------------------------------------------------------------
     |  Usuários e atores
     | -------------------------------------------------------------------- */

    /**
     * Cria um usuário de teste com o nível indicado.
     */
    protected function criarUsuario(string $nome, string $slugNivel): int
    {
        $db = $this->db();

        $email = strtolower(self::MARCA . '.' . $slugNivel . '.' . uniqid('', false) . '@teste.local');

        $stmt = $db->prepare(
            'INSERT INTO usuarios (nome, email, senha, status, email_verificado_em)
             VALUES (:nome, :email, :senha, "ativo", NOW())'
        );

        $stmt->execute([
            'nome'  => $nome,
            'email' => $email,
            'senha' => password_hash('123456', PASSWORD_DEFAULT),
        ]);

        $usuarioId = (int) $db->lastInsertId();

        $nivelId = (int) $this->valor('SELECT id FROM niveis_acesso WHERE slug = :slug', ['slug' => $slugNivel]);

        if ($nivelId > 0) {
            $vinculo = $db->prepare('INSERT INTO usuario_niveis (usuario_id, nivel_id) VALUES (:usuario, :nivel)');
            $vinculo->execute(['usuario' => $usuarioId, 'nivel' => $nivelId]);
        }

        $this->usuariosCriados[] = $usuarioId;

        return $usuarioId;
    }

    /**
     * Ator de teste com as permissões informadas.
     *
     * @param array<int, string> $permissoes
     */
    protected function ator(int $id, array $permissoes = [], bool $superAdmin = false): Ator
    {
        return new Ator($id, $permissoes, $superAdmin);
    }

    /**
     * Ator com o conjunto de permissões do nível editorial informado.
     *
     * @param array<int, string> $extra
     */
    protected function atorComPermissoesDoNivel(string $slugNivel, array $extra = []): Ator
    {
        $usuarioId = $this->criarUsuario('Teste ' . $slugNivel, $slugNivel);

        $permissoes = $this->consultar(
            'SELECT p.slug
             FROM nivel_permissoes AS np
             INNER JOIN permissoes AS p ON p.id = np.permissao_id
             INNER JOIN niveis_acesso AS n ON n.id = np.nivel_id
             WHERE n.slug = :slug',
            ['slug' => $slugNivel]
        );

        $slugs = array_map(static fn(array $linha): string => (string) $linha['slug'], $permissoes);

        return $this->ator($usuarioId, array_values(array_unique(array_merge($slugs, $extra))), $slugNivel === 'super_administrador');
    }

    /* ---------------------------------------------------------------------
     |  Posts
     | -------------------------------------------------------------------- */

    /**
     * Cria um post de teste direto no banco (sem passar pelo fluxo).
     */
    protected function criarPostDireto(int $autorId, string $statusSlug = 'rascunho', array $extra = []): int
    {
        $db = $this->db();

        $statusId = (int) PostStatusModel::idPorSlug($statusSlug);

        if ($statusId === 0) {
            $this->fail("Status '{$statusSlug}' não existe no banco.");
        }

        $marca   = self::MARCA . ' ' . uniqid('', false);
        $titulo  = $extra['titulo'] ?? ($marca . ' post de teste');
        $slug    = $extra['slug'] ?? (strtolower(str_replace(' ', '-', $marca)));
        $conteudo = $extra['conteudo'] ?? 'Conteúdo de teste ' . $marca;

        $stmt = $db->prepare(
            'INSERT INTO posts (usuario_id, status_id, titulo, slug, resumo, conteudo, versao_publicada, revisao_pendente)
             VALUES (:usuario_id, :status_id, :titulo, :slug, :resumo, :conteudo, :versao_publicada, :revisao_pendente)'
        );

        $stmt->execute([
            'usuario_id'        => $autorId,
            'status_id'         => $statusId,
            'titulo'            => $titulo,
            'slug'              => $slug,
            'resumo'            => 'Resumo ' . $marca,
            'conteudo'          => $conteudo,
            'versao_publicada' => $extra['versao_publicada'] ?? 0,
            'revisao_pendente' => $extra['revisao_pendente'] ?? 0,
        ]);

        $postId = (int) $db->lastInsertId();

        $this->postsCriados[] = $postId;

        return $postId;
    }

    /**
     * Slug do status atual de um post.
     */
    protected function statusDoPost(int $postId): ?string
    {
        return $this->valor(
            'SELECT ps.slug FROM posts AS po
             INNER JOIN posts_status AS ps ON ps.id = po.status_id
             WHERE po.id = :id',
            ['id' => $postId]
        );
    }

    /* ---------------------------------------------------------------------
     |  Limpeza
     | -------------------------------------------------------------------- */

    protected function limparPosts(): void
    {
        if ($this->postsCriados === []) {
            return;
        }

        $ids = array_map('intval', $this->postsCriados);
        $marcadores = implode(',', array_fill(0, count($ids), '?'));

        $db = $this->db();

        $db->prepare("DELETE FROM historico_posts_eventos WHERE post_id IN ({$marcadores})")->execute($ids);
        $db->prepare("DELETE FROM historico_posts WHERE post_id IN ({$marcadores})")->execute($ids);
        $db->prepare("DELETE FROM post_revisoes WHERE post_id IN ({$marcadores})")->execute($ids);
        $db->prepare("DELETE FROM post_categoria WHERE post_id IN ({$marcadores})")->execute($ids);
        $db->prepare("DELETE FROM post_tags WHERE post_id IN ({$marcadores})")->execute($ids);
        $db->prepare("DELETE FROM posts WHERE id IN ({$marcadores})")->execute($ids);

        $this->postsCriados = [];
    }

    protected function limparUsuarios(): void
    {
        if ($this->usuariosCriados === []) {
            return;
        }

        $ids = array_map('intval', $this->usuariosCriados);
        $marcadores = implode(',', array_fill(0, count($ids), '?'));

        $db = $this->db();

        $db->prepare("DELETE FROM usuario_niveis WHERE usuario_id IN ({$marcadores})")->execute($ids);
        $db->prepare("DELETE FROM logs_atividade WHERE usuario_id IN ({$marcadores})")->execute($ids);
        $db->prepare("DELETE FROM usuarios WHERE id IN ({$marcadores})")->execute($ids);

        $this->usuariosCriados = [];
    }
}
