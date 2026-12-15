
<?php
session_start();

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

require_once __DIR__ . '/config/database.php';

$userId = (int) $_SESSION['user_id'];
$error = '';

$skillId = filter_input(INPUT_GET, 'skill_id', FILTER_VALIDATE_INT);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $skillId = filter_input(INPUT_POST, 'skill_id', FILTER_VALIDATE_INT);
    $offeredId = filter_input(INPUT_POST, 'offered_skill_id', FILTER_VALIDATE_INT);
    $message = trim($_POST['message'] ?? '');

    if (!$skillId || !$offeredId) {
        $error = "Veuillez choisir les compétences de l'échange.";
    } else {
        // Vérifier la compétence proposée par l'autre étudiant
        $stmt = $pdo->prepare(
            "SELECT id, user_id, skill_name
             FROM skills
             WHERE id = ? AND skill_type = 'offer'"
        );
        $stmt->execute([$skillId]);
        $targetSkill = $stmt->fetch(PDO::FETCH_ASSOC);

        // Vérifier la compétence que l'utilisateur propose
        $stmt = $pdo->prepare(
            "SELECT id, skill_name
             FROM skills
             WHERE id = ? AND user_id = ? AND skill_type = 'offer'"
        );
        $stmt->execute([$offeredId, $userId]);
        $mySkill = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$targetSkill || !$mySkill) {
            $error = "Une des compétences sélectionnées est invalide.";
        } elseif ((int) $targetSkill['user_id'] === $userId) {
            $error = "Tu ne peux pas demander un échange avec toi-même.";
        } else {
            $receiverId = (int) $targetSkill['user_id'];

            // Éviter les demandes en double encore en attente
            $stmt = $pdo->prepare(
                "SELECT id FROM exchanges
                 WHERE sender_id = ?
                 AND receiver_id = ?
                 AND skill_offered_id = ?
                 AND skill_requested_id = ?
                 AND status = 'pending'"
            );
            $stmt->execute([
                $userId,
                $receiverId,
                $offeredId,
                $skillId
            ]);

            if ($stmt->fetch()) {
                $error = "Tu as déjà envoyé cette demande.";
            } else {
                $pdo->beginTransaction();

                try {
                    $stmt = $pdo->prepare(
                        "INSERT INTO exchanges
                         (sender_id, receiver_id, skill_offered_id,
                          skill_requested_id, message)
                         VALUES (?, ?, ?, ?, ?)"
                    );

                    $stmt->execute([
                        $userId,
                        $receiverId,
                        $offeredId,
                        $skillId,
                        $message
                    ]);

                    $exchangeId = (int) $pdo->lastInsertId();

                    $stmt = $pdo->prepare(
                        "INSERT INTO notifications (user_id, content)
                         VALUES (?, ?)"
                    );

                    $stmt->execute([
                        $receiverId,
                        "Tu as reçu une nouvelle demande d'échange."
                    ]);

                    $pdo->commit();

                    header('Location: exchanges.php?sent=1');
                    exit;

                } catch (Throwable $e) {
                    $pdo->rollBack();
                    $error = "Impossible d'envoyer la demande pour le moment.";
                }
            }
        }
    }
}

// Charger la compétence ciblée
$stmt = $pdo->prepare(
    "SELECT skills.id, skills.skill_name, skills.description,
            users.fullname, users.id AS owner_id
     FROM skills
     INNER JOIN users ON users.id = skills.user_id
     WHERE skills.id = ? AND skills.skill_type = 'offer'"
);
$stmt->execute([$skillId ?: 0]);
$targetSkill = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$targetSkill || (int) $targetSkill['owner_id'] === $userId) {
    exit("Compétence introuvable ou demande impossible.");
}

// Charger les compétences que l'utilisateur peut proposer
$stmt = $pdo->prepare(
    "SELECT id, skill_name
     FROM skills
     WHERE user_id = ? AND skill_type = 'offer'
     ORDER BY skill_name"
);
$stmt->execute([$userId]);
$mySkills = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Demander un échange | SkillSwap Campus</title>
    <link rel="stylesheet" href="/skillswap-campus/assets/css/style.css?v=9">
</head>
<body class="skills-page">

<div class="skills-container">

    <header class="skills-header">
        <a href="dashboard.php" class="skills-logo">
            SkillSwap<span>Campus</span>
        </a>
        <a href="skills.php" class="back-link">← Retour au catalogue</a>
    </header>

    <main class="exchange-request-wrapper">

        <div class="add-skill-heading">
            <span class="eyebrow">ÉCHANGE DE CONNAISSANCES</span>
            <h1>Proposer un échange</h1>
            <p>Choisis ce que tu peux partager en retour.</p>
        </div>

        <section class="target-skill-card">
            <span>COMPÉTENCE QUI T'INTÉRESSE</span>
            <h2><?= htmlspecialchars($targetSkill['skill_name']) ?></h2>
            <p><?= htmlspecialchars($targetSkill['description']) ?></p>
            <small>Proposée par <?= htmlspecialchars($targetSkill['fullname']) ?></small>
        </section>

        <form method="POST" class="add-skill-card">
            <input type="hidden" name="skill_id"
                   value="<?= (int) $targetSkill['id'] ?>">

            <?php if ($error): ?>
                <div class="form-alert error">
                    <?= htmlspecialchars($error) ?>
                </div>
            <?php endif; ?>

            <div class="form-group">
                <label for="offered_skill_id">
                    Quelle compétence peux-tu proposer en échange ?
                </label>

                <select name="offered_skill_id" id="offered_skill_id" required>
                    <option value="">Choisir ma compétence</option>

                    <?php foreach ($mySkills as $mySkill): ?>
                        <option value="<?= (int) $mySkill['id'] ?>"
                            <?= (($_POST['offered_skill_id'] ?? '') == $mySkill['id']) ? 'selected' : '' ?>>
                            <?= htmlspecialchars($mySkill['skill_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label for="message">Message à l'étudiant</label>
                <textarea name="message" id="message" rows="5"
                    placeholder="Présente-toi et explique ce que tu proposes..."><?= htmlspecialchars($_POST['message'] ?? '') ?></textarea>
            </div>

            <?php if (count($mySkills) > 0): ?>
                <button type="submit" class="submit-skill-btn">
                    Envoyer ma demande →
                </button>
            <?php else: ?>
                <div class="form-alert error">
                    Tu dois d'abord publier une compétence que tu peux enseigner.
                    <a href="add_skill.php">Ajouter une compétence</a>
                </div>
            <?php endif; ?>
        </form>

    </main>
</div>

</body>
</html>
