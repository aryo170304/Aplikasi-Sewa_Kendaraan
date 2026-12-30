@echo off
start "" /b cmd /c "timeout /t 6 /nobreak >nul & start http://localhost:8000/index.php"
call "%~dp0server.bat"
