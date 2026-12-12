@echo off
chcp 65001 >nul
rem Upload cac file da sua tren may nay len Raspberry Pi, roi build lai server va xem tien do.
rem Can: Git for Windows (Git Bash) va PuTTY (plink, pscp).
rem Doi IP / user Pi: sua 2 dong duoi.
set PI_HOST=192.168.70.230
set PI_USER=pi

cd /d "%~dp0"
set "BASH=C:\Program Files\Git\bin\bash.exe"
if not exist "%BASH%" (
  echo Khong tim thay Git Bash: %BASH%
  pause
  exit /b 1
)
"%BASH%" deploy/upload-to-pi.sh
echo.
pause
