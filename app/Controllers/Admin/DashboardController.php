<?php

namespace App\Controllers\Admin;

use App\Models\PostModel;
use App\Models\CategoriaModel;
use App\Models\TagModel;
use App\Models\UsuarioModel;

class DashboardController extends AdminController
{
    protected array $permissoesRequeridas = ['dashboard_index'];

    /**
     * Função que vai listar os dados de estatísticas no dashboard principal
     *
     * @return void
     */
    public function index(): void
    {
        echo $this->template->renderizar('dashboard/index.html', [
            'titulo'      => 'Dashboard do Painel Admin',
            'subtitulo'   => 'Visão geral do seu blog',
            'estatisticas' => $this->estatisticas(),
            'postsRecentes' => $this->postsRecentes(),
        ]);
    }

    /**
     * Monta as estatísticas reais do blog a partir do banco de dados.
     *
     * @return array
     */
    private function estatisticas(): array
    {
        $postModel = new PostModel();

        $totalPosts      = $this->contar((new PostModel()), 'posts');
        $totalCategorias = $this->contar(new CategoriaModel(), 'categorias');
        $totalTags       = $this->contar(new TagModel(), 'tags');
        $totalUsuarios   = $this->contar(new UsuarioModel(), 'usuarios');

        $publicados = $postModel->queryRaw(
            "SELECT COUNT(*) AS total FROM posts
             WHERE status_id = (SELECT id FROM posts_status WHERE slug = 'publicado')",
            null,
            false
        );
        $visualizacoes = $postModel->queryRaw(
            "SELECT COALESCE(SUM(visualizacoes), 0) AS total FROM posts",
            null,
            false
        );

        // Posts por mês (últimos 12 meses)
        $linha = $postModel->queryRaw(
            "SELECT DATE_FORMAT(publicado_em, '%Y-%m') AS mes, COUNT(*) AS total
             FROM posts
             WHERE publicado_em IS NOT NULL
             GROUP BY mes
             ORDER BY mes ASC
             LIMIT 12"
        ) ?? [];

        $meses = [];
        $publicadosPorMes = [];
        foreach ($linha as $item) {
            $meses[]            = $this->mesPorExtenso((string) $item->mes);
            $publicadosPorMes[] = (int) $item->total;
        }

        // Posts por categoria
        $porCategoria = $postModel->queryRaw(
            "SELECT ca.nome, COUNT(po.id) AS total
             FROM posts AS po
             LEFT JOIN categorias AS ca ON ca.id = po.categoria_id
             WHERE po.deletado_em IS NULL
             GROUP BY ca.id, ca.nome
             ORDER BY total DESC
             LIMIT 8"
        ) ?? [];

        $categoriasNomes = [];
        $categoriasValores = [];
        foreach ($porCategoria as $item) {
            $categoriasNomes[]  = $item->nome ?: 'Sem categoria';
            $categoriasValores[] = (int) $item->total;
        }

        // Posts por status
        $porStatus = $postModel->queryRaw(
            "SELECT ps.nome, COUNT(po.id) AS total
             FROM posts AS po
             INNER JOIN posts_status AS ps ON ps.id = po.status_id
             WHERE po.deletado_em IS NULL
             GROUP BY ps.id, ps.nome
             ORDER BY total DESC"
        ) ?? [];

        $statusNomes = [];
        $statusValores = [];
        foreach ($porStatus as $item) {
            $statusNomes[]  = $item->nome;
            $statusValores[] = (int) $item->total;
        }

        return [
            'totalPosts'        => $totalPosts,
            'totalCategorias'   => $totalCategorias,
            'totalTags'         => $totalTags,
            'totalUsuarios'     => $totalUsuarios,
            'postsPublicados'   => (int) ($publicados->total ?? 0),
            'visualizacoes'     => (int) ($visualizacoes->total ?? 0),
            'postsPorMes'       => [
                'labels'     => $meses,
                'publicados' => $publicadosPorMes,
            ],
            'postsPorCategoria' => [
                'labels'  => $categoriasNomes,
                'valores' => $categoriasValores,
            ],
            'postsPorStatus'    => [
                'labels'  => $statusNomes,
                'valores' => $statusValores,
            ],
        ];
    }

    /**
     * Lista os posts mais recentes para a tabela do dashboard.
     *
     * @return array
     */
    private function postsRecentes(): array
    {
        $posts = (new PostModel())->queryRaw(
            "SELECT po.id, po.titulo, po.visualizacoes, po.publicado_em, po.imagem_destacada,
                    ca.nome AS categoria_nome,
                    usu.nome AS usuario_nome,
                    ps.nome AS status_nome, ps.slug AS status_slug
             FROM posts AS po
             LEFT JOIN categorias AS ca ON ca.id = po.categoria_id
             LEFT JOIN usuarios AS usu ON usu.id = po.usuario_id
             LEFT JOIN posts_status AS ps ON ps.id = po.status_id
             WHERE po.deletado_em IS NULL
             ORDER BY po.id DESC
             LIMIT 6"
        ) ?? [];

        return $posts;
    }

    /**
     * Conta o total de registros de uma tabela.
     *
     * @param object $model
     * @param string $tabela
     * @return int
     */
    private function contar(object $model, string $tabela): int
    {
        $resultado = $model->queryRaw("SELECT COUNT(*) AS total FROM {$tabela}", null, false);
        return (int) ($resultado->total ?? 0);
    }

    /**
     * Converte um mês 'YYYY-MM' em nome por extenso (ex.: '2026-01' => 'jan').
     *
     * @param string $mes
     * @return string
     */
    private function mesPorExtenso(string $mes): string
    {
        $nomes = [
            1 => 'jan', 2 => 'fev', 3 => 'mar', 4 => 'abr',
            5 => 'mai', 6 => 'jun', 7 => 'jul', 8 => 'ago',
            9 => 'set', 10 => 'out', 11 => 'nov', 12 => 'dez',
        ];

        $partes = explode('-', $mes);
        $numero = (int) ($partes[1] ?? 1);

        return $nomes[$numero] ?? $mes;
    }
}