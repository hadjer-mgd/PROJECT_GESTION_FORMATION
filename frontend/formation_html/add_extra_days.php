<?php 
// Démarrer la session pour gérer les utilisateurs connectés
session_start();

// Vérifier si l'utilisateur est connecté, sinon rediriger vers la page de connexion
if (!isset($_SESSION['username'])) {
    header("Location: login.php");
    exit();
}

// Fonction pour établir une connexion à la base de données Oracle
function getConnection() {
    // Connexion avec l'utilisateur et mot de passe Oracle
    $conn = oci_connect("GESFOR", "gesfor123", "localhost:1521/XEPDB1");
    if (!$conn) {
        $e = oci_error();
        die("Connexion échouée : " . htmlentities($e['message']));
    }
    return $conn;
}

// Fonction pour ajouter des jours supplémentaires à une période
function AddExtraDays($data) {
    $conn = getConnection();

    // Requête de mise à jour des jours supplémentaires
    $query = "UPDATE PFE_PERIOD SET 
              ADD_DAYS = :add_days,
              AD_DEB = TO_DATE(:ad_deb, 'YYYY-MM-DD'),
              AD_FIN = TO_DATE(:ad_fin, 'YYYY-MM-DD')
              WHERE ID = :id";

    $stmt = oci_parse($conn, $query);

    // Lier les valeurs aux paramètres
    oci_bind_by_name($stmt, ":id", $data['id']);
    oci_bind_by_name($stmt, ":add_days", $data['add_days']);
    oci_bind_by_name($stmt, ":ad_deb", $data['ad_deb']);
    oci_bind_by_name($stmt, ":ad_fin", $data['ad_fin']);

    // Exécuter la requête
    $result = oci_execute($stmt);

    // Libérer les ressources et fermer la connexion
    oci_free_statement($stmt);
    oci_close($conn);

    return $result;
}

// Traitement du formulaire envoyé en POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = [
        'ad_deb' => $_POST['ad_deb'],
        'ad_fin' => $_POST['ad_fin'],
        'add_days' => 1 // On suppose qu'on veut toujours activer les jours supplémentaires
    ];

    // Vérifier si un ID de période est bien transmis
    if (!empty($_POST['period_id'])) {
        $data['id'] = $_POST['period_id'];
        AddExtraDays($data);

        // Message de succès
        $_SESSION['success']['period'] = "Les jours supplémentaires ont été ajoutés avec succès.";
    } else {
        // Message d'erreur
        $_SESSION['error']['period'] = "Erreur : impossible d'ajouter des jours supplémentaires.";
    }

    // Rediriger vers la page des périodes
    header("Location: period.php");
    exit();
}

// Récupérer les périodes (fonction non définie ici, à ajouter dans ton code)
$conn = getConnection();
$periods = getAllPeriods($conn);
oci_close($conn);
?>
