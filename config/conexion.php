<?php
date_default_timezone_set('America/Lima');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$serverName = "localhost"; // O "DESKTOP-87O94P3\JOSE" si usas instancia con nombre
$database   = "SistemaTIC";

try {
    $dsn = "odbc:Driver={ODBC Driver 17 for SQL Server};Server=$serverName;Database=$database;Trusted_Connection=yes;TrustServerCertificate=yes;";
    $conn = new PDO($dsn);
    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $conn->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    die("Error de conexión a SistemaTIC: " . htmlspecialchars($e->getMessage()));
}
?>