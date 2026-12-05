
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
$messageType = "";

// CSRF токенін жасау
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

// Хабарландыру ID-ін тексеру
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
$location = $report["location"] ?? "";
$event_date = $report["event_date"] ?? "";
$category_id = (int) $report["category_id"];
$categorySelection = (string) $category_id;
$customCategory = "";

// POST сұранысы
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    // POST мәліметтерінің мәтін екенін тексеру
    $title = isset($_POST["title"]) && is_string($_POST["title"])
        ? trim($_POST["title"])
        : "";

    $description = isset($_POST["description"]) && is_string($_POST["description"])
        ? trim($_POST["description"])
        : "";

    $type = isset($_POST["type"]) && is_string($_POST["type"])
        ? $_POST["type"]
        : "";

    $location = isset($_POST["location"]) && is_string($_POST["location"])
        ? trim($_POST["location"])
        : "";

    $event_date = isset($_POST["event_date"]) && is_string($_POST["event_date"])
        ? trim($_POST["event_date"])
        : "";

    $categorySelection = isset($_POST["category_id"]) && is_string($_POST["category_id"])
        ? $_POST["category_id"]
        : "";

    $customCategory = isset($_POST["custom_category"]) && is_string($_POST["custom_category"])
        ? trim($_POST["custom_category"])
        : "";

    $category_id = 0;

    // Санат ID-ін тексеру
    if (
        $categorySelection !== "other" &&
        $categorySelection !== "" &&
        filter_var($categorySelection, FILTER_VALIDATE_INT) !== false
    ) {
        $category_id = (int) $categorySelection;
    }

    $csrfToken = $_POST["csrf_token"] ?? "";

    // CSRF тексеру
    if (
        !is_string($csrfToken) ||
        empty($_SESSION["csrf_token"]) ||
        !hash_equals($_SESSION["csrf_token"], $csrfToken)
    ) {
        $message = "Қауіпсіздік қатесі. Бетті қайта жүктеңіз.";
        $messageType = "error";
    }

    // Міндетті өрістерді тексеру
    elseif (
        $title === "" ||
        $location === "" ||
        !in_array($type, ["lost", "found"], true) ||
        (
            $categorySelection !== "other" &&
            $category_id < 1
        )
    ) {
        $message = "Барлық міндетті өрістерді дұрыс толтырыңыз.";
        $messageType = "error";
    }

    // Басқа санатын тексеру
    elseif (
        $categorySelection === "other" &&
        (
            $customCategory === "" ||
            mb_strlen($customCategory, "UTF-8") > 100
        )
    ) {
        $message = "Өз санатыңызды дұрыс енгізіңіз (100 таңбаға дейін).";
        $messageType = "error";
    }

    // Мәтін ұзындығын тексеру
    elseif (
        mb_strlen($title, "UTF-8") > 200 ||
        mb_strlen($description, "UTF-8") > 2000 ||
        mb_strlen($location, "UTF-8") > 255
    ) {
        $message = "Енгізілген мәтіннің ұзындығы рұқсат етілген шектен асты.";
        $messageType = "error";
    }

    // Күн форматын тексеру
    elseif ($event_date !== "") {

        $dateObject = DateTime::createFromFormat("!Y-m-d", $event_date);

        if (
            !$dateObject ||
            $dateObject->format("Y-m-d") !== $event_date
        ) {
            $message = "Күнді дұрыс форматта таңдаңыз.";
            $messageType = "error";
        }
    }

    // Дерекқорға сақтау
    if ($message === "") {

        try {

            $pdo->beginTransaction();

            // Пайдаланушы өз санатын енгізсе
            if ($categorySelection === "other") {

                $categoryCheck = $pdo->prepare("
                    SELECT id
                    FROM categories
                    WHERE name = :name
                    LIMIT 1
                ");

                $categoryCheck->execute([
                    ":name" => $customCategory
                ]);

                $existingCategory = $categoryCheck->fetch(PDO::FETCH_ASSOC);

                if ($existingCategory) {

                    $category_id = (int) $existingCategory["id"];

                } else {

                    $insertCategory = $pdo->prepare("
                        INSERT INTO categories (name)
                        VALUES (:name)
                    ");

                    $insertCategory->execute([
                        ":name" => $customCategory
                    ]);

                    $category_id = (int) $pdo->lastInsertId();
                }

            } else {

                // Таңдалған санатты тексеру
                $categoryCheck = $pdo->prepare("
                    SELECT id
                    FROM categories
                    WHERE id = :id
                ");

                $categoryCheck->execute([
                    ":id" => $category_id
                ]);

                if (!$categoryCheck->fetch()) {
                    throw new Exception("Санат табылмады.");
                }
            }

            // Хабарландыруды жаңарту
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

            $pdo->commit();

            $message = "Хабарландыру сәтті жаңартылды!";
            $messageType = "success";

            // CSRF токенін жаңарту
            $_SESSION["csrf_token"] = bin2hex(random_bytes(32));

            // Жаңартылған деректерді алу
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

            if ($report) {
                $title = $report["title"];
                $description = $report["description"] ?? "";
                $type = $report["type"];
                $location = $report["location"] ?? "";
                $event_date = $report["event_date"] ?? "";
                $category_id = (int) $report["category_id"];
                $categorySelection = (string) $category_id;
                $customCategory = "";
            }

        } catch (Throwable $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log("Report update error: " . $e->getMessage());

            $message = "Деректерді жаңарту кезінде қате пайда болды.";
            $messageType = "error";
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

        <p class="<?= htmlspecialchars($messageType, ENT_QUOTES, "UTF-8") ?>">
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

            <select name="category_id" id="categorySelect" required>

                <?php foreach ($categories as $category): ?>

                    <option
                        value="<?= (int) $category["id"] ?>"
                        <?= $category_id === (int) $category["id"] ? "selected" : "" ?>
                    >
                        <?= htmlspecialchars($category["name"], ENT_QUOTES, "UTF-8") ?>
                    </option>

                <?php endforeach; ?>

                <option
                    value="other"
                    <?= $categorySelection === "other" ? "selected" : "" ?>
                >
                    Басқа
                </option>

            </select>
        </p>

        <p
            id="customCategoryBox"
            style="display: <?= $categorySelection === "other" ? "block" : "none" ?>;"
        >
            <label>Өз санатыңызды жазыңыз:</label>

            <input
                type="text"
                name="custom_category"
                id="customCategory"
                value="<?= htmlspecialchars($customCategory, ENT_QUOTES, "UTF-8") ?>"
                maxlength="100"
                placeholder="Мысалы: Көзілдірік, Құлаққап..."
                <?= $categorySelection === "other" ? "required" : "" ?>
            >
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

<script>
const categorySelect = document.getElementById("categorySelect");
const customCategoryBox = document.getElementById("customCategoryBox");
const customCategory = document.getElementById("customCategory");

categorySelect.addEventListener("change", function () {

    if (this.value === "other") {
        customCategoryBox.style.display = "block";
        customCategory.required = true;
    } else {
        customCategoryBox.style.display = "none";
        customCategory.required = false;
        customCategory.value = "";
    }

});
</script>

<?php include __DIR__ . "/includes/footer.php"; ?>
