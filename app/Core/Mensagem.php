<?php

namespace App\Core;


class Mensagem
{
    private string|null $texto;
    private string|null $css;
    private bool $js = false;
    private string $posicao = 'top center';


    /**
     * Retorna o conteúdo da mensagem
     *
     * @return string
     */
    public function __toString()
    {
        return $this->renderizar();
    }


    /**
     * Define a mensagem como primaria
     *
     * @param string $mensagem
     * @return Mensagem
     */
    public function primaria(string $mensagem): Mensagem
    {
        $this->css = 'alert alert-primary';
        $this->texto = $this->filtrar($mensagem);
        return $this;
    }

    /**
     * Define a mensagem como secundaria
     *
     * @param string $mensagem
     * @return Mensagem
     */
    public function secundaria(string $mensagem): Mensagem
    {
        $this->css = 'alert alert-secondary';
        $this->texto = $this->filtrar($mensagem);
        return $this;
    }

    /**
     * Define a mensagem como sucesso
     *
     * @param string $mensagem
     * @return Mensagem
     */
    public function sucesso(string $mensagem): Mensagem
    {
        $this->css = 'alert alert-success';
        $this->texto = $this->filtrar($mensagem);
        return $this;
    }

    /**
     * Define a mensagem como erro
     *
     * @param string $mensagem
     * @return Mensagem
     */
    public function erro(string $mensagem): Mensagem
    {
        $this->css = 'alert alert-danger';
        $this->texto = $this->filtrar($mensagem);
        return $this;
    }

    /**
     * Define a mensagem como aviso
     *
     * @param string $mensagem
     * @return Mensagem
     */
    public function aviso(string $mensagem): Mensagem
    {
        $this->css = 'alert alert-warning';
        $this->texto = $this->filtrar($mensagem);
        return $this;
    }

    /**
     * Define a mensagem como informação
     *
     * @param string $mensagem
     * @return Mensagem
     */
    public function informacao(string $mensagem): Mensagem
    {
        $this->css = 'alert alert-info';
        $this->texto = $this->filtrar($mensagem);
        return $this;
    }

    /**
     * Define a mensagem como light
     *
     * @param string $mensagem
     * @return Mensagem
     */
    public function light(string $mensagem): Mensagem
    {
        $this->css = 'alert alert-light';
        $this->texto = $this->filtrar($mensagem);
        return $this;
    }

    /**
     * Define a mensagem como dark
     *
     * @param string $mensagem
     * @return  Mensagem
     */
    public function dark(string $mensagem): Mensagem
    {
        $this->css = 'alert alert-dark';
        $this->texto = $this->filtrar($mensagem);
        return $this;
    }



    /**
     * Define a mensagem para ser exibida como um toast do Bootstrap 5.
     *
     * Por padrão o toast é exibido no topo ao centro.
     * Para mudar a posição, informe uma string com uma das opções:
     * "top left", "top center", "top right", "top full",
     * "bottom left", "bottom center", "bottom right", "bottom full".
     *
     * @param string|null $posicao Posição do toast (ex.: "bottom right")
     * @return Mensagem
     */
    public function mensagemJS(?string $posicao = null): Mensagem
    {
        $this->js = true;

        if ($posicao !== null && trim($posicao) !== '') {
            $this->posicao = $posicao;
        }

        return $this;
    }

    /**
     * Verifica se a mensagem deve ser exibida como toast do Bootstrap 5
     *
     * @return bool
     */
    public function ehMensagemJS(): bool
    {
        return $this->js;
    }

    /**
     * Método para renderizar a mensagem
     *
     * @return string
     */
    public function renderizar(): string
    {
        if ($this->js) {
            return $this->renderizarToastBootstrap();
        }

           return "<div class='{$this->css} alert-dismissible fade show'>{$this->texto}<button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button></div>";
    }

    /**
     * Renderiza a mensagem como um toast do Bootstrap 5.
     *
     * Como o JavaScript do Bootstrap é carregado no final das páginas,
     * aqui apenas enfileiramos os dados do toast no window.__toastsJS.
     * A exibição acontece no final de cada layout, após o Bootstrap carregar.
     *
     * @return string
     */
    private function renderizarToastBootstrap(): string
    {
        $dados = [
            'texto'     => $this->texto,
            'cor'       => $this->corBootstrap(),
            'claro'     => $this->corClara($this->css),
            'titulo'    => $this->tituloBootstrap(),
            'icone'     => $this->iconeBootstrap(),
            'subtitulo' => 'Agora',
            'delay'     => 3000,
            'container' => $this->classeContainer($this->posicao),
            'cheio'     => $this->ehPosicaoCheia($this->posicao),
        ];

        $json = json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return "<script>window.__toastsJS = window.__toastsJS || []; window.__toastsJS.push({$json});</script>";
    }

    /**
     * Retorna as classes CSS do container do toast de acordo com a posição.
     *
     * @param string $posicao
     * @return string
     */
    private function classeContainer(string $posicao): string
    {
        $mapa = [
            'top left'      => 'toast-container position-fixed top-0 start-0 p-3',
            'top center'    => 'toast-container position-fixed top-0 start-50 translate-middle-x p-3',
            'top right'     => 'toast-container position-fixed top-0 end-0 p-3',
            'top full'      => 'toast-container position-fixed top-0 start-0 end-0 p-3',
            'bottom left'   => 'toast-container position-fixed bottom-0 start-0 p-3',
            'bottom center' => 'toast-container position-fixed bottom-0 start-50 translate-middle-x p-3',
            'bottom right'  => 'toast-container position-fixed bottom-0 end-0 p-3',
            'bottom full'   => 'toast-container position-fixed bottom-0 start-0 end-0 p-3',
        ];

        $posicao = strtolower(trim($posicao));

        return $mapa[$posicao] ?? $mapa['top center'];
    }

    /**
     * Verifica se a posição é "full" (largura total da tela)
     *
     * @param string $posicao
     * @return bool
     */
    private function ehPosicaoCheia(string $posicao): bool
    {
        return str_contains(strtolower($posicao), 'full');
    }

    /**
     * Retorna o título exibido no cabeçalho do toast de acordo
     * com o tipo (classe CSS) da mensagem.
     *
     * @return string
     */
    private function tituloBootstrap(): string
    {
        $titulos = [
            'alert alert-primary'   => 'Atenção',
            'alert alert-secondary' => 'Aviso',
            'alert alert-success'   => 'Sucesso',
            'alert alert-danger'    => 'Erro',
            'alert alert-warning'   => 'Aviso',
            'alert alert-info'      => 'Informação',
            'alert alert-light'     => 'Notificação',
            'alert alert-dark'      => 'Notificação',
        ];

        return $titulos[$this->css] ?? 'Notificação';
    }

    /**
     * Retorna o ícone do Font Awesome exibido no cabeçalho do toast
     * de acordo com o tipo (classe CSS) da mensagem.
     *
     * @return string
     */
    private function iconeBootstrap(): string
    {
        $icones = [
            'alert alert-primary'   => 'fas fa-bell',
            'alert alert-secondary' => 'fas fa-circle-info',
            'alert alert-success'   => 'fas fa-circle-check',
            'alert alert-danger'    => 'fas fa-circle-xmark',
            'alert alert-warning'   => 'fas fa-triangle-exclamation',
            'alert alert-info'      => 'fas fa-circle-info',
            'alert alert-light'     => 'fas fa-bell',
            'alert alert-dark'      => 'fas fa-bell',
        ];

        return $icones[$this->css] ?? 'fas fa-circle-info';
    }

    /**
     * Verifica se a cor do toast é clara (o que exige o botão de fechar padrão)
     *
     * @param string $css
     * @return bool
     */
    private function corClara(string $css): bool
    {
        return in_array($css, [
            'alert alert-warning',
            'alert alert-info',
            'alert alert-light',
        ], true);
    }

    /**
     * Retorna a cor do toast do Bootstrap 5 de acordo
     * com o tipo (classe CSS) da mensagem.
     *
     * @return string
     */
    private function corBootstrap(): string
    {
        $cores = [
            'alert alert-primary'   => 'text-bg-primary',
            'alert alert-secondary' => 'text-bg-secondary',
            'alert alert-success'   => 'text-bg-success',
            'alert alert-danger'    => 'text-bg-danger',
            'alert alert-warning'   => 'text-bg-warning',
            'alert alert-info'      => 'text-bg-info',
            'alert alert-light'     => 'text-bg-light',
            'alert alert-dark'      => 'text-bg-dark',
        ];

        return $cores[$this->css] ?? 'text-bg-primary';
    }

    /**
     * Método para limpar todas as mensagens
     * @return void
     */
    public function flash(): void
    {
        (new Sessao())->criar('flash', $this);
    }

    /**
     * Filtra a mensagem de caractéres especiais
     *
     * @param string $mensagem
     * @return string
     */
    private function filtrar(string $mensagem): string
    {
        return filter_var($mensagem, FILTER_SANITIZE_SPECIAL_CHARS);
    }
}
