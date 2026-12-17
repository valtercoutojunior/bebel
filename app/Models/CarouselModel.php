<?php

namespace App\Models;

use App\Database\Model;
use DateTimeInterface;

/**
 * Model da tabela de carousels (banner rotativo da home).
 *
 * Segue o mesmo padrão de um model do Laravel: aqui ficam apenas os
 * metadados (tabela, campos preenchíveis, casts, escopos de consulta e a
 * reordenação). Todo o SQL é montado e executado pela classe App\Database\Model.
 *
 * Uso no controller:
 *
 *     // listagem já ordenada
 *     $carousels = (new CarouselModel())->todosOrdenados();
 *
 *     // criação (o upload gera o caminho que entra em "imagem")
 *     $carousel = (new CarouselModel())->fill($dados + ['imagem' => $caminho])->save();
 *
 *     // edição
 *     $carousel = (new CarouselModel())->find($id);
 *     $carousel->fill($dados)->save();
 *
 *     // reordenação
 *     (new CarouselModel())->moverAcima($id);
 *
 *     // site: apenas os carousels visíveis no momento
 *     $carousels = (new CarouselModel())->ativosParaExibicao();
 */
class CarouselModel extends Model
{
    /**
     * Tabela utilizada pelo model.
     */
    protected string $tabela = 'carousels';

    /**
     * Chave primária da tabela.
     */
    protected string $chavePrimaria = 'id';

    /**
     * Campos que podem ser preenchidos em massa (atribuição em massa).
     *
     * `id`, `cadastrado_em` e `atualizado_em` ficam de fora de propósito.
     */
    protected ?array $fillable = [
        'titulo',
        'mostrar_titulo',
        'titulo_cor',
        'titulo_posicao',
        'subtitulo',
        'mostrar_subtitulo',
        'subtitulo_cor',
        'subtitulo_posicao',
        'descricao',
        'imagem',
        'url',
        'ordem',
        'status',
        'inicio_publicacao',
        'fim_publicacao',
        'botao',
        'mostrar_botao',
        'botao_cor',
        'botao_posicao',
    ];

    /* ---------------------------------------------------------------------
     |  Casts
     | -------------------------------------------------------------------- */

    /**
     * Conversão automática dos tipos das colunas.
     *
     * Os switches viram booleanos (útil nos `if` das views) e as janelas de
     * publicação viram DateTimeImmutable, aceitando string na atribuição.
     *
     * @return array<string, string>
     */
    public function casts(): array
    {
        return [
            'id'                 => 'int',
            'ordem'              => 'int',
            'mostrar_titulo'     => 'bool',
            'mostrar_subtitulo'  => 'bool',
            'mostrar_botao'      => 'bool',
            'inicio_publicacao'  => 'datetime',
            'fim_publicacao'     => 'datetime',
            'cadastrado_em'      => 'datetime',
            'atualizado_em'      => 'datetime',
            'deletado_em'        => 'datetime',
        ];
    }

    /* ---------------------------------------------------------------------
     |  Ciclo de vida
     | -------------------------------------------------------------------- */

    /**
     * Executado antes de salvar (evento saving do Laravel).
     *
     * Normaliza o que vem do formulário: status válido, ordem positiva e
     * ordem automática nos carousels novos.
     */
    protected function saving(): void
    {
        $this->normalizarTextos();
        $this->normalizarStatus();
        $this->normalizarOrdem();
    }

    /**
     * Espaços em branco viram null (para os campos opcionais do banco).
     */
    private function normalizarTextos(): void
    {
        foreach (['titulo', 'subtitulo', 'descricao', 'url', 'botao', 'imagem'] as $campo) {
            $valor = $this->getAttribute($campo);

            if (is_string($valor)) {
                $valor = trim($valor);
                $this->setAttribute($campo, $valor === '' ? null : $valor);
            }
        }
    }

    /**
     * Garante que o status seja um dos valores aceitos pelo ENUM da tabela.
     */
    private function normalizarStatus(): void
    {
        $status = (string) ($this->status ?? 'ativo');

        $this->status = in_array($status, ['ativo', 'inativo'], true) ? $status : 'ativo';
    }

    /**
     * A ordem começa em 1 e, em carousels novos, é atribuída automaticamente
     * quando o formulário não informar um valor.
     */
    private function normalizarOrdem(): void
    {
        $ordem = (int) ($this->ordem ?? 0);

        if (!$this->existe && $ordem < 1) {
            $this->ordem = $this->proximaOrdem();
            return;
        }

        if ($ordem < 1) {
            $this->ordem = 1;
        }
    }

    /* ---------------------------------------------------------------------
     |  Consultas
     | -------------------------------------------------------------------- */

    /**
     * Todos os carousels na ordem de exibição (o que o admin usa).
     *
     * @return array<int, CarouselModel>
     */
    public function todosOrdenados(): array
    {
        return $this->newQuery()
            ->orderBy('ordem', 'ASC')
            ->orderBy('id', 'ASC')
            ->get();
    }

    /**
     * Total de carousels cadastrados.
     */
    public function totalCarousels(): int
    {
        return $this->newQuery()->count();
    }

    /**
     * Retorna a próxima ordem disponível (maior ordem atual + 1).
     */
    public function proximaOrdem(): int
    {
        $ultimo = $this->newQuery()
            ->orderBy('ordem', 'DESC')
            ->orderBy('id', 'DESC')
            ->first();

        return $ultimo ? ((int) $ultimo->ordem + 1) : 1;
    }

    /**
     * Carousels ativos que podem ser exibidos na home: tem imagem, status
     * ativo e está dentro da janela de publicação.
     *
     * @return array<int, CarouselModel>
     */
    public function ativosParaExibicao(): array
    {
        return $this->newQuery()
            ->whereNull('deletado_em')
            ->where('status', 'ativo')
            ->whereNotNull('imagem')
            ->where('imagem', '!=', '')
            ->whereRaw('(inicio_publicacao IS NULL OR inicio_publicacao <= NOW())')
            ->whereRaw('(fim_publicacao IS NULL OR fim_publicacao >= NOW())')
            ->orderBy('ordem', 'ASC')
            ->orderBy('id', 'ASC')
            ->get();
    }

    /**
     * Nome antigo de ativosParaExibicao(), mantido para o SiteController.
     *
     * @return array<int, CarouselModel>
     */
    public function buscarCarousel(): array
    {
        return $this->ativosParaExibicao();
    }

    /**
     * Buscar o vizinho de uma posição (ordemAnterior / ordemSeguinte).
     */
    public function buscarVizinho(int $ordem, string $sentido = 'proximo'): ?CarouselModel
    {
        $sentido = strtolower(trim($sentido)) === 'anterior' ? 'anterior' : 'proximo';

        return $this->newQuery()
            ->where('ordem', $sentido === 'anterior' ? '<' : '>', $ordem)
            ->orderBy('ordem', $sentido === 'anterior' ? 'DESC' : 'ASC')
            ->first();
    }

    /* ---------------------------------------------------------------------
     |  Ordenação
     | -------------------------------------------------------------------- */

    /**
     * Move um carousel para a posição informada, reordenando os demais.
     *
     * @param int $id        Id do carousel que muda de lugar.
     * @param int $novaOrdem Posição final (1 = primeiro). É ajustada ao intervalo válido.
     *
     * @return bool
     */
    public function moverPara(int $id, int $novaOrdem): bool
    {
        $carousels = $this->todosOrdenados();

        if (empty($carousels)) {
            return false;
        }

        $posicaoAtual = $this->posicaoNaLista($carousels, $id);

        if ($posicaoAtual === null) {
            return false;
        }

        $novaPosicao = max(1, min($novaOrdem, count($carousels)));

        if ($novaPosicao === $posicaoAtual) {
            return true;
        }

        // Tira da posição antiga e insere na nova
        $item = array_splice($carousels, $posicaoAtual - 1, 1)[0];
        array_splice($carousels, $novaPosicao - 1, 0, [$item]);

        return $this->aplicarOrdem($carousels);
    }

    /**
     * Sobe o carousel uma posição (troca com o anterior).
     */
    public function moverAcima(int $id): bool
    {
        $posicao = $this->posicaoNaLista($this->todosOrdenados(), $id);

        if (is_null($posicao) || $posicao <= 1) {
            return false;
        }

        return $this->moverPara($id, $posicao - 1);
    }

    /**
     * Desce o carousel uma posição (troca com o próximo).
     */
    public function moverAbaixo(int $id): bool
    {
        $carousels = $this->todosOrdenados();
        $posicao   = $this->posicaoNaLista($carousels, $id);

        if (is_null($posicao) || $posicao >= count($carousels)) {
            return false;
        }

        return $this->moverPara($id, $posicao + 1);
    }

    /**
     * Reordena os demais carousels quando um carousel muda de posição.
     *
     * @param int $novaOrdem   Posição final informada no formulário.
     * @param int $antigaOrdem Posição que o carousel ocupava antes.
     * @param int $idIgnorado  Id do carousel que já está na nova posição.
     */
    public function reordenar(int $novaOrdem, int $antigaOrdem, int $idIgnorado): void
    {
        if ($novaOrdem === $antigaOrdem) {
            return;
        }

        $this->moverPara($idIgnorado, $novaOrdem);
    }

    /**
     * Compacta a sequência de ordens após uma exclusão, eliminando lacunas.
     */
    public function compactarOrdem(): void
    {
        $this->aplicarOrdem($this->todosOrdenados());
    }

    /**
     * Grava a ordem sequencial (1, 2, 3...) na lista informada.
     *
     * @param array<int, CarouselModel> $carousels
     */
    private function aplicarOrdem(array $carousels): bool
    {
        $posicao = 1;
        $sucesso = true;

        foreach ($carousels as $carousel) {
            if ((int) $carousel->ordem !== $posicao) {
                $carousel->ordem = $posicao;
                $sucesso        = $carousel->save() && $sucesso;
            }

            $posicao++;
        }

        return $sucesso;
    }

    /**
     * Descobre a posição (1..n) de um carousel na lista informada.
     *
     * @param array<int, CarouselModel> $carousels
     */
    private function posicaoNaLista(array $carousels, int $id): ?int
    {
        foreach ($carousels as $posicao => $carousel) {
            if ((int) $carousel->id === $id) {
                return $posicao + 1;
            }
        }

        return null;
    }

    /* ---------------------------------------------------------------------
     |  Accessors
     | -------------------------------------------------------------------- */

    /**
     * URL pública da imagem do carousel.
     */
    public function getImagemUrl(): ?string
    {
        $imagem = (string) ($this->imagem ?? '');

        if ($imagem === '') {
            return null;
        }

        if (preg_match('#^https?://#i', $imagem) === 1) {
            return $imagem;
        }

        return '/' . ltrim($imagem, '/');
    }

    /**
     * Informa se o carousel pode aparecer na home agora (sem consultar o banco).
     */
    public function visivelNaHome(): bool
    {
        if ($this->status !== 'ativo' || (string) ($this->imagem ?? '') === '') {
            return false;
        }

        $agora    = new \DateTimeImmutable();
        $inicio   = $this->inicio_publicacao;
        $fim      = $this->fim_publicacao;

        if ($inicio instanceof DateTimeInterface && $inicio > $agora) {
            return false;
        }

        if ($fim instanceof DateTimeInterface && $fim < $agora) {
            return false;
        }

        return true;
    }

    /**
     * Resumo da agendamento usado nos cards do admin.
     */
    public function getAgendamentoResumido(): string
    {
        $inicio = $this->inicio_publicacao;
        $fim    = $this->fim_publicacao;

        if (!$inicio && !$fim) {
            return 'Sempre visível';
        }

        if ($inicio && !$fim) {
            return 'A partir de ' . $this->formatarData($inicio);
        }

        if (!$inicio && $fim) {
            return 'Até ' . $this->formatarData($fim);
        }

        return $this->formatarData($inicio) . ' até ' . $this->formatarData($fim);
    }

    /**
     * Data de cadastro formatada em pt-BR (ex.: 01/03/2026 23:45:35).
     */
    public function getCadastradoEmFormatado(): ?string
    {
        return $this->formatarData($this->cadastrado_em);
    }

    /**
     * Data de atualização formatada em pt-BR.
     */
    public function getAtualizadoEmFormatado(): ?string
    {
        return $this->formatarData($this->atualizado_em);
    }

    /**
     * Formata uma data (string ou DateTimeInterface) em pt-BR.
     *
     * @param DateTimeInterface|string|null $data
     */
    public function formatarData($data, string $formato = 'd/m/Y H:i'): ?string
    {
        if ($data === null || $data === '') {
            return null;
        }

        $objeto = $data instanceof DateTimeInterface ? $data : $this->asDateTime($data);

        return $objeto ? $objeto->format($formato) : null;
    }
}