<?php

namespace App\Controllers\Admin;

use App\Core\Auditoria;
use App\Core\Helpers;
use App\Core\Permissoes;
use App\Core\Request;
use App\Core\Sessao;
use App\Models\AuditoriaModel;
use App\Models\NivelAcessoModel;
use App\Models\UsuarioModel;
use App\Bibliotecas\Upload;
use App\Requests\UsuarioRequest;

class UsuarioController extends AdminController
{
    /**
     * Diretório relativo onde os avatares ficam salvos.
     */
    private const DIRETORIO_AVATARES = '/uploads/avatares';

    // /**
    //  * Lista os usuários não deletados.
    //  *
    //  * @return void
    //  */
    public function index(Request $request): void
    {
        $this->exigirPermissao('usuarios_index', '/admin/dashboard');

        $busca     = trim((string) $request->input('q', ''));
        $pagina    = max(1, (int) $request->input('pagina', 1));
        $porPagina = 12;

        $model     = new UsuarioModel();
        $resultado = $model->buscarParaDatatable($busca, 'nome', 'ASC', ($pagina - 1) * $porPagina, $porPagina);

        $totalPaginas = max(1, (int) ceil($resultado['filtrados'] / $porPagina));

        if ($pagina > $totalPaginas) {
            $pagina    = $totalPaginas;
            $resultado = $model->buscarParaDatatable($busca, 'nome', 'ASC', ($pagina - 1) * $porPagina, $porPagina);
        }

        echo $this->template->renderizar('usuarios/index.html', [
            'titulo'        => 'Usuários',
            'subtitulo'     => 'Gerencie os usuários do sistema',
            'usuarios'      => $resultado['dados'],
            'busca'         => $busca,
            'pagina'        => $pagina,
            'porPagina'     => $porPagina,
            'totalPaginas'  => $totalPaginas,
            'totalGeral'    => $resultado['total'],
            'totalFiltrado' => $resultado['filtrados'],
        ]);
    }

    /**
     * Endpoint JSON consumido pelo DataTables (server-side processing).
     *
     * @return void
     */
    public function datatable(): void
    {
        $this->exigirPermissao('usuarios_index', '/admin/dashboard');

        $draw   = isset($_GET['draw']) ? (int) $_GET['draw'] : 1;
        $inicio = isset($_GET['start']) ? (int) $_GET['start'] : 0;
        $limite = isset($_GET['length']) ? (int) $_GET['length'] : 10;
        $busca  = isset($_GET['search']['value']) ? trim((string) $_GET['search']['value']) : '';

        if ($limite <= 0) {
            $limite = 10;
        }

        // Mapeia o índice da coluna clicada no DataTables (client-side) para a coluna real no banco
        $mapaColunas   = [1 => 'nome', 2 => 'email', 3 => 'status', 4 => 'ultimo_login'];
        $colunaIndex   = isset($_GET['order'][0]['column']) ? (int) $_GET['order'][0]['column'] : 1;
        $colunaOrdenar = $mapaColunas[$colunaIndex] ?? 'nome';
        $direcao       = (isset($_GET['order'][0]['dir']) && strtolower($_GET['order'][0]['dir']) === 'desc') ? 'DESC' : 'ASC';

        $resultado = (new UsuarioModel())->buscarParaDatatable($busca, $colunaOrdenar, $direcao, $inicio, $limite);

        $linhas = array_map(function ($usuario) {
            return [
                'avatar'       => $this->renderAvatarCell($usuario),
                'nome'         => htmlspecialchars($usuario->nome, ENT_QUOTES, 'UTF-8'),
                'email'        => htmlspecialchars($usuario->email, ENT_QUOTES, 'UTF-8'),
                'status'       => $this->renderStatusCell($usuario->status),
                'ultimo_login' => $usuario->ultimo_login ? Helpers::formatarDataPtBr($usuario->ultimo_login) : 'Nunca acessou',
                'acoes'        => $this->renderAcoesCell($usuario),
            ];
        }, $resultado['dados']);

        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'draw'            => $draw,
            'recordsTotal'    => $resultado['total'],
            'recordsFiltered' => $resultado['filtrados'],
            'data'            => $linhas,
        ]);
        exit;
    }

    /**
     * Monta o HTML da célula de avatar.
     *
     * @param object $usuario
     * @return string
     */
    private function renderAvatarCell(object $usuario): string
    {
        $src = !empty($usuario->avatar)
            ? Helpers::url($usuario->avatar)
            : 'https://ui-avatars.com/api/?name=' . urlencode($usuario->nome) . '&background=4f46e5&color=fff';

        $nome = htmlspecialchars($usuario->nome, ENT_QUOTES, 'UTF-8');

        return '<img src="' . htmlspecialchars($src, ENT_QUOTES, 'UTF-8')
            . '" class="usuario-avatar-tabela" loading="lazy" alt="Avatar de ' . $nome . '">';
    }

    /**
     * Monta o HTML do badge de status.
     *
     * @param string $status
     * @return string
     */
    private function renderStatusCell(string $status): string
    {
        return match ($status) {
            'ativo'     => '<span class="sge-badge sge-soft-success">Ativo</span>',
            'bloqueado' => '<span class="sge-badge sge-soft-danger">Bloqueado</span>',
            default     => '<span class="sge-badge sge-soft-secondary">Inativo</span>',
        };
    }

    /**
     * Monta o HTML da célula de ações, respeitando as permissões do usuário logado.
     *
     * Os botões usam classes de gatilho (`js-usuario-modal` e `js-usuario-excluir`)
     * para abrir os modais carregados pela tela de listagem.
     *
     * @param object $usuario
     * @return string
     */
    private function renderAcoesCell(object $usuario): string
    {
        $nome = htmlspecialchars($usuario->nome, ENT_QUOTES, 'UTF-8');
        $html = '<div class="d-flex justify-content-end gap-1 text-nowrap">';

        if (Permissoes::temPermissao('usuarios_detalhes')) {
            $url = Helpers::url('/admin/usuario/detalhes/' . $usuario->id);
            $html .= '<button type="button" class="btn btn-sm btn-outline-secondary js-usuario-modal"'
                . ' data-url="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '"'
                . ' data-titulo="Detalhes do usuário" data-subtitulo="Informações do usuário selecionado"'
                . ' title="Detalhes" aria-label="Detalhes"><i class="bi bi-eye"></i></button>';
        }

        if (Permissoes::temPermissao('usuarios_editar')) {
            $url = Helpers::url('/admin/usuario/editar/' . $usuario->id);
            $html .= '<button type="button" class="btn btn-sm btn-outline-primary js-usuario-modal"'
                . ' data-url="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '"'
                . ' data-titulo="Editar usuário" data-subtitulo="Atualize os dados do usuário"'
                . ' title="Editar" aria-label="Editar"><i class="bi bi-pencil"></i></button>';
        }

        if (Permissoes::temPermissao('usuarios_deletar')) {
            $url = Helpers::url('/admin/usuario/deletar/' . $usuario->id);
            $html .= '<button type="button" class="btn btn-sm btn-outline-danger js-usuario-excluir"'
                . ' data-url-deletar="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '"'
                . ' data-nome="' . $nome . '"'
                . ' title="Excluir" aria-label="Excluir"><i class="bi bi-trash3"></i></button>';
        }

        $html .= '</div>';
        return $html;
    }


    /**
     * Exibe o formulário de cadastro.
     *
     * @return void
     */
    public function cadastrar(Request $request): void
    {
        $this->exigirPermissao('usuarios_cadastrar', '/admin/usuarios');

        $dados = [
            'titulo'             => 'Novo Usuário',
            'subtitulo'          => 'Cadastre um novo usuário do sistema',
            'niveisDisponiveis'  => $this->carregarNiveisDisponiveis(),
        ];

        if ($this->requisicaoFragmento($request)) {
            echo $this->template->renderizar('usuarios/_formulario_conteudo.html', $dados);
            return;
        }

        echo $this->template->renderizar('usuarios/formulario.html', $dados);
    }

    /**
     * Processa o cadastro de um usuário.
     *
     * @return void
     */
    public function armazenar(UsuarioRequest $request): void
    {
        $this->exigirPermissao('usuarios_cadastrar', '/admin/usuarios');

        $dados = $request->validados();

        // Os níveis são aplicados somente depois que o usuário é gravado,
        // por isso saem do array de atribuição em massa.
        $niveis = $dados['niveis'] ?? [];
        unset($dados['niveis']);

        // O CPF já chega normalizado (somente dígitos) e validado pela regra
        // 'cpf' do UsuarioRequest, que delega para Helpers::validarCpf().
        $dados['cpf'] = $this->valorOuNull($dados['cpf'] ?? '');

        $caminhoAvatar = null;
        if ($request->request()->hasFile('avatar')) {
            $caminhoAvatar = $this->processarUploadAvatar($request->request()->file('avatar'));
            if (!$caminhoAvatar) {
                (new \App\Core\Sessao())->criar('form_old', $request->request()->todas());
                Helpers::redirecionar('/admin/usuarios?abrir=cadastrar');
                return;
            }
        }
        
        $dados['senha'] = Helpers::gerarSenha($dados['senha']);
        unset($dados['senha_confirmation']);

        if ($caminhoAvatar) {
            $dados['avatar'] = $caminhoAvatar;
        }

        $usuario = (new UsuarioModel())->fill($dados);

        if (!$usuario->salvar()) {
            $this->mensagem->erro('Erro ao criar usuário.')->flash();
            Helpers::redirecionar('/admin/usuarios?abrir=cadastrar');
            return;
        }

        // Sem nenhum nível marcado o usuário fica sem vínculo (nível nulo).
        $usuario->sincronizarNiveis($niveis);

        Auditoria::criar('usuarios', (int) $usuario->id, [
            'nome'   => $usuario->nome,
            'email'  => $usuario->email,
            'status' => $usuario->status,
        ]);

        $this->mensagem->sucesso('Usuário criado com sucesso.')->flash();
        Helpers::redirecionar('/admin/usuarios');
    }

    /**
     * Exibe o formulário de edição.
     *
     * @param int $id
     * @return void
     */
    public function editar(Request $request, int $id): void
    {
        $this->exigirPermissao('usuarios_editar', '/admin/usuarios');

        $usuario = (new UsuarioModel())->buscarPorId($id);

        if (!$usuario) {
            $this->mensagem->erro('Usuário não encontrado.')->flash();
            Helpers::redirecionar('/admin/usuarios');
            return;
        }

        $dados = [
            'titulo'             => 'Editar Usuário',
            'subtitulo'          => 'Atualize os dados do usuário',
            'usuario'            => $usuario,
            'niveisDisponiveis'  => $this->carregarNiveisDisponiveis(),
            'niveisAtuaisIds'    => $usuario->niveisIds(),
        ];

        if ($this->requisicaoFragmento($request)) {
            echo $this->template->renderizar('usuarios/_formulario_conteudo.html', $dados);
            return;
        }

        echo $this->template->renderizar('usuarios/formulario.html', $dados);
    }

    /**
     * Processa a atualização de um usuário.
     *
     * @param int $id
     * @return void
     */
    public function atualizar(int $id, UsuarioRequest $request): void
    {
        $this->exigirPermissao('usuarios_editar', '/admin/usuarios');

        $model   = new UsuarioModel();
        $usuario = $model->buscarPorId($id);

        if (!$usuario) {
            $this->mensagem->erro('Usuário não encontrado.')->flash();
            Helpers::redirecionar('/admin/usuarios');
            return;
        }

        $dados = $request->validados();

        // Os níveis são aplicados somente depois que o usuário é gravado,
        // por isso saem do array de atribuição em massa.
        $niveis = $dados['niveis'] ?? [];
        unset($dados['niveis']);

        // O CPF já chega normalizado (somente dígitos) e validado pela regra
        // 'cpf' do UsuarioRequest, que delega para Helpers::validarCpf().
        $dados['cpf'] = $this->valorOuNull($dados['cpf'] ?? '');

        // Avatar: mantém o atual, salvo se enviar um novo arquivo ou marcar remoção
        $caminhoAvatar = $usuario->avatar;

        if ($request->request()->hasFile('avatar')) {
            $novoCaminho = $this->processarUploadAvatar($request->request()->file('avatar'));
            if (!$novoCaminho) {
                Helpers::redirecionar('/admin/usuarios?abrir=editar&id=' . $id);
                return;
            }
            $this->removerAvatarFisico($usuario->avatar);
            $caminhoAvatar = $novoCaminho;
        } elseif ($request->request()->input('remover_avatar') === '1') {
            $this->removerAvatarFisico($usuario->avatar);
            $caminhoAvatar = null;
        }

        $dados['avatar'] = $caminhoAvatar;

        // Senha só é alterada se o campo foi preenchido
        if (!empty($dados['senha'])) {
            $dados['senha'] = Helpers::gerarSenha($dados['senha']);            
        } else {
            unset($dados['senha']);
        }
        unset($dados['senha_confirmation']);

        $usuario->fill($dados);

       
        if (!$usuario->salvar()) {
            $this->mensagem->erro('Erro ao atualizar usuário.')->flash();
            Helpers::redirecionar('/admin/usuarios?abrir=editar&id=' . $id);
            return;
        }

        // Sem nenhum nível marcado o usuário fica sem vínculo (nível nulo).
        $usuario->sincronizarNiveis($niveis);

        Auditoria::atualizar('usuarios', $id, [
            'nome'   => $usuario->nome,
            'email'  => $usuario->email,
            'status' => $usuario->status,
        ], [
            'nome'   => $dados['nome'],
            'email'  => $dados['email'],
            'status' => $dados['status'],
        ]);

        $this->mensagem->sucesso('Usuário atualizado com sucesso.')->flash();
        Helpers::redirecionar('/admin/usuarios');
    }

    /**
     * Exibe os detalhes de um usuário.
     *
     * @param int $id
     * @return void
     */
    public function detalhes(Request $request, int $id): void
    {
        $this->exigirPermissao('usuarios_detalhes', '/admin/usuarios');

        $usuario = (new UsuarioModel())->find($id);

        if (!$usuario) {
            $this->mensagem->erro('Usuário não encontrado.')->flash();
            Helpers::redirecionar('/admin/usuarios');
            return;
        }

        $timelineAuditoria = null;
        $totalAcoesAuditoria = 0;

        if (\App\Core\Permissoes::temPermissao('auditoria_usuario')) {
            $auditoriaModel = new \App\Models\AuditoriaModel();
            $timelineAuditoria = $auditoriaModel->timelinePorUsuario((int) $usuario->id);

            foreach ($timelineAuditoria as $dia => $acoes) {
                foreach ($acoes as $acao) {
                    $acao->descricao = $auditoriaModel->descrever($acao);
                }
                $timelineAuditoria[$dia] = $acoes;
            }

            $totalAcoesAuditoria = array_sum(array_map('count', $timelineAuditoria));
        }

        $dados = [
            'titulo'              => 'Detalhes do Usuário',
            'subtitulo'           => 'Informações do usuário selecionado',
            'usuario'             => $usuario,
            'niveis'              => $usuario->niveis() ?? [],
            'posts'               => $usuario->posts() ?? [],
            'timelineAuditoria'   => $timelineAuditoria,
            'totalAcoesAuditoria' => $totalAcoesAuditoria,
        ];

        if ($this->requisicaoFragmento($request)) {
            echo $this->template->renderizar('usuarios/_detalhes_conteudo.html', $dados);
            return;
        }

        echo $this->template->renderizar('usuarios/detalhes.html', $dados);
    }

    /**
     * Move um usuário para a lixeira (soft delete).
     *
     * @param int $id
     * @return void
     */
    public function deletar(int $id): void
    {
        $this->exigirPermissao('usuarios_deletar', '/admin/usuarios');

        // Trava de segurança: impede que o usuário logado exclua a própria conta por aqui
        if ($id === (int) $this->usuario->id) {
            $this->mensagem->erro('Você não pode excluir a sua própria conta por aqui.')->flash();
            Helpers::redirecionar('/admin/usuarios');
            return;
        }

        $model = new UsuarioModel();

        if (!$model->buscarPorId($id)) {
            $this->mensagem->erro('Usuário não encontrado.')->flash();
            Helpers::redirecionar('/admin/usuarios');
            return;
        }

        if ($model->moverParaLixeira($id)) {
            $usuarioDeletado = $model->buscar('id = :id', "id={$id}")->resultado();
            Auditoria::excluir('usuarios', $id, [
                'nome'  => $usuarioDeletado->nome ?? null,
                'email' => $usuarioDeletado->email ?? null,
            ]);
            $this->mensagem->sucesso('Usuário movido para a lixeira.')->flash();
        } else {
            $this->mensagem->erro('Erro ao excluir usuário.')->flash();
        }

        Helpers::redirecionar('/admin/usuarios');
    }

    /**
     * Lista os usuários na lixeira.
     *
     * @return void
     */
    public function lixeira(): void
    {
        $this->exigirPermissao('usuarios_deletar', '/admin/usuarios');

        $usuarios = (new UsuarioModel())->buscarDeletados();

        echo $this->template->renderizar('usuarios/lixeira.html', [
            'titulo'    => 'Lixeira de Usuários',
            'subtitulo' => 'Usuários excluídos — restaure ou remova definitivamente',
            'usuarios'  => $usuarios,
        ]);
    }

    /**
     * Restaura um usuário da lixeira.
     *
     * @param int $id
     * @return void
     */
    public function restaurar(int $id): void
    {
        $this->exigirPermissao('usuarios_deletar', '/admin/usuarios');

        if ((new UsuarioModel())->restaurar($id)) {
            Auditoria::registrar('restore', 'usuarios', $id);
            $this->mensagem->sucesso('Usuário restaurado com sucesso.')->flash();
        } else {
            $this->mensagem->erro('Erro ao restaurar usuário.')->flash();
        }

        Helpers::redirecionar('/admin/usuario/lixeira');
    }

    /**
     * Remove definitivamente um usuário da lixeira.
     *
     * @param int $id
     * @return void
     */
    public function excluirPermanente(int $id): void
    {
        $this->exigirPermissao('usuarios_deletar', '/admin/usuarios');

        if ((new UsuarioModel())->excluirPermanente($id)) {
            Auditoria::excluir('usuarios', $id, ['permanente' => true]);
            $this->mensagem->sucesso('Usuário excluído permanentemente.')->flash();
        } else {
            $this->mensagem->erro('Erro ao excluir usuário permanentemente.')->flash();
        }

        Helpers::redirecionar('/admin/usuario/lixeira');
    }

    /**
     * Processa o upload da imagem de avatar usando a classe Upload.
     *
     * @param array|null $file
     * @return string|null
     */
    private function processarUploadAvatar(?array $file): ?string
    {
        if (empty($file)) {
            return null;
        }

        $upload = new Upload();

        $upload
            ->arquivo($file)
            ->diretorio(dirname(__DIR__, 3) . '/uploads')
            ->subDiretorio('avatares')
            ->tamanhoMaximo(3)
            ->formato('webp')
            ->qualidade(85)
            ->cortar(320, 320)
            ->enviar();

        if (!$upload->sucesso()) {
            $this->mensagem->erro($upload->erro() ?? 'Erro ao fazer upload do avatar.')->flash();
            return null;
        }

        return self::DIRETORIO_AVATARES . '/' . $upload->nomeArquivo();
    }

    /**
     * Remove fisicamente o arquivo de avatar anterior, se existir.
     *
     * @param string|null $caminhoRelativo
     * @return void
     */
    private function removerAvatarFisico(?string $caminhoRelativo): void
    {
        if (empty($caminhoRelativo)) {
            return;
        }

        $caminhoFisico = dirname(__DIR__, 3) . $caminhoRelativo;

        if (file_exists($caminhoFisico) && is_file($caminhoFisico)) {
            unlink($caminhoFisico);
        }
    }

    /**
     * Converte um valor vazio em null (campos de endereço são opcionais).
     *
     * @param mixed $valor
     * @return string|null
     */
    private function valorOuNull(mixed $valor): ?string
    {
        $valor = trim((string) $valor);
        return $valor === '' ? null : $valor;
    }

    /**
     * Retorna os níveis de acesso disponíveis (não deletados) para o multi-select do formulário.
     *
     * @return array
     */
    private function carregarNiveisDisponiveis(): array
    {
        return (new NivelAcessoModel())
            ->buscar('deletado_em IS NULL')
            ->ordenar('nome ASC')
            ->resultado(true) ?? [];
    }

    /**
     * Indica se a requisição pede apenas o fragmento (conteúdo) da tela.
     *
     * @param Request $request
     * @return bool
     */
    private function requisicaoFragmento(Request $request): bool
    {
        if ((string) $request->input('fragmento', '') === '1') {
            return true;
        }

        return strtolower((string) $request->header('X-Requested-With', '')) === 'xmlhttprequest';
    }
}
