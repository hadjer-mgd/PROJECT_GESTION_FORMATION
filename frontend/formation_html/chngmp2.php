<?php

session_start();
if (!isset($_SESSION['username'])) {
    header("Location: login.php");
    exit();
}


// Récupérer les valeurs du formulaire depuis la session s'il y a eu une erreur
$oldpassword = isset($_SESSION['oldpassword']) ? $_SESSION['oldpassword'] : '';
$newpassword = isset($_SESSION['newpassword']) ? $_SESSION['newpassword'] : '';
$confirmpassword = isset($_SESSION['confirmpassword']) ? $_SESSION['confirmpassword'] : '';

// Nettoyer les variables de session pour le formulaire
unset($_SESSION['oldpassword']);
unset($_SESSION['newpassword']);
unset($_SESSION['confirmpassword']);

// Ne pas nettoyer les messages d'erreur/succès ici pour qu'ils soient affichés

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    try {
        // Connexion à la base de données avec gestion d'erreur
        $conn = oci_connect("GESFOR", "gesfor123", "localhost:1521/XEPDB1");
        if (!$conn) {
            $e = oci_error();
            throw new Exception("Erreur de connexion à la base de données: " . $e['message']);
        }

        $oldpassword = $_POST['oldpassword']; 
        $newpassword = $_POST['newpassword'];
        $confirmpassword = $_POST['confirmpassword'];

        // Vérifier la complexité du mot de passe
        if (!preg_match('/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[!@#$%^&*+(),.?":{}|<>_-])[A-Za-z\d!@#$%^&*+(),.?":{}|<>_-]{6,10}$/', $newpassword)) {
            $_SESSION['error_message_complexite'] = "Le mot de passe doit contenir au moins une majuscule, une minuscule, un chiffre et un caractère spécial";
            // Conserver les valeurs
            $_SESSION['oldpassword'] = $oldpassword;
            $_SESSION['newpassword'] = $newpassword;
            $_SESSION['confirmpassword'] = $confirmpassword;
            header('location: chngmp2.php');
            exit();
        }

        // Préparer la requête SQL
        $queryselect = "SELECT PASSWORD_AGENT FROM AGENTUSER WHERE USERNAME_AGENT=:username";
        $stid = oci_parse($conn, $queryselect);
        oci_bind_by_name($stid, ":username", $_SESSION['username']);
        
        // Exécuter la requête avec gestion d'erreur
        $result = oci_execute($stid);
        if (!$result) {
            $e = oci_error($stid);
            throw new Exception("Erreur lors de la vérification du mot de passe: " . $e['message']);
        }

        $row = oci_fetch_assoc($stid);
        
        // Vérifier si le mot de passe actuel est correct
        // Vérification du mot de passe stocké - peut être déjà hashé ou en texte brut
        $passwordValid = false;
        if ($row) {
            // Essayer d'abord la vérification directe (pour les mots de passe non hashés existants)
            if ($row['PASSWORD_AGENT'] == $oldpassword) {
                $passwordValid = true;
            } 
            // Puis essayer la vérification avec password_verify (pour les mots de passe hashés)
            elseif (password_verify($oldpassword, $row['PASSWORD_AGENT'])) {
                $passwordValid = true;
            }
        }
        
        if ($passwordValid) {
            if ($newpassword == $confirmpassword) {
                // Hasher le nouveau mot de passe
                $hashedPassword = password_hash($newpassword, PASSWORD_DEFAULT);
                
                // Mettre à jour le mot de passe dans AGENTUSER et modifier FIRST_LOGIN à 'N'
                $query = "UPDATE AGENTUSER SET PASSWORD_AGENT=:newpassword, FIRST_LOGIN='N' WHERE USERNAME_AGENT=:username";
                $stid = oci_parse($conn, $query);
                oci_bind_by_name($stid, ":newpassword", $hashedPassword);
                oci_bind_by_name($stid, ":username", $_SESSION['username']);
                
                $result = oci_execute($stid);
                if (!$result) {
                    $e = oci_error($stid);
                    throw new Exception("Erreur lors de la mise à jour du mot de passe: " . $e['message']);
                }

                // Libérer les ressources
                oci_free_statement($stid);
                oci_close($conn);
                
                // Redirection avec des champs vides
                header('location: login.php');
                exit();
            } else {
                $_SESSION['error_message_chanpassbleuconfi'] = "Les mots de passe ne correspondent pas!";
                // Conserver les valeurs
                $_SESSION['oldpassword'] = $oldpassword;
                $_SESSION['newpassword'] = $newpassword;
                $_SESSION['confirmpassword'] = $confirmpassword;
                header('location: chngmp2.php');
                exit();
            }
        } else {
            $_SESSION['error_message_chanpassbleu'] = "L'ancien mot de passe est incorrect";
            // Conserver les valeurs
            $_SESSION['oldpassword'] = $oldpassword;
            $_SESSION['newpassword'] = $newpassword;
            $_SESSION['confirmpassword'] = $confirmpassword;
            header('location: chngmp2.php');
            exit();
        }

        // Fermer la connexion à la base de données
        oci_free_statement($stid);
        oci_close($conn);
        
    } catch (Exception $e) {
        // Gérer les exceptions
        $_SESSION['error_message_general'] = "Erreur: " . $e->getMessage();
        // Conserver les valeurs
        $_SESSION['oldpassword'] = $oldpassword;
        $_SESSION['newpassword'] = $newpassword;
        $_SESSION['confirmpassword'] = $confirmpassword;
        header('location: chngmp2.php');
        exit();
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Changer le mot de passe</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">    
    <link rel="stylesheet" href="../formation_css/navbar.css">
    <link rel="stylesheet" href="../formation_css/chngmp2.css?v=2">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

    <script src="https://kit.fontawesome.com/96dcb489df.js" crossorigin="anonymous"></script>
    <link rel="icon" type="logotrans/x-icon" href="../images/logotrans.png">

</head>
<body>
<!----------------------------------navbar------------------------------------->
      <?php include 'navbar.php'; ?>


    <!------------------------changer mdp----------------------------------------->
     <div class="titre"> 
        <h2><span class="fas fa-key me-2"></span>Changer le mot de passe</h2>
    </div>
    <div class="container">
        
        
        <!-- Message d'erreur général -->
        <?php if(isset($_SESSION['error_message_general'])): ?>
        <div class="alert alert-danger mb-4 text-center">
            <i class="fas fa-exclamation-triangle"></i> <?php echo $_SESSION['error_message_general']; ?>
        </div>
        <?php unset($_SESSION['error_message_general']); ?>
        <?php endif; ?>
       
        <form id="change-password-form" action="chngmp2.php" method="post">
            <div class="mb-4">
                <label class="form-label">Ancien mot de passe</label>
                <div class="input-group">
                    <span class="input-group-text"><i class="fas fa-lock"></i></span>
                    <input type="password" id="ancien-mot-de-passe" name="oldpassword" class="form-control" placeholder="Entrez votre ancien mot de passe" minlength="5" maxlength="10" required value="<?php echo htmlspecialchars($oldpassword); ?>">
                    <span class="password-toggle" data-target="ancien-mot-de-passe">
                        <i class="fas fa-eye-slash"></i>
                    </span>
                </div>
              
                <!-- Message d'erreur  -->
                <?php if(isset($_SESSION['error_message_chanpassbleu'])): ?>
                <div>
                    <div class="error-message">
                        <i class="fas fa-exclamation-circle"></i> <?php echo $_SESSION['error_message_chanpassbleu']; ?>
                    </div>
                </div>
                <?php unset($_SESSION['error_message_chanpassbleu']); ?>
                <?php endif; ?>
            </div>

            <div class="mb-4">
                <label class="form-label">Nouveau mot de passe</label>
                <div class="input-group">
                    <span class="input-group-text"><i class="fas fa-lock"></i></span>
                    <input type="password" id="nouveau-mot-de-passe" name="newpassword" class="form-control" placeholder="Entrez votre nouveau mot de passe" minlength="6" maxlength="10" required value="<?php echo htmlspecialchars($newpassword); ?>">
                    <span class="password-toggle" data-target="nouveau-mot-de-passe">
                        <i class="fas fa-eye-slash"></i>
                    </span>
                </div>
                
                <?php if(isset($_SESSION['error_message_complexite'])): ?>
                <div>
                    <div class="error-message">
                        <i class="fas fa-exclamation-circle"></i> <?php echo $_SESSION['error_message_complexite']; ?>
                    </div>
                </div>
                <?php unset($_SESSION['error_message_complexite']); ?>
                <?php endif; ?>
            </div>    

            <div class="mb-4">
                <label class="form-label">Confirmer le mot de passe</label>
                <div class="input-group">
                    <span class="input-group-text"><i class="fas fa-lock"></i></span>
                    <input type="password" id="confirmer-mot-de-passe" name="confirmpassword" class="form-control" placeholder="Confirmez votre nouveau mot de passe" minlength="5" maxlength="10" required value="<?php echo htmlspecialchars($confirmpassword); ?>">
                    <span class="password-toggle" data-target="confirmer-mot-de-passe">
                        <i class="fas fa-eye-slash"></i>
                    </span>
                </div>
    
                <?php if(isset($_SESSION['error_message_chanpassbleuconfi'])): ?>
                <div>
                    <div class="error-message">
                        <i class="fas fa-exclamation-circle"></i> <?php echo $_SESSION['error_message_chanpassbleuconfi']; ?>
                    </div>
                </div>
                <?php unset($_SESSION['error_message_chanpassbleuconfi']); ?>
                <?php endif; ?>
            </div>

            
        <!-- Message de succès -->
        <?php if(isset($_SESSION['success_message'])): ?>
        <div class="alert alert-success mb-4 text-center">
            <i class="fas fa-check-circle"></i> <?php echo $_SESSION['success_message']; ?>
        </div>
        <?php unset($_SESSION['success_message']); ?>
        <?php endif; ?>

            <button type="submit" class="btn btn-primar w-100" id="submit-btn">Changer le mot de passe</button>
        </form>
    </div>

<script>
// Password toggle functionality
document.querySelectorAll('.password-toggle').forEach(toggle => {
    toggle.addEventListener('click', function() {
        const targetId = this.getAttribute('data-target');
        const passwordInput = document.getElementById(targetId);
        const eyeIcon = this.querySelector('i');
        
        if (passwordInput.type === 'password') {
            passwordInput.type = 'text';
            eyeIcon.classList.remove('fa-eye-slash');
            eyeIcon.classList.add('fa-eye');
        } else {
            passwordInput.type = 'password';
            eyeIcon.classList.remove('fa-eye');
            eyeIcon.classList.add('fa-eye-slash');
        }
    });
});

// Faire disparaître le message de succès après 5 secondes
document.addEventListener('DOMContentLoaded', function() {
    const alertSuccess = document.querySelector('.alert-success');
    if (alertSuccess) {
        setTimeout(function() {
            alertSuccess.style.transition = 'opacity 1s';
            alertSuccess.style.opacity = '0';
            setTimeout(function() {
                alertSuccess.style.display = 'none';
            }, 1000);
        }, 5000);
    }
});
</script>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="../formation_js/iconnavbar.js"> </script>    
</body>
</html>