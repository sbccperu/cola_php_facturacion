@echo off
title Worker de Facturacion Electronica - Nubefact
color 0a

echo =======================================================
echo   INICIANDO WORKER DE FACTURACION ELECTRONICA
echo =======================================================
echo.

:: Detectar ruta del ejecutable PHP de XAMPP
set PHP_BIN=php
if exist "D:\xampp\php\php.exe" (
    set PHP_BIN=D:\xampp\php\php.exe
    echo Detectado PHP en: D:\xampp\php\php.exe
) else if exist "C:\xampp\php\php.exe" (
    set PHP_BIN=C:\xampp\php\php.exe
    echo Detectado PHP en: C:\xampp\php\php.exe
) else (
    echo Usando PHP global desde el PATH
)
echo.

:loop
echo [%date% %time%] Iniciando script worker.php...
%PHP_BIN% -f worker.php
echo.
echo =======================================================
echo WARNING: El script worker.php se detuvo de forma inesperada.
echo Reiniciando en 5 segundos...
echo =======================================================
timeout /t 5
echo.
goto loop
