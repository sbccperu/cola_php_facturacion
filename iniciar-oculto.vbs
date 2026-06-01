Set WshShell = CreateObject("WScript.Shell")
' Cambia la ruta a donde este instalado tu php.exe y tu worker.php
WshShell.Run "c:\xampp\php\php.exe d:\cola_facturacion\worker.php", 0, False
