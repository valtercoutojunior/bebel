<?php

namespace Tests\Unidade;

use App\Models\PostStatusModel;
use PHPUnit\Framework\TestCase;

/**
 * Resolução de status por slug.
 *
 * Nenhuma parte do sistema pode depender do id numérico do status: os ids
 * dependem da ordem de inserção e mudam a cada instalação nova.
 */
final class PostStatusModelTest extends TestCase
{
    protected function tearDown(): void
    {
        PostStatusModel::limparCache();

        parent::tearDown();
    }

    public function testTodoStatusDoFluxoExiste(): void
    {
        $slugs = [
            PostStatusModel::RASCUNHO,
            PostStatusModel::PENDENTE,
            PostStatusModel::EM_REVISAO,
            PostStatusModel::REJEITADO,
            PostStatusModel::APROVADO,
            PostStatusModel::AGENDADO,
            PostStatusModel::PUBLICADO,
            PostStatusModel::ARQUIVADO,
            PostStatusModel::LIXEIRA,
        ];

        foreach ($slugs as $slug) {
            $this->assertNotNull(
                PostStatusModel::porSlug($slug),
                "O status '{$slug}' precisa existir no banco."
            );
        }
    }

    public function testIdPorSlugRetornaOIdDoStatus(): void
    {
        $id = PostStatusModel::idPorSlug(PostStatusModel::PUBLICADO);

        $this->assertIsInt($id);
        $this->assertGreaterThan(0, $id);
        $this->assertSame(PostStatusModel::PUBLICADO, PostStatusModel::slugPorId($id));
    }

    public function testSlugPorIdDeStatusDesconhecidoRetornaNull(): void
    {
        $this->assertNull(PostStatusModel::slugPorId(999999));
    }

    public function testStatusDesconhecidoRetornaNull(): void
    {
        $this->assertNull(PostStatusModel::porSlug('status-que-nao-existe'));
    }

    public function testStatusEditorialTemAMarcaDeEditorial(): void
    {
        $editoriais = PostStatusModel::editoriais();

        $slugs = array_map(static fn(object $status): string => (string) $status->slug, $editoriais);

        $this->assertContains(PostStatusModel::PENDENTE, $slugs);
        $this->assertContains(PostStatusModel::APROVADO, $slugs);
        $this->assertNotContains(PostStatusModel::LIXEIRA, $slugs, 'A lixeira não é um status editorial.');
    }

    public function testOpcoesPorSlugsIgnoraSlugsInexistentes(): void
    {
        $opcoes = PostStatusModel::opcoesPorSlugs([
            PostStatusModel::PUBLICADO,
            'status-que-nao-existe',
        ]);

        $this->assertCount(1, $opcoes);
        $this->assertSame(PostStatusModel::PUBLICADO, $opcoes[0]['slug']);
        $this->assertArrayHasKey('nome', $opcoes[0]);
        $this->assertArrayHasKey('cor', $opcoes[0]);
    }

    public function testEhPublicadoReconheceOPublicado(): void
    {
        $id = PostStatusModel::idPorSlug(PostStatusModel::PUBLICADO);
        $idRascunho = PostStatusModel::idPorSlug(PostStatusModel::RASCUNHO);

        $this->assertTrue(PostStatusModel::ehPublicado($id));
        $this->assertFalse(PostStatusModel::ehPublicado($idRascunho));
    }

    public function testEhPendenteConsideraPendenteEEmRevisao(): void
    {
        $this->assertTrue(PostStatusModel::ehPendente(PostStatusModel::idPorSlug(PostStatusModel::PENDENTE)));
        $this->assertTrue(PostStatusModel::ehPendente(PostStatusModel::idPorSlug(PostStatusModel::EM_REVISAO)));
        $this->assertFalse(PostStatusModel::ehPendente(PostStatusModel::idPorSlug(PostStatusModel::PUBLICADO)));
    }
}
