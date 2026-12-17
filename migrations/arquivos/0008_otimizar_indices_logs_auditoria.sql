-- Migração 0008: Otimizar índices das tabelas de logs e auditoria
-- Data: 2026-09-16
-- Descrição: Adiciona índices compostos para melhorar performance em grandes volumes
--
-- Os índices são criados de forma idempotente: cada CREATE INDEX só é executado
-- quando o índice ainda não existe no banco (consulta em information_schema).
-- Isso permite rodar a migration tanto em bancos novos quanto nos que já
-- possuem esses índices.

-- =====================================================
-- Tabela: logs_atividade
-- =====================================================

-- Índice composto para buscar logs por entidade
SET @sql = IF(
    EXISTS(SELECT 1 FROM information_schema.statistics
           WHERE table_schema = DATABASE() AND table_name = 'logs_atividade' AND index_name = 'idx_log_entidade'),
    'DO 0',
    'CREATE INDEX idx_log_entidade ON logs_atividade(entidade, entidade_id)'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Índice para ordenação por data
SET @sql = IF(
    EXISTS(SELECT 1 FROM information_schema.statistics
           WHERE table_schema = DATABASE() AND table_name = 'logs_atividade' AND index_name = 'idx_log_data'),
    'DO 0',
    'CREATE INDEX idx_log_data ON logs_atividade(cadastrado_em)'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Índice composto para buscar logs de um usuário por período
SET @sql = IF(
    EXISTS(SELECT 1 FROM information_schema.statistics
           WHERE table_schema = DATABASE() AND table_name = 'logs_atividade' AND index_name = 'idx_log_usuario_data'),
    'DO 0',
    'CREATE INDEX idx_log_usuario_data ON logs_atividade(usuario_id, cadastrado_em)'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- =====================================================
-- Tabela: auditoria
-- =====================================================

-- Índice para ordenação por data
SET @sql = IF(
    EXISTS(SELECT 1 FROM information_schema.statistics
           WHERE table_schema = DATABASE() AND table_name = 'auditoria' AND index_name = 'idx_auditoria_data'),
    'DO 0',
    'CREATE INDEX idx_auditoria_data ON auditoria(cadastrado_em)'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Índice composto para buscar auditoria de uma tabela por período
SET @sql = IF(
    EXISTS(SELECT 1 FROM information_schema.statistics
           WHERE table_schema = DATABASE() AND table_name = 'auditoria' AND index_name = 'idx_auditoria_tabela_data'),
    'DO 0',
    'CREATE INDEX idx_auditoria_tabela_data ON auditoria(tabela, cadastrado_em)'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Índice composto para buscar histórico de um registro específico
SET @sql = IF(
    EXISTS(SELECT 1 FROM information_schema.statistics
           WHERE table_schema = DATABASE() AND table_name = 'auditoria' AND index_name = 'idx_auditoria_registro_data'),
    'DO 0',
    'CREATE INDEX idx_auditoria_registro_data ON auditoria(tabela, registro_id, cadastrado_em)'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
