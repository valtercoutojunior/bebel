<?php

namespace App\Controllers\Admin;

use App\Bibliotecas\Upload;
use App\Core\Auditoria;
use App\Core\FormErros;
use App\Core\Helpers;
use App\Models\CarouselModel;
use App\Requests\CarouselRequest;

class CarouselController extends AdminController
{
    /**
     * Diretório relativo (a partir da raiz do projeto) onde os carousels ficam salvos.
     */
    private const DIRETORIO_UPLOADS = '/uploads/carousels';

    /**
     * Lista todos os carousels ordenados pela ordem de exibição
     *
     * @return void
     */
    public function index(): void
    {
        $this->exigirPermissao('carousels_index', '/admin/dashboard');

        $carousels = (new CarouselModel())->todosOrdenados();

        echo $this->template->renderizar('carousels/index.html', [
            'titulo'       => 'Carousels do blog' . env('APP_NAME', ''),
            'subtitulo'    => 'Gerenciar carousels do blog',
            'carousels'    => $carousels,
            'estatisticas' => $this->estatisticas($carousels),
        ]);
    }

    /**
     * Exibe o formulário de cadastro de carousel.
     * A ordem é calculada automaticamente como próximo número disponível.
     *
     * @return void
     */
    public function cadastrar(): void
    {
        $this->exigirPermissao('carousels_cadastrar', '/admin/carousels');

        echo $this->template->renderizar('carousels/formulario.html', [
            'titulo'            => 'Novo Carousel',
            'subtitulo'         => 'Novo carousel do blog',
            'proximaOrdem'      => (new CarouselModel())->proximaOrdem(),
            'totalCarousels'    => (new CarouselModel())->totalCarousels(),
        ]);
    }

    /**
     * Processa e armazena o cadastro de um carousel.
     * Se a ordem não for informada, usa a próxima disponível automaticamente.
     *
     * @param CarouselRequest $request
     * @return void
     */
    public function armazenar(CarouselRequest $request): void
    {
        $this->exigirPermissao('carousels_cadastrar', '/admin/carousels');

        $caminhoImagem = $this->processarUploadImagem($request->file('imagem'));

        if (!$caminhoImagem) {
            FormErros::guardar([], $request->todas());
            Helpers::redirecionar('/admin/carousel/cadastrar');
            return;
        }

        $carousel = new CarouselModel();

        // O upload entra no mass assignment junto com os campos validados
        $carousel->fill($this->dadosDoFormulario($request, $caminhoImagem));

        if ($carousel->save()) {
            Auditoria::criar('carousels', (int) $carousel->id, $this->dadosParaAuditoria($carousel));
            // $this->mensagem->sucesso('Carousel criado com sucesso.')->flash();
              $this->mensagem->sucesso("Carousel criado com sucesso.")->mensagemJS('top right')->flash();


            Helpers::redirecionar('/admin/carousels');
            return;
        }

        $this->mensagem->erro('Erro ao criar carousel.')->flash();
        Helpers::redirecionar('/admin/carousel/cadastrar');
    }

    /**
     * Exibe o formulário de edição de carousel
     *
     * @param int $id
     * @return void
     */
    public function editar(int $id): void
    {
        $this->exigirPermissao('carousels_cadastrar', '/admin/carousels');

        $model   = new CarouselModel();
        $carousel = $model->find($id);

        if (!$carousel) {
            $this->mensagem->erro('Carousel não encontrado.')->flash();
            Helpers::redirecionar('/admin/carousels');
            return;
        }

        echo $this->template->renderizar('carousels/formulario.html', [
            'titulo'         => 'Editar Carousel - ' . $carousel->titulo,
            'subtitulo'      => 'Atualize os dados do carousel',
            'carousel'       => $carousel,
            'proximaOrdem'   => $model->proximaOrdem(),
            'totalCarousels' => $model->totalCarousels(),
        ]);
    }

    /**
     * Processa e atualiza os dados do carousel.
     * Reordena automaticamente os outros carousels se a ordem foi alterada.
     *
     * @param CarouselRequest $request
     * @param int $id
     * @return void
     */
    public function atualizar(CarouselRequest $request, int $id): void
    {
        $this->exigirPermissao('carousels_cadastrar', '/admin/carousels');

        $model   = new CarouselModel();
        $carousel = $model->find($id);

        if (!$carousel) {
            $this->mensagem->erro('Carousel não encontrado.')->flash();
            Helpers::redirecionar('/admin/carousels');
            return;
        }

        $dados = $request->validados();

        // Upload: mantém a imagem atual se não vier nova
        $caminhoImagem = $carousel->imagem;

        if ($request->hasFile('imagem')) {
            $novoCaminho = $this->processarUploadImagem($request->file('imagem'));

            if (!$novoCaminho) {
                FormErros::guardar([], $request->todas());
                Helpers::redirecionar('/admin/carousel/editar/' . $id);
                return;
            }

            $this->removerImagemFisica($carousel->imagem);
            $caminhoImagem = $novoCaminho;
        }

        $antes = $this->dadosParaAuditoria($carousel);

        $novaOrdem = isset($dados['ordem']) && $dados['ordem'] !== ''
            ? (int) $dados['ordem']
            : (int) $carousel->ordem;

        $carousel->fill($this->dadosDoFormulario($request, $caminhoImagem));

        if ($carousel->save()) {
            // Gerenciamento de ordem: desloca os demais carousels
            if ($novaOrdem !== (int) $antes['ordem']) {
                $model->moverPara($id, $novaOrdem);
            }

            Auditoria::atualizar('carousels', $id, $antes, $this->dadosParaAuditoria($carousel));
            $this->mensagem->sucesso("Carousel atualizado com sucesso.")->mensagemJS('bottom right')->flash();

            Helpers::redirecionar('/admin/carousels');
            return;
        }

        $this->mensagem->erro('Erro ao atualizar o carousel.')->flash();
        Helpers::redirecionar('/admin/carousel/editar/' . $id);
    }

    /**
     * Deleta um carousel, remove o arquivo físico e compacta a sequência de ordem.
     *
     * @param int $id
     * @return void
     */
    public function deletar(int $id): void
    {
        $this->exigirPermissao('carousels_cadastrar', '/admin/carousels');

        $model   = new CarouselModel();
        $carousel = $model->find($id);

        if (!$carousel) {
            $this->mensagem->erro('Carousel não encontrado.')->mensagemJS('top right')->flash();


            Helpers::redirecionar('/admin/carousels');
            return;
        }

        $this->removerImagemFisica($carousel->imagem);

        if ($carousel->delete()) {
            $model->compactarOrdem();
            Auditoria::excluir('carousels', $id, $this->dadosParaAuditoria($carousel));
            $this->mensagem->sucesso('Carousel excluído com sucesso.')->mensagemJS('bottom right')->flash();
        } else {
            $this->mensagem->erro('Erro ao excluir o carousel.')->mensagemJS('bottom right')->flash();
        }

        Helpers::redirecionar('/admin/carousels');
    }

    /**
     * Move um carousel uma posição acima na ordem (troca com o carousel anterior)
     *
     * @param int $id
     * @return void
     */
    public function moverAcima(int $id): void
    {
        $this->exigirPermissao('carousels_cadastrar', '/admin/carousels');

        $model = new CarouselModel();

        if (!$model->find($id)) {
            Helpers::redirecionar('/admin/carousels');
            return;
        }

        if ($model->moverAcima($id)) {
            $this->mensagem->sucesso('Carousel movido com sucesso.')->flash();
        }

        Helpers::redirecionar('/admin/carousels');
    }

    /**
     * Move um carousel uma posição abaixo na ordem (troca com o carousel seguinte)
     *
     * @param int $id
     * @return void
     */
    public function moverAbaixo(int $id): void
    {
        $this->exigirPermissao('carousels_cadastrar', '/admin/carousels');

        $model = new CarouselModel();

        if (!$model->find($id)) {
            Helpers::redirecionar('/admin/carousels');
            return;
        }

        if ($model->moverAbaixo($id)) {
            $this->mensagem->sucesso('Ordem do carousel atualizada com sucesso.')->flash();          
        }

        Helpers::redirecionar('/admin/carousels');
    }

    /**
     * Exibe os detalhes de um carousel
     *
     * @param int $id
     * @return void
     */
    public function detalhes(int $id): void
    {
        $this->exigirPermissao('carousels_index', '/admin/carousels');

        $carousel = (new CarouselModel())->find($id);

        if (!$carousel) {
            $this->mensagem->erro('Carousel não encontrado.')->flash();
            Helpers::redirecionar('/admin/carousels');
            return;
        }

        echo $this->template->renderizar('carousels/detalhes.html', [
            'titulo'    => 'Detalhes do Carousel - ' . $carousel->titulo,
            'subtitulo' => 'Informações do carousel selecionado',
            'carousel'  => $carousel,
        ]);
    }

    /**
     * Resume a listagem em números exibidos nos indicadores do topo da tela.
     *
     * O cálculo é feito em memória (a listagem é curta), evitando uma nova
     * consulta ao banco apenas para montar os cartões de resumo.
     *
     * @param array<int, CarouselModel> $carousels
     * @return array<string, int>
     */
    private function estatisticas(array $carousels): array
    {
        $ativos    = 0;
        $naHome    = 0;
        $agendados = 0;
        $semImagem = 0;

        foreach ($carousels as $carousel) {
            $ativo = $carousel->status === 'ativo';

            if ($ativo) {
                $ativos++;
            }

            if ($carousel->visivelNaHome()) {
                $naHome++;
            } elseif ($ativo) {
                $agendados++;
            }

            if ((string) ($carousel->imagem ?? '') === '') {
                $semImagem++;
            }
        }

        return [
            'total'     => count($carousels),
            'ativos'    => $ativos,
            'inativos'  => count($carousels) - $ativos,
            'naHome'    => $naHome,
            'agendados' => $agendados,
            'semImagem' => $semImagem,
        ];
    }

    /**
     * Junta os campos validados do formulário com o caminho da imagem já
     * processada pelo Upload.
     *
     * Só entram campos previstos no $fillable do model e o caminho da imagem
     * sempre sobrescreve o arquivo cru que vem em $_FILES (presente em
     * validados() porque Request::all() mescla os uploads).
     *
     * @return array<string, mixed>
     */
    private function dadosDoFormulario(CarouselRequest $request, string $caminhoImagem): array
    {
        $preenchiveis = array_flip((new CarouselModel())->getFillable());
        $dados        = array_intersect_key($request->validados(), $preenchiveis);

        $dados['imagem'] = $caminhoImagem;

        return $dados;
    }

    /**
     * Monta o conjunto de campos enviado para a auditoria.
     *
     * @return array<string, mixed>
     */
    private function dadosParaAuditoria(CarouselModel $carousel): array
    {
        return [
            'titulo'            => $carousel->titulo,
            'mostrar_titulo'    => $carousel->mostrar_titulo,
            'subtitulo'         => $carousel->subtitulo,
            'mostrar_subtitulo' => $carousel->mostrar_subtitulo,
            'status'            => $carousel->status,
            'ordem'             => (int) $carousel->ordem,
            'inicio_publicacao' => $carousel->inicio_publicacao,
            'fim_publicacao'    => $carousel->fim_publicacao,
            'botao'             => $carousel->botao,
            'mostrar_botao'     => $carousel->mostrar_botao,
        ];
    }

    /**
     * Processa o upload da imagem do carousel usando a classe Upload.
     * Já converte para WebP, limita tamanho/dimensões e valida o MIME real.
     *
     * @param array|null $file
     * @return string|null Caminho relativo salvo no banco (ex: /uploads/carousels/xxx.webp), ou null em caso de falha
     */
    private function processarUploadImagem(?array $file): ?string
    {
        if (empty($file)) {
            $this->mensagem->erro('Nenhuma imagem foi enviada.')->flash();
            return null;
        }

        $upload = new Upload();

        $upload
            ->arquivo($file)
            ->diretorio(dirname(__DIR__, 3) . '/uploads')
            ->subDiretorio('carousels')
            ->tamanhoMaximo(5)           // 5MB
            ->dimensoesMinimas(640, 480) // ajuste conforme sua necessidade
            ->formato('webp')            // padroniza tudo em webp
            ->qualidade(85)
            ->enviar();

        if (!$upload->sucesso()) {
            $this->mensagem->erro($upload->erro() ?? 'Erro ao fazer o upload da imagem do carousel.')->flash();
            return null;
        }

        return self::DIRETORIO_UPLOADS . '/' . $upload->nomeArquivo();
    }

    /**
     * Remove fisicamente o arquivo de imagem de um carousel, se existir.
     *
     * @param string|null $caminhoRelativo
     * @return void
     */
    private function removerImagemFisica(?string $caminhoRelativo): void
    {
        if (empty($caminhoRelativo)) {
            return;
        }

        $caminhoFisico = dirname(__DIR__, 3) . $caminhoRelativo;

        if (file_exists($caminhoFisico) && is_file($caminhoFisico)) {
            unlink($caminhoFisico);
        }
    }
}