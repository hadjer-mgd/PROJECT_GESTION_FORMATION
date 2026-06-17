<?php
session_start();

// Redirect if not logged in
if (!isset($_SESSION['username'])) {
    header("Location: login.php");
    exit();
}



$messages = [];

foreach (['error', 'success', 'exist'] as $type) {
    if (isset($_SESSION[$type])) {
        if (is_array($_SESSION[$type])) {
            foreach ($_SESSION[$type] as $msg) {
                $messages[] = ['type' => $type, 'text' => $msg];
            }
        } else {
            $messages[] = ['type' => $type, 'text' => $_SESSION[$type]];
        }
        unset($_SESSION[$type]);
    }
}
?>

<?php foreach ($messages as $msg): ?>
    <div class="popup-message <?php echo $msg['type']; ?>">
        <?php echo htmlentities($msg['text']); ?>
    </div>
<?php endforeach; ?>

<style>
.popup-message {
    position: fixed;
    top: 20px;
    left: 50%;
    transform: translateX(-50%);
    padding: 15px 25px;
    border-radius: 8px;
    font-family: 'Arial', sans-serif;
    font-size: 16px;
    font-weight: bold;
    z-index: 9999;
    box-shadow: 0 4px 8px rgba(0,0,0,0.1);
    opacity: 0;
    animation: fadeIn 0.5s forwards;
    margin-bottom: 10px;
}

.popup-message.success {
    background-color: #d4edda;
    color: #155724;
    border: 1px solid #c3e6cb;
}

.popup-message.error {
    background-color: #f8d7da;
    color: #721c24;
    border: 1px solid #f5c6cb;
}

.popup-message.exist {
    background-color: #fff3cd;
    color: #856404;
    border: 1px solid #ffeeba;
}

@keyframes fadeIn {
    to { opacity: 1; }
}

@keyframes fadeOut {
    to { opacity: 0; }
}
</style>

<script>
    document.addEventListener("DOMContentLoaded", function() {
        const popups = document.querySelectorAll('.popup-message');
        popups.forEach((popup, index) => {
            setTimeout(() => {
                popup.style.animation = 'fadeOut 1s forwards';
                setTimeout(() => popup.remove(), 1000);
            }, 13000 + index * 200); // slight delay between messages
        });
    });
</script>

<?php

$role = isset($_SESSION['role']) ? strtolower($_SESSION['role']) : '';
setlocale(LC_NUMERIC, 'en_US'); // Pour les points comme séparateurs décimaux

// Oracle connection function
function getConnection() {
    $conn = oci_connect("GESFOR", "gesfor123", "localhost:1521/XEPDB1");
    if (!$conn) {
        die("Erreur de connexion à la base de données.");
    }
             // Définir le client identifier pour le trigger
             if (isset($_SESSION['username'])) {
                $client_id = $_SESSION['username'];
                $stmt = oci_parse($conn, "BEGIN DBMS_SESSION.SET_IDENTIFIER(:id); END;");
                oci_bind_by_name($stmt, ":id", $client_id);
                oci_execute($stmt);
            }
    return $conn;

}

// Fetch data from DB
function fetchData($conn, $sql, $params = []) {
    $stmt = oci_parse($conn, $sql);
    foreach ($params as $key => &$val) {
        oci_bind_by_name($stmt, $key, $val);
    }
    oci_execute($stmt);
    $result = [];
    while ($row = oci_fetch_assoc($stmt)) {
        $result[] = $row;
    }
    return $result;
}
function getEtatFormation($id) {
    $conn = getConnection();
    $sql = "SELECT DATE_DEBUT, DATE_FIN, CONFIRMER, REALISE FROM PFE_PLAN WHERE ID = :id";
    $stmt = oci_parse($conn, $sql);
    oci_bind_by_name($stmt, ":id", $id);
    oci_execute($stmt);
    $row = oci_fetch_assoc($stmt);

    if (!$row) return ['etat' => 'Inconnu', 'badge' => 'bg-dark'];

    $now = new DateTime();
    $dateDebut = new DateTime($row['DATE_DEBUT']);
    $dateFin = new DateTime($row['DATE_FIN']);
    $confirmer = (int)$row['CONFIRMER'];
    $realise = (int)$row['REALISE'];

    $dateAvantDeuxJours = clone $dateDebut;
    $dateAvantDeuxJours->modify('-2 days');

    $etat = 'Inconnu';
    $badge = 'bg-dark';

    if ($now < $dateAvantDeuxJours && ($confirmer == 0 || $confirmer == 2)) {
        $etat = 'A venir'; 
        $badge = 'bg-info';
    } elseif ($now >= $dateAvantDeuxJours && $now < $dateDebut && $confirmer == 0) {
        $etat = 'En attente de confirmation'; 
        $badge = 'bg-warning';
    } elseif ($now >= $dateAvantDeuxJours && $now < $dateDebut && $confirmer == 1) {
        $etat = 'En attente de réalisation'; 
        $badge = 'bg-primary';
    } elseif ($now >= $dateDebut && $now <= $dateFin && $confirmer == 1) {
        $etat = 'En cours'; 
        $badge = 'bg-secondary';
    } elseif ($now > $dateFin) {
        if ($realise == 1) {
            $etat = 'Réalisée'; 
            $badge = 'bg-success';
        } elseif ($realise == 2) {
            $etat = 'Non assister';
            $badge = 'bg-danger';
        }
    }

    return ['etat' => $etat, 'badge' => $badge];
}


function getFormationPlanData($conn, $year) {
    $sql = "
    SELECT DISTINCT 
        plan.ID,
        plan.EXERCICE, 
        div.NOM AS DIVISION,
        uni.NOM AS UNITE, 
        dir.NOM AS DIRECTION, 
        dep.NOM AS DEPARTEMENT,
        e.MATRICULE, 
        e.NOM, 
        e.PRENOM, 
        e.AGE, 
        e.SEXE, 
        TO_CHAR(e.DATE_N, 'YYYY-MM-DD') AS DATE_N, 
        TO_CHAR(e.DATE_R, 'YYYY-MM-DD') AS DATE_R, 
        e.ANCEINNET,
        csp.CODE AS CSP,
        df.CODE AS DOMAINE_FONCTION,
        fct.NOM AS FONCTION,
        dform.CODE AS DOMAINE_FORMATION,
        codf.CODE AS CODAGE_FORMATION, 
        form.INTITULE, 
        niv.NOM AS NIVEAU, 
        nat.NOM AS NATURE, 
        src.NOM AS SOURCE,
        typ.NOM AS TYPE, 
        m.NOM AS MODE_FORMATION, 
        cf.CODE AS CODE, 
        org.CODE AS ORGANISME,
        form.LIEU, 
        form.PAYS, 
        form.DURE_H AS H, 
        form.NB_SESSION AS S, 
        form.DURE_J AS J,
        plan.PED, 
        plan.TRAN, 
        plan.HEB_RES, 
        plan.PRE, 
        plan.AUTRE, 
        plan.F_GLOBAL, 
        plan.DD, 
        plan.MODE_FIN, 
        plan.OBSERVATION,
        plan.DATE_DEBUT,
        plan.DATE_FIN,
        plan.NB_NON_CONFIRMER
    FROM PFE_PLAN plan
    JOIN PFE_INFO_PERSON e ON plan.ID_PERSON = e.ID
    JOIN PFE_INFO_FORMATION form ON plan.ID_FORMATION = form.ID
    LEFT JOIN PFE_DIVISION div ON e.ID_DIVISION = div.ID
    LEFT JOIN PFE_UNITE uni ON e.ID_UNITE = uni.ID
    LEFT JOIN PFE_DIRECTION dir ON e.ID_DIRECTION = dir.ID
    LEFT JOIN PFE_DEPARTEMENT dep ON e.ID_DEP = dep.ID
    LEFT JOIN PFE_CSP csp ON e.ID_CSP = csp.ID
    LEFT JOIN PFE_DOMAINE_FONCTION df ON e.ID_DOMAINE = df.ID
    LEFT JOIN PFE_CODAGE_FONCTION fct ON e.ID_FONCTION = fct.ID
    LEFT JOIN PFE_DOMAINE_FORMATION dform ON form.ID_DOMAINE = dform.ID
    LEFT JOIN PFE_CODAGE_FORMATION codf ON form.ID_CODAGE = codf.ID
    LEFT JOIN PFE_NIVEAU_DE_CIBLE niv ON form.ID_NIVEAU = niv.ID
    LEFT JOIN PFE_NATURE_DE_FORMATION nat ON form.ID_NATURE = nat.ID
    LEFT JOIN PFE_SOURCE_DE_BESOIN src ON form.ID_SOURCE = src.ID
    LEFT JOIN PFE_TYPE_FORMATION typ ON form.ID_TYPE = typ.ID
    LEFT JOIN PFE_MODE_FORMATION m ON form.ID_MODE_FORMATION = m.ID
    LEFT JOIN PFE_CODE_FORMATION cf ON form.ID_CODE = cf.ID
    LEFT JOIN PFE_CODE_ORGANISM org ON form.ID_ORGANISM = org.ID
    WHERE plan.EXERCICE = :year AND EXTRA =0
    ORDER BY e.NOM
    ";

    return fetchData($conn, $sql, [":year" => $year]);
}

// Get Oracle connection
$conn = getConnection();
$currentYear = isset($_GET['year']) ? intval($_GET['year']) : date("Y");

// Fetch main and reference data
$inscriptions = getFormationPlanData($conn, $currentYear);

// Construction des résultats
$results = [];
foreach ($inscriptions as $item) {
    $results[] = [
        "ID" => $item['ID'],
        "EXERCICE" => $item['EXERCICE'],
        "DIVISION" => $item['DIVISION'] ?? 'Inconnu',
        "UNITE" => $item['UNITE'] ?? 'Inconnu',
        "DIRECTION" => $item['DIRECTION'] ?? 'Inconnu',
        "DEPARTEMENT" => $item['DEPARTEMENT'] ?? 'Inconnu',
        "MATRICULE" => $item['MATRICULE'] ?? 'Inconnu',
        "NOM" => $item['NOM'] ?? 'Inconnu',
        "PRENOM" => $item['PRENOM'] ?? 'Inconnu',
        "AGE" => $item['AGE'] ?? 'Inconnu',
        "SEXE" => $item['SEXE'] ?? 'Inconnu',
        "DATE_N" => $item['DATE_N'] ?? 'Inconnu',
        "DATE_R" => $item['DATE_R'] ?? 'Inconnu',
        "ANCEINNET" => $item['ANCEINNET'] ?? 'Inconnu',
        "CSP" => $item['CSP'] ?? 'Inconnu',
        "DOMAINE_FONCTION" => $item['DOMAINE_FONCTION'] ?? 'Inconnu',
        "FONCTION" => $item['FONCTION'] ?? 'Inconnu',
        "DOMAINE" => $item['DOMAINE_FORMATION'] ?? 'Inconnu',
        "CODAGE_FORMATION" => $item['CODAGE_FORMATION'] ?? 'Inconnu',
        "INTITULE" => $item['INTITULE'] ?? 'Inconnu',
        "NIVEAU" => $item['NIVEAU'] ?? 'Inconnu',
        "NATURE" => $item['NATURE'] ?? 'Inconnu',
        "SOURCE" => $item['SOURCE'] ?? 'Inconnu',
        "TYPE" => $item['TYPE'] ?? 'Inconnu',
        "MODE" => $item['MODE_FORMATION'] ?? 'Inconnu',
        "CODE" => $item['CODE'] ?? 'Inconnu',
        "ORGANISME" => $item['ORGANISME'] ?? 'Inconnu',
        "LIEU" => $item['LIEU'] ?? 'Inconnu',
        "PAYS" => $item['PAYS'] ?? 'Inconnu',
        "H" => $item['H'] ?? 'Inconnu',
        "J" => $item['J'] ?? 'Inconnu',
        "PED" => $item['PED'] ?? 'Inconnu',
        "TRAN" => $item['TRAN'] ?? 'Inconnu',
        "HEB_RES" => $item['HEB_RES'] ?? 'Inconnu',
        "F_GLOBAL" => $item['F_GLOBAL'] ?? 'Inconnu',
        "PRE" => $item['PRE'] ?? 'Inconnu',
        "AUTRE" => $item['AUTRE'] ?? 'Inconnu',
        "DD" => $item['DD'] ?? 'Inconnu',
        "MODE_FIN" => $item['MODE_FIN'] ?? 'Inconnu',
        "OBSERVATION" => $item['OBSERVATION'] ?? 'Inconnu',
        "DATE_DEBUT" => $item['DATE_DEBUT'] ?? 'Inconnu',
        "DATE_FIN" => $item['DATE_FIN'] ?? 'Inconnu',
        "S" => $item['S'] ?? 'Inconnu',
        "NB_NON_CONFIRMER" => $item['NB_NON_CONFIRMER']

    ];
}

// Update formation plan
function updatePlan($data) {
    $conn = getConnection();
    $sql = "UPDATE PFE_PLAN SET 
                PED = :ped,
                TRAN = :tran,
                HEB_RES = :heb_res,
                PRE = :pre,
                AUTRE = :autre,
                F_GLOBAL = :f_global,
                DD = :dd,
                MODE_FIN = :mode_fin,
                OBSERVATION = :observation
            WHERE ID = :id";
    
    $stmt = oci_parse($conn, $sql);
    
    // Binding des paramètres avec les bonnes valeurs
    oci_bind_by_name($stmt, ":ped", $data['ped']);
    oci_bind_by_name($stmt, ":tran", $data['tran']); 
    oci_bind_by_name($stmt, ":heb_res", $data['heb_res']);
    oci_bind_by_name($stmt, ":pre", $data['pre']);
    oci_bind_by_name($stmt, ":autre", $data['autre']);
    oci_bind_by_name($stmt, ":f_global", $data['f_global']);
    oci_bind_by_name($stmt, ":dd", $data['dd']);
    oci_bind_by_name($stmt, ":mode_fin", $data['mode_fin']);
    oci_bind_by_name($stmt, ":observation", $data['observation']);
    oci_bind_by_name($stmt, ":id", $data['id']);

    error_log("Updating plan ID: " . $data['id'] . " with PED: " . $data['ped'] . ", TRAN: " . $data['tran']);

    if (oci_execute($stmt)) {
        $_SESSION['success'] = "Coût modifié avec succès";
        oci_close($conn);
        return true;
    } else {
        $e = oci_error($stmt);
        $_SESSION['error'] = "Erreur lors de la mise à jour: " . htmlentities($e['message']);
        oci_close($conn);
        return false;
    }
}

// Correction du traitement POST
if (isset($_POST['submit_cout'])) {
    // Vérification que plan_id est présent
    if (!isset($_POST['plan_id']) || empty($_POST['plan_id'])) {
        $_SESSION['error'] = "Erreur : ID du plan manquant.";
        header("Location: plan.php");
        exit();
    }
    
    $data = [
        'id' => $_POST['plan_id'],
        'ped' => floatval($_POST['ped']),
        'tran' => floatval($_POST['tran']),
        'heb_res' => floatval($_POST['heb_res']),
        'pre' => floatval($_POST['pre']),
        'autre' => floatval($_POST['autre']),
        'f_global' => floatval($_POST['f_global']),
        'dd' => $_POST['dd'],
        'mode_fin' => $_POST['mode_fin'],
        'observation' => $_POST['observation']
    ];

    if (updatePlan($data)) {
        header("Location: plan.php?success=1");
    } else {
        header("Location: plan.php?error=1");
    }
    exit();
}
    // Récupérer toutes les années disponibles dans la table PLAN_REALISE
$years = fetchData($conn, "SELECT DISTINCT EXERCICE FROM PFE_PLAN ORDER BY EXERCICE DESC");
$currentYear = date('Y'); // Année courante par défaut
$selectedYear = isset($_GET['year']) ? $_GET['year'] : $currentYear;

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

    <link rel="stylesheet" href="../formation_css/css/bootstrap.css">
    <link rel="stylesheet" href="../formation_css/navbar.css">
    <link rel="stylesheet" href="../formation_css/popup_cout.css"> 
    <link rel="stylesheet" href="../formation_css/nouvelle.css?v=2"> 
    <link rel="stylesheet" href="../formation_css/modall_validtion.css?v=2"> 
    <link rel="icon" type="image/x-icon" href="../images/logotrans.png">
    <title>Plan de formation</title>
    <style>
      
</style>   
</head>
<body>

<!----------------------------------navbar------------------------------------->

 <?php include 'navbar.php'; ?>

    
 
    <div class="header-container">
        <h2 class="titre">Plan de formation </h2>
    </div>
    <div class="card-container">
        <div class="d-flex justify-content-between align-items-center">
    <form action="" method="get" class="d-flex align-items-center">
        <select name="year" id="year" class="form-select " style="height: auto;">
            <?php foreach ($years as $year): ?>
                <option value="<?= $year['EXERCICE'] ?>" <?= ($selectedYear == $year['EXERCICE']) ? 'selected' : '' ?>>
                    <?= $year['EXERCICE'] ?>
                </option>
            <?php endforeach; ?>
        </select>
        <button type="submit" class="btn btn-primary btn-sm">Filtrer</button>
    </form>
            <input type="text" id="filtreGlobal" class="filter-input form-control w-50" placeholder="🔍 Rechercher..." onkeyup="filtrerGlobalement()">
            <button class="DownloadExecl btn btn-success" onclick="exporterEnExcel()"> <i class="fa fa-download"></i> Télécharger</button>
        </div>
    </div>

    <div class="content-wrapper">
        <div class="card shadow mt-3 p-3">
            <div class="table-responsive"> 
                <table class="table table-striped text-center" id="monTableau">
                    <thead class="thead-dark">
                        <tr>
                        <?php if ($role === 'admin'||$role === 'admin formation'): ?>
                            <th>DIVISION</th>
                            <th>UNITE</th>
                            <?php endif;?>
                            <?php if ($role === 'admin'|| $role === 'service formation' ||$role === 'admin formation'): ?>
                            <th>DIRECTION</th>
                            <th>DEPARTEMENT</th>
                            <?php endif;?>
                            <th>MATRICULLE</th>
                            <th>NOM & PRENOM</th>
                            <th>AGE</th>
                            <th>SEXE</th>
                            <th>DATE DE NAISSANCE</th>
                            <th>DATE DE RECRUTEMENT</th>
                            <th>ANCIENNETÉ</th>
                            <th>CSP</th>
                            <th>DOMAINE FONTION</th>
                            <th>FONCTION</th>
                            <th>CODE DOMAINE DE FONCTION</th>
                            <th>DOMAINE DE FORMATION</th>
                            <th>INTITULE DE FONCTION</th>
                            <th>NIVEAU DE FORMATION</th>
                            <th>NATURE DE FORMATION</th>
                            <th>SOURCE DE BESOIN</th>
                            <th>TYPE FORMATION</th>
                            <th>MODE FORMATION</th>
                            <th>CODE FORMATION</th>
                            <th>CODE ORGANISME</th>
                            <th>LIEU DE DEROULEMENT</th>
                            <th>PAYS</th>
                            <th>DURE EN HEURES</th>
                            <th>DURE EN JOURS</th>
                            <th>FRAIS PEDAGOGIQUE</th>
                            <th>FRAIS HÉBERGEMENT / RESTAURANT</th>
                            <th>FRAIS DE TRANSPORT</th>
                            <th>PRÉSALAIRE</th>
                            <th>AUTRES CHARGES</th>
                            <th>COUT GLOBAL</th>
                            <th>DONT DEVISE</th>
                            <th>MODE DE FINANCEMENT</th>
                            <th>OBSERVATION</th>
                            <th>DATE DEBUT</th>
                            <th>DATE FIN</th>
                            <th class="action-column">ETAT</th>
                            <th class="action-column">ACTION</th>

                        </tr>
                    </thead>
                    <tbody>                       
                    <?php foreach ($results as $row): ?>
                <tr>
                
                <?php if ($role === 'admin'||$role === 'admin formation'): ?>
                     <td><?= htmlspecialchars($row["DIVISION"] ?? 'Inconnu') ?></td>
                     <td><?= htmlspecialchars($row["UNITE"] ?? 'Inconnu') ?></td>
                     <?php endif;?>
                     <?php if ($role === 'admin'|| $role === 'service formation' ||$role === 'admin formation'): ?>
                     <td><?= htmlspecialchars($row["DIRECTION"] ?? 'Inconnu') ?></td>
                     <td><?= htmlspecialchars($row["DEPARTEMENT"] ?? 'Inconnu') ?></td>
                     <?php endif;?>
                     <td><?= htmlspecialchars($row["MATRICULE"] ?? 'Inconnu') ?></td>
                     <td><?= htmlspecialchars($row["NOM"]." ".$row["PRENOM"] ?? 'Inconnu') ?></td>
                     <td><?= htmlspecialchars($row["AGE"] ?? 'Inconnu') ?></td>
                     <td><?= htmlspecialchars($row["SEXE"] ?? 'Inconnu') ?></td>
                     <td><?= htmlspecialchars($row["DATE_N"] ?? 'Inconnu') ?></td>
                     <td><?= htmlspecialchars($row["DATE_R"] ?? 'Inconnu') ?></td>
                     <td><?= htmlspecialchars($row["ANCEINNET"] ?? 'Inconnu') ?></td>
                     <td><?= htmlspecialchars($row["CSP"] ?? 'Inconnu') ?></td>
                     <td><?= htmlspecialchars($row["DOMAINE_FONCTION"] ?? 'Inconnu') ?></td>
                     <td><?= htmlspecialchars($row["FONCTION"] ?? 'Inconnu') ?></td>
                     <td><?= htmlspecialchars($row["DOMAINE"] ?? 'Inconnu') ?></td>
                     <td><?= htmlspecialchars($row["CODAGE_FORMATION"] ?? 'Inconnu') ?></td>
                     <td><?= htmlspecialchars($row["INTITULE"] ?? 'Inconnu') ?></td>
                     <td><?= htmlspecialchars($row["NIVEAU"] ?? 'Inconnu') ?></td>
                     <td><?= htmlspecialchars($row["NATURE"] ?? 'Inconnu') ?></td>
                     <td><?= htmlspecialchars($row["SOURCE"] ?? 'Inconnu') ?></td>
                     <td><?= htmlspecialchars($row["TYPE"] ?? 'Inconnu') ?></td>
                     <td><?= htmlspecialchars($row["MODE"] ?? 'Inconnu') ?></td>
                     <td><?= htmlspecialchars($row["CODE"] ?? 'Inconnu') ?></td>
                     <td><?= htmlspecialchars($row["ORGANISME"] ?? 'Inconnu') ?></td>
                     <td><?= htmlspecialchars($row["LIEU"] ?? 'Inconnu') ?></td>
                     <td><?= htmlspecialchars($row["PAYS"] ?? 'Inconnu') ?></td>
                     <td><?= htmlspecialchars($row["H"] ?? 'Inconnu') ?></td>
                     <td><?= htmlspecialchars($row["J"] ?? 'Inconnu') ?></td>
                     <td><?= htmlspecialchars(number_format((float)($row["PED"] ?? 0), 2, ',', ' ')) ?></td>
                     <td><?= htmlspecialchars(number_format((float)($row["TRAN"] ?? 0), 2, ',', ' ')) ?></td>
                     <td><?= htmlspecialchars(number_format((float)($row["HEB_RES"] ?? 0), 2, ',', ' ')) ?></td>
                     <td><?= htmlspecialchars(number_format((float)($row["PRE"] ?? 0), 2, ',', ' ')) ?></td>
                     <td><?= htmlspecialchars(number_format((float)($row["AUTRE"] ?? 0), 2, ',', ' ')) ?></td>
                     <td><?= htmlspecialchars(number_format((float)($row["F_GLOBAL"] ?? 0), 2, ',', ' ')) ?></td>
                     <td><?= htmlspecialchars($row["DD"] ?? 'Inconnu') ?></td>
                     <td><?= htmlspecialchars($row["MODE_FIN"] ?? 'Inconnu') ?></td>
                     <td><?= htmlspecialchars($row["OBSERVATION"] ?? 'Inconnu') ?></td>
                     <td><?= htmlspecialchars($row["DATE_DEBUT"] ?? 'Inconnu') ?></td>
                     <td><?= htmlspecialchars($row["DATE_FIN"] ?? 'Inconnu') ?></td>
                     <td class="action-column">
                        <?php $etatData = getEtatFormation($row['ID']); ?>
                          <span class="badge <?= $etatData['badge'] ?>">
                               <?= htmlspecialchars($etatData['etat']) ?>
                            </span>
                    </td>
                    <td class="action-column">
                        <div class="button-group">
                           <button type="button" class="btn-invalid" 
                                data-id="<?= htmlspecialchars($row['ID']) ?>"
                                data-nom="<?= htmlspecialchars($row['NOM']) ?>"
                                data-prenom="<?= htmlspecialchars($row['PRENOM']) ?>"
                                data-matricule="<?= htmlspecialchars($row['MATRICULE']) ?>"
                                data-formation="<?= htmlspecialchars($row['INTITULE']) ?>"
                                data-date-debut="<?= htmlspecialchars($row['DATE_DEBUT']) ?>"
                                data-duree="<?= htmlspecialchars($row['J']) ?>"
                                data-nb-session="<?= htmlspecialchars($row['S']) ?>"
                                data-nb-nonconfirmer="<?= htmlspecialchars($row['NB_NON_CONFIRMER']) ?>"
                                onclick="handleNonValidation(this)">
                                <i class="fas fa-xmark"></i>
                            </button>

                            <form action="valider_plan.php" method="post" >
                                <input type="hidden" name="inscription_id" value="<?= htmlspecialchars($row['ID'], ENT_QUOTES, 'UTF-8') ?>">
                                <button type="submit" class="btn-valid" aria-label="Confirmer la formation">
                                    <i class="fa-solid fa-check" aria-hidden="true"></i>
                                </button>
                            </form>   
                            <button type="button" class="btn-cost"  
                            data-id="<?= htmlspecialchars($row['ID']) ?>"
                            data-matricule="<?= htmlspecialchars($row['MATRICULE']) ?>"
                            data-nom="<?= htmlspecialchars($row['NOM']) ?>"
                            data-prenom="<?= htmlspecialchars($row['PRENOM']) ?>"
                            data-formation="<?= htmlspecialchars($row['INTITULE']) ?>"
                            onclick="openCoutModal(this)">
                               <i class="fas fa-euro-sign"></i>
                            </button>
                            <form action="supprimerplan.php" method="post" onsubmit="return confirm('Êtes-vous sûr de vouloir supprimer cette inscription validée ?');" style="margin: 0;">
                                <input type="hidden" name="inscription_id" value="<?= htmlspecialchars($row['ID']) ?>">
                                <button type="submit" class="btn-supp">
                                    <i class="fa-solid fa-trash"></i>
                                </button>
                            </form>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>

                    </tbody>
                </table>
            </div>
        </div>
    </div>
   



<div id="coutModal" class="moda">
    <div class="modal-conten cout-popup">
        <span class="close" onclick="closeCoutModal()">&times;</span>
        <h2>COÛT DE LA FORMATION</h2>

        <!-- Informations de l'étudiant -->
        <div class="perso-info">
            <h4><i class="fas fa-user"></i> Informations du Candidat</h4>
            <p><strong>Nom et Prénom :</strong>
                <span class="highligh-name" id="cout_modal_nom"></span>
                <span class="highligh-name" id="cout_modal_prenom"></span>
            </p>
            <p><strong>Matricule :</strong>
                <span class="highligh-matricule" id="cout_modal_matricule">-</span>
            </p>
            <p><strong>Formation :</strong>
                <span id="cout_modal_formation" class="highligh-formation">-</span>
            </p>
        </div>

        <!-- Formulaire corrigé -->
        <form method="POST" action="" id="coutForm">
            <input type="hidden" name="plan_id" id="modal_plan_id" value="">
            
            <div id="cout-content">
                <div class="input-rows">
                    <label>FRAIS PÉDAGOGIQUES :</label>
                    <input type="number" name="ped" id="ped_input" step="0.01" min="0" value="0" required>

                    <label>FRAIS DE TRANSPORT :</label>
                    <input type="number" name="tran" id="tran_input" step="0.01" min="0" value="0" required>
                </div>

                <div class="input-rows">
                    <label>FRAIS HÉBERGEMENT :</label>
                    <input type="number" name="heb_res" id="heb_res_input" step="0.01" min="0" value="0" required>

                    <label>PRÉSALAIRE :</label>
                    <input type="number" name="pre" id="pre_input" step="0.01" min="0" value="0" required>
                </div>

                <div class="input-rows">
                    <label>AUTRES CHARGES :</label>
                    <input type="number" name="autre" id="autre_input" step="0.01" min="0" value="0" required>

                    <label>COÛT GLOBAL :</label>
                    <input type="number" name="f_global" id="f_global_input" step="0.01" min="0" value="0" readonly>
                </div>

                <div class="input-rows">
                    <label>DONT DEVISE :</label>
                    <input type="text" name="dd" id="dd_input" value="">

                    <label>MODE DE FINANCEMENT :</label>
                    <input type="text" name="mode_fin" id="mode_fin_input" value="">
                </div>

                <div class="input-rows">
                    <label>OBSERVATION :</label>
                    <input type="text" name="observation" id="observation_input" value="">
                </div>

                <div style="margin-top: 15px;">
                    <input type="submit" name="submit_cout" value="Enregistrer les coûts">
                </div>
            </div>
        </form>
    </div>
</div>

<div id="nonValidationModal" class="modal">
    <div class="modal-content">
        <span class="close" onclick="closeNonValidationModal()">&times;</span>
        <h2>REPORTER LA FORMATION</h2>
        <!-- Informations du candidat -->
        <div class="perso-info">
            <h4><i class="fas fa-user"></i> Informations du Candidat</h4>
            <p><strong>Nom et Prénom :</strong>
                <span class="highligh-name" id="nonval_modal_nom"></span>
                <span class="highligh-name" id="nonval_modal_prenom"></span>
            </p>
            <p><strong>Matricule :</strong>
                <span class="highligh-matricule" id="nonval_modal_matricule">-</span>
            </p>
            <p><strong>Formation :</strong>
                <span id="nonval_modal_formation" class="highligh-formation">-</span>
            </p> 
            <p><strong>Nombre de period de cette formation :</strong>
                <span id="nonval_modal_nb-session" class="highligh-formation">-</span>
            </p> 
            <p><strong>Nombre de report  :</strong>
                <span id="nonval_modal_nb-nonconfirmer" class="highligh-formation">-</span>
            </p>
        </div>
        <!-- Formulaire pour nouvelles dates -->
        <form method="POST" action="nonvalider_plan.php" id="form_nonvalider">
            <input type="hidden" name="inscription_id" id="input_inscription_id" value="">
            <div class="input-rows">
                <label>NOUVELLE DATE DE DÉBUT :</label>
                <input type="date" name="date_debut" id="date_debut" required>

                <label>NOUVELLE DATE DE FIN :</label>
                <input type="date" name="date_fin" id="date_fin" required >
            </div>
            <div style="margin-top: 15px;">
                <input type="submit" value="Reporter la Formation" class="btn btn-warning">
                <button type="button" onclick="proceedWithDirectNonValidation()" class="btn btn-danger">
                    Annuler sans Report
                </button>
            </div>
        </form>
    </div>
</div>
<script>
let currentPlanData = {};

function handleNonValidation(button) {
    const planId = button.getAttribute('data-id');
    const nom = button.getAttribute('data-nom');
    const prenom = button.getAttribute('data-prenom');
    const matricule = button.getAttribute('data-matricule');
    const formation = button.getAttribute('data-formation');
    const formationId = button.getAttribute('data-formation-id') || '';  // optional
    const dateDebutStr = button.getAttribute('data-date-debut');
    const duree = parseInt(button.getAttribute('data-duree')) || 1;
    const nbSession = button.getAttribute('data-nb-session') || '-';
    const nbNonConfirmer = button.getAttribute('data-nb-nonconfirmer') || '-';

    currentPlanData = {
        planId,
        nom,
        prenom,
        matricule,
        formation,
        formationId,
        dateDebutStr,
        duree,
        nbSession,
        nbNonConfirmer
    };

    if (shouldShowModal(dateDebutStr)) {
        openNonValidationModal();
    } else {
        proceedWithDirectNonValidation();
    }
}

function shouldShowModal(dateStr) {
    if (!dateStr || dateStr.toLowerCase() === 'inconnu') return true;

    const parts = dateStr.split('/');
    if (parts.length !== 3) return true;

    const day = parseInt(parts[0], 10);
    const month = parseInt(parts[1], 10) - 1;
    let year = parseInt(parts[2], 10);
    if (year < 100) year += 2000;

    const dateDebut = new Date(year, month, day);
    const now = new Date();
    const limite = new Date(dateDebut);
    limite.setDate(limite.getDate() - 2);

    return now < limite;
}

function openNonValidationModal() {
    document.getElementById('nonval_modal_nom').innerText = currentPlanData.nom || '-';
    document.getElementById('nonval_modal_prenom').innerText = currentPlanData.prenom || '-';
    document.getElementById('nonval_modal_matricule').innerText = currentPlanData.matricule || '-';
    document.getElementById('nonval_modal_formation').innerText = currentPlanData.formation || '-';
    document.getElementById('nonval_modal_nb-session').innerText = currentPlanData.nbSession;
    document.getElementById('nonval_modal_nb-nonconfirmer').innerText = currentPlanData.nbNonConfirmer;

    document.getElementById('input_inscription_id').value = currentPlanData.planId;

    const today = new Date();
    const tomorrow = new Date(today);
    tomorrow.setDate(today.getDate() + 1);
    const minDateStr = tomorrow.toISOString().split('T')[0];

    const debutInput = document.getElementById('date_debut');
    const finInput = document.getElementById('date_fin');

    debutInput.setAttribute('min', minDateStr);
    debutInput.value = minDateStr;

    const endDate = new Date(tomorrow);
    endDate.setDate(endDate.getDate() + currentPlanData.duree - 1);
    const endDateStr = endDate.toISOString().split('T')[0];

    finInput.setAttribute('min', debutInput.value);
    finInput.value = endDateStr;

    document.getElementById('nonValidationModal').style.display = 'block';
}

function closeNonValidationModal() {
    document.getElementById('nonValidationModal').style.display = 'none';
    currentPlanData = {};
}

function proceedWithDirectNonValidation() {
    closeNonValidationModal();

    const form = document.createElement('form');
    form.method = 'POST';
    form.action = 'nonvalider_plan.php';

    const input = document.createElement('input');
    input.type = 'hidden';
    input.name = 'inscription_id';
    input.value = currentPlanData.planId;
    form.appendChild(input);

    document.body.appendChild(form);
    form.submit();
}

document.addEventListener('DOMContentLoaded', () => {
    const debutInput = document.getElementById('date_debut');
    const finInput = document.getElementById('date_fin');

    if (debutInput && finInput) {
        debutInput.addEventListener('change', () => {
            const startDate = new Date(debutInput.value);
            if (!isNaN(startDate.getTime())) {
                const newEnd = new Date(startDate);
                newEnd.setDate(newEnd.getDate() + currentPlanData.duree - 1);
                finInput.value = newEnd.toISOString().split('T')[0];
                finInput.setAttribute('min', debutInput.value);
            }
        });
    }
});

window.addEventListener('click', event => {
    const modal = document.getElementById('nonValidationModal');
    if (event.target === modal) closeNonValidationModal();
});
</script>
<script>
// Sauvegarder et restaurer la position de scroll
function saveScrollPosition() {
    sessionStorage.setItem('scrollPosition', window.pageYOffset || document.documentElement.scrollTop);
}

function restoreScrollPosition() {
    const savedPosition = sessionStorage.getItem('scrollPosition');
    if (savedPosition) {
        window.scrollTo(0, parseInt(savedPosition));
        sessionStorage.removeItem('scrollPosition');
    }
}

// Restaurer la position au chargement de la page
window.addEventListener('load', function() {
    restoreScrollPosition();
});

// Sauvegarder la position avant les actions qui rechargent la page
document.addEventListener('DOMContentLoaded', function() {
    
    // Pour les formulaires de suppression
    const deleteButtons = document.querySelectorAll('.btn-delete');
    deleteButtons.forEach(button => {
        button.addEventListener('click', function() {
            saveScrollPosition();
        });
    });
    
    // Pour le formulaire d'ajout d'inscription
    const insertForm = document.querySelector('#insert form');
    if (insertForm) {
        insertForm.addEventListener('submit', function() {
            saveScrollPosition();
        });
    }
    
    // Pour le formulaire de validation
    const validationForm = document.querySelector('#validationinsc form');
    if (validationForm) {
        validationForm.addEventListener('submit', function() {
            saveScrollPosition();
        });
    }
    
    // Pour le formulaire de rejet
    const rejectForm = document.querySelector('#rejectModal form');
    if (rejectForm) {
        rejectForm.addEventListener('submit', function() {
            saveScrollPosition();
        });
    }
});

// Modifier les fonctions de fermeture des modals pour ne pas affecter la position
function closeModal() {
    document.getElementById('rejectModal').style.display = 'none';
    // Ne pas faire de redirection ou de rechargement
}

function closevalidationinsc() {
    document.getElementById('validationinsc').style.display = 'none';
    // Ne pas faire de redirection ou de rechargement
}

function closePopup() {
    document.getElementById('historique').style.display = 'none';
    // Ne pas faire de redirection ou de rechargement
}

// Modifier la fermeture des modals avec les liens #
document.addEventListener('click', function(e) {
    if (e.target.classList.contains('close') || e.target.classList.contains('closee')) {
        e.preventDefault(); // Empêcher le comportement par défaut du lien
        const modal = e.target.closest('.modal, .modall, .validationinsc, .rejectmodal, .moda');
        if (modal) {
            modal.style.display = 'none';
        }
    }
});

// Pour les liens d'ancre qui ouvrent les modals
document.addEventListener('click', function(e) {
    if (e.target.getAttribute('href') === '#insert') {
        e.preventDefault();
        document.getElementById('insert').style.display = 'block';
    }
});
</script>

<script>
// Function to calculate total cost
function calculateTotal() {
    const ped = parseFloat(document.getElementsByName('ped')[0].value) || 0;
    const tran = parseFloat(document.getElementsByName('tran')[0].value) || 0;
    const heb_res = parseFloat(document.getElementsByName('heb_res')[0].value) || 0;
    const pre = parseFloat(document.getElementsByName('pre')[0].value) || 0;
    const autre = parseFloat(document.getElementsByName('autre')[0].value) || 0;
    
    const total = ped + tran + heb_res + pre + autre;
    document.getElementsByName('f_global')[0].value = total;
}



function openModal(btn, event) {
    if (event) event.preventDefault(); 

    // Récupérer les données depuis les attributs du bouton avec des valeurs par défaut
    const nom = btn.getAttribute('data-nom') || 'Non défini';
    const prenom = btn.getAttribute('data-prenom') || 'Non défini';
    const matricule = btn.getAttribute('data-matricule') || 'Non défini';
    const formation = btn.getAttribute('data-formation') || 'Non défini';

    // Remplir automatiquement les champs
    const nomField = document.getElementById('nom');
    const prenomField = document.getElementById('prenom');
    const matriculeField = document.getElementById('matricule');
    const formationField = document.getElementById('formation');

    if (nomField) nomField.value = nom;
    if (prenomField) prenomField.value = prenom;
    if (matriculeField) matriculeField.value = matricule;
    if (formationField) formationField.value = formation;

    // Afficher le modal
    document.getElementById('insert').style.display = 'block';
}


document.addEventListener('DOMContentLoaded', function() {
    // Sélectionner tous les boutons d'édition (avec l'icône fas fa-edit)
    const editButtons = document.querySelectorAll('.btn-history[data-id]');
    
    editButtons.forEach(button => {
        button.addEventListener('click', function(event) {
            openModal(this, event);
        });
    });
    
    // Code existant pour le calcul des coûts
    const costInputs = ['ped', 'tran', 'heb_res', 'pre', 'autre'];
    
    costInputs.forEach(inputName => {
        const input = document.getElementsByName(inputName)[0];
        if (input) {
            input.addEventListener('input', calculateTotal);
        }
    });
});


function closeModal() {
    document.getElementById("insert").style.display = "none";

    // Clean the #insert or # from URL
    if (window.location.hash) {
        history.pushState("", document.title, window.location.pathname + window.location.search);
    }
}
function exporterEnExcel() {
    const originalTable = document.getElementById("monTableau");
    const clonedTable = originalTable.cloneNode(true); // clone original table

    // Remove the last column from each row (both th and td)
    clonedTable.querySelectorAll("tr").forEach(row => {
        const cells = Array.from(row.children);
        if (cells.length > 0) {
            cells[cells.length - 1].remove(); // remove last cell (th or td)
        }
    });

    const style = `
        <style>
            table, th, td {
                border: 1px solid black;
                border-collapse: collapse;
                padding: 8px;
                text-align: center;
            }
            th {
                background-color: #f39c12;
                color: black;
            }
            td {
                background-color: white;
                color: black;
            }
        </style>
    `;

    const html = `
        <html>
            <head>
                <meta charset="UTF-8" />
                ${style}
            </head>
            <body>
                ${clonedTable.outerHTML}
            </body>
        </html>
    `;

    // Use type with charset UTF-8 to fix special chars issue
    const blob = new Blob([html], { type: 'application/vnd.ms-excel;charset=utf-8' });
    const url = URL.createObjectURL(blob);

    const link = document.createElement('a');
    link.href = url;
    link.download = 'PLAN.xls';
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
    URL.revokeObjectURL(url);
}
function filtrerGlobalement() {
    var input, filtre, table, tr, i, j, td, txtValue, match;
    input = document.getElementById("filtreGlobal");
    filtre = input.value.toUpperCase();
    table = document.getElementById("monTableau");
    tr = table.getElementsByTagName("tr");

    for (i = 1; i < tr.length; i++) { // commence à 1 pour ignorer le thead
        td = tr[i].getElementsByTagName("td");
        match = false;

        for (j = 0; j < td.length; j++) { // on parcourt toutes les colonnes de la ligne
            if (td[j]) {
                txtValue = td[j].textContent || td[j].innerText;
                if (txtValue.toUpperCase().indexOf(filtre) > -1) {
                    match = true;
                    break;
                }
            }
        }
        tr[i].style.display = match ? "" : "none";
    }
}

const inputs = document.querySelectorAll('input[type="number"]');

inputs.forEach(input => {
    input.addEventListener('blur', function() {
        this.value = this.value.replace(',', '.');
    });
});

document.addEventListener("DOMContentLoaded", function() {
    const tableWrapper = document.querySelector('.table-responsive'); // Wrapper qui contient la table
    const actionCells = document.querySelectorAll('.action-column'); // Cibler toutes les cellules de la colonne "Action"

    tableWrapper.addEventListener('scroll', function() {
        let scrollPosition = tableWrapper.scrollLeft;

        // Si l'utilisateur fait défiler horizontalement, rendre la colonne sticky
        if (scrollPosition > 0) {
            actionCells.forEach(cell => {
                cell.style.position = 'sticky';
                cell.style.right = '0';
                cell.style.backgroundColor = '#white';
                cell.style.zIndex = '2';
            });
        } else {
            // Si l'utilisateur ne fait pas défiler horizontalement, annuler le sticky
            actionCells.forEach(cell => {
                cell.style.position = 'static';
            });
        }
    });
});

// Sauvegarder et restaurer la position de scroll
function saveScrollPosition() {
    sessionStorage.setItem('scrollPosition', window.pageYOffset || document.documentElement.scrollTop);
}

function restoreScrollPosition() {
    const savedPosition = sessionStorage.getItem('scrollPosition');
    if (savedPosition) {
        window.scrollTo(0, parseInt(savedPosition));
        sessionStorage.removeItem('scrollPosition');
    }
}

// Restaurer la position au chargement de la page
window.addEventListener('load', function() {
    restoreScrollPosition();
});

// Sauvegarder la position avant les actions qui rechargent la page
document.addEventListener('DOMContentLoaded', function() {
    
    // Pour les formulaires de suppression
    const deleteButtons = document.querySelectorAll('.btn-delete');
    deleteButtons.forEach(button => {
        button.addEventListener('click', function() {
            saveScrollPosition();
        });
    });
    
    // Pour le formulaire d'ajout d'inscription
    const insertForm = document.querySelector('#insert form');
    if (insertForm) {
        insertForm.addEventListener('submit', function() {
            saveScrollPosition();
        });
    }
    
    // Pour le formulaire de validation
    const validationForm = document.querySelector('#validationinsc form');
    if (validationForm) {
        validationForm.addEventListener('submit', function() {
            saveScrollPosition();
        });
    }
    
    // Pour le formulaire de rejet
    const rejectForm = document.querySelector('#rejectModal form');
    if (rejectForm) {
        rejectForm.addEventListener('submit', function() {
            saveScrollPosition();
        });
    }
});

// Modifier les fonctions de fermeture des modals pour ne pas affecter la position
function closeModal() {
    document.getElementById('rejectModal').style.display = 'none';
    // Ne pas faire de redirection ou de rechargement
}

function closevalidationinsc() {
    document.getElementById('validationinsc').style.display = 'none';
    // Ne pas faire de redirection ou de rechargement
}

function closePopup() {
    document.getElementById('historique').style.display = 'none';
    // Ne pas faire de redirection ou de rechargement
}

// Modifier la fermeture des modals avec les liens #
document.addEventListener('click', function(e) {
    if (e.target.classList.contains('close') || e.target.classList.contains('closee')) {
        e.preventDefault(); // Empêcher le comportement par défaut du lien
        const modal = e.target.closest('.modal, .modall, .validationinsc, .rejectmodal');
        if (modal) {
            modal.style.display = 'none';
        }
    }
});

// Pour les liens d'ancre qui ouvrent les modals
document.addEventListener('click', function(e) {
    if (e.target.getAttribute('href') === '#insert') {
        e.preventDefault();
        document.getElementById('insert').style.display = 'block';
    }
});
</script>
<script>// Version simplifiée de la fonction openCoutModal
function openCoutModal(button) {
    // Récupérer les informations de base
    const planId = button.getAttribute('data-id');
    const matricule = button.getAttribute('data-matricule');
    const nom = button.getAttribute('data-nom');
    const prenom = button.getAttribute('data-prenom');
    const formation = button.getAttribute('data-formation');
    
    // Remplir les informations de la personne
    document.getElementById('cout_modal_nom').innerText = nom || '-';
    document.getElementById('cout_modal_prenom').innerText = prenom || '-';
    document.getElementById('cout_modal_matricule').innerText = matricule || '-';
    document.getElementById('cout_modal_formation').innerText = formation || '-';
    
    // Définir l'ID du plan
    document.getElementById('modal_plan_id').value = planId;
    
    // Charger les données existantes via AJAX
    loadExistingCosts(planId);
    
    // Afficher le modal
    document.getElementById('coutModal').style.display = 'block';
}

// Fonction pour charger les coûts existants
function loadExistingCosts(planId) {
    fetch('get_plan_costs.php?id=' + planId)
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                document.getElementById('ped_input').value = data.ped || '0';
                document.getElementById('tran_input').value = data.tran || '0';
                document.getElementById('heb_res_input').value = data.heb_res || '0';
                document.getElementById('pre_input').value = data.pre || '0';
                document.getElementById('autre_input').value = data.autre || '0';
                document.getElementById('dd_input').value = data.dd || '';
                document.getElementById('mode_fin_input').value = data.mode_fin || '';
                document.getElementById('observation_input').value = data.observation || '';
                
                calculateTotal();
            }
        })
        .catch(error => {
            console.error('Erreur lors du chargement des coûts:', error);
            // Valeurs par défaut en cas d'erreur
            document.getElementById('ped_input').value = '0';
            document.getElementById('tran_input').value = '0';
            document.getElementById('heb_res_input').value = '0';
            document.getElementById('pre_input').value = '0';
            document.getElementById('autre_input').value = '0';
            calculateTotal();
        });
}</script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="../formation_js/iconnavbar.js"> </script>
</body>
</html>