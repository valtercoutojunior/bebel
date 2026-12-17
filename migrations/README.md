# Migrations

Sistema simples de controle de versões de banco de dados.

## Como funciona

- `executar.php` é um script de **linha de comando** que:
  1. Garante a tabela de controle `migrations`;
  2. Cria o baseline inicial (todas as tabelas) chamando `DatabaseSetup` quando você usa `--criar`;
  3. Aplica, em ordem alfabética, os arquivos `.sql` que estiverem em `migrations/arquivos/` e ainda não tiverem sido aplicados;
  4. Registra cada arquivo aplicado para não repetir.

## Uso

```bash
# Primeira vez (cria o banco e todas as tabelas)
php migrations/executar.php --criar

# Depois, para aplicar novas migrations
php migrations/executar.php
```

## Adicionar uma nova mudança de estrutura

Crie um novo arquivo com numeração crescente e só o `SQL` a ser executado:

```
migrations/arquivos/0002_adicionar_coluna_exemplo.sql
```

Conteúdo do arquivo (apenas SQL):

```sql
ALTER TABLE usuarios ADD COLUMN exemplo VARCHAR(100) NULL;
```

**Nunca edite um arquivo que já foi aplicado** — crie um novo com numeração maior.

## Baseline

O arquivo `0000_baseline_database_setup` é o registro simbólico de que o banco
foi criado pela `DatabaseSetup`. Ele não corresponde a um arquivo `.sql` físico,
mas à execução completa das tabelas via PHP.