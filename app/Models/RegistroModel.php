<?php

namespace App\Models;

use App\Core\Auditoria;
use App\Core\Email;
use App\Core\Helpers;
use App\Core\Mensagem;

class RegistroModel
{
    private Mensagem $mensagem;

    public function __construct()
    {
        $this->mensagem = new Mensagem();
    }

    /**
     * Cria o usuário inativo, gera o token e envia o e-mail de validação.
     *
     * @param array $dados
     * @return bool
     */
    public function registrar(array $dados): bool
    {
        $token = bin2hex(random_bytes(32));
        $usuarioModel = new UsuarioModel();

        if (!$usuarioModel->registrarValidacao($dados, $token)) {
            $this->mensagem->erro('Não foi possível concluir o cadastro. Tente novamente.')->flash();
            return false;
        }

        $novoId = (int) $usuarioModel->id;

        // Link de validação acessível pela tela de login
        $linkValidacao = Helpers::url('/admin/verificar-email/' . $token);

        $email = (new Email())
            ->para($dados['email'], $dados['nome'])
            ->assunto('Ative sua conta - ' . SITE_NOME)
            ->renderizar('email_templates/validacao.html', [
                'nome' => $dados['nome'],
                'link' => $linkValidacao,
            ]);

        if (!$email->enviar()) {
            error_log('[Email] Falha no envio do e-mail de validação: ' . $email->erro());
        }

        // Registra a criação na auditoria, sem interromper o fluxo em caso de falha
        try {
            (new AuditoriaModel())->registrar(
                $novoId,
                'create',
                'usuarios',
                $novoId,
                Auditoria::ip(),
                null,
                ['nome' => $dados['nome'], 'email' => $dados['email'], 'auto_cadastro' => true]
            );
        } catch (\Throwable $e) {
            error_log('[Auditoria] Falha ao registrar auto-cadastro: ' . $e->getMessage());
        }

        $this->mensagem->sucesso(
            'Conta criada com sucesso! Enviamos um e-mail de confirmação. '
            . 'Valide sua conta para poder acessar o painel.'
        )->flash();

        return true;
    }

    /**
     * Confirma o e-mail do usuário pelo token de validação.
     *
     * Ao ativar a conta, o usuário recebe automaticamente o nível de acesso
     * "Assinante" (slug: assinante).
     *
     * @param string $token
     * @return bool
     */
    public function confirmarEmail(string $token): bool
    {
        $usuarioModel = new UsuarioModel();
        $usuario = $usuarioModel->buscarPorTokenValidacao($token);

        if (!$usuario || !$usuarioModel->confirmarEmail($token)) {
            return false;
        }

        $nivelAssinante = (new NivelAcessoModel())->buscarPorSlug('assinante');
        if (!$nivelAssinante) {
            return true;
        }

        $usuarioNovo = new UsuarioModel();
        $usuarioNovo->id = (int) $usuario->id;

        return $usuarioNovo->sincronizarNiveis([(int) $nivelAssinante->id]);
    }
}