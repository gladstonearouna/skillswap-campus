
<?php
session_start();
require_once __DIR__ . '/config/database.php';

$errors = [];
$success = '';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $fullname = trim($_POST['fullname'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $university = trim($_POST['university'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';

    if (!hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'] ?? '')) {
        $errors[] = "Requête invalide. Recharge la page.";
    }

    if (strlen($fullname) < 3) {
        $errors[] = "Le nom doit contenir au moins 3 caractères.";
    }

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = "Adresse email invalide.";
    }

    if (strlen($password) < 8) {
        $errors[] = "Le mot de passe doit contenir au moins 8 caractères.";
    }

    if ($password !== $confirm) {
        $errors[] = "Les mots de passe ne correspondent pas.";
    }

    if ($university === '') {
        $errors[] = "Indique ton établissement.";
    }

    if (empty($errors)) {
        try {
            $hash = password_hash($password, PASSWORD_DEFAULT);

            $stmt = $pdo->prepare(
                "INSERT INTO users (fullname, email, password, university)
                 VALUES (?, ?, ?, ?)"
            );

            $stmt->execute([$fullname, $email, $hash, $university]);

            $success = "Compte créé avec succès ! Tu peux maintenant te connecter.";
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                $errors[] = "Cette adresse email est déjà utilisée.";
            } else {
                $errors[] = "Une erreur est survenue lors de l'inscription.";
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
    <title>Inscription | SkillSwap Campus</title>
    <link rel="stylesheet" href="/skillswap-campus/assets/css/style.css?v=4">
</head>
<body class="auth-body">

<div class="auth-page">
    <div class="auth-card">

        <div class="auth-logo">
            <a href="index.php" class="logo">SkillSwap <span>Campus.</span></a>
        </div>

        <h1>Créer un compte</h1>
        <p class="auth-subtitle">
            Rejoins une communauté où les étudiants apprennent les uns des autres.
        </p>

        <?php if ($errors): ?>
            <div class="auth-alert error">
                <?php foreach ($errors as $error): ?>
                    <div><?= htmlspecialchars($error) ?></div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <?php if ($success): ?>
            <div class="auth-alert success">
                <?= htmlspecialchars($success) ?>
                <a href="login.php">Se connecter</a>
            </div>
        <?php endif; ?>

        <form method="POST" action="">
            <input type="hidden" name="csrf_token"
                   value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">

            <div class="form-group">
                <label>Nom complet</label>
                <input class="form-control" type="text" name="fullname"
                    placeholder="Ex : Arouna Gladstone"
                    value="<?= htmlspecialchars($_POST['fullname'] ?? '') ?>" required>
            </div>

            <div class="form-group">
                <label>Adresse email</label>
                <input class="form-control" type="email" name="email"
                    placeholder="exemple@email.com"
                    value="<?= htmlspecialchars($_POST['email'] ?? '') ?>" required>
            </div>

            <div class="form-group">
                <label>Université / Établissement</label>
                <input class="form-control" type="text" name="university"
                    placeholder="Nom de ton établissement"
                    value="<?= htmlspecialchars($_POST['university'] ?? '') ?>" required>
            </div>

            <div class="form-group">
                <label>Mot de passe</label>
                <input class="form-control" type="password" name="password"
                    placeholder="Minimum 8 caractères" minlength="8" required>
            </div>

            <div class="form-group">
                <label>Confirmer le mot de passe</label>
                <input class="form-control" type="password" name="confirm_password"
                    placeholder="Répète ton mot de passe" minlength="8" required>
            </div>

            <button type="submit" class="btn">Créer mon compte →</button>
        </form>

        <div class="auth-footer">
            Tu as déjà un compte ? <a href="login.php">Se connecter</a>
        </div>
    </div>
</div>

</body>
</html>
