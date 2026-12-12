@echo off
setlocal
cd /d "%~dp0"
title ZPPSU PHPUnit ACT - Setup and Run

echo ==============================================
echo   ZPPSU COMPLAINT SYSTEM - PHPUnit ACT
 echo ==============================================

where php >nul 2>nul
if errorlevel 1 (
  echo ERROR: PHP was not found. Add C:\xampp\php to PATH or open XAMPP Shell.
  pause
  exit /b 1
)
where composer >nul 2>nul
if errorlevel 1 (
  echo ERROR: Composer was not found in PATH.
  pause
  exit /b 1
)

if not exist "complaint_assignment_helper.php" (
  echo ERROR: Extract this ZIP into your complaint system project root,
  echo beside complaint_assignment_helper.php and notification_helper.php.
  pause
  exit /b 1
)
if not exist "notification_helper.php" (
  echo ERROR: notification_helper.php is missing from this project folder.
  pause
  exit /b 1
)

if not exist "C:\xampp\mysql\bin\mysql.exe" (
  echo ERROR: Could not find C:\xampp\mysql\bin\mysql.exe.
  echo Check that XAMPP is installed in C:\xampp.
  pause
  exit /b 1
)

 echo.
 echo [1/4] Checking PHP extensions...
php -m | findstr /i /c:"mysqli" >nul
if errorlevel 1 (
  echo ERROR: mysqli extension is disabled in your PHP configuration.
  echo Enable extension=mysqli in C:\xampp\php\php.ini, then reopen CMD.
  pause
  exit /b 1
)
php -m | findstr /i /c:"xdebug" >nul
if errorlevel 1 (
  echo WARNING: Xdebug is not loaded. Tests can run, but coverage may not work.
)

 echo.
 echo [2/4] Creating the separate test database (existing data is not deleted)...
"C:\xampp\mysql\bin\mysql.exe" -u root -e "CREATE DATABASE IF NOT EXISTS zppsu_complaint_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
if errorlevel 1 (
  echo ERROR: Could not create the test database. Start MySQL in XAMPP.
  pause
  exit /b 1
)

 echo.
 echo [3/4] Installing PHPUnit dependencies...
if not exist "vendor\autoload.php" (
  call composer install --no-interaction --prefer-dist
) else (
  call composer install --no-interaction --prefer-dist
)
if errorlevel 1 (
  echo ERROR: Composer installation failed. Read the error above.
  pause
  exit /b 1
)

if not exist "coverage" mkdir "coverage"
set XDEBUG_MODE=coverage
 echo.
 echo [4/4] Running PHPUnit tests and generating coverage...
call "vendor\bin\phpunit.bat" --coverage-text --coverage-html "coverage"
set TEST_EXIT=%ERRORLEVEL%
 echo.
if "%TEST_EXIT%"=="0" (
  echo SUCCESS: Tests passed. Coverage HTML is in the coverage folder.
  echo Open coverage\index.html in your browser.
) else (
  echo TESTS FAILED OR COVERAGE COULD NOT BE GENERATED. Review the output above.
)
pause
exit /b %TEST_EXIT%
