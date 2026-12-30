@echo off
cd /d "%~dp0"
set PHP=C:\xampp\php\php.exe
if not exist "%PHP%" (echo PHP tidak ditemukan di %PHP%. Pasang XAMPP di C:\xampp & pause & exit /b)
netstat -ano | findstr ":3306" | findstr "LISTENING" >nul || start "MySQL - jangan ditutup" /min /d C:\xampp C:\xampp\mysql_start.bat
timeout /t 4 /nobreak >nul
"%PHP%" -S localhost:8000 -t .
