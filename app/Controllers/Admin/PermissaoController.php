<?php

namespace App\Controllers\Admin;

use App\Core\Auditoria;
use App\Core\Helpers;
use App\Core\Permissoes;
use App\Core\Request;
use App\Models\PermissaoModel;
use App\Requests\PermissaoRequest;

/**
 * Controller das permissões.
 *
 * Repare que não existe nenhuma query SQL aqui: apenas a API do model,
 * igual acontece no Laravel (o controller não conhece o banco).
 */
class PermissaoController extends AdminController
{
    /**
     * Colunas da listagem (DataTables) mapeadas para colunas da tabela.
     *
     * @var array<int, string>
     */
    private const COLUNAS_DATATABLE = [
        1 => 'nome',
        2 => 'slug',
        3 => 'modulo',
        4 => 'cadastrado_em',
    ];

    /**
     * Coluna usada quando o DataTables não informa qual ordenar.
     */
    private const COLUNA_PADRAO = 'modulo';

    /**
     * Quantidade de registros por página quando o DataTables não informa.
     */
    private const REGISTROS_POR_PAGINA = 10;

    /**
     * Lista as permissões do sistema.
     *
     * @return void
     */
    public function index(): void
    {
        $this->exigirPermissao('permissoes_index', '/admin/dashboard');

        echo $this->template->renderizar('permissoes/index.html', [
            'titulo'    => 'Permissões do Sistema',
            'subtitulo' => 'Gerencie as permissões do sistema',
            'modulos'   => $this->modulos(),
        ]);
    }

    /**
     * Endpoint JSON consumido pelo DataTables (server-side processing).
     *
     * @param Request $request
     * @return void
     */
    public function datatable(Request $request): void
    {
        $this->exigirPermissao('permissoes_index', '/admin/dashboard');

        $query    = $request->query();
        $busca    = trim((string) ($query['search']['value'] ?? ''));
        $modulo   = trim((string) ($query['modulo'] ?? ''));
        $inicio   = max(0, (int) ($query['start'] ?? 0));
        $limite   = (int) ($query['length'] ?? self::REGISTROS_POR_PAGINA);

        if ($limite <= 0) {
            $limite = self::REGISTROS_POR_PAGINA;
        }

        $colunaOrdenar = self::COLUNAS_DATATABLE[(int) ($query['order'][0]['column'] ?? 0)] ?? self::COLUNA_PADRAO;
        $direcao       = strtoupper((string) ($query['order'][0]['dir'] ?? 'asc')) === 'DESC' ? 'DESC' : 'ASC';

        $resultado = (new PermissaoModel())->buscarParaDatatable($busca, $colunaOrdenar, $direcao, $inicio, $limite, $modulo);

        $this->responderJson([
            'draw'            => (int) ($query['draw'] ?? 1),
            'recordsTotal'    => $resultado['total'],
            'recordsFiltered' => $resultado['filtrados'],
            'data'            => array_map(
                fn(PermissaoModel $permissao) => [
                    'id'            => (int) $permissao->id,
                    'nome'          => htmlspecialchars((string) $permissao->nome, ENT_QUOTES, 'UTF-8'),
                    'slug'          => htmlspecialchars((string) $permissao->slug, ENT_QUOTES, 'UTF-8'),
                    'modulo'        => htmlspecialchars((string) $permissao->modulo, ENT_QUOTES, 'UTF-8'),
                    'cadastrado_em' => Helpers::formatarDataPtBr($permissao->cadastrado_em),
                    'acoes'         => $this->renderAcoes($permissao),
                ],
                $resultado['dados']
            ),
        ]);
    }

    /**
     * Exibe o formulário de cadastro de uma permissão.
     *
     * @return void
     */
    public function cadastrar(): void
    {
        $this->exigirPermissao('permissoes_cadastrar', '/admin/permissoes');

        echo $this->template->renderizar('permissoes/formulario.html', [
            'titulo'    => 'Nova Permissão',
            'subtitulo' => 'Cadastre uma nova permissão',
            'modulos'   => $this->modulos(),
        ]);
    }

    /**
     * Processa e armazena o cadastro de uma permissão.
     *
     * @param PermissaoRequest $request
     * @return void
     */
    public function armazenar(PermissaoRequest $request): void
    {
        $this->exigirPermissao('permissoes_armazenar', '/admin/permissoes');

        //O model controla o que pode ser preenchido ($fillable), gera o slug
        //e resolve a grafia canônica do módulo
        $permissao = (new PermissaoModel())->fill($this->dadosDoFormulario($request));

        if ($permissao->salvar()) {
            Auditoria::criar('permissoes', (int) $permissao->id, $this->dadosParaAuditoria($permissao));

            $this->mensagem->sucesso('Permissão criada com sucesso.')->mensagemJS('top right')->flash();
            Helpers::redirecionar('/admin/permissoes');
            return;
        }

        $this->mensagem->erro('Erro ao criar permissão.')->mensagemJS('top right')->flash();
        Helpers::redirecionar('/admin/permissao/cadastrar');
    }

    /**
     * Exibe o formulário de edição de uma permissão.
     *
     * @param int $id
     * @return void
     */
    public function editar(int $id): void
    {
        $this->exigirPermissao('permissoes_editar', '/admin/permissoes');

        $permissao = (new PermissaoModel())->buscarPorId($id);

        if (!$permissao) {
            $this->mensagem->erro('Permissão não encontrada.')->flash();
            Helpers::redirecionar('/admin/permissoes');
            return;
        }

        echo $this->template->renderizar('permissoes/formulario.html', [
            'titulo'    => 'Editar Permissão',
            'subtitulo' => 'Atualize os dados da permissão',
            'permissao' => $permissao,
            //Garante que o módulo atual apareça no select, mesmo se não exista
            //mais nenhum permissiono nele
            'modulos'   => $this->modulos((string) $permissao->modulo),
        ]);
    }

    /**
     * Processa e atualiza os dados de uma permissão.
     *
     * @param int $id
     * @param PermissaoRequest $request
     * @return void
     */
    public function atualizar(int $id, PermissaoRequest $request): void
    {
        $this->exigirPermissao('permissoes_atualizar', '/admin/permissoes');

        $permissao = (new PermissaoModel())->buscarPorId($id);

        if (!$permissao) {
            $this->mensagem->erro('Permissão não encontrada.')->flash();
            Helpers::redirecionar('/admin/permissoes');
            return;
        }

        //Snapshot do estado atual, usado pela auditoria
        $antes = $this->dadosParaAuditoria($permissao);

        $permissao->fill($this->dadosDoFormulario($request));

        if ($permissao->salvar()) {
            Auditoria::atualizar('permissoes', $id, $antes, $this->dadosParaAuditoria($permissao));

            $this->mensagem->sucesso('Permissão atualizada com sucesso.')->mensagemJS('top right')->flash();
            Helpers::redirecionar('/admin/permissoes');
            return;
        }

        $this->mensagem->erro('Erro ao atualizar permissão.')->mensagemJS('top right')->flash();
        Helpers::redirecionar('/admin/permissao/editar/' . $id);
    }

    /**
     * Exibe os detalhes de uma permissão.
     *
     * @param int $id
     * @return void
     */
    public function detalhes(int $id): void
    {
        $this->exigirPermissao('permissoes_detalhes', '/admin/permissoes');

        $permissao = (new PermissaoModel())->buscarPorId($id);

        if (!$permissao) {
            $this->mensagem->erro('Permissão não encontrada.')->flash();
            Helpers::redirecionar('/admin/permissoes');
            return;
        }

        echo $this->template->renderizar('permissoes/detalhes.html', [
            'titulo'    => 'Detalhes da Permissão',
            'subtitulo' => 'Informações da permissão selecionada',
            'permissao' => $permissao,
        ]);
    }

    /**
     * Exclui uma permissão.
     *
     * A tabela permissoes não usa soft delete, então a remoção é definitiva.
     * Os vínculos da tabela nivel_permissoes caem sozinhos por ON DELETE CASCADE.
     *
     * @param int $id
     * @return void
     */
    public function deletar(int $id): void
    {
        $this->exigirPermissao('permissoes_deletar', '/admin/permissoes');

        $permissao = (new PermissaoModel())->buscarPorId($id);

        if (!$permissao) {
            $this->mensagem->erro('Permissão não encontrada.')->mensagemJS('top right')->flash();
            Helpers::redirecionar('/admin/permissoes');
            return;
        }

        if ($permissao->deletar()) {
            Auditoria::excluir('permissoes', $id, $this->dadosParaAuditoria($permissao));
            $this->mensagem->sucesso('Permissão excluída com sucesso.')->mensagemJS('top right')->flash();
        } else {
            $this->mensagem->erro('Erro ao excluir permissão.')->mensagemJS('top right')->flash();
        }

        Helpers::redirecionar('/admin/permissoes');
    }

    /**
     * Lista os módulos já cadastrados, usados no filtro da listagem e no
     * select do formulário.
     *
     * @param string $adicional Módulo que deve ser incluído mesmo sem estar
     *                          na base (evita perder a seleção ao editar)
     * @return string[]
     */
    private function modulos(string $adicional = ''): array
    {
        $modulos = array_map(
            fn($item) => (string) $item->modulo,
            (new PermissaoModel())->buscarModulos()
        );

        $modulos = array_values(array_unique(array_filter($modulos)));

        if ($adicional !== '' && !in_array($adicional, $modulos, true)) {
            $modulos[] = $adicional;
        }

        sort($modulos);

        return $modulos;
    }

    /**
     * Junta os campos validados do formulário para o mass assignment.
     *
     * O slug em branco é normalizado pelo model a partir do nome, e o módulo
     * passa por moduloCanonico() para assumir a grafia já existente.
     *
     * @return array<string, string>
     */
    private function dadosDoFormulario(PermissaoRequest $request): array
    {
        $dados = $request->validados();

        return [
            'nome'       => trim((string) ($dados['nome'] ?? '')),
            'label_slug' => trim((string) ($dados['label_slug'] ?? '')),
            'slug'       => trim((string) ($dados['slug'] ?? '')),
            'modulo'     => trim((string) ($dados['modulo'] ?? '')),
            'descricao'  => trim((string) ($dados['descricao'] ?? '')),
        ];
    }

    /**
     * Monta o conjunto de campos da permissão enviado para a auditoria.
     *
     * @return array<string, mixed>
     */
    private function dadosParaAuditoria(PermissaoModel $permissao): array
    {
        return [
            'nome'       => $permissao->nome,
            'label_slug' => $permissao->label_slug,
            'slug'       => $permissao->slug,
            'modulo'     => $permissao->modulo,
            'descricao'  => $permissao->descricao,
        ];
    }

    /**
     * Monta o HTML das ações de uma permissão, respeitando as permissões
     * do usuário logado.
     */
    private function renderAcoes(PermissaoModel $permissao): string
    {
        $acoes = '';

        if (Permissoes::temPermissao('permissoes_detalhes')) {
            $acoes .= '<a href="' . Helpers::url("/admin/permissao/detalhes/{$permissao->id}") . '" class="btn btn-outline-secondary btn-sm" title="Detalhes">'
                . '<i class="fas fa-info-circle"></i></a>';
        }

        if (Permissoes::temPermissao('permissoes_editar')) {
            $acoes .= '<a href="' . Helpers::url("/admin/permissao/editar/{$permissao->id}") . '" class="btn btn-outline-primary btn-sm" title="Editar">'
                . '<i class="fas fa-edit"></i></a>';
        }

        if (Permissoes::temPermissao('permissoes_deletar')) {
            $acoes .= '<a href="' . Helpers::url("/admin/permissao/deletar/{$permissao->id}") . '" class="btn btn-outline-danger btn-sm" title="Excluir" onclick="return confirm(\'Confirmar exclusão?\')">'
                . '<i class="fas fa-trash"></i></a>';
        }

        return '<div class="btn-group">' . $acoes . '</div>';
    }

    /**
     * Envia a resposta JSON e encerra a requisição.
     *
     * @param array<string, mixed> $dados
     * @return void
     */
    private function responderJson(array $dados): void
    {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($dados, JSON_UNESCAPED_UNICODE);
        exit;
    }
}