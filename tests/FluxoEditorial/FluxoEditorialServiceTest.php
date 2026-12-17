<?php

namespace Tests\FluxoEditorial;

use App\Models\PostStatusModel;
use App\Services\FluxoEditorialService;
use Tests\TestCase;

/**
 * Regras do fluxo editorial: criação, transições, permissões e segregação
 * de funções.
 */
final class FluxoEditorialServiceTest extends TestCase
{
    private FluxoEditorialService $fluxo;

    protected function setUp(): void
    {
        parent::setUp();

        $this->fluxo = new FluxoEditorialService();
    }

    /* ---------------------------------------------------------------------
     |  Criação
     | -------------------------------------------------------------------- */

    public function testCriarPostNasceEmRascunho(): void
    {
        $autor = $this->atorComPermissoesDoNivel('autor');

        $resultado = $this->fluxo->criarPost(
            ['titulo' => 'Post de teste unitário', 'conteudo' => 'Conteúdo'],
            $autor
        );

        $this->assertTrue($resultado->ok());
        $this->assertSame(PostStatusModel::RASCUNHO, $this->statusDoPost((int) $resultado->postId()));

        $this->postsCriados[] = (int) $resultado->postId();
    }

    public function testCriarPostSemPermissaoEhNegado(): void
    {
        $ator = $this->ator($this->criarUsuario('Sem permissão', 'assinante'), []);

        $resultado = $this->fluxo->criarPost(
            ['titulo' => 'Post sem permissão', 'conteudo' => 'Conteúdo'],
            $ator
        );

        $this->assertTrue($resultado->falhou());
        $this->assertStringContainsString('permissão', $resultado->mensagem());
    }

    public function testCriarPostComEnvioParaRevisaoJaNascePendente(): void
    {
        $autor = $this->atorComPermissoesDoNivel('autor');

        $resultado = $this->fluxo->criarPost(
            ['titulo' => 'Post enviado direto', 'conteudo' => 'Conteúdo'],
            $autor,
            true
        );

        $this->assertTrue($resultado->ok());
        $this->assertSame(PostStatusModel::PENDENTE, $this->statusDoPost((int) $resultado->postId()));

        $this->postsCriados[] = (int) $resultado->postId();
    }

    /* ---------------------------------------------------------------------
     |  Transições
     | -------------------------------------------------------------------- */

    public function testFluxoCompletoRascunhoAtePublicado(): void
    {
        $autor   = $this->atorComPermissoesDoNivel('autor');
        $editor  = $this->atorComPermissoesDoNivel('editor');

        $postId = $this->criarPostDireto($autor->id(), PostStatusModel::RASCUNHO);

        $this->assertTrue($this->fluxo->enviarParaRevisao($postId, $autor)->ok());
        $this->assertSame(PostStatusModel::PENDENTE, $this->statusDoPost($postId));

        $this->assertTrue($this->fluxo->iniciarRevisao($postId, $editor)->ok());
        $this->assertSame(PostStatusModel::EM_REVISAO, $this->statusDoPost($postId));

        $this->assertTrue($this->fluxo->aprovar($postId, $editor)->ok());
        $this->assertSame(PostStatusModel::APROVADO, $this->statusDoPost($postId));

        $this->assertTrue($this->fluxo->publicar($postId, $editor)->ok());
        $this->assertSame(PostStatusModel::PUBLICADO, $this->statusDoPost($postId));

        $this->assertNotNull(
            $this->valor('SELECT publicado_em FROM posts WHERE id = :id', ['id' => $postId]),
            'A publicação deve carimbar a data de publicação.'
        );
    }

    public function testAprovarNaoPublica(): void
    {
        $autor  = $this->atorComPermissoesDoNivel('autor');
        $editor = $this->atorComPermissoesDoNivel('editor');

        $postId = $this->criarPostDireto($autor->id(), PostStatusModel::PENDENTE);

        $resultado = $this->fluxo->aprovar($postId, $editor);

        $this->assertTrue($resultado->ok());
        $this->assertSame(PostStatusModel::APROVADO, $this->statusDoPost($postId));
        $this->assertNull(
            $this->valor('SELECT publicado_em FROM posts WHERE id = :id', ['id' => $postId]),
            'Aprovar não pode publicar o post.'
        );
    }

    public function testTransicaoInvalidaEhNegada(): void
    {
        $editor = $this->atorComPermissoesDoNivel('editor');

        $postId = $this->criarPostDireto($editor->id(), PostStatusModel::RASCUNHO);

        // Rascunho não pode pular direto para publicado.
        $resultado = $this->fluxo->aplicarStatus($postId, $editor, PostStatusModel::PUBLICADO);

        $this->assertTrue($resultado->falhou());
        $this->assertSame(PostStatusModel::RASCUNHO, $this->statusDoPost($postId));
    }

    public function testRejeitarExigeMotivo(): void
    {
        $editor = $this->atorComPermissoesDoNivel('editor');

        $postId = $this->criarPostDireto($editor->id(), PostStatusModel::PENDENTE);

        $resultado = $this->fluxo->rejeitar($postId, $editor, '   ');

        $this->assertTrue($resultado->falhou());
        $this->assertSame(PostStatusModel::PENDENTE, $this->statusDoPost($postId));
    }

    public function testRejeitarGuardaOMotivo(): void
    {
        $autor  = $this->atorComPermissoesDoNivel('autor');
        $editor = $this->atorComPermissoesDoNivel('editor');

        $postId = $this->criarPostDireto($autor->id(), PostStatusModel::PENDENTE);

        $resultado = $this->fluxo->rejeitar($postId, $editor, 'Faltam fontes');

        $this->assertTrue($resultado->ok());
        $this->assertSame(PostStatusModel::REJEITADO, $this->statusDoPost($postId));
        $this->assertSame(
            'Faltam fontes',
            $this->valor('SELECT motivo_rejeicao FROM posts WHERE id = :id', ['id' => $postId])
        );
    }

    public function testExcluirMoveParaLixeira(): void
    {
        $autor = $this->atorComPermissoesDoNivel('autor');

        $postId = $this->criarPostDireto($autor->id(), PostStatusModel::PUBLICADO);

        $resultado = $this->fluxo->excluir($postId, $autor);

        $this->assertTrue($resultado->ok());
        $this->assertSame(PostStatusModel::LIXEIRA, $this->statusDoPost($postId));
        $this->assertNotNull(
            $this->valor('SELECT deletado_em FROM posts WHERE id = :id', ['id' => $postId]),
            'O post na lixeira precisa ter a data de exclusão.'
        );
    }

    public function testPostNaFilaNaoPodeSerEditado(): void
    {
        $autor = $this->atorComPermissoesDoNivel('autor');

        $postId = $this->criarPostDireto($autor->id(), PostStatusModel::PENDENTE);

        $resultado = $this->fluxo->salvarEdicao($postId, $autor, ['conteudo' => 'Tentativa de edição']);

        $this->assertTrue($resultado->falhou());
        $this->assertStringContainsString('revisão', $resultado->mensagem());
    }

    public function testEdicaoGravaOsValoresDoFormulario(): void
    {
        $autor = $this->atorComPermissoesDoNivel('autor');

        $postId = $this->criarPostDireto($autor->id(), PostStatusModel::RASCUNHO);

        $resultado = $this->fluxo->salvarEdicao($postId, $autor, [
            'titulo'   => 'Novo título',
            'conteudo' => 'Novo conteúdo',
        ]);

        $this->assertTrue($resultado->ok());
        $this->assertSame('Novo título', $this->valor('SELECT titulo FROM posts WHERE id = :id', ['id' => $postId]));
        $this->assertSame('Novo conteúdo', $this->valor('SELECT conteudo FROM posts WHERE id = :id', ['id' => $postId]));
    }

    public function testSuperAdminPodeEditarPostDeTerceiroEmQualquerStatus(): void
    {
        $autor      = $this->atorComPermissoesDoNivel('autor');
        $superAdmin = $this->atorComPermissoesDoNivel('super_administrador');

        $postId = $this->criarPostDireto($autor->id(), PostStatusModel::AGENDADO);

        $resultado = $this->fluxo->salvarEdicao($postId, $superAdmin, ['conteudo' => 'Editado pelo super']);

        $this->assertTrue($resultado->ok());
        $this->assertSame(
            'Editado pelo super',
            $this->valor('SELECT conteudo FROM posts WHERE id = :id', ['id' => $postId])
        );
    }

    /* ---------------------------------------------------------------------
     |  Segregação de funções
     | -------------------------------------------------------------------- */

    public function testAutorNaoPodeAprovarOProprioPost(): void
    {
        $autor = $this->atorComPermissoesDoNivel('autor', ['posts_aprovar', 'posts_rejeitar']);

        $postId = $this->criarPostDireto($autor->id(), PostStatusModel::PENDENTE);

        $resultado = $this->fluxo->aprovar($postId, $autor);

        $this->assertTrue($resultado->falhou());
        $this->assertStringContainsString('segregação', $resultado->mensagem());
        $this->assertSame(PostStatusModel::PENDENTE, $this->statusDoPost($postId));
    }

    public function testAutorNaoPodeRejeitarOProprioPost(): void
    {
        $autor = $this->atorComPermissoesDoNivel('autor', ['posts_aprovar', 'posts_rejeitar']);

        $postId = $this->criarPostDireto($autor->id(), PostStatusModel::PENDENTE);

        $resultado = $this->fluxo->rejeitar($postId, $autor, 'Porque eu quis');

        $this->assertTrue($resultado->falhou());
        $this->assertSame(PostStatusModel::PENDENTE, $this->statusDoPost($postId));
    }

    public function testSuperAdminPodeAprovarOProprioPostComoExcecaoAuditada(): void
    {
        $superAdmin = $this->atorComPermissoesDoNivel('super_administrador');

        $postId = $this->criarPostDireto($superAdmin->id(), PostStatusModel::PENDENTE);

        $resultado = $this->fluxo->aprovar($postId, $superAdmin);

        $this->assertTrue($resultado->ok(), 'O super administrador pode burlar a segregação de funções.');
        $this->assertSame(PostStatusModel::APROVADO, $this->statusDoPost($postId));

        $logs = $this->consultar(
            'SELECT detalhes FROM logs_atividade WHERE usuario_id = :usuario AND acao = "post_aprovado" ORDER BY id DESC LIMIT 1',
            ['usuario' => $superAdmin->id()]
        );

        $this->assertNotEmpty($logs, 'A aprovação do super administrador precisa ser auditada.');

        $detalhes = json_decode((string) $logs[0]['detalhes'], true);

        $this->assertIsArray($detalhes);
        $this->assertTrue((bool) ($detalhes['excecao'] ?? false), 'A exceção precisa estar marcada no log.');
    }

    public function testTransicoesPossiveisRespeitamSegregacao(): void
    {
        $autor = $this->atorComPermissoesDoNivel('autor', ['posts_aprovar', 'posts_rejeitar']);

        $postId = $this->criarPostDireto($autor->id(), PostStatusModel::PENDENTE);

        $possiveis = $this->fluxo->transicoesPossiveis($postId, $autor);

        $this->assertNotContains(PostStatusModel::APROVADO, $possiveis);
        $this->assertNotContains(PostStatusModel::REJEITADO, $possiveis);
        $this->assertContains(PostStatusModel::RASCUNHO, $possiveis);
    }
}
