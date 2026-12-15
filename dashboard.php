
<?php
session_start();

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

require_once __DIR__ . '/config/database.php';

$userId = (int) $_SESSION['user_id'];

function e($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function shortText($text, $limit = 110) {
    $text = trim((string) $text);

    if (function_exists('mb_strimwidth')) {
        return mb_strimwidth($text, 0, $limit, '...');
    }

    return strlen($text) > $limit
        ? substr($text, 0, $limit - 3) . '...'
        : $text;
}

/* =========================================
   INFORMATIONS UTILISATEUR
========================================= */

$stmt = $pdo->prepare("
    SELECT fullname, email, university
    FROM users
    WHERE id = ?
    LIMIT 1
");
$stmt->execute([$userId]);
$currentUser = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$currentUser) {
    $_SESSION = [];
    session_destroy();
    header('Location: login.php');
    exit;
}

$userName = $currentUser['fullname'] ?: 'Étudiant';
$firstName = explode(' ', trim($userName))[0];
$userInitial = strtoupper(substr($userName, 0, 1));

/* =========================================
   STATISTIQUES DES COMPÉTENCES
========================================= */

$stmt = $pdo->prepare("
    SELECT
        SUM(CASE WHEN skill_type = 'offer' THEN 1 ELSE 0 END) AS offered,
        SUM(CASE WHEN skill_type = 'request' THEN 1 ELSE 0 END) AS requested
    FROM skills
    WHERE user_id = ?
");
$stmt->execute([$userId]);
$skillStats = $stmt->fetch(PDO::FETCH_ASSOC);

$offeredSkills = (int) ($skillStats['offered'] ?? 0);
$requestedSkills = (int) ($skillStats['requested'] ?? 0);

/* =========================================
   STATISTIQUES DES ÉCHANGES
========================================= */

$stmt = $pdo->prepare("
    SELECT
        COUNT(*) AS total,
        SUM(
            CASE
                WHEN status = 'pending' AND receiver_id = ?
                THEN 1 ELSE 0
            END
        ) AS pending_received,
        SUM(
            CASE
                WHEN status = 'accepted'
                THEN 1 ELSE 0
            END
        ) AS accepted,
        SUM(
            CASE
                WHEN status = 'completed'
                THEN 1 ELSE 0
            END
        ) AS completed
    FROM exchanges
    WHERE sender_id = ? OR receiver_id = ?
");
$stmt->execute([$userId, $userId, $userId]);
$exchangeStats = $stmt->fetch(PDO::FETCH_ASSOC);

$totalExchanges = (int) ($exchangeStats['total'] ?? 0);
$pendingCount = (int) ($exchangeStats['pending_received'] ?? 0);
$acceptedExchanges = (int) ($exchangeStats['accepted'] ?? 0);
$completedExchanges = (int) ($exchangeStats['completed'] ?? 0);

/* =========================================
   NOTIFICATIONS NON LUES
========================================= */

$stmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM notifications
    WHERE user_id = ? AND is_read = 0
");
$stmt->execute([$userId]);
$unreadNotifications = (int) $stmt->fetchColumn();

/* =========================================
   CRÉDITS DE L'ÉTUDIANT
========================================= */

$stmt = $pdo->prepare("
    SELECT
        COALESCE(SUM(amount), 0) AS balance,
        COALESCE(
            SUM(CASE WHEN amount > 0 THEN amount ELSE 0 END),
            0
        ) AS earned,
        COUNT(*) AS transactions_count
    FROM credit_transactions
    WHERE user_id = ?
");
$stmt->execute([$userId]);
$creditStats = $stmt->fetch(PDO::FETCH_ASSOC);

$creditBalance = (float) ($creditStats['balance'] ?? 0);
$creditEarned = (float) ($creditStats['earned'] ?? 0);
$creditTransactionsCount = (int) ($creditStats['transactions_count'] ?? 0);

/* =========================================
   DERNIÈRES OPÉRATIONS DE CRÉDITS
========================================= */

$stmt = $pdo->prepare("
    SELECT amount, transaction_type, description, created_at
    FROM credit_transactions
    WHERE user_id = ?
    ORDER BY created_at DESC, id DESC
    LIMIT 4
");
$stmt->execute([$userId]);
$recentCreditTransactions = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* =========================================
   COMPÉTENCES À DÉCOUVRIR
========================================= */

$stmt = $pdo->prepare("
    SELECT
        skills.id,
        skills.skill_name,
        skills.description,
        skills.category,
        users.fullname,
        users.university
    FROM skills
    INNER JOIN users ON users.id = skills.user_id
    WHERE skills.skill_type = 'offer'
    AND skills.user_id != ?
    ORDER BY skills.created_at DESC
    LIMIT 6
");
$stmt->execute([$userId]);
$recommendedSkills = $stmt->fetchAll(PDO::FETCH_ASSOC);

?>

<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Tableau de bord | SkillSwap Campus</title>

    <!-- CSS COMMUN DE TOUTE L'APPLICATION -->
    <link rel="stylesheet" href="assets/css/skills.css?v=12">

    <!-- CSS PROPRE AU DASHBOARD -->
    <link rel="stylesheet" href="assets/css/dashboard.css?v=3">
</head>

<body class="skills-page dashboard-page">

<div class="dashboard-layout">

    <!-- =====================================
         SIDEBAR IDENTIQUE À EXCHANGES.PHP
    ====================================== -->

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

            <a href="dashboard.php" class="sidebar-link active">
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

            <a href="#credits-section" class="sidebar-link">
                <span class="menu-icon">◈</span>
                <span>Mes crédits</span>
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

    <!-- =====================================
         CONTENU PRINCIPAL
    ====================================== -->

    <main class="dashboard-main">

        <div class="dashboard-content">

            <!-- EN-TÊTE -->

            <header class="dashboard-heading">

                <div>
                    <span class="eyebrow">ESPACE ÉTUDIANT</span>
                    <h1>Tableau de bord</h1>
                    <p>
                        Bienvenue sur ton espace personnel SkillSwap Campus.
                    </p>
                </div>

                <a href="notifications.php" class="dashboard-notification">
                    <span>♢</span>

                    <?php if ($unreadNotifications > 0): ?>
                        <small><?= $unreadNotifications ?></small>
                    <?php endif; ?>
                </a>

            </header>

            <!-- BIENVENUE -->

            <section class="dashboard-welcome">

                <div class="welcome-text-content">

                    <span class="welcome-eyebrow">
                        BIENVENUE SUR SKILLSWAP CAMPUS
                    </span>

                    <h2>Bonjour <?= e($firstName) ?> !</h2>

                    <p>
                        Chaque étudiant possède un talent.
                        Partage le tien, découvre celui des autres
                        et développe de nouvelles compétences.
                    </p>

                    <a href="add_skill.php" class="welcome-button">
                        <span>＋</span>
                        Publier une compétence
                    </a>

                </div>

                <div class="welcome-decoration">
                    <span class="welcome-decoration-icon">✦</span>
                    <strong>Learn. Share. Grow.</strong>
                    <small>La connaissance se partage.</small>
                </div>

            </section>

            <!-- STATISTIQUES -->

            <section class="dashboard-stats">

                <article class="dashboard-stat-card">

                    <div class="stat-icon stat-blue">✦</div>

                    <div class="stat-information">
                        <span>Compétences proposées</span>
                        <strong><?= $offeredSkills ?></strong>
                        <small>Mes talents à partager</small>
                    </div>

                </article>

                <article class="dashboard-stat-card">

                    <div class="stat-icon stat-purple">◎</div>

                    <div class="stat-information">
                        <span>Compétences recherchées</span>
                        <strong><?= $requestedSkills ?></strong>
                        <small>Ce que je souhaite apprendre</small>
                    </div>

                </article>

                <article class="dashboard-stat-card">

                    <div class="stat-icon stat-orange">⇄</div>

                    <div class="stat-information">
                        <span>Mes échanges</span>
                        <strong><?= $totalExchanges ?></strong>
                        <small>Toutes mes demandes</small>
                    </div>

                </article>

                <article class="dashboard-stat-card">

                    <div class="stat-icon stat-green">✓</div>

                    <div class="stat-information">
                        <span>Échanges terminés</span>
                        <strong><?= $completedExchanges ?></strong>
                        <small>Collaborations réussies</small>
                    </div>

                </article>

            </section>

            <!-- CRÉDITS -->

            <section class="dashboard-section" id="credits-section">

                <div class="dashboard-section-heading">
                    <div>
                        <h2>Mon portefeuille</h2>
                        <p>Mes crédits et mes récompenses.</p>
                    </div>
                </div>

                <div class="credit-layout">

                    <div class="credit-wallet">

                        <div class="credit-wallet-top">
                            <div>
                                <span>MON SOLDE</span>
                                <h3>Crédits disponibles</h3>
                            </div>

                            <div class="credit-wallet-icon">◈</div>
                        </div>

                        <div class="credit-balance">
                            <?= number_format($creditBalance, 2, ',', ' ') ?>
                            <span>crédits</span>
                        </div>

                        <div class="credit-wallet-bottom">

                            <div>
                                <small>Total gagné</small>
                                <strong>
                                    <?= number_format($creditEarned, 2, ',', ' ') ?>
                                </strong>
                            </div>

                            <div>
                                <small>Opérations</small>
                                <strong><?= $creditTransactionsCount ?></strong>
                            </div>

                        </div>

                    </div>

                    <div class="credit-history">

                        <div class="credit-history-heading">
                            <div>
                                <h3>Activité récente</h3>
                                <p>Les dernières opérations de ton compte.</p>
                            </div>
                            <span>↗</span>
                        </div>

                        <?php if (count($recentCreditTransactions) > 0): ?>

                            <div class="credit-transaction-list">

                                <?php foreach ($recentCreditTransactions as $transaction): ?>

                                    <?php
                                        $amount = (float) $transaction['amount'];
                                        $positive = $amount >= 0;
                                    ?>

                                    <div class="credit-transaction">

                                        <div class="transaction-icon <?= $positive ? 'positive' : 'negative' ?>">
                                            <?= $positive ? '↗' : '↙' ?>
                                        </div>

                                        <div class="transaction-info">
                                            <strong>
                                                <?= e($transaction['description'] ?: ($positive ? 'Crédits gagnés' : 'Crédits utilisés')) ?>
                                            </strong>

                                            <small>
                                                <?= e(date('d/m/Y', strtotime($transaction['created_at']))) ?>
                                            </small>
                                        </div>

                                        <strong class="transaction-amount <?= $positive ? 'positive-text' : 'negative-text' ?>">
                                            <?= $amount > 0 ? '+' : '' ?><?= number_format($amount, 2, ',', ' ') ?>
                                        </strong>

                                    </div>

                                <?php endforeach; ?>

                            </div>

                        <?php else: ?>

                            <div class="credit-empty">
                                <span>◈</span>
                                <strong>Aucune opération pour le moment</strong>
                                <p>
                                    Termine un échange confirmé pour gagner ton premier crédit.
                                </p>
                            </div>

                        <?php endif; ?>

                        <a href="exchanges.php" class="credit-history-link">
                            Consulter mes échanges →
                        </a>

                    </div>

                </div>

            </section>

            <!-- ÉCHANGES -->

            <section class="dashboard-section">

                <div class="dashboard-section-heading">
                    <div>
                        <h2>Mes échanges</h2>
                        <p>Retrouve rapidement l'état de tes collaborations.</p>
                    </div>

                    <a href="exchanges.php" class="section-link">
                        Voir mes échanges →
                    </a>
                </div>

                <div class="exchange-overview">

                    <div class="exchange-overview-item">
                        <span class="overview-icon pending-overview">◷</span>
                        <div>
                            <small>Demandes reçues en attente</small>
                            <strong><?= $pendingCount ?></strong>
                        </div>
                    </div>

                    <div class="exchange-overview-item">
                        <span class="overview-icon accepted-overview">⇄</span>
                        <div>
                            <small>Échanges acceptés</small>
                            <strong><?= $acceptedExchanges ?></strong>
                        </div>
                    </div>

                    <div class="exchange-overview-item">
                        <span class="overview-icon completed-overview">✓</span>
                        <div>
                            <small>Échanges terminés</small>
                            <strong><?= $completedExchanges ?></strong>
                        </div>
                    </div>

                    <a href="exchanges.php" class="exchange-overview-button">
                        Gérer mes demandes
                        <span>→</span>
                    </a>

                </div>

            </section>

            <!-- COMPÉTENCES À DÉCOUVRIR -->

            <section class="dashboard-section">

                <div class="dashboard-section-heading">
                    <div>
                        <h2>Compétences à découvrir</h2>
                        <p>
                            Découvre ce que les autres étudiants peuvent enseigner.
                        </p>
                    </div>

                    <a href="skills.php" class="section-link">
                        Voir tout le catalogue →
                    </a>
                </div>

                <?php if (count($recommendedSkills) > 0): ?>

                    <div class="recommended-skills-grid">

                        <?php foreach ($recommendedSkills as $skill): ?>

                            <article class="recommended-skill-card">

                                <span class="skill-category">
                                    <?= e($skill['category'] ?: 'Autre') ?>
                                </span>

                                <h3><?= e($skill['skill_name']) ?></h3>

                                <p class="skill-description">
                                    <?= e(shortText($skill['description'] ?? 'Aucune description disponible.')) ?>
                                </p>

                                <div class="skill-owner">
                                    <div class="skill-owner-avatar">
                                        <?= e(strtoupper(substr($skill['fullname'] ?: 'U', 0, 1))) ?>
                                    </div>

                                    <div>
                                        <strong><?= e($skill['fullname']) ?></strong>
                                        <small><?= e($skill['university'] ?: 'Étudiant') ?></small>
                                    </div>
                                </div>

                                <a
                                    href="request_exchange.php?skill_id=<?= (int) $skill['id'] ?>"
                                    class="skill-exchange-button"
                                >
                                    Proposer un échange
                                    <span>→</span>
                                </a>

                            </article>

                        <?php endforeach; ?>

                    </div>

                <?php else: ?>

                    <div class="dashboard-empty">

                        <div class="dashboard-empty-icon">✦</div>

                        <h3>Aucune compétence à découvrir pour le moment</h3>

                        <p>
                            Les compétences proposées par les autres étudiants
                            apparaîtront ici.
                        </p>

                        <a href="skills.php">
                            Explorer le catalogue →
                        </a>

                    </div>

                <?php endif; ?>

            </section>

            <!-- RACCOURCIS -->

            <section class="dashboard-section">

                <div class="dashboard-section-heading">
                    <div>
                        <h2>Accès rapides</h2>
                        <p>Les principales fonctionnalités de ton espace.</p>
                    </div>
                </div>

                <div class="dashboard-shortcuts">

                    <a href="skills.php" class="shortcut-card">
                        <span class="shortcut-icon">✦</span>
                        <div>
                            <strong>Explorer les compétences</strong>
                            <small>Découvrir les talents des étudiants</small>
                        </div>
                        <span class="shortcut-arrow">→</span>
                    </a>

                    <a href="add_skill.php" class="shortcut-card">
                        <span class="shortcut-icon">＋</span>
                        <div>
                            <strong>Partager mon talent</strong>
                            <small>Publier une nouvelle compétence</small>
                        </div>
                        <span class="shortcut-arrow">→</span>
                    </a>

                    <a href="profile.php" class="shortcut-card">
                        <span class="shortcut-icon">♙</span>
                        <div>
                            <strong>Mon profil</strong>
                            <small>Mettre à jour mes informations</small>
                        </div>
                        <span class="shortcut-arrow">→</span>
                    </a>

                </div>

            </section>

            <footer class="dashboard-footer">
                © <?= date('Y') ?> SkillSwap Campus. Tous droits réservés.
            </footer>

        </div>

    </main>

</div>

</body>
</html>
