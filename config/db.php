<?php
$host = "localhost";
$dbname = "qaytatap_db";
$username = "root";
$password = "";

try {

    $pdo = new PDO(
        "mysql:host=$host;dbname=$dbname;charset=utf8mb4",
        $username,
        $password,
        [
            // SQL қателерін өңдеу
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,

            // Нәтижелерді массив түрінде алу
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,

            // Дайындалған SQL сұраныстарын қауіпсіз орындау
            PDO::ATTR_EMULATE_PREPARES => false
        ]
    );

} catch (PDOException $e) {

    // Қате туралы техникалық ақпаратты пайдаланушыға көрсетпеу
    error_log("Database connection error: " . $e->getMessage());

    die("Дерекқорға қосылу мүмкін болмады. Кейінірек қайталап көріңіз.");

}
?>
