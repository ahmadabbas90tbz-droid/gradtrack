@echo off
REM ==============================================================================
REM GradTrack Windows Task Scheduler Wrapper
REM Executes GradTrack Master Scheduler via PHP CLI
REM Target Timezone: Asia/Karachi (Tuesday-Monday cycle, Saturday reminders, Monday deadlines)
REM ==============================================================================

set PHP_EXE=C:\xampp\php\php.exe
set SCRIPT_PATH=C:\xampp\htdocs\GradTrack\cron\scheduler.php

if not exist "%PHP_EXE%" (
    echo [ERROR] PHP CLI not found at %PHP_EXE%
    exit /b 1
)

if not exist "%SCRIPT_PATH%" (
    echo [ERROR] Scheduler script not found at %SCRIPT_PATH%
    exit /b 1
)

"%PHP_EXE%" "%SCRIPT_PATH%" %*
exit /b %ERRORLEVEL%
