
<?php
$pageTitle = "SkillSwap Campus";
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($pageTitle) ?></title>
    <link rel="stylesheet" href="/skillswap-campus/assets/css/style.css?v=3">
</head>
<body class="page-home">

<header class="navbar">
    <a href="index.php" class="logo">SkillSwap <span>Campus.</span></a>

    <nav>
        <a href="index.php">Accueil</a>
        <a href="#">Découvrir</a>
        <a href="#">Comment ça marche</a>
    </nav>

    <div class="nav-buttons">
        <a href="login.php" class="login-btn">Connexion</a>
        <a href="register.php" class="register-btn">S'inscrire</a>
    </div>
</header>

<main class="hero">
    <div class="hero-content">
        <p class="subtitle">LA COMMUNAUTÉ D'APPRENTISSAGE ÉTUDIANTE</p>

        <h1>
            Apprends une compétence.
            <span>Partage ton talent.</span>
        </h1>

        <p class="description">
            SkillSwap Campus permet aux étudiants d'échanger leurs
            compétences, d'apprendre les uns des autres et de développer
            leur potentiel sans forcément dépenser d'argent.
        </p>

        <div class="hero-buttons">
            <a href="register.php" class="primary-btn">
                Rejoindre la communauté →
            </a>
            <a href="#" class="secondary-btn">
                Découvrir les compétences
            </a>
        </div>

        <div class="hero-info">
            <div>
                <strong>100%</strong>
                <span>Étudiant</span>
            </div>
            <div>
                <strong>Gratuit</strong>
                <span>Pour commencer</span>
            </div>
            <div>
                <strong>Échange</strong>
                <span>De compétences</span>
            </div>
        </div>
    </div>

    <div class="hero-visual">
        <div class="visual-card">
            <div class="visual-icon">💡</div>
            <h3>Apprendre ensemble</h3>
            <p>Une compétence partagée est une compétence multipliée.</p>
            <div class="skill-tags">
                <span>Programmation</span>
                <span>Design</span>
                <span>Langues</span>
                <span>Marketing</span>
            </div>
        </div>
    </div>
</main>

<footer>
    <p>&copy; <?= date("Y") ?> SkillSwap Campus. Tous droits réservés.</p>
</footer>

</body>
</html>
