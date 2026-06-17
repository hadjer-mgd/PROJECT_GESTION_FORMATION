<?php

session_start();

if (!isset($_SESSION['username'])) {
    header("Location: login.php");
    exit();
}
$username = $_SESSION['username'];  // Récupérer le username connecté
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
            }, 3000 + index * 200); // slight delay between messages
        });
    });
</script>

<?php

// Requête pour les catalogues SMA (ID_ORGANISM = 2)
$query_sma = "SELECT c.*, o.CODE, o.NOM 
              FROM CATALOGUE c 
              JOIN PFE_CODE_ORGANISM o ON c.ID_ORGANISM = o.ID 
              WHERE c.ID_ORGANISM = 2 
              ORDER BY c.EXERCICE DESC";
$stid_sma = oci_parse($conn, $query_sma);
oci_execute($stid_sma);

// Requête pour les catalogues IAP (ID_ORGANISM = 1)
$query_iap = "SELECT c.*, o.CODE, o.NOM 
              FROM CATALOGUE c 
              JOIN PFE_CODE_ORGANISM o ON c.ID_ORGANISM = o.ID 
              WHERE c.ID_ORGANISM = 1 
              ORDER BY c.EXERCICE DESC";
$stid_iap = oci_parse($conn, $query_iap);
oci_execute($stid_iap);

// Requête pour récupérer tous les organismes pour le formulaire
$query_organisms = "SELECT * FROM PFE_CODE_ORGANISM ORDER BY NOM";
$stid_organisms = oci_parse($conn, $query_organisms);
oci_execute($stid_organisms);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons/font/bootstrap-icons.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">
    <link rel="stylesheet" href="../formation_css/css/bootstrap.css">
    <link rel="stylesheet" href="../formation_css/catalogue.css">
    <link rel="stylesheet" href="../formation_css/popupcata.css">
    <link rel="stylesheet" href="../formation_css/navbar.css">
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

    <link rel="icon" type="logotrans/x-icon" href="../images/logotrans.png">
    <script src="https://kit.fontawesome.com/96dcb489df.js" crossorigin="anonymous"></script>
    <title>Catalogue</title>
</head>
<body>

<!----------------------------------navbar------------------------------------->
<?php include 'navbar.php'; ?>

<!--------------------------table catalogue----------------------------------------->

<div class="header-container">
    <h2 class="titre">Catalogue des formations </h2>
</div>

<div class="card-container">
    <div class="d-flex justify-content-between align-items-center">
        <?php if ($role === 'admin' ||$role === 'admin formation' || $role === 'service formation'): ?>
            <a href="#ajoutcata" class="btn btn-primary"> <i class="fas fa-plus"></i> Ajouter catalogue </a>
        <?php endif; ?>
        <input type="text" id="searchInput" class="filter-input form-control " placeholder="🔍 Recherche par année...">
    </div>
</div>

<!-- HTML pour l'affichage -->
<div class="content-wrapper">
    <div class="card shadow p-3">
        <div class="row">
            <!-- Tableau Catalogue SMA -->
            <div class="col-md-6">
                <h4 class="text-center mb-3">Catalogues SMA</h4>
                <table class="table table-striped text-center">
                    <thead class="thead-dark">
                        <tr>
                            <th>EXERCICE</th>
                            <th>LIEN CATALOGUE</th>
                            <th>ACTION</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while (($row = oci_fetch_assoc($stid_sma)) != false) { ?>
                        <tr>
                            <td style="font-weight: bolder;"><?php echo $row['EXERCICE']; ?></td>
                            <td>
                                <?php if (!empty($row['LIEN'])) { ?>
                                    <a href="<?php echo $row['LIEN']; ?>" target="_blank" style="color: #09566d;">
                                        <?php echo basename($row['LIEN']); ?>
                                    </a>
                                <?php } else {
                                    echo "Aucun fichier";
                                } ?>
                            </td>
                            <td>
                                <?php if (!empty($row['LIEN'])) { ?>
                                    <a href="<?php echo $row['LIEN']; ?>" download class="btn btn-sm" style="color: #f1f7f8; background-color: #09566d;">
                                        <i class="fas fa-download"></i>
                                    </a>
                                    <?php if ($role === 'admin' ||$role === 'admin formation' || $role === 'service formation'): ?>
                                      <a href="suppcatalogue.php?id=<?php echo $row['ID_CATALOGUE']; ?>" class="btn btn-danger btn-sm" onclick="return confirmDelete(event, <?php echo $row['ID_CATALOGUE']; ?>)">
                                          <i class='bi bi-trash'></i>
                                      </a>
                                    <?php endif; ?>
                                <?php } ?>
                            </td>
                        </tr>
                        <?php } ?>
                    </tbody>
                </table>
            </div>

            <!-- Tableau Catalogue IAP -->
            <div class="col-md-6">
                <h4 class="text-center mb-3">Catalogues IAP</h4>
                <table class="table table-striped text-center">
                    <thead class="thead-dark">
                        <tr>
                            <th>EXERCICE</th>
                            <th>LIEN CATALOGUE</th>
                            <th>ACTION</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while (($row = oci_fetch_assoc($stid_iap)) != false) { ?>
                        <tr>
                            <td style="font-weight: bolder;"><?php echo $row['EXERCICE']; ?></td>
                            <td>
                                <?php if (!empty($row['LIEN'])) { ?>
                                    <a href="<?php echo $row['LIEN']; ?>" target="_blank" style="color: #09566d;">
                                        <?php echo basename($row['LIEN']); ?>
                                    </a>
                                <?php } else {
                                    echo "Aucun fichier";
                                } ?>
                            </td>
                            <td>
                                <?php if (!empty($row['LIEN'])) { ?>
                                    <a href="<?php echo $row['LIEN']; ?>" download class="btn btn-sm" style="color: #f1f7f8; background-color: #09566d;">
                                        <i class="fa-solid fa-download"></i>
                                    </a>
                                    <?php if ($role === 'admin' ||$role === 'admin formation' || $role === 'service formation'): ?>
                                    <a href="suppcatalogue.php?id=<?php echo $row['ID_CATALOGUE']; ?>" class="btn btn-danger btn-sm" onclick="return confirmDelete(event, <?php echo $row['ID_CATALOGUE']; ?>)">
                                        <i class='bi bi-trash'></i>
                                    </a>
                                    <?php endif; ?>
                                <?php } ?>
                            </td>
                        </tr>
                        <?php } ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!---------------------------pop-up ajouter catalogue----------------------->

<div id="ajoutcata" class="modal">
  <div class="modal-content">
            <a href="#" class="close">&times;</a>
            <h2 style="font-size: 35px; font-weight: bold;">AJOUTER UN CATALOGUE </h2>
            <p>Veuillez remplir les champs suivants pour ajouter un catalogue</p>

   <form action="insertcata.php" method="POST" enctype="multipart/form-data">
    <!-- Sélection de l'année d'exercice -->
    <label for="exercice">Exercice :</label>
    <select id="exercice" name="exercice" required>
        <option value="">Sélectionnez une année</option>
        <!-- Générer les années dynamiquement -->
        <script>
            let select = document.getElementById("exercice");
            let year = new Date().getFullYear();
            for (let i = year; i >= 2023; i--) {
                let option = document.createElement("option");
                option.value = i;
                option.textContent = i;
                select.appendChild(option);
            }
        </script>
    </select>  
    <br><br>

    <label for="id_organism">Organisme :</label>
    <select id="id_organism" name="id_organism" required>
        <option value="">Sélectionnez un organisme</option>
        <?php 
        // Reset the statement to fetch organisms again
        oci_execute($stid_organisms);
        while (($organism = oci_fetch_assoc($stid_organisms)) != false) { 
            // Afficher uniquement SMA (ID=2) et IAP (ID=1)
            if ($organism['ID'] == 1 || $organism['ID'] == 2) { ?>
                <option value="<?php echo $organism['ID']; ?>"><?php echo $organism['CODE']; ?></option>
        <?php } 
        } ?>
    </select>
    <br><br>

    <label for="lien">Fichier du Catalogue :</label>
    <input type="file" id="lien" name="lien" accept=".pdf" required>
    <br><br>

    <button type="submit" class="btn">Ajouter le catalogue</button>
   </form>
 </div>
</div>

<script>
// Function to confirm deletion
function confirmDelete(event, id) {
    event.preventDefault();
    if (confirm("Voulez-vous vraiment supprimer ce fichier ?")) {
        window.location.href = "suppcatalogue.php?id=" + id;
    }
    return false;
}

// filtrer par annee (recherche par year)
document.addEventListener("DOMContentLoaded", function() {
    let searchInput = document.getElementById("searchInput");

    searchInput.addEventListener("keyup", function() {
        let filter = searchInput.value.trim(); // Récupère l'année saisie
        let tables = document.querySelectorAll("table tbody"); // Sélectionne tous les tableaux

        tables.forEach(tbody => {
            let rows = tbody.getElementsByTagName("tr");

            for (let i = 0; i < rows.length; i++) {
                let firstCell = rows[i].getElementsByTagName("td")[0]; // Première colonne (EXERCICE)
                
                if (firstCell) {
                    let year = firstCell.textContent || firstCell.innerText;
                    if (year.includes(filter) || filter === "") {
                        rows[i].style.display = ""; // Affiche la ligne
                    } else {
                        rows[i].style.display = "none"; // Cache la ligne
                    }
                }
            }
        });
    });
});
</script>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="../formation_js/iconnavbar.js"> </script>

</body>
</html>

<?php
// Libérer les ressources
oci_free_statement($stid_sma);
oci_free_statement($stid_iap);
oci_free_statement($stid_organisms);
oci_close($conn);
?>