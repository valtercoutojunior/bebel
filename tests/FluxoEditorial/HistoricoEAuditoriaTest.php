<?php

namespace Tests\FluxoEditorial;

use App\Models\HistoricoPostModel;
use App\Models\PostStatusModel;
use App\Services\FluxoEditorialService;
use Tests\TestCase;

/**
 * Histórico do post e log de auditoria.
 */
final class HistoricoEAuditoriaTest extends TestCase
{
    private FluxoEditorialService $fluxo;

    protected function setUp(): void
    {
        parent::setUp();

        $this->fluxo = new FluxoEditorialService();
    }

    public function testFluxoRegistraOsEventosNoHistoricoDoPost(): void
    {
        $autor  = $this->atorComPermissoesDoNivel('autor');
        $editor = $this->atorComPermissoesDoNivel('editor');

        $postId = $this->criarPostDireto($autor->id(), PostStatusModel::RASCUNHO);

        $this->fluxo->enviarParaRevisao($postId, $autor);
        $this->fluxo->aprovar($postId, $editor);
        $this->fluxo->publicar($postId, $editor);

        $eventos = HistoricoPostModel::listarPorPost($postId, 50);

        $acoes = array_map(static fn(object $evento): string => (string) $evento->acao, $eventos);

        $this->assertContains('post_enviado_revisao', $acoes);
        $this->assertContains('post_aprovado', $acoes);
        $this->assertContains('post_publicado', $acoes);
    }

    public function testHistoricoGuardaOStatusAnteriorEONovo(): void
    {
        $autor = $this->atorComPermissoesDoNivel('autor');

        $postId = $this->criarPostDireto($autor->id(), PostStatusModel::RASCUNHO);

        $this->fluxo->enviarParaRevisao($postId, $autor);

        $eventos = HistoricoPostModel::listarPorPost($postId, 50);

        $evento = null;

        foreach ($eventos as $registro) {
            if ((string) $registro->acao === 'post_enviado_revisao') {
                $evento = $registro;
                break;
            }
        }

        $this->assertNotNull($evento, 'O evento de envio para revisão precisa existir.');
        $this->assertSame(PostStatusModel::RASCUNHO, $evento->status_anterior);
        $this->assertSame(PostStatusModel::PENDENTE, $evento->status_novo);
    }

    public function testAcaoNegadaEhAuditada(): void
    {
        $autor = $this->atorComPermissoesDoNivel('autor', ['posts_aprovar']);

        $postId = $this->criarPostDireto($autor->id(), PostStatusModel::PENDENTE);

        $this->fluxo->aprovar($postId, $autor);

        $logs = $this->consultar(
            'SELECT resultado, detalhes FROM logs_atividade
             WHERE usuario_id = :usuario AND modulo = "posts" AND acao = "post_aprovado"
             ORDER BY id DESC LIMIT 1',
            ['usuario' => $autor->id()]
        );

        $this->assertNotEmpty($logs, 'A tentativa negada precisa ser auditada.');
        $this->assertSame('negado', $logs[0]['resultado']);

        $detalhes = json_decode((string) $logs[0]['detalhes'], true);

        $this->assertIsArray($detalhes);
        $this->assertSame('segregacao_de_funcoes', $detalhes['motivo'] ?? null);
    }

    public function testAcaoConcluidaEhAuditadaComSucesso(): void
    {
        $autor  = $this->atorComPermissoesDoNivel('autor');
        $editor = $this->atorComPermissoesDoNivel('editor');

        $postId = $this->criarPostDireto($autor->id(), PostStatusModel::PENDENTE);

        $this->fluxo->aprovar($postId, $editor);

        $logs = $this->consultar(
            'SELECT resultado FROM logs_atividade
             WHERE usuario_id = :usuario AND modulo = "posts" AND acao = "post_aprovado"
             ORDER BY id DESC LIMIT 1',
            ['usuario' => $editor->id()]
        );

        $this->assertNotEmpty($logs);
        $this->assertSame('sucesso', $logs[0]['resultado']);
    }

    public function testLogRegistraUsuarioIpEAcao(): void
    {
        $autor  = $this->atorComPermissoesDoNivel('autor');
        $editor = $this->atorComPermissoesDoNivel('editor');

        $postId = $this->criarPostDireto($autor->id(), PostStatusModel::PENDENTE);

        $this->fluxo->aprovar($postId, $editor);

        $logs = $this->consultar(
            'SELECT usuario_id, modulo, acao, entidade, entidade_id, resultado, ip, cadastrado_em
             FROM logs_atividade
             WHERE usuario_id = :usuario AND acao = "post_aprovado" AND resultado = "sucesso"
             ORDER BY id DESC LIMIT 1',
            ['usuario' => $editor->id()]
        );

        $this->assertNotEmpty($logs);

        $log = $logs[0];

        $this->assertSame('posts', $log['modulo']);
        $this->assertSame('post_aprovado', $log['acao']);
        $this->assertSame('posts', $log['entidade']);
        $this->assertSame((string) $postId, (string) $log['entidade_id']);
        $this->assertNotEmpty($log['cadastrado_em']);
    }
}
