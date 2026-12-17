<?php

namespace Tests\Unidade;

use App\Suporte\Ator;
use App\Suporte\ResultadoOperacao;
use PHPUnit\Framework\TestCase;

/**
 * DTOs de suporte do fluxo editorial.
 */
final class AtorETResultadoOperacaoTest extends TestCase
{
    public function testAtorVerificaAsPropriasPermissoes(): void
    {
        $ator = new Ator(7, ['posts_criar', 'posts_aprovar']);

        $this->assertSame(7, $ator->id());
        $this->assertTrue($ator->tem('posts_criar'));
        $this->assertFalse($ator->tem('posts_publicar'));
        $this->assertTrue($ator->temAlguma(['posts_publicar', 'posts_aprovar']));
        $this->assertFalse($ator->temAlguma(['posts_publicar', 'posts_excluir_todos']));
    }

    public function testSuperAdministradorTemTodasAsPermissoes(): void
    {
        $ator = new Ator(1, [], true);

        $this->assertTrue($ator->ehSuperAdmin());
        $this->assertTrue($ator->tem('uma_permissao_que_nao_existe'));
    }

    public function testAtorReconheceOAutorDoPost(): void
    {
        $ator = new Ator(7, []);

        $this->assertTrue($ator->ehAutor(7));
        $this->assertFalse($ator->ehAutor(8));
    }

    public function testResultadoDeSucesso(): void
    {
        $resultado = ResultadoOperacao::sucesso('Tudo certo', 42, 'aprovado');

        $this->assertTrue($resultado->ok());
        $this->assertFalse($resultado->falhou());
        $this->assertSame('Tudo certo', $resultado->mensagem());
        $this->assertSame(42, $resultado->postId());
        $this->assertSame('aprovado', $resultado->status());
    }

    public function testResultadoDeFalha(): void
    {
        $resultado = ResultadoOperacao::falha('Deu ruim', 42, 'rascunho');

        $this->assertFalse($resultado->ok());
        $this->assertTrue($resultado->falhou());
        $this->assertSame('Deu ruim', $resultado->mensagem());
        $this->assertSame(42, $resultado->postId());
    }

    public function testResultadoConverteParaArray(): void
    {
        $resultado = ResultadoOperacao::sucesso('Tudo certo', 42, 'aprovado', ['revisao_id' => 9]);

        $array = $resultado->toArray();

        $this->assertTrue($array['ok']);
        $this->assertSame('Tudo certo', $array['mensagem']);
        $this->assertSame(42, $array['post_id']);
        $this->assertSame('aprovado', $array['status']);

        $this->assertSame(9, $resultado->detalhe('revisao_id'));
        $this->assertSame(['revisao_id' => 9], $resultado->detalhes());
        $this->assertNull($resultado->detalhe('inexistente'));
    }
}
