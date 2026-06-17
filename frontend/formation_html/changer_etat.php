<?php
session_start();
// Créer une connexion à la base de données Oracle
$conn = oci_connect("GESFOR", "gesfor123", "localhost:1521/XEPDB1");
// Set the username as client identifier
if (isset($_SESSION['username'])) {
    // Use DBMS_SESSION.SET_IDENTIFIER to set the client identifier
    $stmt = oci_parse($conn, "BEGIN DBMS_SESSION.SET_IDENTIFIER(:username); END;");
    oci_bind_by_name($stmt, ":username", $_SESSION['username']);
    oci_execute($stmt);
    oci_free_statement($stmt);
}
if (isset($_GET['id']) && isset($_GET['etat']))
{ 
    $idagent=$_GET['id'];
    $etat=$_GET['etat'];
    echo $idagent;

}

if ($etat == 1) {
    $query = "UPDATE AGENTUSER SET ETAT = 0 WHERE ID_AGENT ='$idagent'";
    // Préparer la requête
$stid = oci_parse($conn, $query);

// Exécuter la requête
oci_execute($stid);
oci_commit($conn);

}else{// $etat == 0
    $query = "UPDATE AGENTUSER SET ETAT = 1 WHERE ID_AGENT ='$idagent'";
    // Préparer la requête
$stid = oci_parse($conn, $query);

// Exécuter la requête
oci_execute($stid);
oci_commit($conn);

}
 
header("Location: utilisateur.php");


// Fermer la connexion à la base de données
oci_free_statement($stid);
oci_close($conn);
?>
