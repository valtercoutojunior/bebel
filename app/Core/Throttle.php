<?php

namespace App\Core;

/**
 * Limitação de taxa de requisições (rate limiting) simples baseada em arquivos.
 *
 * Utilizada para reduzir ataques de força bruta em login, recuperação de senha
 * e cadastro. As tentativas são armazenadas por IP + ação em arquivos no
 * diretório storage/throttle.
 */
class Throttle
{
    /**
     * Diretório onde os contadores de tentativas ficam armazenados.
     *
     * @return string
     */
    private static function diretorio(): string
    {
        $dir = dirname(__DIR__, 2) . '/storage/throttle';

        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        return $dir;
    }

    /**
     * IP do cliente atual.
     *
     * @return string
     */
    private static function ip(): string
    {
        return $_SERVER['REMOTE_ADDR'] ?? 'desconhecido';
    }

    /**
     * Caminho do arquivo de controle para uma ação + IP.
     *
     * @param string $acao
     * @return string
     */
    private static function arquivo(string $acao): string
    {
        $chave = hash('sha256', $acao . '|' . self::ip());
        return self::diretorio() . '/' . $chave . '.json';
    }

    /**
     * Lê os dados de controle de uma ação (ou null se ainda não existirem).
     *
     * @param string $acao
     * @return array|null
     */
    private static function dados(string $acao): ?array
    {
        $arquivo = self::arquivo($acao);

        if (!is_file($arquivo)) {
            return null;
        }

        $conteudo = @file_get_contents($arquivo);
        $dados = $conteudo !== false ? json_decode($conteudo, true) : null;

        return is_array($dados) ? $dados : null;
    }

    /**
     * Verifica se o IP atual ainda pode tentar a ação.
     *
     * @param string $acao Identificador da ação (ex.: 'login', 'recuperar_senha').
     * @param int $maxTentativas Quantidade máxima de tentativas por janela.
     * @param int $janela Janela de tempo em segundos (padrão: 15 minutos).
     * @return bool
     */
    public static function permitido(string $acao, int $maxTentativas = 5, int $janela = 900): bool
    {
        $dados = self::dados($acao);

        if ($dados === null) {
            return true;
        }

        if (time() >= (int) ($dados['reset_em'] ?? 0)) {
            return true;
        }

        return (int) ($dados['contador'] ?? 0) < $maxTentativas;
    }

    /**
     * Registra uma tentativa (falha) para a ação atual.
     *
     * @param string $acao
     * @param int $janela Janela de tempo em segundos.
     * @return void
     */
    public static function registrar(string $acao, int $janela = 900): void
    {
        $dados = self::dados($acao);

        if ($dados === null || time() >= (int) ($dados['reset_em'] ?? 0)) {
            $dados = ['contador' => 0, 'reset_em' => time() + $janela];
        }

        $dados['contador'] = (int) ($dados['contador'] ?? 0) + 1;

        $arquivo = self::arquivo($acao);
        @file_put_contents($arquivo, json_encode($dados), LOCK_EX);
    }

    /**
     * Limpa o controle de tentativas de uma ação (após sucesso, por exemplo).
     *
     * @param string $acao
     * @return void
     */
    public static function limpar(string $acao): void
    {
        $arquivo = self::arquivo($acao);

        if (is_file($arquivo)) {
            @unlink($arquivo);
        }
    }

    /**
     * Retorna quantas tentativas ainda restam na janela atual.
     *
     * @param string $acao
     * @param int $maxTentativas
     * @return int
     */
    public static function restantes(string $acao, int $maxTentativas = 5): int
    {
        $dados = self::dados($acao);

        if ($dados === null || time() >= (int) ($dados['reset_em'] ?? 0)) {
            return $maxTentativas;
        }

        return max(0, $maxTentativas - (int) ($dados['contador'] ?? 0));
    }
}