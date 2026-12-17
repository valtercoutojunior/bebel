<?php

namespace App\Controllers\Admin;

use App\Core\Auditoria;
use App\Core\Helpers;
use App\Core\Permissoes;
use App\Models\NotificacaoModel;
use App\Models\UsuarioModel;
use App\Requests\NotificacaoRequest;

class NotificacaoController extends AdminController
{
    public function index(): void
    {
        $this->exigirPermissao('notificacoes_index', '/admin/dashboard');

        $model = new NotificacaoModel();

        echo $this->template->renderizar('notificacoes/index.html', [
            'titulo'       => 'Notificações',
            'subtitulo'    => 'Gerencie os avisos exibidos no painel administrativo',
            'notificacoes' => $model->listar(),
            'naoLidas'     => $model->contarNaoLidas((int) ($this->usuario->id ?? 0)),
        ]);
    }

    public function cadastrar(): void
    {
        $this->exigirPermissao('notificacoes_cadastrar', '/admin/notificacoes');

        echo $this->template->renderizar('notificacoes/formulario.html', [
            'titulo'    => 'Nova Notificação',
            'subtitulo' => 'Preencha os dados para cadastrar uma nova notificação',
            'usuarios'  => (new UsuarioModel())->buscarAtivos(),
            'tipos'     => NotificacaoModel::tiposValidos(),
        ]);
    }

    public function armazenar(NotificacaoRequest $request): void
    {
        $this->exigirPermissao('notificacoes_cadastrar', '/admin/notificacoes');

        $dados = $this->dadosDoFormulario($request);

        $notificacao = (new NotificacaoModel())->fill(array_merge($dados, [
            'criado_por_id' => (int) ($this->usuario->id ?? 0),
        ]));

        if ($notificacao->salvar()) {
            Auditoria::criar('notificacoes', (int) $notificacao->id, [
                'titulo' => $notificacao->titulo,
                'tipo'   => $notificacao->tipo,
            ]);

            $this->mensagem->sucesso('Notificação criada com sucesso.')->mensagemJS('top right')->flash();
            Helpers::redirecionar('/admin/notificacoes');
            return;
        }

        $this->mensagem->erro('Erro ao criar a notificação.')->mensagemJS('top right')->flash();
        Helpers::redirecionar('/admin/notificacao/cadastrar');
    }

    public function editar(int $id): void
    {
        $this->exigirPermissao('notificacoes_editar', '/admin/notificacoes');

        $notificacao = (new NotificacaoModel())->buscarPorId($id);

        if (!$notificacao) {
            $this->mensagem->erro('Notificação não encontrada.')->flash();
            Helpers::redirecionar('/admin/notificacoes');
            return;
        }

        echo $this->template->renderizar('notificacoes/formulario.html', [
            'titulo'       => 'Editar Notificação',
            'subtitulo'    => 'Atualize os dados da notificação',
            'notificacao'  => $notificacao,
            'usuarios'     => (new UsuarioModel())->buscarAtivos(),
            'tipos'        => NotificacaoModel::tiposValidos(),
        ]);
    }

    public function atualizar(int $id, NotificacaoRequest $request): void
    {
        $this->exigirPermissao('notificacoes_editar', '/admin/notificacoes');

        $model       = new NotificacaoModel();
        $notificacao = $model->buscarPorId($id);

        if (!$notificacao) {
            $this->mensagem->erro('Notificação não encontrada.')->flash();
            Helpers::redirecionar('/admin/notificacoes');
            return;
        }

        $notificacao->fill($this->dadosDoFormulario($request));

        if ($notificacao->salvar()) {
            Auditoria::atualizar('notificacoes', $id, null, [
                'titulo' => $notificacao->titulo,
                'tipo'   => $notificacao->tipo,
                'lido'   => $notificacao->lido,
            ]);

            $this->mensagem->sucesso('Notificação atualizada com sucesso.')->mensagemJS('top right')->flash();
            Helpers::redirecionar('/admin/notificacoes');
            return;
        }

        $this->mensagem->erro('Erro ao atualizar a notificação.')->mensagemJS('top right')->flash();
        Helpers::redirecionar('/admin/notificacao/editar/' . $id);
    }

    public function detalhes(int $id): void
    {
        $this->exigirPermissao('notificacoes_detalhes', '/admin/notificacoes');

        $model       = new NotificacaoModel();
        $notificacao = $model->buscarPorId($id);

        if (!$notificacao) {
            $this->mensagem->erro('Notificação não encontrada.')->flash();
            Helpers::redirecionar('/admin/notificacoes');
            return;
        }

        if ((int) $notificacao->lido === 0) {
            $notificacao->lido = 1;
            $notificacao->salvar();
        }

        echo $this->template->renderizar('notificacoes/detalhes.html', [
            'titulo'      => 'Detalhes da Notificação',
            'subtitulo'   => 'Informações da notificação',
            'notificacao' => $notificacao,
        ]);
    }

    public function deletar(int $id): void
    {
        $this->exigirPermissao('notificacoes_deletar', '/admin/notificacoes');

        $model       = new NotificacaoModel();
        $notificacao = $model->buscarPorId($id);

        if (!$notificacao) {
            $this->mensagem->erro('Notificação não encontrada.')->flash();
            Helpers::redirecionar('/admin/notificacoes');
            return;
        }

        $titulo = $notificacao->titulo;

        if ($notificacao->deletar()) {
            Auditoria::excluir('notificacoes', $id, ['titulo' => $titulo]);
            $this->mensagem->sucesso('Notificação excluída com sucesso.')->flash();
        } else {
            $this->mensagem->erro('Erro ao excluir a notificação.')->flash();
        }

        Helpers::redirecionar('/admin/notificacoes');
    }

    public function marcarLida(int $id): void
    {
        if (!Permissoes::temPermissao('notificacoes_index')) {
            $this->json(['sucesso' => false, 'mensagem' => 'Acesso negado.'], 403, JSON_UNESCAPED_UNICODE);
        }

        $sucesso = (new NotificacaoModel())->marcarComoLido($id, (int) ($this->usuario->id ?? 0));

        $this->json([
            'sucesso' => $sucesso,
            'total'   => (new NotificacaoModel())->contarNaoLidas((int) ($this->usuario->id ?? 0)),
        ], $sucesso ? 200 : 404, JSON_UNESCAPED_UNICODE);
    }

    public function marcarTodas(): void
    {
        if (!Permissoes::temPermissao('notificacoes_index')) {
            $this->json(['sucesso' => false, 'mensagem' => 'Acesso negado.'], 403, JSON_UNESCAPED_UNICODE);
        }

        (new NotificacaoModel())->marcarTodasComoLidas((int) ($this->usuario->id ?? 0));

        $this->json(['sucesso' => true], 200, JSON_UNESCAPED_UNICODE);
    }

    public function topbar(): void
    {
        $usuarioId = (int) ($this->usuario->id ?? 0);

        if (!Permissoes::temPermissao('notificacoes_index')) {
            $this->json(['total' => 0, 'itens' => []], 200, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }

        $model = new NotificacaoModel();
        $itens = [];

        foreach ($model->paraTopbar($usuarioId, 5) as $notificacao) {
            $url = $notificacao->url ? (string) $notificacao->url : null;

            if ($url !== null && !str_starts_with($url, 'http')) {
                $url = Helpers::url($url);
            }

            $cadastradoEm = $notificacao->cadastrado_em;
            $cadastradoEm = $cadastradoEm instanceof \DateTimeInterface
                ? $cadastradoEm->format('Y-m-d H:i:s')
                : (string) $cadastradoEm;

            $itens[] = [
                'id'       => (int) $notificacao->id,
                'titulo'   => (string) $notificacao->titulo,
                'mensagem' => (string) $notificacao->mensagem,
                'tipo'     => (string) $notificacao->tipo,
                'icone'    => (string) $notificacao->icone,
                'url'      => $url,
                'lido'     => (bool) $notificacao->lido,
                'tempo'    => Helpers::contarTempoDecorrido($cadastradoEm),
            ];
        }

        $this->json([
            'total' => $model->contarNaoLidas($usuarioId),
            'itens' => $itens,
        ], 200, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    private function dadosDoFormulario(NotificacaoRequest $request): array
    {
        $dados = $request->validados();
        $tipo  = trim((string) ($dados->tipo ?? 'info'));
        $icone = trim((string) ($dados->icone ?? ''));

        return [
            'titulo'     => trim((string) ($dados->titulo ?? '')),
            'mensagem'   => trim((string) ($dados->mensagem ?? '')),
            'tipo'       => in_array($tipo, NotificacaoModel::tiposValidos(), true) ? $tipo : 'info',
            'icone'      => $icone !== '' ? $icone : NotificacaoModel::iconeParaTipo($tipo),
            'url'        => trim((string) ($dados->url ?? '')) ?: null,
            'usuario_id' => !empty($dados->usuario_id) ? (int) $dados->usuario_id : null,
            'lido'       => !empty($dados->lido) && (string) $dados->lido !== '0' ? 1 : 0,
        ];
    }
}
