<?php

namespace Tests\FluxoEditorial;

use App\Models\PostRevisaoModel;
use App\Models\PostStatusModel;
use App\Services\FluxoEditorialService;
use Tests\TestCase;

/**
 * Revisão de conteúdo de posts já publicados.
 *
 * A regra central: enquanto a revisão não é aprovada, o conteúdo publicado
 * continua no ar sem alteração.
 */
final class RevisaoDeConteudoTest extends TestCase
{
    private FluxoEditorialService $fluxo;

    protected function setUp(): void
    {
        parent::setUp();

        $this->fluxo = new FluxoEditorialService();
    }

    public function testEditarPostPublicadoAbreRevisaoSemMudarOConteudoNoAr(): void
    {
        $autor = $this->atorComPermissoesDoNivel('autor');

        $postId = $this->criarPostDireto($autor->id(), PostStatusModel::PUBLICADO, [
            'conteudo'          => 'Conteúdo original publicado',
            'versao_publicada'  => 1,
        ]);

        $resultado = $this->fluxo->salvarEdicao($postId, $autor, [
            'titulo'   => 'Título revisado',
            'conteudo' => 'Conteúdo novo proposto',
        ]);

        $this->assertTrue($resultado->ok());

        $this->assertSame(
            'Conteúdo original publicado',
            $this->valor('SELECT conteudo FROM posts WHERE id = :id', ['id' => $postId]),
            'O conteúdo publicado não pode mudar antes da aprovação da revisão.'
        );

        $this->assertSame(
            1,
            (int) $this->valor('SELECT revisao_pendente FROM posts WHERE id = :id', ['id' => $postId]),
            'O post precisa sinalizar que existe revisão pendente.'
        );

        $revisao = PostRevisaoModel::pendenteDe($postId);

        $this->assertNotNull($revisao, 'A revisão precisa ser criada.');
        $this->assertSame('Conteúdo novo proposto', $revisao->conteudo);
    }

    public function testAprovarRevisaoTrocaOConteudoNoAr(): void
    {
        $autor  = $this->atorComPermissoesDoNivel('autor');
        $editor = $this->atorComPermissoesDoNivel('editor');

        $postId = $this->criarPostDireto($autor->id(), PostStatusModel::PUBLICADO, [
            'conteudo'         => 'Conteúdo original publicado',
            'versao_publicada' => 1,
        ]);

        $this->fluxo->salvarEdicao($postId, $autor, [
            'titulo'   => 'Título revisado',
            'conteudo' => 'Conteúdo novo aprovado',
        ]);

        $revisao = PostRevisaoModel::pendenteDe($postId);

        $resultado = $this->fluxo->aprovarRevisao((int) $revisao->id, $editor);

        $this->assertTrue($resultado->ok());

        $this->assertSame(
            'Conteúdo novo aprovado',
            $this->valor('SELECT conteudo FROM posts WHERE id = :id', ['id' => $postId]),
            'Aprovada a revisão, o conteúdo novo entra no ar.'
        );

        $this->assertSame(
            2,
            (int) $this->valor('SELECT versao_publicada FROM posts WHERE id = :id', ['id' => $postId]),
            'A versão publicada precisa ser incrementada.'
        );

        $this->assertSame(
            0,
            (int) $this->valor('SELECT revisao_pendente FROM posts WHERE id = :id', ['id' => $postId]),
            'A revisão pendente precisa ser limpa.'
        );
    }

    public function testRejeitarRevisaoMantemOConteudoNoAr(): void
    {
        $autor  = $this->atorComPermissoesDoNivel('autor');
        $editor = $this->atorComPermissoesDoNivel('editor');

        $postId = $this->criarPostDireto($autor->id(), PostStatusModel::PUBLICADO, [
            'conteudo'         => 'Conteúdo original publicado',
            'versao_publicada' => 1,
        ]);

        $this->fluxo->salvarEdicao($postId, $autor, ['conteudo' => 'Conteúdo ruim']);

        $revisao = PostRevisaoModel::pendenteDe($postId);

        $resultado = $this->fluxo->rejeitarRevisao((int) $revisao->id, $editor, 'Não está pronto');

        $this->assertTrue($resultado->ok());

        $this->assertSame(
            'Conteúdo original publicado',
            $this->valor('SELECT conteudo FROM posts WHERE id = :id', ['id' => $postId])
        );

        $this->assertSame(
            1,
            (int) $this->valor('SELECT versao_publicada FROM posts WHERE id = :id', ['id' => $postId]),
            'A versão publicada não muda quando a revisão é rejeitada.'
        );
    }

    public function testAutorNaoPodeAprovarAPropriaRevisao(): void
    {
        $autor = $this->atorComPermissoesDoNivel('autor', ['posts_aprovar']);

        $postId = $this->criarPostDireto($autor->id(), PostStatusModel::PUBLICADO);

        $this->fluxo->salvarEdicao($postId, $autor, ['conteudo' => 'Conteúdo novo']);

        $revisao = PostRevisaoModel::pendenteDe($postId);

        $resultado = $this->fluxo->aprovarRevisao((int) $revisao->id, $autor);

        $this->assertTrue($resultado->falhou());
        $this->assertStringContainsString('segregação', $resultado->mensagem());
    }

    public function testRevisaoSemPermissaoEhNegada(): void
    {
        $autor = $this->atorComPermissoesDoNivel('autor');

        $postId = $this->criarPostDireto($autor->id(), PostStatusModel::PUBLICADO);

        $this->fluxo->salvarEdicao($postId, $autor, ['conteudo' => 'Conteúdo novo']);

        $revisao = PostRevisaoModel::pendenteDe($postId);

        $atorSemPermissao = $this->ator($this->criarUsuario('Revisor sem permissão', 'assinante'), []);

        $resultado = $this->fluxo->aprovarRevisao((int) $revisao->id, $atorSemPermissao);

        $this->assertTrue($resultado->falhou());
        $this->assertStringContainsString('permissão', $resultado->mensagem());
    }
}

