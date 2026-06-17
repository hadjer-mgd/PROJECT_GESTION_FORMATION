<?php
session_start();

// --- Connexion Oracle ---
$host = "localhost";
$port = "1521";
$username = "GESFOR";
$password = "gesfor123";
$conn = oci_connect($username, $password, "//{$host}:{$port}/XEPDB1");

if (!$conn) {
    $_SESSION['error']['valide'] = "❌ Erreur Oracle : " . htmlentities(oci_error()['message']);
    header("Location: plan.php");
    exit();
}

// --- Fonctions Générales ---
function redirect($url) {
    header("Location: $url");
    exit();
}

function fetchOne($conn, $sql, $params = []) {
    $stmt = oci_parse($conn, $sql);
    foreach ($params as $key => $value) {
        oci_bind_by_name($stmt, $key, $params[$key]);
    }
    oci_execute($stmt);
    $row = oci_fetch_assoc($stmt);
    oci_free_statement($stmt);
    return $row;
}

function executeQuery($conn, $sql, $params = [], $autoCommit = true) {
    $stmt = oci_parse($conn, $sql);
    foreach ($params as $key => $value) {
        oci_bind_by_name($stmt, $key, $params[$key]);
    }
    $result = oci_execute($stmt, $autoCommit ? OCI_COMMIT_ON_SUCCESS : OCI_DEFAULT);
    $error = $result ? null : oci_error($stmt);
    oci_free_statement($stmt);
    return [$result, $error];
}

// --- Fonctions Métier ---
function planExists($conn, $id) {
    $row = fetchOne($conn, "SELECT COUNT(*) AS CNT FROM PFE_PLAN WHERE ID = :id", [':id' => $id]);
    return $row && $row['CNT'] > 0;
}

function isCostSectionFilled($conn, $id) {
    $fields = ['TRAN', 'HEB_RES', 'MODE_FIN', 'F_GLOBAL', 'PRE', 'AUTRE', 'DD', 'PED'];
    $sql = "SELECT " . implode(", ", $fields) . " FROM PFE_PLAN WHERE ID = :id";
    $row = fetchOne($conn, $sql, [':id' => $id]);
    if (!$row) return false;

    foreach ($fields as $field) {
        if (!isset($row[$field]) || trim($row[$field]) === '') {
            return false;
        }
    }
    return true;
}

function updatePlanDate($conn, $id, $dateDebut, $dateFin) {
    $sql = "
    SELECT 
        form.NB_SESSION AS S, 
        plan.NB_NON_CONFIRMER
    FROM PFE_PLAN plan
    JOIN PFE_INFO_FORMATION form ON plan.ID_FORMATION = form.ID
    WHERE plan.ID = :id
    ";
    $row = fetchOne($conn, $sql, [':id' => $id]);

    if (!$row) {
        $_SESSION['error']['valide'] = "❌ Erreur récupération formation.";
        return false;
    }

    $nbMaxReports = (int)$row['S'] - 1;
    if ((int)$row['NB_NON_CONFIRMER'] >= $nbMaxReports) {
        $_SESSION['error']['valide'] = "❌ Nombre maximal de reports atteint.";
        return false;
    }

    $updateSQL = "UPDATE PFE_PLAN 
                  SET DATE_DEBUT = TO_DATE(:date_debut, 'YYYY-MM-DD'),
                      DATE_FIN = TO_DATE(:date_fin, 'YYYY-MM-DD'),
                      NB_NON_CONFIRMER = NB_NON_CONFIRMER + 1
                  WHERE ID = :id";
    [$result, $error] = executeQuery($conn, $updateSQL, [
        ':id' => $id,
        ':date_debut' => $dateDebut,
        ':date_fin' => $dateFin
    ]);

    if (!$result) {
        $_SESSION['error']['valide'] = "❌ Erreur lors de la mise à jour : " . htmlentities($error['message']);
        return false;
    }

    return true;
}

function updateObservationIfNeeded($conn, $id, $note = " Formation réalisée mais non assistée !") {
    $row = fetchOne($conn, "SELECT OBSERVATION FROM PFE_PLAN WHERE ID = :id", [':id' => $id]);
    $obs = $row ? trim($row['OBSERVATION']) : '';
    if (strpos($obs, $note) === false) {
        $newObs = $obs . $note;
        executeQuery($conn, "UPDATE PFE_PLAN SET OBSERVATION = :obs WHERE ID = :id", [
            ':obs' => $newObs,
            ':id' => $id
        ]);
    }
}

// --- Traitement Formulaire ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['inscription_id'])) {
    $id = (int) $_POST['inscription_id'];
    $newDateDebut = $_POST['date_debut'] ?? '';
    $newDateFin = $_POST['date_fin'] ?? '';

    if (!planExists($conn, $id)) {
        $_SESSION['error']['valide'] = "❌ Plan introuvable.";
        redirect("plan.php");
    }

    if (!isCostSectionFilled($conn, $id)) {
        $_SESSION['error']['valide'] = "❌ Veuillez remplir les champs de coût.";
        redirect("plan.php");
    }

    $dates = fetchOne($conn, "SELECT TO_CHAR(DATE_DEBUT, 'YYYY-MM-DD') AS DATE_DEBUT, TO_CHAR(DATE_FIN, 'YYYY-MM-DD') AS DATE_FIN FROM PFE_PLAN WHERE ID = :id", [':id' => $id]);

    if (!$dates || empty($dates['DATE_DEBUT']) || empty($dates['DATE_FIN'])) {
        $_SESSION['error']['valide'] = "❌ Dates introuvables.";
        redirect("plan.php");
    }

    $today = date('Y-m-d');
    $dateDebut = new DateTime($dates['DATE_DEBUT']);
    $dateFin = new DateTime($dates['DATE_FIN']);

    $twoDaysBefore = $dateDebut->modify('-2 days')->format('Y-m-d');
    $oneDayBefore = $dateDebut->modify('+3 days')->format('Y-m-d'); // correction logique si nécessaire
    $afterFin = (clone $dateFin)->modify('+1 day')->format('Y-m-d');

    $field = null;
    $message = "";

    if ($today === $twoDaysBefore || $today === $oneDayBefore) {
        if (!updatePlanDate($conn, $id, $newDateDebut, $newDateFin)) {
            redirect("plan.php");
        }
        $field = "CONFIRMER";
        $message = "✅ Formation reportée avec succès.";
    } elseif ($today === $afterFin) {
        updateObservationIfNeeded($conn, $id);
        $field = "REALISE";
        $message = "ℹ️ Formation marquée comme non assistée.";
    } else {
        $_SESSION['error']['valide'] = "❌ Action non autorisée aujourd’hui.";
        redirect("plan.php");
    }

    $sqlUpdate = "UPDATE PFE_PLAN SET $field = 2 WHERE ID = :id";
    [$success, $err] = executeQuery($conn, $sqlUpdate, [':id' => $id]);

    if ($success) {
        $_SESSION['success']['valide'] = $message;
    } else {
        $_SESSION['error']['valide'] = "❌ Erreur de mise à jour : " . htmlentities($err['message']);
    }

    redirect("plan.php");
}
?>
