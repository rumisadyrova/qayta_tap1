<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// CSRF токенін жасау
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

// Жүйеге кірмеген пайдаланушыны тексеру
if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

require_once __DIR__ . "/config/db.php";

$userId = (int) $_SESSION["user_id"];

// Пайдаланушы мәліметтерін алу
$stmt = $pdo->prepare("
    SELECT id, name, email
    FROM users
    WHERE id = :id
");

$stmt->execute([
    ":id" => $userId
]);

$user = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$user) {
    session_destroy();
    header("Location: login.php");
    exit;
}

// Пайдаланушының хабарландыруларын алу
$reportStmt = $pdo->prepare("
    SELECT reports.*, categories.name AS category_name
    FROM reports
    JOIN categories ON reports.category_id = categories.id
    WHERE reports.user_id = :user_id
    ORDER BY reports.created_at DESC
");

$reportStmt->execute([
    ":user_id" => $userId
]);

$myReports = $reportStmt->fetchAll(PDO::FETCH_ASSOC);
?>

<?php include __DIR__ . "/includes/header.php"; ?>

<main class="profile-page">

    <section class="profile-card">

        <h1>Менің профилім</h1>

        <div class="profile-info">

            <p>
                <strong>Аты-жөні:</strong>
                <?= htmlspecialchars($user["name"], ENT_QUOTES, "UTF-8") ?>
            </p>

            <p>
                <strong>Email:</strong>
                <?= htmlspecialchars($user["email"], ENT_QUOTES, "UTF-8") ?>
            </p>

        </div>

    </section>

    <section class="my-reports">

        <h2>Менің хабарландыруларым</h2>

        <p>
            Барлық хабарландыру саны:
            <strong><?= count($myReports) ?></strong>
        </p>

        <?php if (empty($myReports)): ?>

            <div class="empty-state">
                <h3>Сіз әлі хабарландыру қоспадыңыз</h3>
                <a href="create.php">Хабарландыру қосу</a>
            </div>

        <?php else: ?>

            <div class="cards">

                <?php foreach ($myReports as $report): ?>

                    <?php
                    // Хабарландыру түрін тексеру
                    $reportType = in_array(
                        $report["type"],
                        ["lost", "found"],
                        true
                    ) ? $report["type"] : "lost";

                    $typeText = $reportType === "lost"
                        ? "Жоғалды"
                        : "Табылды";
                    ?>

                    <article class="report-card">

                        <div class="card-top">

                            <span class="tag <?= $reportType ?>">
                                <?= $typeText ?>
                            </span>

                            <span class="category">
                                <?= htmlspecialchars(
                                    $report["category_name"],
                                    ENT_QUOTES,
                                    "UTF-8"
                                ) ?>
                            </span>

                        </div>

                        <h3>
                            <?= htmlspecialchars(
                                $report["title"],
                                ENT_QUOTES,
                                "UTF-8"
                            ) ?>
                        </h3>

                        <p class="description">
                            <?= htmlspecialchars(
                                $report["description"] ?? "",
                                ENT_QUOTES,
                                "UTF-8"
                            ) ?>
                        </p>

                        <div class="card-details">

                            <p>
                                <strong>Орны:</strong>
                                <?= htmlspecialchars(
                                    $report["location"] ?? "Көрсетілмеген",
                                    ENT_QUOTES,
                                    "UTF-8"
                                ) ?>
                            </p>

                            <p>
                                <strong>Күні:</strong>
                                <?= htmlspecialchars(
                                    $report["event_date"] ?? "",
                                    ENT_QUOTES,
                                    "UTF-8"
                                ) ?>
                            </p>

                        </div>

                        <div class="card-actions">

                            <a href="edit.php?id=<?= (int)$report["id"] ?>" class="action-btn edit-btn">
                                Өңдеу
                            </a>

                            <!-- CSRF қорғанысы бар жою формасы -->
                            <form
                                method="POST"
                                action="delete.php"
                                onsubmit="return confirm('Бұл хабарландыруды жоюға сенімдісіз бе?')"
                            >

                                <input
                                    type="hidden"
                                    name="id"
                                    value="<?= (int)$report["id"] ?>"
                                >

                                <input
                                    type="hidden"
                                    name="csrf_token"
                                    value="<?= htmlspecialchars(
                                        $_SESSION["csrf_token"],
                                        ENT_QUOTES,
                                        "UTF-8"
                                    ) ?>"
                                >

                                <button type="submit">Жою</button>

                            </form>

                        </div>

                    </article>

                <?php endforeach; ?>

            </div>

        <?php endif; ?>

    </section>

</main>

<?php include __DIR__ . "/includes/footer.php"; ?>
