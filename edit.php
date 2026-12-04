<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Жүйеге кірмеген пайдаланушыны тексеру
if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

require_once __DIR__ . "/config/db.php";

$userId = (int) $_SESSION["user_id"];
$message = "";

// CSRF токенін жасау
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

// Өңделетін хабарландыру ID
$id = filter_input(INPUT_GET, "id", FILTER_VALIDATE_INT);

if (!$id || $id < 1) {
    die("Хабарландыру табылмады.");
}

// Тек өз хабарландыруын алу
$stmt = $pdo->prepare("
    SELECT *
    FROM reports
    WHERE id = :id AND user_id = :user_id
");

$stmt->execute([
    ":id" => $id,
    ":user_id" => $userId
]);

$report = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$report) {
    die("Бұл хабарландыруды өңдеуге рұқсатыңыз жоқ.");
}

// Бастапқы мәндер
$title = $report["title"];
$description = $report["description"] ?? "";
$type = $report["type"];
$location = $report["location"];
$event_date = $report["event_date"] ?? "";
$category_id = (int) $report["category_id"];

// POST сұранысын өңдеу
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $title = trim($_POST["title"] ?? "");
    $description = trim($_POST["description"] ?? "");
    $type = $_POST["type"] ?? "";
    $location = trim($_POST["location"] ?? "");
    $event_date = trim($_POST["event_date"] ?? "");
    $category_id = filter_input(INPUT_POST, "category_id", FILTER_VALIDATE_INT) ?: 0;

    $csrfToken = $_POST["csrf_token"] ?? "";

    // CSRF тексеру
    if (
        !is_string($csrfToken) ||
        empty($_SESSION["csrf_token"]) ||
        !hash_equals($_SESSION["csrf_token"], $csrfToken)
    ) {
        $message = "Қауіпсіздік қатесі. Бетті қайта жүктеңіз.";
    }

    // Міндетті өрістерді тексеру
    elseif (
        $title === "" ||
        $location === "" ||
        !in_array($type, ["lost", "found"], true) ||
        $category_id < 1
    ) {
        $message = "Барлық міндетті өрістерді дұрыс толтырыңыз.";
    }

    // Мәтін ұзындығын тексеру
    elseif (
        mb_strlen($title, "UTF-8") > 200 ||
        mb_strlen($description, "UTF-8") > 2000 ||
        mb_strlen($location, "UTF-8") > 255
    ) {
        $message = "Енгізілген мәтіннің ұзындығы рұқсат етілген шектен асты.";
    }

    // Күнді тексеру
    elseif ($event_date !== "") {

        $dateObject = DateTime::createFromFormat("!Y-m-d", $event_date);

        if (
            !$dateObject ||
            $dateObject->format("Y-m-d") !== $event_date
        ) {
            $message = "Күнді дұрыс форматта таңдаңыз.";
        }
    }

    if ($message === "") {

        // Санаттың бар-жоғын тексеру
        $categoryCheck = $pdo->prepare("
            SELECT id
            FROM categories
            WHERE id = :id
        ");

        $categoryCheck->execute([
            ":id" => $category_id
        ]);

        if (!$categoryCheck->fetch()) {

            $message = "Таңдалған санат табылмады.";

        } else {

            try {

                // Хабарландыруды қауіпсіз жаңарту
                $updateStmt = $pdo->prepare("
                    UPDATE reports
                    SET
                        category_id = :category_id,
                        title = :title,
                        description = :description,
                        type = :type,
                        location = :location,
                        event_date = :event_date
                    WHERE id = :id AND user_id = :user_id
                ");

                $updateStmt->execute([
                    ":category_id" => $category_id,
                    ":title" => $title,
                    ":description" => $description,
                    ":type" => $type,
                    ":location" => $location,
                    ":event_date" => $event_date !== ""
                        ? $event_date
                        : null,
                    ":id" => $id,
                    ":user_id" => $userId
                ]);

                $message = "Хабарландыру сәтті жаңартылды!";

                // CSRF токенін жаңарту
                $_SESSION["csrf_token"] = bin2hex(random_bytes(32));

                // Жаңартылған деректерді қайта алу
                $stmt = $pdo->prepare("
                    SELECT *
                    FROM reports
                    WHERE id = :id AND user_id = :user_id
                ");

                $stmt->execute([
                    ":id" => $id,
                    ":user_id" => $userId
                ]);

                $report = $stmt->fetch(PDO::FETCH_ASSOC);

            } catch (PDOException $e) {

                error_log("Report update error: " . $e->getMessage());

                $message = "Деректерді жаңарту кезінде қате пайда болды.";
            }
        }
    }
}

// Санаттарды алу
$categories = $pdo->query("
    SELECT id, name
    FROM categories
    ORDER BY name ASC
")->fetchAll(PDO::FETCH_ASSOC);

?>

<?php include __DIR__ . "/includes/header.php"; ?>

<main class="content">

    <h1>Хабарландыруды өңдеу</h1>

    <?php if ($message !== ""): ?>
        <p>
            <?= htmlspecialchars($message, ENT_QUOTES, "UTF-8") ?>
        </p>
    <?php endif; ?>

    <form method="POST" action="edit.php?id=<?= (int) $id ?>">

        <input
            type="hidden"
            name="csrf_token"
            value="<?= htmlspecialchars($_SESSION["csrf_token"], ENT_QUOTES, "UTF-8") ?>"
        >

        <p>
            <label>Заттың атауы:</label>

            <input
                type="text"
                name="title"
                value="<?= htmlspecialchars($title, ENT_QUOTES, "UTF-8") ?>"
                required
                maxlength="200"
            >
        </p>

        <p>
            <label>Түрі:</label>

            <select name="type" required>

                <option value="lost" <?= $type === "lost" ? "selected" : "" ?>>
                    Жоғалды
                </option>

                <option value="found" <?= $type === "found" ? "selected" : "" ?>>
                    Табылды
                </option>

            </select>
        </p>

        <p>
            <label>Санаты:</label>

            <select name="category_id" required>

                <?php foreach ($categories as $category): ?>

                    <option
                        value="<?= (int) $category["id"] ?>"
                        <?= $category_id === (int) $category["id"] ? "selected" : "" ?>
                    >
                        <?= htmlspecialchars(
                            $category["name"],
                            ENT_QUOTES,
                            "UTF-8"
                        ) ?>
                    </option>

                <?php endforeach; ?>

            </select>
        </p>

        <p>
            <label>Сипаттамасы:</label>

            <textarea
                name="description"
                rows="4"
                maxlength="2000"
            ><?= htmlspecialchars($description, ENT_QUOTES, "UTF-8") ?></textarea>
        </p>

        <p>
            <label>Қай жерде?</label>

            <input
                type="text"
                name="location"
                value="<?= htmlspecialchars($location, ENT_QUOTES, "UTF-8") ?>"
                required
                maxlength="255"
            >
        </p>

        <p>
            <label>Күні:</label>

            <input
                type="date"
                name="event_date"
                value="<?= htmlspecialchars($event_date, ENT_QUOTES, "UTF-8") ?>"
            >
        </p>

        <button type="submit">
            Өзгерістерді сақтау
        </button>

    </form>

    <p>
        <a href="profile.php">← Профильге оралу</a>
    </p>

</main>

<?php include __DIR__ . "/includes/footer.php"; ?>
