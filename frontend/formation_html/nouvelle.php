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
    top: 110px;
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
            }, 3000 + index * 200); // slight delay between messages
        });
    });
</script>

<?php

$role = isset($_SESSION['role']) ? strtolower($_SESSION['role']) : '';

// Connexion à la base de données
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

// Exécuter une requête SQL et retourner les résultats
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

//get the status of the validation
function getValidationStatus($val) {
    if ($val === null || $val == 0) return 'En attente';
    if ($val == 1) return 'Accepté';
    if ($val == 2) return 'Refusé';
    return 'Inconnu';
}

function getPrioriteFormation($niveau) {
    switch ($niveau) {
        case 1:
            return "Urgente";            
        case 2:
            return "Normale";           
        case 3:
            return "Faible priorité";  
        default:
            return "Inconnue";           
    }
}

// Obtenir les inscriptions avec JOIN
function getJoinedInscriptions($conn, $role, $username) {
    // Requête de base avec tous les JOIN nécessaires
        $baseQuery = "
        SELECT DISTINCT
        insc.ID AS ID_INSC,
        per.MATRICULE,
        per.NOM,
        per.PRENOM,
        unite.NOM AS UNITE,
        dir.NOM AS DIRECTION,
        dep.NOM AS DEPARTEMENT,
        csp.CODE AS CSP,
        fonc.NOM AS FONCTION,
        form.INTITULE,
        org.CODE AS ORGANISM,
        insc.OBJ AS OBJECTIF,
        insc.VAL_DIR,
        insc.VAL_FOR,
        insc.DATE_DEBUT,
        insc.DATE_FIN,
        insc.FOR_SESSION
        FROM PFE_NOUV_INSC insc
        JOIN PFE_INFO_PERSON per ON insc.ID_PER = per.ID
        JOIN PFE_INFO_FORMATION form ON insc.ID_FORM = form.ID
        LEFT JOIN (
            SELECT ID, NOM FROM PFE_UNITE GROUP BY ID, NOM
        ) unite ON per.ID_UNITE = unite.ID
        LEFT JOIN (
            SELECT ID, NOM FROM PFE_DIRECTION GROUP BY ID, NOM
        ) dir ON per.ID_DIRECTION = dir.ID
        LEFT JOIN (
            SELECT ID, NOM FROM PFE_DEPARTEMENT GROUP BY ID, NOM
        ) dep ON per.ID_DEP = dep.ID
        LEFT JOIN (
            SELECT ID, CODE FROM PFE_CSP GROUP BY ID, CODE
        ) csp ON per.ID_CSP = csp.ID
        LEFT JOIN (
            SELECT ID, NOM FROM PFE_CODAGE_FONCTION GROUP BY ID, NOM
        ) fonc ON per.ID_FONCTION = fonc.ID
        LEFT JOIN (
            SELECT ID, CODE FROM PFE_CODE_ORGANISM GROUP BY ID, CODE
        ) org ON form.ID_ORGANISM = org.ID
        WHERE insc.EXERCICE = TO_NUMBER(TO_CHAR(SYSDATE, 'YYYY'))
    ";

    $params = [];

    // Si le rôle est admin, pas de filtre
    if ($role !== 'admin' && $role !== 'admin formation') {
        // Récupérer les unités et départements de l'utilisateur
        $userQuery = "
            SELECT UNITE, DIRECTION, DEPARTEMENT 
            FROM AGENTUSER 
            WHERE USERNAME_AGENT = :username
        ";
        $stmt = oci_parse($conn, $userQuery);
        oci_bind_by_name($stmt, ':username', $username);
        oci_execute($stmt);
        $userData = oci_fetch_assoc($stmt);
        oci_free_statement($stmt);

        if (!$userData) {
            return [];
        }

        // Appliquer les filtres selon le rôle
        switch ($role) {
            case 'chef departement':
                $baseQuery .= " AND per.ID_UNITE = :id_unite AND per.ID_DEP = :id_departement";
                $params[':id_unite'] = $userData['UNITE'];
                $params[':id_departement'] = $userData['DEPARTEMENT'];
                break;

            case 'directeur':
                $baseQuery .= " AND per.ID_UNITE = :id_unite AND per.ID_DIRECTION = :id_direction";
                $params[':id_unite'] = $userData['UNITE'];
                $params[':id_direction'] = $userData['DIRECTION'];
                break;

            case 'service formation':
                $baseQuery .= " AND per.ID_UNITE = :id_unite";
                $params[':id_unite'] = $userData['UNITE'];
                break;

            default:
                return [];
        }
    }

    // Exécuter la requête avec les paramètres
    return fetchData($conn, $baseQuery, $params);
}


$conn = getConnection();
$role = $_SESSION['role'] ?? '';
$username = $_SESSION['username'] ?? '';
$inscriptions = getJoinedInscriptions($conn , $role , $username);

// Pas besoin d'appeler getInfo ici
$results = [];
foreach ($inscriptions as $inscription) {
    $results[] = [
        "ID" => $inscription['ID_INSC'],
        "MATRICULE" => $inscription['MATRICULE'],
        "NOM" => $inscription['NOM'],
        "PRENOM" => $inscription['PRENOM'],
        "UNITE" => $inscription['UNITE'] ?? 'Inconnu',
        "DIRECTION" => $inscription['DIRECTION'] ?? 'Inconnu',
        "DEPARTEMENT" => $inscription['DEPARTEMENT'] ?? 'Inconnu',
        "CSP" => $inscription['CSP'] ?? 'Inconnu',
        "FONCTION" => $inscription['FONCTION'] ?? 'Inconnu',
        "INTITULE" => $inscription['INTITULE'] ?? 'Inconnu',
        "ORGANISM" => $inscription['ORGANISM'] ?? 'Inconnu',
        "OBJECTIF" => $inscription['OBJECTIF'] ?? 'Inconnu',
        "ETAT_DIR" => getValidationStatus($inscription['VAL_DIR']),
        "ETAT_FOR" => getValidationStatus($inscription['VAL_FOR']),
        "PRIORITE" => getPrioriteFormation($inscription['FOR_SESSION']),        
        "D_DEB" => $inscription['DATE_DEBUT'] ?? 'Inconnu',
        "D_FIN" => $inscription['DATE_FIN'] ?? 'Inconnu',
    ];
}

function isEtatZero($conn, $id_person) {
    $query = "SELECT ID_ETAT FROM PFE_INFO_PERSON WHERE ID = :id_person";
    $stmt = oci_parse($conn, $query);
    oci_bind_by_name($stmt, ':id_person', $id_person);
    oci_execute($stmt);

    $row = oci_fetch_assoc($stmt);
    oci_free_statement($stmt);

    return $row && $row['ID_ETAT'] == 0;
}

// Récupérer la liste des formations
function getFormations($conn) {
    $query = "SELECT ID, INTITULE FROM PFE_INFO_FORMATION WHERE ID_ETAT = 0";
    return fetchData($conn, $query);
}

// Récupérer la liste des personnes // Récupérer la liste des personnes 
function getPersons($conn, $role, $username) {
    if ($role === 'admin' || $role === 'admin Formation') {
        $query = "SELECT ID, MATRICULE, NOM, PRENOM 
                  FROM PFE_INFO_PERSON 
                  WHERE ID_ETAT = 0";
        return fetchData($conn, $query);
    } else {
        // Récupérer unité et département depuis AGENTUSER
        $userQuery = "SELECT UNITE, DEPARTEMENT FROM AGENTUSER WHERE USERNAME_AGENT = :username";
        $stmt = oci_parse($conn, $userQuery);
        oci_bind_by_name($stmt, ':username', $username);
        oci_execute($stmt);
        $userData = oci_fetch_assoc($stmt);
        oci_free_statement($stmt);

        if (!$userData) {
            return []; // Utilisateur non trouvé
        }

        $id_unite = $userData['UNITE'];
        $id_departement = $userData['DEPARTEMENT'];

        $query = "SELECT ID, MATRICULE, NOM, PRENOM 
                  FROM PFE_INFO_PERSON 
                  WHERE ID_UNITE = :id_unite 
                    AND ID_DEP = :id_departement 
                    AND ID_ETAT = 0";

        $stmt = oci_parse($conn, $query);
        oci_bind_by_name($stmt, ':id_unite', $id_unite);
        oci_bind_by_name($stmt, ':id_departement', $id_departement);
        oci_execute($stmt);

        $persons = [];
        while ($row = oci_fetch_assoc($stmt)) {
            // Vérification supplémentaire si nécessaire
            if ($row['ID']) {
                if (isEtatZero($conn, $row['ID'])) {
                    $persons[] = $row;
                }
            }
        }
        oci_free_statement($stmt);
        return $persons;
    }
}

$formations = getFormations($conn);
$role = $_SESSION['role'] ?? '';
$username = $_SESSION['username'] ?? '';
$persons = getPersons($conn, $role, $username);


?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <link rel="stylesheet" href="../formation_css/navbar.css">
    <link rel="stylesheet" href="../formation_css/nouvelle.css"> 
    <link rel="stylesheet" href="../formation_css/popup.css">
    <link rel="stylesheet" href="../formation_css/modall_validtion.css">
    <link rel="icon" type="image/x-icon" href="../images/logotrans.png">

    <title>Liste des Inscription</title>
</head>
<body>

    
<!----------------------------------navbar------------------------------------->
<?php include 'navbar.php'; ?>




    <div class="header-container">
        <h2 class="titre">Nouvelle Inscription </h2>
    </div>
    <div class="card-container">
        <div class="d-flex justify-content-between align-items-center">
            <?php if ($role === 'admin' || $role === 'chef département' ||$role === 'admin formation'): ?>
                 <a href="#insert" class="btn btn-primary"> <i class="fas fa-plus"></i> Ajouter inscription </a>
            <?php endif;?>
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
                             <th>UNITE</th>
                             <?php endif;?>
                             <?php if ($role === 'admin'|| $role === 'service formation' ||$role === 'admin formation'): ?>
                             <th>DIRECTION</th>
                             <?php endif;?>
                             <?php if ($role === 'admin'|| $role === 'directeur'|| $role === 'service formation' ||$role === 'admin formation'): ?>
                             <th>DEPARTEMENT</th>
                             <?php endif;?>
                             <th>MATRICULE</th>
                             <th>NOM & PRÉNOM</th>
                             <th>CSP</th>
                             <th>FONCTION</th>
                             <th>INTITULE</th>
                             <th>ORGANISME</th>
                             <th>OBJECTIF</th>
                             <th>PRIORITE</th>
                             <?php if ($role === 'admin' || $role === 'chef departement' ||$role === 'admin formation'|| $role === 'service formation'): ?>
                             <th>DIRECTEUR DECISICION</th>
                             <th>SERVICE <br>
                              FORMATION DECISION</th>
                              <th>DATE DEBUT</th>
                              <th>DATE FIN</th>
                             <?php endif;?>
                             <?php if ($role === 'admin' || $role === 'directeur'|| $role === 'service formation' ||$role === 'admin formation'): ?>
                             <th>VALIDATION</th>
                             <?php endif;?>
                             <th>ACTION</th>  
                         </tr>
                        </thead>
                        <tbody>
                    <?php foreach ($results as $row): ?>
                         <tr>
                         <?php if ($role === 'admin'||$role === 'admin formation'): ?>
                            <td><?= htmlspecialchars($row["UNITE"] ?? 'Inconnu') ?></td>
                            <?php endif;?>
                            <?php if ($role === 'admin' ||  $role === 'service formation' ||$role === 'admin formation'): ?>
                            <td><?= htmlspecialchars($row["DIRECTION"] ?? 'Inconnu') ?></td>
                            <?php endif;?>
                            <?php if ($role === 'admin' || $role === 'directeur'|| $role === 'service formation' ||$role === 'admin formation'): ?>
                            <td><?= htmlspecialchars($row["DEPARTEMENT"] ?? 'Inconnu') ?></td>
                            <?php endif;?>
                            <td><?= htmlspecialchars($row["MATRICULE"] ?? 'Inconnu') ?></td>
                            <td><?= htmlspecialchars($row["NOM"]." ".$row["PRENOM"] ?? 'Inconnu') ?></td>
                            <td><?= htmlspecialchars($row["CSP"] ?? 'Inconnu') ?></td>
                            <td><?= htmlspecialchars($row["FONCTION"] ?? 'Inconnu') ?></td>
                            <td><?= htmlspecialchars($row["INTITULE"] ?? 'Inconnu') ?></td>
                            <td><?= htmlspecialchars($row["ORGANISM"] ?? 'Inconnu') ?></td>
                            <td><?= htmlspecialchars($row["OBJECTIF"] ?? 'Inconnu') ?></td>
                            <td><?= htmlspecialchars($row["PRIORITE"] ?? 'Inconnu') ?></td>
                            <?php if ($role === 'admin' || $role === 'chef departement' ||$role === 'admin formation' ||$role === 'service formation'): ?>
                            <td><span class="badge <?php echo match($row['ETAT_DIR']) {
                                'Accepté' => 'bg-success',
                                'Refusé' => 'bg-danger',
                                'En attente' => 'bg-warning',
                                default => 'bg-secondary'
                             };
                             ?>">
                             
                             <?= htmlspecialchars($row['ETAT_DIR']) ?>
                             </span>
                            </td>
                            <td>
                                <span class="badge <?php echo match($row['ETAT_FOR']) {
                                    'Accepté' => 'bg-success',
                                    'Refusé' => 'bg-danger',
                                    'En attente' => 'bg-warning',
                                    default => 'bg-secondary'
                                  };
                                ?>">
                                <?= htmlspecialchars($row['ETAT_FOR']) ?>
                                </span>
                            </td>
                            <td><?= htmlspecialchars($row["D_DEB"] ?? 'Inconnu') ?></td>
                            <td><?= htmlspecialchars($row["D_FIN"] ?? 'Inconnu') ?></td>
                            <?php endif;?>
                            <?php if ($role === 'admin' || $role === 'directeur'|| $role === 'service formation' ||$role === 'admin formation'): ?>
                            <td>
                                <!-- Le bouton avec des data-attributes -->
                                <button type="button" class="btn-invalid" 
                                    data-id="<?= htmlspecialchars($row['ID']) ?>"
                                    data-nom="<?= htmlspecialchars($row['NOM']) ?>"
                                    data-prenom="<?= htmlspecialchars($row['PRENOM']) ?>"
                                    data-matricule="<?= htmlspecialchars($row['MATRICULE']) ?>"
                                    data-formation="<?= htmlspecialchars($row['INTITULE']) ?>"
                                    onclick="openModal(this)">
                                    <i class="fas fa-xmark"></i>
                                </button>
                                <button type="button" class="btn-valid" 
                                    data-id="<?= htmlspecialchars($row['ID']) ?>"
                                    data-nom="<?= htmlspecialchars($row['NOM']) ?>"
                                    data-prenom="<?= htmlspecialchars($row['PRENOM']) ?>"
                                    data-matricule="<?= htmlspecialchars($row['MATRICULE']) ?>"
                                    data-formation="<?= htmlspecialchars($row['INTITULE']) ?>"
                                    data-role="<?= $_SESSION['role']  ?>" 
                                    onclick="openvalidationinsc(this)">
                                    <i class="fas fa-check"></i>
                                </button>
                            </td>
                            <?php endif;?>
                            <td>
                            <button type="button"  class="btn-history show-history-btn" 
                                data-matricule="<?= htmlspecialchars($row['MATRICULE']) ?>">
                                <i class="fas fa-history"></i>
                            </button>
                            <?php if ($role === 'admin' || $role === 'chef departement' ||$role === 'admin formation'): ?>
                                <form action="supprimerINSC.php" method="post" onsubmit="return confirm('Êtes-vous sûr de vouloir supprimer cette inscription ?');">
                                    <input type="hidden" name="inscription_id" value="<?= htmlspecialchars($row['ID']) ?>">
                                    <button class="btn-delete" >
                                        <i class="fa-solid fa-trash"></i>               
                                    </button>
                                </form>
                            <?php endif;?>
                            </td>
                        </tr>
                     <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
         </div>


         <!--------------------POUP AJOUTER INSCIRPTION -------------------------->
<div id="insert" class="modal">
    <div class="modal-content" style="width: 80%; max-width: 2000px;">
        <a href="#" class="close">&times;</a>
        <h2 style="font-size: 35px; font-weight: bold; margin-left:-500px; margin-top:-20px; margin-bottom:0px;">AJOUTER UNE INSCRIPTION</h2>
        
        <div class="row">
            <!-- Colonne de gauche: formulaire d'inscription -->
            <div class="col-md-6" style="border-right: 1px solid #ddd; padding-right: 20px;">
                <p>Veuillez remplir les champs suivants pour ajouter une inscription</p>
                
                <form action="ajout_inscription.php" method="post">
                    <!-- Person Selection Input -->
                    <div style="display:flex; align-items:center; gap:10px;">
                        <div style="flex-grow:1;">
                            <label for="person">Choisir une personne :</label>
                            <input list="personList" name="person_display" id="person" oninput="filterPersonList()" autocomplete="off" required>
                            <input type="hidden" name="person_id" id="person_id"> <!-- hidden input to hold the ID -->
                            <datalist id="personList">
                                <?php foreach ($persons as $person): ?>
                                    <option 
                                       data-id="<?= htmlspecialchars($person['ID']) ?>" 
                                       data-nom="<?= htmlspecialchars($person['NOM']) ?>" 
                                       data-prenom="<?= htmlspecialchars($person['PRENOM']) ?>"
                                       value="<?= htmlspecialchars($person['NOM'] . ' ' . $person['PRENOM']) ?>"> <!-- Show nom and prenom -->
                                <?php endforeach; ?>
                            </datalist>
                        </div>
                        <button type="button" id="voir-historique" class="btn" style="background-color: orange; height:40px; margin-top:32px;" disabled>
                            <i class="fas fa-history"></i> historique
                        </button>
                    </div>

                    <!-- Formation Selection Input -->
                    <label for="formation">Choisir une formation :</label>
                    <input list="formationList" name="formation_display" id="formation" oninput="filterFormationList()" autocomplete="off" required>
                    <input type="hidden" name="formation_id" id="formation_id"> <!-- hidden input to hold the ID -->
                    <datalist id="formationList">
                        <?php foreach ($formations as $formation): ?>
                            <option 
                                data-id="<?= htmlspecialchars($formation['ID']) ?>" 
                                data-nom="<?= htmlspecialchars($formation['INTITULE']) ?>" 
                                value="<?= htmlspecialchars($formation['INTITULE']) ?>"> <!-- Show intitule -->
                        <?php endforeach; ?>
                    </datalist>
                    
                    
                    <label for="objectif">Objectif :</label>
                    <input type="text" name="objectif" id="objectif" required>

                    <label for="objectif">Priorite :</label>
                    <select name="priorite" id="priorite" required>
                        <option value="1">Urgente</option>
                        <option value="2">Normale</option>
                        <option value="3">Faible priorité</option>
                    </select>


                    <button type="submit">S'inscrire</button>
                </form>

            </div>

            <!-- Colonne de droite: historique des formations -->
            <div class="col-md-6" id="histoire-section" style="padding-left: 20px;">
                <div id="info-text-container">
                    <div class="info-box">
                        <h3><i class="fas fa-history"></i> HISTORIQUE DES FORMATIONS</h3>
                        <div class="info-content">
                            <div class="step-container">
                                <div class="step-number">1</div>
                                <div class="step-text">Sélectionnez une personne dans le champ à gauche</div>
                            </div>
                            <div class="step-container">
                                <div class="step-number">2</div>
                                <div class="step-text">Cliquez sur le bouton <span class="highlight-btn"><i class="fas fa-history"></i> historique</span></div>
                            </div>
                            <div class="info-note">
                                <i class="fas fa-info-circle"></i> L'historique affiche les formations suivies au cours des <strong>3 dernières années</strong>.
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Historical Data Content (Initially Hidden) -->
                <div id="historique-inscription-content" class="table-responsive" style="display: none;">
                    <!-- Historical data will be inserted here via JavaScript -->
                </div>
            </div>
        </div>
    </div>
</div>

<!-- POPUP VALIDATION INSCRIPTION -->
<div id="validationinsc" class="validationinsc">
    <div class="validationinsc-content">
        <span class="close" onclick="closevalidationinsc()">&times;</span> 
        <h3><i class="fas fa-check-circle"></i> Validation d'Inscription</h3>
        
        <!-- Section Info Personne  -->
        <div class="person-info-modal">
            <h4><i class="fas fa-user"></i> Informations du Candidat</h4>
            <div class="info-row">
                <span class="info-label">Nom et Prénom :</span>
                <span class="info-value highlight-name" id="modal_valid_nom"></span>
                <span class="info-value highlight-name" id="modal_valid_prenom"></span>

            </div>
      
            <div class="info-row">
                <span class="info-label">Matricule :</span>
                <span class="info-value highlight-matricule" id="modal_valid_matricule">-</span>
            </div>
            <div class="info-row">
                <span class="info-label">Formation :</span>
                <span class="info-value highlight-formation" id="modal_valid_formation">-</span>
            </div>
        </div>

        <!-- Section Formulaire -->
        <div class="form-section">
            <h5><i class="fas fa-calendar-alt"></i> Planification de la Formation</h5>
            <form action="valider.php" method="POST">
                <input type="hidden" name="inscription_id" id="validation_inscription_id">
                
                <div style="margin-bottom:0px;">
                    <label for="date_debut"><i class="fas fa-play"></i> Date de début :</label>
                    <input type="date" name="date_debut" id="date_debut" min="<?= date('Y-m-d') ?>" required><br>
                      <label for="date_fin"><i class="fas fa-stop"></i> Date de fin :</label>
                    <input type="date" id="date_fin" name="date_fin" required/>
                </div>
                
                
                <div class="button-section">
                    <button type="submit">
                        <i class="fas fa-check"></i> Valider l'Inscription
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>



<!-- POPUP REJETER INSCRIPTION -->
<div id="rejectModal" class="rejectmodal">
    <div class="rejectmodal-content">
        <span class="close" onclick="closeModal()">&times;</span>
        <h3><i class="fas fa-times-circle"></i> Rejet d'Inscription</h3>
        
        <!-- Section Info Personne -->
        <div class="person-info-modal">
            <h4><i class="fas fa-user"></i> Informations du Candidat</h4>
            <div class="info-row">
                <span class="info-label">Nom et Prénom :</span>
                <span class="info-value highlight-name" id="modal_reject_nom"></span>
                <span class="info-value highlight-name" id="modal_reject_prenom"></span>

            </div>
           
            <div class="info-row">
                <span class="info-label">Matricule :</span>
                <span class="info-value highlight-matricule" id="modal_reject_matricule">-</span>
            </div>
            <div class="info-row">
                <span class="info-label">Formation :</span>
                <span class="info-value highlight-formation" id="modal_reject_formation">-</span>
            </div>
        </div>

        <!-- Section Formulaire -->
        <div class="form-section">
            <h5><i class="fas fa-comment-alt"></i> Motif du Rejet</h5>
            <form action="nonvalider.php" method="POST">
                <input type="hidden" name="inscription_id" id="reject_inscription_id">
                
                <label for="reason"><i class="fas fa-edit"></i> Motif du rejet :</label>
                <textarea name="reason" id="reason" placeholder="Veuillez préciser les raisons du rejet..." required></textarea>
                
                <div class="button-section">
                    <button type="submit">
                        <i class="fas fa-times"></i> Rejeter l'inscription
                    </button>
                </div>
            </form>
        </div>
    </div>
</div

<!---------------- Popup historique des formations ---------------->

<div id="historique" class="modall">
    <div class="modal-contentt">
        <a href="#" class="closee" onclick="closePopup(); return false;">&times;</a>
        <h2 style="font-size: 35px; font-weight: bold;">HISTORIQUE DES FORMATIONS</h2>
        <div>
            <p>Historique des formations realiseé (3 dernières années)</p>
            <div id="historique-content" class="table-responsivee">
                <!-- Le tableau sera injecté ici dynamiquement -->
            </div>
        </div>        
      
    </div>
</div>







<script>
window.onload = function () {
    const persons = <?php echo json_encode($persons); ?>;
    const formations = <?php echo json_encode($formations); ?>;

    const personInput = document.getElementById('person');
    const personIdInput = document.getElementById('person_id');
    const personList = document.getElementById('personList');

    const formationInput = document.getElementById('formation');
    const formationIdInput = document.getElementById('formation_id');
    const formationList = document.getElementById('formationList');

    let currentMatricule = null;

    // === PERSON FILTERING ===
    function filterPersonList() {
        const searchTerm = personInput.value.toLowerCase();
        personList.innerHTML = '';
        persons.filter(p => (p.NOM + ' ' + p.PRENOM).toLowerCase().includes(searchTerm))
            .forEach(p => {
                const opt = document.createElement('option');
                opt.value = p.NOM + ' ' + p.PRENOM;
                opt.dataset.id = p.ID;
                opt.dataset.nom = p.NOM;
                opt.dataset.prenom = p.PRENOM;
                if (p.MATRICULE) opt.dataset.matricule = p.MATRICULE;
                personList.appendChild(opt);
            });
    }

    // === FORMATION FILTERING ===
    function filterFormationList() {
        const searchTerm = formationInput.value.toLowerCase();
        formationList.innerHTML = '';
        formations.filter(f => f.INTITULE.toLowerCase().includes(searchTerm))
            .forEach(f => {
                const opt = document.createElement('option');
                opt.value = f.INTITULE;
                opt.dataset.id = f.ID;
                formationList.appendChild(opt);
            });
    }

    // === SYNC PERSON ID ON INPUT ===
    function syncPersonId() {
        const selected = personList.querySelector(`option[value="${personInput.value}"]`);
        personIdInput.value = selected ? selected.dataset.id : '';
        updatePersonMatricule();
    }

    // === SYNC FORMATION ID ON INPUT ===
    function syncFormationId() {
        const selected = formationList.querySelector(`option[value="${formationInput.value}"]`);
        formationIdInput.value = selected ? selected.dataset.id : '';
    }

    // === GLOBAL FILTERING FOR TABLE ===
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


    // === EXCEL EXPORT ===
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
    link.download = 'tableau_des_inscription.xls';
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
    URL.revokeObjectURL(url);
}
// === UPDATE MATRICULE BUTTON STATUS ===
    function updatePersonMatricule() {
        const options = personList.querySelectorAll('option');
        const inputValue = personInput.value;
        let found = false;

        options.forEach(opt => {
            if (opt.value === inputValue && opt.dataset.matricule) {
                currentMatricule = opt.dataset.matricule;
                found = true;
            }
        });

        document.getElementById('voir-historique').disabled = !found;
        document.getElementById('info-text-container').style.display = found ? 'none' : 'block';
        document.getElementById('historique-inscription-content').style.display = found ? 'block' : 'none';
    }

    // === HISTORIQUE FETCH ===
    function fetchHistorique(matricule, containerId = 'historique-content') {
        document.getElementById(containerId).innerHTML = 'Chargement...';
        fetch('get_historique.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: 'matricule=' + encodeURIComponent(matricule)
        })
        .then(res => res.text())
        .then(data => {
            document.getElementById(containerId).innerHTML = data;
            if (containerId === 'historique-content') openPopup();
        })
        .catch(err => {
            document.getElementById(containerId).innerHTML = 'Erreur lors du chargement.';
            console.error(err);
        });
    }

    // === POPUP CONTROLS ===
    function openPopup() {
        document.getElementById('historique').style.display = 'flex';
    }

    function closePopup() {
        document.getElementById('historique').style.display = 'none';
    }

    // === EVENT BINDINGS ===
    personInput.addEventListener('input', () => {
        filterPersonList();
        syncPersonId();
    });

    formationInput.addEventListener('input', () => {
        filterFormationList();
        syncFormationId();
    });

    document.getElementById('voir-historique').addEventListener('click', () => {
        if (currentMatricule) {
            document.getElementById('histoire-section').style.display = 'block';
            fetchHistorique(currentMatricule, 'historique-inscription-content');
        }
    });

    document.querySelectorAll('.show-history-btn').forEach(btn => {
        btn.addEventListener('click', function () {
            const matricule = this.dataset.matricule;
            fetchHistorique(matricule, 'historique-content');
        });
    });

    // Public global functions
    window.filtrerGlobalement = filtrerGlobalement;
    window.exporterEnExcel = exporterEnExcel;
    window.openPopup = openPopup;
    window.closePopup = closePopup;
};

function openModal(button) {
    const id = button.getAttribute('data-id');
    const nom = button.getAttribute('data-nom');
    const prenom = button.getAttribute('data-prenom');
    const matricule = button.getAttribute('data-matricule');
    const formation = button.getAttribute('data-formation');

    document.getElementById('reject_inscription_id').value = id;
    document.getElementById('modal_reject_nom').innerText = nom;
    document.getElementById('modal_reject_prenom').innerText = prenom;
    document.getElementById('modal_reject_matricule').innerText = matricule;
    document.getElementById('modal_reject_formation').innerText = formation;

    document.getElementById('rejectModal').style.display = 'block';
}

function closeModal() {
    document.getElementById('rejectModal').style.display = 'none';
}

function openvalidationinsc(button) {
    const role = button.getAttribute('data-role');
    const id = button.getAttribute('data-id');

    if (role === 'directeur') {
        // Create a form and submit it directly without modal
        const form = document.createElement('form');
        form.method = 'POST';
        form.action = 'valider.php';

        const input = document.createElement('input');
        input.type = 'hidden';
        input.name = 'inscription_id';
        input.value = id;

        form.appendChild(input);
        document.body.appendChild(form);
        form.submit();
        return; // Stop here, do not open modal
    }

    // Continue showing modal for other roles
    const nom = button.getAttribute('data-nom');
    const prenom = button.getAttribute('data-prenom');
    const matricule = button.getAttribute('data-matricule');
    const formation = button.getAttribute('data-formation');

    document.getElementById('validation_inscription_id').value = id;
    document.getElementById('modal_valid_nom').innerText = nom;
    document.getElementById('modal_valid_prenom').innerText = prenom;
    document.getElementById('modal_valid_matricule').innerText = matricule;
    document.getElementById('modal_valid_formation').innerText = formation;

    const modal = document.getElementById('validationinsc');
    modal.style.display = 'block';

    const today = new Date();
    const nextYear = today.getFullYear() + 1;
    const minDebut = new Date(nextYear, 0, 1);
    const formattedMinDebut = minDebut.toISOString().split('T')[0];

    const debutInput = document.getElementById('date_debut');
    const finInput = document.getElementById('date_fin');

    debutInput.min = formattedMinDebut;
    debutInput.value = '';
    finInput.value = '';
    finInput.min = '';

    debutInput.addEventListener('change', function () {
        if (this.value) {
            const debutDate = new Date(this.value);
            debutDate.setDate(debutDate.getDate() + 1);
            const minFin = debutDate.toISOString().split('T')[0];
            finInput.min = minFin;

            if (finInput.value && finInput.value < minFin) {
                finInput.value = '';
            }
        }
    });
}

function closevalidationinsc() {
    document.getElementById('validationinsc').style.display = 'none';
}

// Fermeture modals au clic extérieur
window.addEventListener('click', function(e) {
    const rejectModal = document.getElementById('rejectModal');
    const validationinsc = document.getElementById('validationinsc');

    if (e.target === rejectModal) {
        closeModal();
    }
    if (e.target === validationinsc) {
        closevalidationinsc();
    }
});

// Initialisation des boutons validation
document.addEventListener('DOMContentLoaded', function () {
    const buttons = document.querySelectorAll('.btn-valid');

    buttons.forEach(button => {
        button.addEventListener('click', function () {
            openvalidationinsc(this);
        });
    });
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



<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="../formation_js/iconnavbar.js"> </script>
</body>
</html>