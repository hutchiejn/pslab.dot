@echo off
echo Creating junction for Vite build files...
mklink /J "Application\public\build" "%~dp0assets\build"
echo.
echo Junction created successfully!
echo Press any key to exit...
pause > nul
