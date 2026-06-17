<?php
session_start();

// Connexion Oracle
$host = "localhost";
$port = "1521";
$username = "GESFOR";
$password = "gesfor123";

$conn = oci_connect($username, $password, "//{$host}:{$port}/XEPDB1");

$role = isset($_SESSION['role']) ? strtolower($_SESSION['role']) : '';

if (!$conn) {
    $e = oci_error();
    $_SESSION['error']['valide'] = "Erreur de connexion à Oracle : " . htmlentities($e['message']);
    header("Location: nouvelle.php");
    exit();
}

// Vérifie si l'inscription existe déjà dans le plan
function existPFEPlan($conn, $id_person, $id_formation, $exercice) {
    $sql = "SELECT ID FROM PFE_PLAN 
            WHERE EXERCICE = :exercice AND ID_PERSON = :id_person AND ID_FORMATION = :id_formation";
    $stmt = oci_parse($conn, $sql);

    if (!$stmt) {
        $e = oci_error($conn);
        $_SESSION['error']['valide'] = "Erreur de préparation de la requête : " . htmlentities($e['message']);
        return false;
    }

    oci_bind_by_name($stmt, ':exercice', $exercice);
    oci_bind_by_name($stmt, ':id_person', $id_person);
    oci_bind_by_name($stmt, ':id_formation', $id_formation);

    $result = oci_execute($stmt, OCI_COMMIT_ON_SUCCESS);
    if (!$result) {
        $e = oci_error($stmt);
        $_SESSION['error']['valide'] = "Erreur d'exécution de la requête : " . htmlentities($e['message']);
        return false;
    }

    $row = oci_fetch_assoc($stmt);
    oci_free_statement($stmt);
    return $row !== false;
}

// Insère une nouvelle entrée dans le plan
function insertPFEPlan($conn, $id_person, $id_formation, $exercice) {
    if (existPFEPlan($conn, $id_person, $id_formation, $exercice)) {
        $_SESSION['error']['valide'] = "Cette inscription existe déjà dans le plan.";
        return false;
    }

    $sql = "INSERT INTO PFE_PLAN (ID, EXERCICE, ID_PERSON, ID_FORMATION)
            VALUES (SEQ_PFE_PLAN.NEXTVAL, :exercice, :id_person, :id_formation)";
    $stmt = oci_parse($conn, $sql);

    if (!$stmt) {
        $e = oci_error($conn);
        $_SESSION['error']['valide'] = "Erreur de préparation de l'insertion : " . htmlentities($e['message']);
        return false;
    }

    oci_bind_by_name($stmt, ':exercice', $exercice);
    oci_bind_by_name($stmt, ':id_person', $id_person);
    oci_bind_by_name($stmt, ':id_formation', $id_formation);

    $result = oci_execute($stmt, OCI_COMMIT_ON_SUCCESS);
    if (!$result) {
        $e = oci_error($stmt);
        $_SESSION['error']['valide'] = "Erreur d'exécution de l'insertion : " . htmlentities($e['message']);
        return false;
    }

    oci_free_statement($stmt);
    return true;
}


function updatePlanDate($conn, $id_person , $id_formation, $exercice, $date_debut, $date_fin) {
    $query = "UPDATE PFE_PLAN 
              SET DATE_DEBUT = TO_DATE(:date_debut, 'YYYY-MM-DD'), 
                  DATE_FIN = TO_DATE(:date_fin, 'YYYY-MM-DD') 
              WHERE ID_PERSON = :id_person AND ID_FORMATION = :id_formation AND EXERCICE = :exercice";

    $stmt = oci_parse($conn, $query);
    oci_bind_by_name($stmt, ':date_debut', $date_debut);
    oci_bind_by_name($stmt, ':date_fin', $date_fin);
    oci_bind_by_name($stmt, ':id_person', $id_person);
    oci_bind_by_name($stmt, ':id_formation', $id_formation);
    oci_bind_by_name($stmt, ':exercice', $exercice);
    
    $result = oci_execute($stmt, OCI_COMMIT_ON_SUCCESS);
    oci_free_statement($stmt);
    return $result;
}

// Mise à jour des dates dans l'inscription
function AddDate( $conn , $id , $date_debut , $date_fin ) {
    $query = "UPDATE PFE_NOUV_INSC 
              SET DATE_DEBUT = TO_DATE(:date_debut, 'YYYY-MM-DD'), 
                  DATE_FIN = TO_DATE(:date_fin, 'YYYY-MM-DD') 
              WHERE ID = :id";

    $stmt = oci_parse($conn, $query);
    oci_bind_by_name($stmt, ':id', $id);
    oci_bind_by_name($stmt, ':date_debut', $date_debut);
    oci_bind_by_name($stmt, ':date_fin', $date_fin);

    $result = oci_execute($stmt);
    oci_free_statement($stmt);
    oci_close($conn);

    return $result;
}

// Récupération des données d'une inscription
function getInscriptionData($conn, $id) {
    $sql = "SELECT * FROM PFE_NOUV_INSC WHERE ID = :id";
    $stmt = oci_parse($conn, $sql);
    oci_bind_by_name($stmt, ':id', $id);
    oci_execute($stmt);
    $data = oci_fetch_assoc($stmt);
    oci_free_statement($stmt);
    return $data ?: null;
}

// Mise à jour des colonnes de validation
function updateValidation($conn, $id, $columns) {
    $setClauses = array_map(fn($col) => "$col = 1", $columns);
    $sql = "UPDATE PFE_NOUV_INSC SET " . implode(", ", $setClauses) . " WHERE ID = :id";
    $stmt = oci_parse($conn, $sql);
    oci_bind_by_name($stmt, ':id', $id);
    $result = oci_execute($stmt, OCI_COMMIT_ON_SUCCESS);
    oci_free_statement($stmt);
    return $result;
}

// Traitement du formulaire
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['inscription_id'])) {
    $inscriptionId = intval($_POST['inscription_id']);
    $date_debut = $_POST['date_debut'];
    $date_fin = $_POST['date_fin'];

    // Vérification de l'existence
    $checkSql = "SELECT COUNT(*) AS CNT FROM PFE_NOUV_INSC WHERE ID = :id";
    $checkStmt = oci_parse($conn, $checkSql);
    oci_bind_by_name($checkStmt, ':id', $inscriptionId);
    oci_execute($checkStmt);
    $count = oci_fetch_assoc($checkStmt)['CNT'] ?? 0;
    oci_free_statement($checkStmt);

    if ($count == 0) {
        $_SESSION['error']['valide'] = "Cet Inscription n'existe pas dans la base de données.";
        header("Location: nouvelle.php");
        exit();
    }

    // Rôles
    switch ($role) {
        case 'admin':
        case 'admin formation':
            updateValidation($conn, $inscriptionId, ['VAL_DIR', 'VAL_FOR']);
            if (AddDate($conn,$inscriptionId , $date_debut, $date_fin)) {
                $_SESSION['success']['nouvelle'] = "Les dates ont été ajoutées avec succès.";
            } else {
                $_SESSION['error']['nouvelle'] = "Erreur lors de l'ajout des dates.";
            }
            $data = getInscriptionData($conn, $inscriptionId);
            if ($data) {
                if (insertPFEPlan($conn, $data['ID_PER'], $data['ID_FORM'], $data['EXERCICE'] +1 , $data['DATE_DEBUT'], $data['DATE_FIN'])) {
                    $_SESSION['success']['valide'] = "Inscription ajoutée au plan avec succès.";
                }
            }
            updatePlanDate($conn, $data['ID_PER'], $data['ID_FORM'], $data['EXERCICE'] + 1, $date_debut, $date_fin);
            break;

        case 'directeur':
            updateValidation($conn, $inscriptionId, ['VAL_DIR']);
            break;

        case 'service formation':
            updateValidation($conn, $inscriptionId, ['VAL_FOR']);
            if (AddDate($conn,$inscriptionId, $date_debut, $date_fin)) {
                $_SESSION['success']['nouvelle'] = "Les dates ont été ajoutées avec succès.";
            } else {
                $_SESSION['error']['nouvelle'] = "Erreur lors de l'ajout des dates.";
            }

            $data = getInscriptionData($conn, $inscriptionId);
            if ($data) {
                if (insertPFEPlan($conn, $data['ID_PER'], $data['ID_FORM'], $data['EXERCICE'] + 1, $data['DATE_DEBUT'], $data['DATE_FIN'])) {
                    $_SESSION['success']['valide'] = "Inscription ajoutée au plan avec succès.";
                }
            }
            updatePlanDate($conn, $data['ID_PER'], $data['ID_FORM'], $data['EXERCICE'] +1 , $date_debut, $date_fin);

            break;

        default:
            $_SESSION['error']['valide'] = "Rôle non reconnu.";
            header("Location: nouvelle.php");
            exit();
    }

    header("Location: nouvelle.php");
    exit();
} else {
    header("Location: nouvelle.php");
    exit();
}
?>
