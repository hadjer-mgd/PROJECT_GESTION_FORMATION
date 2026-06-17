<?php
session_start();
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

// Connexion à la base de données
$conn = oci_connect("GESFOR", "gesfor123", "localhost:1521/XEPDB1");
if (!$conn) {
    $e = oci_error();
    $_SESSION['success']['realise'] = "Erreur de connexion à la base de données: " . htmlentities($e['message']);
    exit;
}
if (isset($_SESSION['username'])) {
    $stmt = oci_parse($conn, "BEGIN DBMS_SESSION.SET_IDENTIFIER(:username); END;");
    oci_bind_by_name($stmt, ":username", $_SESSION['username']);
    oci_execute($stmt);
    oci_free_statement($stmt);
}



// Récupérer les données des projets déjà réalisés pour l'affichage
function fetchData($conn, $query, $params = []) {
    $stid = oci_parse($conn, $query);
    foreach ($params as $key => &$val) {
        oci_bind_by_name($stid, $key, $val);
    }
    oci_execute($stid);

    $data = [];
    while ($row = oci_fetch_assoc($stid)) {
        $data[] = $row;
    }
    oci_free_statement($stid);
    return $data;
}

// Récupérer toutes les personnes sans filtrage pour le popup hors plan
function getAllPersons($conn) {
    $query = "SELECT ID, MATRICULE, NOM, PRENOM FROM PFE_INFO_PERSON ORDER BY NOM";
    return fetchData($conn, $query);
}

// Récupérer la liste des personnes filtrée par rôle

function getPersons($conn, $role, $username) {
    if (strtolower($role) === 'admin') {
        $query = "SELECT ID, MATRICULE, NOM, PRENOM FROM PFE_INFO_PERSON";
        return fetchData($conn, $query);
    } else {
        // Récupérer unité et département de l'utilisateur
        $userQuery = "SELECT UNITE, DEPARTEMENT FROM AGENTUSER WHERE USERNAME_AGENT = :username";
        $params = [':username' => $username];
        $userData = fetchData($conn, $userQuery, $params);
        
        if (empty($userData)) {
            return []; // Utilisateur non trouvé
        }
        
        $id_unite = $userData[0]['UNITE'];
        $id_departement = $userData[0]['DEPARTEMENT'];
        
        $query = "SELECT ID, MATRICULE, NOM, PRENOM 
                  FROM PFE_INFO_PERSON 
                  WHERE ID_UNITE = :id_unite";
        
        // Ajouter le filtre de département seulement s'il est défini
        if ($id_departement) {
            $query .= " AND ID_DEP = :id_departement";
            $params = [
                ':id_unite' => $id_unite,
                ':id_departement' => $id_departement
            ];
        } else {
            $params = [':id_unite' => $id_unite];
        }
        
        return fetchData($conn, $query, $params);
    }
}

// Récupérer toutes les années disponibles dans la table PLAN_REALISE
$years = fetchData($conn, "SELECT DISTINCT EXERCICE FROM PFE_PLAN ORDER BY EXERCICE DESC");
$currentYear = date('Y'); // Année courante par défaut
$selectedYear = isset($_GET['year']) ? $_GET['year'] : $currentYear;

$query = "
SELECT 
    plan.ID,
    plan.EXERCICE, 
    div.NOM AS DIVISION,
    uni.NOM AS UNITE, 
    dir.NOM AS DIRECTION, 
    dep.NOM AS DEPARTEMENT,
    e.MATRICULE, 
    e.NOM AS PERSONNEL_NOM, 
    e.PRENOM AS PERSONNEL_PRENOM, 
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
    form.INTITULE AS FORMATION_INTITULE, 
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
    TO_CHAR(plan.DATE_DEBUT, 'YYYY-MM-DD') AS DATE_DEBUT, 
    TO_CHAR(plan.DATE_FIN, 'YYYY-MM-DD') AS DATE_FIN 
FROM PFE_PLAN plan
LEFT JOIN PFE_INFO_PERSON e ON plan.ID_PERSON = e.ID
LEFT JOIN PFE_INFO_FORMATION form ON plan.ID_FORMATION = form.ID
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
WHERE plan.EXERCICE = :year
ORDER BY e.NOM";


$results = fetchData($conn, $query, [':year' => $selectedYear]);

// Récupérer toutes les personnes pour le popup hors plan
$persons = getAllPersons($conn);

$role = $_SESSION['role'] ?? '';
$username = $_SESSION['username'] ?? '';
$persons = getPersons($conn, $role, $username);

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css" rel="stylesheet">

    <link href="https://cdnjs.cloudflare.com/ajax/libs/select2/4.0.13/css/select2.min.css" rel="stylesheet" />

    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/select2/4.0.13/js/select2.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

    <link rel="stylesheet" href="../formation_css/navbar.css">
    <link rel="stylesheet" href="../formation_css/nouvelle.css"> 
    <link rel="stylesheet" href="../formation_css/popuphorsplan.css?v=2"> 
    <link rel="icon" type="image/x-icon" href="../images/logotrans.png">
    <title>Plan réalisé</title>
    <style>
 
</style>

</head>
<body>

<!----------------------------------navbar------------------------------------->
<?php include 'navbar.php'; ?>


  
    <div class="header-container">
        <h2 class="titre">Plan realisé </h2>
    </div>
<div class="card-container">
    <div class="d-flex justify-content-between align-items-center">
       <?php if ($role === 'admin' ||$role === 'admin formation' || $role === 'service formation'): ?>
        <a href="#hors-plan" class="btn btn-primary"> <i class="fas fa-plus"></i> Formation hors plan </a>
        <?php endif; ?>

    <form action="" method="get" class="d-flex align-items-center">
        <select name="year" id="year" class="form-select " style="width: auto;">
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
    

<?php if (isset($message)) echo $message; ?>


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
                            <th>DOMAINE FONCTION</th>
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
                           <th>DATE DÉBUT</th>
                           <th>DATE FIN</th>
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
        <td><?= htmlspecialchars(isset($row["PERSONNEL_NOM"]) ? $row["PERSONNEL_NOM"] : "Inconnu") . " " . htmlspecialchars(isset($row["PERSONNEL_PRENOM"]) ? $row["PERSONNEL_PRENOM"] : "Inconnu") ?></td>
        <td><?= htmlspecialchars($row["AGE"] ?? 'Inconnu') ?></td>
        <td><?= htmlspecialchars($row["SEXE"] ?? 'Inconnu') ?></td>
        <td><?= htmlspecialchars($row["DATE_N"] ?? 'Inconnu') ?></td>
        <td><?= htmlspecialchars($row["DATE_R"] ?? 'Inconnu') ?></td>
        <td><?= htmlspecialchars($row["ANCEINNET"] ?? 'Inconnu') ?></td>
        <td><?= htmlspecialchars($row["CSP"] ?? 'Inconnu') ?></td>
        <td><?= htmlspecialchars($row["DOMAINE_FONCTION"] ?? 'Inconnu') ?></td>
        <td><?= htmlspecialchars($row["FONCTION"] ?? 'Inconnu') ?></td>
        <td><?= htmlspecialchars($row["DOMAINE_FONCTION"] ?? 'Inconnu') ?></td>
        <td><?= htmlspecialchars($row["CODAGE_FORMATION"] ?? 'Inconnu') ?></td>
        <td><?= htmlspecialchars($row["FORMATION_INTITULE"] ?? 'Inconnu') ?></td>
        <td><?= htmlspecialchars($row["NIVEAU"] ?? 'Inconnu') ?></td>
        <td><?= htmlspecialchars($row["NATURE"] ?? 'Inconnu') ?></td>
        <td><?= htmlspecialchars($row["SOURCE"] ?? 'Inconnu') ?></td>
        <td><?= htmlspecialchars($row["TYPE"] ?? 'Inconnu') ?></td>
        <td><?= htmlspecialchars($row["MODE_FORMATION"] ?? 'Inconnu') ?></td>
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
    </tr>
<?php endforeach; ?>
</tbody>
            </table>
        </div>
    </div>
</div>



<!-------------------------------- POPUP HORS PLAN  ------------------------------->

<div id="hors-plan" class="modal">
    <div class="modal-content">
        <a href="#" class="close">&times;</a>
        <h2>FORMATION HORS PLAN</h2>
        
        <div class="row">
            <!-- Formulaire d'inscription hors plan -->
            <div class="col-md-6">
                <p>Veuillez remplir les champs suivants pour ajouter une formation hors plan</p>
                
                <form action="realise_hors_plan.php" method="post">
                  
                    <div class="mb-3">
                        <label for="person">Choisir une personne :</label>
                        <select name="id_person" id="person" class="form-control" required>
                            <option value="">Sélectionnez une personne</option>
                            <?php 
                            $persons = fetchData($conn, "SELECT ID, MATRICULE, NOM, PRENOM FROM PFE_INFO_PERSON");
                            foreach ($persons as $person): 
                            ?>
                                <option value="<?= htmlspecialchars($person['ID']) ?>">
                                    <?= htmlspecialchars($person['NOM']) ?> <?= htmlspecialchars($person['PRENOM']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                      <div class="mb-3">
                        <label for="formation">Choisir une formation :</label>
                        <select name="id_formation" id="formation" class="form-control" required>
                            <option value="">Sélectionnez une formation</option>
                            <?php 
                            $formations = fetchData($conn, "SELECT ID, INTITULE FROM PFE_INFO_FORMATION");
                            foreach ($formations as $formation): 
                            ?>
                                <option value="<?= htmlspecialchars($formation['ID']) ?>">
                                    <?= htmlspecialchars($formation['INTITULE']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>


                    <div class="mb-3">
                        <label for="objectif">Objectif :</label>
                        <input type="text" name="objectif" id="objectif" class="form-control" required>
                    </div>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="date_debut">Date de début :</label>
                            <input type="date" name="date_debut" id="date_debut" class="form-control" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label for="date_fin">Date de fin :</label>
                            <input type="date" name="date_fin" id="date_fin" class="form-control" required>
                        </div>

                    <button type="submit" class="btn btn-primary">Ajouter hors plan</button>

                    </div>
            </div>
            
            <div class="col-md-6">
                <h3>Informations financières</h3>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="frais_pedagogique">Frais pédagogique :</label>
                            <input type="number" min="0" step="0.01" name="ped" id="frais_pedagogique" class="form-control" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label for="frais_hebergement">Frais hébergement/restaurant :</label>
                            <input type="number" min="0" step="0.01" name="heb_res" id="frais_hebergement" class="form-control" required>
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="frais_transport">Frais transport :</label>
                            <input type="number" min="0" step="0.01" name="tran" id="frais_transport" class="form-control" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label for="presalaire">Présalaire :</label>
                            <input type="number" min="0" step="0.01" name="pre" id="presalaire" class="form-control" required>
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="autres_charges">Autres charges :</label>
                            <input type="number" min="0" step="0.01" name="autre" id="autres_charges" class="form-control" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label for="cout_global">Coût global :</label>
                            <input type="number" min="0" step="0.01" name="f_global" id="cout_global" class="form-control" required>
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="devise">Devise :</label>
                            <select name="dd" id="devise" class="form-control" required>
                                <option value="DZD">DZD</option>
                                <option value="EUR">EUR</option>
                                <option value="USD">USD</option>
                                <option value="GBP">GBP</option>
                            </select>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label for="mode_financement">Mode de financement :</label>
                            <input type="text" name="mode_fin" id="mode_financement" class="form-control" required>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label for="observation">Observation:</label>
                        <textarea name="observation" id="observation" class="form-control" rows="3"></textarea>
                    </div>

                </form>
            </div>
        </div>
    </div>
</div>
<script>
    $(document).ready(function() {
    // Initialisation de Select2 avec désactivation des messages d'erreur
    $('#formation').select2({
        placeholder: "Sélectionner ou saisir une formation",
        allowClear: true,    // Permet de vider le champ
        tags: true,  // Permet la saisie libre
        minimumInputLength: 1, // Commence à filtrer dès que l'utilisateur tape 1 caractère
        matcher: function(params, data) {
            if ($.trim(params.term) === '') {
                return data; // Si rien n'est tapé, afficher toute la liste
            }
            if (data.text.toUpperCase().indexOf(params.term.toUpperCase()) > -1) {
                return data;
            }
            return null;
        },
        width: '100%',
        language: {
            noResults: function() {
                return "";  // Remplace le texte "Aucun résultat trouvé" par une chaîne vide
            },
            inputTooShort: function () {
                return "";  // Retire le message "Veuillez entrer 1 ou plus de caractères"
            }
        }
    });

    // Appliquer la même configuration pour le champ "personne"
    $('#person').select2({
        placeholder: "Sélectionner ou saisir une personne",
        allowClear: true,
        tags: true,
        minimumInputLength: 1,
        matcher: function(params, data) {
            if ($.trim(params.term) === '') {
                return data;
            }
            if (data.text.toUpperCase().indexOf(params.term.toUpperCase()) > -1) {
                return data;
            }
            return null;
        },
        width: '100%',
        language: {
            noResults: function() {
                return "";  // Remplace le texte "Aucun résultat trouvé" par une chaîne vide
            },
            inputTooShort: function () {
                return "";  // Retire le message "Veuillez entrer 1 ou plus de caractères"
            }
        }
    });
});

</script>

    

<script>
    // POUR DATE DE HORS PLAN 
// Pré-remplir la date du jour
    const today = new Date().toISOString().split('T')[0];
    document.getElementById('date_debut').value = today;
    document.getElementById('date_fin').value = today;
    
    // Définir la date maximale autorisée comme étant la date d'aujourd'hui
    document.getElementById('date_debut').max = today;
    document.getElementById('date_fin').max = today;

</script>


<script>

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

// Add event listeners to all cost input fields
document.addEventListener('DOMContentLoaded', function() {
    const costInputs = ['ped', 'tran', 'heb_res', 'pre', 'autre'];
    
    costInputs.forEach(inputName => {
        const input = document.getElementsByName(inputName)[0];
        input.addEventListener('input', calculateTotal);
    });
});

function openModal(btn) {
    document.getElementById('nom').value = btn.dataset.nom;
    document.getElementById('prenom').value = btn.dataset.prenom;
    document.getElementById('matricule').value = btn.dataset.matricule;
    document.getElementById('formation').value = btn.dataset.formation;

    document.getElementById('insert').style.display = 'block';
}

document.addEventListener('DOMContentLoaded', function () {
    const submitBtn = document.getElementById('submit-btn');
    const modal = document.getElementById('insert');

    if (submitBtn && submitBtn.value === 'Modifier') {
        submitBtn.addEventListener('click', function () {
            // Close modal when editing (before submitting)
            modal.style.display = 'none';
        });
    }
});
function closeModal() {
    document.getElementById("insert").style.display = "none";

    // Clean the #insert or # from URL
    if (window.location.hash) {
        history.pushState("", document.title, window.location.pathname + window.location.search);
    }
}

function closeModal() {
    // Hide the modal
    document.getElementById("insert").style.display = "none";

    // Fully clean the URL (remove ?edit=... and # if present)
    const cleanUrl = window.location.origin + window.location.pathname;
    window.history.replaceState({}, document.title, cleanUrl);
}
</script>

<script>
function exporterEnExcel() {
    var table = document.getElementById("monTableau").outerHTML;

    var style = `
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

    var html = `
        <html>
            <head>
                ${style}
            </head>
            <body>
                ${table}
            </body>
        </html>
    `;

    var blob = new Blob([html], { type: 'application/vnd.ms-excel' });
    var url = URL.createObjectURL(blob);
    var link = document.createElement('a');
    link.href = url;
    link.download = 'tableau_des_plan_realiseé.xls';
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
}
</script>


<script>
function filtrerGlobalement() {
    var input, filtre, table, tr, i, j, td, txtValue, match;
    input = document.getElementById("filtreGlobal");
    filtre = input.value.toUpperCase();
    table = document.getElementById("monTableau");
    tr = table.getElementsByTagName("tr");

    for (i = 1; i < tr.length; i++) { // commence à 1 pour ignorer le thead
        td = tr[i].getElementsByTagName("td");
        match = false;

        for (j = 0; j < 10; j++) { // les 10 colonnes à filtrer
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
</script>


<script>
// Fonction pour filtrer les options de la datalist
function filterOptions(inputId, listId) {
    const input = document.getElementById(inputId);
    const filter = input.value.toUpperCase();
    const options = document.getElementById(listId).getElementsByTagName('option');
    
    for (let i = 0; i < options.length; i++) {
        const text = options[i].value.toUpperCase();
        if (text.indexOf(filter) > -1) {
            options[i].style.display = "";
        } else {
            options[i].style.display = "none";
        }
    }
}

// Améliorations pour la gestion des dates
document.addEventListener('DOMContentLoaded', function() {
    const dateDebut = document.getElementById('date_debut');
    const dateFin = document.getElementById('date_fin');
    
    // Définir les valeurs par défaut sur la date courante
    const today = new Date().toISOString().split('T')[0];
    dateDebut.value = today;
    dateFin.value = today;
    
    // Mettre à jour la date minimale de fin à chaque changement de la date de début
    dateDebut.addEventListener('change', function() {
        dateFin.min = dateDebut.value;
        
        // Si la date de fin est inférieure à la date de début, ajuster la date de fin
        if (dateFin.value < dateDebut.value) {
            dateFin.value = dateDebut.value;
        }
    });
    
    // Appliquer les restrictions initiales
    dateFin.min = dateDebut.value;
});
</script>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="../formation_js/iconnavbar.js"> </script>
</body>
</html>