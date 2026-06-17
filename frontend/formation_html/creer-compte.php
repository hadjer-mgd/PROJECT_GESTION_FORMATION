<?php
session_start();
if (!isset($_SESSION['username'])) {
    header("Location: login.php");
    exit();
}
$role = isset($_SESSION['role']) ? strtolower($_SESSION['role']) : '';

// Connexion à Oracle
$conn = oci_connect("GESFOR", "gesfor123", "localhost:1521/XEPDB1");
if (!$conn) {
    $e = oci_error();
    die("Erreur de connexion à la base de données: " . htmlentities($e['message']));
}

// Set the username as client identifier
if (isset($_SESSION['username'])) {
    $stmt = oci_parse($conn, "BEGIN DBMS_SESSION.SET_IDENTIFIER(:username); END;");
    oci_bind_by_name($stmt, ":username", $_SESSION['username']);
    oci_execute($stmt);
    oci_free_statement($stmt);
}

$message = ""; // Stocke le message d'alerte
$messageType = ""; // Type de message (success, error)

// Variables pour conserver les valeurs du formulaire
$formValues = [
    'Division' => '',
    'Direction' => '',
    'Unité' => '',
    'Département' => '',
    'email' => '',
    'username' => '',
    'role' => '',
    'motdepasse' => '',
    'confirmationmotdepasse' => ''
];

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $direction_map = [
        "ADM" =>1, "DER" =>2, "DEP" =>3, "DMO" =>4, 
        "FIN" =>5, "HSE" =>6, "JUR" =>7, "PEP" =>8, 
        "RHU" =>9, "TI"  =>10
    ];
    $unite_map = [
        "R1AG" =>1, "RA1K" =>2, "RA1Z" =>3, "RA2K" =>4, 
        "RA1D" =>5, "CP2K" =>6, "CP1Z" =>7, "DIV_DEV"  =>8, 
        "SIEGE_RPC" =>9
    ];
    $departement_map = [
        "DEPARTEMENT MAINTENANCE" =>1, "DEPARTEMENT MOYENS GENERAUX" =>2,
        "DEPARTEMENT RELATIONS PUBLIQUES" =>3, "DEPARTEMENT PREVENTION ET INTERVENTION" =>4,
        "DEPARTEMENT TRESORERIE" =>5, "DEPARTEMENT COMPTABILITE ET CENTRALISATION" =>6,
        "DEPARTEMENT BUDGET ET CONTROLE BUDGETAIRE" =>7, "DEPARTEMENT SANTE AU TRAVAIL" =>8, 
        "DEPARTEMENT SECURITE INDUSTRIELLE" =>9, "DEPARTEMENT MANAGEMENT DE L'ENVIRONNEMENT" =>10, 
        "DEPARTEMENT QUAUTE ET CERTIFICATION" =>11, "DEPARTEMENT CONTRATS" =>12, 
        "DEPARTEMENT CONTENTIEUX" =>13, "DEPARTEMENT ETUDES ANALYSES JURIDIQUES" =>14, 
        "DEPARTEMENT ASSURANCES ET SUIVI JURIDIQUE DU PATRIMOINE" =>15, 
        "DEPARTEMENT PLANIFICATION ET REPORTING" =>16, "DEPARTEMENT ETUDES" =>17, 
        "DEPARTEMENT PERFORMANCES" =>18, "DEPARTEMENT ORGANISATION ET PROCEDURES" =>19, 
        "DEPARTEMENT DEVELOPPEMENT DES RESSOURCES HUMAINES" =>20, 
        "DEPARTEMENT FORMATION" =>21, "DEPARTEMENT REGLEMENTATION" =>22, 
        "DEPARTEMENT RENUMERATION" =>23, "DEPARTEMENT GESTION DES CADRES SUPERIEURS" =>24, 
        "DEPARTEMENT GESTION PERSONNEL SIEGE RPC" =>25, "DEPARTEMENT SOLUTIONS METIER" =>26, 
        "DEPARTEMENT OPERATIONS" =>27, "DEPARTEMENT SECURITE DES SYSTEMES D'INFORMATION" =>28,
        "DEP" => 29, "DER" => 30, "DMO" => 31
    ];

     // Stocker les valeurs pour les réutiliser en cas d'erreur
    $formValues['Division'] = $_POST['Division'];
    $formValues['Direction'] = $_POST['Direction'];

    // Définir l'unité en fonction de la division
    if ($_POST['Division'] == 'SIEGE_RPC') {
        $formValues['Unité'] = 'SIEGE_RPC';
        $_POST['Unité'] = 'SIEGE_RPC';
    } elseif ($_POST['Division'] == 'DIV_DEV') {
        $formValues['Unité'] = 'DIV_DEV';
        $_POST['Unité'] = 'DIV_DEV';
    } else {
        $formValues['Unité'] = $_POST['Unité'] ?? '';
    }

    // Vérifier si c'est une direction sans département et définir le département automatiquement
    $directionsWithoutDepartment = ['DER', 'DEP', 'DMO'];
    if (in_array($_POST['Direction'], $directionsWithoutDepartment)) {
        $formValues['Département'] = $_POST['Direction'];
        $_POST['Département'] = $_POST['Direction'];
    } else {
        $formValues['Département'] = $_POST['Département'] ?? '';
    }

    // Récupération des valeurs restantes
    $formValues['email'] = $_POST['email'];
    $formValues['username'] = $_POST['username'];
    $formValues['role'] = $_POST['role'] ?? '';
    $formValues['motdepasse'] = $_POST['mot-de-passe'];
    $formValues['confirmationmotdepasse'] = $_POST['confirmation-mot-de-passe'];

    // Vérifications (email, mot de passe, etc.)
    $Direction = $direction_map[$_POST['Direction']] ?? null;
    $Division = $_POST['Division'];
    $Unité = (isset($_POST['Unité']) && array_key_exists($_POST['Unité'], $unite_map)) ? $unite_map[$_POST['Unité']] : null;
    $Département = (isset($_POST['Département']) && array_key_exists($_POST['Département'], $departement_map)) ? $departement_map[$_POST['Département']] : null;
    $email = $_POST['email'];
    $username = $_POST['username'];
    $formRole = $_POST['role'];
    $motdepasse = $_POST['mot-de-passe'];
    $confirmationmotdepasse = $_POST['confirmation-mot-de-passe'];

    // Validation format email
    if (!empty($email) && !preg_match('/^[a-zA-Z0-9._%+-]+@sonatrach\.dz$/', $email)) {
        $message = "L'adresse email doit être au format @sonatrach.dz";
        $messageType = "error";
    } elseif (!preg_match('/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[!@#$%^&*+(),.?":{}|<>_-])[A-Za-z\d!@#$%^&*+(),.?":{}|<>_-]{6,10}$/', $motdepasse)) {
        $message = "Le mot de passe doit contenir au moins une majuscule, une minuscule, un chiffre et un caractère spécial";
        $messageType = "error";
    } elseif ($motdepasse !== $confirmationmotdepasse) {
        $message = "Les mots de passe ne correspondent pas !";
        $messageType = "error";
    } else {
        // Vérifier si le nom d'utilisateur existe déjà
$query_check_username = "SELECT COUNT(*) AS EXISTE FROM AGENTUSER WHERE USERNAME_AGENT = :username";
$stid_check_username = oci_parse($conn, $query_check_username);
oci_bind_by_name($stid_check_username, ":username", $username);
$success = oci_execute($stid_check_username);
if (!$success) {
  $e = oci_error($stid_check_username);
  die("Erreur lors de la vérification du nom d'utilisateur: " . htmlentities($e['message']));
}
$row_check_username = oci_fetch_assoc($stid_check_username);
oci_free_statement($stid_check_username);

if ($row_check_username['EXISTE'] > 0) {
    $message = "Le nom d'utilisateur existe déjà !";
    $messageType = "error";
} else {
    // Role-based account creation restrictions
    $duplicateCheck = false;
    switch ($formRole) {
        case 'chef departement':
            $duplicateCheckQuery = "SELECT COUNT(*) FROM AGENTUSER WHERE ROLE_AGENT = 'chef departement' AND DEPARTEMENT = :departement AND UNITE = :unite";
            break;
        case 'directeur':
            $duplicateCheckQuery = "SELECT COUNT(*) FROM AGENTUSER WHERE ROLE_AGENT = 'directeur' AND DIRECTION = :direction AND UNITE = :unite";
            break;
        case 'admin formation':
            $duplicateCheckQuery = "SELECT COUNT(*) FROM AGENTUSER WHERE ROLE_AGENT = 'admin formation' AND UNITE = :unite";
            break;
        case 'admin':
            $duplicateCheckQuery = "SELECT COUNT(*) FROM AGENTUSER WHERE ROLE_AGENT = 'admin' AND UNITE = :unite";
            break;
        default:
            $duplicateCheckQuery = null; // Pas de restriction pour les autres rôles
    }

    if ($duplicateCheckQuery) {
        $stid_duplicate = oci_parse($conn, $duplicateCheckQuery);
        if ($formRole == 'chef departement') {
            oci_bind_by_name($stid_duplicate, ":departement", $Département);
            oci_bind_by_name($stid_duplicate, ":unite", $Unité);
        } elseif ($formRole == 'directeur') {
            oci_bind_by_name($stid_duplicate, ":direction", $Direction);
            oci_bind_by_name($stid_duplicate, ":unite", $Unité);
        } else {
            oci_bind_by_name($stid_duplicate, ":unite", $Unité);
        }
        $success = oci_execute($stid_duplicate);
        if (!$success) {
          $e = oci_error($stid_duplicate);
          die("Erreur lors de la vérification des doublons: " . htmlentities($e['message']));
        }
        $row_duplicate = oci_fetch_assoc($stid_duplicate);
        oci_free_statement($stid_duplicate);
        if ($row_duplicate['COUNT(*)'] > 0) {
            // Messages d'erreur spécifiques en fonction du rôle
            switch ($formRole) {
                case 'chef departement':
                    $message = "⚠️ Un compte de chef département existe déjà dans ce département pour cette unité.";
                    break;
                case 'directeur':
                    $message = "⚠️ Un compte de directeur existe déjà dans cette direction pour cette unité.";
                    break;
                case 'admin formation':
                    $message = "⚠️ Un compte d'admin formation existe déjà dans cette unité.";
                    break;
                case 'admin':
                    $message = "⚠️ Un compte d'admin existe déjà dans cette unité.";
                    break;
            }
            $messageType = "error";
            $duplicateCheck = true;
        }
    }

     if (!$duplicateCheck) { // Proceed with insertion only if no duplicate found
         // Obtenir le prochain ID
         $next_id_query = "SELECT SEQ_AGENT.NEXTVAL FROM dual";
         $stid_next_id = oci_parse($conn, $next_id_query);
         oci_execute($stid_next_id);
         $row_next_id = oci_fetch_assoc($stid_next_id);
         $next_id = $row_next_id['NEXTVAL'];
         oci_free_statement($stid_next_id);

         // Préparer la requête d'insertion
         $hashedPassword = password_hash($motdepasse, PASSWORD_DEFAULT);
         $query = "INSERT INTO AGENTUSER (ID_AGENT, USERNAME_AGENT, PASSWORD_AGENT, EMAIL, ROLE_AGENT, DIRECTION, UNITE, DEPARTEMENT, DIVISION)
                   VALUES (:next_id, :username, :hashedPassword, :email, :formRole, :direction, :unite, :departement, :division)";

         $stid = oci_parse($conn, $query);
         oci_bind_by_name($stid, ":next_id", $next_id);
         oci_bind_by_name($stid, ":username", $username);
         oci_bind_by_name($stid, ":hashedPassword", $hashedPassword);
         oci_bind_by_name($stid, ":email", $email);
         oci_bind_by_name($stid, ":formRole", $formRole);
         oci_bind_by_name($stid, ":direction", $Direction);
         oci_bind_by_name($stid, ":unite", $Unité);
         oci_bind_by_name($stid, ":departement", $Département);
         oci_bind_by_name($stid, ":division", $Division);

         // Exécution de l'insertion
         $success = oci_execute($stid);
         if ($success) {
             $message = "✅ Compte créé avec succès !";
             $messageType = "success";

             // Réinitialiser les valeurs du formulaire après un succès
             $formValues = array_fill_keys(array_keys($formValues), '');
         } else {
             $e = oci_error($stid);
             $message = "⚠️ Erreur lors de la création du compte: " . htmlentities($e['message']);
             $messageType = "error";
         }
         oci_free_statement($stid);
     }
}
    }}


// Récupérer les divisions depuis la base de données
$query_divisions = "SELECT ID, NOM FROM PFE_DIVISION ORDER BY NOM";
$stid_divisions = oci_parse($conn, $query_divisions);
$success = oci_execute($stid_divisions);
if (!$success) {
    $e = oci_error($stid_divisions);
    die("Erreur lors de la récupération des divisions: " . htmlentities($e['message']));
}
$divisions = [];
while ($row = oci_fetch_assoc($stid_divisions)) {
    $divisions[$row['ID']] = $row['NOM'];
}
oci_free_statement($stid_divisions);
oci_close($conn);

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <link rel="stylesheet" href="../formation_css/css/bootstrap.css">
    <link rel="stylesheet" href="../formation_css/navbar.css">
    <link rel="stylesheet" href="../formation_css/creer_compte.css">
    <link rel="icon" type="logotrans/x-icon" href="../images/logotrans.png">
    <title>Créer un Compte</title>
</head>
<body>
   <!----------------------------------navbar------------------------------------->
<?php include 'navbar.php'; ?>

  <div class="titre"> 
    <h2><span class="fas fa-user-plus me-2"></span>Créer Nouveau Compte</h2>
  </div>

  <div class="form-container">
    <form action="creer-compte.php" method="POST" id="create-account-form">
        <div class="form-grid">
            <div class="form-group">
                <label for="username">Nom d'utilisateur:</label>
                <input type="text" id="username" name="username" placeholder="Choisir un nom d'utilisateur" value="<?php echo $formValues['username']; ?>" required>
            </div>

            <div class="form-group">
                <label for="role">Rôle:</label>
                <select id="role" name="role" required>
                    <option value="" <?php echo $formValues['role'] === '' ? 'selected' : ''; ?>>Sélectionner un rôle</option>
                    <option value="chef departement" <?php echo $formValues['role'] === 'chef departement' ? 'selected' : ''; ?>>chef département</option>
                    <option value="service formation" <?php echo $formValues['role'] === 'service formation' ? 'selected' : ''; ?>>service formation</option>
                    <option value="admin" <?php echo $formValues['role'] === 'admin' ? 'selected' : ''; ?>>admin</option>
                    <option value="directeur" <?php echo $formValues['role'] === 'directeur' ? 'selected' : ''; ?>>directeur</option>
                    <option value="admin formation" <?php echo $formValues['role'] === 'admin formation' ? 'selected' : ''; ?>>admin formation</option>
                </select>
            </div>

            <div class="form-group">
                <label for="Division">Division:</label>
                <select id="Division" name="Division" required>
                    <option value="" <?php echo $formValues['Division'] === '' ? 'selected' : ''; ?>>Sélectionner une Division</option>
                    <option value="DIV_RAF" <?php echo $formValues['Division'] === 'DIV_RAF' ? 'selected' : ''; ?>>DIV-RAF</option>
                    <option value="DIV_PEC" <?php echo $formValues['Division'] === 'DIV_PEC' ? 'selected' : ''; ?>>DIV-PEC</option>
                    <option value="DIV_DEV" <?php echo $formValues['Division'] === 'DIV_DEV' ? 'selected' : ''; ?>>DIV-DEV</option>
                    <option value="SIEGE_RPC" <?php echo $formValues['Division'] === 'SIEGE_RPC' ? 'selected' : ''; ?>>SIEGE RPC</option>
                </select>
            </div>

            <div class="form-group">
                <label for="Unité">Unité:</label>
                <select id="Unité" name="Unité" required>
                    <option value="" <?php echo $formValues['Unité'] === '' ? 'selected' : ''; ?>>Sélectionner une Unité</option>
                </select>
            </div>

            <div class="form-group">
                <label for="Direction">Direction:</label>
                <select id="Direction" name="Direction" required>
                    <option value="" <?php echo $formValues['Direction'] === '' ? 'selected' : ''; ?>>Sélectionner une direction</option>
                    <option value="ADM" <?php echo $formValues['Direction'] === 'ADM' ? 'selected' : ''; ?>>ADM .DIRECTION ADMINISTRATION ET GESTION SIEGE RPC</option>
                    <option value="DER" <?php echo $formValues['Direction'] === 'DER' ? 'selected' : ''; ?>>DER .DIVISION EXPLOITATION RAFFINAGE</option>
                    <option value="DEP" <?php echo $formValues['Direction'] === 'DEP' ? 'selected' : ''; ?>>DEP .DIRECTION EXPLOITATION PETROCHIMIE</option>
                    <option value="DMO" <?php echo $formValues['Direction'] === 'DMO' ? 'selected' : ''; ?>>DMO .DIVISION METHODES ET OPERATIONS</option>
                    <option value="FIN" <?php echo $formValues['Direction'] === 'FIN' ? 'selected' : ''; ?>>FIN .DIRECTION FINANCES</option>
                    <option value="HSE" <?php echo $formValues['Direction'] === 'HSE' ? 'selected' : ''; ?>>HSE .DIRECTION SANTE, SECURITE ET ENVIRONNEMENT</option>
                    <option value="JUR" <?php echo $formValues['Direction'] === 'JUR' ? 'selected' : ''; ?>>JUR .DIRECTION JURIDIQUE</option>
                    <option value="PEP" <?php echo $formValues['Direction'] === 'PEP' ? 'selected' : ''; ?>>PEP .DIRECTION PLANIFICATION, ETUDES ET PERFORMANCES</option>
                    <option value="RHU" <?php echo $formValues['Direction'] === 'RHU' ? 'selected' : ''; ?>>RHU .DIRECTION RESSOURCES HUMAINES</option>
                    <option value="TI" <?php echo $formValues['Direction'] === 'TI' ? 'selected' : ''; ?>>TI .DIRECTION TECHNOLOGIES DE L'INFORMATION</option>
                </select>
            </div>

            <div class="form-group">
                <label for="Département">Département:</label>
                <select id="Département" name="Département" required>
                    <option value="" <?php echo $formValues['Département'] === '' ? 'selected' : ''; ?>>Sélectionner un Département</option>
                </select>
            </div>
            
            <div class="form-group">
               <label for="mot-de-passe">Mot de Passe:</label>
               <div class="password-container">
                 <input type="password" id="mot-de-passe" name="mot-de-passe" minlength="6" maxlength="10" placeholder="Créer un mot de passe" value="<?php echo $formValues['motdepasse']; ?>" required>
                      <i class="fas fa-eye" onclick="togglePasswordVisibility('mot-de-passe')"></i>
               </div>
               <small class="form-text text-muted">contenir au moins une majuscule, une minuscule, un chiffre et un caractère spécial</small>
            </div>

            <div class="form-group">
                <label for="confirmation-mot-de-passe">Confirmer Mot de Passe:</label>
                <div class="password-container">
                    <input type="password" id="confirmation-mot-de-passe" name="confirmation-mot-de-passe" minlength="6" maxlength="10" placeholder="Confirmer le mot de passe" value="<?php echo $formValues['confirmationmotdepasse']; ?>" required>
                    <i class="fas fa-eye" onclick="togglePasswordVisibility('confirmation-mot-de-passe')"></i>
                </div>
            </div>

            <div class="form-group">
                <label for="email">Adresse Email:</label>
                <input type="email" id="email" name="email" placeholder="exemple@sonatrach.dz" value="<?php echo $formValues['email']; ?>" required>
                <small class="form-text text-muted">L'adresse email doit être au format @sonatrach.dz</small>
            </div>
            <button type="submit">Créer le Compte</button>
        </div>

        <div id="message-container">
            <!-- Message d'alerte -->
            <?php if (!empty($message)): ?>
                <div id="message-alert" class="alert alert-<?php echo $messageType === 'success' ? 'success' : 'danger'; ?>">
                    <?php echo $message; ?>
                </div>
            <?php endif; ?>
        </div>

    </form>
</div>

<script>
    // Fonction pour basculer la visibilité du mot de passe
    function togglePasswordVisibility(inputId) {
        const inputElement = document.getElementById(inputId);
        if (inputElement.type === "password") {
            inputElement.type = "text";
        } else {
            inputElement.type = "password";
        }
    }

   // Mapping des directions et départements
const departmentsByDirection = {
    'PEP': [
        'DEPARTEMENT PLANIFICATION ET REPORTING',
        'DEPARTEMENT ETUDES',
        'DEPARTEMENT PERFORMANCES',
        'DEPARTEMENT ORGANISATION ET PROCEDURES'
    ],
    'FIN': [
        'DEPARTEMENT TRESORERIE',
        'DEPARTEMENT COMPTABILITE ET CENTRALISATION',
        'DEPARTEMENT BUDGET ET CONTROLE BUDGETAIRE'
    ],
    'JUR': [
        'DEPARTEMENT CONTRATS',
        'DEPARTEMENT CONTENTIEUX',
        'DEPARTEMENT ETUDES ANALYSES JURIDIQUES',
        'DEPARTEMENT ASSURANCES ET SUIVI JURIDIQUE DU PATRIMOINE'
    ],
    'RHU': [
        'DEPARTEMENT DEVELOPPEMENT DES RESSOURCES HUMAINES',
        'DEPARTEMENT FORMATION',
        'DEPARTEMENT REGLEMENTATION',
        'DEPARTEMENT RENUMERATION',
        'DEPARTEMENT GESTION DES CADRES SUPERIEURS',
        'DEPARTEMENT GESTION PERSONNEL SIEGE RPC'
    ],
    'TI': [
        'DEPARTEMENT SOLUTIONS METIER',
        'DEPARTEMENT OPERATIONS',
        'DEPARTEMENT SECURITE DES SYSTEMES D\'INFORMATION'
    ],
    'HSE': [
        'DEPARTEMENT SANTE AU TRAVAIL',
        'DEPARTEMENT SECURITE INDUSTRIELLE',
        'DEPARTEMENT MANAGEMENT DE L\'ENVIRONNEMENT',
        'DEPARTEMENT QUAUTE ET CERTIFICATION'
    ],
    'ADM': [
        'DEPARTEMENT MAINTENANCE',
        'DEPARTEMENT MOYENS GENERAUX',
        'DEPARTEMENT RELATIONS PUBLIQUES',
        'DEPARTEMENT PREVENTION ET INTERVENTION'
    ],
    'DER': ['DER'], 
    'DEP': ['DEP'], 
    'DMO': ['DMO']  
};

// Mapping des divisions et unités
const unitesByDivision = {
    'DIV_RAF': ['R1AG', 'RA1K', 'RA2K', 'RA1Z', 'RA1D'],
    'DIV_PEC': ['CP1Z', 'CP2K'],
    'DIV_DEV': ['DEV'], 
    'SIEGE_RPC': ['SIEGE_RPC'] 
};

// Directions sans département modifiable
const directionsWithoutDepartment = ['DER', 'DEP', 'DMO'];

// Fonction pour mettre à jour les unités en fonction de la division sélectionnée
function updateUnites() {
    const divisionSelect = document.getElementById('Division');
    const uniteSelect = document.getElementById('Unité');
    const selectedDivision = divisionSelect.value;
    
    // Vider le select des unités
    uniteSelect.innerHTML = '<option value="">Sélectionner une Unité</option>';
    
    // Si une division est sélectionnée, ajouter les unités correspondantes
    if (selectedDivision && unitesByDivision[selectedDivision]) {
        if (selectedDivision === 'DIV_DEV' || selectedDivision === 'SIEGE_RPC') {
            // Pour DIV_DEV et SIEGE_RPC, auto-sélectionner et verrouiller l'unité
            uniteSelect.disabled = true;
            const uniteName = unitesByDivision[selectedDivision][0];
            const option = document.createElement('option');
            option.value = uniteName;
            option.textContent = uniteName;
            option.selected = true;
            uniteSelect.appendChild(option);
        } else {
            // Pour les autres divisions, activer le champ et ajouter les unités
            uniteSelect.disabled = false;
            unitesByDivision[selectedDivision].forEach(unite => {
                const option = document.createElement('option');
                option.value = unite;
                option.textContent = unite;
                uniteSelect.appendChild(option);
            });
        }
    } else {
        // Si aucune division n'est sélectionnée
        uniteSelect.disabled = false;
    }
}

// Fonction pour mettre à jour les départements en fonction de la direction sélectionnée
function updateDepartments() {
    const directionSelect = document.getElementById('Direction');
    const departmentSelect = document.getElementById('Département');
    const roleSelect = document.getElementById('role');
    const selectedDirection = directionSelect.value;
    const selectedRole = roleSelect.value;

    // Vider le select des départements
    departmentSelect.innerHTML = '<option value="">Sélectionner un Département</option>';

    // Si le rôle est directeur, désactiver le département et laisser vide
    if (selectedRole === 'directeur') {
        departmentSelect.disabled = true;
        departmentSelect.innerHTML = '<option value="">Aucun département</option>';
        return;
    }
    
    // Vérifier si la direction sélectionnée est dans la liste des directions sans département
    if (directionsWithoutDepartment.includes(selectedDirection)) {
        // Si la direction a un département auto-sélectionné, le configurer
        departmentSelect.disabled = true;

        // Ajouter l'option auto-sélectionnée
        const option = document.createElement('option');
        option.value = selectedDirection;
        option.textContent = selectedDirection;
        option.selected = true;
        departmentSelect.appendChild(option);
    } else {
        // Sinon, rendre le champ actif et ajouter les départements disponibles
        departmentSelect.disabled = false;

        // Ajouter les départements selon la direction sélectionnée
        if (selectedDirection && departmentsByDirection[selectedDirection]) {
            departmentsByDirection[selectedDirection].forEach(dept => {
                const option = document.createElement('option');
                option.value = dept;
                option.textContent = dept;
                departmentSelect.appendChild(option);
            });
        }
    }
}

// Ajouter les écouteurs d'événements
document.getElementById('Division').addEventListener('change', updateUnites);
document.getElementById('Direction').addEventListener('change', updateDepartments);
document.getElementById('role').addEventListener('change', updateDepartments);

// Initialiser les unités et départements au chargement de la page
window.addEventListener('DOMContentLoaded', function() {
    updateUnites();
    updateDepartments();

    // Récupérer les précédents choix d'unités et départements
    const savedUnite = "<?php echo $formValues['Unité']; ?>";
    if (savedUnite) {
        const uniteSelect = document.getElementById('Unité');
        for (let i = 0; i < uniteSelect.options.length; i++) {
            if (uniteSelect.options[i].value === savedUnite) {
                uniteSelect.options[i].selected = true;
                break;
            }
        }
    }

    const savedDepartment = "<?php echo $formValues['Département']; ?>";
    if (savedDepartment) {
        const departmentSelect = document.getElementById('Département');
        for (let i = 0; i < departmentSelect.options.length; i++) {
            if (departmentSelect.options[i].value === savedDepartment) {
                departmentSelect.options[i].selected = true;
                break;
            }
        }
    }
});

// Gestion des messages d'alerte
<?php if ($messageType === 'success'): ?>
setTimeout(function() {
    var alertElement = document.getElementById('message-alert');
    if (alertElement) {
        alertElement.style.display = 'none';
        document.getElementById('create-account-form').reset();
    }
}, 2000);
<?php endif; ?>
</script>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>