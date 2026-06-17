
<?php

session_start();

if (!isset($_SESSION['username'])) {
    header("Location: login.php");
    exit();}
	
	$role = isset($_SESSION['role']) ? strtolower($_SESSION['role']) : '';

    ?>
<?php
// Créer une connexion à la base de données Oracle
$conn = oci_connect("GESFOR", "gesfor123", "localhost:1521/XEPDB1");
// Set the username as client identifier
if (isset($_SESSION['username'])) {
    // Use DBMS_SESSION.SET_IDENTIFIER to set the client identifier
    $stmt = oci_parse($conn, "BEGIN DBMS_SESSION.SET_IDENTIFIER(:username); END;");
    oci_bind_by_name($stmt, ":username", $_SESSION['username']);
    oci_execute($stmt);
    oci_free_statement($stmt);
}


$query = "SELECT 
    au.ID_AGENT,
    au.USERNAME_AGENT,
    au.PASSWORD_AGENT,
    au.EMAIL,
    au.ROLE_AGENT,
    au.ETAT,
    TO_CHAR(au.DATE_CREATION, 'DD/MM/YYYY HH24:MI:SS') AS DATE_CREATION,
    d.NOM AS DIRECTION, 
    au.DIVISION,
    dep.NOM AS DEPARTEMENT,
    u.NOM AS UNITE
FROM AGENTUSER au
LEFT JOIN PFE_DIRECTION d ON au.DIRECTION = d.ID
LEFT JOIN PFE_DEPARTEMENT dep ON au.DEPARTEMENT = dep.ID
LEFT JOIN PFE_UNITE u ON au.UNITE = u.ID
ORDER BY au.DATE_CREATION DESC";


// Préparer la requête
$stid = oci_parse($conn, $query);


// Exécuter la requête
oci_execute($stid); 


?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons/font/bootstrap-icons.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

    <link rel="stylesheet" href="../formation_css/css/bootstrap.css">
    <link rel="stylesheet" href="../formation_css/popupmodifieruser.css"> 
    
    <link rel="stylesheet" href="../formation_css/navbar.css">
    <link rel="icon" type="logotrans/x-icon" href="../images/logotrans.png">
    <link rel="stylesheet" href="../formation_css/utilisateur.css">
    <script src="https://kit.fontawesome.com/96dcb489df.js" crossorigin="anonymous"></script>

    <title>Gestion des utilisateurs</title>
      
</head>
<body>


<!----------------------------------navbar------------------------------------->

 <?php include 'navbar.php'; ?>

  

<!------------------table user------------------------------>  

<div class="titre">
 <h2> <span class="fas fa-users-cog me-2"></span>Gestion des comptes </h2>
</div>
<header class="entete-page" style="margin-right:3% ;">
    <div class="d-flex justify-content-between align-items-center">
        <input type="text" id="recherche" class="filter-input form-control w-50" placeholder="🔍 Rechercher par username, direction, unité ,département ou rôle...">
       
       
        <a href="creer-compte.php" class="btn btn-warning">
            <i class="bi bi-plus-lg"></i> Créer un compte 
        </a>
    </div>
</header>

<main>
    <div class="contenu-table">
<div class="card shadow-lg mt-4"> 
<table class="table table-striped text-center table-bordered">
                <thead>
                    <tr>
                      
                        <th>Username</th> 
                        <th>Mot de passe</th>
                        <th>Email</th>
                        <th>Division</th>
                        <th>Unité</th>
                        <th>Direction</th>
                        <th>Département</th>
                        <th>Rôle</th>
                        <th>Etat</th>
                        <th>Date de création</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody class="table-hover">

                   <?php 
                     
                    while (($row = oci_fetch_assoc($stid)) != false) {
                        echo "<tr>";
                        echo "<td>" . $row['USERNAME_AGENT'] . "</td>";
                        echo "<td><span class='password-mask'>••••••••</span></td>";
                        echo "<td>" . $row['EMAIL'] . "</td>";
                        echo "<td>" . $row['DIVISION'] . "</td>";
                        echo "<td>" . htmlspecialchars($row['UNITE']) . "</td>";
                        echo "<td>" . htmlspecialchars($row['DIRECTION']) . "</td>";
                        echo "<td>" . htmlspecialchars($row['DEPARTEMENT']) . "</td>";
                        echo "<td>" . $row['ROLE_AGENT'] . "</td>";

                        if($row['ETAT'] == 0){
                            echo "<td><a href='changer_etat.php?id=" . $row['ID_AGENT'] ."&etat=" . $row['ETAT'] . "'><span class='badge bg-danger'>Inactif</span></a></td>";
                        } else {
                            echo "<td><a href='changer_etat.php?id=" . $row['ID_AGENT'] . "&etat=" . $row['ETAT'] . "'><span class='badge bg-success'>Actif</span></a></td>";
                        }

                        echo "<td>" . $row['DATE_CREATION']. "</td>";
                        echo "<td>
    <a class='btn-gris' onclick='openPopup(\"" . $row['ID_AGENT'] . "\", \"" . $row['EMAIL'] . "\", \"" . $row['ROLE_AGENT'] . "\", \"" . $row['DIVISION'] . "\", \"" . $row['UNITE'] . "\")'>
        <i class='fas fa-edit'></i>
    </a>
    <a class='btn-gris' href='supprimeruser.php?id=" . $row['ID_AGENT'] . "' onclick='return Alertdesupprission()'>
        <i class='fas fa-trash'></i>
    </a>
</td>";
                        echo "</tr>";
                     }


                    ?>
                 
            
          
                   
                </tbody>
            </table>
        </div>
    </div>
</main>

  <!-------------------------- Popup Modifier user ---------------->  
<div id="popup" class="modal">   
  <div class="modal-content">     
    <a href="#" class="close" onclick="closePopup()">&times;</a>     
    <form action="edituser.php" method="POST">              
      <h2 style="font-size: 25px; font-weight: bold;">Modification du compte utilisateur</h2>         
      
      <input type="hidden" id="popup_iduser" name="iduser" value="">              
      
      <div class="row">
        <div class="col-md-12 mb-3">         
          <label for="popup_email">Email</label>         
          <input type="email" id="popup_email" name="email" value="" class="form-control" >       
        </div>
      </div>
        
      <div class="row">
        <div class="col-md-12 mb-3">         
          <label for="popup_role">ROLE</label>         
          <select name="role" id="popup_role" class="form-control">           
            <option value="admin">admin</option>           
            <option value="directeur">directeur</option>           
            <option value="chef departement">Chef département</option>           
            <option value="service formation">Service formation</option>           
            <option value="admin formation">admin formation</option>         
          </select>       
        </div>
      </div>              
      
      <div class="row">
        <div class="col-md-12 mb-3">         
          <label for="popup_division">DIVISION</label>         
          <select name="division" id="popup_division" class="form-control">           
            <?php           
            $query_divisions = "SELECT ID, NOM FROM PFE_DIVISION ORDER BY NOM";           
            $stid_divisions = oci_parse($conn, $query_divisions);           
            oci_execute($stid_divisions);                      
            while ($division = oci_fetch_assoc($stid_divisions)) {               
              echo "<option value='" . $division['ID'] . "'>" . $division['NOM'] . "</option>";           
            }           
            ?>         
          </select>       
        </div>
      </div>              
      
      <div class="row">
        <div class="col-md-12 mb-3">         
          <label for="popup_unite">UNITE</label>         
          <select name="unite" id="popup_unite" class="form-control">           
            <?php           
            $query_unites = "SELECT ID, NOM FROM PFE_UNITE ORDER BY NOM";           
            $stid_unites = oci_parse($conn, $query_unites);           
            oci_execute($stid_unites);                      
            while ($unite = oci_fetch_assoc($stid_unites)) {               
              echo "<option value='" . $unite['ID'] . "'>" . $unite['NOM'] . "</option>";           
            }           
            ?>         
          </select>       
        </div>
      </div>              
      
      <button type="submit" class="btn btn-primary">Modifier</button>
       <a href="utilisateur.php" class="btn btn-secondary">Annuler</a> 
    </form>   
  </div> 
</div>
<?php
// Fermer la connexion à la base de données
oci_free_statement($stid);
oci_close($conn);
?>
<!-- Popup de notification de succès de modification d'un compte utilisateur  -->
<div id="successPopup" class="popup-notification">
  <div class="icon">✔️</div>
  <div id="popupMessage">Succès de modification du compte de l'utilisateur :</div>
</div>

<script>
document.addEventListener("DOMContentLoaded", function () {
    const searchInput = document.getElementById("recherche");
    const tableRows = document.querySelectorAll("tbody tr");

    searchInput.addEventListener("input", function () {
        const searchText = searchInput.value.trim().toLowerCase();

        tableRows.forEach(row => {
            const usernameCell = row.children[0].textContent.toLowerCase();     // Username
            const division = row.children[3].textContent.toLowerCase();         // divison

            const uniteCell = row.children[4].textContent.toLowerCase();        // Unité
            const directionCell = row.children[5].textContent.toLowerCase();    // Direction
            const departementCell = row.children[6].textContent.toLowerCase();  // Département
            const roleCell = row.children[7].textContent.toLowerCase();         // Rôle


            // Si une des cellules contient le texte recherché, afficher la ligne
            if (
                usernameCell.includes(searchText) || 
                division.includes(searchText) || 

                uniteCell.includes(searchText) || 
                directionCell.includes(searchText) || 
                departementCell.includes(searchText) || 
                roleCell.includes(searchText)
            ) {
                row.style.display = "";
            } else {
                row.style.display = "none";
            }
        });
    });
});


function Alertdesupprission() {
    return confirm("Est-ce que vous voulez vraiment supprimer ce compte ?");
}


        function openPopup(id, email, role, division, unite) {
    document.getElementById("popup").style.display = "flex";
    document.getElementById("popup_iduser").value = id;
    document.getElementById("popup_email").value = email;
    
    // Sélectionner le bon rôle
//     Il récupère l'élément <select> via son ID popup_role.

// Il parcourt toutes les <option> à l’intérieur de ce <select>.

// Il compare la valeur (option.value) avec la valeur du rôle envoyée à openPopup(...).

// Si c’est égal, il met cette option en selected, ce qui la rend visible dans l’interface utilisateur
    const roleSelect = document.getElementById("popup_role");
    for (let i = 0; i < roleSelect.options.length; i++) {
        if (roleSelect.options[i].value === role) {
            roleSelect.options[i].selected = true;
            break;
        }
    }
    
    // Pour division et unite, vous devez comparer le texte affiché et non la valeur
    const divisionSelect = document.getElementById("popup_division");
    for (let i = 0; i < divisionSelect.options.length; i++) {
        if (divisionSelect.options[i].text === division) {
            divisionSelect.options[i].selected = true;
            break;
        }
    }
    
    const uniteSelect = document.getElementById("popup_unite");
    for (let i = 0; i < uniteSelect.options.length; i++) {
        if (uniteSelect.options[i].text === unite) {
            uniteSelect.options[i].selected = true;
            break;
        }
    }

    
}
function closePopup() {
      document.getElementById("popup").style.display = "none";
    }

</script>

<script>
  console.log("🚀 Page chargée, URL =", window.location.href);
  const paramsTest = new URLSearchParams(window.location.search);
  console.log("🔍 Param success détecté =", paramsTest.get("success"));
</script>

<!-- ===== Nouveau script de popup de succès ===== -->
<script>
  // Dès que la page est prête
  window.addEventListener("DOMContentLoaded", () => {
    // On lit l'URL
    const params = new URLSearchParams(window.location.search);
    const action = params.get("success");  // modif ou supp

    if (action === "modif") {
      showSuccessPopup("Modification avec succès !");
    } else if (action === "supp") {
      showSuccessPopup("Suppression avec succès !");
    }
  });

  // Fonction d’affichage du popup vert
  function showSuccessPopup(message) {
    const popup = document.getElementById("successPopup");
    const msgSpan = document.getElementById("popupMessage");
    if (!popup || !msgSpan) return;  // sécurite

    msgSpan.textContent = message;
    popup.style.display = "block";

    // On cache après 3 s
    setTimeout(() => {
      popup.style.display = "none";
      // On peut aussi supprimer le paramètre de l'URL pour éviter que ça réapparaisse au reload
      history.replaceState(null, '', window.location.pathname);
    }, 2000);
  }
</script>

<!-- le script js pour le popup de notification de supprission avec succes -->
 <script>
  window.addEventListener("DOMContentLoaded", () => {
    const params = new URLSearchParams(window.location.search);
    if (params.get("success") === "supp") {
      const popup = document.getElementById("successPopup");
      const msg   = document.getElementById("popupMessage");
      msg.textContent = "Suppression avec succès !";
      popup.style.display = "block";
      setTimeout(() => {
        popup.style.display = "none";
        // Pour éviter de le revoir après F5 :
        history.replaceState(null, "", window.location.pathname);
      }, 3000);
    }
  });
</script>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="../formation_js/iconnavbar.js"> </script>
</body>
</html>