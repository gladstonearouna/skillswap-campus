
<?php
session_start();

require_once __DIR__ . '/config/database.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$userId = (int) $_SESSION['user_id'];

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$error = '';
$success = '';

$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$userId]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$user) {
    session_destroy();
    header('Location: login.php');
    exit;
}

/* Mise à jour du profil */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'] ?? '')) {
        $error = "Session expirée. Actualise la page.";
    } else {

        $fullname = trim($_POST['fullname'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $university = trim($_POST['university'] ?? '');
        $bio = trim($_POST['bio'] ?? '');

        if ($fullname === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = "Nom ou adresse e-mail invalide.";
        } elseif (
            mb_strlen($fullname) > 150 ||
            mb_strlen($email) > 150 ||
            mb_strlen($university) > 150 ||
            mb_strlen($bio) > 1000
        ) {
            $error = "Certaines informations dépassent la longueur autorisée.";
        } else {

            $check = $pdo->prepare(
                "SELECT id FROM users WHERE email = ? AND id != ?"
            );
            $check->execute([$email, $userId]);

            if ($check->fetch()) {
                $error = "Cette adresse e-mail est déjà utilisée.";
            } else {

                $picture = $user['profile_picture'] ?? null;

                if (
                    isset($_FILES['profile_picture']) &&
                    $_FILES['profile_picture']['error'] !== UPLOAD_ERR_NO_FILE
                ) {
                    $file = $_FILES['profile_picture'];

                    if ($file['error'] !== UPLOAD_ERR_OK) {
                        $error = "Erreur lors de l'envoi de la photo.";
                    } elseif ($file['size'] > 2 * 1024 * 1024) {
                        $error = "La photo ne doit pas dépasser 2 Mo.";
                    } else {

                        $info = @getimagesize($file['tmp_name']);

                        $types = [
                            'image/jpeg' => 'jpg',
                            'image/png' => 'png',
                            'image/webp' => 'webp'
                        ];

                        if (!$info || !isset($types[$info['mime']])) {
                            $error = "Format d'image non autorisé.";
                        } else {

                            $directory = __DIR__ . '/assets/images/profiles/';

                            if (!is_dir($directory)) {
                                mkdir($directory, 0755, true);
                            }

                            $filename = bin2hex(random_bytes(16))
                                . '.' . $types[$info['mime']];

                            if (move_uploaded_file(
                                $file['tmp_name'],
                                $directory . $filename
                            )) {
                                $picture = 'assets/images/profiles/' . $filename;
                            } else {
                                $error = "Impossible d'enregistrer la photo.";
                            }
                        }
                    }
                }

                if ($error === '') {
                    try {
                        $update = $pdo->prepare("
                            UPDATE users
                            SET fullname = ?,
                                email = ?,
                                university = ?,
                                bio = ?,
                                profile_picture = ?
                            WHERE id = ?
                        ");

                        $update->execute([
                            $fullname,
                            $email,
                            $university,
                            $bio,
                            $picture,
                            $userId
                        ]);

                        $_SESSION['fullname'] = $fullname;
                        $_SESSION['email'] = $email;

                        $success = "Profil mis à jour avec succès.";

                        $stmt = $pdo->prepare(
                            "SELECT * FROM users WHERE id = ?"
                        );
                        $stmt->execute([$userId]);
                        $user = $stmt->fetch(PDO::FETCH_ASSOC);

                    } catch (PDOException $ex) {
                        $error = "Impossible d'enregistrer les modifications.";
                    }
                }
            }
        }
    }
}

/* Statistiques */
$stats = [
    'exchanges' => 0,
    'students' => 0,
    'credits' => 0,
    'rating' => 0,
    'hours' => 0
];

$badges = [];
$sessions = [];
$recentCredits = [];

try {
    $stmt = $pdo->prepare("
        SELECT COUNT(*) FROM exchange_sessions
        WHERE tutor_id = ? AND status = 'completed'
        AND tutor_confirmed = 1 AND learner_confirmed = 1
    ");
    $stmt->execute([$userId]);
    $stats['exchanges'] = (int)$stmt->fetchColumn();

    $stmt = $pdo->prepare("
        SELECT COUNT(DISTINCT learner_id)
        FROM exchange_sessions
        WHERE tutor_id = ? AND status = 'completed'
        AND tutor_confirmed = 1 AND learner_confirmed = 1
    ");
    $stmt->execute([$userId]);
    $stats['students'] = (int)$stmt->fetchColumn();

    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(amount), 0)
        FROM credit_transactions
        WHERE user_id = ?
    ");
    $stmt->execute([$userId]);
    $stats['credits'] = (float)$stmt->fetchColumn();

    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(duration_hours), 0)
        FROM exchange_sessions
        WHERE tutor_id = ? AND status = 'completed'
        AND tutor_confirmed = 1 AND learner_confirmed = 1
    ");
    $stmt->execute([$userId]);
    $stats['hours'] = (float)$stmt->fetchColumn();

    $stmt = $pdo->prepare("
        SELECT COALESCE(AVG(rating), 0)
        FROM session_ratings
        WHERE rated_user_id = ?
    ");
    $stmt->execute([$userId]);
    $stats['rating'] = (float)$stmt->fetchColumn();

    /* Attribution automatique des badges globaux */
    $stmt = $pdo->prepare("
        SELECT id FROM badges
        WHERE category IS NULL
        AND required_exchanges > 0
        AND required_exchanges <= ?
    ");
    $stmt->execute([$stats['exchanges']]);

    $earnedIds = $stmt->fetchAll(PDO::FETCH_COLUMN);

    foreach ($earnedIds as $badgeId) {
        $award = $pdo->prepare("
            INSERT IGNORE INTO student_badges (user_id, badge_id)
            VALUES (?, ?)
        ");
        $award->execute([$userId, $badgeId]);
    }

    $stmt = $pdo->prepare("
        SELECT b.*
        FROM student_badges sb
        JOIN badges b ON b.id = sb.badge_id
        WHERE sb.user_id = ?
        ORDER BY sb.awarded_at DESC
    ");
    $stmt->execute([$userId]);
    $badges = $stmt->fetchAll(PDO::FETCH_ASSOC);

    /* Prochaines séances */
    $stmt = $pdo->prepare("
        SELECT es.*,
            CASE
                WHEN es.tutor_id = ? THEN learner.fullname
                ELSE tutor.fullname
            END AS partner_name
        FROM exchange_sessions es
        LEFT JOIN users learner ON learner.id = es.learner_id
        LEFT JOIN users tutor ON tutor.id = es.tutor_id
        WHERE (es.tutor_id = ? OR es.learner_id = ?)
        AND es.status = 'scheduled'
        AND es.starts_at >= NOW()
        ORDER BY es.starts_at ASC
        LIMIT 5
    ");
    $stmt->execute([$userId, $userId, $userId]);
    $sessions = $stmt->fetchAll(PDO::FETCH_ASSOC);

    /* Historique des crédits */
    $stmt = $pdo->prepare("
        SELECT * FROM credit_transactions
        WHERE user_id = ?
        ORDER BY created_at DESC
        LIMIT 5
    ");
    $stmt->execute([$userId]);
    $recentCredits = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $ex) {
    // Les statistiques restent à zéro si les tables ne sont pas encore disponibles.
}

$level = 'Débutant';
$nextLevel = 1;
$progress = 0;

if ($stats['exchanges'] >= 50) {
    $level = 'Ambassadeur';
    $progress = 100;
} elseif ($stats['exchanges'] >= 25) {
    $level = 'Expert';
    $nextLevel = 50;
    $progress = ($stats['exchanges'] / 50) * 100;
} elseif ($stats['exchanges'] >= 10) {
    $level = 'Mentor confirmé';
    $nextLevel = 25;
    $progress = ($stats['exchanges'] / 25) * 100;
} elseif ($stats['exchanges'] >= 5) {
    $level = 'Collaborateur';
    $nextLevel = 10;
    $progress = ($stats['exchanges'] / 10) * 100;
} else {
    $nextLevel = 5;
    $progress = ($stats['exchanges'] / 5) * 100;
}

$initial = strtoupper(mb_substr($user['fullname'] ?: 'U', 0, 1));

$pendingCount = 0;
$unreadNotifications = 0;

try {
    $stmt = $pdo->prepare("
        SELECT COUNT(*) FROM exchanges
        WHERE receiver_id = ? AND status = 'pending'
    ");
    $stmt->execute([$userId]);
    $pendingCount = (int)$stmt->fetchColumn();

    $stmt = $pdo->prepare("
        SELECT COUNT(*) FROM notifications
        WHERE user_id = ? AND is_read = 0
    ");
    $stmt->execute([$userId]);
    $unreadNotifications = (int)$stmt->fetchColumn();
} catch (PDOException $ex) {
    // Compteurs indisponibles.
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Mon profil | SkillSwap Campus</title>
    <link rel="stylesheet" href="assets/css/skills.css?v=12">
    <link rel="stylesheet" href="assets/css/profile.css?v=3">
</head>

<body class="skills-page profile-page">

<div class="dashboard-layout">

    <aside class="sidebar">
        <a href="dashboard.php" class="dashboard-logo">
            SkillSwap<span>Campus</span>
        </a>

        <div class="sidebar-user">
            <div class="sidebar-avatar"><?= e($initial) ?></div>
            <div class="sidebar-user-info">
                <strong><?= e($user['fullname']) ?></strong>
                <small>Étudiant</small>
            </div>
        </div>

        <nav class="sidebar-nav">
            <span class="sidebar-label">MENU PRINCIPAL</span>

            <a href="dashboard.php" class="sidebar-link">▦ Tableau de bord</a>
            <a href="skills.php" class="sidebar-link">✦ Compétences</a>
            <a href="exchanges.php" class="sidebar-link">
                ⇄ Échanges
                <?php if ($pendingCount): ?>
                    <span class="sidebar-count"><?= $pendingCount ?></span>
                <?php endif; ?>
            </a>
            <a href="messages.php" class="sidebar-link">✉ Messages</a>

            <span class="sidebar-label">MON ESPACE</span>

            <a href="profile.php" class="sidebar-link active">♙ Mon profil</a>
            <a href="add_skill.php" class="sidebar-link">＋ Ajouter une compétence</a>
            <a href="notifications.php" class="sidebar-link">
                ♢ Notifications
                <?php if ($unreadNotifications): ?>
                    <span class="sidebar-count"><?= $unreadNotifications ?></span>
                <?php endif; ?>
            </a>
        </nav>

        <div class="sidebar-bottom">
            <a href="logout.php" class="logout-link">↪ Déconnexion</a>
        </div>
    </aside>

    <main class="dashboard-main">

        <header class="profile-header">
            <div>
                <span class="profile-eyebrow">ESPACE PERSONNEL</span>
                <h1>Mon profil</h1>
                <p>Découvre ta progression et partage tes talents.</p>
            </div>
            <a href="dashboard.php" class="profile-back-link">
                ← Tableau de bord
            </a>
        </header>

        <?php if ($error): ?>
            <div class="profile-alert error"><?= e($error) ?></div>
        <?php endif; ?>

        <?php if ($success): ?>
            <div class="profile-alert success"><?= e($success) ?></div>
        <?php endif; ?>

        <!-- CARTE PRINCIPALE -->
        <section class="student-hero">

            <div class="student-identity">
                <div class="student-avatar">
                    <?php if (!empty($user['profile_picture'])): ?>
                        <img src="<?= e($user['profile_picture']) ?>" alt="Photo de profil">
                    <?php else: ?>
                        <?= e($initial) ?>
                    <?php endif; ?>
                </div>

                <div>
                    <span class="student-label">PROFIL ÉTUDIANT</span>
                    <h2><?= e($user['fullname']) ?></h2>
                    <p><?= e($user['university'] ?: 'Université non renseignée') ?></p>
                    <span class="level-badge">🏅 <?= e($level) ?></span>
                </div>
            </div>

            <div class="hero-progress">
                <div class="progress-heading">
                    <span>Progression vers le prochain niveau</span>
                    <strong><?= (int)$stats['exchanges'] ?> / <?= $nextLevel ?></strong>
                </div>
                <div class="progress-track">
                    <div class="progress-fill" style="width:<?= min(100, $progress) ?>%"></div>
                </div>
                <small><?= $level === 'Ambassadeur' ? 'Niveau maximum atteint !' : 'Continue tes échanges pour progresser.' ?></small>
            </div>

        </section>

        <!-- STATISTIQUES -->
        <section class="profile-stats">

            <article class="stat-card">
                <span class="stat-icon">🤝</span>
                <strong><?= $stats['exchanges'] ?></strong>
                <span>Échanges réussis</span>
            </article>

            <article class="stat-card">
                <span class="stat-icon">🎓</span>
                <strong><?= $stats['students'] ?></strong>
                <span>Étudiants aidés</span>
            </article>

            <article class="stat-card">
                <span class="stat-icon">⏱️</span>
                <strong><?= number_format($stats['hours'], 1) ?> h</strong>
                <span>Heures enseignées</span>
            </article>

            <article class="stat-card">
                <span class="stat-icon">💎</span>
                <strong><?= number_format($stats['credits'], 1) ?></strong>
                <span>Crédits disponibles</span>
            </article>

            <article class="stat-card">
                <span class="stat-icon">⭐</span>
                <strong><?= number_format($stats['rating'], 1) ?>/5</strong>
                <span>Note moyenne</span>
            </article>

        </section>

        <div class="profile-dashboard-grid">

            <!-- BADGES -->
            <section class="profile-panel">
                <div class="panel-heading">
                    <div>
                        <span class="panel-eyebrow">RÉCOMPENSES</span>
                        <h2>Mes badges</h2>
                    </div>
                    <span class="panel-count"><?= count($badges) ?> obtenus</span>
                </div>

                <?php if ($badges): ?>
                    <div class="badges-grid">
                        <?php foreach ($badges as $badge): ?>
                            <article class="badge-card">
                                <div class="badge-symbol"><?= e($badge['icon']) ?></div>
                                <strong><?= e($badge['name']) ?></strong>
                                <p><?= e($badge['description']) ?></p>
                            </article>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="empty-state">
                        <span>🏆</span>
                        <strong>Tes récompenses arrivent !</strong>
                        <p>Réalise ton premier échange validé pour obtenir ton premier badge.</p>
                    </div>
                <?php endif; ?>
            </section>

            <!-- SÉANCES -->
            <section class="profile-panel">
                <div class="panel-heading">
                    <div>
                        <span class="panel-eyebrow">AGENDA</span>
                        <h2>Prochaines séances</h2>
                    </div>
                    <a href="exchanges.php">Voir tout</a>
                </div>

                <?php if ($sessions): ?>
                    <div class="session-list">
                        <?php foreach ($sessions as $session): ?>
                            <article class="session-item">
                                <div class="session-date">
                                    <?= e(date('d', strtotime($session['starts_at']))) ?>
                                    <small><?= e(date('M', strtotime($session['starts_at']))) ?></small>
                                </div>
                                <div class="session-info">
                                    <strong><?= e($session['skill_name']) ?></strong>
                                    <p>Avec <?= e($session['partner_name'] ?: 'Étudiant') ?></p>
                                    <small>
                                        <?= e(date('H:i', strtotime($session['starts_at']))) ?>
                                        · <?= e($session['duration_hours']) ?> heures
                                    </small>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="empty-state">
                        <span>📅</span>
                        <strong>Aucune séance planifiée</strong>
                        <p>Tes prochaines séances apparaîtront ici.</p>
                    </div>
                <?php endif; ?>
            </section>

        </div>

        <!-- FORMULAIRE -->
        <section class="profile-panel edit-profile-panel">

            <div class="panel-heading">
                <div>
                    <span class="panel-eyebrow">PARAMÈTRES</span>
                    <h2>Modifier mes informations</h2>
                </div>
            </div>

            <form method="POST" enctype="multipart/form-data" class="profile-form">

                <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">

                <div class="photo-section">
                    <div class="profile-photo">
                        <?php if (!empty($user['profile_picture'])): ?>
                            <img src="<?= e($user['profile_picture']) ?>" alt="Photo">
                        <?php else: ?>
                            <?= e($initial) ?>
                        <?php endif; ?>
                    </div>

                    <div>
                        <h3>Photo de profil</h3>
                        <label for="profile_picture" class="photo-upload-btn">Choisir une photo</label>
                        <input type="file" id="profile_picture" name="profile_picture"
                            accept=".jpg,.jpeg,.png,.webp">
                        <small>JPG, PNG ou WEBP · 2 Mo maximum</small>
                    </div>
                </div>

                <div class="form-grid">

                    <div class="form-group">
                        <label>Nom complet *</label>
                        <input type="text" name="fullname" maxlength="150"
                            value="<?= e($user['fullname']) ?>" required>
                    </div>

                    <div class="form-group">
                        <label>Adresse e-mail *</label>
                        <input type="email" name="email" maxlength="150"
                            value="<?= e($user['email']) ?>" required>
                    </div>

                    <div class="form-group full-width">
                        <label>Université / École</label>
                        <input type="text" name="university" maxlength="150"
                            value="<?= e($user['university'] ?? '') ?>">
                    </div>

                    <div class="form-group full-width">
                        <label>Biographie</label>
                        <textarea name="bio" rows="5" maxlength="1000"><?= e($user['bio'] ?? '') ?></textarea>
                    </div>

                </div>

                <button type="submit" class="save-profile-btn">
                    Enregistrer les modifications
                </button>

            </form>
        </section>

    </main>
</div>

</body>
</html>
