<?php

namespace App\Models;

use App\Database\Model;

/**
 * Model da tabela de contatos.
 *
 * Segue o padrão Laravel: declara propriedades, casts e escopos.
 */
class ContatoModel extends Model
{
    /**
     * Tabela utilizada pelo model.
     */
    protected string $tabela = 'contatos';

    /**
     * Chave primária da tabela.
     */
    protected string $chavePrimaria = 'id';

    /**
     * Campos que podem ser preenchidos em massa.
     */
    protected ?array $fillable = [
        'nome',
        'email',
        'telefone',
        'assunto',
        'mensagem',
        'lido',
    ];

    /**
     * Conversão automática dos tipos das colunas.
     */
    public function casts(): array
    {
        return [
            'id'            => 'int',
            'nome'          => 'string',
            'email'         => 'string',
            'telefone'      => 'string',
            'assunto'       => 'string',
            'mensagem'      => 'string',
            'lido'          => 'bool',
            'cadastrado_em' => 'datetime',
        ];
    }

    /**
     * Executado antes de salvar.
     */
    protected function saving(): void
    {
        $this->normalizarTextos();
    }

    /**
     * Normaliza os campos de texto.
     */
    private function normalizarTextos(): void
    {
        foreach (['nome', 'email', 'telefone', 'assunto', 'mensagem'] as $campo) {
            $valor = $this->getAttribute($campo);
            if (is_string($valor)) {
                $valor = trim($valor);
                $this->setAttribute($campo, $valor === '' ? null : $valor);
            }
        }
    }

    /**
     * Retorna todas as mensagens de contato, das mais recentes para as mais antigas.
     *
     * @return array<int, ContatoModel>
     */
    public function buscarOrdenados(): array
    {
        return $this->newQuery()->orderBy('cadastrado_em', 'DESC')->orderBy('id', 'DESC')->get();
    }

    /**
     * Total de mensagens ainda não lidas.
     */
    public function naoLidos(): int
    {
        return $this->newQuery()->where('lido', 0)->count();
    }

    /**
     * Marca uma mensagem como lida.
     */
    public function marcarComoLido(int $id): bool
    {
        $contato = $this->newQuery()->find($id);

        if (!$contato) {
            return false;
        }

        $contato->lido = 1;

        return $contato->salvar();
    }

    public function buscarRecentesParaTopbar(int $limite = 5): array
    {
        return $this->newQuery()
            ->where('lido', 0)
            ->orderBy('cadastrado_em', 'DESC')
            ->orderBy('id', 'DESC')
            ->limit($limite)
            ->get();
    }

    public function marcarTodasComoLidas(): int
    {
        $contatos = $this->newQuery()->where('lido', 0)->get();
        $total    = 0;

        foreach ($contatos as $contato) {
            $contato->lido = 1;
            if ($contato->salvar()) {
                $total++;
            }
        }

        return $total;
    }
}
