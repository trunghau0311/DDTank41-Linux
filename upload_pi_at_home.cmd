@echo off
chcp 65001 >nul
rem Build tren PC, upload len Raspberry Pi, roi khoi dong lai server va xem tien do.
rem Can: Git for Windows (Git Bash), .NET SDK va PuTTY (plink, pscp).
rem Doi IP / user / mat khau SSH cua Pi: sua 3 dong duoi (de trong PI_PASS thi se hoi mat khau).
set PI_HOST=192.168.70.230
set PI_PORT=22
set PI_USER=pi
set PI_PASS=123456
rem Link game ghi vao .env tren Pi (de trong = giu nguyen link cu)
set DDTANK_PUBLIC_URL=http://game123.ddns.net:16200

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
