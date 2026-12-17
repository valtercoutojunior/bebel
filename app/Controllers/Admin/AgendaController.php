<?php

namespace App\Controllers\Admin;

use App\Core\Auditoria;
use App\Core\Helpers;
use App\Core\Request;
use App\Models\AgendaModel;
use App\Models\UsuarioModel;
use App\Requests\AgendaAdminRequest;

/**
 * Controller da agenda no painel administrativo.
 *
 * Aplica as permissões do módulo e delega ao AgendaModel o escopo de
 * visibilidade: superadministradores veem tudo; administradores veem todos
 * os compromissos exceto os pertencentes a superadministradores.
 */
class AgendaController extends AdminController
{
    /**
     * Exibe a listagem da agenda com calendário, filtros e cards de status.
     *
     * @param Request $request
     * @return void
     */
    public function index(Request $request): void
    {
        $this->exigirPermissao('agendas_index', '/admin/dashboard');

        $usuario = $this->usuarioAgenda();
        $model   = new AgendaModel();
        $filtros = $this->filtros($request);

        echo $this->template->renderizar('agendas/index.html', [
            'titulo'               => 'Gerenciar Agenda',
            'subtitulo'            => 'Gerencie os compromissos de todos os usuários',
            'usuario'              => $usuario,
            'agendas'              => $model->buscarTodos($filtros, $usuario),
            'filtros'              => $filtros,
            'statusOpcoes'         => AgendaModel::rotulosStatus(),
            'contagemStatus'       => $model->contarPorStatus($usuario),
            'classificacoesOpcoes' => AgendaModel::rotulosClassificacao(),
            'classificacoesHex'    => AgendaModel::CLASSIFICACAO_HEX,
            'usuariosOpcoes'       => $model->usuariosVisiveis($usuario),
        ]);
    }

    /**
     * Fornece os eventos do FullCalendar em JSON, respeitando filtros e visibilidade.
     *
     * @param Request $request
     * @return void
     */
    public function eventos(Request $request): void
    {
        $this->exigirPermissao('agendas_index', '/admin/dashboard');

        $usuario = $this->usuarioAgenda();
        $filtros = $this->filtros($request);

        $inicio = trim((string) $request->input('start', ''));
        $fim    = trim((string) $request->input('end', ''));

        if ($inicio !== '') {
            $filtros['periodo_inicio'] = $inicio;
        }

        if ($fim !== '') {
            $filtros['periodo_fim'] = $fim;
        }

        $this->responderJson((new AgendaModel())->eventosParaCalendario(
            $filtros,
            $usuario,
            '/admin/agenda/detalhes/'
        ));
    }

    /**
     * Exibe o formulário de cadastro de um novo compromisso.
     *
     * Quando a requisição é um fragmento (offcanvas via fetch), devolve apenas
     * o conteúdo do formulário; caso contrário, devolve a página completa.
     *
     * @param Request $request
     * @return void
     */
    public function cadastrar(Request $request): void
    {
        $this->exigirPermissao('agendas_cadastrar', '/admin/agendas');

        $usuario = $this->usuarioAgenda();

        $dados = [
            'titulo'               => 'Novo compromisso',
            'subtitulo'            => 'Cadastre um compromisso na agenda',
            'usuario'              => $usuario,
            'agenda'               => null,
            'statusOpcoes'         => AgendaModel::rotulosStatus(),
            'classificacoesOpcoes' => AgendaModel::rotulosClassificacao(),
            'usuariosOpcoes'       => (new AgendaModel())->usuariosVisiveis($usuario),
            'acoesFormulario'      => Helpers::url('/admin/agenda/armazenar'),
        ];

        if ($this->requisicaoFragmento($request)) {
            echo $this->template->renderizar('agendas/_formulario_conteudo.html', $dados);
            return;
        }

        echo $this->template->renderizar('agendas/formulario.html', $dados);
    }

    /**
     * Valida e salva um novo compromisso, registrando a auditoria da criação.
     *
     * @param AgendaAdminRequest $request
     * @return void
     */
    public function armazenar(AgendaAdminRequest $request): void
    {
        $this->exigirPermissao('agendas_cadastrar', '/admin/agendas');

        $usuario = $this->usuarioAgenda();
        $agenda  = new AgendaModel();

        $agenda->fill($this->dadosDoFormulario($request->validados(), $usuario));

        if (!$agenda->salvar()) {
            $this->mensagem->erro('Não foi possível cadastrar o compromisso.')->flash();
            Helpers::redirecionar('/admin/agenda/cadastrar');
            return;
        }

        Auditoria::criar('agendas', (int) $agenda->id, $this->dadosParaAuditoria($agenda));
        $this->mensagem->sucesso('Compromisso cadastrado com sucesso.')->flash();
        Helpers::redirecionar('/admin/agendas');
    }

    /**
     * Exibe o formulário de edição de um compromisso visível ao usuário logado.
     *
     * @param Request $request
     * @param int $id
     * @return void
     */
    public function editar(Request $request, int $id): void
    {
        $this->exigirPermissao('agendas_editar', '/admin/agendas');

        $usuario = $this->usuarioAgenda();
        $agenda  = (new AgendaModel())->buscarPorIdVisivel($id, $usuario);

        if (!$agenda) {
            $this->mensagem->erro('Compromisso não encontrado ou fora do seu escopo de visibilidade.')->flash();
            Helpers::redirecionar('/admin/agendas');
            return;
        }

        $dados = [
            'titulo'               => 'Editar compromisso',
            'subtitulo'            => $agenda->titulo,
            'usuario'              => $usuario,
            'agenda'               => $agenda,
            'statusOpcoes'         => AgendaModel::rotulosStatus(),
            'classificacoesOpcoes' => AgendaModel::rotulosClassificacao(),
            'usuariosOpcoes'       => (new AgendaModel())->usuariosVisiveis($usuario),
            'acoesFormulario'      => Helpers::url('/admin/agenda/atualizar/' . $id),
        ];

        if ($this->requisicaoFragmento($request)) {
            echo $this->template->renderizar('agendas/_formulario_conteudo.html', $dados);
            return;
        }

        echo $this->template->renderizar('agendas/formulario.html', $dados);
    }

    /**
     * Valida e atualiza um compromisso, registrando os dados anteriores e os novos.
     *
     * @param AgendaAdminRequest $request
     * @param int $id
     * @return void
     */
    public function atualizar(AgendaAdminRequest $request, int $id): void
    {
        $this->exigirPermissao('agendas_editar', '/admin/agendas');

        $usuario = $this->usuarioAgenda();
        $model   = new AgendaModel();
        $agenda  = $model->buscarPorIdVisivel($id, $usuario);

        if (!$agenda) {
            $this->mensagem->erro('Compromisso não encontrado ou fora do seu escopo de visibilidade.')->flash();
            Helpers::redirecionar('/admin/agendas');
            return;
        }

        $antes = $this->dadosParaAuditoria($agenda);
        $agenda->fill($this->dadosDoFormulario($request->validados(), $usuario));

        if (!$agenda->salvar()) {
            $this->mensagem->erro('Não foi possível atualizar o compromisso.')->flash();
            Helpers::redirecionar('/admin/agenda/editar/' . $id);
            return;
        }

        Auditoria::atualizar('agendas', $id, $antes, $this->dadosParaAuditoria($agenda));
        $this->mensagem->sucesso('Compromisso atualizado com sucesso.')->flash();
        Helpers::redirecionar('/admin/agendas');
    }

    /**
     * Atualiza início, término e dia inteiro de um evento movido/redimensionado no calendário.
     *
     * @param Request $request
     * @param int $id
     * @return void
     */
    public function atualizarDatas(Request $request, int $id): void
    {
        $this->exigirPermissao('agendas_editar', '/admin/agendas');

        $usuario = $this->usuarioAgenda();
        $model   = new AgendaModel();
        $agenda  = $model->buscarPorIdVisivel($id, $usuario);

        if (!$agenda) {
            $this->responderJson(['sucesso' => false, 'mensagem' => 'Compromisso não encontrado.'], 404);
        }

        $inicio     = trim((string) $request->input('start', ''));
        $fim        = trim((string) $request->input('end', ''));
        $diaInteiro = $this->booleano($request->input('allDay', false));

        $inicioBanco = $model->dataParaBanco($inicio);
        $fimBanco    = $model->dataParaBanco($fim);

        if ($inicioBanco === null || $fimBanco === null) {
            $this->responderJson(['sucesso' => false, 'mensagem' => 'Período inválido.'], 422);
        }

        if ($fimBanco < $inicioBanco) {
            $this->responderJson(['sucesso' => false, 'mensagem' => 'O término deve ser igual ou posterior ao início.'], 422);
        }

        $antes = $this->dadosParaAuditoria($agenda);

        if (!$model->atualizarPeriodo($id, $inicioBanco, $fimBanco, $diaInteiro, $usuario)) {
            $this->responderJson(['sucesso' => false, 'mensagem' => 'Não foi possível atualizar o período.'], 500);
        }

        $atualizada = $model->buscarPorIdVisivel($id, $usuario);

        Auditoria::atualizar(
            'agendas',
            $id,
            $antes,
            $atualizada ? $this->dadosParaAuditoria($atualizada) : null
        );

        $this->responderJson(['sucesso' => true, 'mensagem' => 'Período atualizado com sucesso.']);
    }

    /**
     * Exibe os detalhes de um compromisso visível ao usuário logado.
     *
     * @param Request $request
     * @param int $id
     * @return void
     */
    public function detalhes(Request $request, int $id): void
    {
        $this->exigirPermissao('agendas_detalhes', '/admin/agendas');

        $usuario = $this->usuarioAgenda();
        $agenda  = (new AgendaModel())->buscarPorIdVisivel($id, $usuario);

        if (!$agenda) {
            $this->mensagem->erro('Compromisso não encontrado ou fora do seu escopo de visibilidade.')->flash();
            Helpers::redirecionar('/admin/agendas');
            return;
        }

        $dados = [
            'titulo'               => 'Detalhes do compromisso',
            'subtitulo'            => $agenda->titulo,
            'usuario'              => $usuario,
            'agenda'               => $agenda,
            'statusOpcoes'         => AgendaModel::rotulosStatus(),
            'classificacoesOpcoes' => AgendaModel::rotulosClassificacao(),
            'classificacoesHex'    => AgendaModel::CLASSIFICACAO_HEX,
        ];

        if ($this->requisicaoFragmento($request)) {
            echo $this->template->renderizar('agendas/_detalhes_conteudo.html', $dados);
            return;
        }

        echo $this->template->renderizar('agendas/detalhes.html', $dados);
    }

    /**
     * Move um compromisso visível para a lixeira (soft delete) e registra a auditoria.
     *
     * @param int $id
     * @return void
     */
    public function deletar(int $id): void
    {
        $this->exigirPermissao('agendas_deletar', '/admin/agendas');

        $usuario = $this->usuarioAgenda();
        $model   = new AgendaModel();
        $agenda  = $model->buscarPorIdVisivel($id, $usuario);

        if (!$agenda) {
            $this->mensagem->erro('Compromisso não encontrado ou fora do seu escopo de visibilidade.')->flash();
            Helpers::redirecionar('/admin/agendas');
            return;
        }

        $antes = $this->dadosParaAuditoria($agenda);

        if ($model->moverParaLixeira($id, $usuario)) {
            Auditoria::excluir('agendas', $id, $antes);
            $this->mensagem->sucesso('Compromisso movido para a lixeira.')->flash();
        } else {
            $this->mensagem->erro('Não foi possível excluir o compromisso.')->flash();
        }

        Helpers::redirecionar('/admin/agendas');
    }

    /**
     * Lista os compromissos excluídos que estão dentro do escopo do usuário logado.
     *
     * @return void
     */
    public function lixeira(): void
    {
        $this->exigirPermissao('agendas_deletar', '/admin/agendas');

        $usuario = $this->usuarioAgenda();

        echo $this->template->renderizar('agendas/lixeira.html', [
            'titulo'               => 'Lixeira da agenda',
            'subtitulo'            => 'Compromissos excluídos que podem ser restaurados',
            'usuario'              => $usuario,
            'agendas'              => (new AgendaModel())->buscarDeletadas($usuario),
            'classificacoesOpcoes' => AgendaModel::rotulosClassificacao(),
        ]);
    }

    /**
     * Restaura um compromisso da lixeira e registra a auditoria da restauração.
     *
     * @param int $id
     * @return void
     */
    public function restaurar(int $id): void
    {
        $this->exigirPermissao('agendas_deletar', '/admin/agenda/lixeira');

        $usuario = $this->usuarioAgenda();
        $model   = new AgendaModel();
        $agenda  = $model->buscarPorIdVisivel($id, $usuario, true);

        if (!$agenda) {
            $this->mensagem->erro('Compromisso não encontrado na lixeira.')->flash();
            Helpers::redirecionar('/admin/agenda/lixeira');
            return;
        }

        if ($model->restaurar($id, $usuario)) {
            Auditoria::atualizar('agendas', $id, ['deletado_em' => true], ['restaurado' => true]);
            $this->mensagem->sucesso('Compromisso restaurado com sucesso.')->flash();
        } else {
            $this->mensagem->erro('Não foi possível restaurar o compromisso.')->flash();
        }

        Helpers::redirecionar('/admin/agenda/lixeira');
    }

    /**
     * Exclui definitivamente um compromisso da lixeira e registra a auditoria.
     *
     * @param int $id
     * @return void
     */
    public function excluirPermanente(int $id): void
    {
        $this->exigirPermissao('agendas_deletar', '/admin/agenda/lixeira');

        $usuario = $this->usuarioAgenda();
        $model   = new AgendaModel();
        $agenda  = $model->buscarPorIdVisivel($id, $usuario, true);

        if (!$agenda) {
            $this->mensagem->erro('Compromisso não encontrado na lixeira.')->flash();
            Helpers::redirecionar('/admin/agenda/lixeira');
            return;
        }

        $antes = $this->dadosParaAuditoria($agenda);

        if ($model->excluirPermanente($id, $usuario)) {
            Auditoria::excluir('agendas', $id, $antes + ['definitivo' => true]);
            $this->mensagem->sucesso('Compromisso excluído definitivamente.')->flash();
        } else {
            $this->mensagem->erro('Não foi possível excluir o compromisso.')->flash();
        }

        Helpers::redirecionar('/admin/agenda/lixeira');
    }

    /**
     * Indica se a requisição espera apenas o fragmento (conteúdo do offcanvas).
     *
     * @param Request $request
     * @return bool
     */
    private function requisicaoFragmento(Request $request): bool
    {
        return (string) $request->input('fragmento', '') === '1'
            || strtolower((string) $request->header('X-Requested-With', '')) === 'xmlhttprequest';
    }

    /**
     * Retorna o usuário administrativo logado ou redireciona para o login quando inválido.
     *
     * @return UsuarioModel
     */
    private function usuarioAgenda(): UsuarioModel
    {
        $usuario = $this->usuario;

        if ($usuario instanceof UsuarioModel) {
            return $usuario;
        }

        $this->mensagem->erro('Sessão inválida. Faça login novamente.')->flash();
        Helpers::redirecionar('/admin/login');
    }

    /**
     * Normaliza os parâmetros de busca usados pela listagem e pelo calendário.
     *
     * @param Request $request
     * @return array
     */
    private function filtros(Request $request): array
    {
        return [
            'busca'          => trim((string) $request->input('busca', '')),
            'status'         => trim((string) $request->input('status', '')),
            'classificacao'  => strtolower(trim((string) $request->input('classificacao', ''))),
            'usuario_id'     => (int) $request->input('usuario_id', 0),
            'periodo_inicio' => trim((string) $request->input('periodo_inicio', '')),
            'periodo_fim'    => trim((string) $request->input('periodo_fim', '')),
        ];
    }

    /**
     * Prepara os dados validados do formulário para persistência.
     *
     * Garante que o responsável esteja no escopo do usuário logado e normaliza
     * status, classificação e a flag de dia inteiro.
     *
     * @param array $dados
     * @param UsuarioModel $usuario
     * @return array
     */
    private function dadosDoFormulario(array $dados, UsuarioModel $usuario): array
    {
        $model     = new AgendaModel();
        $usuarioId = (int) ($dados['usuario_id'] ?? 0);

        if ($usuarioId <= 0 || !$model->usuarioPermitido($usuario, $usuarioId)) {
            $usuarioId = (int) $usuario->id;
        }

        $classificacao = strtolower(trim((string) ($dados['classificacao'] ?? 'primary')));
        $status        = strtolower(trim((string) ($dados['status'] ?? 'agendado')));

        $dados['usuario_id']    = $usuarioId;
        $dados['dia_inteiro']   = $this->booleano($dados['dia_inteiro'] ?? false) ? 1 : 0;
        $dados['classificacao'] = in_array($classificacao, AgendaModel::CLASSIFICACOES, true) ? $classificacao : 'primary';
        $dados['status']        = in_array($status, AgendaModel::statusValidos(), true) ? $status : 'agendado';

        return $dados;
    }

    /**
     * Monta um resumo do compromisso para gravação na auditoria.
     *
     * @param AgendaModel $agenda
     * @return array
     */
    private function dadosParaAuditoria(AgendaModel $agenda): array
    {
        return [
            'usuario_id'    => (int) ($agenda->usuario_id ?? 0),
            'titulo'        => $agenda->titulo ?? null,
            'data_inicio'   => $agenda->data_inicio?->format('Y-m-d H:i:s'),
            'data_fim'      => $agenda->data_fim?->format('Y-m-d H:i:s'),
            'status'        => $agenda->status ?? null,
            'classificacao' => $agenda->classificacao ?? null,
            'dia_inteiro'   => (bool) ($agenda->dia_inteiro ?? false),
        ];
    }

    /**
     * Converte valores comuns de checkbox/JSON para booleano.
     *
     * @param mixed $valor
     * @return bool
     */
    private function booleano(mixed $valor): bool
    {
        return in_array($valor, [true, 1, '1', 'true', 'on', 'sim'], true);
    }

    /**
     * Envia uma resposta JSON e encerra a requisição.
     *
     * @param mixed $dados
     * @param int $status
     * @return never
     */
    private function responderJson(mixed $dados, int $status = 200): never
    {
        $this->json($dados, $status, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
