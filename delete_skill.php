
<?php
session_start();

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

require_once 'config/database.php';

$userId = (int) $_SESSION['user_id'];

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: skills.php");
    exit;
}

// Vérification CSRF
if (
    !isset($_POST['csrf_token'], $_SESSION['csrf_token']) ||
    !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
) {
    header("Location: skills.php?error=csrf");
    exit;
}

$skillId = filter_input(INPUT_POST, 'skill_id', FILTER_VALIDATE_INT);

if (!$skillId) {
    header("Location: skills.php?error=invalid");
    exit;
}

try {
    // Vérifier que la compétence appartient à l'utilisateur
    $stmt = $pdo->prepare("
        SELECT id
        FROM skills
        WHERE id = ? AND user_id = ?
    ");
    $stmt->execute([$skillId, $userId]);

    if (!$stmt->fetch()) {
        header("Location: skills.php?error=notfound");
        exit;
    }

    // Vérifier si la compétence est liée à un échange
    $check = $pdo->prepare("
        SELECT id
        FROM exchanges
        WHERE skill_offered_id = ?
           OR skill_requested_id = ?
        LIMIT 1
    ");
    $check->execute([$skillId, $skillId]);

    if ($check->fetch()) {
        header("Location: skills.php?error=linked");
        exit;
    }

    // Supprimer uniquement la compétence de l'utilisateur connecté
    $delete = $pdo->prepare("
        DELETE FROM skills
        WHERE id = ? AND user_id = ?
    ");
    $delete->execute([$skillId, $userId]);

    header("Location: skills.php?deleted=1");
    exit;

} catch (PDOException $e) {
    header("Location: skills.php?error=delete");
    exit;
}
