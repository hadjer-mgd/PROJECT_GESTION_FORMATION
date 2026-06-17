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


function getInscriptionData($conn, $matricule) {
    $sql = "SELECT ID FROM PFE_INFO_PERSON WHERE MATRICULE = :matricule";
    $stmt = oci_parse($conn, $sql);
    oci_bind_by_name($stmt, ":matricule", $matricule);
    oci_execute($stmt);
    $data = oci_fetch_assoc($stmt);
    oci_free_statement($stmt);
    return $data;
}

function getHistoryData($conn, $id_person) {
    $sql_years = "
        SELECT DISTINCT EXERCICE
        FROM PFE_NOUV_INSC
        WHERE ID_PER = :id_person AND (VAL_DIR = 2 OR VAL_FOR = 2)
        ORDER BY EXERCICE DESC
        FETCH FIRST 3 ROWS ONLY
    ";
    $stmt_years = oci_parse($conn, $sql_years);
    oci_bind_by_name($stmt_years, ":id_person", $id_person);
    oci_execute($stmt_years);

    $exercices = [];
    while ($row = oci_fetch_assoc($stmt_years)) {
        $exercices[] = $row['EXERCICE'];
    }
    oci_free_statement($stmt_years);

    if (empty($exercices)) return [];

    $exercices_clause = implode(',', array_map('intval', $exercices));

    $sql_data = "
        SELECT 
            N.EXERCICE,
            F.INTITULE,
            N.VAL_DIR,
            N.VAL_FOR,
            N.OBS_DIR,
            N.OBS_FOR
        FROM 
            PFE_NOUV_INSC N
        JOIN 
            PFE_INFO_FORMATION F ON N.ID_FORM = F.ID
        WHERE 
            N.ID_PER = :id_person
            AND (N.VAL_DIR = 2 OR N.VAL_FOR = 2)
            AND N.EXERCICE IN ($exercices_clause)
        ORDER BY 
            N.EXERCICE DESC
    ";

    $stmt_data = oci_parse($conn, $sql_data);
    oci_bind_by_name($stmt_data, ":id_person", $id_person);
    oci_execute($stmt_data);

    $rows = [];
    while ($row = oci_fetch_assoc($stmt_data)) {
        // Determine rejecteur and motif
        if ($row['VAL_DIR'] == 2) {
            $row['REJECTEUR'] = "Directeur";
            $row['MOTIF'] = $row['OBS_DIR'];
        } elseif ($row['VAL_FOR'] == 2) {
            $row['REJECTEUR'] = "Service Formation";
            $row['MOTIF'] = $row['OBS_FOR'];
        } else {
            $row['REJECTEUR'] = '';
            $row['MOTIF'] = '';
        }

        $rows[] = $row;
    }

    oci_free_statement($stmt_data);
    return $rows;
}

// Fonction pour récupérer l'historique des formations d'un employé
function getFormationHistory($conn, $matricule) {
    $query = "
        SELECT
            p.EXERCICE,
            f.INTITULE AS INTITULE_FONCTION, 
            TO_CHAR(p.DATE_DEBUT, 'DD/MM/YYYY') AS DATE_DEBUT,
            TO_CHAR(p.DATE_FIN, 'DD/MM/YYYY') AS DATE_FIN
        FROM PFE_PLAN p
        JOIN PFE_INFO_FORMATION f ON p.ID_FORMATION = f.ID
        JOIN PFE_INFO_PERSON per ON per.ID = p.ID_PERSON
        WHERE per.MATRICULE = :matricule
        AND TO_NUMBER(p.EXERCICE) >= :threeYearsAgo
        AND p.REALISE = 1
        ORDER BY TO_NUMBER(p.EXERCICE) DESC, p.DATE_DEBUT DESC";

    // Substituez ici la date pour trois ans
    $threeYearsAgo = date('Y') - 3; 
    
    $stmt = oci_parse($conn, $query);
    oci_bind_by_name($stmt, ':matricule', $matricule);
    oci_bind_by_name($stmt, ':threeYearsAgo', $threeYearsAgo);
    oci_execute($stmt);
    
    $history = [];
    while ($row = oci_fetch_assoc($stmt)) {
        $history[] = $row;
    }
    oci_free_statement($stmt);
    
    return $history;
}
    $conn = getConnection();
    $matricule = $_POST['matricule'];
    $id_person_data = getInscriptionData($conn, $matricule);
    $id_person = $id_person_data['ID'] ?? null;
    $history2 = getHistoryData($conn, $id_person);
    $history1 = getFormationHistory($conn, $matricule);

   


// Fonction pour récupérer l'historique des formations non valides d'un employé
// Style CSS embarqué pour corriger les problèmes spécifiques
echo '<style>
/* Style pour le conteneur du tableau dhistorique dans le popup dinscription */
#historique-inscription-content {
    max-height: 350px;
    overflow-y: auto;
    border-radius: 8px;
    border: 1px solid #eee;
}

/* Style pour la scrollbar dans le popup dinscription */
#historique-inscription-content::-webkit-scrollbar {
    width: 8px;
}

#historique-inscription-content::-webkit-scrollbar-thumb {
    background: #f39c12;
    border-radius: 4px;
}

#historique-inscription-content::-webkit-scrollbar-thumb:hover {
    background: #e67e22;
}
    /* Réduire la hauteur des cellules d\'en-tête */
    .history-table thead th {
        padding: 8px 10px;
        background: linear-gradient(135deg, #f39c12, #e67e22);
        color: white;
        position: sticky;
        top: 0;
        z-index: 10;
        text-align: center;
    }
    
    /* Réduire la taille de la section info personne */
    .person-info {
        padding: 10px 15px;
        margin-bottom: 12px;
    }
    
    .person-info h4 {
        margin: 0;
        font-size: 16px;
    }
    
    .person-info p {
        margin: 5px 0 0 0;
        font-size: 14px;
    }
    
    /* Forcer l\'affichage des en-têtes du tableau */
    .history-table th {
        background-color: #f39c12 !important;
        opacity: 1 !important;
        visibility: visible !important;
    }
    
    /* Réduire la hauteur des cellules de données */
    .history-table td {
        padding: 6px 10px;
        line-height: 1.2;
        height: auto;
        max-height: none;
    }
     
    .history-table th:nth-child(1), .history-table td:nth-child(1) { width: 30%; } /* Exercice */
.history-table th:nth-child(2), .history-table td:nth-child(2) { width: 40%; } /* INTITULÉ  */
.history-table th:nth-child(3), .history-table td:nth-child(3) { width: 35%; } /* Date Début - réduite */
.history-table th:nth-child(4), .history-table td:nth-child(4) { width: 30%; } /* Date Fin - réduite */

/* Forcer lapplication des largeurs */
.history-table {
    table-layout: fixed;
    width: 100%;
}

/* Gérer le contenu trop long */
.history-table td {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

/* Permettre au texte de lintitulé de senrouler si nécessaire */
.history-table td:nth-child(2) {
    white-space: normal;
}
</style>';

// Affichage du tableau historique
if (isset($_POST['matricule'])) {
    $matricule = $_POST['matricule'];
    $history1 = getFormationHistory($conn, $matricule);
    
    // Récupérer les informations sur la personne
    $personQuery = "SELECT NOM, PRENOM FROM PFE_INFO_PERSON WHERE MATRICULE = :matricule";
    $stmt = oci_parse($conn, $personQuery);
    oci_bind_by_name($stmt, ':matricule', $matricule);
    oci_execute($stmt);
    $personInfo = oci_fetch_assoc($stmt);
    
    // Afficher les informations de la personne (version compacte)
    echo '<div class="person-info mb-3">
        <h4>
            <span class="highlight-name" >'.
            htmlspecialchars($personInfo['NOM'] ?? '') . ' ' . 
            htmlspecialchars($personInfo['PRENOM'] ?? '') .
            '</span><br>
             Matricule : <span class="highlight-matricule">'.htmlspecialchars($matricule).'</span>
        </h4>
    </div>';
    
    if (empty($history1)) {
        echo '<div class="alert alert-info" style="width:100%;">
            <i class="fas fa-info-circle"></i> 
            Aucune formation réalisée pour cette personne.
        </div>';
    } else {
        echo '<div class="history-counter">
            <span class="badge bg-success">'.count($history1).' formation(s) realisée(s)</span>
        </div>';
        
        echo '<div class="table-container">
            <table class="history-table">
                <thead>
                    <tr>
                        <th><i class="far fa-calendar-alt"></i> Exercice</th>
                        <th><i class="fas fa-info-circle"></i> INTITULÉ</th>
                        <th><i class="fas fa-calendar-plus"></i> Date Début</th>
                        <th><i class="fas fa-calendar-check"></i> Date Fin</th>
                    </tr>
                </thead>
                <tbody>';
        
        foreach ($history1 as $formation) {
            echo '<tr>';
            echo '<td>' . htmlspecialchars($formation['EXERCICE'] ?? '') . '</td>';
            echo '<td>' . htmlspecialchars($formation['INTITULE_FONCTION'] ?? '') . '</td>';
            echo '<td>' . htmlspecialchars($formation['DATE_DEBUT'] ?? '') . '</td>';
            echo '<td>' . htmlspecialchars($formation['DATE_FIN'] ?? '') . '</td>';
            echo '</tr>';
        }
        
        echo '</tbody></table></div>';
    }


 // Afficher les formations non valides
if (empty($history2)) {
    echo '<div class="alert alert-info" style="width:100%;">
        <i class="fas fa-info-circle"></i> 
        Aucune formation refusée pour cette personne.
    </div>';
}else{
    echo ' <p>Historique des formations refuseé (3 dernières années)</p>'; 

    echo '<div class="history-counter">
            <span class="badge bg-danger">' . count($history2) . ' formation(s) refusée(s)</span>
          </div>';

echo '<div class="table-container">
        <table class="history-table">
            <thead>
                <tr>
                    <th><i class="far fa-calendar-alt"></i>EXERCICE</th>
                    <th><i class="fas fa-info-circle"></i> INTITULÉ</th>
                    <th><i class="fas fa-user-times"></i> REJECTEUR</th>
                    <th><i class="fas fa-times-circle"></i> MOTIF</th>
                </tr>
            </thead>
            <tbody>';

    foreach ($history2 as $row) {
        echo '<tr>';
        echo '<td>' . htmlspecialchars($row['EXERCICE']) . '</td>';
        echo '<td>' . htmlspecialchars($row['INTITULE']) . '</td>';
        echo '<td>' . htmlspecialchars($row['REJECTEUR']) . '</td>';
        echo '<td>' . htmlspecialchars($row['MOTIF']) . '</td>';
        echo '</tr>';
    }

    
    echo '</tbody></table>';
}
}



?>