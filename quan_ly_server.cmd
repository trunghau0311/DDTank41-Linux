@echo off
chcp 65001 >nul
rem Menu quan ly server Gunny: doi domain, chon loai build, upload, sua mat khau DB, giai nen resource-cache.
cd /d "%~dp0"

rem Tim Git Bash: duong dan mac dinh, ban cai cho user, hoac co trong PATH.
set "BASH="
for %%P in (
  "%ProgramFiles%\Git\bin\bash.exe"
  "%ProgramFiles(x86)%\Git\bin\bash.exe"
  "%LOCALAPPDATA%\Programs\Git\bin\bash.exe"
) do if not defined BASH if exist %%P set "BASH=%%~P"
if not defined BASH (
  for /f "delims=" %%P in ('where bash.exe 2^>nul') do if not defined BASH set "BASH=%%P"
)
if not defined BASH (
  echo Khong tim thay Git Bash. Cai Git for Windows: https://git-scm.com/download/win
  pause
  exit /b 1
)
if not exist "deploy\server-menu.sh" (
  echo Khong tim thay deploy\server-menu.sh. Hay dat file .cmd nay trong thu muc co script do.
  pause
  exit /b 1
)

"%BASH%" deploy/server-menu.sh
set "RC=%ERRORLEVEL%"
if not "%RC%"=="0" (
  echo.
  echo Menu ket thuc voi ma loi %RC%.
  pause
)
exit /b %RC%
