<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . "/config/db.php";

// CSRF токенін жасау
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$error = "";
$success = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $name = trim($_POST["name"] ?? "");
    $email = trim($_POST["email"] ?? "");
    $password = $_POST["password"] ?? "";
    $csrfToken = $_POST["csrf_token"] ?? "";

    // CSRF токенін тексеру
    if (!hash_equals($_SESSION["csrf_token"], $csrfToken)) {
        $error = "Қауіпсіздік тексеруінен өтпеді. Бетті жаңартып көріңіз!";

    } elseif ($name === "" || $email === "" || $password === "") {
        $error = "Барлық өрісті толтырыңыз!";

    } elseif (mb_strlen($name) > 100) {
        $error = "Аты-жөніңіз 100 таңбадан аспауы керек!";

    } elseif (strlen($email) > 150) {
        $error = "Email тым ұзын!";

    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Email мекенжайын дұрыс енгізіңіз!";

    } elseif (strlen($password) < 8) {
        $error = "Құпия сөз кемінде 8 таңбадан тұруы керек!";

    } else {

        // Email бұрын тіркелгенін тексеру
        $check = $pdo->prepare("
            SELECT id
            FROM users
            WHERE email = :email
            LIMIT 1
        ");

        $check->execute([
            ":email" => $email
        ]);

        if ($check->fetch()) {
            $error = "Бұл email бұрын тіркелген!";

        } else {

            // Құпиясөзді хештеу
            $hashedPassword = password_hash(
                $password,
                PASSWORD_DEFAULT
            );

            // Жаңа пайдаланушыны тіркеу
            $stmt = $pdo->prepare("
                INSERT INTO users (name, email, password)
                VALUES (:name, :email, :password)
            ");

            try {
                $stmt->execute([
                    ":name" => $name,
                    ":email" => $email,
                    ":password" => $hashedPassword
                ]);

                $success = "Тіркелу сәтті аяқталды! Енді аккаунтыңызға кіре аласыз.";

                // Токенді жаңарту
                $_SESSION["csrf_token"] = bin2hex(random_bytes(32));

            } catch (PDOException $e) {
                $error = "Тіркелу кезінде қате пайда болды. Қайталап көріңіз!";
            }
        }
    }
}
?>

<?php include __DIR__ . "/includes/header.php"; ?>

<main class="content">

    <h1>QaytaTap — Тіркелу</h1>

    <p>Жоғалған заттарды іздеуді бізбен баста!</p>

    <?php if ($error !== ""): ?>

        <p style="color: red;">
            <?= htmlspecialchars($error, ENT_QUOTES, "UTF-8") ?>
        </p>

    <?php endif; ?>

    <?php if ($success !== ""): ?>

        <p style="color: green;">
            <?= htmlspecialchars($success, ENT_QUOTES, "UTF-8") ?>
        </p>

    <?php endif; ?>

    <form method="POST" action="register.php">

        <input
            type="hidden"
            name="csrf_token"
            value="<?= htmlspecialchars($_SESSION["csrf_token"], ENT_QUOTES, "UTF-8") ?>"
        >

        <p>
            <label>Аты-жөніңіз:</label><br>
            <input
                type="text"
                name="name"
                required
                maxlength="100"
                value="<?= htmlspecialchars($_POST["name"] ?? "", ENT_QUOTES, "UTF-8") ?>"
            >
        </p>

        <p>
            <label>Email:</label><br>
            <input
                type="email"
                name="email"
                required
                maxlength="150"
                value="<?= htmlspecialchars($_POST["email"] ?? "", ENT_QUOTES, "UTF-8") ?>"
            >
        </p>

        <p>
            <label>Құпия сөз:</label><br>
            <input
                type="password"
                name="password"
                required
                minlength="8"
            >
        </p>

        <button type="submit">Тіркелу</button>

    </form>

    <p>
        Аккаунтың бар ма?
        <a href="login.php">Кіру</a>
    </p>

    <p>
        <a href="index.php">← Басты бетке оралу</a>
    </p>

</main>

<?php include __DIR__ . "/includes/footer.php"; ?>
