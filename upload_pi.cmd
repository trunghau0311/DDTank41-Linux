@echo off
chcp 65001 >nul
rem Build tren PC, upload len Raspberry Pi, roi khoi dong lai server va xem tien do.
rem Can: Git for Windows (Git Bash), .NET SDK va PuTTY (plink, pscp).
rem Doi dia chi / cong SSH / user / mat khau cua Pi: sua 4 dong duoi (cong 99 tren router NAT vao cong 22 cua Pi) (de trong PI_PASS thi se hoi mat khau).
set PI_HOST=game123.ddns.net
set PI_PORT=99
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
