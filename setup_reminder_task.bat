@echo off
title Setup Daily 7-Day Case Reminder Task
echo ============================================================
echo   Registering Windows Scheduled Task: DwarkadhishCaseReminders
echo   Runs daily at 10:00 AM in the background
echo ============================================================
echo.
schtasks /Create /TN "DwarkadhishCaseReminders" /TR "\"%~dp0run_case_reminders.bat\"" /SC DAILY /ST 10:00 /F
if %errorlevel% equ 0 (
    echo.
    echo [OK] Scheduled task "DwarkadhishCaseReminders" created successfully!
    echo      It will run daily at 10:00 AM automatically.
) else (
    echo.
    echo [ERROR] Failed to create scheduled task. Try Right-Click -> Run as Administrator.
)
echo.
pause
