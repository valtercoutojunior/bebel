<?php

namespace App\Services;

use App\Database\Conexao;
use PDO;

class CarouselService
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Conexao::getInstancia();
    }

    public function executar(): void
    {
        $this->ativarCarouselsAgendados();
        $this->desativarCarouselsExpirados();
    }

    private function ativarCarouselsAgendados(): int
    {
        $stmt = $this->db->prepare("
            UPDATE carousels 
            SET status = 'ativo'
            WHERE status = 'inativo' 
              AND inicio_publicacao IS NOT NULL
              AND inicio_publicacao <= NOW()
              AND deletado_em IS NULL
        ");
        $stmt->execute();
        return $stmt->rowCount();
    }

    private function desativarCarouselsExpirados(): int
    {
        $stmt = $this->db->prepare("
            UPDATE carousels 
            SET status = 'inativo'
            WHERE status = 'ativo' 
              AND fim_publicacao IS NOT NULL
              AND fim_publicacao <= NOW()
              AND deletado_em IS NULL
        ");
        $stmt->execute();
        return $stmt->rowCount();
    }
}
