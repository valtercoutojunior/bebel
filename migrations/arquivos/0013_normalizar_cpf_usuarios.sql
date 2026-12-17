-- =============================================================================
-- 0013 — Normaliza os CPFs gravados para apenas dígitos
--
-- Problema: o DatabaseSeeder gravava o CPF já formatado (153.411.444-06),
-- enquanto os formulários gravam somente dígitos (15341144406). Como a coluna
-- tem índice UNIQUE, a regra `unique:usuarios,cpf` — que compara o valor
-- normalizado — não enxergava os registros formatados: o formulário aceitava
-- um CPF já cadastrado e o INSERT estourava a constraint, resultando em
-- "Erro ao criar usuário." em vez de uma mensagem de validação.
--
-- Esta migration remove a máscara de todos os CPFs já gravados, alinhando o
-- banco ao formato usado pela aplicação. A exibição formatada continua
-- sendo feita por Helpers::formatarCpf() nas telas.
--
-- Idempotente: pode ser executada mais de uma vez sem efeito colateral.
-- =============================================================================

-- 1) Se existisse o mesmo CPF gravado em formatos diferentes (ex.: um
--    '153.411.444-06' e outro '15341144406'), a normalização abaixo violaria
--    o índice UNIQUE. Zera o CPF das duplicatas, preservando o registro mais
--    antigo (menor id) de cada grupo.
UPDATE usuarios
SET cpf = NULL
WHERE cpf IS NOT NULL
  AND cpf <> ''
  AND id IN (
      SELECT id FROM (
          SELECT u2.id
          FROM usuarios u2
          INNER JOIN (
              SELECT
                  REPLACE(REPLACE(cpf, '.', ''), '-', '') AS cpf_limpo,
                  MIN(id) AS menor_id
              FROM usuarios
              WHERE cpf IS NOT NULL AND cpf <> ''
              GROUP BY REPLACE(REPLACE(cpf, '.', ''), '-', '')
              HAVING COUNT(*) > 1
          ) AS duplicados
              ON REPLACE(REPLACE(u2.cpf, '.', ''), '-', '') = duplicados.cpf_limpo
          WHERE u2.id <> duplicados.menor_id
      ) AS para_limpar
  );

-- 2) Normaliza: remove pontos e hifens, guardando somente os dígitos.
--    Só toca em linhas que realmente têm máscara.
UPDATE usuarios
SET cpf = REPLACE(REPLACE(cpf, '.', ''), '-', '')
WHERE cpf IS NOT NULL
  AND cpf <> ''
  AND (cpf LIKE '%.%' OR cpf LIKE '%-%');

-- 3) Zera qualquer CPF com caractere não numérico remanescente (lixo antigo),
--    para não deixar um valor que a aplicação não consiga validar.
UPDATE usuarios
SET cpf = NULL
WHERE cpf IS NOT NULL
  AND cpf <> ''
  AND cpf REGEXP '[^0-9]';
