@echo off
title Maragogipe - Painel de Equideos
echo.
echo  ======================================
echo   AGROPECUARIA MARAGOGIPE
echo   Iniciando painel de equideos...
echo  ======================================
echo.

:: Caminho do PHP instalado via Winget
set PHP=%LOCALAPPDATA%\Microsoft\WinGet\Packages\PHP.PHP.8.4_Microsoft.Winget.Source_8wekyb3d8bbwe\php.exe
set EXTDIR=%LOCALAPPDATA%\Microsoft\WinGet\Packages\PHP.PHP.8.4_Microsoft.Winget.Source_8wekyb3d8bbwe\ext

:: Verificar se o PHP existe
if not exist "%PHP%" (
    echo  ERRO: PHP nao encontrado em:
    echo  %PHP%
    echo.
    echo  Verifique se o PHP foi instalado via Winget.
    pause
    exit /b
)

echo  Servidor iniciado em: http://localhost:8000
echo  Abrindo navegador...
echo.
echo  Para encerrar, feche esta janela ou pressione Ctrl+C
echo.

:: Abre o navegador automaticamente apos 2 segundos
start "" cmd /c "timeout /t 2 >nul && start http://localhost:8000"

:: Inicia o servidor PHP com suporte a SQLite
"%PHP%" -d extension_dir="%EXTDIR%" -d extension=pdo_sqlite -d extension=sqlite3 -S localhost:8000

pause
