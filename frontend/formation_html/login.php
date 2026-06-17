<?php
session_start();

// Connexion à la base Oracle
function connectDb() {
    return oci_connect("GESFOR", "gesfor123", "localhost:1521/XEPDB1");
}

function getMainPeriod($role) {
    $conn = connectDb();
    $currentYear = date("Y");

    $query = "SELECT DATE_DEBUT, DATE_FIN 
              FROM PFE_PERIOD 
              WHERE EXERCICE = :exercice AND ROLE = :role";
    
    $stid = oci_parse($conn, $query);
    oci_bind_by_name($stid, ':exercice', $currentYear);
    oci_bind_by_name($stid, ':role', $role);
    oci_execute($stid);

    $period = null;
    if ($row = oci_fetch_assoc($stid)) {
        $period = [
            'DATE_DEBUT' => $row['DATE_DEBUT'],
            'DATE_FIN' => $row['DATE_FIN']
        ];
    }

    oci_free_statement($stid);
    oci_close($conn);
    return $period;
}

function getAdditionalPeriod($role) {
    $conn = connectDb();
    $currentYear = date("Y");

    $query = "SELECT ADD_DAYS, AD_DEB, AD_FIN 
              FROM PFE_PERIOD 
              WHERE EXERCICE = :exercice AND ROLE = :role";
    
    $stid = oci_parse($conn, $query);
    oci_bind_by_name($stid, ':exercice', $currentYear);
    oci_bind_by_name($stid, ':role', $role);
    oci_execute($stid);

    $additionalPeriod = null;
    if ($row = oci_fetch_assoc($stid)) {
        // Vérifier si les jours additionnels sont activés
        if (isset($row['ADD_DAYS']) && $row['ADD_DAYS'] == 1 && 
            isset($row['AD_DEB']) && isset($row['AD_FIN'])) {
            
            $additionalPeriod = [
                'AD_DEB' => $row['AD_DEB'],
                'AD_FIN' => $row['AD_FIN']
            ];
        }
    }

    oci_free_statement($stid);
    oci_close($conn);
    return $additionalPeriod;
}

function isCurrentDateInPeriod($dateDebut, $dateFin) {
    if (!$dateDebut || !$dateFin) {
        return false;
    }
    
    $currentDate = date("Y-m-d");
    $current = new DateTime($currentDate);
    $start = new DateTime($dateDebut);
    $end = new DateTime($dateFin);

    return ($current >= $start && $current <= $end);
}

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    // Connexion à la base de données Oracle
    $conn = oci_connect("GESFOR", "gesfor123", "localhost:1521/XEPDB1");

    // Vérification de la connexion
    if (!$conn) {
        $e = oci_error();
        die("Connexion échouée : " . $e['message']);
    }

    $username = $_POST['username'];
    $password = $_POST['password']; 

    // ÉTAPE 1: Vérifier si l'utilisateur existe
    $query = "SELECT USERNAME_AGENT, PASSWORD_AGENT, EMAIL, ROLE_AGENT, ETAT, FIRST_LOGIN, UNITE FROM AGENTUSER WHERE USERNAME_AGENT = :username";
    $stid = oci_parse($conn, $query);
    oci_bind_by_name($stid, ':username', $username);
    oci_execute($stid);

    if ($row = oci_fetch_assoc($stid)) {
        // ÉTAPE 2: Vérifier le mot de passe
        $stored_hash = $row['PASSWORD_AGENT'];
        $passwordValid = false;
        
        if (substr($stored_hash, 0, 4) === '$2y$') {
            // Hash bcrypt
            $passwordValid = password_verify($password, $stored_hash);
        } else {
            // Mot de passe en texte clair
            $passwordValid = ($password === $stored_hash);
            
            if ($passwordValid) {
                // Hasher le mot de passe et le mettre à jour
                $new_hash = password_hash($password, PASSWORD_DEFAULT);
                $update_query = "UPDATE AGENTUSER SET PASSWORD_AGENT = :new_hash WHERE USERNAME_AGENT = :username";
                $update_stmt = oci_parse($conn, $update_query);
                oci_bind_by_name($update_stmt, ':new_hash', $new_hash);
                oci_bind_by_name($update_stmt, ':username', $username);
                oci_execute($update_stmt);
                oci_free_statement($update_stmt);
            }
        }
        
        if ($passwordValid) {
            $userRole = $row['ROLE_AGENT'];
            
            // ÉTAPE 3: Vérifier la période pour directeur et chef departement
            if ($userRole == 'directeur' || $userRole == 'chef departement') {
                $periodValid = false;
                
                // Vérifier la période principale d'abord
                $mainPeriod = getMainPeriod($userRole);
                
                if ($mainPeriod && isCurrentDateInPeriod($mainPeriod['DATE_DEBUT'], $mainPeriod['DATE_FIN'])) {
                    $periodValid = true; // Période principale valide
                } else {
                    // Si période principale non valide, vérifier période additionnelle
                    $additionalPeriod = getAdditionalPeriod($userRole);
                    
                    if ($additionalPeriod && isCurrentDateInPeriod($additionalPeriod['AD_DEB'], $additionalPeriod['AD_FIN'])) {
                        $periodValid = true; // Période additionnelle valide
                    }
                }
                
                // Si aucune période n'est valide, arrêter ici
                if (!$periodValid) {
                    $_SESSION['error_message'] = "La période de formation n'est pas encore ouverte ou est déjà fermée.";
                    oci_free_statement($stid);
                    oci_close($conn);
                    header('Location: login.php');
                    exit;
                }
            }
            
            // ÉTAPE 4: Continuer avec les autres vérifications
            $etat = $row['ETAT'];
            $first_login = $row['FIRST_LOGIN'];
            
            // Vérifier si l'utilisateur est actif  
            if ($etat == 1) {
                // Configurer la session
                $_SESSION['username'] = $row['USERNAME_AGENT']; 
                $_SESSION['EMAIL'] = $row['EMAIL']; 
                $_SESSION['role'] = $userRole;
                $_SESSION['unite'] = $row['UNITE'];
                
                // Vérifier si c'est la première connexion
                if ($first_login == 'O') {
                    header('Location: mdpconnexion.php');
                    exit;
                } else {
                    // Redirection en fonction du rôle
                    if ($userRole == 'admin' || $userRole == 'service formation' || $userRole == 'admin formation') {
                        header('Location: acceuil.php');
                    } else {
                        header('Location: catalogue.php');
                    }
                    exit;
                }
            } else {
                $_SESSION['error_message'] = "Votre compte est désactivé, veuillez contacter l'administrateur";
            }
        } else {
            $_SESSION['error_message'] = "Mot de passe incorrect!";
        }
    } else {
        $_SESSION['error_message'] = "Nom d'utilisateur inexistant!";
    }

    oci_free_statement($stid);
    oci_close($conn);
}
?>

<!DOCTYPE html>
<head>
   <meta charset="utf-8">
   <meta name="viewport" content="width=device-width, initial-scale=1">
   <title>connexion</title>  
   <link href="https://cdn.jsdelivr.net/npm/bootstrap@4.6.2/dist/css/bootstrap.min.css" rel="stylesheet">
   <link rel="stylesheet" href="../formation_css/login.css?v=2">
   <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">
   <link rel="icon" type="image1/x-icon" href="../images/logotrans.png">
</head>

<body>
<div class="container">
    <div class="login-container">
        <!-- Partie gauche -->
        <div class="left-side">
            <h2 class="gestion-title">GESTION DES <span style="color: orange;"><BR> FORMATION </span> <br></h2>
            <img src="../images/true.svg" alt="Icône Courrier">
        </div>

        <!-- Partie droite -->
        <div class="right-side">
            <img src="../images/logotrans.png" alt="Sonatrach Logo">
            
            <form action="login.php" method="POST" class="login-form" onsubmit="return validateform()">
                <div class="input-group">
                    <span class="input-group-text"><i class="fa fa-user"></i></span>
                    <input type="text" name="username" id="username" class="form-control" placeholder="Username" value="<?php echo isset($_POST['username']) ? htmlspecialchars($_POST['username']) : ''; ?>">
                </div>
                <div id="errorname"></div>

                <div class="input-group">
                 <span class="input-group-text"><i class="fa fa-lock"></i></span>
                 <input type="password" name="password" id="password" class="form-control" placeholder="Mot de Passe" value="<?php echo isset($_POST['password']) ? htmlspecialchars($_POST['password']) : ''; ?>">
                 <span class="input-group-text password-toggle" onclick="togglePasswordVisibility()">
                    <i class="fa fa-eye" id="togglePassword"></i>
                 </span>
                 <div id="password-strength"></div>
                </div>

                <div id="errormdps"></div>
                
              <!---  <div class="forgot-password">
                    <a href="reset_password.php">Mot de passe oublié?</a>
                </div> --->
    
                <!-- Message d'erreur -->
                <?php if(isset($_SESSION['error_message'])): ?>
                <div id="error-container">
                    <div id="login-error" >
                        <i class="fas fa-exclamation-circle"></i> <?php echo $_SESSION['error_message']; ?>
                    </div>
                </div>
                <?php unset($_SESSION['error_message']); ?>
                <?php endif; ?>

                <button type="submit" class="btn" id="submit">Se connecter</button>
            </form>
        </div>
    </div>
</div>

<script> 
function togglePasswordVisibility() {
    const passwordInput = document.getElementById('password');
    const toggleIcon = document.getElementById('togglePassword');
    
    if (passwordInput.type === 'password') {
        passwordInput.type = 'text';
        toggleIcon.className = 'fa fa-eye-slash';
    } else {
        passwordInput.type = 'password';
        toggleIcon.className = 'fa fa-eye';
    }
}

document.addEventListener('DOMContentLoaded', function() {
    if (performance.navigation && performance.navigation.type === 1) {
        var errorContainer = document.getElementById('error-container');
        if (errorContainer) {
            errorContainer.style.display = 'none';
        }
    }
});

window.addEventListener('pageshow', function(event) {
    if (event.persisted || (window.performance && window.performance.navigation.type === 1)) {
        document.getElementById('username').value = '';
        document.getElementById('password').value = '';
        
        var errorContainer = document.getElementById('error-container');
        if (errorContainer) {
            errorContainer.style.display = 'none';
        }
    }
});
</script>

<script src="../formation_js/login.js"></script>
</body>
</html>