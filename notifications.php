
<?php
session_start();

require_once __DIR__ . '/config/database.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$userId = (int) $_SESSION['user_id'];

function e($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$error = '';

/* Informations utilisateur */
$stmt = $pdo->prepare("
    SELECT fullname
    FROM users
    WHERE id = ?
");
$stmt->execute([$userId]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$user) {
    session_destroy();
    header('Location: login.php');
    exit;
}

$userName = $user['fullname'] ?: 'Étudiant';
$userInitial = strtoupper(substr($userName, 0, 1));

/* Traitement des actions */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';

    if (!hash_equals($_SESSION['csrf_token'], $token)) {

        $error = "Session expirée. Actualise la page et réessaie.";

    } else {

        $action = $_POST['action'] ?? '';

        if ($action === 'read_all') {

            $stmt = $pdo->prepare("
                UPDATE notifications
                SET is_read = 1
                WHERE user_id = ?
            ");

            $stmt->execute([$userId]);

            header('Location: notifications.php');
            exit;

        } elseif ($action === 'read_one') {

            $notificationId = (int) ($_POST['notification_id'] ?? 0);

            if ($notificationId > 0) {

                $stmt = $pdo->prepare("
                    UPDATE notifications
                    SET is_read = 1
                    WHERE id = ?
                    AND user_id = ?
                ");

                $stmt->execute([$notificationId, $userId]);
            }

            header('Location: notifications.php');
            exit;
        }
    }
}

/* Échanges en attente */
$pendingCount = 0;

try {

    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM exchanges
        WHERE receiver_id = ?
        AND status = 'pending'
    ");

    $stmt->execute([$userId]);

    $pendingCount = (int) $stmt->fetchColumn();

} catch (PDOException $ex) {

    $pendingCount = 0;
}

/* Notifications */
$stmt = $pdo->prepare("
    SELECT *
    FROM notifications
    WHERE user_id = ?
    ORDER BY created_at DESC, id DESC
");

$stmt->execute([$userId]);

$notifications = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* Statistiques */
$total = count($notifications);
$unread = 0;

foreach ($notifications as $notification) {

    if (!(int) $notification['is_read']) {
        $unread++;
    }
}

$read = $total - $unread;

/* Compteur sidebar */
$unreadNotifications = $unread;

?>

<!DOCTYPE html>
<html lang="fr">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Notifications | SkillSwap Campus</title>

    <link rel="stylesheet" href="assets/css/skills.css?v=12">
    <link rel="stylesheet" href="assets/css/notifications.css?v=3">

</head>

<body class="skills-page notifications-page">

<div class="dashboard-layout">

    <!-- SIDEBAR -->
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

            <a href="add_skill.php" class="sidebar-link">
                <span class="menu-icon">＋</span>
                <span>Ajouter une compétence</span>
            </a>

            <a href="notifications.php" class="sidebar-link active">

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

        <div class="notifications-content">

            <!-- EN-TÊTE -->
            <header class="notifications-header">

                <div class="notifications-heading">

                    <span class="notifications-eyebrow">
                        TON ESPACE PERSONNEL
                    </span>

                    <h1>Notifications</h1>

                    <p>
                        Toutes les actualités et les informations
                        concernant ton compte SkillSwap Campus.
                    </p>

                </div>

                <a href="dashboard.php" class="notifications-back-link">
                    <span>←</span>
                    Retour au tableau de bord
                </a>

            </header>

            <?php if ($error): ?>

                <div class="notification-alert">
                    <?= e($error) ?>
                </div>

            <?php endif; ?>

            <!-- STATISTIQUES -->
            <section class="notification-summary">

                <div class="summary-card">

                    <div class="summary-icon total-icon">
                        ♢
                    </div>

                    <div class="summary-info">
                        <span>Total des notifications</span>
                        <strong><?= $total ?></strong>
                    </div>

                </div>

                <div class="summary-card">

                    <div class="summary-icon unread-summary-icon">
                        ●
                    </div>

                    <div class="summary-info">
                        <span>Notifications non lues</span>
                        <strong><?= $unread ?></strong>
                    </div>

                </div>

                <div class="summary-card">

                    <div class="summary-icon read-summary-icon">
                        ✓
                    </div>

                    <div class="summary-info">
                        <span>Notifications lues</span>
                        <strong><?= $read ?></strong>
                    </div>

                </div>

            </section>

            <!-- CENTRE DE NOTIFICATIONS -->
            <section class="notification-panel">

                <div class="panel-heading">

                    <div class="panel-heading-text">

                        <span class="panel-eyebrow">
                            CENTRE D'ACTIVITÉ
                        </span>

                        <h2>Centre de notifications</h2>

                        <p>
                            Retrouve ici les nouvelles demandes,
                            les échanges et les actualités de ton compte.
                        </p>

                    </div>

                    <?php if ($unread > 0): ?>

                        <form method="POST">

                            <input
                                type="hidden"
                                name="csrf_token"
                                value="<?= e($_SESSION['csrf_token']) ?>"
                            >

                            <input
                                type="hidden"
                                name="action"
                                value="read_all"
                            >

                            <button type="submit" class="read-all-btn">
                                ✓ Tout marquer comme lu
                            </button>

                        </form>

                    <?php endif; ?>

                </div>

                <?php if (empty($notifications)): ?>

                    <div class="notifications-empty">

                        <div class="empty-icon">
                            ♢
                        </div>

                        <h3>Aucune notification pour le moment</h3>

                        <p>
                            Tu retrouveras ici les nouvelles demandes,
                            les messages reçus et les actualités de ton compte.
                        </p>

                        <a href="dashboard.php" class="empty-return-btn">
                            Retour au tableau de bord
                        </a>

                    </div>

                <?php else: ?>

                    <div class="notification-list">

                        <?php foreach ($notifications as $notification): ?>

                            <?php
                                $isUnread = !(int) $notification['is_read'];
                            ?>

                            <article class="notification-item <?= $isUnread ? 'unread' : 'read' ?>">

                                <div class="notification-icon <?= $isUnread ? 'notification-icon-unread' : '' ?>">
                                    <?= $isUnread ? '●' : '✓' ?>
                                </div>

                                <div class="notification-content">

                                    <div class="notification-message">

                                        <p>
                                            <?= e($notification['content']) ?>
                                        </p>

                                    </div>

                                    <time>
                                        <span>◷</span>
                                        <?= e(date(
                                            'd/m/Y à H:i',
                                            strtotime($notification['created_at'])
                                        )) ?>
                                    </time>

                                </div>

                                <div class="notification-actions">

                                    <?php if ($isUnread): ?>

                                        <span class="unread-label">
                                            Non lue
                                        </span>

                                        <form method="POST">

                                            <input
                                                type="hidden"
                                                name="csrf_token"
                                                value="<?= e($_SESSION['csrf_token']) ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="action"
                                                value="read_one"
                                            >

                                            <input
                                                type="hidden"
                                                name="notification_id"
                                                value="<?= (int) $notification['id'] ?>"
                                            >

                                            <button
                                                type="submit"
                                                class="read-one-btn"
                                            >
                                                Marquer comme lue
                                            </button>

                                        </form>

                                    <?php else: ?>

                                        <span class="read-label">
                                            <span>✓</span> Lue
                                        </span>

                                    <?php endif; ?>

                                </div>

                            </article>

                        <?php endforeach; ?>

                    </div>

                <?php endif; ?>

            </section>

            <footer class="notifications-footer">
                SkillSwap Campus · Connecter les talents, partager les compétences.
            </footer>

        </div>

    </main>

</div>

</body>
</html>
