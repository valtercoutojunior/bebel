<?php

namespace App\Controllers\Admin;


use App\Core\Auditoria;
use App\Core\Helpers;
use App\Core\Permissoes;
use App\Core\Request;
use App\Core\Sessao;
use App\Models\AuditoriaModel;
use App\Models\UsuarioModel;
use App\Requests\PerfilRequest;
use App\Requests\SenhaRequest;
use App\Bibliotecas\Upload;

class PerfilController extends AdminController
{
    /**
     * Diretório relativo onde os avatares ficam salvos.
     */
    private const DIRETORIO_AVATARES = '/uploads/avatares';

    /**
     * Exibe a tela de perfil do usuário logado.
     *
     * @return void
     */
    public function index(): void
    {
        $usuario = (new UsuarioModel())->buscarPorId($this->usuario->id);

        $podeVerAuditoria = Permissoes::temPermissao('auditoria_detalhes');
        $timeline         = [];
        $totalAcoes       = 0;

        if ($podeVerAuditoria) {
            $model = new AuditoriaModel();
            $timeline   = $model->timelinePorUsuario($usuario->id);
            $totalAcoes = array_sum(array_map('count', $timeline));

            foreach ($timeline as $dia => $acoes) {
                foreach ($acoes as $acao) {
                    $acao->descricao = $model->descrever($acao);
                }
                $timeline[$dia] = $acoes;
            }
        }

        echo $this->template->renderizar('perfil/index.html', [
            'titulo'            => 'Meu Perfil',
            'subtitulo'         => 'Gerencie seus dados, avatar e senha de acesso',
            'usuario'           => $usuario,
            'podeVerAuditoria'  => $podeVerAuditoria,
            'timeline'          => $timeline,
            'totalAcoes'        => $totalAcoes,
            'precisaTrocarSenha' => (new Sessao())->checar('precisaTrocarSenha'),
        ]);
    }

    /**
     * Processa a atualização dos dados pessoais.
     *
     * @return void
     */
    public function atualizar(PerfilRequest $request): void
    {
        $dados = $request->validados();
        $model = new UsuarioModel();


        $usuario            = $model->buscarPorId($this->usuario->id);
        $usuario->nome      = $dados['nome'];
        $usuario->email     = $dados['email'];
        $usuario->cpf       = $this->valorOuNull($dados['cpf'] ?? null);
        $usuario->telefone  = $dados['telefone'] ?? '';
        $usuario->biografia = $dados['biografia'] ?? '';
        $usuario->cep         = $this->valorOuNull($dados['cep'] ?? null);
        $usuario->endereco    = $this->valorOuNull($dados['endereco'] ?? null);
        $usuario->numero      = $this->valorOuNull($dados['numero'] ?? null);
        $usuario->bairro      = $this->valorOuNull($dados['bairro'] ?? null);
        $usuario->cidade      = $this->valorOuNull($dados['cidade'] ?? null);
        $usuario->uf          = $this->valorOuNull($dados['uf'] ?? null);
        $usuario->complemento = $this->valorOuNull($dados['complemento'] ?? null);
        $usuario->observacao  = $this->valorOuNull($dados['observacao'] ?? null);
       
        if ($usuario->salvar()) {
            Auditoria::atualizar('usuarios', (int) $usuario->id, null, [
                'nome'  => $usuario->nome,
                'email' => $usuario->email,
                'cpf'   => $usuario->cpf,
            ]);
            $this->mensagem->sucesso('Dados atualizados com sucesso.')->flash();
        } else {
            $this->mensagem->erro('Erro ao atualizar seus dados.')->flash();
        }

        Helpers::redirecionar('/admin/perfil');
    }

    /**
     * Processa o upload/atualização do avatar do usuário.
     *
     * @return void
     */
    public function avatar(Request $request): void
    {
        if (!$request->hasFile('avatar')) {
            $this->mensagem->erro('Selecione uma imagem para o avatar.')->flash();
            Helpers::redirecionar('/admin/perfil');
            return;
        }

        $model   = new UsuarioModel();
        $usuario = $model->buscarPorId($this->usuario->id);

        $novoCaminho = $this->processarUploadAvatar($request->file('avatar'));

        if (!$novoCaminho) {
            Helpers::redirecionar('/admin/perfil');
            return;
        }

        $this->removerAvatarFisico($usuario->avatar);

        if ($model->atualizarAvatar($usuario->id, $novoCaminho)) {
            Auditoria::atualizar('usuarios', (int) $usuario->id, null, ['avatar' => $novoCaminho]);
            $this->mensagem->sucesso('Avatar atualizado com sucesso.')->flash();
        } else {
            $this->mensagem->erro('Erro ao atualizar o avatar.')->flash();
        }

        Helpers::redirecionar('/admin/perfil');
    }

    /**
     * Remove o avatar atual, voltando ao avatar padrão.
     *
     * @return void
     */
    public function removerAvatar(): void
    {
        $model   = new UsuarioModel();
        $usuario = $model->buscarPorId($this->usuario->id);

        $this->removerAvatarFisico($usuario->avatar);

        if ($model->atualizarAvatar($usuario->id, null)) {
            Auditoria::atualizar('usuarios', (int) $usuario->id, null, ['avatar' => null]);
            $this->mensagem->sucesso('Avatar removido.')->flash();
        } else {
            $this->mensagem->erro('Erro ao remover o avatar.')->flash();
        }

        Helpers::redirecionar('/admin/perfil');
    }

    /**
     * Processa a troca de senha do usuário logado.
     *
     * @return void
     */
    public function senha(SenhaRequest $request): void
    {
        $dados   = $request->validados();
        $model   = new UsuarioModel();
        $usuario = $model->buscarPorId($this->usuario->id);

        if (!Helpers::verificarSenha($dados['senha_atual'], $usuario->senha)) {
            $this->mensagem->erro('A senha atual informada está incorreta.')->flash();
            Helpers::redirecionar('/admin/perfil');
            return;
        }

        if ($model->atualizarSenha($usuario->id, $dados['senha_nova'])) {
            // Libera a obrigatoriedade de troca (caso a conta tenha sido criada pelo seeder)
            (new Sessao())->limpar('precisaTrocarSenha');
            Auditoria::atualizar('usuarios', (int) $usuario->id, null, ['senha_alterada' => true]);
            $this->mensagem->sucesso('Senha alterada com sucesso.')->flash();
        } else {
            $this->mensagem->erro('Erro ao alterar a senha.')->flash();
        }

        Helpers::redirecionar('/admin/perfil');
    }

    /**
     * Processa o upload da imagem de avatar usando a classe Upload.
     * Converte para WebP e recorta em formato quadrado, ideal para avatares.
     *
     * @param array|null $file
     * @return string|null
     */
    private function processarUploadAvatar(?array $file): ?string
    {
        if (empty($file)) {
            $this->mensagem->erro('Nenhuma imagem foi enviada.')->flash();
            return null;
        }

        $upload = new Upload();

        $upload
            ->arquivo($file)
            ->diretorio(dirname(__DIR__, 3) . '/uploads')
            ->subDiretorio('avatares')
            ->tamanhoMaximo(3)      // 3MB
            ->formato('webp')
            ->qualidade(85)
            ->cortar(320, 320)      // recorte quadrado, ideal para avatar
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
}
