<?php

namespace App\Suporte;

/**
 * Representa o usuário que está executando uma ação no fluxo editorial.
 *
 * O serviço de fluxo não deve depender da sessão nem do controller: recebe o
 * "ator" já resolvido, com o id, as permissões agregadas e a indicação de
 * super administrador. Isso mantém o serviço testável e concentra as regras
 * de autorização em um único lugar.
 */
class Ator
{
    /**
     * @param int                  $id         Id do usuário que executa a ação.
     * @param array<int, string>   $permissoes Slugs das permissões agregadas.
     * @param bool                 $superAdmin Quando true, todas as permissões
     *                                        são consideradas concedidas.
     */
    public function __construct(
        private int $id,
        private array $permissoes = [],
        private bool $superAdmin = false
    ) {
    }

    /**
     * Monta o ator a partir de um model de usuário (UsuarioModel).
     *
     * @param mixed|null $usuario
     * @return self|null
     */
    public static function doUsuario($usuario): ?self
    {
        if (is_null($usuario) || !isset($usuario->id)) {
            return null;
        }

        $permissoes = [];

        if (method_exists($usuario, 'permissoesAgregadas')) {
            $permissoes = array_keys($usuario->permissoesAgregadas());
        }

        $superAdmin = method_exists($usuario, 'isSuperAdmin') && $usuario->isSuperAdmin();

        return new self((int) $usuario->id, $permissoes, $superAdmin);
    }

    public function id(): int
    {
        return $this->id;
    }

    /**
     * Verifica se o ator possui a permissão informada.
     */
    public function tem(string $slug): bool
    {
        if ($this->superAdmin) {
            return true;
        }

        return in_array($slug, $this->permissoes, true);
    }

    /**
     * Verifica se o ator possui pelo menos uma das permissões informadas.
     *
     * @param array<int, string> $slugs
     */
    public function temAlguma(array $slugs): bool
    {
        foreach ($slugs as $slug) {
            if ($this->tem($slug)) {
                return true;
            }
        }

        return false;
    }

    public function ehSuperAdmin(): bool
    {
        return $this->superAdmin;
    }

    /**
     * @return array<int, string>
     */
    public function permissoes(): array
    {
        return $this->permissoes;
    }

    /**
     * Verifica se o ator é o autor do post informado.
     */
    public function ehAutor(int $usuarioIdDoPost): bool
    {
        return $this->id === $usuarioIdDoPost;
    }
}
