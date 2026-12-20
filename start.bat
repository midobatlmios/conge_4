@echo off
rem One-click local start: MySQL (XAMPP), queue worker, app, browser. See scripts\start.ps1.
powershell -NoProfile -ExecutionPolicy Bypass -File "%~dp0scripts\start.ps1"
if errorlevel 1 pause
