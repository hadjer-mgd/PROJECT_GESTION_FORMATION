<?php
session_start();

// Vérifie que l'utilisateur est bien connecté
if (!isset($_SESSION['username'])) {
    header("Location: login.php");
    exit();
}

// Connexion à la base Oracle
$conn = oci_connect("GESFOR", "gesfor123", "localhost:1521/XEPDB1");

// Set the username as client identifier
if (isset($_SESSION['username'])) {
    // Use DBMS_SESSION.SET_IDENTIFIER to set the client identifier
    $stmt = oci_parse($conn, "BEGIN DBMS_SESSION.SET_IDENTIFIER(:username); END;");
    oci_bind_by_name($stmt, ":username", $_SESSION['username']);
    oci_execute($stmt);
    oci_free_statement($stmt);
}
// Vérifie que l'ID est bien passé et valide
if (isset($_GET['id'])) {
    $id_agent = $_GET['id'];

    // Prépare la requête sécurisée
    $query = "DELETE FROM AGENTUSER WHERE ID_AGENT ='$id_agent'";
    //préparer la requette 
    $stid = oci_parse($conn, $query);
  // Exécute la suppression
    oci_execute($stid);
 header("Location: utilisateur.php?success=supp");  
}
oci_free_statement($stid);
oci_close($conn);
?>
