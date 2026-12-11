@echo off
rem Windows entry point. Same commands as scripts/env.sh.
setlocal
cd /d "%~dp0.."

set "CMD=%~1"
set "ARGS="
:collect
shift
if "%~1"=="" goto run
set ARGS=%ARGS% %1
goto collect

:run
if "%CMD%"=="init" goto init
if "%CMD%"=="up" goto up
if "%CMD%"=="down" goto down
if "%CMD%"=="shell" goto shell
if "%CMD%"=="artisan" goto artisan
if "%CMD%"=="logs" goto logs
echo Usage: scripts\env {init^|up^|down^|shell^|artisan ^<args^>^|logs}
exit /b 1

:init
if not exist .env copy .env.example .env >nul
if not exist app mkdir app
if not exist volumes\state\mysql mkdir volumes\state\mysql
docker compose build || exit /b 1
docker compose run --rm -v "%CD%:/repo" app sh /repo/scripts/init.sh
goto end

:up
docker compose up -d
goto end

:down
docker compose down
goto end

:shell
docker compose exec app bash
goto end

:artisan
docker compose exec app php artisan%ARGS%
goto end

:logs
docker compose logs -f%ARGS%
goto end

:end
exit /b %ERRORLEVEL%
