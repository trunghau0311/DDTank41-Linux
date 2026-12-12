@echo off
chcp 65001 >nul
cd /d "%~dp0"
echo Tai hinh anh + am thanh Gunny tu http://gunny.vcdn.vn/ ...
echo Luu vao: deploy\docker\data\resource-cache
echo (Dung bang Ctrl+C, chay lai se tai tiep phan con thieu)
python deploy\download-resources.py --jobs 4 --delay 0.1 %*
pause
