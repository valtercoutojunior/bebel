<?php

namespace App\Controllers\Admin;

use App\Core\Auditoria;
use App\Core\Helpers;
use App\Models\ConfiguracaoModel;
use App\Requests\ConfiguracaoRequest;

/**
 * CRUD das configurações do site.
 *
 * As configurações são agrupadas (geral, rodapé, contato, sistema, seo) e
 * controlam os textos exibidos no site. O grupo `rodape` é o que alimenta
 * todo o rodapé (título, descrição, contato, copyright e links).
 */
class ConfiguracaoController extends AdminController
{
    /**
     * Lista os grupos de configurações e um resumo das suas chaves.
     *
     * @return void
     */
    public function index(): void
    {
        $this->exigirPermissao('configuracoes_index', '/admin/dashboard');

        $configModel    = new ConfiguracaoModel();
        $gruposExistentes = [];
        $resumo         = [];

        foreach ($configModel->buscarGrupos() as $grupo) {
            $nome = (string) $grupo->grupo;
            $gruposExistentes[] = $nome;
            $resumo[$nome] = [
                'total'     => (int) $grupo->total,
                'descricao' => (string) ($configModel->buscarPorChave(self::primeiraChave($nome))?->descricao ?? ''),
            ];
        }

        echo $this->template->renderizar('configuracoes/index.html', [
            'titulo'    => 'Configurações',
            'subtitulo' => 'Gerencie os textos e dados exibidos no site',
            'grupos'    => ConfiguracaoModel::GRUPOS,
            'resumo'    => $resumo,
            'existentes' => $gruposExistentes,
        ]);
    }

    /**
     * Exibe o formulário de edição de um grupo de configurações.
     *
     * @param string $grupo
     * @return void
     */
    public function grupo(string $grupo): void
    {
        $this->exigirPermissao('configuracoes_editar', '/admin/configuracoes');

        $configModel = new ConfiguracaoModel();
        $rotulo      = ConfiguracaoModel::GRUPOS[$grupo]['rotulo'] ?? ucfirst($grupo);

        echo $this->template->renderizar('configuracoes/formulario.html', [
            'titulo'        => 'Configurações de ' . $rotulo,
            'subtitulo'     => ConfiguracaoModel::GRUPOS[$grupo]['descricao'] ?? '',
            'grupo'         => $grupo,
            'rotuloGrupo'   => $rotulo,
            'configuracoes' => $configModel->buscarPorGrupo($grupo),
        ]);
    }

    /**
     * Salva de uma vez todas as configurações de um grupo.
     *
     * Os campos são gravados apenas se pertencerem ao grupo atual, evitando
     * que um valor seja movido de grupo por manipulação do formulário.
     *
     * @param string $grupo
     * @return void
     */
    public function atualizarGrupo(string $grupo): void
    {
        $this->exigirPermissao('configuracoes_editar', '/admin/configuracoes');

        if (!array_key_exists($grupo, ConfiguracaoModel::GRUPOS)) {
            $this->mensagem->erro('Grupo de configurações inválido.')->flash();
            Helpers::redirecionar('/admin/configuracoes');
            return;
        }

        $configModel  = new ConfiguracaoModel();
        $enviados     = $_POST['config'] ?? [];
        $permitidas   = [];

        foreach ($configModel->buscarPorGrupo($grupo) as $configuracao) {
            $permitidas[(string) $configuracao->chave] = $configuracao;
        }

        if (!is_array($enviados)) {
            $this->mensagem->erro('Nenhuma configuração foi enviada.')->flash();
            Helpers::redirecionar('/admin/configuracoes/' . $grupo);
            return;
        }

        $alteradas = 0;

        foreach ($enviados as $chave => $valor) {
            if (!isset($permitidas[$chave])) {
                continue;
            }

            $valor = is_array($valor) ? '' : trim((string) $valor);
            $antes = (string) $permitidas[$chave]->valor;

            if ($antes === $valor) {
                continue;
            }

            if ($configModel->salvarValor($chave, $valor)) {
                $alteradas++;
            }
        }

        ConfiguracaoModel::limparCache();

        Auditoria::registrar(
            'update',
            'configuracoes',
            0,
            ['grupo' => $grupo],
            ['grupo' => $grupo, 'alteradas' => $alteradas]
        );

        $this->mensagem->sucesso(
            $alteradas > 0
                ? "Configurações salvas com sucesso ({$alteradas} alteração/alterações)."
                : 'Nenhuma alteração foi realizada.'
        )->flash();

        Helpers::redirecionar('/admin/configuracoes/' . $grupo);
    }

    /**
     * Exibe o formulário de cadastro de uma configuração.
     *
     * @return void
     */
    public function cadastrar(): void
    {
        $this->exigirPermissao('configuracoes_cadastrar', '/admin/configuracoes');

        echo $this->template->renderizar('configuracoes/cadastro.html', [
            'titulo'    => 'Nova Configuração',
            'subtitulo' => 'Cadastre uma nova chave de configuração',
            'grupos'    => ConfiguracaoModel::GRUPOS,
            'tipos'     => $this->tipos(),
        ]);
    }

    /**
     * Processa o cadastro de uma configuração.
     *
     * @return void
     */
    public function armazenar(ConfiguracaoRequest $request): void
    {
        $this->exigirPermissao('configuracoes_cadastrar', '/admin/configuracoes');

        $dados         = $request->validados();
        $configuracao  = (new ConfiguracaoModel())->fill([
            'grupo'      => $dados['grupo'],
            'chave'      => $dados['chave'],
            'valor'      => $dados['valor'] ?? null,
            'tipo'       => $dados['tipo'],
            'descricao'  => $dados['descricao'] ?? null,
            'autoload'   => !empty($dados['autoload']) ? 1 : 0,
        ]);

        if ($configuracao->salvar()) {
            ConfiguracaoModel::limparCache();
            Auditoria::criar('configuracoes', (int) $configuracao->id, [
                'chave' => $configuracao->chave,
                'grupo' => $configuracao->grupo,
            ]);
            $this->mensagem->sucesso('Configuração criada com sucesso.')->flash();
            Helpers::redirecionar('/admin/configuracoes/' . $configuracao->grupo);
            return;
        }

        $this->mensagem->erro('Erro ao criar configuração.')->flash();
        Helpers::redirecionar('/admin/configuracoes/cadastrar');
    }

    /**
     * Exclui definitivamente uma configuração.
     *
     * @param int $id
     * @return void
     */
    public function deletar(int $id): void
    {
        $this->exigirPermissao('configuracoes_deletar', '/admin/configuracoes');

        $configModel   = new ConfiguracaoModel();
        $configuracao  = $configModel->newQuery()->where('id', $id)->first();

        if (!$configuracao) {
            $this->mensagem->erro('Configuração não encontrada.')->flash();
            Helpers::redirecionar('/admin/configuracoes');
            return;
        }

        if ($configuracao->deletar()) {
            ConfiguracaoModel::limparCache();
            Auditoria::excluir('configuracoes', $id, ['chave' => $configuracao->chave]);
            $this->mensagem->sucesso('Configuração excluída com sucesso.')->flash();
        } else {
            $this->mensagem->erro('Erro ao excluir configuração.')->flash();
        }

        Helpers::redirecionar('/admin/configuracoes/' . $configuracao->grupo);
    }

    /**
     * Lista os tipos de campo disponíveis para uma configuração.
     *
     * @return array<string, string>
     */
    private function tipos(): array
    {
        return [
            'text'     => 'Texto curto',
            'textarea' => 'Texto longo',
            'number'   => 'Número',
            'boolean'  => 'Sim / Não',
            'email'    => 'E-mail',
            'url'      => 'URL',
            'color'    => 'Cor',
            'email_contato' => 'Botão de e-mail (mailto)',
        ];
    }

    /**
     * Retorna a primeira chave de um grupo (usada só para descrever o grupo).
     */
    private static function primeiraChave(string $grupo): string
    {
        $config = (new ConfiguracaoModel())->buscarPorGrupo($grupo);

        return $config ? (string) $config[0]->chave : '';
    }
}
