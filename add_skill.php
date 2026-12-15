
<?php
session_start();

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

require_once __DIR__ . '/config/database.php';

$userId = (int) $_SESSION['user_id'];

$error = '';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function e($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

/* Informations utilisateur */
$stmt = $pdo->prepare("SELECT fullname FROM users WHERE id = ?");
$stmt->execute([$userId]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$user) {
    session_destroy();
    header('Location: login.php');
    exit;
}

$userName = $user['fullname'] ?: 'Étudiant';
$userInitial = strtoupper(substr($userName, 0, 1));

/* Échanges en attente */
$pendingCount = 0;

try {
    $count = $pdo->prepare("
        SELECT COUNT(*)
        FROM exchanges
        WHERE receiver_id = ? AND status = 'pending'
    ");
    $count->execute([$userId]);
    $pendingCount = (int) $count->fetchColumn();
} catch (PDOException $ex) {
    $pendingCount = 0;
}

/* Notifications non lues */
$unreadNotifications = 0;

try {
    $count = $pdo->prepare("
        SELECT COUNT(*)
        FROM notifications
        WHERE user_id = ? AND is_read = 0
    ");
    $count->execute([$userId]);
    $unreadNotifications = (int) $count->fetchColumn();
} catch (PDOException $ex) {
    $unreadNotifications = 0;
}

/* Catégories */
$categories = [
    'Informatique et technologie',
    'Langues',
    'Design et créativité',
    'Sciences et mathématiques',
    'Communication',
    'Business et entrepreneuriat',
    'Sport et bien-être',
    'Autre'
];

/* Traitement du formulaire */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (
        !isset($_POST['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
    ) {
        $error = "La session a expiré. Veuillez réessayer.";

    } else {

        $skill_name = trim($_POST['skill_name'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $category = trim($_POST['category'] ?? '');
        $skill_type = $_POST['skill_type'] ?? '';

        if (
            $skill_name === '' ||
            $description === '' ||
            $category === ''
        ) {
            $error = "Veuillez remplir tous les champs.";

        } elseif (
            !in_array($category, $categories, true)
        ) {
            $error = "Veuillez choisir une catégorie valide.";

        } elseif (
            !in_array($skill_type, ['offer', 'request'], true)
        ) {
            $error = "Veuillez choisir un type de compétence valide.";

        } elseif (
            mb_strlen($skill_name) > 150
        ) {
            $error = "Le nom de la compétence est trop long.";

        } else {

            try {
                $stmt = $pdo->prepare("
                    INSERT INTO skills (
                        user_id,
                        skill_name,
                        description,
                        category,
                        skill_type
                    )
                    VALUES (?, ?, ?, ?, ?)
                ");

                $stmt->execute([
                    $userId,
                    $skill_name,
                    $description,
                    $category,
                    $skill_type
                ]);

                header('Location: skills.php?added=1');
                exit;

            } catch (PDOException $ex) {
                $error = "Impossible de publier cette compétence. Réessaie.";
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Ajouter une compétence | SkillSwap Campus</title>

    <link rel="stylesheet" href="assets/css/skills.css?v=12">
    <link rel="stylesheet" href="assets/css/add_skill.css?v=2">
</head>

<body class="skills-page add-skill-page">

<div class="dashboard-layout">

    <!-- SIDEBAR COMMUN -->
    <aside class="sidebar">

        <a href="dashboard.php" class="dashboard-logo">
            SkillSwap<span>Campus</span>
        </a>

        <div class="sidebar-user">

            <div class="sidebar-avatar">
                <?= e($userInitial) ?>
            </div>

            <div class="sidebar-user-info">
                <strong><?= e($userName) ?></strong>
                <small>Étudiant</small>
            </div>

        </div>

        <nav class="sidebar-nav">

            <span class="sidebar-label">MENU PRINCIPAL</span>

            <a href="dashboard.php" class="sidebar-link">
                <span class="menu-icon">▦</span>
                <span>Tableau de bord</span>
            </a>

            <a href="skills.php" class="sidebar-link">
                <span class="menu-icon">✦</span>
                <span>Compétences</span>
            </a>

            <a href="exchanges.php" class="sidebar-link">
                <span class="menu-icon">⇄</span>
                <span>Échanges</span>

                <?php if ($pendingCount > 0): ?>
                    <span class="sidebar-count">
                        <?= $pendingCount ?>
                    </span>
                <?php endif; ?>
            </a>

            <a href="messages.php" class="sidebar-link">
                <span class="menu-icon">✉</span>
                <span>Messages</span>
            </a>

            <span class="sidebar-label">MON ESPACE</span>

            <a href="profile.php" class="sidebar-link">
                <span class="menu-icon">♙</span>
                <span>Mon profil</span>
            </a>

            <a href="add_skill.php" class="sidebar-link active">
                <span class="menu-icon">＋</span>
                <span>Ajouter une compétence</span>
            </a>

            <a href="notifications.php" class="sidebar-link">
                <span class="menu-icon">♢</span>
                <span>Notifications</span>

                <?php if ($unreadNotifications > 0): ?>
                    <span class="sidebar-count">
                        <?= $unreadNotifications ?>
                    </span>
                <?php endif; ?>
            </a>

        </nav>

        <div class="sidebar-bottom">
            <a href="logout.php" class="logout-link">
                <span>↪</span>
                Déconnexion
            </a>
        </div>

    </aside>

    <!-- CONTENU PRINCIPAL -->
    <main class="dashboard-main">

        <header class="add-skill-header">

            <div>
                <span class="add-skill-eyebrow">
                    PARTAGE TES CONNAISSANCES
                </span>

                <h1>Ajouter une compétence</h1>

                <p>
                    Propose ton savoir-faire ou trouve une compétence
                    que tu souhaites apprendre.
                </p>
            </div>

            <a href="skills.php" class="add-skill-back">
                ← Retour aux compétences
            </a>

        </header>

        <?php if ($error): ?>
            <div class="add-skill-alert">
                <?= e($error) ?>
            </div>
        <?php endif; ?>

        <section class="add-skill-layout">

            <div class="add-skill-card">

                <div class="add-skill-card-heading">
                    <div class="add-skill-card-icon">✦</div>

                    <div>
                        <h2>Nouvelle compétence</h2>
                        <p>
                            Complète les informations ci-dessous pour
                            rejoindre la communauté.
                        </p>
                    </div>
                </div>

                <form method="POST" class="add-skill-form">

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= e($_SESSION['csrf_token']) ?>"
                    >

                    <div class="form-group">
                        <label for="skill_name">
                            Nom de la compétence *
                        </label>

                        <input
                            type="text"
                            id="skill_name"
                            name="skill_name"
                            placeholder="Ex : Développement web, Anglais..."
                            maxlength="150"
                            required
                            value="<?= e($_POST['skill_name'] ?? '') ?>"
                        >
                    </div>

                    <div class="form-group">
                        <label for="category">
                            Catégorie *
                        </label>

                        <select id="category" name="category" required>

                            <option value="">
                                Choisir une catégorie
                            </option>

                            <?php foreach ($categories as $cat): ?>
                                <option
                                    value="<?= e($cat) ?>"
                                    <?= (($_POST['category'] ?? '') === $cat) ? 'selected' : '' ?>
                                >
                                    <?= e($cat) ?>
                                </option>
                            <?php endforeach; ?>

                        </select>
                    </div>

                    <div class="form-group">

                        <label>
                            Que souhaites-tu faire ? *
                        </label>

                        <div class="skill-type-options">

                            <label class="type-option">

                                <input
                                    type="radio"
                                    name="skill_type"
                                    value="offer"
                                    <?= (($_POST['skill_type'] ?? 'offer') === 'offer') ? 'checked' : '' ?>
                                >

                                <span class="type-content">
                                    <span class="type-icon">↗</span>

                                    <strong>Je peux enseigner</strong>

                                    <small>
                                        Partager une compétence avec les autres.
                                    </small>
                                </span>

                            </label>

                            <label class="type-option">

                                <input
                                    type="radio"
                                    name="skill_type"
                                    value="request"
                                    <?= (($_POST['skill_type'] ?? '') === 'request') ? 'checked' : '' ?>
                                >

                                <span class="type-content">
                                    <span class="type-icon">＋</span>

                                    <strong>Je veux apprendre</strong>

                                    <small>
                                        Trouver un étudiant qui peut m'aider.
                                    </small>
                                </span>

                            </label>

                        </div>

                    </div>

                    <div class="form-group">

                        <label for="description">
                            Description *
                        </label>

                        <textarea
                            id="description"
                            name="description"
                            rows="5"
                            placeholder="Décris la compétence, ton niveau ou ce que tu souhaites apprendre..."
                            required
                        ><?= e($_POST['description'] ?? '') ?></textarea>

                        <small class="form-hint">
                            Donne suffisamment de détails pour aider
                            les autres étudiants à comprendre ton besoin.
                        </small>

                    </div>

                    <div class="add-skill-actions">

                        <a href="skills.php" class="cancel-skill-btn">
                            Annuler
                        </a>

                        <button type="submit" class="submit-skill-btn">
                            Publier ma compétence →
                        </button>

                    </div>

                </form>

            </div>

            <aside class="add-skill-info">

                <div class="info-icon">✦</div>

                <h3>Apprendre ensemble</h3>

                <p>
                    SkillSwap Campus te permet de partager tes connaissances
                    et d'apprendre auprès d'autres étudiants.
                </p>

                <div class="info-benefit">
                    <span>01</span>
                    <div>
                        <strong>Partage ton savoir</strong>
                        <small>Propose les compétences que tu maîtrises.</small>
                    </div>
                </div>

                <div class="info-benefit">
                    <span>02</span>
                    <div>
                        <strong>Développe tes talents</strong>
                        <small>Découvre de nouvelles compétences.</small>
                    </div>
                </div>

                <div class="info-benefit">
                    <span>03</span>
                    <div>
                        <strong>Échange avec les étudiants</strong>
                        <small>Apprends et progresse en communauté.</small>
                    </div>
                </div>

            </aside>

        </section>

    </main>

</div>

</body>
</html>
