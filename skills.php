
<?php
session_start();

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

require_once __DIR__ . '/config/database.php';

function e($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

$userId = (int) $_SESSION['user_id'];

/* =========================================
   INFORMATIONS DE L'ETUDIANT
========================================= */

$userStmt = $pdo->prepare("
    SELECT fullname, email, university
    FROM users
    WHERE id = ?
");
$userStmt->execute([$userId]);
$currentUser = $userStmt->fetch(PDO::FETCH_ASSOC);

if (!$currentUser) {
    $_SESSION = [];
    session_destroy();
    header("Location: login.php");
    exit;
}

$firstName = explode(' ', trim($currentUser['fullname']))[0];
$initial = strtoupper(substr($currentUser['fullname'], 0, 1));

/* =========================================
   PROTECTION CSRF
========================================= */

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

/* =========================================
   COMPTEURS DU SIDEBAR
========================================= */

$requestStmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM exchanges
    WHERE receiver_id = ? AND status = 'pending'
");
$requestStmt->execute([$userId]);
$receivedRequests = (int) $requestStmt->fetchColumn();

$notificationStmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM notifications
    WHERE user_id = ? AND is_read = 0
");
$notificationStmt->execute([$userId]);
$unreadNotifications = (int) $notificationStmt->fetchColumn();

/* =========================================
   RECUPERATION DES FILTRES
========================================= */

$search = trim($_GET['search'] ?? '');
$type = $_GET['type'] ?? 'all';
$category = trim($_GET['category'] ?? '');

if (!in_array($type, ['all', 'offer', 'request'], true)) {
    $type = 'all';
}

/* =========================================
   CATEGORIES DISPONIBLES
========================================= */

$categoryStmt = $pdo->query("
    SELECT DISTINCT category
    FROM skills
    WHERE category IS NOT NULL
    AND category <> ''
    ORDER BY category ASC
");

$categories = $categoryStmt->fetchAll(PDO::FETCH_COLUMN);

/* =========================================
   STATISTIQUES
========================================= */

$statsStmt = $pdo->query("
    SELECT
        COUNT(*) AS total,
        SUM(skill_type = 'offer') AS offers,
        SUM(skill_type = 'request') AS requests
    FROM skills
");

$stats = $statsStmt->fetch(PDO::FETCH_ASSOC);

/* =========================================
   CONSTRUCTION DE LA RECHERCHE
========================================= */

$sql = "
    SELECT
        skills.*,
        users.fullname,
        users.university
    FROM skills
    INNER JOIN users ON skills.user_id = users.id
    WHERE 1 = 1
";

$params = [];

if ($type !== 'all') {
    $sql .= " AND skills.skill_type = ?";
    $params[] = $type;
}

if ($category !== '') {
    $sql .= " AND skills.category = ?";
    $params[] = $category;
}

if ($search !== '') {
    $sql .= "
        AND (
            skills.skill_name LIKE ?
            OR skills.description LIKE ?
            OR skills.category LIKE ?
            OR users.fullname LIKE ?
        )
    ";

    $searchValue = '%' . $search . '%';

    $params[] = $searchValue;
    $params[] = $searchValue;
    $params[] = $searchValue;
    $params[] = $searchValue;
}

$sql .= " ORDER BY skills.created_at DESC LIMIT 100";

$skillsStmt = $pdo->prepare($sql);
$skillsStmt->execute($params);
$skills = $skillsStmt->fetchAll(PDO::FETCH_ASSOC);

/* =========================================
   MESSAGES DE CONFIRMATION
========================================= */

$successMessage = '';
$errorMessage = '';

if (isset($_GET['added'])) {
    $successMessage = "Ta compétence a été publiée avec succès.";
} elseif (isset($_GET['updated'])) {
    $successMessage = "Ta compétence a été modifiée avec succès.";
} elseif (isset($_GET['deleted'])) {
    $successMessage = "Ta compétence a été supprimée avec succès.";
}

if (isset($_GET['error'])) {
    switch ($_GET['error']) {
        case 'linked':
            $errorMessage = "Impossible de supprimer cette compétence : elle est liée à un échange.";
            break;

        case 'csrf':
            $errorMessage = "La session a expiré. Recharge la page et réessaie.";
            break;

        case 'notfound':
            $errorMessage = "Cette compétence est introuvable ou ne t'appartient pas.";
            break;

        case 'invalid':
            $errorMessage = "La compétence sélectionnée est invalide.";
            break;

        default:
            $errorMessage = "Une erreur est survenue. Réessaie.";
            break;
    }
}
?>

<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Compétences | SkillSwap Campus</title>

    <link rel="stylesheet" href="assets/css/skills.css?v=12">
</head>

<body class="skills-page">

<div class="dashboard-layout">

    <!-- =================================
         SIDEBAR OFFICIEL
    ================================== -->

    <aside class="sidebar">

        <a href="dashboard.php" class="dashboard-logo">
            SkillSwap<span>Campus</span>
        </a>

        <div class="sidebar-user">

            <div class="sidebar-avatar">
                <?= e($initial) ?>
            </div>

            <div class="sidebar-user-info">
                <strong><?= e($currentUser['fullname']) ?></strong>
                <small>Étudiant</small>
            </div>

        </div>

        <nav class="sidebar-nav">

            <span class="sidebar-label">MENU PRINCIPAL</span>

            <a href="dashboard.php" class="sidebar-link">
                <span class="menu-icon">▦</span>
                <span>Tableau de bord</span>
            </a>

            <a href="skills.php" class="sidebar-link active">
                <span class="menu-icon">✦</span>
                <span>Compétences</span>
            </a>

            <a href="exchanges.php" class="sidebar-link">
                <span class="menu-icon">⇄</span>
                <span>Échanges</span>

                <?php if ($receivedRequests > 0): ?>
                    <span class="sidebar-count">
                        <?= $receivedRequests ?>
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

            <a href="add_skill.php" class="sidebar-link">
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

    <!-- =================================
         CONTENU PRINCIPAL
    ================================== -->

    <main class="dashboard-main">

        <header class="catalog-header">

            <div class="catalog-header-content">

                <p class="catalog-eyebrow">
                    COMMUNAUTÉ SKILLSWAP
                </p>

                <h1>Catalogue des compétences</h1>

                <p>
                    Découvre les talents des autres étudiants
                    et partage les tiens.
                </p>

            </div>

            <a href="add_skill.php" class="catalog-add-button">
                <span>＋</span>
                Ajouter une compétence
            </a>

        </header>

        <!-- MESSAGES -->

        <?php if ($successMessage): ?>
            <div class="catalog-alert success">
                <span>✓</span>
                <?= e($successMessage) ?>
            </div>
        <?php endif; ?>

        <?php if ($errorMessage): ?>
            <div class="catalog-alert error">
                <span>!</span>
                <?= e($errorMessage) ?>
            </div>
        <?php endif; ?>

        <!-- STATISTIQUES -->

        <section class="catalog-stats">

            <article class="catalog-stat-card">
                <div class="catalog-stat-icon blue">◈</div>

                <div class="catalog-stat-content">
                    <p>Total des compétences</p>
                    <h2><?= (int) ($stats['total'] ?? 0) ?></h2>
                </div>
            </article>

            <article class="catalog-stat-card">
                <div class="catalog-stat-icon green">↑</div>

                <div class="catalog-stat-content">
                    <p>Compétences proposées</p>
                    <h2><?= (int) ($stats['offers'] ?? 0) ?></h2>
                </div>
            </article>

            <article class="catalog-stat-card">
                <div class="catalog-stat-icon orange">⌕</div>

                <div class="catalog-stat-content">
                    <p>Compétences recherchées</p>
                    <h2><?= (int) ($stats['requests'] ?? 0) ?></h2>
                </div>
            </article>

        </section>

        <!-- RECHERCHE ET FILTRES -->

        <section class="catalog-filter-section">

            <div class="catalog-section-heading">

                <div>
                    <span class="section-kicker">EXPLORATION</span>
                    <h2>Explorer les compétences</h2>
                    <p>
                        Utilise les filtres pour trouver ce que tu recherches.
                    </p>
                </div>

            </div>

            <form method="GET" action="skills.php" class="catalog-filter-form">

                <div class="catalog-search-field">

                    <label for="search">Recherche</label>

                    <input
                        type="text"
                        id="search"
                        name="search"
                        placeholder="Ex : Python, design, anglais..."
                        value="<?= e($search) ?>"
                    >

                </div>

                <div class="catalog-filter-field">

                    <label for="category">Catégorie</label>

                    <select name="category" id="category">

                        <option value="">Toutes les catégories</option>

                        <?php foreach ($categories as $cat): ?>
                            <option
                                value="<?= e($cat) ?>"
                                <?= $category === $cat ? 'selected' : '' ?>
                            >
                                <?= e($cat) ?>
                            </option>
                        <?php endforeach; ?>

                    </select>

                </div>

                <div class="catalog-filter-field">

                    <label for="type">Type</label>

                    <select name="type" id="type">

                        <option value="all" <?= $type === 'all' ? 'selected' : '' ?>>
                            Toutes les compétences
                        </option>

                        <option value="offer" <?= $type === 'offer' ? 'selected' : '' ?>>
                            Compétences proposées
                        </option>

                        <option value="request" <?= $type === 'request' ? 'selected' : '' ?>>
                            Compétences recherchées
                        </option>

                    </select>

                </div>

                <div class="catalog-filter-buttons">

                    <button type="submit" class="catalog-search-button">
                        <span>⌕</span>
                        Rechercher
                    </button>

                    <a href="skills.php" class="catalog-reset-button">
                        Réinitialiser
                    </a>

                </div>

            </form>

        </section>

        <!-- LISTE DES COMPÉTENCES -->

        <section class="catalog-results">

            <div class="catalog-results-heading">

                <div>
                    <span class="section-kicker">CATALOGUE</span>
                    <h2>Compétences disponibles</h2>
                    <p>
                        <?= count($skills) ?> résultat(s) affiché(s)
                    </p>
                </div>

            </div>

            <?php if (count($skills) > 0): ?>

                <div class="skills-grid">

                    <?php foreach ($skills as $skill): ?>

                        <?php
                            $isOwner = (int) $skill['user_id'] === $userId;
                            $isOffer = $skill['skill_type'] === 'offer';
                        ?>

                        <article class="skill-card">

                            <div class="skill-card-top">

                                <span class="skill-category">
                                    <?= e($skill['category'] ?: 'Autre') ?>
                                </span>

                                <?php if ($isOffer): ?>
                                    <span class="skill-type offer">
                                        Propose
                                    </span>
                                <?php else: ?>
                                    <span class="skill-type request">
                                        Recherche
                                    </span>
                                <?php endif; ?>

                            </div>

                            <h3>
                                <?= e($skill['skill_name']) ?>
                            </h3>

                            <p class="skill-description">
                                <?= e($skill['description'] ?: 'Aucune description disponible.') ?>
                            </p>

                            <div class="skill-owner">

                                <div class="skill-avatar">
                                    <?= e(strtoupper(substr($skill['fullname'], 0, 1))) ?>
                                </div>

                                <div class="skill-owner-info">

                                    <strong>
                                        <?= e($skill['fullname']) ?>
                                    </strong>

                                    <span>
                                        <?= e($skill['university'] ?: 'Étudiant') ?>
                                    </span>

                                </div>

                            </div>

                            <div class="skill-card-actions">

                                <?php if ($isOwner): ?>

                                    <div class="my-skill-label">
                                        <span>✓</span>
                                        Ta compétence
                                    </div>

                                    <div class="my-skill-actions">

                                        <a
                                            href="edit_skill.php?id=<?= (int) $skill['id'] ?>"
                                            class="edit-skill-button"
                                        >
                                            Modifier
                                        </a>

                                        <form
                                            action="delete_skill.php"
                                            method="POST"
                                            onsubmit="return confirm('Veux-tu vraiment supprimer cette compétence ?');"
                                        >

                                            <input
                                                type="hidden"
                                                name="skill_id"
                                                value="<?= (int) $skill['id'] ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="csrf_token"
                                                value="<?= e($_SESSION['csrf_token']) ?>"
                                            >

                                            <button
                                                type="submit"
                                                class="delete-skill-button"
                                            >
                                                Supprimer
                                            </button>

                                        </form>

                                    </div>

                                <?php elseif ($isOffer): ?>

                                    <a
                                        href="request_exchange.php?skill_id=<?= (int) $skill['id'] ?>"
                                        class="skill-action-button"
                                    >
                                        Demander un échange →
                                    </a>

                                <?php else: ?>

                                    <a
                                        href="messages.php?user_id=<?= (int) $skill['user_id'] ?>"
                                        class="skill-action-button contact"
                                    >
                                        Contacter l'étudiant →
                                    </a>

                                <?php endif; ?>

                            </div>

                        </article>

                    <?php endforeach; ?>

                </div>

            <?php else: ?>

                <div class="catalog-empty-state">

                    <div class="empty-icon">◈</div>

                    <h3>Aucune compétence trouvée</h3>

                    <p>
                        Essaie de modifier tes critères de recherche
                        ou ajoute une nouvelle compétence.
                    </p>

                    <a href="add_skill.php" class="catalog-add-button">
                        Ajouter une compétence
                    </a>

                </div>

            <?php endif; ?>

        </section>

        <footer class="dashboard-footer">
            © <?= date('Y') ?> SkillSwap Campus. Tous droits réservés.
        </footer>

    </main>

</div>

</body>
</html>
