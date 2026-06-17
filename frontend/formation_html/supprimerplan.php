<?php
session_start();
// Connexion à la base de données Oracle
$host = "localhost";  
$port = "1521";      
$username = "GESFOR"; 
$password = "gesfor123"; 

$conn = oci_connect($username, $password, "//" . $host . ":" . $port . "/XEPDB1");

if (!$conn) {
    die("Erreur de connexion à la base de données.");
}
if (isset($_SESSION['username'])) {
    $stmt = oci_parse($conn, "BEGIN DBMS_SESSION.SET_IDENTIFIER(:username); END;");
    oci_bind_by_name($stmt, ":username", $_SESSION['username']);
    $result = oci_execute($stmt);
    if (!$result) {
        $e = oci_error($stmt);
        error_log("Erreur lors de la définition du client identifier: " . $e['message']);
    }
    oci_free_statement($stmt);
}
// Vérifier si le formulaire a été soumis avec POST et si l'ID de l'inscription est bien présent
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['inscription_id'])) {
    // Récupérer l'ID de l'inscription à supprimer
    $inscriptionId = $_POST['inscription_id'];

    // Vérifier si l'ID existe avant de supprimer
    $checkSql = "SELECT COUNT(*) FROM PFE_PLAN WHERE ID = :id";
    $checkStmt = oci_parse($conn, $checkSql);
    oci_bind_by_name($checkStmt, ":id", $inscriptionId);
    oci_execute($checkStmt);
    $count = oci_fetch_assoc($checkStmt)['COUNT(*)'];

    if ($count == 0) {
        $_SESSION['error']['plan'] = "Cet ID n'existe pas dans la base de données.";
        exit();
    }

    // Préparer la requête SQL pour supprimer l'inscription
    $sql = "DELETE FROM PFE_PLAN WHERE ID = :id";
    $stmt = oci_parse($conn, $sql);

    // Lier l'ID de l'inscription à la requête
    oci_bind_by_name($stmt, ":id", $inscriptionId);

    // Exécuter la requête
    $result = oci_execute($stmt, OCI_COMMIT_ON_SUCCESS);

    if ($result) {
        $_SESSION['success']['plan'] ="suppression avcec sucées";
        header("Location: plan.php");
        exit();
    } else {
        // Si la suppression échoue, afficher un message d'erreur
        $error = oci_error($stmt); // Capture des erreurs Oracle
        echo "Erreur SQL : " . $error['message'];
    }

    // Libérer la mémoire utilisée par la requête et fermer la connexion
    oci_free_statement($stmt);
    oci_close($conn);
} else {
    // Si la méthode n'est pas POST ou si l'ID n'est pas défini, redirigez l'utilisateur
    header("Location: plan.php");
    exit();
}
?>
