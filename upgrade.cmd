@echo off
setlocal
cd /d "%~dp0"
set "PHP=C:\xampp\php\php.exe"
"%PHP%" bin/init.php || exit /b 1
"%PHP%" bin/console doctrine:migrations:status || exit /b 1
echo Check the database name above. Back up your data before continuing.
echo This adds the missing tables and hashes legacy plaintext passwords.
set "confirm="
set /p "confirm=Type UPGRADE to confirm: "
if not "%confirm%"=="UPGRADE" exit /b 1
"%PHP%" bin/console doctrine:migrations:migrate --no-interaction || exit /b 1
"%PHP%" bin/console app:profiles --hash-legacy || exit /b 1
"%PHP%" bin/console doctrine:schema:validate || exit /b 1
"%PHP%" bin/console app:check-data || exit /b 1
