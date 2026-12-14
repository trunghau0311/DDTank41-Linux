@echo off
chcp 65001 >nul
rem Build tren PC, upload len Raspberry Pi, roi khoi dong lai server va xem tien do.
rem Can: Git for Windows (Git Bash), .NET SDK va PuTTY (plink, pscp).
rem Doi dia chi / cong SSH / user / mat khau cua Pi: sua 4 dong duoi (cong 99 tren router NAT vao cong 22 cua Pi) (de trong PI_PASS thi se hoi mat khau).
set PI_HOST=trunghau0311.ddns.net
set PI_PORT=99
set PI_USER=pi
set PI_PASS=123456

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
