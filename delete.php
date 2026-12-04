<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Жүйеге кірмеген пайдаланушыны тексеру
if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

// Тек POST сұранысын қабылдау
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: profile.php");
    exit;
}

require_once __DIR__ . "/config/db.php";

$userId = (int) $_SESSION["user_id"];
$id = filter_input(INPUT_POST, "id", FILTER_VALIDATE_INT);

// CSRF токенін тексеру
$csrfToken = $_POST["csrf_token"] ?? "";

if (
    !is_string($csrfToken) ||
    empty($_SESSION["csrf_token"]) ||
    !hash_equals($_SESSION["csrf_token"], $csrfToken)
) {
    die("Қауіпсіздік қатесі. Сұраныс қабылданбады.");
}

// ID тексеру
if (!$id || $id < 1) {
    die("Хабарландыру табылмады.");
}

// Тек өз хабарландыруын тексеру
$stmt = $pdo->prepare("
    SELECT id
    FROM reports
    WHERE id = :id AND user_id = :user_id
");

$stmt->execute([
    ":id" => $id,
    ":user_id" => $userId
]);

$report = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$report) {
    die("Бұл хабарландыруды жоюға рұқсатыңыз жоқ.");
}

// Хабарландыруды қауіпсіз жою
$deleteStmt = $pdo->prepare("
    DELETE FROM reports
    WHERE id = :id AND user_id = :user_id
");

$deleteStmt->execute([
    ":id" => $id,
    ":user_id" => $userId
]);

// Профильге қайта бағыттау
header("Location: profile.php");
exit;

?>
