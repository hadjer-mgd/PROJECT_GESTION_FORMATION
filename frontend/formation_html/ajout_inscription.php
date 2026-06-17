<?php
session_start();

// Connexion à la base de données Oracle
function getConnection() {
    $host = "localhost";  
    $port = "1521";      
    $username = "GESFOR"; 
    $password = "gesfor123";     

    $conn = oci_connect($username, $password, "$host:$port/XEPDB1");
    if (!$conn) {
        die("Erreur de connexion à la base de données.");
    }
    return $conn;
}

// Vérifie si une inscription existe déjà pour une personne à une formation donnée dans l’année
function existPFEInscription($conn, $id_person, $id_formation, $exercice) {
    $sql = "SELECT ID FROM PFE_NOUV_INSC WHERE EXERCICE = :exercice AND ID_PER = :id_person AND ID_FORM = :id_formation";
    $stmt = oci_parse($conn, $sql);

    oci_bind_by_name($stmt, ':exercice', $exercice);
    oci_bind_by_name($stmt, ':id_person', $id_person);
    oci_bind_by_name($stmt, ':id_formation', $id_formation);
    
    $result = oci_execute($stmt);
    $row = oci_fetch_assoc($stmt);
    
    oci_free_statement($stmt);
    return $row !== false;
}

// Vérifie si la personne est autorisée à s'inscrire
function canInsertPerson($conn, $id_person) {
    $query = "SELECT ID_ETAT FROM PFE_INFO_PERSON WHERE ID = :id_person";
    $stmt = oci_parse($conn, $query);
    oci_bind_by_name($stmt, ':id_person', $id_person);
    oci_execute($stmt);

    $row = oci_fetch_assoc($stmt);
    oci_free_statement($stmt);

    return $row && $row['ID_ETAT'] == 0;
}

// Vérifie si la formation est active
function canInsertFormation($conn, $id_form) {
    $query = "SELECT ID_ETAT FROM PFE_INFO_FORMATION WHERE ID = :id_form";
    $stmt = oci_parse($conn, $query);
    oci_bind_by_name($stmt, ':id_form', $id_form);
    oci_execute($stmt);

    $row = oci_fetch_assoc($stmt);
    oci_free_statement($stmt);

    return $row && $row['ID_ETAT'] == 0;
}

// Insère une nouvelle inscription si toutes les conditions sont réunies
function insertInscription($conn, $id_per, $id_form, $obj ,$priorite) {
    $exercice = date("Y");

    // Vérification des droits et état
    if (!canInsertPerson($conn, $id_per) || !canInsertFormation($conn, $id_form)) {
        $_SESSION['error']['inscription'] = "Impossible d'inscrire : état non valide.";
        return;
    }
    if (existPFEInscription($conn, $id_per, $id_form, $exercice)) {
        $_SESSION['error']['inscription'] = "Cette personne est déjà inscrite à cette formation pour l'année $exercice.";
        return;
    }

    // Insertion
    $sql = "INSERT INTO PFE_NOUV_INSC (ID, EXERCICE, ID_PER, ID_FORM, OBJ ,FOR_SESSION) 
            VALUES (SEQ_NOUV_INSC.NEXTVAL, :exercice, :id_per, :id_form, :obj ,:priorite)";
    $stmt = oci_parse($conn, $sql);

    oci_bind_by_name($stmt, ':exercice', $exercice);
    oci_bind_by_name($stmt, ':id_per', $id_per);
    oci_bind_by_name($stmt, ':id_form', $id_form);
    oci_bind_by_name($stmt, ':obj', $obj);
    oci_bind_by_name($stmt, ':priorite', $priorite);

    if (oci_execute($stmt)) {
        $_SESSION['success']['inscription'] = "Inscription effectuée avec succès.";
    } else {
        $e = oci_error($stmt);
        $_SESSION['error']['inscription'] = "Erreur lors de l'insertion : " . htmlentities($e['message']);
    }

    oci_free_statement($stmt);
}

// === Traitement principal ===
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    if (!isset($_POST['show_history'])) {
        $formation = $_POST['formation_id'] ?? null;
        $person = $_POST['person_id'] ?? null; 
        $objectif = $_POST['objectif'] ?? null;
        $priorite = $_POST['priorite'] ?? null;

        if ($formation && $person && $objectif) {
            $conn = getConnection();
            insertInscription($conn, $person, $formation, $objectif ,$priorite);
            oci_close($conn);
            header("Location: nouvelle.php");
        } else {
            $_SESSION['error']['missing_fields'] = "Veuillez remplir tous les champs requis.";
            header("Location: nouvelle.php");
            
        }
        exit();
    }
}
?>
