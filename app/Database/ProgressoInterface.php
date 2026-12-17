<?php

namespace App\Database;

/**
 * Interface de progresso reutilizável para as classes de banco de dados.
 *
 * Fornece um card centralizado com animações, barra de progresso, lista de
 * passos animada e efeito confete ao final. Funciona tanto no navegador
 * (HTML) quanto no terminal (CLI).
 */
trait ProgressoInterface
{
    /**
     * Indica se a interface HTML (browser) já foi iniciada.
     */
    private bool $interfaceIniciada = false;

    /**
     * Quantidade de passos exibidos no modo browser (para a barra de progresso).
     */
    private int $passos = 0;

    /**
     * Indica se o processo foi concluído com sucesso.
     */
    private bool $sucesso = false;

    /**
     * Mensagem final exibida no rodapé do card (título h3).
     */
    private string $mensagemSucesso = '';

    /**
     * Quando verdadeiro, nenhuma saída HTML/CLI é emitida. Usado pelo
     * assistente de instalação, que controla o próprio progresso.
     */
    private bool $silencioso = false;

    /**
     * Última mensagem de erro, preservada mesmo no modo silencioso.
     */
    private string $ultimaMensagemErro = '';

    /**
     * Liga/desliga o modo silencioso.
     */
    public function silenciar(bool $silencioso = true): void
    {
        $this->silencioso = $silencioso;
    }

    /**
     * Indica se o último processo terminou com sucesso.
     */
    public function sucesso(): bool
    {
        return $this->sucesso;
    }

    /**
     * Mensagem final do último processo.
     */
    public function mensagemFinal(): string
    {
        if ($this->mensagemSucesso !== '') {
            return $this->mensagemSucesso;
        }

        if ($this->sucesso) {
            return 'Processo concluído com sucesso.';
        }

        return $this->ultimaMensagemErro !== ''
            ? $this->ultimaMensagemErro
            : 'Não foi possível concluir o processo.';
    }

    /**
     * Envia mensagens de progresso para CLI e navegador de forma centralizada.
     *
     * @param string $mensagem
     * @param string $tipo info|success|warning|error
     */
    private function mensagem(string $mensagem, string $tipo = 'info'): void
    {
        if ($tipo === 'error') {
            $this->ultimaMensagemErro = $mensagem;
        }

        if ($this->silencioso) {
            return;
        }

        if (PHP_SAPI === 'cli') {
            $prefix = match ($tipo) {
                'success' => '✅ ',
                'error'   => '❌ ',
                'warning' => '⚠️ ',
                default   => 'ℹ️ '
            };
            echo $prefix . $mensagem . PHP_EOL;
            return;
        }

        $this->iniciarInterface();

        // Progresso assimptótico: nunca chega a 100% durante os passos,
        // a interface finaliza com a barra em 100%.
        $this->passos++;
        $largura = (int) min(100 * (1 - pow(0.9, $this->passos)), 96);

        $icone = match ($tipo) {
            'success' => '✅',
            'error'   => '❌',
            'warning' => '⚠️',
            default   => 'ℹ️'
        };

        echo "<li class='seeder-passo seeder-passo-{$tipo}'>"
            . "<span class='seeder-icone'>{$icone}</span>"
            . "<span class='seeder-texto'>" . htmlspecialchars($mensagem, ENT_QUOTES, 'UTF-8') . "</span>"
            . "</li>";
        echo "<script>document.getElementById('seederProgresso').style.width = '{$largura}%';</script>";
        @ob_flush();
        @flush();
    }

    /**
     * Abre a interface HTML (card centralizado) no navegador.
     *
     * @param string $titulo Título exibido no cabeçalho do card.
     * @param string $subtitulo Subtítulo descritivo abaixo do título.
     */
    private function iniciarInterface(string $titulo = 'Processando...', string $subtitulo = ''): void
    {
        if ($this->silencioso || $this->interfaceIniciada || PHP_SAPI === 'cli') {
            return;
        }
        $this->interfaceIniciada = true;

        if (ob_get_level() == 0) {
            ob_start();
        }
        ob_implicit_flush(true);

        $css = <<<'CSS'
            * { box-sizing: border-box; }
            body {
                margin: 0;
                min-height: 100vh;
                font-family: "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
                background: linear-gradient(135deg, #6366f1 0%, #8b5cf6 35%, #ec4899 100%);
                background-size: 220% 220%;
                animation: seederGradiente 14s ease infinite;
                display: flex;
                align-items: center;
                justify-content: center;
                padding: 32px 16px;
                -webkit-font-smoothing: antialiased;
            }
            @keyframes seederGradiente {
                0%   { background-position: 0% 50%; }
                50%  { background-position: 100% 50%; }
                100% { background-position: 0% 50%; }
            }
            .seeder-card {
                width: min(680px, 100%);
                background: #ffffff;
                border-radius: 22px;
                box-shadow: 0 26px 70px rgba(0, 0, 0, .30);
                overflow: hidden;
                animation: seederCardEntrada .6s cubic-bezier(.22, 1, .36, 1);
            }
            @keyframes seederCardEntrada {
                from { opacity: 0; transform: translateY(28px) scale(.97); }
                to   { opacity: 1; transform: none; }
            }
            .seeder-cabecalho {
                padding: 30px 28px 18px;
                text-align: center;
                color: #1f2937;
            }
            .seeder-spinner {
                width: 64px;
                height: 64px;
                margin: 0 auto 14px;
                display: flex;
                align-items: center;
                justify-content: center;
            }
            .seeder-spinner-anel {
                width: 48px;
                height: 48px;
                border-radius: 50%;
                border: 4px solid #e5e7eb;
                border-top-color: #6366f1;
                animation: seederGirar 1s linear infinite;
            }
            @keyframes seederGirar { to { transform: rotate(360deg); } }
            .seeder-cabecalho h1 {
                margin: 0;
                font-size: 1.45rem;
                font-weight: 700;
                letter-spacing: -.02em;
            }
            .seeder-subtitulo {
                margin: 6px 0 0;
                color: #6b7280;
                font-size: .9rem;
            }
            .seeder-progresso {
                padding: 0 28px 4px;
            }
            .seeder-progresso-barra {
                height: 8px;
                border-radius: 99px;
                background: linear-gradient(90deg, #6366f1, #8b5cf6);
                width: 0%;
                transition: width .5s ease;
                box-shadow: 0 0 14px rgba(99, 102, 241, .55);
            }
            .seeder-passos {
                list-style: none;
                margin: 0;
                padding: 20px 28px 10px;
                max-height: 52vh;
                overflow-y: auto;
            }
            .seeder-passo {
                display: flex;
                align-items: flex-start;
                gap: 12px;
                padding: 11px 14px;
                margin-bottom: 8px;
                border-radius: 12px;
                background: #f9fafb;
                border: 1px solid #f3f4f6;
                animation: seederPassoEntrada .45s cubic-bezier(.22, 1, .36, 1) both;
            }
            @keyframes seederPassoEntrada {
                from { opacity: 0; transform: translateX(-18px); }
                to   { opacity: 1; transform: none; }
            }
            .seeder-icone {
                width: 32px;
                height: 32px;
                flex-shrink: 0;
                border-radius: 50%;
                display: flex;
                align-items: center;
                justify-content: center;
                font-size: 1rem;
                background: #dbeafe;
            }
            .seeder-passo-success .seeder-icone { background: #dcfce7; }
            .seeder-passo-error   .seeder-icone { background: #fee2e2; }
            .seeder-passo-warning .seeder-icone { background: #fef3c7; }
            .seeder-passo-info    .seeder-icone { background: #dbeafe; }
            .seeder-texto {
                font-size: .92rem;
                color: #374151;
                line-height: 1.5;
                padding-top: 5px;
            }
            .seeder-passo-success .seeder-texto { color: #166534; }
            .seeder-passo-error { border-color: #fecaca; background: #fef2f2; }
            .seeder-passo-error .seeder-texto { color: #b91c1c; font-weight: 600; }
            .seeder-passo-warning .seeder-texto { color: #92400e; }
            .seeder-rodape {
                padding: 20px 28px 30px;
                text-align: center;
            }
            .seeder-titulo-final {
                margin: 0;
                font-size: 1.25rem;
                font-weight: 700;
                color: #16a34a;
                text-align: center;
                line-height: 1.4;
            }
            .seeder-titulo-erro {
                color: #b91c1c;
            }
            .seeder-badge-final {
                display: inline-flex;
                align-items: center;
                justify-content: center;
                width: 72px;
                height: 72px;
                margin-bottom: 14px;
                border-radius: 50%;
                font-size: 2rem;
                background: #dcfce7;
                animation: seederPulso 1.2s ease infinite;
            }
            .seeder-badge-final.seeder-badge-erro {
                background: #fee2e2;
                animation: none;
            }
            @keyframes seederPulso {
                0%, 100% { transform: scale(1); }
                50%      { transform: scale(1.15); }
            }
        CSS;

        echo "<!doctype html><html lang='pt-BR'><head>"
            . "<meta charset='utf-8'>"
            . "<meta name='viewport' content='width=device-width, initial-scale=1'>"
            . "<title>{$titulo}</title>"
            . "<style>{$css}</style>"
            . "</head><body>"
            . "<div class='seeder-card'>"
            . "<div class='seeder-cabecalho'>"
            . "<div class='seeder-spinner'><div class='seeder-spinner-anel'></div></div>"
            . "<h1>{$titulo}</h1>"
            . "<p class='seeder-subtitulo'>{$subtitulo}</p>"
            . "</div>"
            . "<div class='seeder-progresso'><div class='seeder-progresso-barra' id='seederProgresso'></div></div>"
            . "<ol class='seeder-passos' id='seederPassos'>";
        @ob_flush();
        @flush();
    }

    /**
     * Fecha a interface HTML, exibindo o resultado final (confete + h3) no browser.
     */
    private function finalizarInterface(): void
    {
        if ($this->silencioso || !$this->interfaceIniciada) {
            return;
        }

        $tituloFinal = $this->sucesso
            ? $this->mensagemSucesso
            : 'Não foi possível concluir o processo.';

        $badge = $this->sucesso
            ? "<div class='seeder-badge-final'>🎉</div>"
            : "<div class='seeder-badge-final seeder-badge-erro'>⚠️</div>";

        echo "</ol>"
            . "<div class='seeder-rodape'>"
            . $badge
            . "<h3 class='seeder-titulo-final" . ($this->sucesso ? '' : ' seeder-titulo-erro') . "'>"
            . htmlspecialchars($tituloFinal, ENT_QUOTES, 'UTF-8')
            . "</h3>"
            . "</div>"
            . "</div>";

        if ($this->sucesso) {
            echo $this->confeteJs();
        }

        echo "<script>document.getElementById('seederProgresso').style.width = '100%';</script>"
            . "</body></html>";
        @ob_flush();
        @flush();
    }

    /**
     * Retorna o JavaScript do efeito confete (canvas, sem dependências externas).
     *
     * @return string
     */
    private function confeteJs(): string
    {
        return <<<'JS'
            <script>
            (function () {
                var canvas = document.createElement('canvas');
                document.body.appendChild(canvas);
                canvas.setAttribute('style', 'position:fixed;top:0;left:0;width:100%;height:100%;pointer-events:none;z-index:9999;');
                canvas.width = window.innerWidth;
                canvas.height = window.innerHeight;
                var ctx = canvas.getContext('2d');
                var cores = ['#f43f5e', '#f59e0b', '#10b981', '#3b82f6', '#8b5cf6', '#ec4899', '#facc15'];
                var partes = [];
                for (var i = 0; i < 180; i++) {
                    partes.push({
                        x: Math.random() * canvas.width,
                        y: -20 - Math.random() * canvas.height,
                        w: 5 + Math.random() * 7,
                        h: 8 + Math.random() * 8,
                        cor: cores[Math.floor(Math.random() * cores.length)],
                        vel: 2 + Math.random() * 3,
                        ang: Math.random() * Math.PI * 2,
                        giro: (Math.random() - 0.5) * 0.2
                    });
                }
                function desenhar() {
                    ctx.clearRect(0, 0, canvas.width, canvas.height);
                    var ativo = false;
                    for (var i = 0; i < partes.length; i++) {
                        var p = partes[i];
                        p.y += p.vel;
                        p.x += Math.sin(p.ang) * 0.7;
                        p.ang += p.giro;
                        ctx.save();
                        ctx.translate(p.x, p.y);
                        ctx.rotate(p.ang);
                        ctx.fillStyle = p.cor;
                        ctx.fillRect(-p.w / 2, -p.h / 2, p.w, p.h);
                        ctx.restore();
                        if (p.y < canvas.height + 60) {
                            ativo = true;
                        }
                    }
                    if (ativo) {
                        requestAnimationFrame(desenhar);
                    } else {
                        if (canvas.parentNode) {
                            canvas.parentNode.removeChild(canvas);
                        }
                    }
                }
                desenhar();
            })();
            </script>
        JS;
    }
}