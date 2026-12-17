<?php

namespace App\Controllers;

use App\Core\Auditoria;
use App\Core\Controller;
use App\Core\Helpers;
use App\Core\Request;
use App\Models\AgendaModel;
use App\Models\UsuarioModel;
use App\Requests\AgendaRequest;

/**
 * Controller da agenda no painel do usuário.
 */
class AgendaController extends Controller
{
    public function __construct()
    {
        parent::__construct('templates/site/views/');
    }

    /* =====================================================================
     |  LISTAGEM / CALENDÁRIO
     | ================================================================== */

    public function index(Request $request): void
    {
        $usuario = $this->usuarioAgenda();
        $model   = new AgendaModel();
        $filtros = $this->filtros($request);

        echo $this->template->renderizar('painel/agenda/index.html', [
            'titulo'               => 'Minha agenda',
            'subtitulo'            => 'Gerencie os seus compromissos',
            'usuario'              => $usuario,
            'agendas'              => $model->buscarTodos($filtros, $usuario),
            'filtros'              => $filtros,
            'statusOpcoes'         => AgendaModel::rotulosStatus(),
            'contagemStatus'       => $model->contarPorStatus($usuario),
            'classificacoesOpcoes' => AgendaModel::rotulosClassificacao(),
            'classificacoesHex'    => AgendaModel::CLASSIFICACAO_HEX,
            'usuariosOpcoes'       => $model->usuariosVisiveis($usuario),
            'podeEditar'           => true,
        ]);
    }

    public function eventos(Request $request): void
    {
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
            '/painel/agenda/detalhes/'
        ));
    }

    /* =====================================================================
     |  CADASTRO / EDIÇÃO
     | ================================================================== */

    public function cadastrar(Request $request): void
    {
        $usuario = $this->usuarioAgenda();

        $dados = [
            'titulo'               => 'Novo compromisso',
            'subtitulo'            => 'Cadastre um compromisso na sua agenda',
            'usuario'              => $usuario,
            'agenda'               => null,
            'statusOpcoes'         => AgendaModel::rotulosStatus(),
            'classificacoesOpcoes' => AgendaModel::rotulosClassificacao(),
            'usuariosOpcoes'       => (new AgendaModel())->usuariosVisiveis($usuario),
            'acoesFormulario'      => Helpers::url('/painel/agenda/armazenar'),
        ];

        if ($this->requisicaoFragmento($request)) {
            echo $this->template->renderizar('painel/agenda/_formulario_conteudo.html', $dados);
            return;
        }

        echo $this->template->renderizar('painel/agenda/formulario.html', $dados);
    }

    public function armazenar(AgendaRequest $request): void
    {
        $usuario = $this->usuarioAgenda();
        $agenda  = new AgendaModel();
        $dados   = $this->dadosDoFormulario($request->validados(), $usuario);

        $agenda->fill($dados);

        if (!$agenda->salvar()) {
            $this->mensagem->erro('Não foi possível cadastrar o compromisso.')->mensagemJS()->flash();
            Helpers::redirecionar('/painel/agenda/cadastrar');
            return;
        }

        Auditoria::criar('agendas', (int) $agenda->id, $this->dadosParaAuditoria($agenda));
        $this->mensagem->sucesso('Compromisso cadastrado com sucesso.')->mensagemJS()->flash();
        Helpers::redirecionar('/painel/agenda');
    }

    public function editar(Request $request, int $id): void
    {
        $usuario = $this->usuarioAgenda();
        $agenda  = (new AgendaModel())->buscarPorIdVisivel((int) $id, $usuario);

        if (!$agenda) {
            $this->mensagem->erro('Compromisso não encontrado. Você só pode editar os seus próprios compromissos.')->mensagemJS()->flash();
            Helpers::redirecionar('/painel/agenda');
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
            'acoesFormulario'      => Helpers::url('/painel/agenda/atualizar/' . $id),
        ];

        if ($this->requisicaoFragmento($request)) {
            echo $this->template->renderizar('painel/agenda/_formulario_conteudo.html', $dados);
            return;
        }

        echo $this->template->renderizar('painel/agenda/formulario.html', $dados);
    }

    public function atualizar(AgendaRequest $request, int $id): void
    {
        $usuario = $this->usuarioAgenda();
        $model   = new AgendaModel();
        $agenda  = $model->buscarPorIdVisivel((int) $id, $usuario);

        if (!$agenda) {
            $this->mensagem->erro('Compromisso não encontrado. Você só pode editar os seus próprios compromissos.')->mensagemJS()->flash();
            Helpers::redirecionar('/painel/agenda');
            return;
        }

        $antes = $this->dadosParaAuditoria($agenda);
        $agenda->fill($this->dadosDoFormulario($request->validados(), $usuario));

        if (!$agenda->salvar()) {
            $this->mensagem->erro('Não foi possível atualizar o compromisso.')->mensagemJS()->flash();
            Helpers::redirecionar('/painel/agenda/editar/' . $id);
            return;
        }

        Auditoria::atualizar('agendas', (int) $id, $antes, $this->dadosParaAuditoria($agenda));
        $this->mensagem->sucesso('Compromisso atualizado com sucesso.')->mensagemJS()->flash();
        Helpers::redirecionar('/painel/agenda');
    }

    public function atualizarDatas(Request $request, int $id): void
    {
        $usuario = $this->usuarioAgenda();
        $model   = new AgendaModel();
        $agenda  = $model->buscarPorIdVisivel((int) $id, $usuario);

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

        if (!$model->atualizarPeriodo((int) $id, $inicioBanco, $fimBanco, $diaInteiro, $usuario)) {
            $this->responderJson(['sucesso' => false, 'mensagem' => 'Não foi possível atualizar o período.'], 500);
        }

        $atualizada = $model->buscarPorIdVisivel((int) $id, $usuario);

        Auditoria::atualizar(
            'agendas',
            (int) $id,
            $antes,
            $atualizada ? $this->dadosParaAuditoria($atualizada) : null
        );

        $this->responderJson(['sucesso' => true, 'mensagem' => 'Período atualizado com sucesso.']);
    }

    /* =====================================================================
     |  DETALHES
     | ================================================================== */

    public function detalhes(Request $request, int $id): void
    {
        $usuario = $this->usuarioAgenda();
        $agenda  = (new AgendaModel())->buscarPorIdVisivel((int) $id, $usuario);

        if (!$agenda) {
            $this->mensagem->erro('Compromisso não encontrado.')->mensagemJS()->flash();
            Helpers::redirecionar('/painel/agenda');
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
            echo $this->template->renderizar('painel/agenda/_detalhes_conteudo.html', $dados);
            return;
        }

        echo $this->template->renderizar('painel/agenda/detalhes.html', $dados);
    }

    /* =====================================================================
     |  LIXEIRA
     | ================================================================== */

    public function deletar(int $id): void
    {
        $usuario = $this->usuarioAgenda();
        $model   = new AgendaModel();
        $agenda  = $model->buscarPorIdVisivel((int) $id, $usuario);

        if (!$agenda) {
            $this->mensagem->erro('Compromisso não encontrado.')->mensagemJS()->flash();
            Helpers::redirecionar('/painel/agenda');
            return;
        }

        $antes = $this->dadosParaAuditoria($agenda);

        if ($model->moverParaLixeira((int) $id, $usuario)) {
            Auditoria::excluir('agendas', (int) $id, $antes);
            $this->mensagem->sucesso('Compromisso movido para a lixeira.')->mensagemJS()->flash();
        } else {
            $this->mensagem->erro('Não foi possível excluir o compromisso.')->mensagemJS()->flash();
        }

        Helpers::redirecionar('/painel/agenda');
    }

    public function lixeira(): void
    {
        $usuario = $this->usuarioAgenda();

        echo $this->template->renderizar('painel/agenda/lixeira.html', [
            'titulo'               => 'Lixeira da agenda',
            'subtitulo'            => 'Compromissos excluídos que podem ser restaurados',
            'usuario'              => $usuario,
            'agendas'              => (new AgendaModel())->buscarDeletadas($usuario),
            'classificacoesOpcoes' => AgendaModel::rotulosClassificacao(),
        ]);
    }

    public function restaurar(int $id): void
    {
        $usuario = $this->usuarioAgenda();
        $model   = new AgendaModel();
        $agenda  = $model->buscarPorIdVisivel((int) $id, $usuario, true);

        if (!$agenda) {
            $this->mensagem->erro('Compromisso não encontrado na lixeira.')->mensagemJS()->flash();
            Helpers::redirecionar('/painel/agenda/lixeira');
            return;
        }

        if ($model->restaurar((int) $id, $usuario)) {
            Auditoria::atualizar('agendas', (int) $id, ['deletado_em' => true], ['restaurado' => true]);
            $this->mensagem->sucesso('Compromisso restaurado com sucesso.')->mensagemJS()->flash();
        } else {
            $this->mensagem->erro('Não foi possível restaurar o compromisso.')->mensagemJS()->flash();
        }

        Helpers::redirecionar('/painel/agenda/lixeira');
    }

    public function excluirPermanente(int $id): void
    {
        $usuario = $this->usuarioAgenda();
        $model   = new AgendaModel();
        $agenda  = $model->buscarPorIdVisivel((int) $id, $usuario, true);

        if (!$agenda) {
            $this->mensagem->erro('Compromisso não encontrado na lixeira.')->mensagemJS()->flash();
            Helpers::redirecionar('/painel/agenda/lixeira');
            return;
        }

        $antes = $this->dadosParaAuditoria($agenda);

        if ($model->excluirPermanente((int) $id, $usuario)) {
            Auditoria::excluir('agendas', (int) $id, $antes + ['definitivo' => true]);
            $this->mensagem->sucesso('Compromisso excluído definitivamente.')->mensagemJS()->flash();
        } else {
            $this->mensagem->erro('Não foi possível excluir o compromisso.')->mensagemJS()->flash();
        }

        Helpers::redirecionar('/painel/agenda/lixeira');
    }

    /* =====================================================================
     |  APOIO
     | ================================================================== */

    private function requisicaoFragmento(Request $request): bool
    {
        return (string) $request->input('fragmento', '') === '1'
            || strtolower((string) $request->header('X-Requested-With', '')) === 'xmlhttprequest';
    }

    private function usuarioAgenda(): UsuarioModel
    {
        $usuario = UsuarioController::usuario();

        if (!$usuario) {
            $this->mensagem->aviso('Faça login para acessar a sua agenda.')->mensagemJS()->flash();
            Helpers::redirecionar('/admin/login');
        }

        if (!$usuario instanceof UsuarioModel) {
            Helpers::redirecionar('/admin/login');
        }

        return $usuario;
    }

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
        $dados['classificacao'] = in_array($classificacao, AgendaModel::CLASSIFICACOES, true)
            ? $classificacao
            : 'primary';
        $dados['status']        = in_array($status, AgendaModel::statusValidos(), true)
            ? $status
            : 'agendado';

        return $dados;
    }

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

    private function booleano(mixed $valor): bool
    {
        return in_array($valor, [true, 1, '1', 'true', 'on', 'sim'], true);
    }

    private function responderJson(mixed $dados, int $status = 200): never
    {
        $this->json($dados, $status, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
