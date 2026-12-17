<?php

namespace App\Models;

use App\Core\Helpers;
use App\Database\Model;
use App\Database\Relacao;
use DateTimeInterface;

/**
 * Model da tabela de agendas.
 *
 * Além das consultas do módulo, centraliza o escopo de visibilidade:
 * - SuperAdministrador: todos os compromissos;
 * - Administrador: todos, exceto os do SuperAdministrador;
 * - Demais níveis: apenas os próprios compromissos.
 *
 * A coluna `classificacao` armazena as cores semânticas do Bootstrap 5
 * (primary, secondary, success, danger, warning, info, light, dark) e é
 * traduzida para hex apenas na camada de apresentação (FullCalendar).
 */
class AgendaModel extends Model
{
    protected string $tabela = 'agendas';
    protected string $chavePrimaria = 'id';

    /**
     * Classificações válidas — espelham o ENUM da tabela `agendas`.
     *
     * @var string[]
     */
    public const CLASSIFICACOES = [
        'primary',
        'secondary',
        'success',
        'danger',
        'warning',
        'info',
        'light',
        'dark',
    ];

    /**
     * Mapa classificação (Bootstrap 5) → hex.
     * Usado apenas na saída para o FullCalendar; o banco guarda o slug.
     *
     * @var array<string, string>
     */
    public const CLASSIFICACAO_HEX = [
        'primary'   => '#0d6efd',
        'secondary' => '#6c757d',
        'success'   => '#198754',
        'danger'    => '#dc3545',
        'warning'   => '#ffc107',
        'info'      => '#0dcaf0',
        'light'     => '#f8f9fa',
        'dark'      => '#212529',
    ];

    /**
     * Classificações que exigem texto escuro para manter contraste.
     *
     * @var string[]
     */
    public const CLASSIFICACOES_TEXTO_ESCURO = ['warning', 'light'];

    protected ?array $fillable = [
        'usuario_id',
        'titulo',
        'descricao',
        'cliente_nome',
        'cliente_email',
        'cliente_telefone',
        'local',
        'data_inicio',
        'data_fim',
        'dia_inteiro',
        'status',
        'classificacao',
        'observacoes',
        'deletado_em',
    ];

 
    /**
     * Define a conversão automática de tipos dos atributos na leitura/escrita.
     *
     * @return array<string, string>
     */
    public function casts(): array
    {
        return [
            'id'            => 'int',
            'usuario_id'    => 'int',
            'dia_inteiro'   => 'bool',
            'data_inicio'   => 'datetime',
            'data_fim'      => 'datetime',
            'cadastrado_em' => 'datetime',
            'atualizado_em' => 'datetime',
            'deletado_em'   => 'datetime',
        ];
    }

    /* =====================================================================
     |  RELAÇÕES
     | ================================================================== */

    /**
     * Relação "pertence a" com o usuário responsável pelo compromisso.
     */
    public function usuario(): Relacao
    {
        return $this->belongsTo(UsuarioModel::class, 'usuario_id');
    }

    /* =====================================================================
     |  CICLO DE VIDA
     | ================================================================== */

    /**
     * Gancho do ciclo de vida executado antes de salvar: normaliza textos,
     * status, classificação, flag de dia inteiro e datas.
     */
    protected function saving(): void
    {
        $this->normalizarTextos();
        $this->normalizarStatus();
        $this->normalizarClassificacao();

        $this->dia_inteiro = $this->booleano($this->getAttribute('dia_inteiro') ?? false) ? 1 : 0;
        $this->normalizarDatas();
    }

    /**
     * Apara os campos de texto e converte strings vazias em null.
     */
    private function normalizarTextos(): void
    {
        $campos = [
            'titulo',
            'descricao',
            'cliente_nome',
            'cliente_email',
            'cliente_telefone',
            'local',
            'observacoes',
        ];

        foreach ($campos as $campo) {
            $valor = $this->getAttribute($campo);

            if (is_string($valor)) {
                $valor = trim($valor);
                $this->setAttribute($campo, $valor === '' ? null : $valor);
            }
        }
    }

    /**
     * Normaliza o status para minúsculas e garante um valor válido,
     * usando "agendado" como padrão quando o valor informado é inválido.
     */
    private function normalizarStatus(): void
    {
        $status = strtolower(trim((string) ($this->getAttribute('status') ?? 'agendado')));

        $this->setAttribute(
            'status',
            in_array($status, self::statusValidos(), true) ? $status : 'agendado'
        );
    }

    /**
     * Garante que `classificacao` esteja dentro do ENUM do banco.
     * Aceita o slug do Bootstrap 5 (primary, success, ...). Se vier um hex
     * legado, converte para a classificação equivalente quando possível.
     */
    private function normalizarClassificacao(): void
    {
        $valor = strtolower(trim((string) ($this->getAttribute('classificacao') ?? '')));

        if ($valor === '') {
            $this->setAttribute('classificacao', 'primary');
            return;
        }

        // Compatibilidade com dados antigos que ainda mandem hex.
        if (str_starts_with($valor, '#')) {
            $convertido = array_search($valor, self::CLASSIFICACAO_HEX, true);
            $this->setAttribute('classificacao', $convertido ?: 'primary');
            return;
        }

        $this->setAttribute(
            'classificacao',
            in_array($valor, self::CLASSIFICACOES, true) ? $valor : 'primary'
        );
    }

    /**
     * Converte início e fim para DATETIME do MySQL, ajusta o intervalo de
     * eventos de dia inteiro e corrige um fim anterior ao início.
     */
    private function normalizarDatas(): void
    {
        $inicio = $this->dataParaBanco($this->getAttribute('data_inicio'));
        $fim    = $this->dataParaBanco($this->getAttribute('data_fim'));

        if ($inicio === null || $fim === null) {
            return;
        }

        if ($this->dia_inteiro) {
            $inicio = substr($inicio, 0, 10) . ' 00:00:00';
            $fim    = substr($fim, 0, 10) . ' 23:59:59';
        }

        if ($fim < $inicio) {
            $fim = $inicio;
        }

        $this->setAttribute('data_inicio', $inicio);
        $this->setAttribute('data_fim', $fim);
    }

    /**
     * Interpreta valores vindos de formulário/JSON como booleano.
     */
    private function booleano(mixed $valor): bool
    {
        return in_array($valor, [true, 1, '1', 'true', 'on', 'sim'], true);
    }

    /**
     * Converte uma data do formulário, do FullCalendar ou do banco para o
     * formato DATETIME do MySQL.
     *
     * @return string|null
     */
    public function dataParaBanco(mixed $valor): ?string
    {
        if ($valor instanceof DateTimeInterface) {
            return $valor->format('Y-m-d H:i:s');
        }

        if (!is_string($valor)) {
            return null;
        }

        $valor = trim($valor);

        if ($valor === '') {
            return null;
        }

        $timestamp = strtotime($valor);

        return $timestamp === false ? null : date('Y-m-d H:i:s', $timestamp);
    }

    /* =====================================================================
     |  ESCOPO DE VISIBILIDADE
     | ================================================================== */

    /**
     * Verifica se o usuário tem permissão de administração (inclui super admin).
     */
    public function ehAdministrador(UsuarioModel $usuario): bool
    {
        return $usuario->isSuperAdmin() || $usuario->temNivel('administrador');
    }

    /**
     * Usuários que o ator pode selecionar como responsáveis.
     *
     * @return array<int, UsuarioModel>
     */
    public function usuariosVisiveis(UsuarioModel $usuario): array
    {
        if ($usuario->isSuperAdmin()) {
            return (new UsuarioModel())->buscarAtivos();
        }

        if ($this->ehAdministrador($usuario)) {
            return array_values(array_filter(
                (new UsuarioModel())->buscarAtivos(),
                fn(UsuarioModel $item) => !$item->isSuperAdmin()
            ));
        }

        $proprio = (new UsuarioModel())->buscarPorId((int) $usuario->id);

        return $proprio instanceof UsuarioModel ? [$proprio] : [$usuario];
    }

    /**
     * Retorna apenas os IDs dos usuários visíveis ao ator.
     *
     * @return int[]
     */
    public function idsUsuariosVisiveis(UsuarioModel $usuario): array
    {
        return array_values(array_filter(array_map(
            fn(UsuarioModel $item) => (int) $item->id,
            $this->usuariosVisiveis($usuario)
        )));
    }

    /**
     * Verifica se um ID de usuário está dentro do escopo permitido ao ator.
     */
    public function usuarioPermitido(UsuarioModel $usuario, int $usuarioId): bool
    {
        return $usuarioId > 0
            && in_array($usuarioId, $this->idsUsuariosVisiveis($usuario), true);
    }

    /**
     * Busca no banco os IDs dos usuários com o nível super_administrador.
     *
     * @return int[]
     */
    private function idsSuperAdmin(): array
    {
        $linhas = $this->queryRaw(
            'SELECT DISTINCT u.id
               FROM usuarios u
               INNER JOIN usuario_niveis un ON un.usuario_id = u.id
               INNER JOIN niveis_acesso n ON n.id = un.nivel_id
              WHERE n.slug = :nivel',
            ['nivel' => 'super_administrador'],
            true
        ) ?? [];

        return array_map(fn($linha) => (int) $linha->id, $linhas);
    }

    /**
     * Aplica ao query as regras de visibilidade por nível: super admin vê
     * tudo, administrador vê todos exceto super admins e demais perfis veem
     * apenas os próprios compromissos.
     */
    private function aplicarEscopoVisibilidade(
        self $query,
        ?UsuarioModel $usuario,
        int $usuarioFiltro = 0
    ): void {
        if (!$usuario) {
            return;
        }

        if ($usuario->isSuperAdmin()) {
            if ($usuarioFiltro > 0 && $this->usuarioPermitido($usuario, $usuarioFiltro)) {
                $query->where('agendas.usuario_id', $usuarioFiltro);
            }

            return;
        }

        if ($this->ehAdministrador($usuario)) {
            $superAdmins = $this->idsSuperAdmin();

            if (!empty($superAdmins)) {
                $query->whereNotIn('agendas.usuario_id', $superAdmins);
            }

            if ($usuarioFiltro > 0) {
                if ($this->usuarioPermitido($usuario, $usuarioFiltro)) {
                    $query->where('agendas.usuario_id', $usuarioFiltro);
                } else {
                    $query->whereRaw('1 = 0');
                }
            }

            return;
        }

        $query->where('agendas.usuario_id', (int) $usuario->id);
    }

    /* =====================================================================
     |  CONSULTAS
     | ================================================================== */

    /**
     * Busca um compromisso ativo pelo ID. Sem usuário, não aplica escopo.
     */
    public function buscarPorId(int $id): ?AgendaModel
    {
        return $this->newQuery()
            ->with('usuario')
            ->where('agendas.id', $id)
            ->whereNull('agendas.deletado_em')
            ->first();
    }

    /**
     * Busca um compromisso aplicando o escopo do usuário informado.
     */
    public function buscarPorIdVisivel(int $id, ?UsuarioModel $usuario, bool $incluirDeletado = false): ?AgendaModel
    {
        $query = $this->newQuery()->with('usuario')->where('agendas.id', $id);

        if (!$incluirDeletado) {
            $query->whereNull('agendas.deletado_em');
        }

        $this->aplicarEscopoVisibilidade($query, $usuario);

        return $query->first();
    }

    /**
     * Lista os compromissos com os filtros usados pela tela e pelo calendário.
     *
     * Filtros aceitos:
     * - busca: procura em título, cliente e local;
     * - status: agendado|confirmado|concluido|cancelado;
     * - classificacao: primary|secondary|success|danger|warning|info|light|dark;
     * - usuario_id: responsável;
     * - periodo_inicio / periodo_fim: intervalo do calendário.
     */
    public function buscarTodos(array $filtros = [], ?UsuarioModel $usuario = null): array
    {
        $query = $this->newQuery()
            ->with('usuario')
            ->whereNull('agendas.deletado_em');

        $this->aplicarEscopoVisibilidade($query, $usuario, (int) ($filtros['usuario_id'] ?? 0));

        $busca = trim((string) ($filtros['busca'] ?? ''));

        if ($busca !== '') {
            $like = '%' . $busca . '%';

            $query->whereRaw(
                '(agendas.titulo LIKE :busca_titulo'
                    . ' OR agendas.cliente_nome LIKE :busca_cliente'
                    . ' OR agendas.local LIKE :busca_local)',
                [
                    'busca_titulo'  => $like,
                    'busca_cliente' => $like,
                    'busca_local'   => $like,
                ]
            );
        }

        $status = trim((string) ($filtros['status'] ?? ''));

        if (in_array($status, self::statusValidos(), true)) {
            $query->where('agendas.status', $status);
        }

        $classificacao = strtolower(trim((string) ($filtros['classificacao'] ?? '')));

        if (in_array($classificacao, self::CLASSIFICACOES, true)) {
            $query->where('agendas.classificacao', $classificacao);
        }

        $inicio = $this->dataParaBanco($filtros['periodo_inicio'] ?? null);
        $fim    = $this->dataParaBanco($filtros['periodo_fim'] ?? null);

        if ($inicio !== null && $fim !== null) {
            $query->whereRaw(
                'agendas.data_inicio < :periodo_fim AND agendas.data_fim >= :periodo_inicio',
                [
                    'periodo_fim'    => $fim,
                    'periodo_inicio' => $inicio,
                ]
            );
        }

        return $query->orderBy('agendas.data_inicio', 'ASC')->get();
    }

    /**
     * Converte os compromissos para o formato esperado pelo FullCalendar.
     */
    public function eventosParaCalendario(
        array $filtros = [],
        ?UsuarioModel $usuario = null,
        string $baseUrlDetalhes = '/admin/agenda/detalhes/'
    ): array {
        $eventos = [];

        foreach ($this->buscarTodos($filtros, $usuario) as $agenda) {
            $inicio = $agenda->data_inicio;
            $fim    = $agenda->data_fim;

            $inicioIso = $inicio instanceof DateTimeInterface
                ? $inicio->format(DATE_ATOM)
                : date(DATE_ATOM, strtotime((string) $inicio));

            $fimIso = $fim instanceof DateTimeInterface
                ? $fim->format(DATE_ATOM)
                : date(DATE_ATOM, strtotime((string) $fim));

            $classificacao = (string) ($agenda->classificacao ?: 'primary');
            $hex           = self::hexDaClassificacao($classificacao);
            $texto         = in_array($classificacao, self::CLASSIFICACOES_TEXTO_ESCURO, true)
                ? '#212529'
                : '#ffffff';

            $eventos[] = [
                'id'              => (int) $agenda->id,
                'title'           => (string) $agenda->titulo,
                'start'           => $inicioIso,
                'end'             => $fimIso,
                'allDay'          => (bool) $agenda->dia_inteiro,
                'backgroundColor' => $hex,
                'borderColor'     => $hex,
                'textColor'       => $texto,
                'classNames'      => ['agenda-evento', 'bg-' . $classificacao],
                'extendedProps'   => [
                    'status'        => (string) $agenda->status,
                    'classificacao' => $classificacao,
                    'cliente'       => (string) ($agenda->cliente_nome ?? ''),
                    'local'         => (string) ($agenda->local ?? ''),
                    'responsavel'   => (string) ($agenda->usuario?->nome ?? ''),
                    'url'           => Helpers::url($baseUrlDetalhes . $agenda->id),
                ],
            ];
        }

        return $eventos;
    }

    /**
     * Retorna os compromissos da lixeira, respeitando o escopo do usuário.
     */
    public function buscarDeletadas(?UsuarioModel $usuario = null): array
    {
        $query = $this->newQuery()
            ->with('usuario')
            ->whereNotNull('agendas.deletado_em');

        $this->aplicarEscopoVisibilidade($query, $usuario);

        return $query->orderBy('agendas.deletado_em', 'DESC')->get();
    }

    /**
     * Retorna a contagem de compromissos por status para os cards do topo.
     */
    public function contarPorStatus(?UsuarioModel $usuario = null): array
    {
        $contagem = array_fill_keys(self::statusValidos(), 0);

        foreach ($this->buscarTodos([], $usuario) as $agenda) {
            $slug = (string) ($agenda->status ?? '');

            if (array_key_exists($slug, $contagem)) {
                $contagem[$slug]++;
            }
        }

        return $contagem;
    }

    /* =====================================================================
     |  SOFT DELETE
     | ================================================================== */

    /**
     * Realiza soft delete preenchendo `deletado_em` no compromisso visível.
     */
    public function moverParaLixeira(int $id, ?UsuarioModel $usuario = null): bool
    {
        $agenda = $this->buscarPorIdVisivel($id, $usuario);

        if (!$agenda) {
            return false;
        }

        $agenda->deletado_em = date('Y-m-d H:i:s');

        return $agenda->salvar();
    }

    /**
     * Restaura um compromisso da lixeira limpando `deletado_em`.
     */
    public function restaurar(int $id, ?UsuarioModel $usuario = null): bool
    {
        $agenda = $this->buscarPorIdVisivel($id, $usuario, true);

        if (!$agenda) {
            return false;
        }

        $agenda->deletado_em = null;

        return $agenda->salvar();
    }

    /**
     * Exclui definitivamente um compromisso, inclusive da lixeira.
     */
    public function excluirPermanente(int $id, ?UsuarioModel $usuario = null): bool
    {
        $agenda = $this->buscarPorIdVisivel($id, $usuario, true);

        if (!$agenda) {
            return false;
        }

        return $agenda->deletar();
    }

    /**
     * Atualiza o período de um evento após arrastar/redimensionar no calendário.
     */
    public function atualizarPeriodo(
        int $id,
        string $inicio,
        string $fim,
        bool $diaInteiro = false,
        ?UsuarioModel $usuario = null
    ): bool {
        $agenda = $this->buscarPorIdVisivel($id, $usuario);

        if (!$agenda) {
            return false;
        }

        $inicioBanco = $this->dataParaBanco($inicio);
        $fimBanco    = $this->dataParaBanco($fim);

        if ($inicioBanco === null || $fimBanco === null) {
            return false;
        }

        if ($diaInteiro) {
            $inicioBanco = substr($inicioBanco, 0, 10) . ' 00:00:00';

            // O FullCalendar envia o término de eventos de dia inteiro como
            // exclusivo (00:00 do dia seguinte). Convertemos para a data final
            // inclusiva usada pelo banco.
            if (substr($fimBanco, 11) === '00:00:00' && $fimBanco > $inicioBanco) {
                $fimBanco = date('Y-m-d 23:59:59', strtotime(substr($fimBanco, 0, 10) . ' -1 day'));
            } else {
                $fimBanco = substr($fimBanco, 0, 10) . ' 23:59:59';
            }
        }

        $agenda->data_inicio = $inicioBanco;
        $agenda->data_fim    = $fimBanco;
        $agenda->dia_inteiro = $diaInteiro ? 1 : 0;

        return $agenda->salvar();
    }

    /* =====================================================================
     |  RÓTULOS E FORMATAÇÃO
     | ================================================================== */

    /**
     * Status válidos — espelham o ENUM da tabela `agendas`.
     *
     * @return string[]
     */
    public static function statusValidos(): array
    {
        return ['agendado', 'confirmado', 'concluido', 'cancelado'];
    }

    /**
     * Rótulos legíveis para os status, usados na interface.
     *
     * @return array<string, string>
     */
    public static function rotulosStatus(): array
    {
        return [
            'agendado'    => 'Agendado',
            'confirmado'  => 'Confirmado',
            'concluido'   => 'Concluído',
            'cancelado'   => 'Cancelado',
        ];
    }

    /**
     * Rótulos legíveis para as classificações, usados na interface.
     *
     * @return array<string, string>
     */
    public static function rotulosClassificacao(): array
    {
        return [
            'primary'   => 'Primária (azul)',
            'secondary' => 'Secundária (cinza)',
            'success'   => 'Sucesso (verde)',
            'danger'    => 'Perigo (vermelho)',
            'warning'   => 'Aviso (amarelo)',
            'info'      => 'Informação (ciano)',
            'light'     => 'Clara (cinza claro)',
            'dark'      => 'Escura (preto)',
        ];
    }

    /**
     * Hex correspondente a uma classificação do Bootstrap 5.
     */
    public static function hexDaClassificacao(string $classificacao): string
    {
        return self::CLASSIFICACAO_HEX[$classificacao] ?? self::CLASSIFICACAO_HEX['primary'];
    }

    /**
     * Formata uma data para exibição; retorna string vazia se nula/vazia.
     */
    public function formatarData(mixed $data, string $formato = 'd/m/Y H:i'): string
    {
        if ($data === null || $data === '') {
            return '';
        }
        $objeto = $data instanceof DateTimeInterface ? $data : $this->asDateTime($data);
        return $objeto ? $objeto->format($formato) : '';
    }

    /**
     * Monta a descrição legível do período, tratando dias inteiros e
     * compromissos que começam e terminam no mesmo dia.
     */
    public function formatarPeriodo(): string
    {
        $inicio = $this->asDateTime($this->getAttribute('data_inicio'));
        $fim    = $this->asDateTime($this->getAttribute('data_fim'));

        if (!$inicio || !$fim) {
            return '-';
        }

        if ($this->dia_inteiro) {
            if ($inicio->format('Y-m-d') === $fim->format('Y-m-d')) {
                return $inicio->format('d/m/Y') . ' (dia inteiro)';
            }

            return $inicio->format('d/m/Y') . ' até ' . $fim->format('d/m/Y') . ' (dia inteiro)';
        }

        if ($inicio->format('Y-m-d') === $fim->format('Y-m-d')) {
            return $inicio->format('d/m/Y H:i') . ' às ' . $fim->format('H:i');
        }

        return $inicio->format('d/m/Y H:i') . ' até ' . $fim->format('d/m/Y H:i');
    }
}
