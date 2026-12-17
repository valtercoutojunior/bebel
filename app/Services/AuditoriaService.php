<?php

namespace App\Services;

use App\Core\Auditoria;
use App\Models\LogAtividadeModel;

/**
 * Serviço de auditoria do fluxo editorial.
 *
 * A especificação exige que "ações administrativas sejam registradas com
 * usuário, IP, horário, ação realizada e detalhes". A tabela que já existia
 * (`logs_atividade`) tem exatamente esse formato; a migration 0014 acrescentou
 * `modulo` (agrupamento) e `resultado` (sucesso / negado / erro).
 *
 * A gravação NUNCA pode interromper a ação principal do usuário: qualquer
 * falha é registrada em `error_log` e a execução continua.
 */
class AuditoriaService
{
    /* Módulos usados pelo sistema. */
    public const MODULO_POSTS     = 'posts';
    public const MODULO_REVISOES  = 'revisoes';
    public const MODULO_USUARIOS  = 'usuarios';
    public const MODULO_AUDITORIA = 'auditoria';

    /* Resultados possíveis. */
    public const RESULTADO_SUCESSO = 'sucesso';
    public const RESULTADO_NEGADO  = 'negado';
    public const RESULTADO_ERRO    = 'erro';

    /**
     * Registra uma ação no log de atividade.
     *
     * @param array<string, mixed> $detalhes
     */
    public function registrar(
        string $modulo,
        string $acao,
        string $entidade,
        ?int $entidadeId = null,
        array $detalhes = [],
        string $resultado = self::RESULTADO_SUCESSO,
        ?int $usuarioId = null
    ): bool {
        try {
            $id = LogAtividadeModel::registrar(
                $modulo,
                $acao,
                $entidade,
                $entidadeId,
                $detalhes,
                $resultado,
                $usuarioId ?? $this->usuarioAtualId(),
                $this->ip(),
                $this->navegador()
            );

            return $id !== null;
        } catch (\Throwable $e) {
            error_log('[AuditoriaService] Falha ao registrar log: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Registra uma tentativa NEGADA (permissão insuficiente, transição
     * inválida, etc.). Guardar as negativas é tão importante quanto guardar
     * as aprovações: é o que permite detectar abuso de permissão.
     *
     * @param array<string, mixed> $detalhes
     */
    public function registrarNegado(
        string $modulo,
        string $acao,
        string $entidade,
        ?int $entidadeId = null,
        array $detalhes = [],
        ?int $usuarioId = null
    ): bool {
        return $this->registrar(
            $modulo,
            $acao,
            $entidade,
            $entidadeId,
            $detalhes,
            self::RESULTADO_NEGADO,
            $usuarioId
        );
    }

    /**
     * Registra um erro inesperado durante a ação.
     *
     * @param array<string, mixed> $detalhes
     */
    public function registrarErro(
        string $modulo,
        string $acao,
        string $entidade,
        ?int $entidadeId = null,
        array $detalhes = [],
        ?int $usuarioId = null
    ): bool {
        return $this->registrar(
            $modulo,
            $acao,
            $entidade,
            $entidadeId,
            $detalhes,
            self::RESULTADO_ERRO,
            $usuarioId
        );
    }

    /**
     * Registra uma EXCEÇÃO administrativa (ex.: super administrador aprovando
     * o próprio post, burlando a segregação de funções). A exceção é sempre
     * marcada com `excecao` e `excecao_motivo` para deixar explícito que
     * houve um desvio consciente da regra padrão.
     *
     * @param array<string, mixed> $detalhes
     */
    public function registrarExcecao(
        string $modulo,
        string $acao,
        string $entidade,
        ?int $entidadeId = null,
        array $detalhes = [],
        ?int $usuarioId = null
    ): bool {
        $detalhes['excecao']       = true;
        $detalhes['excecao_motivo'] = $detalhes['excecao_motivo'] ?? 'segregacao_de_funcoes';

        return $this->registrar(
            $modulo,
            $acao,
            $entidade,
            $entidadeId,
            $detalhes,
            self::RESULTADO_SUCESSO,
            $usuarioId
        );
    }

    /**
     * Id do usuário logado, quando houver.
     *
     * Lê a sessão diretamente para não iniciar uma sessão nova em contextos
     * de linha de comando (testes e scripts), onde o ator já é informado
     * explicitamente nas chamadas.
     */
    public function usuarioAtualId(): ?int
    {
        if (isset($_SESSION['usuarioId'])) {
            return (int) $_SESSION['usuarioId'];
        }

        return null;
    }

    /**
     * IP do cliente.
     */
    public function ip(): string
    {
        return Auditoria::ip();
    }

    /**
     * User agent do cliente.
     */
    public function navegador(): ?string
    {
        $agente = $_SERVER['HTTP_USER_AGENT'] ?? null;

        return is_string($agente) && $agente !== '' ? $agente : null;
    }
}
