<?php

namespace App\Controllers\Admin;

use App\Core\Auditoria;
use App\Core\Helpers;
use App\Core\Permissoes;
use App\Models\ContatoModel;

class ContatoController extends AdminController
{
    /**
     * Lista todas as mensagens de contato recebidas pelo site.
     *
     * @return void
     */
    public function index(): void
    {
        $this->exigirPermissao('contatos_index', '/admin/dashboard');

        $contatoModel = new ContatoModel();

        echo $this->template->renderizar('contatos/index.html', [
            'titulo'    => 'Mensagens de Contato',
            'subtitulo' => 'Mensagens recebidas pelo formulário de contato do site',
            'contatos'  => $contatoModel->buscarOrdenados(),
            'naoLidos'  => $contatoModel->naoLidos(),
        ]);
    }

    /**
     * Exibe os detalhes de uma mensagem e a marca como lida.
     *
     * @param int $id
     * @return void
     */
    public function detalhes(int $id): void
    {
        $this->exigirPermissao('contatos_detalhes', '/admin/contatos');

        $contatoModel = new ContatoModel();
        $contato = $contatoModel->buscarPorId($id);

        if (!$contato) {
            $this->mensagem->erro('Mensagem não encontrada.')->flash();
            Helpers::redirecionar('/admin/contatos');
            return;
        }

        if ((int) $contato->lido === 0) {
            $contatoModel->marcarComoLido($id);
        }

        echo $this->template->renderizar('contatos/detalhes.html', [
            'titulo'    => 'Mensagem de Contato',
            'subtitulo' => 'Detalhes da mensagem recebida',
            'contato'   => $contato,
        ]);
    }

    /**
     * Exclui uma mensagem de contato.
     *
     * @param int $id
     * @return void
     */
    public function deletar(int $id): void
    {
        $this->exigirPermissao('contatos_deletar', '/admin/contatos');

        $contatoModel = new ContatoModel();
        $contato = $contatoModel->buscarPorId($id);

        if (!$contato) {
            $this->mensagem->erro('Mensagem não encontrada.')->flash();
            Helpers::redirecionar('/admin/contatos');
            return;
        }

        if ($contato->deletar()) {
            Auditoria::excluir('contatos', $id, [
                'nome'    => $contato->nome,
                'email'   => $contato->email,
                'assunto' => $contato->assunto,
            ]);
            $this->mensagem->sucesso('Mensagem excluída com sucesso.')->flash();
        } else {
            $this->mensagem->erro('Erro ao excluir a mensagem.')->flash();
        }

        Helpers::redirecionar('/admin/contatos');
    }

    public function marcarLida(int $id): void
    {
        if (!Permissoes::temPermissao('contatos_index')) {
            $this->json(['sucesso' => false, 'mensagem' => 'Acesso negado.'], 403, JSON_UNESCAPED_UNICODE);
        }

        $sucesso = (new ContatoModel())->marcarComoLido($id);

        $this->json([
            'sucesso' => $sucesso,
            'total'   => (new ContatoModel())->naoLidos(),
        ], $sucesso ? 200 : 404, JSON_UNESCAPED_UNICODE);
    }

    public function marcarTodas(): void
    {
        if (!Permissoes::temPermissao('contatos_index')) {
            $this->json(['sucesso' => false, 'mensagem' => 'Acesso negado.'], 403, JSON_UNESCAPED_UNICODE);
        }

        (new ContatoModel())->marcarTodasComoLidas();

        $this->json(['sucesso' => true], 200, JSON_UNESCAPED_UNICODE);
    }

    public function topbar(): void
    {
        if (!Permissoes::temPermissao('contatos_index')) {
            $this->json(['total' => 0, 'itens' => []], 200, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }

        $model = new ContatoModel();
        $itens = [];

        foreach ($model->buscarRecentesParaTopbar(5) as $contato) {
            $cadastradoEm = $contato->cadastrado_em;
            $cadastradoEm = $cadastradoEm instanceof \DateTimeInterface
                ? $cadastradoEm->format('Y-m-d H:i:s')
                : (string) $cadastradoEm;

            $itens[] = [
                'id'      => (int) $contato->id,
                'nome'    => (string) $contato->nome,
                'assunto' => (string) $contato->assunto,
                'resumo'  => Helpers::resumirTexto((string) $contato->mensagem, 70),
                'url'     => Helpers::url('/admin/contato/detalhes/' . $contato->id),
                'tempo'   => Helpers::contarTempoDecorrido($cadastradoEm),
            ];
        }

        $this->json([
            'total' => $model->naoLidos(),
            'itens' => $itens,
        ], 200, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
