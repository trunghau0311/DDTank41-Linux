@echo off
chcp 65001 >nul
cd /d "%~dp0"
call quan_ly_server.cmd
exit /b %ERRORLEVEL%
