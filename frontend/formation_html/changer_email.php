<?php
session_start();

// Vérifiez si l'utilisateur est connecté
if (!isset($_SESSION['username'])) {
    header("Location: login.php");
    exit();
}

// Connexion à la base de données Oracle
$conn = oci_connect('GESFOR', 'gesfor123', 'localhost/XEPDB1');
if (!$conn) {
    $e = oci_error();
    die("Connexion échouée : " . $e['message']);
}

// Récupérations des informations de l'utilisateur connecté
$username = $_SESSION['USERNAME_AGENT'];
$role = $_SESSION['ROLE_AGENT'];

// Requête pour obtenir les informations de l'utilisateur
$query = "SELECT EMAIL, DEPARTEMENT, UNITE, DIRECTION FROM AGENTUSER WHERE USERNAME_AGENT = :username";
$stid = oci_parse($conn, $query);
oci_bind_by_name($stid, ':username', $username);
oci_execute($stid);
$userData = oci_fetch_assoc($stid);

if (!$userData) {
    die("Utilisateur non trouvé.");
}

$oldEmail = $userData['EMAIL'];
$idDep = $userData['DEPARTEMENT'];
$idUnite = $userData['UNITE'];
$idDirection = $userData['DIRECTION'];

// Form submission handling
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $newEmail = trim($_POST['new_email']);

    // Vérification du format de la nouvelle adresse e-mail
    if (filter_var($newEmail, FILTER_VALIDATE_EMAIL) && preg_match('/@sonatrach\.dz$/', $newEmail)) {
        // Mise à jour de l'adresse e-mail dans la base de données
        $updateQuery = "UPDATE AGENTUSER SET EMAIL = :new_email WHERE USERNAME_AGENT = :username";
        $updateStid = oci_parse($conn, $updateQuery);
        oci_bind_by_name($updateStid, ':new_email', $newEmail);
        oci_bind_by_name($updateStid, ':username', $username);
        
        if (oci_execute($updateStid)) {
            echo "<p>Email mis à jour avec succès.</p>";
            $oldEmail = $newEmail; // Met à jour l'ancienne adresse e-mail affichée
        } else {
            echo "<p>Erreur lors de la mise à jour de l'adresse e-mail.</p>";
        }
    } else {
        echo "<p>Veuillez saisir une adresse e-mail valide se terminant par @sonatrach.dz.</p>";
    }
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
    <link rel="stylesheet" href="../formation_css/css/bootstrap.css">
    <link rel="stylesheet" href="../formation_css/navbar.css">
    <link rel="stylesheet" href="../formation_css/acceuil.css?v=2">
    <title>Changer l'Email</title>
</head>
<body>
    <?php include 'navbar.php'; ?>

    <div class="container mt-5">
        <div class="row">
            <div class="col-md-6 offset-md-3">
                <div class="card">
                    <div class="card-header">
                        <h4>Changer l'Email</h4>
                    </div>
                    <div class="card-body">
                        <p><strong>Nom d'utilisateur : </strong> <?= htmlspecialchars($username) ?></p>
                        <p><strong>Rôle : </strong> <?= htmlspecialchars($role) ?></p>
                        <p><strong>Ancienne adresse e-mail : </strong> <?= htmlspecialchars($oldEmail) ?></p>
                        <form method="post">
                            <div class="form-group">
                                <label for="new_email">Nouvelle adresse e-mail :</label>
                                <input type="email" class="form-control" id="new_email" name="new_email" required>
                            </div>
                            <button type="submit" class="btn btn-primary mt-3">Changer l'Email</button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>