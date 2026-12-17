<?php

namespace App\Models;

use App\Database\Conexao;
use App\Database\Model;
use PDO;
use PDOException;

class NotificacaoModel extends Model
{
    protected string $tabela = 'notificacoes';

    protected string $chavePrimaria = 'id';

    protected ?array $fillable = [
        'usuario_id',
        'criado_por_id',
        'titulo',
        'mensagem',
        'tipo',
        'icone',
        'url',
        'lido',
    ];

    public function casts(): array
    {
        return [
            'id'             => 'int',
            'usuario_id'     => 'int',
            'criado_por_id'  => 'int',
            'titulo'         => 'string',
            'mensagem'       => 'string',
            'tipo'           => 'string',
            'icone'          => 'string',
            'url'            => 'string',
            'lido'           => 'bool',
            'cadastrado_em'  => 'datetime',
            'atualizado_em'  => 'datetime',
            'deletado_em'    => 'datetime',
        ];
    }

    protected function saving(): void
    {
        $this->normalizarTextos();
    }

    private function normalizarTextos(): void
    {
        foreach (['titulo', 'mensagem', 'tipo', 'icone', 'url'] as $campo) {
            $valor = $this->getAttribute($campo);
            if (!is_string($valor)) {
                continue;
            }

            $valor = trim($valor);
            $this->setAttribute($campo, $valor === '' ? null : $valor);
        }

        $tipo = $this->getAttribute('tipo');
        if (!in_array($tipo, self::tiposValidos(), true)) {
            $this->setAttribute('tipo', 'info');
        }

        if (!$this->getAttribute('icone')) {
            $this->setAttribute('icone', self::iconeParaTipo((string) $this->getAttribute('tipo')));
        }
    }

    public static function tiposValidos(): array
    {
        return ['primary', 'info', 'success', 'warning', 'danger'];
    }

    public static function iconeParaTipo(string $tipo): string
    {
        return match ($tipo) {
            'success' => 'bi bi-check-circle-fill',
            'warning' => 'bi bi-exclamation-triangle-fill',
            'danger'  => 'bi bi-x-octagon-fill',
            'primary' => 'bi bi-info-circle-fill',
            default   => 'bi bi-bell-fill',
        };
    }

    public static function criarNotificacao(
        string $titulo,
        string $mensagem,
        string $tipo = 'info',
        ?string $url = null,
        ?int $usuarioId = null,
        ?int $criadoPorId = null
    ): ?self {
        $tipo = in_array($tipo, self::tiposValidos(), true) ? $tipo : 'info';

        $notificacao = new self();
        $notificacao->fill([
            'usuario_id'    => $usuarioId,
            'criado_por_id' => $criadoPorId,
            'titulo'        => $titulo,
            'mensagem'      => $mensagem,
            'tipo'          => $tipo,
            'icone'         => self::iconeParaTipo($tipo),
            'url'           => $url,
            'lido'          => 0,
        ]);

        return $notificacao->salvar() ? $notificacao : null;
    }

    public function listar(): array
    {
        return $this->newQuery()
            ->whereNull('deletado_em')
            ->orderBy('lido', 'ASC')
            ->orderBy('cadastrado_em', 'DESC')
            ->orderBy('id', 'DESC')
            ->get();
    }

    public function paraTopbar(int $usuarioId, int $limite = 5): array
    {
        return $this->newQuery()
            ->whereRaw('(usuario_id IS NULL OR usuario_id = :usuario_alvo)', ['usuario_alvo' => $usuarioId])
            ->whereNull('deletado_em')
            ->orderBy('lido', 'ASC')
            ->orderBy('cadastrado_em', 'DESC')
            ->orderBy('id', 'DESC')
            ->limit($limite)
            ->get();
    }

    public function contarNaoLidas(int $usuarioId): int
    {
        return $this->newQuery()
            ->whereRaw('(usuario_id IS NULL OR usuario_id = :usuario_alvo)', ['usuario_alvo' => $usuarioId])
            ->where('lido', 0)
            ->whereNull('deletado_em')
            ->count();
    }

    public function marcarComoLido(int $id, int $usuarioId): bool
    {
        $notificacao = $this->newQuery()
            ->where('id', $id)
            ->whereRaw('(usuario_id IS NULL OR usuario_id = :usuario_alvo)', ['usuario_alvo' => $usuarioId])
            ->first();

        if (!$notificacao) {
            return false;
        }

        if ((int) $notificacao->lido === 1) {
            return true;
        }

        $notificacao->lido = 1;

        return (bool) $notificacao->salvar();
    }

    public function marcarTodasComoLidas(int $usuarioId): int
    {
        $sql = "UPDATE {$this->tabela}
                SET lido = 1
                WHERE lido = 0
                  AND deletado_em IS NULL
                  AND (usuario_id IS NULL OR usuario_id = :usuario_alvo)";

        try {
            $stmt = Conexao::getInstancia()->prepare($sql);
            $stmt->execute(['usuario_alvo' => $usuarioId]);
            return $stmt->rowCount();
        } catch (PDOException $pdoEx) {
            $this->erro = $pdoEx->getMessage();
            return 0;
        }
    }
}
