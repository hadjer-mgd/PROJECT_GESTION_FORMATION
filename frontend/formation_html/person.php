<?php
session_start();
if (!isset($_SESSION['username'])) {
    header("Location: login.php");
    exit();
}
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
    if (isset($_SESSION['username'])) {
        $stmt = oci_parse($conn, "BEGIN DBMS_SESSION.SET_IDENTIFIER(:username); END;");
        oci_bind_by_name($stmt, ":username", $_SESSION['username']);
        oci_execute($stmt);
        oci_free_statement($stmt);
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
function getAllEmployeesWithJoins($conn, $role, $username) {
    $baseQuery = "
        SELECT DISTINCT 
            p.ID,
            p.NOM,
            p.PRENOM,
            p.MATRICULE,
            p.SEXE,
            p.AGE,
            TO_CHAR(p.DATE_N, 'YYYY-MM-DD') AS DATE_N,
            TO_CHAR(p.DATE_R, 'YYYY-MM-DD') AS DATE_R,
            p.ANCEINNET,
            csp.CODE AS CSP,
            div.NOM AS DIVISION,
            dir.NOM AS DIRECTION,
            u.NOM AS UNITE,
            dep.NOM AS DEPARTEMENT,
            d.CODE AS DOMAINE,
            f.NOM AS FONCTION,
            e.NOM AS ETAT
        FROM PFE_INFO_PERSON p
        LEFT JOIN PFE_CSP csp ON p.ID_CSP = csp.ID
        LEFT JOIN PFE_DIVISION div ON p.ID_DIVISION = div.ID
        LEFT JOIN PFE_DIRECTION dir ON p.ID_DIRECTION = dir.ID
        LEFT JOIN PFE_UNITE u ON p.ID_UNITE = u.ID
        LEFT JOIN PFE_DEPARTEMENT dep ON p.ID_DEP = dep.ID
        LEFT JOIN PFE_DOMAINE_FONCTION d ON p.ID_DOMAINE = d.ID
        LEFT JOIN PFE_CODAGE_FONCTION f ON p.ID_FONCTION = f.ID
        LEFT JOIN PFE_ETAT e ON p.ID_ETAT = e.ID
    ";

    $params = [];

    if ($role !== 'admin' && $role !== 'admin formation') {
        // Récupération des données de l'utilisateur
        $userQuery = "
            SELECT UNITE 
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

        switch ($role) {
            case 'service formation':
                $baseQuery .= " WHERE p.ID_UNITE = :id_unite";
                $params[':id_unite'] = $userData['UNITE'];
                break;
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
    
            default:
                return [];
        }
    }

    $baseQuery .= " ORDER BY p.NOM";

    return fetchData($conn, $baseQuery, $params);
}

// Add this new function after your other functions
function matriculeExists($conn, $matricule, $employee_id = null) {
    $query = "SELECT COUNT(*) AS count FROM PFE_INFO_PERSON WHERE MATRICULE = :matricule";
    $params = [':matricule' => $matricule];
    
    // If we're updating an employee, exclude the current employee from the check
    if ($employee_id) {
        $query .= " AND ID != :employee_id";
        $params[':employee_id'] = $employee_id;
    }
    
    $stmt = oci_parse($conn, $query);
    foreach ($params as $key => &$val) {
        oci_bind_by_name($stmt, $key, $val);
    }
    oci_execute($stmt);
    $result = oci_fetch_assoc($stmt);
    oci_free_statement($stmt);
    
    return $result['COUNT'] > 0;
}

// Insérer un nouvel employé
function NewEmployee($data) {
    $conn = getConnection();
    
    // Vérifier si le matricule existe déjà
    if (MatriculeExists($conn, $data['matricule'])) {
        return false;
    }

    $query = "INSERT INTO PFE_INFO_PERSON 
    (ID, NOM, PRENOM, MATRICULE, SEXE,  AGE, DATE_N, DATE_R, ANCEINNET, ID_CSP, ID_DIVISION, ID_DIRECTION, ID_UNITE, ID_FONCTION  , ID_DEP , ID_DOMAINE , ID_ETAT)
    VALUES 
    (SEQ_INFO_PERSON.NEXTVAL, :nom, :prenom,  :matricule, :sexe, :age, TO_DATE(:date_naissance, 'YYYY-MM-DD'), TO_DATE(:date_recrutement, 'YYYY-MM-DD'), :anceinnet, :id_csp, :id_division, :id_direction, :id_unite, :id_fonction, :id_dep ,:id_domaine ,:id_etat)";


    $stmt = oci_parse($conn, $query);
    oci_bind_by_name($stmt, ":nom", $data['nom']);
    oci_bind_by_name($stmt, ":prenom", $data['prenom']);
    oci_bind_by_name($stmt, ":matricule", $data['matricule']);
    oci_bind_by_name($stmt, ":sexe", $data['sexe']);
    oci_bind_by_name($stmt, ":age", $data['age']);
    oci_bind_by_name($stmt, ":date_naissance", $data['date_naissance']);
    oci_bind_by_name($stmt, ":date_recrutement", $data['date_recrutement']);
    oci_bind_by_name($stmt, ":anceinnet", $data['anceinnet']);
    oci_bind_by_name($stmt, ":id_csp", $data['id_csp']);
    oci_bind_by_name($stmt, ":id_division", $data['id_division']);
    oci_bind_by_name($stmt, ":id_direction", $data['id_direction']);
    oci_bind_by_name($stmt, ":id_unite", $data['id_unite']);
    oci_bind_by_name($stmt, ":id_fonction", $data['id_fonction']);
    oci_bind_by_name($stmt, ":id_dep", $data['id_dep']);
    oci_bind_by_name($stmt, ":id_domaine", $data['id_domaine']);
    oci_bind_by_name($stmt, ":id_etat", $data['id_etat']);
    $result = oci_execute($stmt);
    oci_free_statement($stmt);
    oci_close($conn); // Fermer connexion proprement
    return $result;
}


// Récupérer les informations des employés et les autres données liées (division, direction, etc.)
$conn = getConnection();
$role = $_SESSION['role'] ?? '';
$username = $_SESSION['username'] ?? '';
$Employees = getAllEmployeesWithJoins($conn , $role , $username);

// Prepare results with dynamic fetching of related info
$results = [];
foreach ($Employees as $Employee) {
    $results[] = [
        "ID" => $Employee['ID'] ?? 'Inconnu',
        "DIVISION" => $Employee['DIVISION'] ?? 'Inconnu',
        "UNITE" => $Employee['UNITE'] ?? 'Inconnu',
        "DIRECTION" => $Employee['DIRECTION'] ?? 'Inconnu',
        "DEPARTEMENT" => $Employee['DEPARTEMENT'] ?? 'Inconnu',
        "MATRICULE" => $Employee['MATRICULE'] ?? 'Inconnu',
        "NOM" => $Employee['NOM'] ?? 'Inconnu',
        "PRENOM" => $Employee['PRENOM'] ?? 'Inconnu',
        "AGE" => $Employee['AGE'] ?? 'Inconnu',
        "SEXE" => $Employee['SEXE'] ?? 'Inconnu',
        "DATE_N" => $Employee['DATE_N'] ?? 'Inconnu',
        "DATE_R" => $Employee['DATE_R'] ?? 'Inconnu',
        "ANCEINNET" => $Employee['ANCEINNET'] ?? 'Inconnu',
        "CSP" => $Employee['CSP'] ?? 'Inconnu',
        "DOMAINE"    => $Employee['DOMAINE'] ?? 'Inconnu',
        "FONCTION" =>$Employee['FONCTION'] ?? 'Inconnu',
        "ETAT" => $Employee['ETAT'] ?? 'Inconnu',
    ];
}

// Variable pour les messages d'erreur
$matricule_error = "";

// Insertion d'un nouvel employé
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $data = [
        'nom'              => $_POST['nom'],
        'prenom'           => $_POST['prenom'],
        'matricule'        => $_POST['matricule'],
        'sexe'             => $_POST['sexe'],
        'age'              => $_POST['age'],
        'date_naissance'   => $_POST['date_naissance'],
        'date_recrutement' => $_POST['date_recrutement'],
        'anceinnet'        => $_POST['anceinnet'],
        'id_csp'           => $_POST['id_csp'],
        'id_division'      => $_POST['id_division'],
        'id_direction'     => $_POST['id_direction'],
        'id_unite'         => $_POST['id_unite'],
        'id_fonction'      => $_POST['id_fonction'],
        'id_dep'           => $_POST['id_dep'],
        'id_domaine'       => $_POST['id_domaine'],
        'id_etat'          => $_POST['id_etat'],
    ];

    // Vérifier si le matricule existe déjà
    $employee_id = isset($_POST['employee_id']) ? $_POST['employee_id'] : null;
    if (MatriculeExists($conn, $data['matricule'], $employee_id)) {
        $matricule_error = "Ce matricule existe déjà. Veuillez en utiliser un autre.";
    } else {
        if (!empty($_POST['employee_id'])) {
            $data['id'] = $_POST['employee_id'];
            updateEmployee($data);
            header("Location: person.php");
            exit();
        } else {
            if (NewEmployee($data)) {
                header("Location: person.php");
                exit();
            }
        }
    }
}



function getEmployeeById($conn, $id) {
    $query = "SELECT 
                ID, NOM, PRENOM, MATRICULE, SEXE, AGE, 
                TO_CHAR(DATE_N, 'YYYY-MM-DD') AS DATE_N, 
                TO_CHAR(DATE_R, 'YYYY-MM-DD') AS DATE_R, 
                ANCEINNET, ID_CSP, ID_DIVISION, ID_DIRECTION, 
                ID_UNITE, ID_FONCTION, ID_DEP, ID_DOMAINE , ID_ETAT
              FROM PFE_INFO_PERSON 
              WHERE ID = :id";
    $stmt = oci_parse($conn, $query);
    oci_bind_by_name($stmt, ":id", $id);
    oci_execute($stmt);
    $employee = oci_fetch_assoc($stmt);
    oci_free_statement($stmt);
    return $employee;
}

// Ajoutez cette fonction pour mettre à jour un employé existant
function updateEmployee($data) {
    $conn = getConnection();
    
    // Vérifier si le matricule existe déjà pour un autre employé
    if (MatriculeExists($conn, $data['matricule'], $data['id'])) {
        return false;
    }

    $query = "UPDATE PFE_INFO_PERSON SET 
        NOM = :nom, 
        PRENOM = :prenom, 
        MATRICULE = :matricule, 
        SEXE = :sexe, 
        AGE = :age, 
        DATE_N = TO_DATE(:date_naissance, 'YYYY-MM-DD'), 
        DATE_R = TO_DATE(:date_recrutement, 'YYYY-MM-DD'), 
        ANCEINNET = :anceinnet, 
        ID_CSP = :id_csp, 
        ID_DIVISION = :id_division, 
        ID_DIRECTION = :id_direction, 
        ID_UNITE = :id_unite, 
        ID_FONCTION = :id_fonction, 
        ID_DEP = :id_dep, 
        ID_DOMAINE = :id_domaine,
        ID_ETAT = :id_etat
        WHERE ID = :id";

    $stmt = oci_parse($conn, $query);
    oci_bind_by_name($stmt, ":id", $data['id']);
    oci_bind_by_name($stmt, ":nom", $data['nom']);
    oci_bind_by_name($stmt, ":prenom", $data['prenom']);
    oci_bind_by_name($stmt, ":matricule", $data['matricule']);
    oci_bind_by_name($stmt, ":sexe", $data['sexe']);
    oci_bind_by_name($stmt, ":age", $data['age']);
    oci_bind_by_name($stmt, ":date_naissance", $data['date_naissance']);
    oci_bind_by_name($stmt, ":date_recrutement", $data['date_recrutement']);
    oci_bind_by_name($stmt, ":anceinnet", $data['anceinnet']);
    oci_bind_by_name($stmt, ":id_csp", $data['id_csp']);
    oci_bind_by_name($stmt, ":id_division", $data['id_division']);
    oci_bind_by_name($stmt, ":id_direction", $data['id_direction']);
    oci_bind_by_name($stmt, ":id_unite", $data['id_unite']);
    oci_bind_by_name($stmt, ":id_fonction", $data['id_fonction']);
    oci_bind_by_name($stmt, ":id_dep", $data['id_dep']);
    oci_bind_by_name($stmt, ":id_domaine", $data['id_domaine']);
    oci_bind_by_name($stmt, ":id_etat", $data['id_etat']);
    
    $result = oci_execute($stmt);
    oci_free_statement($stmt);
    oci_close($conn);
    return $result;
}
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['submit'])) {
    // Récupération des données du formulaire
    $nom = $_POST['nom'];
    $prenom = $_POST['prenom'];
    $age = $_POST['age'];
    $sexe = $_POST['sexe'];
    $matricule = $_POST['matricule'];
    $date_naissance = $_POST['date_naissance'];
    $date_recrutement = $_POST['date_recrutement'];
    $anceinnet = $_POST['anceinnet'];
    $id_division = $_POST['id_division'];
    $id_unite = $_POST['id_unite'];
    $id_direction = $_POST['id_direction'];
    $id_dep = $_POST['id_dep'];
    $id_csp = $_POST['id_csp'];
    $id_domaine = $_POST['id_domaine'];
    $id_fonction = $_POST['id_fonction'];
    $id_etat = $_POST['id_etat'];
    
    // Vérifier si c'est une modification ou un ajout
    if (isset($_POST['employee_id'])) {
        // C'est une modification - Utiliser UPDATE
        $employee_id = $_POST['employee_id'];
        $sql = "UPDATE PFE_INFO_PERSON SET 
                NOM = :nom, 
                PRENOM = :prenom, 
                AGE = :age, 
                SEXE = :sexe, 
                MATRICULE = :matricule,
                DATE_N = TO_DATE(:date_naissance, 'YYYY-MM-DD'),
                DATE_R = TO_DATE(:date_recrutement, 'YYYY-MM-DD'),
                ANCEINNET = :anceinnet,
                ID_DIVISION = :id_division,
                ID_UNITE = :id_unite,
                ID_DIRECTION = :id_direction,
                ID_DEP = :id_dep,
                ID_CSP = :id_csp,
                ID_DOMAINE = :id_domaine,
                ID_FONCTION = :id_fonction,
                ID_ETAT = :id_etat
                WHERE ID = :employee_id";
        
        $stmt = oci_parse($conn, $sql);
        oci_bind_by_name($stmt, ":nom", $nom);
        oci_bind_by_name($stmt, ":prenom", $prenom);
        oci_bind_by_name($stmt, ":age", $age);
        oci_bind_by_name($stmt, ":sexe", $sexe);
        oci_bind_by_name($stmt, ":matricule", $matricule);
        oci_bind_by_name($stmt, ":date_naissance", $date_naissance);
        oci_bind_by_name($stmt, ":date_recrutement", $date_recrutement);
        oci_bind_by_name($stmt, ":anceinnet", $anceinnet);
        oci_bind_by_name($stmt, ":id_division", $id_division);
        oci_bind_by_name($stmt, ":id_unite", $id_unite);
        oci_bind_by_name($stmt, ":id_direction", $id_direction);
        oci_bind_by_name($stmt, ":id_dep", $id_dep);
        oci_bind_by_name($stmt, ":id_csp", $id_csp);
        oci_bind_by_name($stmt, ":id_domaine", $id_domaine);
        oci_bind_by_name($stmt, ":id_fonction", $id_fonction);
        oci_bind_by_name($stmt, ":id_etat", $id_etat);
        oci_bind_by_name($stmt, ":employee_id", $employee_id);
    } else {
        // C'est un ajout - Utiliser INSERT
        $sql = "INSERT INTO PFE_INFO_PERSON (NOM, PRENOM, AGE, SEXE, MATRICULE, DATE_N, DATE_R, ANCEINNET, ID_DIVISION, ID_UNITE, ID_DIRECTION, ID_DEP, ID_CSP, ID_DOMAINE, ID_FONCTION, ID_ETAT) 
                VALUES (:nom, :prenom, :age, :sexe, :matricule, TO_DATE(:date_naissance, 'YYYY-MM-DD'), TO_DATE(:date_recrutement, 'YYYY-MM-DD'), :anceinnet, :id_division, :id_unite, :id_direction, :id_dep, :id_csp, :id_domaine, :id_fonction, :id_etat)";
        
        $stmt = oci_parse($conn, $sql);
        oci_bind_by_name($stmt, ":nom", $nom);
        oci_bind_by_name($stmt, ":prenom", $prenom);
        oci_bind_by_name($stmt, ":age", $age);
        oci_bind_by_name($stmt, ":sexe", $sexe);
        oci_bind_by_name($stmt, ":matricule", $matricule);
        oci_bind_by_name($stmt, ":date_naissance", $date_naissance);
        oci_bind_by_name($stmt, ":date_recrutement", $date_recrutement);
        oci_bind_by_name($stmt, ":anceinnet", $anceinnet);
        oci_bind_by_name($stmt, ":id_division", $id_division);
        oci_bind_by_name($stmt, ":id_unite", $id_unite);
        oci_bind_by_name($stmt, ":id_direction", $id_direction);
        oci_bind_by_name($stmt, ":id_dep", $id_dep);
        oci_bind_by_name($stmt, ":id_csp", $id_csp);
        oci_bind_by_name($stmt, ":id_domaine", $id_domaine);
        oci_bind_by_name($stmt, ":id_fonction", $id_fonction);
        oci_bind_by_name($stmt, ":id_etat", $id_etat);
    }
    
    // Exécuter la requête
    if (oci_execute($stmt)) {
        echo "<script>
            localStorage.setItem('modification_success', 'true');
            window.location.href = 'person.php';
        </script>";
    }
    oci_free_statement($stmt);
}
 

// Au début du fichier, après avoir récupéré les employés
$employee_to_edit = null;
if (isset($_GET['edit']) && !empty($_GET['edit'])) {
    $employee_to_edit = getEmployeeById($conn, $_GET['edit']);
}

if (isset($_GET['ajax'])) {
    if ($_GET['ajax'] == 'unites' && isset($_GET['id_division'])) {
        $id_division = $_GET['id_division'];
        $query = "SELECT ID, NOM FROM PFE_UNITE WHERE ID_DIVISION = :id_division";
        $stmt = oci_parse($conn, $query);
        oci_bind_by_name($stmt, ":id_division", $id_division);
        oci_execute($stmt);
        while ($row = oci_fetch_assoc($stmt)) {
            echo "<option value='{$row['ID']}'>{$row['NOM']}</option>";
        }
        exit;
    }

    if ($_GET['ajax'] == 'departements' && isset($_GET['id_direction'])) {
        $id_direction = $_GET['id_direction'];
        $current_dep = isset($_GET['current_dep']) ? $_GET['current_dep'] : null;
        
        $query = "SELECT ID, NOM FROM PFE_DEPARTEMENT WHERE ID_DIRECTION = :id_direction";
        $stmt = oci_parse($conn, $query);
        oci_bind_by_name($stmt, ":id_direction", $id_direction);
        oci_execute($stmt);
        
        while ($row = oci_fetch_assoc($stmt)) {
            $selected = ($current_dep == $row['ID']) ? 'selected' : '';
            echo "<option value='{$row['ID']}' {$selected}>{$row['NOM']}</option>";
        }
        exit;
    }

    if ($_GET['ajax'] == 'fonctions' && isset($_GET['id_domaine'])) {
        $id_domaine = $_GET['id_domaine'];
        $current_fonction = isset($_GET['current_fonction']) ? $_GET['current_fonction'] : null;
        
        $query = "SELECT ID, NOM FROM PFE_CODAGE_FONCTION WHERE ID_DOMAINE = :id_domaine";
        $stmt = oci_parse($conn, $query);
        oci_bind_by_name($stmt, ":id_domaine", $id_domaine);
        oci_execute($stmt);
        
        while ($row = oci_fetch_assoc($stmt)) {
            $selected = ($current_fonction == $row['ID']) ? 'selected' : '';
            echo "<option value='{$row['ID']}' {$selected}>{$row['NOM']}</option>";
        }
        exit;
    }
    
    if (isset($_GET['ajax']) && $_GET['ajax'] == 'check_matricule') {
        $matricule = $_GET['matricule'];
        $employee_id = isset($_GET['employee_id']) ? $_GET['employee_id'] : null;
        
        if (matriculeExists($conn, $matricule, $employee_id)) {
            echo "exists";
        } else {
            echo "valid";
        }
        exit;
    }
}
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
    <link rel="stylesheet" href="../formation_css/nouvelle.css">  
    <link rel="stylesheet" href="../formation_css/popupperson.css">
    <link rel="icon" type="image/x-icon" href="../images/logotrans.png">
    <title> Employees</title>
    
</head>
<body>


    
    <!----------------------------------navbar------------------------------------->
<?php include 'navbar.php'; ?>


  
  
  
    <div class="header-container">
        <h2 class="titre">Liste des employés </h2>
    </div>
    <div class="card-container">
        <div class="d-flex justify-content-between align-items-center">
            <a href="javascript:void(0);" class="btn btn-primary" onclick="openModal()"> 
                <i class="fas fa-plus"></i> Ajouter Employee
            </a>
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
                       <!-- <TH>ID</TH>-->
                        <?php if ($role === 'admin'||$role === 'admin formation'): ?>
                            <th>DIVISION</th>
                            <th>UNITE</th>
                            <?php endif;?>
                            <?php if ($role === 'admin'|| $role === 'service formation' ||$role === 'admin formation'): ?>
                            <th>DIRECTION</th>
                            <?php endif;?>
                            <?php if ($role === 'admin'|| $role === 'directeur'|| $role === 'service formation' ||$role === 'admin formation'): ?>
                            <th>DEPERTEMENT</th>
                            <?php endif;?>
                            <th>MATRICULLE</th>
                            <th>NOM</th>
                            <TH>PRENOM</TH>
                            <th>AGE</th>
                            <th>SEXE</th>
                            <th>DATE DE NAISSANCE</th>
                            <th>DATE DE RECRUTEMENT</th>
                            <th>ANCIENNETÉ</th>
                            <th>CSP</th>
                            <th>DOMAINE FONCTION</th>
                            <th>FONCTION</th>
                            <th>ETAT</th>
                            <th class="action-column">ACTION</th>

                        </tr>
                    </thead>
                    <?php foreach ($results as $row): ?>
                <tr>
                    <!-- <td ><?= htmlspecialchars($row["ID"] ?? 'Inconnu') ?></td> -->
                     <?php if ($role === 'admin'||$role === 'admin formation'): ?>
                     <td><?= htmlspecialchars($row["DIVISION"] ?? 'Inconnu') ?></td>
                     <td><?= htmlspecialchars($row["UNITE"] ?? 'Inconnu') ?></td>
                     <?php endif;?>
                     <?php if ($role === 'admin'|| $role === 'service formation' ||$role === 'admin formation'): ?>
                     <td><?= htmlspecialchars($row["DIRECTION"] ?? 'Inconnu') ?></td>
                     <?php endif;?>
                     <?php if ($role === 'admin'|| $role === 'directeur'|| $role === 'service formation' ||$role === 'admin formation'): ?>
                     <td><?= htmlspecialchars($row["DEPARTEMENT"] ?? 'Inconnu') ?></td>
                     <?php endif;?>
                     <td><?= htmlspecialchars($row["MATRICULE"] ?? 'Inconnu') ?></td>
                     <td><?= htmlspecialchars($row["NOM"] ?? 'Inconnu') ?></td>
                     <td><?= htmlspecialchars($row["PRENOM"] ?? 'Inconnu') ?></td>
                     <td><?= htmlspecialchars($row["AGE"] ?? 'Inconnu') ?></td>
                     <td><?= htmlspecialchars($row["SEXE"] ?? 'Inconnu') ?></td>
                     <td><?= htmlspecialchars($row["DATE_N"] ?? 'Inconnu') ?></td>
                     <td><?= htmlspecialchars($row["DATE_R"] ?? 'Inconnu') ?></td>
                     <td><?= htmlspecialchars($row["ANCEINNET"] ?? 'Inconnu') ?></td>
                     <td><?= htmlspecialchars($row["CSP"] ?? 'Inconnu') ?></td>
                     <td><?= htmlspecialchars($row["DOMAINE"] ?? 'Inconnu') ?></td>
                     <td><?= htmlspecialchars($row["FONCTION"] ?? 'Inconnu') ?></td>
                     <td><?= htmlspecialchars($row["ETAT"] ?? 'Inconnu') ?></td>
                     <td class="action-column">
                        <a  href="person.php?edit=<?= htmlspecialchars($row['ID']) ?>#insert" class="btn" >
                            <button class="btn-edit">
                                <i class="fas fa-edit"></i>
                            </button>
                        </a>
                        <form action="supprimerperson.php" method="post" onsubmit="return confirm('Êtes-vous sûr de vouloir supprimer cet employee ?');">
                                <input type="hidden" name="inscription_id" value="<?= htmlspecialchars($row['ID']) ?>">
                                <button class="btn-delete" >
                                    <i class="fa-solid fa-trash" ></i>               
                                </button>
                        </form>
                     </td>
                </tr>
                  <?php endforeach; ?>
                 </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!--------------POUP AJOUTER PERSON ----------->

<div id="insert" class="modal" style="display: <?= isset($employee_to_edit) ? 'block' : 'none' ?>;">
    <div class="modal-content">
        <a href="#" class="close" onclick="closeModal(); return false;">&times;</a>
        <h2><?= $employee_to_edit ? 'MODIFIER UN EMPLOYÉ' : 'AJOUTER UN EMPLOYÉ' ?></h2>
        <form method="post">
            <?php if ($employee_to_edit): ?>
                <input type="hidden" name="employee_id" value="<?= htmlspecialchars($employee_to_edit['ID']) ?>">
            <?php endif; ?>
            
            <div class="input-rows">
                 <label>Matricule:</label>
                <input type="text" name="matricule" id="matricule" required value="<?= $employee_to_edit ? htmlspecialchars($employee_to_edit['MATRICULE']) : '' ?>" onkeyup="checkMatricule(this.value)">
                
                <span id="matricule-error" class="error-message" style="color: red; font-size: 12px; margin-top: 5px;">
                    <?php 
                       if (isset($_SESSION['matricule_error'])) {
                          echo $_SESSION['matricule_error'];
                          unset($_SESSION['matricule_error']); 
                       }
                    ?>
                </span>

                    
                <label>État:</label>
                <select name="id_etat">
                    <?php 
                        $etats = fetchData($conn, "SELECT ID, NOM FROM PFE_ETAT");
                        foreach ($etats as $etat) {
                            $selected = ($employee_to_edit && $employee_to_edit['ID_ETAT'] == $etat['ID']) ? 'selected' : '';
                            echo "<option value='{$etat['ID']}' {$selected}>{$etat['NOM']}</option>";
                        }
                    ?>
                </select> 
            </div>
            <div class="input-rows">

                <label>Nom:</label>
                <input type="text" name="nom" required value="<?= $employee_to_edit ? htmlspecialchars($employee_to_edit['NOM']) : '' ?>">
                
                <label>Prénom:</label>
                <input type="text" name="prenom" required value="<?= $employee_to_edit ? htmlspecialchars($employee_to_edit['PRENOM']) : '' ?>">
            </div>
            
            <div class="input-rows">
                    
                <label>Date de naissance:</label>
                <input type="date" name="date_naissance" id="date_naissance" required max="<?= date('Y-m-d') ?>" value="<?= $employee_to_edit ? htmlspecialchars($employee_to_edit['DATE_N']) : '' ?>" onchange="updateAgeFromDate(this.value)">

                     <label>Date de recrutement:</label>
                <input type="date" name="date_recrutement" id="date_recrutement" required max="<?= date('Y-m-d') ?>" value="<?= $employee_to_edit ? htmlspecialchars($employee_to_edit['DATE_R']) : '' ?>" onchange="updateAncienneteFromDate(this.value)">

                   <label>Sexe:</label>
                    <select name="sexe" required>
                        <option value="F" <?= ($employee_to_edit && $employee_to_edit['SEXE'] == 'F') ? 'selected' : '' ?>>Femme</option>
                        <option value="H" <?= ($employee_to_edit && $employee_to_edit['SEXE'] == 'H') ? 'selected' : '' ?>>Homme</option>
                    </select>

  
                    

            </div>

          

            <div class="input-rows">
              
                              <label>Âge:</label>
                    <input type="number" name="age" id="age" required min="19" value="<?= $employee_to_edit ? htmlspecialchars($employee_to_edit['AGE']) : '' ?>" onchange="updateDateFromAge(this.value)">

                <label>Ancienneté:</label>
                <input type="number" name="anceinnet" id="anceinnet" required min="0" value="<?= $employee_to_edit ? htmlspecialchars($employee_to_edit['ANCEINNET']) : '' ?>" onchange="updateDateFromAnciennete(this.value)">
            
                   <label>CSP:</label>
                <select name="id_csp">
                    <?php 
                        $csps = fetchData($conn, "SELECT ID, CODE FROM PFE_CSP");
                        foreach ($csps as $csp) {
                            $selected = ($employee_to_edit && $employee_to_edit['ID_CSP'] == $csp['ID']) ? 'selected' : '';
                            echo "<option value='{$csp['ID']}' {$selected}>{$csp['CODE']}</option>";
                        }
                    ?>
                </select> 
            
            </div> 

            <div class="input-rows">
                <label>Division:</label>
                <select name="id_division" id="id_division" onchange="loadUnites(this.value)">
                    <?php 
                        $divisions = fetchData($conn, "SELECT ID, NOM FROM PFE_DIVISION");
                        foreach ($divisions as $div) {
                            $selected = ($employee_to_edit && $employee_to_edit['ID_DIVISION'] == $div['ID']) ? 'selected' : '';
                            echo "<option value='{$div['ID']}' {$selected}>{$div['NOM']}</option>";
                        }
                    ?>
                </select>
                
                <label>Unité:</label>
                <select name="id_unite" id="id_unite">
                    <?php 
                        $where_clause = $employee_to_edit ? "WHERE ID_DIVISION = {$employee_to_edit['ID_DIVISION']}" : "";
                        $unites = fetchData($conn, "SELECT ID, NOM FROM PFE_UNITE $where_clause");
                        foreach ($unites as $un) {
                            $selected = ($employee_to_edit && $employee_to_edit['ID_UNITE'] == $un['ID']) ? 'selected' : '';
                            echo "<option value='{$un['ID']}' {$selected}>{$un['NOM']}</option>";
                        }
                    ?>
                </select>

                 <label>Direction:</label>
                <select name="id_direction" id="id_direction" onchange="loadDepares(this.value)">
                    <?php 
                        $directions = fetchData($conn, "SELECT ID, NOM FROM PFE_DIRECTION");
                        foreach ($directions as $dir) {
                            $selected = ($employee_to_edit && $employee_to_edit['ID_DIRECTION'] == $dir['ID']) ? 'selected' : '';
                            echo "<option value='{$dir['ID']}' {$selected}>{$dir['NOM']}</option>";
                        }
                    ?>
                </select>
            </div>

            <div class="input-rows">
               
                
                <label>Département:</label>
                <select name="id_dep" id="id_dep">
                   <?php 
                        if ($employee_to_edit && $employee_to_edit['ID_DIRECTION']) {
                           $departements = fetchData($conn, "SELECT ID, NOM FROM PFE_DEPARTEMENT WHERE ID_DIRECTION = " . $employee_to_edit['ID_DIRECTION']);
                        } else {
                             $departements = fetchData($conn, "SELECT ID, NOM FROM PFE_DEPARTEMENT");
                        }
            
                        foreach ($departements as $d) {
                            $selected = ($employee_to_edit && $employee_to_edit['ID_DEP'] == $d['ID']) ? 'selected' : '';
                            echo "<option value='{$d['ID']}' {$selected}>{$d['NOM']}</option>";
                        }
                    ?>
                </select>

                <label>Fonction:</label>
                <select name="id_fonction" id="id_fonction" required>
                    <?php 
                        $current_fonction_id = $employee_to_edit ? $employee_to_edit['ID_FONCTION'] : null;
            
                        if ($employee_to_edit && $employee_to_edit['ID_DOMAINE']) {
                            $fonctions = fetchData($conn, "SELECT ID, NOM FROM PFE_CODAGE_FONCTION WHERE ID_DOMAINE = " . $employee_to_edit['ID_DOMAINE']);
                        } else {
                            $fonctions = fetchData($conn, "SELECT ID, NOM FROM PFE_CODAGE_FONCTION");
                        }
            
                        foreach ($fonctions as $fonction) {
                            $selected = ($current_fonction_id == $fonction['ID']) ? 'selected' : '';
                            echo "<option value='{$fonction['ID']}' {$selected}>{$fonction['NOM']}</option>";
                        }
                    ?>
                </select>
            
            
                <label>Domaine:</label>
                <select name="id_domaine" id="id_domaine" onchange="loadCodages(this.value)">
                    <?php 
                        $fonctions = fetchData($conn, "SELECT ID, CODE FROM PFE_DOMAINE_FONCTION");
                        foreach ($fonctions as $fonction) {
                            $selected = ($employee_to_edit && $employee_to_edit['ID_DOMAINE'] == $fonction['ID']) ? 'selected' : '';
                            echo "<option value='{$fonction['ID']}' {$selected}>{$fonction['CODE']}</option>";
                        }
                    ?>
                </select>
            </div>

            <div class="input-rows">
                
            
            </div>

            <div>
                <input type="submit" name="submit" id="submit-btn" value="<?= $employee_to_edit ? 'Modifier' : 'Ajouter' ?>">
            </div>
        </form>
    </div>
</div>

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
function checkMatricule(matricule) {
    if (matricule.length > 0) {
        var xhr = new XMLHttpRequest();
        var employeeId = "<?= $employee_to_edit ? $employee_to_edit['ID'] : '' ?>";
        var url = "person.php?ajax=check_matricule&matricule=" + encodeURIComponent(matricule);
        
        if (employeeId) {
            url += "&employee_id=" + employeeId;
        }
        
        xhr.open("GET", url, true);
        xhr.onreadystatechange = function() {
            if (xhr.readyState === 4 && xhr.status === 200) {
                var response = xhr.responseText;
                var errorDiv = document.getElementById("matricule-error");
                var matriculeInput = document.getElementById("matricule");
                var submitBtn = document.getElementById("submit-btn");
                
                if (response === "exists") {
                    errorDiv.innerHTML = "Ce matricule existe déjà.";
                    matriculeInput.style.borderColor = "red";
                    submitBtn.disabled = true;
                } else {
                    errorDiv.innerHTML = "";
                    matriculeInput.style.borderColor = "";
                    submitBtn.disabled = false;
                }
            }
        };
        xhr.send();
    }
}

// Add this to run validation when the page loads (in case of errors)
document.addEventListener('DOMContentLoaded', function() {
    var matriculeInput = document.getElementById("matricule");
    if (matriculeInput && matriculeInput.value) {
        checkMatricule(matriculeInput.value);
    }
});
</script>

<script>
function exporterEnExcel() {
    var table = document.getElementById("monTableau").outerHTML;

    // Copier les styles CSS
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
    link.download = 'tableau_des_employees.xlsx';
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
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

        for (j = 0; j < 7; j++) { // les 7 colonnes à filtrer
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
function loadUnites(idDivision) {
    var xhr = new XMLHttpRequest();
    xhr.open("GET", "person.php?ajax=unites&id_division=" + idDivision, true);
    xhr.onreadystatechange = function() {
        if (xhr.readyState === 4 && xhr.status === 200) {
            document.getElementById("id_unite").innerHTML = xhr.responseText;
        }
    };
    xhr.send();
}


function loadDepares(idDirection) {
    var xhr = new XMLHttpRequest();
    // Ajoutez le département actuel dans l'URL si nous sommes en mode édition
    <?php if ($employee_to_edit && isset($employee_to_edit['ID_DEP'])): ?>
    var currentDep = <?= $employee_to_edit['ID_DEP'] ?>;
    xhr.open("GET", "person.php?ajax=departements&id_direction=" + idDirection + "&current_dep=" + currentDep, true);
    <?php else: ?>
    xhr.open("GET", "person.php?ajax=departements&id_direction=" + idDirection, true);
    <?php endif; ?>
    
    xhr.onreadystatechange = function() {
        if (xhr.readyState === 4 && xhr.status === 200) {
            document.getElementById("id_dep").innerHTML = xhr.responseText;
            
            // Si nous sommes en mode édition, on essaie de restaurer la sélection
            <?php if ($employee_to_edit && isset($employee_to_edit['ID_DEP'])): ?>
            var currentDepId = <?= $employee_to_edit['ID_DEP'] ?>;
            var selectElement = document.getElementById("id_dep");
            
            // Parcourir les options pour trouver et sélectionner celle qui correspond
            for (var i = 0; i < selectElement.options.length; i++) {
                if (selectElement.options[i].value == currentDepId) {
                    selectElement.selectedIndex = i;
                    break;
                }
            }
            <?php endif; ?>
        }
    };
    xhr.send();
}


function loadCodages(idDomaine) {
    var xhr = new XMLHttpRequest();
    xhr.open("GET", "person.php?ajax=fonctions&id_domaine=" + idDomaine, true);
    xhr.onreadystatechange = function() {
        if (xhr.readyState === 4 && xhr.status === 200) {
            document.getElementById("id_fonction").innerHTML = xhr.responseText;
            
            // Si nous sommes en mode édition, on essaie de restaurer la sélection
            <?php if ($employee_to_edit && isset($employee_to_edit['ID_FONCTION'])): ?>
            var currentFonctionId = <?= $employee_to_edit['ID_FONCTION'] ?>;
            var selectElement = document.getElementById("id_fonction");
            
            // Parcourir les options pour trouver et sélectionner celle qui correspond
            for (var i = 0; i < selectElement.options.length; i++) {
                if (selectElement.options[i].value == currentFonctionId) {
                    selectElement.selectedIndex = i;
                    break;
                }
            }
            <?php endif; ?>
        }
    };
    xhr.send();
}


// Age and date calculations
function calculateAge(birthDate) {
    const today = new Date();
    const birth = new Date(birthDate);
    let age = today.getFullYear() - birth.getFullYear();
    const monthDiff = today.getMonth() - birth.getMonth();
    if (monthDiff < 0 || (monthDiff === 0 && today.getDate() < birth.getDate())) {
        age--;
    }
    return age;
}

function calculateAnciennete(recruitmentDate) {
    const today = new Date();
    const recruitment = new Date(recruitmentDate);
    let years = today.getFullYear() - recruitment.getFullYear();
    const monthDiff = today.getMonth() - recruitment.getMonth();
    if (monthDiff < 0 || (monthDiff === 0 && today.getDate() < recruitment.getDate())) {
        years--;
    }
    return years;
}

// Update form fields
function updateAgeFromDate(birthDate) {
    const ageInput = document.getElementById('age');
    if (birthDate) {
        const age = calculateAge(birthDate);
        ageInput.value = age;
        ageInput.setAttribute('readonly', true);
    }
}

function updateDateFromAge(age) {
    const dateInput = document.getElementById('date_naissance');
    if (age) {
        const today = new Date();
        const birthYear = today.getFullYear() - parseInt(age);
        const birthDate = new Date(birthYear, 0, 1);
        const formattedDate = birthDate.toISOString().split('T')[0];
        dateInput.value = formattedDate;
    }
}

function updateAncienneteFromDate(recruitmentDate) {
    const ancienneteInput = document.getElementById('anceinnet');
    if (recruitmentDate) {
        const years = calculateAnciennete(recruitmentDate);
        ancienneteInput.value = years;
        ancienneteInput.setAttribute('readonly', true);
    }
}

function updateDateFromAnciennete(years) {
    const dateInput = document.getElementById('date_recrutement');
    if (years) {
        const today = new Date();
        const recruitmentYear = today.getFullYear() - parseInt(years);
        const recruitmentDate = new Date(recruitmentYear, today.getMonth(), today.getDate());
        const formattedDate = recruitmentDate.toISOString().split('T')[0];
        dateInput.value = formattedDate;
    }
}

</script>

<script>
// Fonction pour charger automatiquement les listes déroulantes en mode édition
// Modifiez le script d'initialisation 
window.onload = function() {
    <?php if ($employee_to_edit): ?>
    console.log("Initialisation en mode édition");
    
    // Précharger les unités pour la division sélectionnée
    if (document.getElementById('id_division').value) {
        console.log("Chargement des unités pour la division: " + document.getElementById('id_division').value);
        loadUnites(document.getElementById('id_division').value);
    }
    
    // Précharger les départements pour la direction sélectionnée
    if (document.getElementById('id_direction').value) {
        console.log("Chargement des départements pour la direction: " + document.getElementById('id_direction').value);
        loadDepares(document.getElementById('id_direction').value);
    }
    
    // Précharger les fonctions pour le domaine sélectionné
    if (document.getElementById('id_domaine').value) {
        console.log("Chargement des fonctions pour le domaine: " + document.getElementById('id_domaine').value);
        loadCodages(document.getElementById('id_domaine').value);
    }
    
    // Logging des valeurs actuelles pour le débogage
    console.log("ID_DEP actuel: <?= $employee_to_edit ? $employee_to_edit['ID_DEP'] : 'non défini' ?>");
    console.log("ID_FONCTION actuel: <?= $employee_to_edit ? $employee_to_edit['ID_FONCTION'] : 'non défini' ?>");
    console.log("ID_UNITE actuel: <?= $employee_to_edit ? $employee_to_edit['ID_UNITE'] : 'non défini' ?>");
    <?php endif; ?>
};

// Fermer automatiquement la modale si la modification a réussi
window.addEventListener('DOMContentLoaded', () => {
    const insertModal = document.getElementById('insert');

    if (localStorage.getItem('modification_success') === 'true') {
        // Cacher la modale
        if (insertModal) {
            insertModal.style.display = 'none';
        }

        // Nettoyer le flag pour les prochaines fois
        localStorage.removeItem('modification_success');
    }
});
</script>
<script>
function openModal() {
    document.getElementById("insert").style.display = "block";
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
</script>
<script>
function closeModal() {
    // Hide the modal
    document.getElementById("insert").style.display = "none";

    // Fully clean the URL (remove ?edit=... and # if present)
    const cleanUrl = window.location.origin + window.location.pathname;
    window.history.replaceState({}, document.title, cleanUrl);
}
</script>


<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="../formation_js/iconnavbar.js"> </script>
</body>
</html>
