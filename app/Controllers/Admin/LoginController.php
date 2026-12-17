<?php

namespace App\Controllers\Admin;

use App\Controllers\UsuarioController;
use App\Core\Auditoria;
use App\Core\Controller;
use App\Core\Helpers;
use App\Core\Permissoes;
use App\Core\Sessao;
use App\Core\Throttle;
use App\Models\LoginModel;

class LoginController extends Controller
{
    public function __construct()
    {
        parent::__construct('templates/admin/views/');
    }


    public function login(): void
    {
        // Verifica se o usuário já está logado
        $usuario = UsuarioController::usuario();

        // Se o usuário já estiver logado, redireciona para o painel adequado
        if ($usuario) {
            Helpers::redirecionar(Permissoes::ehAdministrador() ? '/admin/dashboard' : '/painel');
        }

        // Recebe os dados do formulário
        $dados = filter_input_array(INPUT_POST, FILTER_DEFAULT);

        if (isset($dados)) {

            if (in_array('', $dados)) {
                $this->mensagem->aviso('Preencha todos os campos')->flash();
            } else {

                // Proteção contra força bruta
                if (!Throttle::permitido('login', 5, 300)) {
                    $minutos = ceil(900 / 60);
                    $this->mensagem->erro("Muitas tentativas de login. Aguarde {$minutos} minutos.")->flash();
                    Helpers::redirecionar('/admin/login');
                }

                $autenticado = (new LoginModel())->autenticar($dados);

                if ($autenticado) {
                    // Obriga a troca de senha quando a conta foi criada com senha padrão
                    if ((new Sessao())->checar('precisaTrocarSenha')) {
                        (new Sessao())->limpar('precisaTrocarSenha');

                        // $this->mensagem->aviso('Por segurança, altere sua senha agora.')->flash();
                        $this->mensagem->aviso("Por segurança, altere sua senha agora.")->mensagemJS('top')->flash();

                        Helpers::redirecionar(Permissoes::ehAdministrador() ? '/admin/perfil' : '/painel');
                    }

                    // Administradores vão para o painel admin; demais níveis para o painel público
                    Helpers::redirecionar(Permissoes::ehAdministrador() ? '/admin/dashboard' : '/painel');
                }

                Throttle::registrar('login');
            }
        }

        echo $this->template->renderizar('autenticacao/login.html', [
            'titulo' => 'Faça Login'
        ]);
    }


    public function logout(): void
    {
        $usuario = UsuarioController::usuario();
        if ($usuario) {
            Auditoria::logout((int) $usuario->id);
        }

        // Instancia da classe Sessao
        $sessao = new Sessao();
        // Limpa a sessão
        $sessao->limpar('usuarioId');
        // Apresenta uma mensagem de sucesso
        $this->mensagem->sucesso('Logout realizado com sucesso')->mensagemJS('bottom right')->flash();

        // Redireciona para o site
        Helpers::redirecionar('/');
    }
}
