<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . "/config/db.php";

$currentUserId = $_SESSION["user_id"] ?? 0;

// GET параметрлерін алу
$search = trim($_GET["search"] ?? "");
$type = $_GET["type"] ?? "";
$category = $_GET["category"] ?? "";
$date = $_GET["date"] ?? "";
$sort = $_GET["sort"] ?? "newest";

// Санаттарды алу
$categoryStmt = $pdo->query(
    "SELECT id, name FROM categories ORDER BY name ASC"
);
$categories = $categoryStmt->fetchAll(PDO::FETCH_ASSOC);

// Сұрыптау түрін тексеру
if (!in_array($sort, ["newest", "oldest"], true)) {
    $sort = "newest";
}

// Пагинация
$limit = 6;
$page = max(1, (int)($_GET["page"] ?? 1));
$offset = ($page - 1) * $limit;

// WHERE шарттары
$where = [];
$params = [];

// Іздеу
if ($search !== "") {
    $where[] = "(
        reports.title LIKE :search1
        OR reports.description LIKE :search2
        OR reports.location LIKE :search3
    )";

    $searchValue = "%" . $search . "%";

    $params[":search1"] = $searchValue;
    $params[":search2"] = $searchValue;
    $params[":search3"] = $searchValue;
}

// Жоғалған немесе табылған зат
if (in_array($type, ["lost", "found"], true)) {
    $where[] = "reports.type = :type";
    $params[":type"] = $type;
}

// Санат бойынша сүзу
if ($category !== "" && ctype_digit((string)$category)) {
    $where[] = "reports.category_id = :category";
    $params[":category"] = (int)$category;
}

// Дата бойынша сүзу
if (
    $date !== "" &&
    preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)
) {
    $dateObject = DateTime::createFromFormat("!Y-m-d", $date);

    if ($dateObject && $dateObject->format("Y-m-d") === $date) {
        $where[] = "reports.event_date = :date";
        $params[":date"] = $date;
    }
}

// WHERE бөлігін құрастыру
$whereSQL = "";

if (!empty($where)) {
    $whereSQL = " WHERE " . implode(" AND ", $where);
}

// Барлық нәтижелер санын есептеу
$countSQL = "
    SELECT COUNT(*)
    FROM reports
    JOIN categories ON reports.category_id = categories.id
    $whereSQL
";

$countStmt = $pdo->prepare($countSQL);

foreach ($params as $key => $value) {
    $countStmt->bindValue($key, $value);
}

$countStmt->execute();

$totalReports = (int)$countStmt->fetchColumn();

// Жалпы бет санын есептеу
$totalPages = (int)ceil($totalReports / $limit);

if ($totalPages > 0 && $page > $totalPages) {
    $page = $totalPages;
    $offset = ($page - 1) * $limit;
}

// Сұрыптау
$orderSQL = ($sort === "oldest")
    ? "reports.created_at ASC"
    : "reports.created_at DESC";

// Хабарландыруларды алу
$sql = "
    SELECT reports.*, categories.name AS category_name
    FROM reports
    JOIN categories ON reports.category_id = categories.id
    $whereSQL
    ORDER BY $orderSQL
    LIMIT :limit OFFSET :offset
";

$stmt = $pdo->prepare($sql);

foreach ($params as $key => $value) {
    $stmt->bindValue($key, $value);
}

$stmt->bindValue(":limit", $limit, PDO::PARAM_INT);
$stmt->bindValue(":offset", $offset, PDO::PARAM_INT);

$stmt->execute();

$reports = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Жоғалған және табылған заттарды бөлу
$lostReports = array_filter($reports, function ($report) {
    return $report["type"] === "lost";
});

$foundReports = array_filter($reports, function ($report) {
    return $report["type"] === "found";
});

// Бет ауыстырғанда сүзгілерді сақтау
function pageUrl($pageNumber) {
    $params = $_GET;
    $params["page"] = $pageNumber;

    return "index.php?" . http_build_query($params) . "#reports";
}
?>

<?php include __DIR__ . "/includes/header.php"; ?>

<!-- БАСТЫ БӨЛІМ -->
<section class="hero">
    <p class="eyebrow">Тапқаныңды қайтар, жоғалтқаныңды тап!</p>

    <h1>Жоғалттың ба? <span>Бірге табайық!</span></h1>

    <p class="hero-text">
        Жоғалған немесе табылған зат туралы хабарландыруды
        қарап, қажетті ақпаратты оңай ізде.
    </p>

    <form class="search-form" method="GET" action="index.php">

        <input
            type="search"
            name="search"
            placeholder="Заттың атауын немесе орнын жаз..."
            value="<?= htmlspecialchars($search, ENT_QUOTES, "UTF-8") ?>"
        >

        <button type="submit">Іздеу</button>

    </form>

    <div class="filters">
        <a href="index.php">Барлығы</a>

        <a href="index.php?type=lost">Жоғалған заттар</a>

        <a href="index.php?type=found">Табылған заттар</a>
    </div>
</section>

<!-- ХАБАРЛАНДЫРУЛАР -->
<main class="reports-page" id="reports">

    <div class="reports-heading">
        <h1>Заттар туралы хабарландырулар</h1>

        <p>
            Жоғалған немесе табылған заттар туралы
            ақпаратты осы жерден таба аласыз.
        </p>

        <a class="add-button" href="create.php">
            + Хабарландыру қосу
        </a>
    </div>

    <!-- СҮЗУ ЖӘНЕ СҰРЫПТАУ -->
    <form method="GET" action="index.php" class="filter-form">

        <input
            type="hidden"
            name="search"
            value="<?= htmlspecialchars($search, ENT_QUOTES, "UTF-8") ?>"
        >

        <input
            type="hidden"
            name="type"
            value="<?= htmlspecialchars($type, ENT_QUOTES, "UTF-8") ?>"
        >

        <div>
            <label for="category">Санат бойынша:</label>

            <select name="category" id="category">
                <option value="">Барлық санаттар</option>

                <?php foreach ($categories as $cat): ?>
                    <option
                        value="<?= (int)$cat["id"] ?>"
                        <?= (string)$category === (string)$cat["id"] ? "selected" : "" ?>
                    >
                        <?= htmlspecialchars($cat["name"], ENT_QUOTES, "UTF-8") ?>
                    </option>
                <?php endforeach; ?>

            </select>
        </div>

        <div>
            <label for="date">Дата бойынша:</label>

            <input
                type="date"
                name="date"
                id="date"
                value="<?= htmlspecialchars($date, ENT_QUOTES, "UTF-8") ?>"
            >
        </div>

        <div>
            <label for="sort">Сұрыптау:</label>

            <select name="sort" id="sort">

                <option value="newest" <?= $sort === "newest" ? "selected" : "" ?>>
                    Жаңадан ескіге
                </option>

                <option value="oldest" <?= $sort === "oldest" ? "selected" : "" ?>>
                    Ескіден жаңасына
                </option>

            </select>
        </div>

        <button type="submit">Қолдану</button>

        <a href="index.php">Тазалау</a>

    </form>

    <p class="results-info">
        Табылған хабарландыру саны: <strong><?= $totalReports ?></strong>
    </p>

    <!-- ЖОҒАЛҒАН ЗАТТАР -->
    <section class="report-group lost-group">

        <div class="group-heading">
            <div>
                <h2>Жоғалған заттар</h2>
                <p>Иесін күтіп жүрген заттар</p>
            </div>

            <span class="group-count">
                <?= count($lostReports) ?> хабарландыру
            </span>
        </div>

        <div class="cards">

            <?php if (empty($lostReports)): ?>

                <div class="empty-state">
                    <h3>Әзірге жоғалған заттар жоқ</h3>
                    <p>Бұл бөлімде хабарландырулар пайда болады.</p>
                </div>

            <?php else: ?>

                <?php foreach ($lostReports as $report): ?>

                    <article class="report-card">

                        <div class="card-top">
                            <span class="tag lost">Жоғалды</span>

                            <span class="category">
                                <?= htmlspecialchars($report["category_name"], ENT_QUOTES, "UTF-8") ?>
                            </span>
                        </div>

                        <h3>
                            <?= htmlspecialchars($report["title"], ENT_QUOTES, "UTF-8") ?>
                        </h3>

                        <p class="description">
                            <?= htmlspecialchars($report["description"] ?? "", ENT_QUOTES, "UTF-8") ?>
                        </p>

                        <div class="card-details">
                            <p>
                                <strong>Орны:</strong>
                                <?= htmlspecialchars($report["location"] ?? "Көрсетілмеген", ENT_QUOTES, "UTF-8") ?>
                            </p>

                            <?php if (!empty($report["event_date"])): ?>
                                <p>
                                    <strong>Күні:</strong>
                                    <?= htmlspecialchars($report["event_date"], ENT_QUOTES, "UTF-8") ?>
                                </p>
                            <?php endif; ?>
                        </div>

                        <?php if ((int)$report["user_id"] === (int)$currentUserId): ?>

                            <div class="card-actions">

                                <a href="edit.php?id=<?= (int)$report["id"] ?>">
                                    Өңдеу
                                </a>

                                <a
                                    href="delete.php?id=<?= (int)$report["id"] ?>"
                                    onclick="return confirm('Бұл хабарландыруды жоюға сенімдісіз бе?')"
                                >
                                    Жою
                                </a>

                            </div>

                        <?php endif; ?>

                    </article>

                <?php endforeach; ?>

            <?php endif; ?>

        </div>
    </section>

    <!-- ТАБЫЛҒАН ЗАТТАР -->
    <section class="report-group found-group">

        <div class="group-heading">
            <div>
                <h2>Табылған заттар</h2>
                <p>Иелерін іздеп жүрген заттар</p>
            </div>

            <span class="group-count">
                <?= count($foundReports) ?> хабарландыру
            </span>
        </div>

        <div class="cards">

            <?php if (empty($foundReports)): ?>

                <div class="empty-state">
                    <h3>Әзірге табылған заттар жоқ</h3>
                    <p>Бұл бөлімде хабарландырулар пайда болады.</p>
                </div>

            <?php else: ?>

                <?php foreach ($foundReports as $report): ?>

                    <article class="report-card">

                        <div class="card-top">
                            <span class="tag found">Табылды</span>

                            <span class="category">
                                <?= htmlspecialchars($report["category_name"], ENT_QUOTES, "UTF-8") ?>
                            </span>
                        </div>

                        <h3>
                            <?= htmlspecialchars($report["title"], ENT_QUOTES, "UTF-8") ?>
                        </h3>

                        <p class="description">
                            <?= htmlspecialchars($report["description"] ?? "", ENT_QUOTES, "UTF-8") ?>
                        </p>

                        <div class="card-details">
                            <p>
                                <strong>Орны:</strong>
                                <?= htmlspecialchars($report["location"] ?? "Көрсетілмеген", ENT_QUOTES, "UTF-8") ?>
                            </p>

                            <?php if (!empty($report["event_date"])): ?>
                                <p>
                                    <strong>Күні:</strong>
                                    <?= htmlspecialchars($report["event_date"], ENT_QUOTES, "UTF-8") ?>
                                </p>
                            <?php endif; ?>
                        </div>

                        <?php if ((int)$report["user_id"] === (int)$currentUserId): ?>

                            <div class="card-actions">

                                <a href="edit.php?id=<?= (int)$report["id"] ?>">
                                    Өңдеу
                                </a>

                                <a
                                    href="delete.php?id=<?= (int)$report["id"] ?>"
                                    onclick="return confirm('Бұл хабарландыруды жоюға сенімдісіз бе?')"
                                >
                                    Жою
                                </a>

                            </div>

                        <?php endif; ?>

                    </article>

                <?php endforeach; ?>

            <?php endif; ?>

        </div>
    </section>

    <!-- ПАГИНАЦИЯ -->
    <?php if ($totalPages > 1): ?>

        <div class="pagination">

            <?php if ($page > 1): ?>
                <a href="<?= htmlspecialchars(pageUrl($page - 1), ENT_QUOTES, "UTF-8") ?>">
                    « Алдыңғы
                </a>
            <?php endif; ?>

            <?php for ($i = 1; $i <= $totalPages; $i++): ?>

                <a
                    href="<?= htmlspecialchars(pageUrl($i), ENT_QUOTES, "UTF-8") ?>"
                    class="<?= $i === $page ? "active" : "" ?>"
                >
                    <?= $i ?>
                </a>

            <?php endfor; ?>

            <?php if ($page < $totalPages): ?>
                <a href="<?= htmlspecialchars(pageUrl($page + 1), ENT_QUOTES, "UTF-8") ?>">
                    Келесі »
                </a>
            <?php endif; ?>

        </div>

    <?php endif; ?>

</main>

<?php include __DIR__ . "/includes/footer.php"; ?>
