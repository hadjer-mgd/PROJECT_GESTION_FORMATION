<?php

session_start();

if (!isset($_SESSION['username'])) {
    header("Location: login.php");
    exit();}

$role = isset($_SESSION['role']) ? strtolower($_SESSION['role']) : '';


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

// Requête SQL mise à jour
$sql = "
SELECT
    au.ID_AUDIT,
    TO_CHAR(au.DATE_HEURE, 'DD-MM-YYYY HH24:MI:SS') AS DATE_HEURE,
    au.ACTION,
    au.USERNAME,
    au.NOM_PC,
    au.DETAILS,
    au.DIRECTION, -- déjà nom
    NVL(pu.NOM, 'Non spécifié') AS NOM_UNITE,
    NVL(pde.NOM, 'Non spécifié') AS NOM_DEPARTEMENT,
    au.DIVISION
FROM AUDIT_USER au
LEFT JOIN PFE_UNITE pu ON TO_CHAR(pu.ID) = au.UNITE
LEFT JOIN PFE_DEPARTEMENT pde ON TO_CHAR(pde.ID) = au.DEPARTEMENT
ORDER BY au.DATE_HEURE DESC
";


$stid = oci_parse($conn, $sql);
oci_execute($stid);


?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">
    <link rel="stylesheet" href="../formation_css/css/bootstrap.css">
    <link rel="stylesheet" href="../formation_css/navbar.css">
<link rel="stylesheet" href="../formation_css/audit.css?v=1">
    <script src="https://kit.fontawesome.com/96dcb489df.js" crossorigin="anonymous"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    
    <title>Audit</title>  
    <link rel="icon" type="logotrans/x-icon" href="../images/logotrans.png">
</head>
<body>

   
<!----------------------------------navbar------------------------------------->
<?php include 'navbar.php'; ?>


    
    <div class="titre"> 
        <h2><span class="fas fa-history me-2"></span>Historique des Utilisateurs</h2>
      </div>

    <header class="entete-page">
        <div class="d-flex justify-content-between align-items-center">
            <input type="text" id="recherche" class="filter-input form-control w-50" placeholder="🔍 Rechercher par action, username, direction, unité ou département...">
            
        </div>
    </header>

    <div class="content-wrapper">
        <div class="card shadow mt-3 p-3">
            <div class="table-responsive">
                <table class="table table-striped text-center">
                    <thead class="thead-dark">
                      <tr>
                            
                        <th>Date & Heure</th>
                         <th>Action</th>
                         <th>Utilisateur</th>
                         <th>Division</th>
                         <th>Unité</th>
                         <th>Direction</th>
                         <th>Département</th>
                         <th>PC Utilisé</th>
                         <th>Détails</th>



                      </tr>
                    </thead>
                    <tbody>
                    <?php
while (($row = oci_fetch_assoc($stid)) != false) {
    echo "<tr>";
    echo "<td>" . htmlspecialchars($row['DATE_HEURE']) . "</td>";
    echo "<td>" . htmlspecialchars($row['ACTION']) . "</td>";
    echo "<td>" . htmlspecialchars($row['USERNAME']) . "</td>";
    echo "<td>" . htmlspecialchars($row['DIVISION']) . "</td>";
    
    // Le nom de l'unité, récupéré par jointure
   echo "<td>" . htmlspecialchars($row['NOM_UNITE']) . "</td>";

    // La direction
    echo "<td>" . htmlspecialchars($row['DIRECTION']) . "</td>";

echo "<td>" . htmlspecialchars($row['NOM_DEPARTEMENT']) . "</td>";


    echo "<td>" . htmlspecialchars($row['NOM_PC']) . "</td>";

    echo '<td>
        <button class="btn btn-sm btn-detail" data-bs-toggle="modal" data-bs-target="#detailModal" data-details="' . htmlspecialchars($row['DETAILS'], ENT_QUOTES) . '">Voir détail</button>
    </td>';
    echo "</tr>";
}

?>

                      


                    </tbody>
                </table>
            </div>
        </div>
    </div>

    
<!-- Modale Bootstrap pour afficher les détails -->
<div class="modal fade" id="detailModal" tabindex="-1" aria-labelledby="detailModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-lg">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" id="detailModalLabel">Détail de l'action</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button>
      </div>
      <div class="modal-body" id="modalDetailContent">
        <!-- Le contenu sera inséré via JavaScript -->
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Fermer</button>
      </div>
    </div>
  </div>
</div>
<script>

 document.addEventListener("DOMContentLoaded", function () {
    const searchInput = document.getElementById("recherche");
    const tableRows = document.querySelectorAll("tbody tr");

    searchInput.addEventListener("input", function () {
        const searchText = searchInput.value.trim().toLowerCase();

        tableRows.forEach(row => {
            const action = row.children[1].textContent.toLowerCase();
            const username = row.children[2].textContent.toLowerCase();
            const division = row.children[3].textContent.toLowerCase();

            const unite = row.children[4].textContent.toLowerCase();
            const direction = row.children[5].textContent.toLowerCase();
            const departement = row.children[6].textContent.toLowerCase();
           
            if (
                username.includes(searchText) ||
                action.includes(searchText) ||
                departement.includes(searchText) ||
                division.includes(searchText) ||
                direction.includes(searchText) ||
                unite.includes(searchText)
            ) {
                row.style.display = "";
            } else {
                row.style.display = "none";
            }
        });
    });
});

// Gestion de la modale
const modal = document.getElementById('detailModal');
    modal.addEventListener('show.bs.modal', function (event) {
        const button = event.relatedTarget;
        const details = button.getAttribute('data-details');
        const modalBody = modal.querySelector('#modalDetailContent');
        modalBody.textContent = details;
    });
    
</script>

     


<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="../formation_js/iconnavbar.js"> </script>


</body>
</html>

<?php
// Fermer la connexion Oracle
oci_free_statement($stid);
oci_close($conn);
?>