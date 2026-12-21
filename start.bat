@echo off
cd /d "%~dp0"
echo Starting The Academy Roleplay website...
start "" "http://127.0.0.1:8080"
c:\php\php.exe -S 127.0.0.1:8080 router.php
