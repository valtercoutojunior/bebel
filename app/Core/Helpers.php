<?php

namespace App\Core;

use DateTime;
use DateTimeInterface;
use IntlDateFormatter;

class Helpers
{
    /**
     * Função que pega a senha digitada pelo usuário e gera uma senha 
     * segura usando a função nativa do PHP password_hash() com o algoritmo PASSWORD_DEFAULT.
     * 
     * @param string $senha
     * @return string
     */
    public static function gerarSenha(string $senha): string
    {
        return password_hash($senha, PASSWORD_DEFAULT);
    }

    /**
     * Função que vai verificar se a senha digitada pelo usuário na hora do login 
     * é compatível com a que está no banco de dados. Deixando uma senha segura 
     * usando a função nativa do PHP password_verify()
     *
     * @param string $senha
     * @param string $hash
     * @return boolean
     */
    public static function verificarSenha(string $senha, string $hash): bool
    {
        return password_verify($senha, $hash);
    }

    /**
     * Função para validar se a senha possui entre 6 e 50 caracteres
     *
     * @param string $senha
     * @return boolean
     */
    public static function validarSenha(string $senha): bool
    {
        if (mb_strlen($senha) >= 6 && mb_strlen($senha) <= 50) {
            return true;
        }

        return false;
    }

    public static function flash(): ?string
    {
        $sessao = new Sessao();
        $flash = $sessao->flash();
        return $flash ? (string) $flash : null;
    }


/**
     * Função que formata uma data do banco de dados para o formato do Brasil.
     *
     * Aceita string ('2026-03-01 23:45:35') ou DateTimeInterface (quando a
     * coluna possui cast 'datetime' no model).
     *
     * @param string|DateTimeInterface|null $dataBanco
     * @return string
     */
    public static function formatarDataPtBr(string|DateTimeInterface|null $dataBanco): string
    {
        if (is_null($dataBanco) || $dataBanco === '') {
            return '';
        }

        $dataObj = $dataBanco instanceof DateTimeInterface
            ? $dataBanco
            : new DateTime($dataBanco);

        return $dataObj->format('d/m/Y H:i:s');
    }


    /**
     * Função que formata a data do banco de dados para uma data por extenso no formato do Brasil
     * Recebe: 2026-03-01 23:45:35
     * Devolve: 1 de março de 2026
     *
     * @param string|DateTimeInterface|null $dataBanco
     * @return string
     */
    public static function formatarDataExtensoPtBr(string|DateTimeInterface|null $dataBanco): string
    {
        if (is_null($dataBanco) || $dataBanco === '') {
            return '';
        }

        $dataObj = $dataBanco instanceof DateTimeInterface
            ? $dataBanco
            : new DateTime($dataBanco);

        $formatter = new IntlDateFormatter('pt_BR', IntlDateFormatter::LONG,    IntlDateFormatter::NONE);
        return $formatter->format($dataObj);
    }

    /**
     * Exibe o conteúdo de uma variável de forma formatada.
     * @param mixed $debug Conteúdo a ser exibido.
     * @return void
     */
    public static function debug(mixed $debug): void
    {
        print '<pre>';
        print_r($debug);
        print '</pre>';
        exit;
    }


    /**
     * Redireciona o usuário para uma URL
     * 
     * @param string $url A URL para a qual o usuário será redirecionado
     * @return void
     */
    public static function redirecionar(?string $url): void
    {
        header('HTTP/1.1 302 Found');
        $destino = ($url ? self::url($url) : self::url());
        header("Location: {$destino}");
        exit();
    }

    /**
     * Verifica os dígitos do CPF e devolve o motivo da rejeição.
     *
     * É a implementação única do cálculo dos dígitos verificadores: tanto
     * validarCpf() quanto a regra de validação 'cpf' do Request consomem este
     * método, garantindo que o CPF seja conferido sempre da mesma forma.
     *
     * @param string|null $cpf CPF a ser conferido (com ou sem formatação).
     * @return string|null null quando o CPF é válido; caso contrário, a mensagem de erro.
     */
    public static function erroCpf(?string $cpf): ?string
    {
        $cpf = self::limparNumero((string) $cpf);

        if (strlen($cpf) !== 11) {
            return 'O CPF precisa ter 11 dígitos.';
        }

        // Sequências de dígitos iguais (000.000.000-00, 111.111.111-11, ...)
        // passam no cálculo, mas não são CPFs válidos.
        if (preg_match('/^(\d)\1{10}$/', $cpf) === 1) {
            return 'O CPF informado é inválido.';
        }

        for ($t = 9; $t < 11; $t++) {
            $d = 0;

            for ($c = 0; $c < $t; $c++) {
                $d += (int) $cpf[$c] * (($t + 1) - $c);
            }

            $d = (($d % 11) < 2) ? 0 : 11 - ($d % 11);

            if ((int) $cpf[$t] !== $d) {
                return 'O CPF informado é inválido.';
            }
        }

        return null;
    }

    /**
     * Valida se um CPF é válido (dígitos verificadores conferem).
     *
     * Aceita o CPF com ou sem formatação. CPF vazio é considerado INVÁLIDO:
     * quem trata o campo como opcional deve verificar o emptiness antes
     * (as regras de validação usam 'nullable', que já faz isso).
     *
     * @param string|null $cpf CPF a ser validado
     * @return bool True se o CPF for válido, false caso contrário
     */
    public static function validarCpf(?string $cpf): bool
    {
        return self::erroCpf($cpf) === null;
    }


    /**
     * Retira todos os caracteres que não são números de uma string
     *
     * @param string $numero String a ser limpa
     * 
     * @return string String limpa  
     */
    public static function limparNumero(string $numero): string
    {
        return preg_replace('/[^0-9]/', '', $numero);
    }

    /**
     * Formata um CPF para o padrão brasileiro (000.000.000-00).
     *
     * @param string|null $cpf
     * @return string
     */
    public static function formatarCpf(?string $cpf): string
    {
        $cpf = self::limparNumero((string) $cpf);

        if (strlen($cpf) !== 11) {
            return $cpf;
        }

        return substr($cpf, 0, 3) . '.' . substr($cpf, 3, 3) . '.' . substr($cpf, 6, 3) . '-' . substr($cpf, 9, 2);
    }

    /**
     * Formata um telefone brasileiro: (00) 0000-0000 ou (00) 00000-0000.
     *
     * @param string|null $telefone
     * @return string
     */
    public static function formatarTelefone(?string $telefone): string
    {
        $numero = self::limparNumero((string) $telefone);

        if (strlen($numero) < 10 || strlen($numero) > 11) {
            return (string) $telefone;
        }

        $ddd = substr($numero, 0, 2);
        $restante = substr($numero, 2);

        if (strlen($restante) === 9) {
            return '(' . $ddd . ') ' . substr($restante, 0, 5) . '-' . substr($restante, 5);
        }

        return '(' . $ddd . ') ' . substr($restante, 0, 4) . '-' . substr($restante, 4);
    }


    /**
     * Gera um slug a partir de uma string
     *
     * @param string $string String para gerar o slug
     * @return string Slug gerado
     */
    public static function slug(string $string): string
    {
        // Mapa de caracteres especiais para substituição
        $mapa['a'] = 'ÀÁÂÃÄÅÆÇÈÉÊËÌÍÎÏÐÑÒÓÔÕÖØÙÚÛÜüÝÞßàáâãäåæçèéêëìíîïðñòóôõöøùúûýýþÿRr"!@#$%&*()_-+={[}]/?¨|;:.,\\\'<>°ºª  ';
        $mapa['b'] = 'aaaaaaaceeeeiiiidnoooooouuuuuybsaaaaaaaceeeeiiiidnoooooouuuyybyRr                                 ';

        // Converte a string de UTF-8 para ISO-8859-1
        $string = mb_convert_encoding($string, 'ISO-8859-1', 'UTF-8');

        // Converte o mapa de caracteres também para ISO-8859-1
        $mapa_a = mb_convert_encoding($mapa['a'], 'ISO-8859-1', 'UTF-8');

        // Substitui os caracteres especiais na string usando o mapa convertido
        $slug = strtr($string, $mapa_a, $mapa['b']);

        // Remove tags HTML e espaços em branco no início e no final
        $slug = strip_tags(trim($slug));

        // Substitui espaços por hifens
        $slug = str_replace(' ', '-', $slug);

        // Substitui múltiplos hifens consecutivos por um único hifen
        $slug = str_replace(['-----', '----', '---', '--', '-'], '-', $slug);

        // Converte a string para minúsculas e retorna
        return strtolower($slug);
    }


    /**
     * Retorna a data atual formatada no formato brasileiro.    
     *
     * @return string
     */
    public static function pegarDataAtual(): string
    {
        $diaMes = date('d');
        $diaSemana = date('w');
        $mes = date('n') - 1;
        $ano = date('Y');

        $nomesDiasSemana = [
            'Domingo',
            'Segunda-feira',
            'Terça-feira',
            'Quarta-feira',
            'Quinta-feira',
            'Sexta-feira',
            'Sábado'
        ];
        $nomeMes = [
            'Janeiro',
            'Fevereiro',
            'Março',
            'Abril',
            'Maio',
            'Junho',
            'Julho',
            'Agosto',
            'Setembro',
            'Outubro',
            'Novembro',
            'Dezembro'
        ];


        $dataFormatada = $nomesDiasSemana[$diaSemana] . ', ' . $diaMes . ' de ' . $nomeMes[$mes] . ' de ' . $ano;

        return $dataFormatada;
    }


    /**
     * Monta a URL de acordo com o ambiente (produção ou desenvolvimento)
     * 
     * @param string $url A URL a ser montada
     * @return string A URL montada
     */
    public static function url(?string $url = null): string
    {
        $ambiente = (self::localhost() ? URL_DESENVOLVIMENTO : URL_PRODUCAO);

        if ($url === null || $url === '') {
            return $ambiente;
        }

        if (str_starts_with($url, '/')) {
            return "{$ambiente}{$url}";
        }

        return "{$ambiente}/{$url}";
    }


    /**
     * Verifica se o servidor é local (localhost, 127.0.0.1 ou ::1)
     * 
     * @return bool True se o servidor for local, false caso contrário
     */
    public static function localhost(): bool
    {
        $servidor = strtolower(filter_input(INPUT_SERVER, 'SERVER_NAME') ?: ($_SERVER['SERVER_NAME'] ?? ''));

        return in_array($servidor, ['localhost', '127.0.0.1', '::1', '[::1]'], true);
    }


    /**
     * Valida se a URL é válida
     * 
     * @param string $url A URL a ser validada
     * @return bool True se a URL for válida, false caso contrário
     */
    public static function validarUrl(string $url): bool
    {
        if (mb_strlen($url) < 10) {
            return false;
        }

        if (mb_strlen($url) > 2083) {
            return false;
        }

        if (!str_contains($url, '.')) {
            return false;
        }

        if (str_contains($url, 'http//') or str_contains($url, 'https//')) {
            return true;
        }
        return false;
    }


    /**
     * Valida se uma URL é válida usando expressões regulares
     * 
     * @param string $url A URL a ser validada
     * @return bool True se a URL for válida, false caso contrário
     */
    public static function validarUrlComFiltroPHP(string $url): bool
    {
        return filter_var($url, FILTER_VALIDATE_URL);
    }


    /**
     * Valida se um e-mail é válido
     * 
     * @param string $email O e-mail a ser validado
     * @return bool True se o e-mail for válido, false caso contrário
     */
    public static function validarEmail(string $email): bool
    {
        return filter_var($email, FILTER_VALIDATE_EMAIL);
    }


    /**
     * Conta o tempo decorrido a partir da data atual para trás
     * 
     * @param string $data A data no formato Y-m-d H:i:s
     * @return string O tempo decorrido no formato "há X minutos", "há X horas", "há X dias", "há X semanas", "há X meses" ou "há X anos"
     */
    public static function contarTempoDecorrido(string $data): string
    {
        $agora = strtotime(date('Y-m-d H:i:s'));
        $tempoPassado = strtotime($data);
        $diferenca = $agora - $tempoPassado;

        $segundos = $diferenca;
        $minutos  = round($diferenca / 60);
        $horas    = round($diferenca / 3600);
        $dias     = round($diferenca / 86400);
        $semanas  = round($diferenca / 604800);
        $meses    = round($diferenca / 2419200);
        $anos     = round($diferenca / 29030400);

        if ($segundos <= 60) {
            return "agora";
        } elseif ($minutos <= 60) {
            return $minutos == 1 ? "há 1 minuto" : "há $minutos minutos";
        } elseif ($horas <= 24) {
            return $horas == 1 ? "há 1 hora" : "há $horas horas";
        } elseif ($dias <= 7) {
            return $dias == 1 ? "ontem" : "há $dias dias";
        } elseif ($semanas <= 4) {
            return $semanas == 1 ? "há 1 semana" : "há $semanas semanas";
        } elseif ($meses <= 12) {
            return $meses == 1 ? "há 1 mês" : "há $meses meses";
        } else {
            return $anos == 1 ? "há 1 ano" : "há $anos anos";
        }
    }


    /**
     * Formata um valor numérico para o padrão monetário brasileiro (R$)
     * 
     * @param float $valor O valor a ser formatado
     * @return string O valor formatado como string
     */
    public static function formatarValorParaMoedaBR(?float $valor): string
    {
        return number_format(($valor ? $valor : 0), 2, ',', '.');
    }


    /**
     * Formata um numero para números reais separados por pontos e vírgulas
     *
     * @param int $numero O número a ser formatado
     * @return string O número formatado como string    
     */
    public static function formatarValorParaNumero(?int $numero): string
    {
        return number_format($numero ? $numero : 0, 0, '.', '.');
    }


    /**
     * Monta a saudação baseada na hora atual do sistema
     * 
     * @return string
     */
    public static function saudacao(): string
    {
        $hora = date('H');

        if ($hora >= 0 && $hora <= 5) {
            $saudacao = 'boa madrugada';
        } elseif ($hora >= 6 && $hora <= 11) {
            $saudacao = 'bom dia';
        } elseif ($hora >= 12 && $hora <= 17) {
            $saudacao = 'boa tarde';
        } else {
            $saudacao = 'boa noite';
        }
        return $saudacao;
    }


    public static function calcularTempoLeitura(string $texto, int $palavrasPorMinuto = 200)
    {
        // 1. Remove as tags HTML (caso o conteúdo venha de um editor de texto com formatação)
        $textoLimpo = strip_tags($texto);
        // 2. Conta o número de palavras no texto
        $numeroPalavras = str_word_count($textoLimpo);
        if ($numeroPalavras === 0) {
            return 0;
        }

        // 3. Divide as palavras pelo ritmo de leitura e arredonda para cima
        $tempoEstimado = ceil($numeroPalavras / $palavrasPorMinuto);
        // 4. Garante que o tempo mínimo retornado seja 1 minuto
        return max(1, $tempoEstimado);
    }

    /**
     * Resumir texto
     * 
     * @param ?string $texto Texto a ser resumido
     * @param int $limite Limite de caracteres
     * @param string $continue Con
     * @return string Texto resumido
     */
    public static function resumirTexto(string $texto, int $limite, string $continue = '...'): string
    {
        $textoLimpo = trim(strip_tags($texto));
        if (mb_strlen($textoLimpo) <= $limite) {
            return $textoLimpo;
        }

        $parte = mb_substr($textoLimpo, 0, $limite);
        $ultimoEspaco = mb_strrpos($parte, ' ');

        if ($ultimoEspaco !== false) {
            $parte = mb_substr($parte, 0, $ultimoEspaco);
        }

        return rtrim($parte) . $continue;
    }
}
