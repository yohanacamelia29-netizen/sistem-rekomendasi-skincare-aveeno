@echo off
setlocal
cd /d "%~dp0"

where php >nul 2>nul
if %errorlevel%==0 (
  set "PHP=php"
) else if exist "C:\xampp\php\php.exe" (
  set "PHP=C:\xampp\php\php.exe"
) else (
  echo PHP tidak ditemukan. Install PHP 7.3+ atau XAMPP, lalu jalankan lagi.
  pause
  exit /b 1
)

echo.
echo  AVEENO SKINCARE AI
echo  Membuka http://127.0.0.1:8000
echo  Tekan Ctrl+C untuk menghentikan server.
echo.
rem Kamera scan wajah bekerja paling baik di Chrome. Buka Chrome jika tersedia.
if exist "C:\Program Files (x86)\Google\Chrome\Application\chrome.exe" (
  start "" "C:\Program Files (x86)\Google\Chrome\Application\chrome.exe" "http://127.0.0.1:8000"
) else if exist "C:\Program Files\Google\Chrome\Application\chrome.exe" (
  start "" "C:\Program Files\Google\Chrome\Application\chrome.exe" "http://127.0.0.1:8000"
) else (
  start "" "http://127.0.0.1:8000"
)
"%PHP%" -S 127.0.0.1:8000 -t public
endlocal
