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
$email=$_POST['email'];
$role=$_POST['role'];
$iduser=$_POST['iduser'];
$division_map = [
    1=>"DIV_RAF",
    2=>"DIV_PEC",
    3 =>"DIV_DEV",
    4 =>"SIEGE_RPC",
   
];

$Division= $division_map[$_POST['division']]; 


$unite=$_POST['unite']; 

// Préparer la requête SQL
$query = "UPDATE AGENTUSER SET EMAIL='$email', ROLE_AGENT='$role',UNITE='$unite',DIVISION='$Division' WHERE ID_AGENT='$iduser'";


// Préparer la requête
$stid = oci_parse($conn, $query);

// Exécuter la requête
oci_execute($stid);

header('Location: utilisateur.php?success=modif');
// Fermer la connexion à la base de données
oci_free_statement($stid);
oci_close($conn);
?>
