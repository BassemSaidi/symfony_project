@echo off
setlocal
cd /d "%~dp0"
set "PHP=C:\xampp\php\php.exe"
if not exist "%PHP%" (
  echo PHP introuvable. Verifiez le chemin XAMPP dans installer.cmd et demarrer.cmd.
  exit /b 1
)
"%PHP%" -r "exit(PHP_VERSION_ID >= 80200 && extension_loaded('pdo_mysql') ? 0 : 1);" || (
  echo PHP 8.2 minimum et pdo_mysql requis.
  exit /b 1
)
"%PHP%" bin/init.php || exit /b 1
"%PHP%" bin/create-db.php || exit /b 1
"%PHP%" bin/console doctrine:migrations:migrate --no-interaction || exit /b 1
"%PHP%" bin/console doctrine:schema:validate || exit /b 1
"%PHP%" bin/console app:check-data || exit /b 1
echo Installation terminee. Creez votre admin avec php bin/console app:create-admin votre@email puis lancez demarrer.cmd
