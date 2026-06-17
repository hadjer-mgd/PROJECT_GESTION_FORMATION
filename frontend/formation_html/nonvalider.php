<?php
session_start();

$host = "localhost";
$port = "1521";
$username = "GESFOR";
$password = "gesfor123";
$dsn = "//$host:$port/XEPDB1";

$conn = oci_connect($username, $password, $dsn);
$role = strtolower($_SESSION['role'] ?? '');

if (!$conn) {
    $_SESSION['error']['nonvalid'] = "Erreur de connexion à Oracle : " . htmlentities(oci_error()['message']);
    redirectToNouvelle();
}

function redirectToNouvelle() {
    header("Location: nouvelle.php");
    exit();
}

function showErrorAndExit($key, $message) {
    $_SESSION['error'][$key] = $message;
    redirectToNouvelle();
}

function SupprimePlan($conn, $id_person, $id_formation, $exercice) {
    $sql = "DELETE FROM PFE_PLAN WHERE EXERCICE = :exercice AND ID_PERSON = :id_person AND ID_FORMATION = :id_formation";
    $stmt = oci_parse($conn, $sql);
    if (!$stmt) showErrorAndExit('nonvalid', "Erreur préparation requête : " . htmlentities(oci_error($conn)['message']));

    oci_bind_by_name($stmt, ':exercice', $exercice);
    oci_bind_by_name($stmt, ':id_person', $id_person);
    oci_bind_by_name($stmt, ':id_formation', $id_formation);

    if (!oci_execute($stmt, OCI_COMMIT_ON_SUCCESS)) {
        showErrorAndExit('nonvalid', "Erreur exécution requête : " . htmlentities(oci_error($stmt)['message']));
    }

    oci_free_statement($stmt);
    $_SESSION['success']['nonvalid'] = "Suppression du plan réussie.";
}

function getInscriptionData($conn, $id) {
    $sql = "SELECT ID_PER, ID_FORM, EXERCICE FROM PFE_NOUV_INSC WHERE ID = :id";
    $stmt = oci_parse($conn, $sql);
    oci_bind_by_name($stmt, ":id", $id);
    oci_execute($stmt);
    $data = oci_fetch_assoc($stmt);
    oci_free_statement($stmt);
    return $data;
}
function updateValidation($conn, $id, array $columns, $obsField, $reason) {
    $setParts = [];

    foreach ($columns as $col) {
        $setParts[] = "$col = 2";
    }

    if (in_array($obsField, ['OBS_DIR', 'OBS_FOR'])) {
        $setParts[] = "$obsField = :reason";
    }

    $setClause = implode(", ", $setParts);

    $sql = "UPDATE PFE_NOUV_INSC SET $setClause WHERE ID = :id";
    $stmt = oci_parse($conn, $sql);

    oci_bind_by_name($stmt, ":id", $id);
    oci_bind_by_name($stmt, ":reason", $reason);

    $result = oci_execute($stmt, OCI_COMMIT_ON_SUCCESS);
    oci_free_statement($stmt);

    return $result;
}

// --- Main Handler ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['inscription_id'])) {
    $inscriptionId = intval($_POST['inscription_id']);
    $reason = trim($_POST['reason'] ?? '');

    // Check if inscription exists
    $checkSql = "SELECT COUNT(*) AS CNT FROM PFE_NOUV_INSC WHERE ID = :id";
    $checkStmt = oci_parse($conn, $checkSql);
    oci_bind_by_name($checkStmt, ":id", $inscriptionId);
    oci_execute($checkStmt);
    $countRow = oci_fetch_assoc($checkStmt);
    oci_free_statement($checkStmt);

    if (($countRow['CNT'] ?? 0) == 0) {
        showErrorAndExit('nonvalid', "Cette inscription n'existe pas dans la base de données.");
    }

    $data = getInscriptionData($conn, $inscriptionId);
    if (!$data) {
        showErrorAndExit('nonvalid', "Données d'inscription introuvables.");
    }

    switch ($role) {
    case 'admin':
        updateValidation($conn, $inscriptionId, ['VAL_DIR', 'VAL_FOR'], 'OBS_DIR', $reason);
        SupprimePlan($conn, $data['ID_PER'], $data['ID_FORM'], $data['EXERCICE']);
        break;

    case 'admin formation':
        updateValidation($conn, $inscriptionId, ['VAL_DIR', 'VAL_FOR'], 'OBS_FOR', $reason);
        SupprimePlan($conn, $data['ID_PER'], $data['ID_FORM'], $data['EXERCICE']);
        break;

    case 'directeur':
        updateValidation($conn, $inscriptionId, ['VAL_DIR'], 'OBS_DIR', $reason);
        break;

    case 'service formation':
        updateValidation($conn, $inscriptionId, ['VAL_FOR'], 'OBS_FOR', $reason);
        SupprimePlan($conn, $data['ID_PER'], $data['ID_FORM'], $data['EXERCICE']);
        break;
    default:
        showErrorAndExit('nonvalid', "Rôle non reconnu : $role");
    }

    $_SESSION['success']['nonvalid'] = "L'inscription a été invalidée avec succès.";
    redirectToNouvelle();
} else {
    redirectToNouvelle();
}

?>
