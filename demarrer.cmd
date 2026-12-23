@echo off
setlocal
cd /d "%~dp0"
echo Ouvrez http://127.0.0.1:8000/ dans votre navigateur. Arret avec Ctrl+C.
"C:\xampp\php\php.exe" -S 127.0.0.1:8000 -t public
