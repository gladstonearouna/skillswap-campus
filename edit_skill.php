
<?php
session_start();

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

require_once 'config/database.php';

function e($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

$userId = (int) $_SESSION['user_id'];
$skillId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$skillId) {
    header("Location: skills.php");
    exit;
}

// Récupérer uniquement une compétence appartenant à l'utilisateur connecté
$stmt = $pdo->prepare("
    SELECT *
    FROM skills
    WHERE id = ? AND user_id = ?
");
$stmt->execute([$skillId, $userId]);
$skill = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$skill) {
    header("Location: skills.php");
    exit;
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (
        !isset($_POST['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
    ) {
        $errors[] = "La session a expiré. Recharge la page et réessaie.";
    } else {

        $skillName = trim($_POST['skill_name'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $category = trim($_POST['category'] ?? '');
        $skillType = $_POST['skill_type'] ?? '';

        if ($skillName === '' || mb_strlen($skillName) > 150) {
            $errors[] = "Le nom doit contenir entre 1 et 150 caractères.";
        }

        if (mb_strlen($description) > 5000) {
            $errors[] = "La description est trop longue.";
        }

        if (mb_strlen($category) > 100) {
            $errors[] = "La catégorie ne doit pas dépasser 100 caractères.";
        }

        if (!in_array($skillType, ['offer', 'request'], true)) {
            $errors[] = "Choisis un type de compétence valide.";
        }

        if (empty($errors)) {
            $update = $pdo->prepare("
                UPDATE skills
                SET skill_name = ?,
                    description = ?,
                    category = ?,
                    skill_type = ?
                WHERE id = ? AND user_id = ?
            ");

            $update->execute([
                $skillName,
                $description,
                $category,
                $skillType,
                $skillId,
                $userId
            ]);

            header("Location: skills.php?updated=1");
            exit;
        }
    }

    // Conserver les valeurs saisies en cas d'erreur
    $skill['skill_name'] = $_POST['skill_name'] ?? $skill['skill_name'];
    $skill['description'] = $_POST['description'] ?? $skill['description'];
    $skill['category'] = $_POST['category'] ?? $skill['category'];
    $skill['skill_type'] = $_POST['skill_type'] ?? $skill['skill_type'];
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Modifier une compétence | SkillSwap Campus</title>
    <link rel="stylesheet" href="assets/css/edit-skill.css?v=1">
</head>

<body class="edit-skill-body">

<div class="edit-layout">

    <aside class="edit-sidebar">
        <div class="edit-logo">SkillSwap<span>Campus</span></div>

        <p class="edit-menu-title">MENU PRINCIPAL</p>

        <nav class="edit-nav">
            <a href="dashboard.php">Tableau de bord</a>
            <a href="skills.php" class="active">Compétences</a>
            <a href="exchanges.php">Mes échanges</a>
            <a href="messages.php">Messages</a>
            <a href="notifications.php">Notifications</a>
            <a href="profile.php">Mon profil</a>
            <a href="add_skill.php">Ajouter une compétence</a>
        </nav>

        <a href="logout.php" class="edit-logout">Déconnexion</a>
    </aside>

    <main class="edit-main">

        <header class="edit-header">
            <div>
                <p class="edit-eyebrow">GESTION DES COMPÉTENCES</p>
                <h1>Modifier ma compétence</h1>
                <p>Actualise les informations de ta compétence.</p>
            </div>

            <a href="skills.php" class="back-button">← Retour au catalogue</a>
        </header>

        <section class="edit-card">

            <div class="edit-card-heading">
                <div class="edit-icon">✎</div>
                <div>
                    <h2>Informations de la compétence</h2>
                    <p>Modifie les informations ci-dessous.</p>
                </div>
            </div>

            <?php if (!empty($errors)): ?>
                <div class="edit-error">
                    <?php foreach ($errors as $error): ?>
                        <p><?= e($error) ?></p>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <form method="POST" class="edit-form">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= e($_SESSION['csrf_token']) ?>"
                >

                <div class="edit-field">
                    <label for="skill_name">Nom de la compétence</label>
                    <input
                        type="text"
                        id="skill_name"
                        name="skill_name"
                        maxlength="150"
                        value="<?= e($skill['skill_name']) ?>"
                        required
                    >
                </div>

                <div class="edit-field">
                    <label for="category">Catégorie</label>
                    <input
                        type="text"
                        id="category"
                        name="category"
                        maxlength="100"
                        value="<?= e($skill['category']) ?>"
                        placeholder="Exemple : Informatique"
                    >
                </div>

                <div class="edit-field">
                    <label for="skill_type">Type de compétence</label>
                    <select id="skill_type" name="skill_type" required>
                        <option value="offer"
                            <?= $skill['skill_type'] === 'offer' ? 'selected' : '' ?>>
                            Je propose cette compétence
                        </option>
                        <option value="request"
                            <?= $skill['skill_type'] === 'request' ? 'selected' : '' ?>>
                            Je recherche cette compétence
                        </option>
                    </select>
                </div>

                <div class="edit-field">
                    <label for="description">Description</label>
                    <textarea
                        id="description"
                        name="description"
                        rows="6"
                        maxlength="5000"
                        placeholder="Décris cette compétence..."
                    ><?= e($skill['description']) ?></textarea>
                </div>

                <div class="edit-actions">
                    <a href="skills.php" class="cancel-button">Annuler</a>
                    <button type="submit" class="save-button">
                        Enregistrer les modifications
                    </button>
                </div>

            </form>
        </section>

    </main>
</div>

</body>
</html>
