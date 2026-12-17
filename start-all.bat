@echo off
cd /d "%~dp0"
echo Menyalakan 3 Microservice dan API Gateway...

start "Service Katalog (8001)" C:\xampp\php\php.exe -S 127.0.0.1:8001 service-katalog/index.php
start "Service Pesanan (8002)" C:\xampp\php\php.exe -S 127.0.0.1:8002 service-pesanan/index.php
start "Service Pembayaran (8003)" C:\xampp\php\php.exe -S 127.0.0.1:8003 service-pembayaran/index.php
start "API Gateway (8000)" C:\xampp\php\php.exe -S 0.0.0.0:8000 api-gateway/index.php

echo Semua server (port 8000 - 8003) sudah jalan!
echo Dashboard Observability: http://localhost:8000/dashboard