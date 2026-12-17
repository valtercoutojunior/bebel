<?php

namespace Tests\Unidade;

use App\Suporte\FiltroListagem;
use PHPUnit\Framework\TestCase;

/**
 * Sanitização dos filtros das listagens.
 */
final class FiltroListagemTest extends TestCase
{
    public function testStatusAceitoPrecisaEstarNaLista(): void
    {
        $original = $_GET;

        $_GET = ['status' => 'pendente'];
        $this->assertSame('pendente', FiltroListagem::daRequisicao()['status']);

        $_GET = ['status' => 'aprovado'];
        $this->assertSame('aprovado', FiltroListagem::daRequisicao()['status']);

        $_GET = ['status' => 'rejeitado'];
        $this->assertSame('rejeitado', FiltroListagem::daRequisicao()['status']);

        $_GET = ['status' => 'lixeira'];
        $this->assertSame('', FiltroListagem::daRequisicao()['status'], 'A lixeira tem listagem própria.');

        $_GET = ['status' => 'inventado'];
        $this->assertSame('', FiltroListagem::daRequisicao()['status']);

        $_GET = $original;
    }

    public function testCategoriaPrecisaSerInteiroPositivo(): void
    {
        $original = $_GET;

        $_GET = ['categoria' => '7'];
        $this->assertSame(7, FiltroListagem::daRequisicao()['categoria']);

        $_GET = ['categoria' => '1 OR 1=1'];
        $this->assertSame(0, FiltroListagem::daRequisicao()['categoria']);

        $_GET = ['categoria' => '-3'];
        $this->assertSame(0, FiltroListagem::daRequisicao()['categoria']);

        $_GET = $original;
    }

    public function testBuscaEhRecortadaEm120Caracteres(): void
    {
        $original = $_GET;

        $_GET = ['busca' => str_repeat('a', 200)];
        $this->assertSame(120, mb_strlen(FiltroListagem::daRequisicao()['busca']));

        $_GET = $original;
    }

    public function testQueryIgnoraFiltrosVazios(): void
    {
        $filtros = [
            'busca'       => '',
            'status'      => 'pendente',
            'categoria'   => 0,
            'comentarios' => '',
            'ordem'       => 'recentes',
        ];

        $query = FiltroListagem::query($filtros);

        $this->assertStringContainsString('status=pendente', $query);
        $this->assertStringNotContainsString('busca=', $query);
        $this->assertStringNotContainsString('categoria=', $query);
        $this->assertStringContainsString('ordem=recentes', $query);
    }

    public function testUrlPreservaOsFiltros(): void
    {
        $url = FiltroListagem::url('/admin/posts', ['status' => 'pendente'], 3);

        $this->assertSame('/admin/posts?status=pendente&pagina=3', $url);
    }

    public function testPaginaTemNoMinimoUm(): void
    {
        $original = $_GET;

        $_GET = ['pagina' => '0'];
        $this->assertSame(1, FiltroListagem::pagina());

        $_GET = ['pagina' => '-5'];
        $this->assertSame(1, FiltroListagem::pagina());

        $_GET = ['pagina' => '7'];
        $this->assertSame(7, FiltroListagem::pagina());

        $_GET = $original;
    }
}
