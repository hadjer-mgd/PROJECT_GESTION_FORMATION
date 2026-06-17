<?php
$host = 'localhost';
$service_name = 'XEPDB1';
$username = 'GESFOR';
$password = 'gesfor123';

$conn = oci_connect($username, $password, "$host/$service_name");

if (!$conn) {
    $error = oci_error();
    die("Erreur de connexion à la base Oracle : " . $error['message']);
}
?>
