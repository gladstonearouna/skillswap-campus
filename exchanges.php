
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

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

/* =========================================
   TRAITEMENT DES ACTIONS
========================================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';
    $exchangeId = (int) ($_POST['exchange_id'] ?? 0);
    $action = $_POST['action'] ?? '';

    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        header('Location: exchanges.php?error=security');
        exit;
    }

    if ($exchangeId <= 0 ||
        !in_array($action, ['accept', 'reject', 'confirm'], true)) {
        header('Location: exchanges.php?error=invalid');
        exit;
    }

    try {
        $pdo->beginTransaction();

        /* Récupération et verrouillage de l'échange */
        $stmt = $pdo->prepare("
            SELECT id, sender_id, receiver_id, status,
                   sender_confirmed, receiver_confirmed, credit_awarded
            FROM exchanges
            WHERE id = ?
            FOR UPDATE
        ");
        $stmt->execute([$exchangeId]);
        $exchange = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$exchange) {
            throw new Exception('Échange introuvable.');
        }

        $senderId = (int) $exchange['sender_id'];
        $receiverId = (int) $exchange['receiver_id'];

        /* ACCEPTATION OU REFUS */
        if ($action === 'accept' || $action === 'reject') {

            if ($receiverId !== $userId || $exchange['status'] !== 'pending') {
                throw new Exception('Cette demande n’est plus disponible.');
            }

            $newStatus = $action === 'accept' ? 'accepted' : 'rejected';

            $stmt = $pdo->prepare("
                UPDATE exchanges
                SET status = ?
                WHERE id = ?
            ");
            $stmt->execute([$newStatus, $exchangeId]);

            $message = $action === 'accept'
                ? 'Votre demande d’échange a été acceptée.'
                : 'Votre demande d’échange a été refusée.';

            $stmt = $pdo->prepare("
                INSERT INTO notifications (user_id, content)
                VALUES (?, ?)
            ");
            $stmt->execute([$senderId, $message]);

            $pdo->commit();

            header('Location: exchanges.php?success=' . $action);
            exit;
        }

        /* CONFIRMATION DE L'ÉCHANGE */
        if ($action === 'confirm') {

            if ($exchange['status'] !== 'accepted') {
                throw new Exception('Cet échange ne peut pas être confirmé.');
            }

            if ($userId !== $senderId && $userId !== $receiverId) {
                throw new Exception('Vous ne participez pas à cet échange.');
            }

            if ((int) $exchange['credit_awarded'] === 1) {
                throw new Exception('Les crédits ont déjà été attribués.');
            }

            if ($userId === $senderId) {
                if ((int) $exchange['sender_confirmed'] === 1) {
                    throw new Exception('Vous avez déjà confirmé cet échange.');
                }

                $stmt = $pdo->prepare("
                    UPDATE exchanges
                    SET sender_confirmed = 1
                    WHERE id = ?
                ");
                $stmt->execute([$exchangeId]);

                $otherUserId = $receiverId;

            } else {
                if ((int) $exchange['receiver_confirmed'] === 1) {
                    throw new Exception('Vous avez déjà confirmé cet échange.');
                }

                $stmt = $pdo->prepare("
                    UPDATE exchanges
                    SET receiver_confirmed = 1
                    WHERE id = ?
                ");
                $stmt->execute([$exchangeId]);

                $otherUserId = $senderId;
            }

            $senderConfirmed = (int) $exchange['sender_confirmed'];
            $receiverConfirmed = (int) $exchange['receiver_confirmed'];

            if ($userId === $senderId) {
                $senderConfirmed = 1;
            } else {
                $receiverConfirmed = 1;
            }

            /* Les deux participants ont confirmé */
            if ($senderConfirmed === 1 && $receiverConfirmed === 1) {

                $stmt = $pdo->prepare("
                    UPDATE exchanges
                    SET status = 'completed',
                        completed_at = NOW(),
                        credit_awarded = 1
                    WHERE id = ?
                    AND credit_awarded = 0
                ");
                $stmt->execute([$exchangeId]);

                if ($stmt->rowCount() !== 1) {
                    throw new Exception('Les crédits ont déjà été attribués.');
                }

                /* Un crédit pour chaque participant */
                $stmt = $pdo->prepare("
                    INSERT INTO credit_transactions
                    (user_id, session_id, amount, transaction_type, description)
                    VALUES (?, NULL, 1, 'earned', ?)
                ");

                $stmt->execute([
                    $senderId,
                    'Crédit gagné après un échange terminé.'
                ]);

                $stmt->execute([
                    $receiverId,
                    'Crédit gagné après un échange terminé.'
                ]);

                /* Notifications aux deux participants */
                $stmt = $pdo->prepare("
                    INSERT INTO notifications (user_id, content)
                    VALUES (?, ?)
                ");

                $stmt->execute([
                    $senderId,
                    'Votre échange est terminé ! Vous avez reçu 1 crédit.'
                ]);

                $stmt->execute([
                    $receiverId,
                    'Votre échange est terminé ! Vous avez reçu 1 crédit.'
                ]);

                $pdo->commit();

                header('Location: exchanges.php?success=completed');
                exit;
            }

            /* Un seul participant a confirmé */
            $stmt = $pdo->prepare("
                INSERT INTO notifications (user_id, content)
                VALUES (?, ?)
            ");

            $stmt->execute([
                $otherUserId,
                'Votre partenaire a confirmé la réalisation de votre échange. Confirmez également pour recevoir vos crédits.'
            ]);

            $pdo->commit();

            header('Location: exchanges.php?success=confirmation');
            exit;
        }

    } catch (Throwable $exception) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        error_log($exception->getMessage());

        header('Location: exchanges.php?error=database');
        exit;
    }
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

$userName = $currentUser['fullname'];
$userInitial = strtoupper(substr($userName, 0, 1));

/* =========================================
   COMPTEURS DU SIDEBAR
========================================= */

$stmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM exchanges
    WHERE receiver_id = ?
    AND status = 'pending'
");
$stmt->execute([$userId]);
$pendingCount = (int) $stmt->fetchColumn();

$stmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM notifications
    WHERE user_id = ?
    AND is_read = 0
");
$stmt->execute([$userId]);
$unreadNotifications = (int) $stmt->fetchColumn();

/* =========================================
   DEMANDES REÇUES
========================================= */

$stmt = $pdo->prepare("
    SELECT
        e.id,
        e.message,
        e.status,
        e.created_at,
        e.sender_confirmed,
        e.receiver_confirmed,
        sender.fullname AS sender_name,
        sender.university AS sender_university,
        offered.skill_name AS offered_skill,
        requested.skill_name AS requested_skill
    FROM exchanges e
    INNER JOIN users sender ON sender.id = e.sender_id
    INNER JOIN skills offered ON offered.id = e.skill_offered_id
    INNER JOIN skills requested ON requested.id = e.skill_requested_id
    WHERE e.receiver_id = ?
    ORDER BY e.created_at DESC
");
$stmt->execute([$userId]);
$receivedExchanges = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* =========================================
   DEMANDES ENVOYÉES
========================================= */

$stmt = $pdo->prepare("
    SELECT
        e.id,
        e.message,
        e.status,
        e.created_at,
        e.sender_confirmed,
        e.receiver_confirmed,
        receiver.fullname AS receiver_name,
        receiver.university AS receiver_university,
        offered.skill_name AS offered_skill,
        requested.skill_name AS requested_skill
    FROM exchanges e
    INNER JOIN users receiver ON receiver.id = e.receiver_id
    INNER JOIN skills offered ON offered.id = e.skill_offered_id
    INNER JOIN skills requested ON requested.id = e.skill_requested_id
    WHERE e.sender_id = ?
    ORDER BY e.created_at DESC
");
$stmt->execute([$userId]);
$sentExchanges = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* =========================================
   FONCTIONS
========================================= */

function statusLabel($status) {
    $labels = [
        'pending' => 'En attente',
        'accepted' => 'Acceptée',
        'rejected' => 'Refusée',
        'completed' => 'Terminée'
    ];

    return $labels[$status] ?? 'Inconnu';
}

function formatExchangeDate($date) {
    if (!$date) {
        return 'Date inconnue';
    }

    return date('d/m/Y à H:i', strtotime($date));
}

$errorMessages = [
    'security' => 'La vérification de sécurité a échoué.',
    'invalid' => 'La demande est invalide.',
    'unavailable' => 'Cette demande n’est plus disponible.',
    'database' => 'Une erreur est survenue. Vérifiez les tables et réessayez.'
];

$successMessages = [
    'accept' => 'La demande a été acceptée avec succès.',
    'reject' => 'La demande a été refusée.',
    'confirmation' => 'Votre confirmation a été enregistrée. En attente de votre partenaire.',
    'completed' => 'Échange terminé ! Les deux participants ont reçu 1 crédit.'
];

?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mes échanges | SkillSwap Campus</title>

    <link rel="stylesheet" href="assets/css/skills.css?v=12">
    <link rel="stylesheet" href="assets/css/exchanges.css?v=4">
</head>

<body class="skills-page exchanges-page">

<div class="dashboard-layout">

    <aside class="sidebar">

        <a href="dashboard.php" class="dashboard-logo">
            SkillSwap<span>Campus</span>
        </a>

        <div class="sidebar-user">
            <div class="sidebar-avatar"><?= e($userInitial) ?></div>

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

            <a href="exchanges.php" class="sidebar-link active">
                <span class="menu-icon">⇄</span>
                <span>Échanges</span>
                <?php if ($pendingCount > 0): ?>
                    <span class="sidebar-count"><?= $pendingCount ?></span>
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
                    <span class="sidebar-count"><?= $unreadNotifications ?></span>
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

    <main class="dashboard-main">

        <div class="exchanges-content">

            <header class="exchanges-heading">
                <div>
                    <span class="eyebrow">ESPACE ÉTUDIANT</span>
                    <h1>Mes échanges</h1>
                    <p>
                        Gérez vos propositions et développez vos compétences
                        avec les autres étudiants.
                    </p>
                </div>

                <a href="skills.php" class="discover-button">
                    <span>＋</span>
                    Découvrir les compétences
                </a>
            </header>

            <?php if (isset($_GET['success'])): ?>
                <div class="alert alert-success">
                    <span class="alert-icon">✓</span>
                    <?= e($successMessages[$_GET['success']] ?? 'Opération réussie.') ?>
                </div>
            <?php endif; ?>

            <?php if (isset($_GET['error'])): ?>
                <div class="alert alert-error">
                    <span class="alert-icon">!</span>
                    <?= e($errorMessages[$_GET['error']] ?? 'Une erreur est survenue.') ?>
                </div>
            <?php endif; ?>

            <section class="exchange-summary">

                <article class="summary-card">
                    <div class="summary-icon received-icon">⇄</div>
                    <div>
                        <span>Demandes reçues</span>
                        <strong><?= count($receivedExchanges) ?></strong>
                    </div>
                </article>

                <article class="summary-card">
                    <div class="summary-icon pending-icon">◷</div>
                    <div>
                        <span>En attente de réponse</span>
                        <strong><?= $pendingCount ?></strong>
                    </div>
                </article>

                <article class="summary-card">
                    <div class="summary-icon sent-icon">↗</div>
                    <div>
                        <span>Demandes envoyées</span>
                        <strong><?= count($sentExchanges) ?></strong>
                    </div>
                </article>

            </section>

            <!-- DEMANDES REÇUES -->

            <section class="exchange-section">

                <div class="exchange-section-heading">
                    <div>
                        <h2>Demandes reçues</h2>
                        <p>Les étudiants qui souhaitent échanger avec vous.</p>
                    </div>

                    <span class="section-counter">
                        <?= count($receivedExchanges) ?>
                    </span>
                </div>

                <?php if (count($receivedExchanges) > 0): ?>

                    <div class="exchange-list">

                        <?php foreach ($receivedExchanges as $exchange): ?>

                            <article class="exchange-card">

                                <div class="exchange-card-top">

                                    <div class="exchange-student">
                                        <div class="exchange-avatar">
                                            <?= e(strtoupper(substr($exchange['sender_name'], 0, 1))) ?>
                                        </div>

                                        <div class="exchange-student-info">
                                            <strong><?= e($exchange['sender_name']) ?></strong>
                                            <small>
                                                <?= e($exchange['sender_university'] ?: 'Étudiant') ?>
                                            </small>
                                        </div>
                                    </div>

                                    <span class="status status-<?= e($exchange['status']) ?>">
                                        <?= e(statusLabel($exchange['status'])) ?>
                                    </span>

                                </div>

                                <div class="exchange-details">

                                    <div class="exchange-skill">
                                        <small>Cette personne propose</small>
                                        <strong><?= e($exchange['offered_skill']) ?></strong>
                                    </div>

                                    <div class="exchange-arrow">⇄</div>

                                    <div class="exchange-skill">
                                        <small>Elle souhaite apprendre</small>
                                        <strong><?= e($exchange['requested_skill']) ?></strong>
                                    </div>

                                </div>

                                <?php if (!empty($exchange['message'])): ?>
                                    <div class="exchange-message">
                                        <small>Message de l'étudiant</small>
                                        <p><?= nl2br(e($exchange['message'])) ?></p>
                                    </div>
                                <?php endif; ?>

                                <div class="exchange-card-footer">

                                    <small class="exchange-date">
                                        Reçue le <?= e(formatExchangeDate($exchange['created_at'])) ?>
                                    </small>

                                    <?php if ($exchange['status'] === 'pending'): ?>

                                        <div class="exchange-actions">

                                            <form method="POST" action="exchanges.php"
                                                  onsubmit="return confirm('Voulez-vous vraiment refuser cette demande ?');">
                                                <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                                                <input type="hidden" name="exchange_id" value="<?= (int) $exchange['id'] ?>">
                                                <input type="hidden" name="action" value="reject">
                                                <button type="submit" class="reject-button">Refuser</button>
                                            </form>

                                            <form method="POST" action="exchanges.php"
                                                  onsubmit="return confirm('Voulez-vous accepter cette demande ?');">
                                                <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                                                <input type="hidden" name="exchange_id" value="<?= (int) $exchange['id'] ?>">
                                                <input type="hidden" name="action" value="accept">
                                                <button type="submit" class="accept-button">Accepter</button>
                                            </form>

                                        </div>

                                    <?php elseif ($exchange['status'] === 'accepted'): ?>

                                        <div class="exchange-actions">
                                            <?php if ((int) $exchange['receiver_confirmed'] === 0): ?>
                                                <form method="POST" action="exchanges.php"
                                                      onsubmit="return confirm('Confirmez-vous que cet échange a réellement eu lieu ?');">
                                                    <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                                                    <input type="hidden" name="exchange_id" value="<?= (int) $exchange['id'] ?>">
                                                    <input type="hidden" name="action" value="confirm">
                                                    <button type="submit" class="accept-button">
                                                        Confirmer l'échange terminé
                                                    </button>
                                                </form>
                                            <?php else: ?>
                                                <span class="confirmation-label">
                                                    ✓ Vous avez confirmé
                                                </span>
                                            <?php endif; ?>
                                        </div>

                                        <?php if ((int) $exchange['sender_confirmed'] === 1): ?>
                                            <p class="confirmation-info">
                                                Votre partenaire a déjà confirmé.
                                            </p>
                                        <?php endif; ?>

                                    <?php elseif ($exchange['status'] === 'completed'): ?>

                                        <span class="confirmation-label">
                                            ✓ Échange terminé — crédits attribués
                                        </span>

                                    <?php endif; ?>

                                </div>

                            </article>

                        <?php endforeach; ?>

                    </div>

                <?php else: ?>

                    <div class="exchange-empty">
                        <div class="empty-icon">⇄</div>
                        <h3>Aucune demande reçue pour le moment</h3>
                        <p>
                            Lorsqu'un étudiant vous proposera un échange,
                            sa demande apparaîtra ici.
                        </p>
                    </div>

                <?php endif; ?>

            </section>

            <!-- DEMANDES ENVOYÉES -->

            <section class="exchange-section">

                <div class="exchange-section-heading">
                    <div>
                        <h2>Demandes envoyées</h2>
                        <p>Suivez les propositions que vous avez faites.</p>
                    </div>

                    <span class="section-counter">
                        <?= count($sentExchanges) ?>
                    </span>
                </div>

                <?php if (count($sentExchanges) > 0): ?>

                    <div class="exchange-list">

                        <?php foreach ($sentExchanges as $exchange): ?>

                            <article class="exchange-card">

                                <div class="exchange-card-top">

                                    <div class="exchange-student">
                                        <div class="exchange-avatar">
                                            <?= e(strtoupper(substr($exchange['receiver_name'], 0, 1))) ?>
                                        </div>

                                        <div class="exchange-student-info">
                                            <strong><?= e($exchange['receiver_name']) ?></strong>
                                            <small>
                                                <?= e($exchange['receiver_university'] ?: 'Étudiant') ?>
                                            </small>
                                        </div>
                                    </div>

                                    <span class="status status-<?= e($exchange['status']) ?>">
                                        <?= e(statusLabel($exchange['status'])) ?>
                                    </span>

                                </div>

                                <div class="exchange-details">

                                    <div class="exchange-skill">
                                        <small>Vous proposez</small>
                                        <strong><?= e($exchange['offered_skill']) ?></strong>
                                    </div>

                                    <div class="exchange-arrow">⇄</div>

                                    <div class="exchange-skill">
                                        <small>Vous souhaitez apprendre</small>
                                        <strong><?= e($exchange['requested_skill']) ?></strong>
                                    </div>

                                </div>

                                <?php if (!empty($exchange['message'])): ?>
                                    <div class="exchange-message">
                                        <small>Votre message</small>
                                        <p><?= nl2br(e($exchange['message'])) ?></p>
                                    </div>
                                <?php endif; ?>

                                <div class="exchange-card-footer">

                                    <small class="exchange-date">
                                        Envoyée le <?= e(formatExchangeDate($exchange['created_at'])) ?>
                                    </small>

                                    <?php if ($exchange['status'] === 'accepted'): ?>

                                        <?php if ((int) $exchange['sender_confirmed'] === 0): ?>

                                            <form method="POST" action="exchanges.php"
                                                  onsubmit="return confirm('Confirmez-vous que cet échange a réellement eu lieu ?');">
                                                <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                                                <input type="hidden" name="exchange_id" value="<?= (int) $exchange['id'] ?>">
                                                <input type="hidden" name="action" value="confirm">
                                                <button type="submit" class="accept-button">
                                                    Confirmer l'échange terminé
                                                </button>
                                            </form>

                                        <?php else: ?>

                                            <span class="confirmation-label">
                                                ✓ Vous avez confirmé
                                            </span>

                                        <?php endif; ?>

                                        <?php if ((int) $exchange['receiver_confirmed'] === 1): ?>
                                            <p class="confirmation-info">
                                                Votre partenaire a déjà confirmé.
                                            </p>
                                        <?php endif; ?>

                                    <?php elseif ($exchange['status'] === 'completed'): ?>

                                        <span class="confirmation-label">
                                            ✓ Échange terminé — crédits attribués
                                        </span>

                                    <?php endif; ?>

                                </div>

                            </article>

                        <?php endforeach; ?>

                    </div>

                <?php else: ?>

                    <div class="exchange-empty">
                        <div class="empty-icon">✉</div>
                        <h3>Vous n'avez pas encore envoyé de demande</h3>
                        <p>
                            Explorez le catalogue et proposez votre première
                            collaboration à un autre étudiant.
                        </p>

                        <a href="skills.php" class="empty-button">
                            Explorer les compétences
                        </a>
                    </div>

                <?php endif; ?>

            </section>

            <footer class="exchanges-footer">
                © <?= date('Y') ?> SkillSwap Campus. Tous droits réservés.
            </footer>

        </div>

    </main>

</div>

</body>
</html>
