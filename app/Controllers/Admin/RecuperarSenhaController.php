<?php

namespace App\Controllers\Admin;

use App\Controllers\UsuarioController;
use App\Core\Controller;
use App\Core\Helpers;
use App\Core\Permissoes;
use App\Core\Throttle;
use App\Models\RecuperarSenhaModel;
use App\Requests\RecuperarSenhaRequest;

class RecuperarSenhaController extends Controller
{
    public function __construct()
    {
        parent::__construct('templates/admin/views/');
    }

    /**
     * Solicitação de recuperação de senha.
     *
     * GET  -> exibe o formulário de e-mail.
     * POST -> valida o e-mail e dispara o link de recuperação (mensagem genérica).
     */
    public function esqueci(RecuperarSenhaRequest $request): void
    {
        // Usuário já logado não precisa recuperar a senha
        if (UsuarioController::usuario()) {
            Helpers::redirecionar(Permissoes::ehAdministrador() ? '/admin/dashboard' : '/painel');
        }

        if ($request->request()->isPost()) {

            // Proteção contra força bruta (inundação de e-mails)
            if (!Throttle::permitido('recuperar_senha', 5, 900)) {
                $minutos = ceil(900 / 60);
                $this->mensagem->erro("Muitas solicitações. Aguarde {$minutos} minutos.")->flash();
                Helpers::redirecionar('/admin/esqueci-senha');
            }

            (new RecuperarSenhaModel())->solicitar($request->validados());

            // Mesmo e-mail inexistente gera uma tentativa registrada (evita abuso)
            Throttle::registrar('recuperar_senha');

            // Mensagem genérica: não revela se o e-mail está cadastrado ou não
            $this->mensagem->informacao(
                'Se o e-mail informado estiver cadastrado, você receberá um link para redefinir sua senha.'
            )->flash();

            Helpers::redirecionar('/admin/esqueci-senha');
        }

        echo $this->template->renderizar('autenticacao/esqueci-senha.html', [
            'titulo' => 'Recuperar senha',
        ]);
    }

    /**
     * Redefinição de senha através do link recebido por e-mail.
     *
     * GET  -> valida o token e exibe o formulário de nova senha.
     * POST -> valida a nova senha e a aplica.
     *
     * @param string $token
     */
    public function redefinir(string $token, RecuperarSenhaRequest $request): void
    {
        $model = new RecuperarSenhaModel();

        if (!$model->buscarPorToken($token)) {
            $this->mensagem->erro('Link de recuperação inválido ou expirado. Solicite um novo link.')->flash();
            Helpers::redirecionar('/admin/esqueci-senha');
        }

        if ($request->request()->isPost()) {

            // Proteção contra força bruta na redefinição de senha
            if (!Throttle::permitido('redefinir_senha', 5, 900)) {
                $minutos = ceil(900 / 60);
                $this->mensagem->erro("Muitas tentativas. Aguarde {$minutos} minutos.")->flash();
                Helpers::redirecionar('/admin/esqueci-senha');
            }

            $dados = $request->validados();

            if ($model->redefinir($token, $dados['senha'])) {
                $this->mensagem->sucesso('Senha redefinida com sucesso! Faça login para continuar.')->flash();
                Helpers::redirecionar('/admin/login');
            }

            $this->mensagem->erro('Link de recuperação inválido ou expirado. Solicite um novo link.')->flash();
            Helpers::redirecionar('/admin/esqueci-senha');
        }

        echo $this->template->renderizar('autenticacao/redefinir-senha.html', [
            'titulo' => 'Redefinir senha',
            'token'  => $token,
        ]);
    }
}