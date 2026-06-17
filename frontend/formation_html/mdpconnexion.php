<?php
session_start();

if (!isset($_SESSION['username'])) {
    header("Location: login.php");
    exit();
}

// Créer une connexion à la base de données Oracle
$conn = oci_connect("GESFOR", "gesfor123", "localhost:1521/XEPDB1");

// Initialiser les variables d'erreur et les valeurs des champs
$error_old_password = "";
$error_confirm_password = "";
$error_password_complexity = ""; 
$old_password_value = "";
$new_password_value = "";
$confirm_password_value = "";

// Vérifier si le formulaire a été soumis
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $old_password = $_POST['old_password'];
    $new_password = $_POST['new_password'];
    $confirm_password = $_POST['confirm_password'];
    
    // Conserver les valeurs saisies 
    $old_password_value = $old_password;
    $new_password_value = $new_password;
    $confirm_password_value = $confirm_password;
    
    // Vérifier la complexité du mot de passe
    if (!preg_match('/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[!@#$%^&*+(),.?":{}|<>_-])[A-Za-z\d!@#$%^&*+(),.?":{}|<>_-]{6,10}$/', $new_password)) {
        $error_password_complexity = "Le mot de passe doit contenir au moins une majuscule, une minuscule, un chiffre et un caractère spécial";
    } else {
        // Récupérer le mot de passe actuel de l'utilisateur
        $username = $_SESSION['username'];
        $query = "SELECT PASSWORD_AGENT, ROLE_AGENT FROM AGENTUSER WHERE USERNAME_AGENT = :username";

        
        // Préparer la requête
        $stid = oci_parse($conn, $query);
        oci_bind_by_name($stid, ':username', $username);
        
        // Exécuter la requête
        oci_execute($stid);
        
        if ($row = oci_fetch_assoc($stid)) {
            $stored_hash = $row['PASSWORD_AGENT'];
                $_SESSION['role'] = $row['ROLE_AGENT'];

            
            // Vérifier si le mot de passe correspond
            $password_verified = false;
            
            // Vérifier si le mot de passe est haché avec bcrypt
            if (substr($stored_hash, 0, 4) === '$2y$') {
                // C'est un hash bcrypt, utilisons password_verify
                $password_verified = password_verify($old_password, $stored_hash);
            } else {
                // Pour la transition - le mot de passe est encore en texte clair dans la BD
                $password_verified = ($old_password === $stored_hash);
            }
            
            if ($password_verified) {
                if ($new_password == $confirm_password) {
                    // Hacher le nouveau mot de passe
                    $new_hash = password_hash($new_password, PASSWORD_DEFAULT);
                    
                    // Mettre à jour le mot de passe dans la table AGENTUSER et changer FIRST_LOGIN à 'N'
                    $queryupdate = "UPDATE AGENTUSER SET PASSWORD_AGENT = :new_hash, FIRST_LOGIN = 'N' WHERE USERNAME_AGENT = :username";
                    
                    // Préparer la requête
                    $queryupdateresault = oci_parse($conn, $queryupdate);
                    oci_bind_by_name($queryupdateresault, ':new_hash', $new_hash);
                    oci_bind_by_name($queryupdateresault, ':username', $username);
                    
                    // Exécuter la requête
                    oci_execute($queryupdateresault);
                
                    // Redirection en fonction du rôle
                    if ($row['ROLE_AGENT'] == 'admin' ||$row['ROLE_AGENT'] =='service formation' ||$row['ROLE_AGENT'] =='admin formation') {
                        header('Location: acceuil.php');
                    } else {
                        header('Location: catalogue.php');
                    }
                    exit;
                    
                } else {
                    $error_confirm_password = "Les mots de passe ne correspondent pas!";
                }
            } else {
                $error_old_password = "L'ancien mot de passe est incorrect!";
            }
        } else {
            $error_old_password = "Erreur lors de la récupération du mot de passe!";
        }
    }
}

// Fermer la connexion à la base de données
if (isset($stid)) {
    oci_free_statement($stid);
}
if (isset($conn)) {
    oci_close($conn);
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
   <meta charset="utf-8">
   <meta name="viewport" content="width=device-width, initial-scale=1">
   <title>Changer le mot de passe</title>
   
   <!-- Bootstrap CSS -->
   <link href="https://cdn.jsdelivr.net/npm/bootstrap@4.6.2/dist/css/bootstrap.min.css" rel="stylesheet">
   <link rel="stylesheet" href="../formation_css/mdpconnexion.css?v=2">
   <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">
   <link rel="icon" type="image1/x-icon" href="../images/logotrans.png">
 
</head>

<body>
<div class="container">
    <div class="login-container">
        <!-- Partie gauche -->
        <div class="left-side">
            <h2 class="gestion-title">CHANGEMENT DU  <span style="color: orange;"><br> MOT DE PASSE </span></h2>
            <img src="../images/15.svg" alt="Icône mdps">
        </div>

        <!-- Partie droite -->
        <div class="right-side">
            <img src="../images/logotrans.png" alt="Sonatrach Logo">
            
            <form class="login-form" action="<?php echo ($_SERVER["PHP_SELF"]); ?>" method="POST" id="password-form">
                <div class="input-group">
                    <span class="input-group-text"><i class="fa fa-lock"></i></span>
                    <input type="password" name="old_password" id="old_password" class="form-control" placeholder="Ancien mot de passe" minlength="6" maxlength="10" required value="<?php echo ($old_password_value); ?>">
                    <i class="toggle-password fa fa-eye-slash" onclick="togglePasswordVisibility('old_password')"></i>
                </div>
                <?php if (!empty($error_old_password)): ?>
                <div class="error-message" id="error-old-password">
                    <i class="fas fa-exclamation-circle"></i> <?php echo $error_old_password; ?>
                </div>
                <?php endif; ?>

                <div class="input-group">
                    <span class="input-group-text"><i class="fa fa-lock"></i></span>
                    <input type="password" name="new_password" id="new_password" class="form-control" placeholder="Nouveau mot de passe" minlength="6" maxlength="10" required value="<?php echo ($new_password_value); ?>">
                    <i class="toggle-password fa fa-eye-slash" onclick="togglePasswordVisibility('new_password')"></i>
                </div>
                <?php if (!empty($error_password_complexity)): ?>
                <div class="error-message" id="error-password-complexity">
                    <i class="fas fa-exclamation-circle"></i> <?php echo $error_password_complexity; ?>
                </div>
                <?php endif; ?>

                <div class="input-group">
                    <span class="input-group-text"><i class="fa fa-lock"></i></span>
                    <input type="password" name="confirm_password" id="confirm_password" class="form-control" placeholder="Confirmer nouveau mot de passe" minlength="6" maxlength="10" required value="<?php echo ($confirm_password_value); ?>">
                    <i class="toggle-password fa fa-eye-slash" onclick="togglePasswordVisibility('confirm_password')"></i>
                </div>
                <?php if (!empty($error_confirm_password)): ?>
                <div class="error-message" id="error-confirm-password">
                    <i class="fas fa-exclamation-circle"></i> <?php echo $error_confirm_password; ?>
                </div>
                <?php endif; ?>

                <button type="submit" class="btn">Changer le mot de passe</button>
            </form>
        </div>
    </div>
</div>

<script>
// Fonction pour afficher/masquer le mot de passe
function togglePasswordVisibility(inputId) {
    var passwordInput = document.getElementById(inputId);
    var toggleIcon = passwordInput.nextElementSibling;
    
    if (passwordInput.type === "password") {
        passwordInput.type = "text";
        toggleIcon.classList.remove("fa-eye-slash");
        toggleIcon.classList.add("fa-eye");
    } else {
        passwordInput.type = "password";
        toggleIcon.classList.remove("fa-eye");
        toggleIcon.classList.add("fa-eye-slash");
    }
}

// Validation côté client pour la complexité du mot de passe
document.getElementById('password-form').addEventListener('submit', function(event) {
    var newPassword = document.getElementById('new_password').value;
    var passwordRegex = /^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[!@#$%^&*+(),.?":{}|<>_-])[A-Za-z\d!@#$%^&*+(),.?":{}|<>_-]{6,10}$/;
    
    if (!passwordRegex.test(newPassword)) {
        // Le formulaire sera quand même soumis et l'erreur sera gérée côté serveur
        // Cette validation côté client est juste une couche supplémentaire
    }
});

</script>

</body>
</html>