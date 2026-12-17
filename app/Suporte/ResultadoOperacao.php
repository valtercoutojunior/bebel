<?php

namespace App\Suporte;

/**
 * Resultado padrão das operações do fluxo editorial.
 *
 * Todas as ações do fluxo devolvem a mesma estrutura, o que permite que os
 * controllers tratem sucesso e erro da mesma forma:
 *
 *   $resultado = $fluxo->aprovar($id, $ator);
 *   if ($resultado->falhou()) {
 *       Helpers::mensagemErro($resultado->mensagem());
 *       Helpers::redirecionar(...);
 *   }
 */
class ResultadoOperacao
{
    private function __construct(
        private bool $sucesso,
        private string $mensagem,
        private ?int $postId = null,
        private ?string $status = null,
        private array $detalhes = []
    ) {
    }

    /**
     * @param array<string, mixed> $detalhes
     */
    public static function sucesso(string $mensagem, ?int $postId = null, ?string $status = null, array $detalhes = []): self
    {
        return new self(true, $mensagem, $postId, $status, $detalhes);
    }

    /**
     * @param array<string, mixed> $detalhes
     */
    public static function falha(string $mensagem, ?int $postId = null, ?string $status = null, array $detalhes = []): self
    {
        return new self(false, $mensagem, $postId, $status, $detalhes);
    }

    public function ok(): bool
    {
        return $this->sucesso;
    }

    public function falhou(): bool
    {
        return !$this->sucesso;
    }

    public function mensagem(): string
    {
        return $this->mensagem;
    }

    public function postId(): ?int
    {
        return $this->postId;
    }

    public function status(): ?string
    {
        return $this->status;
    }

    public function detalhe(string $chave, mixed $padrao = null): mixed
    {
        return $this->detalhes[$chave] ?? $padrao;
    }

    /**
     * @return array<string, mixed>
     */
    public function detalhes(): array
    {
        return $this->detalhes;
    }

    /**
     * @return array{ok: bool, mensagem: string, post_id: ?int, status: ?string}
     */
    public function toArray(): array
    {
        return [
            'ok'       => $this->sucesso,
            'mensagem' => $this->mensagem,
            'post_id'  => $this->postId,
            'status'   => $this->status,
        ];
    }
}
