<?php

namespace App\Core;

use App\Suporte\Template;
use PHPMailer\PHPMailer\Exception;
use PHPMailer\PHPMailer\PHPMailer;

/**
 * Envio de e-mails utilizando a biblioteca PHPMailer.
 *
 * Suporta:
 *  - Um ou vários destinatários;
 *  - Anexos;
 *  - Transporte por mail() nativo ou SMTP;
 *  - Renderização de templates Twig (templates/site/views/email_templates).
 */
class Email
{
    private PHPMailer $mail;
    private Template $template;
    private ?string $erro = null;

    public function __construct()
    {
        $this->mail = new PHPMailer(true);
        $this->mail->CharSet = 'UTF-8';
        $this->mail->isHTML(true);

        $this->template = new Template('templates/site/views/');

        $this->configurarTransporte();
        $this->mail->setFrom(EMAIL_REMETENTE, EMAIL_REMETENTE_NOME);
    }

    /**
     * Configura o transporte (mail() nativo ou SMTP) conforme o configuracoes.php.
     */
    private function configurarTransporte(): void
    {
        if (MAIL_TRANSPORT === 'smtp') {
            $this->mail->isSMTP();
            $this->mail->Host       = MAIL_HOST;
            $this->mail->SMTPAuth   = MAIL_AUTH;
            $this->mail->Username   = MAIL_USERNAME;
            $this->mail->Password   = MAIL_PASSWORD;
            $this->mail->Port       = MAIL_PORT;
            $this->mail->SMTPSecure = in_array(MAIL_ENCRYPTION, ['tls', 'ssl'], true) ? MAIL_ENCRYPTION : false;
            $this->mail->SMTPDebug  = MAIL_DEBUG;
        } else {
            $this->mail->isMail();
        }
    }

    /**
     * Define o remetente (opcional — por padrão usa EMAIL_REMETENTE).
     */
    public function remetente(string $email, ?string $nome = null): self
    {
        $this->mail->setFrom($email, $nome ?? '');
        return $this;
    }

    /**
     * Adiciona um destinatário.
     */
    public function para(string $email, ?string $nome = null): self
    {
        $this->mail->addAddress($email, $nome ?? '');
        return $this;
    }

    /**
     * Adiciona vários destinatários de uma vez.
     *
     * Aceita:
     *  - ['email@exemplo.com', 'outro@exemplo.com']
     *  - ['email@exemplo.com' => 'Nome', 'outro@exemplo.com' => 'Outro Nome']
     */
    public function paraVarios(array $destinatarios): self
    {
        foreach ($destinatarios as $chave => $valor) {
            if (is_int($chave)) {
                $this->para((string) $valor);
            } else {
                $this->para((string) $chave, (string) $valor);
            }
        }
        return $this;
    }

    /**
     * Define uma resposta (Reply-To).
     */
    public function responderPara(string $email, ?string $nome = null): self
    {
        $this->mail->addReplyTo($email, $nome ?? '');
        return $this;
    }

    /**
     * Adiciona uma cópia oculta (Bcc).
     */
    public function copiaOculta(string $email, ?string $nome = null): self
    {
        $this->mail->addBCC($email, $nome ?? '');
        return $this;
    }

    /**
     * Anexa um arquivo ao e-mail.
     *
     * @param string $caminho Caminho absoluto do arquivo.
     * @param string|null $nome Nome exibido no anexo (padrão: nome do arquivo).
     */
    public function anexar(string $caminho, ?string $nome = null): self
    {
        if (is_file($caminho)) {
            $this->mail->addAttachment($caminho, $nome);
        }
        return $this;
    }

    /**
     * Anexa vários arquivos de uma vez.
     *
     * Aceita:
     *  - ['/caminho/arquivo1.pdf', '/caminho/arquivo2.pdf']
     *  - ['/caminho/arquivo1.pdf' => 'novo-nome.pdf']
     */
    public function anexarVarios(array $anexos): self
    {
        foreach ($anexos as $chave => $valor) {
            if (is_int($chave)) {
                $this->anexar((string) $valor);
            } else {
                $this->anexar((string) $chave, (string) $valor);
            }
        }
        return $this;
    }

    /**
     * Define o assunto do e-mail.
     */
    public function assunto(string $assunto): self
    {
        $this->mail->Subject = $assunto;
        return $this;
    }

    /**
     * Define o corpo HTML do e-mail.
     */
    public function corpoHtml(string $corpo): self
    {
        $this->mail->Body = $corpo;
        return $this;
    }

    /**
     * Define o texto alternativo (para clientes sem suporte a HTML).
     */
    public function corpoTexto(string $texto): self
    {
        $this->mail->AltBody = $texto;
        return $this;
    }

    /**
     * Renderiza um template Twig da pasta email_templates e o usa como corpo HTML.
     *
     * @param string $view Ex.: 'email_templates/validacao.html'
     */
    public function renderizar(string $view, array $dados = []): self
    {
        $this->mail->Body = $this->template->renderizar($view, $dados);
        return $this;
    }

    /**
     * Envia o e-mail.
     */
    public function enviar(): bool
    {
        try {
            $this->mail->send();
            return true;
        } catch (Exception $e) {
            $this->erro = $e->getMessage();
            return false;
        }
    }

    /**
     * Último erro ocorrido no envio.
     */
    public function erro(): ?string
    {
        return $this->erro;
    }
}
