@echo off
chcp 65001 >nul
REM ============================================================
REM Restaura um backup do banco de dados
REM Uso: arraste o arquivo .sql para esta janela, ou passe o caminho
REM ============================================================

set DB_HOST=localhost
set DB_USER=root
set DB_PASS=
set DB_NAME=database_meu_blog
set DB_PORT=3306

if "%~1"=="" (
    echo Informe o caminho do arquivo .sql de backup.
    echo Ex.: restaurar.bat storage\backups\backup_xxx.sql
    pause
    exit /b 1
)

set ARQUIVO=%~1

if not exist "%ARQUIVO%" (
    echo Arquivo nao encontrado: %ARQUIVO%
    pause
    exit /b 1
)

echo Restaurando %ARQUIVO% no banco %DB_NAME% ...

mysql -h %DB_HOST% -P %DB_PORT% -u %DB_USER% %DB_PASS% %DB_NAME% < "%ARQUIVO%"

if %errorlevel%==0 (
    echo Restauracao concluida com sucesso.
) else (
    echo ERRO ao restaurar o backup.
)

pause