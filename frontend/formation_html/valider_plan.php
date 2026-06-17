<?php
session_start();

// === Connexion Oracle ===
$host = "localhost";
$port = "1521";
$username = "GESFOR";
$password = "gesfor123";

$conn = oci_connect($username, $password, "//{$host}:{$port}/XEPDB1");
if (!$conn) {
    $e = oci_error();
    $_SESSION['error']['valide'] = "Erreur de connexion à Oracle : " . htmlentities($e['message']);
    redirectTo("plan.php");
}

function redirectTo($location) {
    header("Location: $location");
    exit();
}

function planExists($conn, $id) {
    $sql = "SELECT COUNT(*) AS CNT FROM PFE_PLAN WHERE ID = :id";
    $stmt = oci_parse($conn, $sql);
    oci_bind_by_name($stmt, ':id', $id);
    oci_execute($stmt);
    $row = oci_fetch_assoc($stmt);
    oci_free_statement($stmt);
    return $row['CNT'] > 0;
}

function arePlanDetailsFilled($conn, $id) {
    $fields = ['TRAN', 'HEB_RES', 'MODE_FIN', 'F_GLOBAL', 'PRE', 'AUTRE', 'DD', 'PED'];
    $sql = "SELECT " . implode(", ", $fields) . " FROM PFE_PLAN WHERE ID = :id";

    $stmt = oci_parse($conn, $sql);
    oci_bind_by_name($stmt, ':id', $id);
    oci_execute($stmt);
    $row = oci_fetch_assoc($stmt);
    oci_free_statement($stmt);

    if (!$row) return false;

    foreach ($fields as $field) {
        if (!isset($row[$field]) || trim($row[$field]) === '') {
            return false;
        }
    }

    return true;
}


function isFieldAlreadySet($conn, $id, $fieldName) {
    $allowedFields = ['CONFIRMER', 'REALISE'];
    if (!in_array($fieldName, $allowedFields)) {
        throw new InvalidArgumentException("Champ non autorisé: $fieldName");
    }

    $sql = "SELECT $fieldName FROM PFE_PLAN WHERE ID = :id";
    $stmt = oci_parse($conn, $sql);
    oci_bind_by_name($stmt, ':id', $id);
    oci_execute($stmt);
    $row = oci_fetch_assoc($stmt);
    oci_free_statement($stmt);

    return isset($row[$fieldName]) && $row[$fieldName] == 1;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['inscription_id'])) {
    $id = intval($_POST['inscription_id']);

    if (!planExists($conn, $id)) {
        $_SESSION['error']['valide'] = "Cette inscription n'existe pas.";
        redirectTo("plan.php");
    }

    if (!arePlanDetailsFilled($conn, $id)) {
        $_SESSION['error']['valide'] = "Veuillez remplir tous les champs de coût avant de continuer.";
        redirectTo("plan.php");
    }

    $sql = "SELECT TO_CHAR(DATE_DEBUT, 'YYYY-MM-DD') AS DATE_DEBUT, TO_CHAR(DATE_FIN, 'YYYY-MM-DD') AS DATE_FIN FROM PFE_PLAN WHERE ID = :id";
    $stmt = oci_parse($conn, $sql);
    oci_bind_by_name($stmt, ':id', $id);
    oci_execute($stmt);
    $row = oci_fetch_assoc($stmt);
    oci_free_statement($stmt);

    if (!$row || empty($row['DATE_DEBUT']) || empty($row['DATE_FIN'])) {
        $_SESSION['error']['valide'] = "Impossible de récupérer les dates.";
        redirectTo("plan.php");
    }

    $dateDebut = DateTime::createFromFormat('Y-m-d', $row['DATE_DEBUT']);
    $dateFin   = DateTime::createFromFormat('Y-m-d', $row['DATE_FIN']);

    if (!$dateDebut || !$dateFin) {
        $_SESSION['error']['valide'] = "Format de date invalide dans la base de données.";
        redirectTo("plan.php");
    }

    $todayStr      = (new DateTime())->format('Y-m-d');
    $twoDaysBefore = $dateDebut->modify('-2 days')->format('Y-m-d');
    $oneDayBefore  = (clone $dateDebut)->modify('+1 day')->format('Y-m-d'); // Undo first modify
    $dayAfterFin   = $dateFin->modify('+1 day')->format('Y-m-d');

    if ($todayStr === $twoDaysBefore || $todayStr === $oneDayBefore) {
        $field = "CONFIRMER";
        $message = "Formation confirmée avec succès.";
    } elseif ($todayStr === $dayAfterFin) {
        $field = "REALISE";
        $message = "Formation marquée comme réalisée.";
    } else {
        $_SESSION['error']['valide'] = "Action non autorisée aujourd’hui.";
        redirectTo("plan.php");
    }

   
    $sql = "UPDATE PFE_PLAN SET $field = 1 WHERE ID = :id";
    $stmt = oci_parse($conn, $sql);
    oci_bind_by_name($stmt, ':id', $id);

    if (oci_execute($stmt)) {
        oci_commit($conn);
        $_SESSION['success']['valide'] = $message;
    } else {
        $e = oci_error($stmt);
        $_SESSION['error']['valide'] = "Erreur de mise à jour : " . htmlentities($e['message']);
    }

    oci_free_statement($stmt);
    redirectTo("plan.php");
}
?>
