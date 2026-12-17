<?php

namespace App\Models;

use App\Database\Conexao;
use App\Database\Model;
use App\Database\Paginador;
use App\Database\Relacao;
use PDO;
use PDOException;

/**
 * Model da tabela de posts.
 *
 * Segue o padrão Laravel: declara propriedades, casts, ciclo de vida e relações.
 */
class PostModel extends Model
{
    /**
     * Tabela utilizada pelo model.
     */
    protected string $tabela = 'posts';

    /**
     * Chave primária da tabela.
     */
    protected string $chavePrimaria = 'id';

    /**
     * Condição SQL que resolve o status "publicado" pelo SLUG.
     *
     * NUNCA use `status_id = 4` (ou qualquer id numérico fixo): os ids dos
     * status dependem da ordem de inserção e mudam entre instalações.
     */
    private function condicaoPublicado(string $alias = 'po'): string
    {
        $prefixo = $alias !== '' ? "{$alias}." : '';
        return "{$prefixo}status_id = (SELECT id FROM posts_status WHERE slug = 'publicado')";
    }

    /**
     * Campos que podem ser preenchidos em massa.
     */
    protected ?array $fillable = [
        'usuario_id',
        'categoria_id',
        'status_id',
        'titulo',
        'slug',
        'resumo',
        'conteudo',
        'imagem_destacada',
        'visualizacoes',
        'permitir_comentarios',
        'destaque',
        'publicado_em',
        'arquivar_em',
        'deletado_em',
    ];

    /**
     * Conversão automática dos tipos das colunas.
     */
    public function casts(): array
    {
        return [
            'id'                   => 'int',
            'usuario_id'           => 'int',
            'categoria_id'         => 'int',
            'status_id'            => 'int',
            'visualizacoes'        => 'int',
            'permitir_comentarios' => 'bool',
            'destaque'             => 'bool',
            'publicado_em'         => 'datetime',
            'arquivar_em'          => 'datetime',
            'cadastrado_em'        => 'datetime',
            'atualizado_em'        => 'datetime',
            'deletado_em'          => 'datetime',
        ];
    }

    /* ---------------------------------------------------------------------
     |  Relações
     | -------------------------------------------------------------------- */

    /**
     * Tags vinculadas ao post (N:N via tabela post_tags).
     */
    public function tags(): Relacao
    {
        return $this->belongsToMany(TagModel::class, 'post_tags', 'post_id', 'tag_id');
    }

    /**
     * Vínculos do post com as tags (1:N via post_tags.post_id).
     */
    public function postTags(): Relacao
    {
        return $this->hasMany(PostTagModel::class, 'post_id');
    }

    /* ---------------------------------------------------------------------
     |  Ciclo de vida
     | -------------------------------------------------------------------- */

    /**
     * Executado antes de salvar.
     */
    protected function saving(): void
    {
        $this->normalizarDados();
    }

    /**
     * Normaliza os dados antes de salvar.
     */
    private function normalizarDados(): void
    {
        $this->visualizacoes = $this->visualizacoes ?? 0;
        $this->permitir_comentarios = $this->permitir_comentarios ?? 1;
        $this->destaque = $this->destaque ?? 0;
    }

    /* ---------------------------------------------------------------------
     |  Consultas Customizadas
     | -------------------------------------------------------------------- */

    /**
     * Busca todos os posts publicados para serem mostrados na index.
     */
    public function buscarTudo(): array
    {
        $sql = $this->selectPublicados() . "
                 ORDER BY po.id DESC
                 LIMIT 6";

        return $this->queryRaw($sql, [], true) ?? [];
    }

    /**
     * Retorna os posts publicados paginados (listagem /posts).
     *
     * Usa o mesmo SELECT do restante das listagens públicas, porém com
     * LIMIT/OFFSET, e devolve o objeto Paginador com o total de registros.
     *
     * @param int $porPagina Quantidade de posts por página
     * @param int $pagina    Página atual (começa em 1)
     */
    public function paginarPublicados(int $porPagina = 12, int $pagina = 1): Paginador
    {
        $porPagina = $porPagina > 0 ? $porPagina : 12;
        $pagina    = max(1, $pagina);
        $offset    = ($pagina - 1) * $porPagina;

        $total = $this->queryRaw(
            "SELECT COUNT(*) AS total
             FROM {$this->tabela} AS po
             WHERE " . $this->condicaoPublicado() . " AND po.deletado_em IS NULL",
            [],
            false
        );

        $sql = $this->selectPublicados() . "
                 ORDER BY po.id DESC
                 LIMIT {$porPagina} OFFSET {$offset}";

        return new Paginador(
            $this->queryRaw($sql, [], true) ?? [],
            (int) ($total->total ?? 0),
            $porPagina,
            $pagina
        );
    }

    /**
     * SELECT base dos posts publicados, compartilhado pelas listagens públicas.
     */
    private function selectPublicados(): string
    {
        return "SELECT po.id, po.titulo, po.slug, po.resumo, po.conteudo, po.imagem_destacada, po.visualizacoes, po.publicado_em,
                       ca.id AS categoria_id, ca.nome AS categoria_nome,
                       usu.id AS usuario_id, usu.nome AS usuario_nome, usu.avatar AS usuario_avatar
                FROM {$this->tabela} AS po
                LEFT JOIN categorias AS ca ON ca.id = po.categoria_id
                LEFT JOIN usuarios AS usu ON usu.id = po.usuario_id
                WHERE " . $this->condicaoPublicado() . " AND po.deletado_em IS NULL";
    }

/**
 * Retorna todos os posts para o painel admin, independente de categoria ou status.
 */
    public function buscarTodosPosts(): array
    {
        $sql = $this->selectListagemPosts() . "
                 ORDER BY po.id DESC";

        return $this->queryRaw($sql, [], true) ?? [];
    }

    /**
     * SELECT compartilhado pelas listagens do painel admin.
     */
    private function selectListagemPosts(): string
    {
        return "SELECT po.id, po.titulo, po.slug, po.resumo, po.conteudo, po.imagem_destacada, po.visualizacoes,
                       po.publicado_em, po.permitir_comentarios, po.arquivar_em, po.cadastrado_em, po.destaque,
                       po.enviado_revisao_em, po.aprovado_em, po.rejeitado_em, po.revisao_pendente,
                       po.versao_publicada, po.motivo_rejeicao,
                       ca.id AS categoria_id, ca.nome AS categoria_nome,
                       usu.id AS usuario_id, usu.nome AS usuario_nome, usu.avatar AS usuario_avatar,
                       ps.id AS status_id, ps.nome AS status_nome, ps.slug AS status_slug,
                       ps.descricao AS status_descricao, ps.cor AS status_cor,
                       (SELECT COUNT(*) FROM comentarios co WHERE co.post_id = po.id AND co.deletado_em IS NULL) AS total_comentarios
                FROM {$this->tabela} AS po
                LEFT JOIN categorias AS ca ON ca.id = po.categoria_id
                LEFT JOIN usuarios AS usu ON usu.id = po.usuario_id
                LEFT JOIN posts_status AS ps ON ps.id = po.status_id
                WHERE po.deletado_em IS NULL";
    }

    /**
     * Lista paginada de posts para o painel admin.
     *
     * Os filtros são aplicados no banco (e não no navegador) para que a busca,
     * a ordenação e a paginação trabalhem juntas sobre o conjunto completo.
     *
     * @param array $filtros busca, status (slug), categoria (id), comentarios (sim|nao), ordem
     * @param int $porPagina
     * @param int $pagina
     */
    public function paginarTodosPosts(array $filtros = [], int $porPagina = 20, int $pagina = 1): Paginador
    {
        $porPagina = $porPagina > 0 ? min($porPagina, 100) : 20;
        $pagina    = max(1, $pagina);
        $offset    = ($pagina - 1) * $porPagina;

        [$condicoes, $params] = $this->condicoesDeListagem($filtros, true);
        $filtroSql = $condicoes === '' ? '' : "AND {$condicoes}";

        $total = $this->queryRaw(
            "SELECT COUNT(*) AS total
             FROM {$this->tabela} AS po
             LEFT JOIN categorias AS ca ON ca.id = po.categoria_id
             LEFT JOIN usuarios AS usu ON usu.id = po.usuario_id
             LEFT JOIN posts_status AS ps ON ps.id = po.status_id
             WHERE po.deletado_em IS NULL {$filtroSql}",
            $params,
            false
        );

        $sql = $this->selectListagemPosts() . "
                 {$filtroSql}
                 ORDER BY {$this->ordemDeListagem($filtros['ordem'] ?? '')}
                 LIMIT {$porPagina} OFFSET {$offset}";

        return new Paginador(
            $this->queryRaw($sql, $params, true) ?? [],
            (int) ($total->total ?? 0),
            $porPagina,
            $pagina
        );
    }

    /**
     * Lista paginada da fila editorial: posts aguardando revisão e posts já
     * publicados com revisão pendente de conteúdo.
     */
    public function paginarFilaEditorial(array $filtros = [], int $porPagina = 20, int $pagina = 1): Paginador
    {
        $porPagina = $porPagina > 0 ? min($porPagina, 100) : 20;
        $pagina    = max(1, $pagina);
        $offset    = ($pagina - 1) * $porPagina;

        [$condicoes, $params] = $this->condicoesDeListagem($filtros, true);
        $filtroSql = $condicoes === '' ? '' : "AND {$condicoes}";

        $total = $this->queryRaw(
            "SELECT COUNT(*) AS total
             FROM {$this->tabela} AS po
             LEFT JOIN categorias AS ca ON ca.id = po.categoria_id
             LEFT JOIN usuarios AS usu ON usu.id = po.usuario_id
             LEFT JOIN posts_status AS ps ON ps.id = po.status_id
             WHERE po.deletado_em IS NULL
               AND (ps.slug IN (:fila1, :fila2) OR po.revisao_pendente = 1)
               {$filtroSql}",
            $params + ['fila1' => PostStatusModel::PENDENTE, 'fila2' => PostStatusModel::EM_REVISAO],
            false
        );

        $sql = $this->selectListagemPosts() . "
                 AND (ps.slug IN (:fila1, :fila2) OR po.revisao_pendente = 1)
                 {$filtroSql}
                 ORDER BY po.enviado_revisao_em ASC, po.id ASC
                 LIMIT {$porPagina} OFFSET {$offset}";

        return new Paginador(
            $this->queryRaw($sql, $params + ['fila1' => PostStatusModel::PENDENTE, 'fila2' => PostStatusModel::EM_REVISAO], true) ?? [],
            (int) ($total->total ?? 0),
            $porPagina,
            $pagina
        );
    }

    /**
     * Monta as condições WHERE dos filtros de listagem de posts.
     *
     * Retorna [condicoes, parametros]. As condições vêm sem a palavra-chave AND
     * inicial para poderem ser encaixadas em consultas que já filtram a lixeira
     * ou o usuário dono.
     *
     * @param array $filtros
     * @param bool $comAutor inclui autor e status nos campos da busca textual
     * @return array{0: string, 1: array<string, mixed>}
     */
    private function condicoesDeListagem(array $filtros, bool $comAutor = false): array
    {
        $condicoes = [];
        $params    = [];

        // A collation utf8mb4_unicode_ci do banco já ignora acentos e caixa alta,
        // por isso a busca por "programacao" encontra "Programação" sem REGEXP.
        $busca = trim((string) ($filtros['busca'] ?? ''));

        if ($busca !== '') {
            $campos = ['po.titulo', 'po.resumo', 'ca.nome'];

            if ($comAutor) {
                $campos[] = 'usu.nome';
                $campos[] = 'ps.nome';
            }

            $termos = preg_split('/\s+/u', $busca, -1, PREG_SPLIT_NO_EMPTY) ?: [];

            foreach ($termos as $indice => $termo) {
                $chave  = "busca{$indice}";
                $partes = array_map(fn(string $campo): string => "{$campo} LIKE :{$chave}", $campos);

                $condicoes[] = '(' . implode(' OR ', $partes) . ')';
                $params[$chave] = "%{$termo}%";
            }
        }

        $status = trim((string) ($filtros['status'] ?? ''));

        if ($status !== '') {
            $condicoes[] = 'ps.slug = :status';
            $params['status'] = $status;
        }

        $categoria = (int) ($filtros['categoria'] ?? 0);

        if ($categoria > 0) {
            $condicoes[] = 'po.categoria_id = :categoria';
            $params['categoria'] = $categoria;
        }

        $comentarios = trim((string) ($filtros['comentarios'] ?? ''));

        if ($comentarios === 'sim') {
            $condicoes[] = 'po.permitir_comentarios = 1';
        } elseif ($comentarios === 'nao') {
            $condicoes[] = 'po.permitir_comentarios = 0';
        }

        return [implode(' AND ', $condicoes), $params];
    }

    /**
     * Traduz a ordenação pedida em uma cláusula ORDER BY segura.
     *
     * O valor chega da query string, então o match impede que qualquer texto
     * desconhecido seja injetado no SQL.
     */
    private function ordemDeListagem(string $ordem): string
    {
        return match (trim($ordem)) {
            'antigos' => 'po.cadastrado_em ASC, po.id ASC',
            'views'   => 'po.visualizacoes DESC, po.id DESC',
            'titulo'  => 'po.titulo ASC',
            default   => 'po.id DESC',
        };
    }

    /**
     * Retorna posts publicados recentes para exibição na sidebar.
     */
    public function buscarPostsParaSidebar(): array
    {
        $sql = "SELECT id, titulo, slug, imagem_destacada, publicado_em
                FROM {$this->tabela}
                WHERE " . $this->condicaoPublicado('') . " AND deletado_em IS NULL
                ORDER BY id DESC
                LIMIT 5";

        return $this->queryRaw($sql, [], true) ?? [];
    }

    /**
     * Retorna os posts publicados de uma categoria.
     *
     * @param int $categoriaId
     * @param int $limite 0 para não limitar a quantidade
     */
    public function buscarPorCategoria(int $categoriaId, int $limite = 0): array
    {
        $sql = "SELECT po.id, po.slug, po.titulo, po.resumo, po.conteudo, po.imagem_destacada, po.visualizacoes, po.publicado_em,
                        ca.id AS categoria_id, ca.nome AS categoria_nome, ca.slug AS categoria_slug,

                       usu.id AS usuario_id, usu.nome AS usuario_nome, usu.avatar AS usuario_avatar
                FROM {$this->tabela} AS po
                LEFT JOIN categorias AS ca ON ca.id = po.categoria_id
                LEFT JOIN usuarios AS usu ON usu.id = po.usuario_id
                WHERE po.categoria_id = {$categoriaId}
                  AND " . $this->condicaoPublicado() . "
                  AND po.deletado_em IS NULL
                ORDER BY po.publicado_em DESC, po.id DESC";

        if ($limite > 0) {
            $sql .= " LIMIT {$limite}";
        }

        return $this->queryRaw($sql, [], true) ?? [];
    }

    /**
     * Retorna posts publicados para geração do sitemap.xml.
     */
    public function buscarParaSitemap(): array
    {
        $sql = "SELECT id, titulo, slug, publicado_em
                FROM {$this->tabela}
                WHERE " . $this->condicaoPublicado('') . " AND deletado_em IS NULL
                ORDER BY publicado_em DESC";

        return $this->queryRaw($sql, [], true) ?? [];
    }

    /**
     * Retorna usuários ativos.
     */
    public function buscarUsuarios(): array
    {
        $sql = "SELECT id, nome FROM usuarios WHERE status = 'ativo' ORDER BY nome ASC";
        return $this->queryRaw($sql, [], true) ?? [];
    }

    /**
     * Retorna os posts de um usuário para o painel público.
     *
     * Traz os campos usados na listagem, na lixeira e nos filtros do painel.
     * O filtro deposts_status permite montar a lixeira sem duplicar a consulta.
     *
     * @param int $usuarioId
     * @param bool $somenteAtivos true traz a listagem normal; false traz a lixeira.
     */
    public function buscarPostsDoUsuario(int $usuarioId, bool $somenteAtivos = true): array
    {
        $filtro = $somenteAtivos ? 'AND po.deletado_em IS NULL' : 'AND po.deletado_em IS NOT NULL';

        $sql = $this->selectListagemPostsDoUsuario() . "
                {$filtro}
                ORDER BY po.id DESC";

        return $this->queryRaw($sql, ['usuario_id' => $usuarioId], true) ?? [];
    }

    /**
     * SELECT compartilhado pelas listagens do painel do usuário.
     */
    private function selectListagemPostsDoUsuario(): string
    {
        return "SELECT po.id, po.titulo, po.slug, po.resumo, po.imagem_destacada, po.visualizacoes,
                       po.permitir_comentarios, po.destaque,
                       po.publicado_em, po.arquivar_em, po.cadastrado_em, po.atualizado_em, po.deletado_em,
                       ca.id AS categoria_id, ca.slug AS categoria_slug, ca.nome AS categoria_nome,
                       ps.id AS status_id, ps.nome AS status_nome, ps.slug AS status_slug,
                       ps.descricao AS status_descricao, ps.cor AS status_cor,
                       (SELECT COUNT(*) FROM comentarios co WHERE co.post_id = po.id AND co.deletado_em IS NULL) AS total_comentarios
                FROM {$this->tabela} AS po
                LEFT JOIN categorias AS ca ON ca.id = po.categoria_id
                LEFT JOIN posts_status AS ps ON ps.id = po.status_id
                WHERE po.usuario_id = :usuario_id";
    }

    /**
     * Lista paginada dos posts de um usuário para o painel público.
     *
     * O dono do post continua fixado no WHERE, então a paginação nunca mistura
     * conteúdo de outro usuário nem allow per page.
     *
     * @param int $usuarioId
     * @param array $filtros busca, status (slug), categoria (id), ordem
     * @param int $porPagina
     * @param int $pagina
     */
    public function paginarPostsDoUsuario(int $usuarioId, array $filtros = [], int $porPagina = 9, int $pagina = 1): Paginador
    {
        $porPagina = $porPagina > 0 ? min($porPagina, 60) : 9;
        $pagina    = max(1, $pagina);
        $offset    = ($pagina - 1) * $porPagina;

        [$condicoes, $params] = $this->condicoesDeListagem($filtros);
        $filtroSql = $condicoes === '' ? '' : "AND {$condicoes}";

        $params['usuario_id'] = $usuarioId;

        $total = $this->queryRaw(
            "SELECT COUNT(*) AS total
             FROM {$this->tabela} AS po
             LEFT JOIN categorias AS ca ON ca.id = po.categoria_id
             LEFT JOIN posts_status AS ps ON ps.id = po.status_id
             WHERE po.usuario_id = :usuario_id AND po.deletado_em IS NULL {$filtroSql}",
            $params,
            false
        );

        $sql = $this->selectListagemPostsDoUsuario() . "
                AND po.deletado_em IS NULL {$filtroSql}
                ORDER BY {$this->ordemDeListagem($filtros['ordem'] ?? '')}
                LIMIT {$porPagina} OFFSET {$offset}";

        return new Paginador(
            $this->queryRaw($sql, $params, true) ?? [],
            (int) ($total->total ?? 0),
            $porPagina,
            $pagina
        );
    }

/**
     * Conta apenas os posts excluídos de um usuário, sem carregar os registros.
     *
     * Usado no badge da lixeira do painel, onde carregar todos os excluídos
     * apenas para contar seria desperdício desnecessário.
     */
    public function contarPostsExcluidosDoUsuario(int $usuarioId): int
    {
        $total = $this->queryRaw(
            "SELECT COUNT(*) AS total
             FROM {$this->tabela}
             WHERE usuario_id = :usuario_id AND deletado_em IS NOT NULL",
            ['usuario_id' => $usuarioId],
            false
        );

        return (int) ($total->total ?? 0);
    }

    /**
     * Lista paginada os posts na lixeira de um usuário.
     *
     * @param int $usuarioId
     * @param array $filtros busca, status (slug), categoria (id)
     * @param int $porPagina
     * @param int $pagina
     */
    public function paginarLixeiraDoUsuario(int $usuarioId, array $filtros = [], int $porPagina = 9, int $pagina = 1): Paginador
    {
        $porPagina = $porPagina > 0 ? min($porPagina, 60) : 9;
        $pagina    = max(1, $pagina);
        $offset    = ($pagina - 1) * $porPagina;

        [$condicoes, $params] = $this->condicoesDeListagem($filtros);
        $filtroSql = $condicoes === '' ? '' : "AND {$condicoes}";

        $params['usuario_id'] = $usuarioId;

        $total = $this->queryRaw(
            "SELECT COUNT(*) AS total
             FROM {$this->tabela} AS po
             LEFT JOIN categorias AS ca ON ca.id = po.categoria_id
             LEFT JOIN posts_status AS ps ON ps.id = po.status_id
             WHERE po.usuario_id = :usuario_id AND po.deletado_em IS NOT NULL {$filtroSql}",
            $params,
            false
        );

        $sql = $this->selectListagemPostsDoUsuario() . "
                AND po.deletado_em IS NOT NULL {$filtroSql}
                ORDER BY po.deletado_em DESC, po.id DESC
                LIMIT {$porPagina} OFFSET {$offset}";

        return new Paginador(
            $this->queryRaw($sql, $params, true) ?? [],
            (int) ($total->total ?? 0),
            $porPagina,
            $pagina
        );
    }

    /**
     * Retorna as estatísticas de atividades de um usuário no sistema.
     */
    public function estatisticasDoUsuario(int $usuarioId): array
    {
        $totalPosts = $this->queryRaw(
            "SELECT COUNT(*) AS total FROM posts WHERE usuario_id = :usuario_id AND deletado_em IS NULL",
            ['usuario_id' => $usuarioId],
            false
        );

        $totalViews = $this->queryRaw(
            "SELECT COALESCE(SUM(visualizacoes), 0) AS total FROM posts WHERE usuario_id = :usuario_id AND deletado_em IS NULL",
            ['usuario_id' => $usuarioId],
            false
        );

        $totalComentarios = $this->queryRaw(
            "SELECT COUNT(*) AS total FROM comentarios WHERE usuario_id = :usuario_id AND deletado_em IS NULL",
            ['usuario_id' => $usuarioId],
            false
        );

        $totalAcoes = $this->queryRaw(
            "SELECT COUNT(*) AS total FROM auditoria WHERE usuario_id = :usuario_id",
            ['usuario_id' => $usuarioId],
            false
        );

        return [
            'totalPosts'       => (int) ($totalPosts->total ?? 0),
            'totalViews'       => (int) ($totalViews->total ?? 0),
            'totalComentarios' => (int) ($totalComentarios->total ?? 0),
            'totalAcoes'       => (int) ($totalAcoes->total ?? 0),
        ];
    }

    /**
     * Retorna a quantidade de posts criados por mês.
     */
    public function postsPorMesDoUsuario(int $usuarioId): array
    {
        $registros = $this->queryRaw(
            "SELECT DATE_FORMAT(cadastrado_em, '%Y-%m') AS mes, COUNT(*) AS total
             FROM posts
             WHERE usuario_id = :usuario_id AND deletado_em IS NULL
               AND cadastrado_em >= DATE_SUB(CURDATE(), INTERVAL 11 MONTH)
             GROUP BY mes
             ORDER BY mes ASC",
            ['usuario_id' => $usuarioId],
            true
        ) ?? [];

        $porMes = [];
        foreach ($registros as $r) {
            $porMes[$r->mes] = (int) $r->total;
        }

        $labels      = [];
        $publicados  = [];

        for ($i = 11; $i >= 0; $i--) {
            $mes  = date('Y-m', strtotime("first day of -{$i} month"));
            $chave = substr($mes, 0, 4) . '-' . substr($mes, 5, 2);
            $labels[]     = $this->rotuloMes($chave);
            $publicados[] = $porMes[$chave] ?? 0;
        }

        return ['labels' => $labels, 'publicados' => $publicados];
    }

    /**
     * Retorna a quantidade de posts por categoria.
     */
    public function postsPorCategoriaDoUsuario(int $usuarioId): array
    {
        $registros = $this->queryRaw(
            "SELECT COALESCE(ca.nome, 'Sem categoria') AS nome, COUNT(*) AS total
             FROM posts AS po
             LEFT JOIN categorias AS ca ON ca.id = po.categoria_id
             WHERE po.usuario_id = :usuario_id AND po.deletado_em IS NULL
             GROUP BY ca.id, ca.nome
             ORDER BY total DESC, nome ASC",
            ['usuario_id' => $usuarioId],
            true
        ) ?? [];

        return [
            'labels'  => array_map(fn($r) => $r->nome, $registros),
            'valores' => array_map(fn($r) => (int) $r->total, $registros),
        ];
    }

    /**
     * Retorna a quantidade de posts por status.
     */
    public function postsPorStatusDoUsuario(int $usuarioId): array
    {
        $registros = $this->queryRaw(
            "SELECT COALESCE(ps.nome, 'Sem status') AS nome, COUNT(*) AS total
             FROM posts AS po
             LEFT JOIN posts_status AS ps ON ps.id = po.status_id
             WHERE po.usuario_id = :usuario_id AND po.deletado_em IS NULL
             GROUP BY ps.id, ps.nome
             ORDER BY total DESC, nome ASC",
            ['usuario_id' => $usuarioId],
            true
        ) ?? [];

        return [
            'labels'  => array_map(fn($r) => $r->nome, $registros),
            'valores' => array_map(fn($r) => (int) $r->total, $registros),
        ];
    }

    /**
     * Retorna os posts mais visualizados (top 5).
     */
    public function postsTopVisualizadosDoUsuario(int $usuarioId): array
    {
        $sql = "SELECT id, titulo, visualizacoes, publicado_em
                FROM posts
                WHERE usuario_id = :usuario_id AND deletado_em IS NULL
                ORDER BY visualizacoes DESC, id DESC
                LIMIT 5";

        return $this->queryRaw($sql, ['usuario_id' => $usuarioId], true) ?? [];
    }

    /**
     * Converte um rótulo "AAAA-MM" em "Mmm/AA".
     */
    private function rotuloMes(string $chave): string
    {
        $meses = [1 => 'Jan', 'Fev', 'Mar', 'Abr', 'Mai', 'Jun', 'Jul', 'Ago', 'Set', 'Out', 'Nov', 'Dez'];
        [$ano, $mes] = array_pad(explode('-', $chave), 2, '1');
        $numero = (int) $mes;

        return ($meses[$numero] ?? $mes) . '/' . substr($ano, 2);
    }

    /**
     * Busca um post específico do usuário no painel público.
     *
     * Traz os campos usados pelo formulário de edição, pelo modal de prévia e
     * pela tela de detalhes. Sempre restringe o post ao usuário logado, evitando
     * que um usuário leia ou edite conteúdo de outro autor.
     *
     * @param int $usuarioId
     * @param int $id
     */
    public function buscarPostDoUsuario(int $usuarioId, int $id): bool|object
    {
        $sql = "SELECT po.id AS post_id, po.usuario_id, po.categoria_id, po.status_id, po.titulo, po.slug,
                       po.resumo, po.conteudo, po.imagem_destacada, po.visualizacoes,
                       po.permitir_comentarios, po.destaque,
                       po.publicado_em, po.arquivar_em, po.cadastrado_em, po.atualizado_em, po.deletado_em,
                       ps.nome AS status_nome, ps.slug AS status_slug,
                       ps.descricao AS status_descricao, ps.cor AS status_cor,
                       ca.slug AS categoria_slug, ca.nome AS categoria_nome,
                       usu.id AS autor_id, usu.nome AS autor_nome, usu.email AS autor_email,
                       usu.avatar AS autor_avatar,
                       (SELECT COUNT(*) FROM comentarios co WHERE co.post_id = po.id AND co.deletado_em IS NULL) AS total_comentarios
                FROM {$this->tabela} AS po
                LEFT JOIN posts_status AS ps ON ps.id = po.status_id
                LEFT JOIN categorias AS ca ON ca.id = po.categoria_id
                LEFT JOIN usuarios AS usu ON usu.id = po.usuario_id
                WHERE po.id = :id AND po.usuario_id = :usuario_id AND po.deletado_em IS NULL";

        $resultado = $this->queryRaw($sql, ['id' => $id, 'usuario_id' => $usuarioId], false);
        return $resultado ?? false;
    }

    /**
     * Exclui (soft delete) um post pertencente ao usuário logado.
     *
     * A restrição por usuario_id impede que um usuário exclua posts de terceiros
     * apenas por conhecer o id.
     *
     * @param int $usuarioId
     * @param int $id
     */
    public function deletarPostDoUsuario(int $usuarioId, int $id): bool
    {
        $post = $this->newQuery()
            ->where('id', $id)
            ->where('usuario_id', $usuarioId)
            ->whereNull('deletado_em')
            ->first();

        if (!$post) {
            return false;
        }

        $post->deletado_em = date('Y-m-d H:i:s');
        return $post->salvar();
    }

    /**
     * Restaura um post da lixeira do usuário, limpando a data de exclusão.
     *
     * @param int $usuarioId
     * @param int $id
     */
    public function restaurarPostDoUsuario(int $usuarioId, int $id): bool
    {
        $post = $this->newQuery()
            ->where('id', $id)
            ->where('usuario_id', $usuarioId)
            ->whereNotNull('deletado_em')
            ->first();

        if (!$post) {
            return false;
        }

        $post->deletado_em = null;
        return $post->salvar();
    }

    /**
     * Remove definitivamente um post da lixeira do usuário.
     *
     * Usado apenas na lixeira; a listagem normal apenas faz soft delete.
     *
     * @param int $usuarioId
     * @param int $id
     */
    public function excluirPostDoUsuario(int $usuarioId, int $id): bool
    {
        $post = $this->newQuery()
            ->where('id', $id)
            ->where('usuario_id', $usuarioId)
            ->whereNotNull('deletado_em')
            ->first();

        if (!$post) {
            return false;
        }

        $post->tags()->desvincular();

        return (bool) $post->deletar();
    }

    /**
     * Retorna categorias ativas.
     */
    public function buscarCategorias(): array
    {
        $sql = "SELECT id, nome FROM categorias WHERE status = 'ativa' AND deletado_em IS NULL ORDER BY nome ASC";
        return $this->queryRaw($sql, [], true) ?? [];
    }

    /**
     * Retorna os status de post visíveis.
     */
    public function buscarStatusPosts(): array
    {
        $sql = "SELECT id, nome, slug FROM posts_status WHERE visivel = 1 ORDER BY ordem ASC";
        return $this->queryRaw($sql, [], true) ?? [];
    }

    /**
     * Cria um novo post usando a estrutura do Eloquent.
     */
    public function criarPost(array $dados): int|bool
    {
        $post = (new self())->fill($dados);
        
        if ($post->salvar()) {
            return (int) $post->id;
        }

        return false;
    }

    /**
     * Busca um post pelo id para edição no painel admin.
     */
    public function buscarPorIdParaEdicao(int $id): bool|object
    {
        $sql = "SELECT po.id, po.usuario_id, po.categoria_id, po.status_id, po.titulo, po.slug, po.resumo, po.conteudo,
                       po.imagem_destacada, po.visualizacoes, po.permitir_comentarios, po.destaque, po.publicado_em, po.arquivar_em,
                       ps.nome AS status_nome, ps.slug AS status_slug,
                       ca.slug AS categoria_slug, ca.nome AS categoria_nome,
                       usu.nome AS autor_nome, usu.avatar AS autor_avatar
                FROM {$this->tabela} AS po
                LEFT JOIN posts_status AS ps ON ps.id = po.status_id
                LEFT JOIN categorias AS ca ON ca.id = po.categoria_id
                LEFT JOIN usuarios AS usu ON usu.id = po.usuario_id
                WHERE po.id = :id AND po.deletado_em IS NULL";

        $resultado = $this->queryRaw($sql, ['id' => $id], false);
        return $resultado ?? false;
    }

    /**
     * Atualiza os dados de um post existente usando a estrutura Eloquent.
     */
    public function atualizarPost(int $id, array $dados): bool
    {
        $post = $this->newQuery()->find($id);
        if (!$post) {
            return false;
        }

        $post->fill($dados);
        return $post->salvar();
    }

    /**
     * Atualiza um post somente quando ele pertence ao usuário informado.
     *
     * Usado pelo painel público, onde a titularidade do post é a própria
     * autorização de edição. O autor nunca é alterado: o ID recebido pertence
     * ao post carregado, não aos dados enviados no formulário.
     *
     * @param int $id
     * @param int $usuarioId
     * @param array $dados
     * @return bool
     */
    public function atualizarPostDoUsuario(int $id, int $usuarioId, array $dados): bool
    {
        $post = $this->newQuery()
            ->where('id', $id)
            ->where('usuario_id', $usuarioId)
            ->whereNull('deletado_em')
            ->first();

        if (!$post) {
            return false;
        }

        unset($dados['usuario_id']);

        $post->fill($dados);
        return $post->salvar();
    }

    /**
     * Busca um post publicado pelo id, com dados completos.
     *
     * Os LEFT JOINs garantem que um post sem categoria (ou com autor
     * removido) ainda seja exibido — com INNER JOIN o post sumia da listagem
     * e retornava 404 na página pública.
     */
    public function buscarPorId(int $id): bool|object
    {
        return $this->buscarPostPublicado('po.id', $id);
    }

    /**
     * Busca um post publicado pelo slug, com dados completos.
     *
     * Usada pelas URLs públicas no formato `/post/{slug}`.
     */
    public function buscarPorSlug(string $slug): bool|object
    {
        $slug = trim($slug);

        if ($slug === '') {
            return false;
        }

        return $this->buscarPostPublicado('po.slug', $slug);
    }

    /**
     * Consulta base compartilhada pela busca pública por id e por slug.
     */
    private function buscarPostPublicado(string $campo, string|int $valor): bool|object
    {
        $sql = "SELECT po.id AS post_id, po.slug, po.titulo, po.resumo, po.conteudo, po.imagem_destacada, po.visualizacoes, po.publicado_em,
                        ps.id AS status_id, ps.nome AS status_nome, ps.slug AS status_slug,
                        ca.id AS categoria_id, ca.slug AS categoria_slug, ca.nome AS categoria_nome,
                        usu.id AS autor_id, usu.nome AS autor_nome, usu.avatar AS autor_avatar
                 FROM {$this->tabela} AS po
                 LEFT JOIN posts_status AS ps ON ps.id = po.status_id
                 LEFT JOIN categorias AS ca ON ca.id = po.categoria_id
                 LEFT JOIN usuarios AS usu ON usu.id = po.usuario_id
                 WHERE {$campo} = :valor AND " . $this->condicaoPublicado() . " AND po.deletado_em IS NULL";

        $resultado = $this->queryRaw($sql, ['valor' => $valor], false);
        return $resultado ?? false;
    }


    /**
     * Busca os dados de um post pelo id (independente de status).
     *
     * Traz todas as colunas do post junto dos relacionamentos usados na tela
     * de detalhes (status, categoria e autor). Os LEFT JOINs garantem que um
     * post sem categoria ou com autor removido ainda possa ser visualizado.
     */
    public function buscarPostDetalhes(int $id): bool|object
    {
        $sql = "SELECT po.id AS post_id, po.titulo, po.slug, po.resumo, po.conteudo, po.imagem_destacada,
                       po.visualizacoes, po.permitir_comentarios, po.destaque,
                       po.publicado_em, po.arquivar_em, po.cadastrado_em, po.atualizado_em, po.deletado_em,
                       po.enviado_revisao_em, po.aprovado_em, po.rejeitado_em, po.revisao_pendente,
                       po.versao_publicada, po.motivo_rejeicao,
                       ps.id AS status_id, ps.nome AS status_nome, ps.slug AS status_slug,
                       ps.descricao AS status_descricao, ps.cor AS status_cor,
                       ca.id AS categoria_id, ca.slug AS categoria_slug, ca.nome AS categoria_nome,
                       usu.id AS autor_id, usu.nome AS autor_nome, usu.email AS autor_email, usu.avatar AS autor_avatar
                FROM {$this->tabela} AS po
                LEFT JOIN posts_status AS ps ON ps.id = po.status_id
                LEFT JOIN categorias AS ca ON ca.id = po.categoria_id
                LEFT JOIN usuarios AS usu ON usu.id = po.usuario_id
                WHERE po.id = :id";

        $resultado = $this->queryRaw($sql, ['id' => $id], false);
        return $resultado ?? false;
    }

    /**
     * Pesquisa posts publicados.
     */
    public function pesquisarTermo(string $termo): array
    {
        $sql = "SELECT po.id, po.slug, po.titulo, po.resumo, po.conteudo, po.imagem_destacada, po.visualizacoes, po.publicado_em,
                        ca.id AS categoria_id, ca.nome AS categoria_nome,

                       usu.id AS usuario_id, usu.nome AS usuario_nome
                FROM {$this->tabela} AS po
                LEFT JOIN categorias AS ca ON ca.id = po.categoria_id
                LEFT JOIN usuarios AS usu ON usu.id = po.usuario_id
                WHERE (po.titulo LIKE :termo OR po.conteudo LIKE :termo) AND " . $this->condicaoPublicado() . " AND po.deletado_em IS NULL
                ORDER BY po.id DESC";

        return $this->queryRaw($sql, ['termo' => '%' . $termo . '%'], true) ?? [];
    }

    /**
     * Retorna as mídias vinculadas a um post.
     */
    public function buscarMidiasDoPost(int $postId): array
    {
        $sql = "SELECT m.* FROM midias AS m
                INNER JOIN post_midias AS pm ON pm.midia_id = m.id
                WHERE pm.post_id = :post_id
                ORDER BY pm.ordem ASC, pm.id ASC";

        return $this->queryRaw($sql, ['post_id' => $postId], true) ?? [];
    }

    /**
     * Vincula uma mídia a um post.
     */
    public function vincularMidiaAoPost(int $postId, int $midiaId, int $ordem = 0): bool
    {
        try {
            $sql = "INSERT IGNORE INTO post_midias (post_id, midia_id, ordem) 
                    VALUES (:post_id, :midia_id, :ordem)";
            $stmt = Conexao::getInstancia()->prepare($sql);
            $stmt->execute([
                'post_id'  => $postId,
                'midia_id' => $midiaId,
                'ordem'    => $ordem,
            ]);
            return true;
        } catch (PDOException $pdoEx) {
            $this->erro = $pdoEx->getMessage();
            return false;
        }
    }

    /**
     * Remove o vínculo de uma mídia com um post.
     */
    public function desvincularMidiaDoPost(int $postId, int $midiaId): bool
    {
        try {
            $sql = "DELETE FROM post_midias WHERE post_id = :post_id AND midia_id = :midia_id";
            $stmt = Conexao::getInstancia()->prepare($sql);
            $stmt->execute([
                'post_id'  => $postId,
                'midia_id' => $midiaId,
            ]);
            return true;
        } catch (PDOException $pdoEx) {
            $this->erro = $pdoEx->getMessage();
            return false;
        }
    }

    /**
     * Cria um novo registro de mídia.
     */
    public function criarMidia(array $dados): int|bool
    {
        try {
            $sql = "INSERT INTO midias (usuario_id, nome_original, nome_arquivo, caminho, extensao, mime_type, tamanho, largura, altura, legenda, texto_alternativo, hash) 
                    VALUES (:usuario_id, :nome_original, :nome_arquivo, :caminho, :extensao, :mime_type, :tamanho, :largura, :altura, :legenda, :texto_alternativo, :hash)";
            $stmt = Conexao::getInstancia()->prepare($sql);
            $stmt->execute([
                'usuario_id'         => $dados['usuario_id'],
                'nome_original'      => $dados['nome_original'],
                'nome_arquivo'       => $dados['nome_arquivo'],
                'caminho'            => $dados['caminho'],
                'extensao'           => $dados['extensao'],
                'mime_type'          => $dados['mime_type'],
                'tamanho'            => $dados['tamanho'],
                'largura'            => $dados['largura'] ?? null,
                'altura'             => $dados['altura'] ?? null,
                'legenda'            => $dados['legenda'] ?? null,
                'texto_alternativo'  => $dados['texto_alternativo'] ?? null,
                'hash'               => $dados['hash'],
            ]);
            return (int) Conexao::getInstancia()->lastInsertId();
        } catch (PDOException $pdoEx) {
            $this->erro = $pdoEx->getMessage();
            return false;
        }
    }

    /**
     * Busca uma mídia pelo id.
     */
    public function buscarMidiaPorId(int $id): bool|object
    {
        $resultado = $this->queryRaw('SELECT * FROM midias WHERE id = :id', ['id' => $id], false);
        return $resultado ?? false;
    }

    /**
     * Remove uma mídia pelo id.
     */
    public function deletarMidia(int $id): bool
    {
        try {
            $stmt = Conexao::getInstancia()->prepare('DELETE FROM midias WHERE id = :id');
            $stmt->execute(['id' => $id]);
            return true;
        } catch (PDOException $pdoEx) {
            $this->erro = $pdoEx->getMessage();
            return false;
        }
    }

    /**
     * Atualiza a imagem destacada de um post.
     */
    public function atualizarImagemDestacada(int $id, ?string $imagemDestacada): bool
    {
        $post = $this->newQuery()->find($id);
        if (!$post) {
            return false;
        }

        $post->imagem_destacada = $imagemDestacada;
        return $post->salvar();
    }

    /**
     * Remove um post pelo id (Soft delete).
     */
    public function deletarPost(int $id): bool
    {
        $post = $this->newQuery()->find($id);
        if (!$post) {
            return false;
        }

        $post->deletado_em = date('Y-m-d H:i:s');
        return $post->salvar();
    }
}
