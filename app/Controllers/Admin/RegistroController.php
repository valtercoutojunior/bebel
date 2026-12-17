<?php

namespace App\Controllers\Admin;

use App\Controllers\UsuarioController;
use App\Core\Controller;
use App\Core\Helpers;
use App\Core\Permissoes;
use App\Core\Throttle;
use App\Models\RegistroModel;
use App\Requests\RegistroRequest;

class RegistroController extends Controller
{
    public function __construct()
    {
        parent::__construct('templates/admin/views/');
    }

    /**
     * Auto-cadastro de usuário pela tela de login.
     *
     * GET  -> exibe o formulário de cadastro.
     * POST -> valida, cria o usuário (inativo) e envia o e-mail de validação.
     */
    public function cadastrar(RegistroRequest $request): void
    {
        // Usuário já logado não precisa se cadastrar
        if (UsuarioController::usuario()) {
            Helpers::redirecionar(Permissoes::ehAdministrador() ? '/admin/dashboard' : '/painel');
        }

        // Processa o envio do formulário
        if ($request->request()->isPost()) {

            // Proteção contra força bruta no cadastro
            if (!Throttle::permitido('cadastro', 5, 3600)) {
                $minutos = ceil(3600 / 60);
                $this->mensagem->erro("Muitas tentativas de cadastro. Aguarde {$minutos} minutos.")->flash();
                Helpers::redirecionar('/admin/cadastrar');
            }

            if ((new RegistroModel())->registrar($request->validados())) {
                Throttle::limpar('cadastro');
                Helpers::redirecionar('/admin/login');
            }

            Throttle::registrar('cadastro', 3600);
        }

        echo $this->template->renderizar('autenticacao/cadastro.html', [
            'titulo' => 'Criar minha conta',
        ]);
    }

    /**
     * Valida o token de confirmação de e-mail enviado por link.
     *
     * @param string $token
     */
    public function verificarEmail(string $token): void
    {
        $confirmado = (new RegistroModel())->confirmarEmail($token);

        if ($confirmado) {
            $this->mensagem->sucesso('E-mail confirmado! Sua conta está ativa. Faça login para continuar.')->flash();
        } else {
            $this->mensagem->erro('Link de validação inválido ou já utilizado.')->flash();
        }

        Helpers::redirecionar('/admin/login');
    }
}