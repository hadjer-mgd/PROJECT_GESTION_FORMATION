<?php
session_start();

if (!isset($_SESSION['username'])) {
    header("Location: login.php");
    exit();
}

// Vérifier si l'ID du catalogue est fourni
if (!isset($_GET['id'])) {
    $_SESSION['error']['catalogue'] = "Paramètre ID manquant !";
    header("Location: catalogue.php");
    exit();
}

$id = $_GET['id'];

// Connexion à la base de données Oracle
$conn = oci_connect("GESFOR", "gesfor123", "localhost:1521/XEPDB1");

// Set the username as client identifier
if (isset($_SESSION['username'])) {
    // Use DBMS_SESSION.SET_IDENTIFIER to set the client identifier
    $stmt = oci_parse($conn, "BEGIN DBMS_SESSION.SET_IDENTIFIER(:username); END;");
    oci_bind_by_name($stmt, ":username", $_SESSION['username']);
    oci_execute($stmt);
    oci_free_statement($stmt);
}

// Récupérer les informations du catalogue à supprimer (avec le nom de l'organisme)
$query = "SELECT c.LIEN, c.EXERCICE, o.NOM as ORGANISME_NOM 
          FROM CATALOGUE c 
          JOIN PFE_CODE_ORGANISM o ON c.ID_ORGANISM = o.ID 
          WHERE c.ID_CATALOGUE = :id";
$stid = oci_parse($conn, $query);
oci_bind_by_name($stid, ":id", $id);

if (!oci_execute($stid)) {
    $error = oci_error($stid);
    $_SESSION['error']['catalogue'] = "Erreur lors de la récupération du catalogue : " . $error['message'];
    oci_free_statement($stid);
    oci_close($conn);
    header("Location: catalogue.php");
    exit();
}

$row = oci_fetch_assoc($stid);
oci_free_statement($stid);

if ($row) {
    $filePath = $row['LIEN'];
    $exercice = $row['EXERCICE'];
    $organisme = $row['ORGANISME_NOM'];

    // Supprimer physiquement le fichier s'il existe
    if (!empty($filePath) && file_exists($filePath)) {
        if (!unlink($filePath)) {
            $_SESSION['error']['catalogue'] = "Impossible de supprimer le fichier physique.";
            oci_close($conn);
            header("Location: catalogue.php");
            exit();
        }
    }

    // Supprimer l'entrée de la base de données
    $deleteQuery = "DELETE FROM CATALOGUE WHERE ID_CATALOGUE = :id";
    $stid = oci_parse($conn, $deleteQuery);
    oci_bind_by_name($stid, ":id", $id);
    
    if (oci_execute($stid)) {
        $_SESSION['success']['catalogue'] = "Catalogue supprimé avec succès";
    } else {
        $error = oci_error($stid);
        $_SESSION['error']['catalogue'] = "Erreur lors de la suppression : " . $error['message'];
    }
    
    oci_free_statement($stid);
    
} else {
    $_SESSION['error']['catalogue'] = "Catalogue non trouvé !";
}

oci_close($conn);

// Rediriger vers la page catalogue
header("Location: catalogue.php");
exit();
?>