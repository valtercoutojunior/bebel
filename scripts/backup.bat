@echo off
chcp 65001 >nul
REM ============================================================
REM Backup do banco de dados (mysqldump) para storage/backups
REM Configure as variáveis abaixo conforme o seu .env
REM ============================================================

set DB_HOST=localhost
set DB_USER=root
set DB_PASS=
set DB_NAME=database_meu_blog
set DB_PORT=3306

set BACKUP_DIR=storage\backups
if not exist "%BACKUP_DIR%" mkdir "%BACKUP_DIR%"

set DATA=%date:~6,4%%date:~3,2%%date:~0,2%
set HORA=%time:~0,2%%time:~3,2%%time:~6,2%
set HORA=%HORA: =0%
set ARQUIVO=%BACKUP_DIR%\backup_%DB_NAME%_%DATA%_%HORA%.sql

echo Criando backup em %ARQUIVO% ...

mysqldump -h %DB_HOST% -P %DB_PORT% -u %DB_USER% %DB_PASS% --single-transaction --routines --triggers %DB_NAME% > "%ARQUIVO%"

if %errorlevel%==0 (
    echo Backup concluido com sucesso.
) else (
    echo ERRO ao criar o backup. Verifique se o mysqldump esta no PATH.
)

pause