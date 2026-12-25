# AVEENO SKINCARE AI - local development server (PHP built-in server)
$ErrorActionPreference = 'Stop'
Set-Location -LiteralPath $PSScriptRoot

$php = $null
$cmd = Get-Command php -ErrorAction SilentlyContinue
if ($cmd) {
    $php = $cmd.Source
} elseif (Test-Path 'C:\xampp\php\php.exe') {
    $php = 'C:\xampp\php\php.exe'
}

if (-not $php) {
    Write-Host 'PHP tidak ditemukan. Install PHP 7.3+ atau XAMPP, lalu jalankan lagi.' -ForegroundColor Red
    exit 1
}

Write-Host ''
Write-Host ' AVEENO SKINCARE AI' -ForegroundColor DarkYellow
Write-Host ' Membuka http://127.0.0.1:8000'
Write-Host ' Tekan Ctrl+C untuk menghentikan server.'
Write-Host ''

# Kamera scan wajah bekerja paling baik di Chrome. Buka Chrome jika tersedia.
$chrome = @(
    'C:\Program Files (x86)\Google\Chrome\Application\chrome.exe',
    'C:\Program Files\Google\Chrome\Application\chrome.exe'
) | Where-Object { Test-Path $_ } | Select-Object -First 1
if ($chrome) {
    Start-Process -FilePath $chrome -ArgumentList 'http://127.0.0.1:8000'
} else {
    Start-Process 'http://127.0.0.1:8000'
}
& $php -S 127.0.0.1:8000 -t public
