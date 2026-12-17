<?php

namespace App\Models;

use App\Core\Auditoria;
use App\Core\Email;
use App\Core\Helpers;

class RecuperarSenhaModel
{
    /**
     * Horas de validade do token de recuperação de senha.
     */
    private const VALIDADE_TOKEN_HORAS = 1;

    /**
     * Gera o token de recuperação, salva no usuário (se existir) e envia
     * o e-mail com o link de redefinição.
     *
     * Independente do e-mail existir ou não, o retorno é sempre true e a
     * mensagem exibida é a mesma, evitando a descoberta de e-mails
     * cadastrados (proteção contra enumeração de usuários).
     *
     * @param array $dados
     * @return bool
     */
    public function solicitar(array $dados): bool
    {
        $usuario = (new UsuarioModel())->buscarPorEmail($dados['email']);

        // Apenas envia o e-mail quando o e-mail realmente existe
        if ($usuario) {
            $token = bin2hex(random_bytes(32));

            $usuario->token_recuperacao = $token;
            $usuario->token_recuperacao_expira_em = date('Y-m-d H:i:s', strtotime('+' . self::VALIDADE_TOKEN_HORAS . ' hour'));

            if (!$usuario->salvar()) {
                error_log('[RecuperarSenha] Falha ao salvar o token de recuperação: ' . $usuario->erro());
                return false;
            }

            $linkRedefinir = Helpers::url('/admin/redefinir-senha/' . $token);

            $email = (new Email())
                ->para($usuario->email, $usuario->nome)
                ->assunto('Redefinição de senha - ' . SITE_NOME)
                ->renderizar('email_templates/recuperar-senha.html', [
                    'nome' => $usuario->nome,
                    'link' => $linkRedefinir,
                ]);

            if (!$email->enviar()) {
                error_log('[Email] Falha no envio do e-mail de recuperação: ' . $email->erro());
            }

            Auditoria::registrar('password_reset_request', 'usuarios', (int) $usuario->id, null, ['email' => $usuario->email]);
        }

        return true;
    }

    /**
     * Busca um usuário válido para redefinição de senha pelo token,
     * verificando também se o token não expirou.
     *
     * @param string $token
     * @return UsuarioModel|null
     */
    public function buscarPorToken(string $token): ?UsuarioModel
    {
        $usuario = (new UsuarioModel())
            ->buscar('token_recuperacao = :token AND deletado_em IS NULL', "token={$token}")
            ->resultado();

        if (!$usuario || empty($usuario->token_recuperacao_expira_em)) {
            return null;
        }

        if (strtotime($usuario->token_recuperacao_expira_em) < time()) {
            return null;
        }

        return $usuario;
    }

    /**
     * Redefine a senha do usuário vinculado ao token e limpa o token de recuperação.
     *
     * @param string $token
     * @param string $senha
     * @return bool
     */
    public function redefinir(string $token, string $senha): bool
    {
        $usuario = $this->buscarPorToken($token);

        if (!$usuario) {
            return false;
        }

        $usuario->senha = Helpers::gerarSenha($senha);
        $usuario->token_recuperacao = null;
        $usuario->token_recuperacao_expira_em = null;

        if (!$usuario->salvar()) {
            error_log('[RecuperarSenha] Falha ao redefinir a senha: ' . $usuario->erro());
            return false;
        }

        Auditoria::registrar('password_reset', 'usuarios', (int) $usuario->id, null, ['email' => $usuario->email]);

        return true;
    }
}
