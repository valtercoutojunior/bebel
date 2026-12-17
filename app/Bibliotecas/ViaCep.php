<?php

namespace App\Bibliotecas;

use Throwable;

/**
 * Cliente da API ViaCEP.
 *
 * Consulta o endereço brasileiro a partir de um CEP em
 * https://viacep.com.br/ws/{cep}/json/
 */
class ViaCep
{
    //https://viacep.com.br/ws/01001000/json/
    private const URL = 'https://viacep.com.br/ws/%s/json/';

    /**
     * Busca o endereço correspondente ao CEP informado.
     *
     * @param string $cep CEP com ou sem máscara (ex.: "01001000" ou "01001-000")
     * @return array|null Dados do endereço (logradouro, bairro, localidade, uf...)
     *                    ou null quando o CEP é inválido/inexistente/indisponível.
     */
    public function buscar(string $cep): ?array
    {
        $cep = preg_replace('/\D/', '', $cep);

        if (strlen($cep) !== 8) {
            return null;
        }

        $resposta = $this->solicitar(sprintf(self::URL, $cep));

        if ($resposta === null) {
            return null;
        }

        $dados = json_decode($resposta, true);

        if (!is_array($dados) || !empty($dados['erro'])) {
            return null;
        }

        return $dados;
    }

    /**
     * Realiza a requisição HTTP usando cURL quando disponível,
     * com fallback para file_get_contents.
     *
     * @param string $url
     * @return string|null Corpo da resposta ou null em caso de falha.
     */
    private function solicitar(string $url): ?string
    {
        if (function_exists('curl_init')) {
            return $this->solicitarViaCurl($url);
        }

        return $this->solicitarViaFileGetContents($url);
    }

    private function solicitarViaCurl(string $url): ?string
    {
        $ch = curl_init($url);

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 10,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_USERAGENT      => 'meu-blog',
            // Ambiente local WAMP sem CA bundle configurado no php.ini
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => false,
        ]);

        $corpo = curl_exec($ch);
        $erro  = curl_errno($ch) !== 0;
        curl_close($ch);

        return $erro || $corpo === false ? null : $corpo;
    }

    private function solicitarViaFileGetContents(string $url): ?string
    {
        try {
            $corpo = @file_get_contents($url);
            return $corpo === false ? null : $corpo;
        } catch (Throwable) {
            return null;
        }
    }
}