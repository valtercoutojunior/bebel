<?php

namespace App\Bibliotecas;

use GdImage;
use Throwable;
use InvalidArgumentException;
use RuntimeException;
use App\Core\Mensagem;

/**
 * Classe responsável pelo upload e processamento seguro de arquivos e imagens.
 */
class Upload
{
    private ?array $arquivo = null;
    private string $diretorio = 'uploads';
    private string $subDiretorio = '';
    private ?string $nome = null;
    private bool $renomear = true;
    private int $tamanhoMaximo = 20 * 1024 * 1024;
    private bool $permitirTiposPersonalizados = false;

    /** @var array<string,string[]> */
    private array $extensoesPermitidas = [
        'documentos'  => ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'csv', 'ppt', 'pptx', 'txt', 'rtf', 'odt', 'ods', 'odp'],
        'imagens'     => ['jpg', 'jpeg', 'png', 'webp', 'gif'],
        'audios'      => ['mp3', 'wav', 'ogg', 'oga', 'm4a', 'aac', 'flac', 'opus'],
        'videos'      => ['mp4', 'avi', 'mov', 'mkv', 'webm', 'wmv', 'm4v', 'mpeg', 'mpg', '3gp'],
        'compactados' => ['zip', 'rar', '7z', 'tar', 'gz', 'tgz', 'bz2', 'tbz2'],
    ];

    /** @var string[] */
    private array $extensoesBloqueadas = [
        'php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phtml', 'phar', 'cgi', 'pl', 'py',
        'pyc', 'pyo', 'jsp', 'asp', 'aspx', 'exe', 'com', 'bat', 'cmd', 'sh', 'bash', 'bin',
        'msi', 'dll', 'so', 'scr', 'vbs', 'vbe', 'js', 'jse', 'wsf', 'wsh', 'htaccess', 'htpasswd'
    ];

    /** @var array<string,string[]> */
    private array $mimesPermitidos = [
        'jpg'  => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png'  => ['image/png'],
        'webp' => ['image/webp'],
        'gif'  => ['image/gif'],
        'pdf'  => ['application/pdf'],
        'doc'  => ['application/msword'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'],
        'xls'  => ['application/vnd.ms-excel'],
        'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip'],
        'ppt'  => ['application/vnd.ms-powerpoint'],
        'pptx' => ['application/vnd.openxmlformats-officedocument.presentationml.presentation', 'application/zip'],
        'txt'  => ['text/plain'],
        'csv'  => ['text/plain', 'text/csv', 'application/csv', 'application/vnd.ms-excel'],
        'rtf'  => ['application/rtf', 'text/rtf'],
        'odt'  => ['application/vnd.oasis.opendocument.text', 'application/zip'],
        'ods'  => ['application/vnd.oasis.opendocument.spreadsheet', 'application/zip'],
        'odp'  => ['application/vnd.oasis.opendocument.presentation', 'application/zip'],
        'mp3'  => ['audio/mpeg', 'audio/mp3'],
        'wav'  => ['audio/wav', 'audio/x-wav', 'audio/wave'],
        'ogg'  => ['audio/ogg'],
        'oga'  => ['audio/ogg'],
        'm4a'  => ['audio/mp4', 'audio/x-m4a'],
        'aac'  => ['audio/aac', 'audio/x-aac'],
        'flac' => ['audio/flac', 'audio/x-flac'],
        'opus' => ['audio/opus'],
        'mp4'  => ['video/mp4'],
        'avi'  => ['video/x-msvideo', 'video/avi'],
        'mov'  => ['video/quicktime'],
        'mkv'  => ['video/x-matroska'],
        'webm' => ['video/webm'],
        'wmv'  => ['video/x-ms-wmv'],
        'm4v'  => ['video/x-m4v', 'video/mp4'],
        'mpeg' => ['video/mpeg'],
        'mpg'  => ['video/mpeg'],
        '3gp'  => ['video/3gpp'],
        'zip'  => ['application/zip', 'application/x-zip-compressed'],
        'rar'  => ['application/vnd.rar', 'application/x-rar', 'application/x-rar-compressed'],
        '7z'   => ['application/x-7z-compressed'],
        'tar'  => ['application/x-tar'],
        'gz'   => ['application/gzip', 'application/x-gzip'],
        'tgz'  => ['application/gzip', 'application/x-gzip'],
        'bz2'  => ['application/x-bzip2'],
        'tbz2' => ['application/x-bzip2'],
    ];

    private ?string $formato = null;
    private int $qualidadeJpeg = 90;
    private int $qualidadeWebp = 85;
    private int $compressaoPng = 6;

    private bool $redimensionar = false;
    private ?int $larguraMaxima = null;
    private ?int $alturaMaxima = null;
    private ?int $larguraMinima = null;
    private ?int $alturaMinima = null;

    private bool $crop = false;
    private ?int $cropLargura = null;
    private ?int $cropAltura = null;
    private bool $corrigirOrientacao = true;

    /** @var array<string,array{largura:int,altura:int,crop:bool}> */
    private array $thumbnails = [];

    private ?string $urlBase = null;
    private ?string $nomeOriginal = null;
    private ?string $nomeFinal = null;
    private ?string $extensaoOriginal = null;
    private ?string $extensao = null;
    private ?string $mime = null;
    private ?int $tamanhoOriginal = null;
    private ?int $tamanhoFinal = null;
    private ?int $larguraOriginal = null;
    private ?int $alturaOriginal = null;
    private ?int $larguraFinal = null;
    private ?int $alturaFinal = null;
    private ?string $caminho = null;
    private ?string $caminhoRelativo = null;
    private ?string $url = null;
    private ?string $hash = null;

    /** @var array<string,array<string,mixed>> */
    private array $dadosThumbnails = [];

    private bool $statusSucesso = false;
    private Mensagem $mensagem;

    public function __construct(string $diretorio = 'uploads')
    {
        $this->mensagem = new Mensagem();
        $this->diretorio($diretorio);
    }

    public function arquivo(array $arquivo): self
    {
        $this->resetarResultado();
        $this->arquivo = $arquivo;
        return $this;
    }

    public function diretorio(string $diretorio): self
    {
        $diretorio = trim($diretorio);

        if ($diretorio === '') {
            throw new InvalidArgumentException('O diretório de upload não pode ser vazio.');
        }

        $this->diretorio = rtrim(str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $diretorio), DIRECTORY_SEPARATOR);
        return $this;
    }

    public function subDiretorio(?string $subDiretorio): self
    {
        $subDiretorio = trim((string) $subDiretorio);

        if ($subDiretorio === '') {
            $this->subDiretorio = '';
            return $this;
        }

        $subDiretorio = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $subDiretorio);

        foreach (explode(DIRECTORY_SEPARATOR, $subDiretorio) as $parte) {
            if ($parte === '.' || $parte === '..') {
                throw new InvalidArgumentException('Subdiretório inválido (tentativa de navegação em diretório).');
            }
        }

        $this->subDiretorio = trim($subDiretorio, DIRECTORY_SEPARATOR);
        return $this;
    }

    public function nome(?string $nome): self
    {
        $this->nome = $nome !== null ? $this->sanitizarNome($nome) : null;
        return $this;
    }

    public function renomear(bool $valor = true): self
    {
        $this->renomear = $valor;
        return $this;
    }

    public function manterNomeOriginal(): self
    {
        $this->renomear = false;
        return $this;
    }

    public function tamanhoMaximo(int $megabytes): self
    {
        if ($megabytes <= 0) {
            throw new InvalidArgumentException('O tamanho máximo deve ser maior que zero.');
        }

        $this->tamanhoMaximo = $megabytes * 1024 * 1024;
        return $this;
    }

    public function permitir(array $tipos): self
    {
        foreach ($tipos as $extensao => $mimes) {
            $extensao = strtolower(ltrim(trim($extensao), '.'));

            if ($extensao === '' || in_array($extensao, $this->extensoesBloqueadas, true)) {
                continue;
            }

            $this->mimesPermitidos[$extensao] = array_values((array)$mimes);
            $this->extensoesPermitidas['personalizados'][] = $extensao;
        }
        return $this;
    }

    public function permitirExtensao(string $extensao, array $mimes): self
    {
        return $this->permitir([$extensao => $mimes]);
    }

    public function permitirTiposPersonalizados(bool $valor = true): self
    {
        $this->permitirTiposPersonalizados = $valor;
        return $this;
    }

    public function tamanhoImagem(int $largura, int $altura): self
    {
        if ($largura <= 0 || $altura <= 0) {
            throw new InvalidArgumentException('As dimensões da imagem devem ser maiores que zero.');
        }

        $this->larguraMaxima = $largura;
        $this->alturaMaxima = $altura;
        $this->redimensionar = true;
        $this->crop = false;

        return $this;
    }

    public function redimensionar(int $largura, int $altura): self
    {
        return $this->tamanhoImagem($largura, $altura);
    }

    public function dimensoesMinimas(int $largura, int $altura): self
    {
        if ($largura <= 0 || $altura <= 0) {
            throw new InvalidArgumentException('As dimensões mínimas devem ser maiores que zero.');
        }

        $this->larguraMinima = $largura;
        $this->alturaMinima = $altura;

        return $this;
    }

    public function cortar(int $largura, int $altura): self
    {
        if ($largura <= 0 || $altura <= 0) {
            throw new InvalidArgumentException('As dimensões de corte devem ser maiores que zero.');
        }

        $this->redimensionar = true;
        $this->crop = true;
        $this->cropLargura = $largura;
        $this->cropAltura = $altura;

        return $this;
    }

    public function formato(?string $formato): self
    {
        if ($formato === null) {
            $this->formato = null;
            return $this;
        }

        $formato = strtolower(ltrim(trim($formato), '.'));
        if ($formato === 'jpeg') {
            $formato = 'jpg';
        }

        if (!in_array($formato, ['jpg', 'png', 'webp', 'gif'], true)) {
            throw new InvalidArgumentException('Formato de imagem inválido.');
        }

        $this->formato = $formato;
        return $this;
    }

    public function qualidade(int $qualidade): self
    {
        $qualidade = max(0, min(100, $qualidade));
        $this->qualidadeJpeg = $qualidade;
        $this->qualidadeWebp = $qualidade;
        return $this;
    }

    public function qualidadeJpeg(int $qualidade): self
    {
        $this->qualidadeJpeg = max(0, min(100, $qualidade));
        return $this;
    }

    public function qualidadeWebp(int $qualidade): self
    {
        $this->qualidadeWebp = max(0, min(100, $qualidade));
        return $this;
    }

    public function compressaoPng(int $compressao): self
    {
        $this->compressaoPng = max(0, min(9, $compressao));
        return $this;
    }

    public function thumbnail(string $nome, int $largura, int $altura, bool $crop = true): self
    {
        if ($largura <= 0 || $altura <= 0) {
            throw new InvalidArgumentException('As dimensões do thumbnail devem ser maiores que zero.');
        }

        $this->thumbnails[$this->sanitizarNome($nome)] = [
            'largura' => $largura,
            'altura' => $altura,
            'crop' => $crop,
        ];

        return $this;
    }

    public function thumbnails(array $thumbnails): self
    {
        foreach ($thumbnails as $nome => $config) {
            if (!isset($config[0], $config[1])) {
                throw new InvalidArgumentException("Configuração inválida para o thumbnail {$nome}.");
            }

            $this->thumbnail(
                (string) $nome,
                (int) $config[0],
                (int) $config[1],
                (bool) ($config[2] ?? true)
            );
        }

        return $this;
    }

    public function corrigirOrientacao(bool $valor = true): self
    {
        $this->corrigirOrientacao = $valor;
        return $this;
    }

    public function urlBase(?string $url): self
    {
        $this->urlBase = $url !== null ? rtrim($url, '/') : null;
        return $this;
    }

    /**
     * Executa o processo de upload.
     */
    public function enviar(): bool
    {
        try {
            $this->resetarResultado();
            $this->validarArquivo();
            $this->prepararDadosArquivo();
            $this->validarExtensao();
            $this->validarMime();
            $this->validarTamanho();

            if ($this->ehImagem()) {
                return $this->enviarImagem();
            }

            return $this->enviarArquivo();
        } catch (Throwable $e) {
            return $this->registrarErro($e->getMessage());
        }
    }

    private function enviarImagem(): bool
    {
        $this->validarImagem();

        $precisaProcessar = $this->redimensionar ||
            $this->formato !== null ||
            $this->corrigirOrientacao ||
            $this->thumbnails !== [];

        if (!$precisaProcessar) {
            return $this->moverArquivo();
        }

        if (!extension_loaded('gd')) {
            throw new RuntimeException('A extensão GD do PHP é necessária para processar imagens.');
        }

        $imagem = $this->carregarImagem((string) $this->arquivo['tmp_name']);

        if ($imagem === false) {
            throw new RuntimeException('Não foi possível carregar a imagem.');
        }

        if ($this->corrigirOrientacao) {
            $imagem = $this->aplicarOrientacao($imagem, (string) $this->arquivo['tmp_name']);
        }

        $this->definirFormatoFinal();

        if ($this->crop) {
            $processada = $this->redimensionarCrop(
                $imagem,
                $this->cropLargura ?? $this->larguraOriginal,
                $this->cropAltura ?? $this->alturaOriginal
            );
        } elseif ($this->redimensionar) {
            $processada = $this->redimensionarProporcional($imagem);
        } else {
            $processada = $imagem;
        }

        if ($processada !== $imagem) {
            imagedestroy($imagem);
        }

        $this->prepararTransparencia($processada);
        $this->nomeFinal = $this->gerarNomeFinal($this->extensao);

        $this->criarDiretorio();
        $destino = $this->caminhoDestino($this->nomeFinal);

        if (!$this->salvarImagem($processada, $destino, $this->extensao)) {
            imagedestroy($processada);
            throw new RuntimeException('Não foi possível salvar a imagem.');
        }

        $this->larguraFinal = imagesx($processada);
        $this->alturaFinal = imagesy($processada);
        imagedestroy($processada);

        $this->finalizarResultado($destino);
        $this->gerarThumbnails();

        return $this->registrarSucesso('Imagem enviada com sucesso.');
    }

    private function enviarArquivo(): bool
    {
        $this->extensao = $this->extensaoOriginal;
        $this->nomeFinal = $this->gerarNomeFinal($this->extensao);

        $this->criarDiretorio();
        $destino = $this->caminhoDestino($this->nomeFinal);

        if (!move_uploaded_file((string) $this->arquivo['tmp_name'], $destino)) {
            throw new RuntimeException('Não foi possível mover o arquivo para o destino.');
        }

        $this->finalizarResultado($destino);

        return $this->registrarSucesso('Arquivo enviado com sucesso.');
    }

    private function moverArquivo(): bool
    {
        $this->extensao = $this->extensaoOriginal;
        $this->nomeFinal = $this->gerarNomeFinal($this->extensao);

        $this->criarDiretorio();
        $destino = $this->caminhoDestino($this->nomeFinal);

        if (!move_uploaded_file((string) $this->arquivo['tmp_name'], $destino)) {
            throw new RuntimeException('Não foi possível mover o arquivo.');
        }

        $this->larguraFinal = $this->larguraOriginal;
        $this->alturaFinal = $this->alturaOriginal;

        $this->finalizarResultado($destino);

        return $this->registrarSucesso('Imagem enviada com sucesso.');
    }

    private function validarArquivo(): void
    {
        if ($this->arquivo === null) {
            throw new RuntimeException('Nenhum arquivo foi informado.');
        }

        foreach (['name', 'tmp_name', 'error', 'size'] as $campo) {
            if (!array_key_exists($campo, $this->arquivo)) {
                throw new RuntimeException("Campo '{$campo}' não encontrado no upload.");
            }
        }

        $erro = (int) $this->arquivo['error'];
        if ($erro !== UPLOAD_ERR_OK) {
            throw new RuntimeException($this->mensagemErroUpload($erro));
        }

        $temporario = (string) $this->arquivo['tmp_name'];

        if (!is_uploaded_file($temporario)) {
            throw new RuntimeException('O arquivo não foi enviado através de um upload HTTP válido.');
        }

        if (!is_file($temporario) || !is_readable($temporario)) {
            throw new RuntimeException('O arquivo temporário não está disponível.');
        }
    }

    private function prepararDadosArquivo(): void
    {
        $this->nomeOriginal = basename((string) $this->arquivo['name']);
        $this->extensaoOriginal = strtolower(pathinfo($this->nomeOriginal, PATHINFO_EXTENSION));
        $this->tamanhoOriginal = filesize((string) $this->arquivo['tmp_name']) ?: 0;
        $this->mime = $this->obterMimeReal((string) $this->arquivo['tmp_name']);
    }

    private function validarExtensao(): void
    {
        if ($this->extensaoOriginal === null || $this->extensaoOriginal === '') {
            throw new RuntimeException('O arquivo não possui uma extensão válida.');
        }

        if (in_array($this->extensaoOriginal, $this->extensoesBloqueadas, true)) {
            throw new RuntimeException('O tipo de arquivo enviado não é permitido.');
        }

        $permitida = false;
        foreach ($this->extensoesPermitidas as $extensoes) {
            if (in_array($this->extensaoOriginal, $extensoes, true)) {
                $permitida = true;
                break;
            }
        }

        if (!$permitida && !$this->permitirTiposPersonalizados) {
            throw new RuntimeException("A extensão .{$this->extensaoOriginal} não é permitida.");
        }
    }

    private function validarMime(): void
    {
        $extensao = $this->extensaoOriginal;

        if ($extensao === null || !isset($this->mimesPermitidos[$extensao])) {
            if ($this->permitirTiposPersonalizados) {
                return;
            }
            throw new RuntimeException('Não existe uma regra MIME para o tipo enviado.');
        }

        $mimes = $this->mimesPermitidos[$extensao];

        if (!in_array($this->mime, $mimes, true)) {
            throw new RuntimeException('O conteúdo real do arquivo não corresponde à extensão informada.');
        }
    }

    private function validarTamanho(): void
    {
        if ($this->tamanhoOriginal === null || $this->tamanhoOriginal <= 0) {
            throw new RuntimeException('O arquivo está vazio.');
        }

        if ($this->tamanhoOriginal > $this->tamanhoMaximo) {
            throw new RuntimeException('O arquivo excede o tamanho máximo permitido de ' . $this->formatarBytes($this->tamanhoMaximo) . '.');
        }
    }

    private function ehImagem(): bool
    {
        return in_array($this->mime, ['image/jpeg', 'image/png', 'image/webp', 'image/gif'], true);
    }

    private function validarImagem(): void
    {
        $dimensoes = @getimagesize((string) $this->arquivo['tmp_name']);

        if ($dimensoes === false) {
            throw new RuntimeException('O arquivo não é uma imagem válida.');
        }

        $this->larguraOriginal = (int) $dimensoes[0];
        $this->alturaOriginal = (int) $dimensoes[1];

        if ($this->larguraOriginal < 1 || $this->alturaOriginal < 1) {
            throw new RuntimeException('As dimensões da imagem são inválidas.');
        }

        if ($this->larguraMinima !== null && $this->larguraOriginal < $this->larguraMinima) {
            throw new RuntimeException("A largura mínima permitida é {$this->larguraMinima}px.");
        }

        if ($this->alturaMinima !== null && $this->alturaOriginal < $this->alturaMinima) {
            throw new RuntimeException("A altura mínima permitida é {$this->alturaMinima}px.");
        }

        $this->validarMemoriaImagem();
    }

    private function validarMemoriaImagem(): void
    {
        $pixels = $this->larguraOriginal * $this->alturaOriginal;
        $estimativa = $pixels * 4 * 2;
        $limite = $this->limiteMemoria();

        if ($limite > 0 && memory_get_usage(true) + $estimativa > $limite) {
            throw new RuntimeException('As dimensões da imagem são muito grandes para a memória disponível.');
        }
    }

    private function carregarImagem(string $arquivo): GdImage|false
    {
        return match ($this->mime) {
            'image/jpeg' => @imagecreatefromjpeg($arquivo),
            'image/png'  => @imagecreatefrompng($arquivo),
            'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($arquivo) : false,
            'image/gif'  => @imagecreatefromgif($arquivo),
            default      => false,
        };
    }

    private function definirFormatoFinal(): void
    {
        if ($this->formato !== null) {
            $this->extensao = $this->formato;
            return;
        }

        $this->extensao = match ($this->mime) {
            'image/jpeg' => 'jpg',
            'image/png'  => 'png',
            'image/webp' => 'webp',
            'image/gif'  => 'gif',
            default      => throw new RuntimeException('Formato de imagem não suportado.'),
        };
    }

    private function redimensionarProporcional(GdImage $imagem): GdImage
    {
        $largura = imagesx($imagem);
        $altura = imagesy($imagem);

        $maxLargura = $this->larguraMaxima ?? $largura;
        $maxAltura = $this->alturaMaxima ?? $altura;

        $escala = min($maxLargura / $largura, $maxAltura / $altura, 1);

        $novaLargura = max(1, (int) round($largura * $escala));
        $novaAltura = max(1, (int) round($altura * $escala));

        if ($novaLargura === $largura && $novaAltura === $altura) {
            return $imagem;
        }

        return $this->redimensionarImagem($imagem, $novaLargura, $novaAltura);
    }

    private function redimensionarCrop(GdImage $imagem, int $larguraDestino, int $alturaDestino): GdImage
    {
        $largura = imagesx($imagem);
        $altura = imagesy($imagem);

        $escala = max($larguraDestino / $largura, $alturaDestino / $altura);

        $novaLargura = (int) ceil($largura * $escala);
        $novaAltura = (int) ceil($altura * $escala);

        $intermediaria = $this->redimensionarImagem($imagem, $novaLargura, $novaAltura);

        $final = imagecreatetruecolor($larguraDestino, $alturaDestino);

        if ($final === false) {
            imagedestroy($intermediaria);
            throw new RuntimeException('Não foi possível criar a imagem de crop.');
        }

        $this->prepararTransparencia($final);

        $x = (int) floor(($novaLargura - $larguraDestino) / 2);
        $y = (int) floor(($novaAltura - $alturaDestino) / 2);

        imagecopy($final, $intermediaria, 0, 0, $x, $y, $larguraDestino, $alturaDestino);
        imagedestroy($intermediaria);

        return $final;
    }

    private function redimensionarImagem(GdImage $imagem, int $largura, int $altura): GdImage
    {
        $nova = imagecreatetruecolor($largura, $altura);

        if ($nova === false) {
            throw new RuntimeException('Não foi possível criar a imagem redimensionada.');
        }

        $this->prepararTransparencia($nova);
        imagecopyresampled($nova, $imagem, 0, 0, 0, 0, $largura, $altura, imagesx($imagem), imagesy($imagem));

        return $nova;
    }

    private function prepararTransparencia(GdImage $imagem): void
    {
        if (!in_array($this->extensao, ['png', 'webp', 'gif'], true)) {
            return;
        }

        imagealphablending($imagem, false);
        imagesavealpha($imagem, true);
        $transparente = imagecolorallocatealpha($imagem, 0, 0, 0, 127);
        imagefill($imagem, 0, 0, $transparente);
    }

    private function salvarImagem(GdImage $imagem, string $destino, string $extensao): bool
    {
        return match ($extensao) {
            'jpg'  => imagejpeg($imagem, $destino, $this->qualidadeJpeg),
            'png'  => imagepng($imagem, $destino, $this->compressaoPng),
            'webp' => function_exists('imagewebp') && imagewebp($imagem, $destino, $this->qualidadeWebp),
            'gif'  => imagegif($imagem, $destino),
            default => false,
        };
    }

    private function aplicarOrientacao(GdImage $imagem, string $arquivo): GdImage
    {
        if (!$this->corrigirOrientacao || $this->mime !== 'image/jpeg' || !function_exists('exif_read_data')) {
            return $imagem;
        }

        $exif = @exif_read_data($arquivo);

        if (!is_array($exif) || !isset($exif['Orientation'])) {
            return $imagem;
        }

        $orientacao = (int) $exif['Orientation'];

        return match ($orientacao) {
            3 => $this->rotacionar($imagem, 180),
            6 => $this->rotacionar($imagem, -90),
            8 => $this->rotacionar($imagem, 90),
            default => $imagem,
        };
    }

    private function rotacionar(GdImage $imagem, int $angulo): GdImage
    {
        $rotacionada = imagerotate($imagem, $angulo, 0);

        if ($rotacionada === false) {
            throw new RuntimeException('Não foi possível corrigir a orientação da imagem.');
        }

        return $rotacionada;
    }

    private function criarDiretorio(): void
    {
        $diretorio = $this->diretorioCompleto();

        if (is_dir($diretorio)) {
            return;
        }

        if (!mkdir($diretorio, 0755, true) && !is_dir($diretorio)) {
            throw new RuntimeException('Não foi possível criar o diretório de destino.');
        }
    }

    private function diretorioCompleto(): string
    {
        if ($this->subDiretorio === '') {
            return $this->diretorio;
        }

        return $this->diretorio . DIRECTORY_SEPARATOR . $this->subDiretorio;
    }

    private function gerarNomeFinal(string $extensao): string
    {
        if ($this->renomear) {
            return bin2hex(random_bytes(16)) . '.' . $extensao;
        }

        $nome = $this->nome ?? pathinfo($this->nomeOriginal ?? 'arquivo', PATHINFO_FILENAME);
        $nome = $this->sanitizarNome($nome);

        return $this->evitarColisao($nome . '.' . $extensao);
    }

    private function sanitizarNome(string $nome): string
    {
        $nome = pathinfo($nome, PATHINFO_FILENAME);
        $nome = preg_replace('/[^\p{L}\p{N}\-_]+/u', '-', $nome) ?? 'arquivo';
        $nome = trim($nome, '-_');

        return $nome !== '' ? $nome : 'arquivo';
    }

    private function evitarColisao(string $nome): string
    {
        $caminho = $this->caminhoDestino($nome);

        if (!file_exists($caminho)) {
            return $nome;
        }

        $base = pathinfo($nome, PATHINFO_FILENAME);
        $extensao = pathinfo($nome, PATHINFO_EXTENSION);
        $contador = 1;

        do {
            $novo = "{$base}-{$contador}.{$extensao}";
            $caminho = $this->caminhoDestino($novo);
            $contador++;
        } while (file_exists($caminho));

        return $novo;
    }

    private function caminhoDestino(string $nome): string
    {
        return $this->diretorioCompleto() . DIRECTORY_SEPARATOR . basename($nome);
    }

    private function finalizarResultado(string $destino): void
    {
        $this->caminho = $destino;
        $this->caminhoRelativo = $this->caminhoRelativoDiretorio() . $this->nomeFinal;
        $this->tamanhoFinal = filesize($destino) ?: 0;
        $this->hash = hash_file('sha256', $destino) ?: null;
        $this->url = $this->gerarUrl($this->caminhoRelativo);

        if ($this->ehImagem() && $this->larguraFinal === null) {
            $dimensoes = @getimagesize($destino);

            if ($dimensoes !== false) {
                $this->larguraFinal = (int) $dimensoes[0];
                $this->alturaFinal = (int) $dimensoes[1];
            }
        }

        $this->mime = $this->obterMimeReal($destino);
    }

    private function gerarThumbnails(): void
    {
        if ($this->thumbnails === [] || !$this->ehImagem() || $this->caminho === null) {
            return;
        }

        $imagem = $this->carregarImagem($this->caminho);

        if ($imagem === false) {
            throw new RuntimeException('Não foi possível carregar a imagem para gerar thumbnails.');
        }

        foreach ($this->thumbnails as $nome => $config) {
            $thumb = $config['crop']
                ? $this->redimensionarCrop($imagem, $config['largura'], $config['altura'])
                : $this->redimensionarLimite($imagem, $config['largura'], $config['altura']);

            $nomeThumb = $this->gerarNomeThumbnail($nome);
            $caminhoThumb = $this->caminhoDestino($nomeThumb);
            $extensao = $this->extensao ?? 'jpg';

            if (!$this->salvarImagem($thumb, $caminhoThumb, $extensao)) {
                imagedestroy($thumb);
                throw new RuntimeException("Não foi possível gerar o thumbnail {$nome}.");
            }

            $this->dadosThumbnails[$nome] = [
                'nome'             => $nomeThumb,
                'largura'          => imagesx($thumb),
                'altura'           => imagesy($thumb),
                'tamanho'          => filesize($caminhoThumb) ?: 0,
                'caminho'          => $caminhoThumb,
                'caminho_relativo' => $this->caminhoRelativoDiretorio() . $nomeThumb,
                'url'              => $this->gerarUrl($this->caminhoRelativoDiretorio() . $nomeThumb),
            ];

            imagedestroy($thumb);
        }

        imagedestroy($imagem);
    }

    private function redimensionarLimite(GdImage $imagem, int $larguraMaxima, int $alturaMaxima): GdImage
    {
        $largura = imagesx($imagem);
        $altura = imagesy($imagem);

        $escala = min($larguraMaxima / $largura, $alturaMaxima / $altura, 1);

        return $this->redimensionarImagem(
            $imagem,
            max(1, (int) round($largura * $escala)),
            max(1, (int) round($altura * $escala))
        );
    }

    private function gerarNomeThumbnail(string $nome): string
    {
        $base = pathinfo($this->nomeFinal ?? 'imagem', PATHINFO_FILENAME);
        return $base . '-' . $this->sanitizarNome($nome) . '.' . ($this->extensao ?? 'jpg');
    }

    private function caminhoRelativoDiretorio(): string
    {
        if ($this->subDiretorio === '') {
            return '';
        }

        return str_replace(DIRECTORY_SEPARATOR, '/', $this->subDiretorio) . '/';
    }

    private function gerarUrl(string $caminho): ?string
    {
        if ($this->urlBase === null) {
            return null;
        }

        return $this->urlBase . '/' . ltrim(str_replace(DIRECTORY_SEPARATOR, '/', $caminho), '/');
    }

    private function obterMimeReal(string $arquivo): string
    {
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($arquivo);

        if ($mime === false) {
            throw new RuntimeException('Não foi possível identificar o MIME do arquivo.');
        }

        return $mime;
    }

    private function limiteMemoria(): int
    {
        $valor = ini_get('memory_limit');

        if ($valor === false || $valor === '-1') {
            return 0;
        }

        return $this->converterBytes($valor);
    }

    private function converterBytes(string $valor): int
    {
        $valor = trim($valor);

        if ($valor === '') {
            return 0;
        }

        $unidade = strtolower(substr($valor, -1));
        $numero = (float) $valor;

        return match ($unidade) {
            'g'     => (int) ($numero * 1024 * 1024 * 1024),
            'm'     => (int) ($numero * 1024 * 1024),
            'k'     => (int) ($numero * 1024),
            default => (int) $numero,
        };
    }

    private function formatarBytes(int $bytes): string
    {
        if ($bytes >= 1024 ** 3) {
            return round($bytes / (1024 ** 3), 2) . ' GB';
        }

        if ($bytes >= 1024 ** 2) {
            return round($bytes / (1024 ** 2), 2) . ' MB';
        }

        if ($bytes >= 1024) {
            return round($bytes / 1024, 2) . ' KB';
        }

        return $bytes . ' bytes';
    }

    private function mensagemErroUpload(int $codigo): string
    {
        return match ($codigo) {
            UPLOAD_ERR_INI_SIZE   => 'O arquivo excede o limite configurado no servidor.',
            UPLOAD_ERR_FORM_SIZE  => 'O arquivo excede o limite configurado no formulário.',
            UPLOAD_ERR_PARTIAL    => 'O upload foi realizado apenas parcialmente.',
            UPLOAD_ERR_NO_FILE    => 'Nenhum arquivo foi enviado.',
            UPLOAD_ERR_NO_TMP_DIR => 'O diretório temporário do servidor não está disponível.',
            UPLOAD_ERR_CANT_WRITE => 'Não foi possível gravar o arquivo no servidor.',
            UPLOAD_ERR_EXTENSION  => 'Uma extensão do PHP interrompeu o upload.',
            default               => 'Ocorreu um erro desconhecido durante o upload.',
        };
    }

    /**
     * Registra estado de sucesso e alimenta a classe Mensagem.
     */
    private function registrarSucesso(string $texto): bool
    {
        $this->statusSucesso = true;
        $this->mensagem->sucesso($texto);
        return true;
    }

    /**
     * Registra estado de erro e alimenta a classe Mensagem.
     */
    private function registrarErro(string $texto): bool
    {
        $this->statusSucesso = false;
        $this->mensagem->erro($texto);
        return false;
    }

    /**
     * Retorna o objeto da classe Mensagem.
     */
    public function mensagem(): Mensagem
    {
        return $this->mensagem;
    }

    /**
     * Retorna booleano indicando o resultado do upload.
     */
    public function sucesso(): bool
    {
        return $this->statusSucesso;
    }

    /**
     * Retorna a mensagem de erro formatada como string (se houver).
     */
    public function erro(): ?string
    {
        return $this->statusSucesso ? null : (string) $this->mensagem;
    }

    /**
     * Grava a mensagem na sessão via Flash.
     */
    public function flash(): self
    {
        $this->mensagem->flash();
        return $this;
    }

    public function nomeOriginal(): ?string
    {
        return $this->nomeOriginal;
    }

    public function nomeArquivo(): ?string
    {
        return $this->nomeFinal;
    }

    public function mime(): ?string
    {
        return $this->mime;
    }

    public function extensaoOriginal(): ?string
    {
        return $this->extensaoOriginal;
    }

    public function extensao(): ?string
    {
        return $this->extensao;
    }

    public function tamanhoOriginal(): ?int
    {
        return $this->tamanhoOriginal;
    }

    public function tamanho(): ?int
    {
        return $this->tamanhoFinal;
    }

    public function larguraOriginal(): ?int
    {
        return $this->larguraOriginal;
    }

    public function alturaOriginal(): ?int
    {
        return $this->alturaOriginal;
    }

    public function largura(): ?int
    {
        return $this->larguraFinal;
    }

    public function altura(): ?int
    {
        return $this->alturaFinal;
    }

    public function caminho(): ?string
    {
        return $this->caminho;
    }

    public function caminhoRelativo(): ?string
    {
        return $this->caminhoRelativo;
    }

    public function url(): ?string
    {
        return $this->url;
    }

    public function hash(): ?string
    {
        return $this->hash;
    }

    public function thumbnailsGerados(): array
    {
        return $this->dadosThumbnails;
    }

    public function dados(): array
    {
        return [
            'sucesso'           => $this->statusSucesso,
            'nome_original'     => $this->nomeOriginal,
            'nome'              => $this->nomeFinal,
            'extensao_original' => $this->extensaoOriginal,
            'extensao'          => $this->extensao,
            'mime'              => $this->mime,
            'tamanho_original'  => $this->tamanhoOriginal,
            'tamanho'           => $this->tamanhoFinal,
            'largura_original'  => $this->larguraOriginal,
            'altura_original'   => $this->alturaOriginal,
            'largura'           => $this->larguraFinal,
            'altura'            => $this->alturaFinal,
            'caminho'           => $this->caminho,
            'caminho_relativo'  => $this->caminhoRelativo,
            'url'               => $this->url,
            'hash'              => $this->hash,
            'thumbnails'        => $this->dadosThumbnails,
            'mensagem'          => (string) $this->mensagem,
        ];
    }

    private function resetarResultado(): void
    {
        $this->statusSucesso = false;
        $this->mensagem = new Mensagem();

        $this->nomeOriginal = null;
        $this->nomeFinal = null;
        $this->extensaoOriginal = null;
        $this->extensao = null;
        $this->mime = null;
        $this->tamanhoOriginal = null;
        $this->tamanhoFinal = null;
        $this->larguraOriginal = null;
        $this->alturaOriginal = null;
        $this->larguraFinal = null;
        $this->alturaFinal = null;
        $this->caminho = null;
        $this->caminhoRelativo = null;
        $this->url = null;
        $this->hash = null;
        $this->dadosThumbnails = [];
    }
}