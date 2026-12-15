
<?php
session_start();
require_once __DIR__ . '/config/database.php';

$error = '';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if (!hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'] ?? '')) {
        $error = "Requête invalide. Recharge la page.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') {
        $error = "Vérifie ton adresse email et ton mot de passe.";
    } else {
        $stmt = $pdo->prepare(
            "SELECT id, fullname, email, password FROM users WHERE email = ? LIMIT 1"
        );
        $stmt->execute([$email]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($user && password_verify($password, $user['password'])) {
            session_regenerate_id(true);

            $_SESSION['user_id'] = $user['id'];
            $_SESSION['fullname'] = $user['fullname'];
            $_SESSION['email'] = $user['email'];

            unset($_SESSION['csrf_token']);

            header('Location: dashboard.php');
            exit;
        } else {
            $error = "Adresse email ou mot de passe incorrect.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Connexion | SkillSwap Campus</title>
    <link rel="stylesheet" href="/skillswap-campus/assets/css/style.css?v=4">
</head>
<body class="auth-body">

<div class="auth-page">
    <div class="auth-card">

        <div class="auth-logo">
            <a href="index.php" class="logo">SkillSwap <span>Campus.</span></a>
        </div>

        <h1>Bon retour !</h1>
        <p class="auth-subtitle">
            Connecte-toi pour retrouver la communauté SkillSwap Campus.
        </p>

        <?php if ($error): ?>
            <div class="auth-alert error">
                <?= htmlspecialchars($error) ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="">
            <input type="hidden" name="csrf_token"
                   value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">

            <div class="form-group">
                <label>Adresse email</label>
                <input class="form-control" type="email" name="email"
                    placeholder="exemple@email.com"
                    value="<?= htmlspecialchars($_POST['email'] ?? '') ?>" required>
            </div>

            <div class="form-group">
                <label>Mot de passe</label>
                <input class="form-control" type="password" name="password"
                    placeholder="Ton mot de passe" required>
            </div>

            <button type="submit" class="btn">Se connecter →</button>
        </form>

        <div class="auth-footer">
            Tu n'as pas encore de compte ?
            <a href="register.php">Créer un compte</a>
        </div>
    </div>
</div>

</body>
</html>
