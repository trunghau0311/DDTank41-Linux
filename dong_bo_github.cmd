@echo off
chcp 65001 >nul
rem Dong bo voi GitHub sau khi sua xong va chay on: commit, lay code may kia (git pull), day len (git push).
rem Dung duoc o ca may cong ty va may nha (cung mot nhanh main).

cd /d "%~dp0"
set "BASH=C:\Program Files\Git\bin\bash.exe"
if not exist "%BASH%" (
  echo Khong tim thay Git Bash: %BASH%
  pause
  exit /b 1
)
"%BASH%" deploy/git-sync.sh
