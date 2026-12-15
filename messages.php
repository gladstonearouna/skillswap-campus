
<?php
session_start();

require_once __DIR__ . '/config/database.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$userId = (int) $_SESSION['user_id'];
$fullName = $_SESSION['fullname'] ?? 'Étudiant';
$initial = strtoupper(mb_substr($fullName, 0, 1));

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function e($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function formatMessageDate($date) {
    if (empty($date)) {
        return '';
    }

    return date('d/m/Y à H:i', strtotime($date));
}

$error = '';

/* Compteurs de la sidebar */
$unreadNotifications = 0;
$pendingExchanges = 0;

try {
    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM notifications
        WHERE user_id = ? AND is_read = 0
    ");
    $stmt->execute([$userId]);
    $unreadNotifications = (int) $stmt->fetchColumn();
} catch (PDOException $ex) {
    $unreadNotifications = 0;
}

try {
    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM exchanges
        WHERE receiver_id = ? AND status = 'pending'
    ");
    $stmt->execute([$userId]);
    $pendingExchanges = (int) $stmt->fetchColumn();
} catch (PDOException $ex) {
    $pendingExchanges = 0;
}

/* Contact demandé */
$contactId = isset($_GET['user_id']) ? (int) $_GET['user_id'] : 0;

/* Envoyer un message */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['send_message'])) {

    $token = $_POST['csrf_token'] ?? '';
    $receiverId = (int) ($_POST['receiver_id'] ?? 0);
    $message = trim($_POST['message'] ?? '');

    if (!hash_equals($_SESSION['csrf_token'], $token)) {

        $error = "Ta session a expiré. Actualise la page et réessaie.";

    } elseif ($receiverId <= 0 || $receiverId === $userId) {

        $error = "Destinataire invalide.";

    } elseif ($message === '') {

        $error = "Écris un message avant de l'envoyer.";

    } elseif (mb_strlen($message) > 5000) {

        $error = "Ton message dépasse la limite de 5000 caractères.";

    } else {

        $check = $pdo->prepare("
            SELECT id
            FROM users
            WHERE id = ?
        ");
        $check->execute([$receiverId]);

        if (!$check->fetch()) {

            $error = "Cet étudiant n'existe pas.";

        } else {

            try {
                $pdo->beginTransaction();

                $insert = $pdo->prepare("
                    INSERT INTO messages (sender_id, receiver_id, message)
                    VALUES (?, ?, ?)
                ");

                $insert->execute([
                    $userId,
                    $receiverId,
                    $message
                ]);

                $notification = $pdo->prepare("
                    INSERT INTO notifications (user_id, content)
                    VALUES (?, ?)
                ");

                $notification->execute([
                    $receiverId,
                    "Tu as reçu un nouveau message de " . $fullName . "."
                ]);

                $pdo->commit();

                header("Location: messages.php?user_id=" . $receiverId . "&sent=1");
                exit;

            } catch (Exception $ex) {

                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                $error = "Impossible d'envoyer le message. Vérifie ta base de données.";
            }
        }
    }

    if ($receiverId > 0) {
        $contactId = $receiverId;
    }
}

/* Marquer les messages reçus comme lus */
if ($contactId > 0 && $contactId !== $userId) {

    $read = $pdo->prepare("
        UPDATE messages
        SET is_read = 1
        WHERE sender_id = ?
          AND receiver_id = ?
          AND is_read = 0
    ");

    $read->execute([
        $contactId,
        $userId
    ]);
}

/* Récupérer les contacts et leurs derniers messages */
$stmt = $pdo->prepare("
    SELECT
        u.id,
        u.fullname,
        u.university,

        (
            SELECT m.message
            FROM messages m
            WHERE
                (m.sender_id = u.id AND m.receiver_id = ?)
                OR
                (m.sender_id = ? AND m.receiver_id = u.id)
            ORDER BY m.sent_at DESC, m.id DESC
            LIMIT 1
        ) AS last_message,

        (
            SELECT COUNT(*)
            FROM messages m
            WHERE m.sender_id = u.id
              AND m.receiver_id = ?
              AND m.is_read = 0
        ) AS unread_count,

        (
            SELECT MAX(m.sent_at)
            FROM messages m
            WHERE
                (m.sender_id = u.id AND m.receiver_id = ?)
                OR
                (m.sender_id = ? AND m.receiver_id = u.id)
        ) AS last_date

    FROM users u
    WHERE u.id != ?

    ORDER BY
        (last_date IS NULL) ASC,
        last_date DESC,
        u.fullname ASC
");

$stmt->execute([
    $userId,
    $userId,
    $userId,
    $userId,
    $userId,
    $userId
]);

$contacts = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* Sélection du contact */
$selectedContact = null;

foreach ($contacts as $contact) {
    if ((int) $contact['id'] === $contactId) {
        $selectedContact = $contact;
        break;
    }
}

/* Sélectionner le premier contact si aucun n'est demandé */
if (!$selectedContact && !empty($contacts)) {

    $selectedContact = $contacts[0];
    $contactId = (int) $selectedContact['id'];

    /* Marquer ses messages reçus comme lus */
    $read = $pdo->prepare("
        UPDATE messages
        SET is_read = 1
        WHERE sender_id = ?
          AND receiver_id = ?
          AND is_read = 0
    ");

    $read->execute([
        $contactId,
        $userId
    ]);

    /* Actualiser le compteur du contact */
    foreach ($contacts as &$contact) {
        if ((int) $contact['id'] === $contactId) {
            $contact['unread_count'] = 0;
        }
    }
    unset($contact);

    $selectedContact['unread_count'] = 0;
}

/* Conversation */
$conversation = [];

if ($selectedContact) {

    $conversationQuery = $pdo->prepare("
        SELECT
            m.*,
            u.fullname AS sender_name
        FROM messages m
        INNER JOIN users u ON u.id = m.sender_id
        WHERE
            (m.sender_id = ? AND m.receiver_id = ?)
            OR
            (m.sender_id = ? AND m.receiver_id = ?)
        ORDER BY m.sent_at ASC, m.id ASC
    ");

    $conversationQuery->execute([
        $userId,
        $contactId,
        $contactId,
        $userId
    ]);

    $conversation = $conversationQuery->fetchAll(PDO::FETCH_ASSOC);
}

/* Actualiser le compteur de notifications après lecture éventuelle */
try {
    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM notifications
        WHERE user_id = ? AND is_read = 0
    ");
    $stmt->execute([$userId]);
    $unreadNotifications = (int) $stmt->fetchColumn();
} catch (PDOException $ex) {
    $unreadNotifications = 0;
}

?>

<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Messages | SkillSwap Campus</title>

    <link rel="stylesheet" href="assets/css/skills.css?v=12">
    <link rel="stylesheet" href="assets/css/messages.css?v=5">
</head>

<body class="skills-page messages-page">

<div class="dashboard-layout">

    <!-- SIDEBAR -->
    <aside class="sidebar">

        <a href="dashboard.php" class="dashboard-logo">
            SkillSwap<span>Campus</span>
        </a>

        <div class="sidebar-user">

            <div class="sidebar-avatar">
                <?= e($initial) ?>
            </div>

            <div class="sidebar-user-info">
                <strong><?= e($fullName) ?></strong>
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

                <?php if ($pendingExchanges > 0): ?>
                    <span class="sidebar-count">
                        <?= $pendingExchanges ?>
                    </span>
                <?php endif; ?>
            </a>

            <a href="messages.php" class="sidebar-link active">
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

    <!-- CONTENU PRINCIPAL -->
    <main class="dashboard-main messages-main">

        <div class="messages-content">

            <header class="messages-topbar">

                <div>
                    <span class="messages-kicker">ESPACE COMMUNAUTAIRE</span>
                    <h1>Messagerie</h1>
                    <p>
                        Discute avec les étudiants et développe ton réseau.
                    </p>
                </div>

                <div class="messages-topbar-icon">✉</div>

            </header>

            <?php if ($error): ?>
                <div class="messages-alert messages-error">
                    <?= e($error) ?>
                </div>
            <?php endif; ?>

            <?php if (isset($_GET['sent'])): ?>
                <div class="messages-alert messages-success">
                    ✓ Ton message a bien été envoyé.
                </div>
            <?php endif; ?>

            <section class="messages-workspace">

                <!-- LISTE DES CONTACTS -->
                <aside class="inbox-panel">

                    <div class="inbox-heading">

                        <div>
                            <span class="inbox-eyebrow">TA COMMUNAUTÉ</span>
                            <h2>Messages</h2>
                            <p>Retrouve les étudiants</p>
                        </div>

                        <span class="inbox-count">
                            <?= count($contacts) ?>
                        </span>

                    </div>

                    <div class="inbox-search">
                        <span>⌕</span>

                        <input
                            type="search"
                            id="contactSearch"
                            placeholder="Rechercher un étudiant..."
                            autocomplete="off"
                        >
                    </div>

                    <div class="inbox-list" id="contactsList">

                        <?php if (empty($contacts)): ?>

                            <div class="inbox-empty">
                                <div class="inbox-empty-icon">✉</div>
                                <h3>Aucun contact</h3>
                                <p>Les étudiants inscrits apparaîtront ici.</p>
                            </div>

                        <?php else: ?>

                            <?php foreach ($contacts as $contact): ?>

                                <?php
                                    $contactInitial = strtoupper(
                                        mb_substr($contact['fullname'], 0, 1)
                                    );

                                    $isActive = (
                                        (int) $contact['id'] === $contactId
                                    );
                                ?>

                                <a
                                    href="messages.php?user_id=<?= (int) $contact['id'] ?>"
                                    class="inbox-contact <?= $isActive ? 'active' : '' ?>"
                                    data-name="<?= e(mb_strtolower($contact['fullname'])) ?>"
                                >

                                    <div class="inbox-avatar">
                                        <?= e($contactInitial) ?>
                                    </div>

                                    <div class="inbox-contact-content">

                                        <strong><?= e($contact['fullname']) ?></strong>

                                        <span>
                                            <?= !empty($contact['last_message'])
                                                ? e($contact['last_message'])
                                                : 'Commencer une conversation' ?>
                                        </span>

                                    </div>

                                    <?php if ((int) $contact['unread_count'] > 0): ?>
                                        <span class="inbox-unread">
                                            <?= (int) $contact['unread_count'] ?>
                                        </span>
                                    <?php endif; ?>

                                </a>

                            <?php endforeach; ?>

                        <?php endif; ?>

                    </div>

                    <div class="inbox-no-result" id="noSearchResults" hidden>
                        Aucun étudiant trouvé.
                    </div>

                </aside>

                <!-- CONVERSATION -->
                <section class="chat-panel">

                    <?php if ($selectedContact): ?>

                        <div class="chat-panel-header">

                            <div class="chat-person">

                                <div class="inbox-avatar chat-person-avatar">
                                    <?= e(strtoupper(mb_substr($selectedContact['fullname'], 0, 1))) ?>
                                </div>

                                <div>
                                    <h2><?= e($selectedContact['fullname']) ?></h2>
                                    <span>
                                        <?= e($selectedContact['university'] ?: 'Étudiant SkillSwap Campus') ?>
                                    </span>
                                </div>

                            </div>

                            <div class="chat-person-label">
                                <span></span>
                                Communauté étudiante
                            </div>

                        </div>

                        <div class="chat-history" id="chatHistory">

                            <?php if (empty($conversation)): ?>

                                <div class="chat-empty-state">
                                    <div class="chat-empty-icon">✉</div>
                                    <h3>Votre conversation commence ici</h3>
                                    <p>
                                        Envoie un premier message à
                                        <?= e($selectedContact['fullname']) ?>.
                                    </p>
                                </div>

                            <?php else: ?>

                                <div class="chat-date-divider">
                                    <span>Historique des messages</span>
                                </div>

                                <?php foreach ($conversation as $msg): ?>

                                    <?php
                                        $isMine = (
                                            (int) $msg['sender_id'] === $userId
                                        );
                                    ?>

                                    <div class="chat-message-row <?= $isMine ? 'outgoing' : 'incoming' ?>">

                                        <div class="chat-message-bubble">

                                            <p><?= nl2br(e($msg['message'])) ?></p>

                                            <time>
                                                <?= e(formatMessageDate($msg['sent_at'])) ?>
                                            </time>

                                        </div>

                                    </div>

                                <?php endforeach; ?>

                            <?php endif; ?>

                        </div>

                        <form method="POST" class="chat-input-area">

                            <input
                                type="hidden"
                                name="csrf_token"
                                value="<?= e($_SESSION['csrf_token']) ?>"
                            >

                            <input
                                type="hidden"
                                name="receiver_id"
                                value="<?= $contactId ?>"
                            >

                            <div class="chat-input-box">

                                <textarea
                                    name="message"
                                    id="messageInput"
                                    placeholder="Écris ton message..."
                                    maxlength="5000"
                                    rows="1"
                                    required
                                ></textarea>

                            </div>

                            <button
                                type="submit"
                                name="send_message"
                                class="chat-send-button"
                            >
                                <span>Envoyer</span>
                                <span>➤</span>
                            </button>

                        </form>

                    <?php else: ?>

                        <div class="chat-no-selection">
                            <div class="chat-empty-icon">✉</div>
                            <h2>Bienvenue dans ta messagerie</h2>
                            <p>
                                Sélectionne un étudiant dans la liste pour
                                commencer une conversation.
                            </p>
                        </div>

                    <?php endif; ?>

                </section>

            </section>

            <footer class="messages-footer">
                SkillSwap Campus · Connecte-toi, partage et progresse.
            </footer>

        </div>

    </main>

</div>

<script>
/* Recherche des contacts */
const contactSearch = document.getElementById('contactSearch');
const contactItems = document.querySelectorAll('.inbox-contact');
const noSearchResults = document.getElementById('noSearchResults');

if (contactSearch) {
    contactSearch.addEventListener('input', function () {

        const search = this.value.toLowerCase().trim();
        let visible = 0;

        contactItems.forEach(function (item) {

            const name = item.dataset.name || '';
            const matches = name.includes(search);

            item.style.display = matches ? 'flex' : 'none';

            if (matches) {
                visible++;
            }
        });

        if (noSearchResults) {
            noSearchResults.hidden = visible > 0;
        }
    });
}

/* Aller au dernier message */
const chatHistory = document.getElementById('chatHistory');

if (chatHistory) {
    chatHistory.scrollTop = chatHistory.scrollHeight;
}

/* Agrandir automatiquement le champ de message */
const messageInput = document.getElementById('messageInput');

if (messageInput) {
    messageInput.addEventListener('input', function () {
        this.style.height = 'auto';
        this.style.height = Math.min(this.scrollHeight, 120) + 'px';
    });
}
</script>

</body>
</html>
