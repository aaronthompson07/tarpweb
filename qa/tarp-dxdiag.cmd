@echo off
title TARP QA - DXDiag export
echo.
echo This helper only runs the Windows DirectX Diagnostic tool (dxdiag).
echo It will save tarp-dxdiag.txt on your Desktop, then open it.
echo You upload that file on academyroleplay.com/qa afterward.
echo.
pause
set "REPORT=%USERPROFILE%\Desktop\tarp-dxdiag.txt"
dxdiag /t "%REPORT%"
if not exist "%REPORT%" (
  echo.
  echo dxdiag did not create the report. You can still press Win+R, type dxdiag, then Save All Information.
  pause
  exit /b 1
)
echo.
echo Saved: %REPORT%
echo Upload this file on the TARP QA page.
notepad "%REPORT%"
