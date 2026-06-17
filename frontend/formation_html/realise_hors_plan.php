<?php
session_start();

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

function existPFEInscription($conn, $id_person, $id_formation, $exercice) {
    $sql = "SELECT ID FROM PFE_PLAN WHERE EXERCICE = :exercice AND ID_PERSON = :id_person AND ID_FORMATION = :id_formation";
    $stmt = oci_parse($conn, $sql);

    oci_bind_by_name($stmt, ':exercice', $exercice);
    oci_bind_by_name($stmt, ':id_person', $id_person);
    oci_bind_by_name($stmt, ':id_formation', $id_formation);
    
    oci_execute($stmt);
    $row = oci_fetch_assoc($stmt);
    
    oci_free_statement($stmt);
    return $row !== false;
}

function canInsertPerson($conn, $id_person) {
    $query = "SELECT ID_ETAT FROM PFE_INFO_PERSON WHERE ID = :id_person";
    $stmt = oci_parse($conn, $query);
    oci_bind_by_name($stmt, ':id_person', $id_person);
    oci_execute($stmt);

    $row = oci_fetch_assoc($stmt);
    oci_free_statement($stmt);

    return $row && $row['ID_ETAT'] == 0;
}

function canInsertFormation($conn, $id_form) {
    $query = "SELECT ID_ETAT FROM PFE_INFO_FORMATION WHERE ID = :id_form";
    $stmt = oci_parse($conn, $query);
    oci_bind_by_name($stmt, ':id_form', $id_form);
    oci_execute($stmt);

    $row = oci_fetch_assoc($stmt);
    oci_free_statement($stmt);

    return $row && $row['ID_ETAT'] == 0;
}
function insertInscription($conn, $data) {
    $exercice = date("Y");

    if (!canInsertPerson($conn, $data['id_person']) || !canInsertFormation($conn, $data['id_formation'])) {
        $_SESSION['error']['realise'] = "Impossible d'inscrire : état non valide.";
        return;
    }

    if (existPFEInscription($conn, $data['id_person'], $data['id_formation'], $exercice)) {
        $_SESSION['error']['realise'] = "Cette personne est déjà inscrite à cette formation pour l'année $exercice.";
        return;
    }

    $sql = "INSERT INTO PFE_PLAN (
                ID, EXERCICE, ID_PERSON, ID_FORMATION, 
                OBJ, OBSERVATION, TRAN, HEB_RES, PRE, AUTRE, 
                F_GLOBAL, PED, DD, MODE_FIN, 
                DATE_DEBUT, DATE_FIN, REALISE, EXTRA
            ) 
            VALUES (
                SEQ_PFE_PLAN.NEXTVAL, :exercice, :id_person, :id_formation, 
                :obj, :observation, :tran, :heb_res, :pre, :autre, 
                :f_global, :ped, :dd, :mode_fin, 
                TO_DATE(:date_debut, 'YYYY-MM-DD'), 
                TO_DATE(:date_fin, 'YYYY-MM-DD'), 
                1, 1
            )";

    $stmt = oci_parse($conn, $sql);

    oci_bind_by_name($stmt, ':exercice', $exercice);
    oci_bind_by_name($stmt, ':id_person', $data['id_person']);
    oci_bind_by_name($stmt, ':id_formation', $data['id_formation']);
    oci_bind_by_name($stmt, ':obj', $data['objectif']);
    oci_bind_by_name($stmt, ':observation', $data['observation']);
    oci_bind_by_name($stmt, ':tran', $data['tran']);
    oci_bind_by_name($stmt, ':heb_res', $data['heb_res']);
    oci_bind_by_name($stmt, ':pre', $data['pre']);
    oci_bind_by_name($stmt, ':autre', $data['autre']);
    oci_bind_by_name($stmt, ':f_global', $data['f_global']);
    oci_bind_by_name($stmt, ':ped', $data['ped']);
    oci_bind_by_name($stmt, ':dd', $data['dd']);
    oci_bind_by_name($stmt, ':mode_fin', $data['mode_fin']);
    oci_bind_by_name($stmt, ':date_debut', $data['date_debut']);
    oci_bind_by_name($stmt, ':date_fin', $data['date_fin']);

    if (oci_execute($stmt)) {
        $_SESSION['success']['realise'] = "Inscription effectuée avec succès.";
    } else {
        $e = oci_error($stmt);
        $_SESSION['error']['realise'] = "Erreur lors de l'insertion : " . htmlentities($e['message']);
    }

    oci_free_statement($stmt);
}


// === Traitement principal ===
if ($_SERVER["REQUEST_METHOD"] == "POST" && !isset($_POST['show_history'])) {
    $data = [
    'id_person' => $_POST['id_person'] ?? null,
    'id_formation' => $_POST['id_formation'] ?? null,
    'objectif' => $_POST['objectif'] ?? null,
    'ped' => $_POST['ped'] ?? null,
    'tran' => $_POST['tran'] ?? null,
    'heb_res' => $_POST['heb_res'] ?? null,
    'pre' => $_POST['pre'] ?? null,
    'autre' => $_POST['autre'] ?? null,
    'f_global' => $_POST['f_global'] ?? null,
    'dd' => $_POST['dd'] ?? null,
    'mode_fin' => $_POST['mode_fin'] ?? null,
    'observation' => $_POST['observation'] ?? null,
    'date_debut' => $_POST['date_debut'] ?? null, // ⬅️ ajout
    'date_fin' => $_POST['date_fin'] ?? null      // ⬅️ ajout
];

    if ($data['id_person'] && $data['id_formation'] && $data['objectif']) {
        $conn = getConnection();
        insertInscription($conn, $data);
        oci_close($conn);
        header("Location: realise.php");
    } else {
        $_SESSION['error']['missing_fields'] = "Veuillez remplir tous les champs requis.";
        header("Location: realise.php");
    }
    exit();
}
?>
