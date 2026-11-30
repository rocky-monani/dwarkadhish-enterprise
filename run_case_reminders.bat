@echo off
cd /d "%~dp0"
set "PHP_EXE=D:\xampp\php\php.exe"
if not exist "%PHP_EXE%" set "PHP_EXE=php"
"%PHP_EXE%" artisan cases:send-reminders >> "%~dp0storage\logs\case-reminders.log" 2>&1
