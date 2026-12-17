<?php

namespace App\Suporte;

use App\Core\FormErros;
use App\Core\Helpers;
use App\Core\Permissoes;
use Twig\Environment;

class Template
{
    private Environment $twig;

    public function __construct(string $diretorio)
    {
        $loader = new \Twig\Loader\FilesystemLoader($diretorio);
        $this->twig = new \Twig\Environment($loader);

        $this->registrarGlobais();
        $this->helpers();
    }

    /**
     * Disponibiliza as constantes do sistema como globais do Twig,
     * permitindo o uso de {{ SITE_NAME }} / {{ SITE_NOME }} nas views.
     * Ele busca as informações diretamente do arquivo configuracoes.php
     */
    private function registrarGlobais(): void
    {
        $this->twig->addGlobal('SITE_NAME', defined('SITE_NOME') ? SITE_NOME : '');
        $this->twig->addGlobal('SITE_NOME', defined('SITE_NOME') ? SITE_NOME : '');
        $this->twig->addGlobal('SITE_DESCRICAO', defined('SITE_DESCRICAO') ? SITE_DESCRICAO : '');
        $this->twig->addGlobal('BASE_URL_SITE', defined('BASE_URL_SITE') ? BASE_URL_SITE : '');
        $this->twig->addGlobal('BASE_URL_ADMIN', defined('BASE_URL_ADMIN') ? BASE_URL_ADMIN : '');
    }


    public function renderizar(string $view, array $dados = []): string
    {
        return $this->twig->render($view, $dados);
    }

    public function helpers(): void
    {

        //------------------------------------------------------
        // Funções para trabalhar com permissoes
        // -----------------------------------------------------
        // Função que verifica se o usuário logado possui uma permissão (por slug)
        $this->twig->addFunction(new \Twig\TwigFunction('temPermissao', fn(string $slug) => Permissoes::temPermissao($slug)));
        // Função que verifica se o usuário logado possui um nível (id, slug ou nome)
        $this->twig->addFunction(new \Twig\TwigFunction('temNivel', fn($nivel) => Permissoes::temNivel($nivel)));
        // Função que verifica se o usuário logado é super administrador
        $this->twig->addFunction(new \Twig\TwigFunction('ehSuperAdmin', fn() => Permissoes::ehSuperAdmin()));
        // Função que verifica se o usuário logado possui acesso ao painel admin
        $this->twig->addFunction(new \Twig\TwigFunction('ehAdministrador', fn() => Permissoes::ehAdministrador()));
        // Função que verifica se o usuário logado esta logado
        $this->twig->addFunction(new \Twig\TwigFunction('logado', fn() => Permissoes::logado()));
        // Função que retorna os níveis de acesso
        $this->twig->addFunction(new \Twig\TwigFunction('niveisAcesso', fn() => Permissoes::niveisAcesso()));
        // Função que retorna os nomes dos níveis de acesso
        $this->twig->addFunction(new \Twig\TwigFunction('niveisAcessoNomes', fn() => Permissoes::niveisAcessoNomes()));
        //-----------------------------------------------------------------------------------------------------------------------

        //Funções para trabalhar as validações do formulário
        // Retorna o valor antigo (old) de um campo após erro de validação
        $this->twig->addFunction(new \Twig\TwigFunction('old', fn(string $campo, mixed $default = '') => FormErros::old($campo, $default)));

        // Monta a classe CSS do campo, incluindo "is-invalid" se houver erro
        $this->twig->addFunction(new \Twig\TwigFunction('classeErro', fn(string $campo, string $base = 'form-control') => FormErros::classe($campo, $base)));

        // Retorna o <div class="invalid-feedback"> pronto (equivalente ao @error do Laravel)
        $this->twig->addFunction(new \Twig\TwigFunction('erro', fn(string $campo) => FormErros::feedbackHtml($campo), ['is_safe' => ['html']]));

        // Verifica se um campo possui erro (útil para lógica condicional na view)
        $this->twig->addFunction(new \Twig\TwigFunction('temErro', fn(string $campo) => FormErros::tem($campo)));

        //-----------------------------------------------------------------------------------------------------------------------
        //Função que retorna a url do site/admin
        $this->twig->addFunction(new \Twig\TwigFunction('url', fn(?string $url = null) => Helpers::url($url)));
        // Função que retorna a saudação de acordo com o horário do dia
        $this->twig->addFunction(new \Twig\TwigFunction('saudacao', fn() => Helpers::saudacao()));
        // Função que retorna o tempo decorrido de acordo com a data enviada
        $this->twig->addFunction(new \Twig\TwigFunction('contarTempoDecorrido', fn($data) => Helpers::contarTempoDecorrido($data)));
        // Função que retorna a data atual
        $this->twig->addFunction(new \Twig\TwigFunction('pegarDataAtual', fn() => Helpers::pegarDataAtual()));
        // Função que gera um slug a partir de uma string
        $this->twig->addFunction(new \Twig\TwigFunction('slug', fn($string) => Helpers::slug($string)));
        // Função que limpa um número, removendo caracteres não numéricos
        $this->twig->addFunction(new \Twig\TwigFunction('limparNumero', fn($string) => Helpers::limparNumero($string)));
        // Função que valida um CPF
        $this->twig->addFunction(new \Twig\TwigFunction('validarCpf', fn($cpf) => Helpers::validarCpf($cpf)));
        // Função que valida um email
        $this->twig->addFunction(new \Twig\TwigFunction('validarEmail', fn($email) => Helpers::validarEmail($email)));
        //Função que valida uma url
        $this->twig->addFunction(new \Twig\TwigFunction('validarUrl', fn($url) => Helpers::validarUrl($url)));
        //Função que valida uma url com filtro php
        $this->twig->addFunction(new \Twig\TwigFunction('validarUrlComFiltroPHP', fn($url) => Helpers::validarUrlComFiltroPHP($url)));
        //Função que verifica p ambiente (local ou produção)
        $this->twig->addFunction(new \Twig\TwigFunction('localhost', fn() => Helpers::localhost()));
        // Função que resume um texto
        $this->twig->addFunction(new \Twig\TwigFunction('resumirTexto', fn($texto, $limite = 100) => Helpers::resumirTexto($texto, $limite)));
        // Função que calcula o tempo de leitura de um texto
        $this->twig->addFunction(new \Twig\TwigFunction('calcularTempoLeitura', fn($texto) => Helpers::calcularTempoLeitura($texto)));
        //Função que formata a data para o formato brasileiro
        $this->twig->addFunction(new \Twig\TwigFunction('formatarDataPtBr', fn($data) => Helpers::formatarDataPtBr($data)));
        //Função que formata um CPF para o padrão brasileiro
        $this->twig->addFunction(new \Twig\TwigFunction('formatarCpf', fn($cpf) => Helpers::formatarCpf($cpf)));
        //Função que formata um telefone para o padrão brasileiro
        $this->twig->addFunction(new \Twig\TwigFunction('formatarTelefone', fn($telefone) => Helpers::formatarTelefone($telefone)));
        //Função que formata a data para o formato extenso em português do Brasil
        $this->twig->addFunction(new \Twig\TwigFunction('formatarDataExtensoPtBr', fn($data) => Helpers::formatarDataExtensoPtBr($data)));
        // Função que retorna as mensagens de flash armazenadas na sessão
        $this->twig->addFunction(new \Twig\TwigFunction('flash', fn() => Helpers::flash(), ['is_safe' => ['html']]));
        //Função que verifica se existe uma sessão de usuário ativa
        $this->twig->addFunction(new \Twig\TwigFunction('usuario', fn() => Permissoes::usuario()));

        //-----------------------------------------------------------------------------------------------------------------------
        // Proteção CSRF: campo oculto pronto para os formulários
        // Uso: {{ csrf_field() }}
        $this->twig->addFunction(new \Twig\TwigFunction('csrf_field', fn() => \App\Core\Csrf::campo(), ['is_safe' => ['html']]));
        // Token CSRF bruto (para uso em JS, ex.: header X-CSRF-TOKEN em fetch/axios)
        $this->twig->addFunction(new \Twig\TwigFunction('csrf_token', fn() => \App\Core\Csrf::token()));
    }
}
