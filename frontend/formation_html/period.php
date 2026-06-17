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
        }, 3000 + index * 200);
    });
});
</script>

<?php

function getConnection() {
    $conn = oci_connect("GESFOR", "gesfor123", "localhost:1521/XEPDB1");
    if (!$conn) {
        $e = oci_error();
        die("Connexion échouée : " . htmlentities($e['message']));
    }
    return $conn;
}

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

function getEtat($add_days) {
    return $add_days ? "OUI" : "NON";
}

function getAllPeriods($conn) {
    $query = "SELECT * FROM PFE_PERIOD ORDER BY EXERCICE";
    return fetchData($conn, $query);
}

$conn = getConnection();
$periods = getAllPeriods($conn);
$results = [];
foreach ($periods as $period) {
    $results[] = [
        "ID" => $period['ID'] ?? 'Inconnu',
        "EXERCICE" => $period['EXERCICE'] ?? 'Inconnu',
        "ROLE" => $period['ROLE'] ?? 'Inconnu',
        "D_DEB" => $period['DATE_DEBUT'] ?? 'Inconnu',
        "D_FIN" => $period['DATE_FIN'] ?? 'Inconnu',
        "ADD" => getEtat($period['ADD_DAYS']),
        "ADD_DEB" => $period['AD_DEB'] ?? null,
        "ADD_FIN" => $period['AD_FIN'] ?? null,
    ];
}


function insertPeriod($data) {
    $conn = getConnection();
    $query = "INSERT INTO PFE_PERIOD (ID, EXERCICE, ROLE, DATE_DEBUT, DATE_FIN) 
              VALUES (SEQ_PFE_PERIOD.NEXTVAL, :exercice, :role, TO_DATE(:date_debut, 'YYYY-MM-DD'), TO_DATE(:date_fin, 'YYYY-MM-DD'))";
    $stmt = oci_parse($conn, $query);
    oci_bind_by_name($stmt, ":exercice", $data['exercice']);
    oci_bind_by_name($stmt, ":role", $data['role']);
    oci_bind_by_name($stmt, ":date_debut", $data['date_debut']);
    oci_bind_by_name($stmt, ":date_fin", $data['date_fin']);
    $result = oci_execute($stmt);
    oci_free_statement($stmt);
    oci_close($conn);
    return $result;
}

function updatePeriod($data) {
    $conn = getConnection();
    $query = "UPDATE PFE_PERIOD SET 
              ROLE = :role, 
              DATE_DEBUT = TO_DATE(:date_debut, 'YYYY-MM-DD'), 
              DATE_FIN = TO_DATE(:date_fin, 'YYYY-MM-DD') 
              WHERE ID = :id";
    $stmt = oci_parse($conn, $query);
    oci_bind_by_name($stmt, ":id", $data['id']);
    oci_bind_by_name($stmt, ":role", $data['role']);
    oci_bind_by_name($stmt, ":date_debut", $data['date_debut']);
    oci_bind_by_name($stmt, ":date_fin", $data['date_fin']);
    $result = oci_execute($stmt);
    oci_free_statement($stmt);
    oci_close($conn);
    return $result;
}

function getPeriodById($id) {
    $conn = getConnection();
    $query = "SELECT * FROM PFE_PERIOD WHERE ID = :id";
    $stmt = oci_parse($conn, $query);
    oci_bind_by_name($stmt, ":id", $id);
    oci_execute($stmt);
    $period = oci_fetch_assoc($stmt);
    oci_free_statement($stmt);
    oci_close($conn);
    return $period;
}

function existePeriod($exercice, $role) {
    $conn = getConnection();
    $query = "SELECT ID FROM PFE_PERIOD WHERE EXERCICE = :exercice AND ROLE = :role";
    $stmt = oci_parse($conn, $query);
    oci_bind_by_name($stmt, ":exercice", $exercice);
    oci_bind_by_name($stmt, ":role", $role);
    oci_execute($stmt);
    $row = oci_fetch_assoc($stmt);
    oci_free_statement($stmt);
    oci_close($conn);
    return $row !== false;
}

$period_to_edit = null;
if (isset($_GET['edit'])) {
    $edit_id = $_GET['edit'];
    $stmt = oci_parse($conn, "SELECT * FROM PFE_PERIOD WHERE ID = :id");
    oci_bind_by_name($stmt, ":id", $edit_id);
    oci_execute($stmt);
    $period_to_edit = oci_fetch_assoc($stmt);
}


// Handle form submission
if (isset($_POST['submit'])) {
     if (!isset($_POST['period_id'])) {
        $_SESSION['error']['period']="Erreur : period_id est manquant.";
    }

    $data = [
        'exercice'   => $_POST['annee'],
        'role'       => $_POST['role'],
        'date_debut' => $_POST['date_debut'],
        'date_fin'   => $_POST['date_fin'],
        'id'        => isset($_POST['period_id']) ? $_POST['period_id'] : null,
    ];
    
    if (!empty($_POST['period_id'])) {
        $data['id'] = $_POST['period_id'];
        if (updatePeriod($data)) {
            $_SESSION['success']['period'] = "La période a été mise à jour avec succès.";
        } else {
            $_SESSION['error']['period'] = "Erreur lors de la mise à jour de la période.";
        }
    } else {
        if (existePeriod($data['exercice'], $data['role'])) {
            $_SESSION['error']['period'] = "Une période existe déjà pour ce rôle durant cet exercice.";
        } elseif (insertPeriod($data)) {
            $_SESSION['success']['period'] = "La période a été ajoutée avec succès.";
        } else {
            $_SESSION['error']['period'] = "Erreur lors de l'ajout de la période.";
        }
    }

    header("Location: period.php");
    exit();
}

// Handle AJAX request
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
    <link rel="stylesheet" href="../formation_css/popup_period.css">
    <link rel="icon" type="image/x-icon" href="../images/logotrans.png">
    <title>Période d'ouverture</title>
</head>
<body>
<?php include 'navbar.php'; ?>
<div class="header-container">
    <h2 class="titre">Période d'ouverture</h2>
</div>
<div class="card-container">
    <div class="d-flex justify-content-between align-items-center">
        <a href="#" class="btn btn-primary" onclick="openInsertPeriodModal(); return false;">
            <i class="fas fa-plus"></i> Ajouter une période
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
                        <th>EXERCICE</th>
                        <th>RÔLE</th>
                        <th>DATE <br> DE DÉBUT</th>
                        <th>DATE <br> DE FIN</th>
                        <th>JOURS SUPPLÉMENTAIRES</th>
                        <th>DATE <br> DE DÉBUT</th>
                        <th>DATE <br> DE FIN</th>
                        <th>ACTION</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($results as $row): ?>
                        <tr>
                           <td><?= htmlspecialchars($row["EXERCICE"] ?? 'Inconnu') ?></td>
                           <td><?= htmlspecialchars($row["ROLE"] ?? 'Inconnu') ?></td>
                           <td><?= htmlspecialchars($row["D_DEB"] ?? 'Inconnu') ?></td>
                           <td><?= htmlspecialchars($row["D_FIN"] ?? 'Inconnu') ?></td>
                           <td><?= htmlspecialchars($row["ADD"] ?? 'Inconnu') ?></td>
                           <td><?= htmlspecialchars($row["ADD_DEB"] ?? 'Inconnu') ?></td>
                           <td><?= htmlspecialchars($row["ADD_FIN"] ?? 'Inconnu') ?></td>
                           <td >
                                <a href="period.php?edit=<?= htmlspecialchars($row['ID']) ?>" class="btn btn-primary" onclick="openInsertPeriodModal(); return false;">
                                    <i class="fas fa-edit"></i>
                                </a>
                               <a href="#" class="btn" onclick="openExtraDaysModal(<?= htmlspecialchars($row['ID']) ?>); return false;">
                                   <i class="fas fa-plus"></i>
                                </a>
                               <form action="supprimer_period.php" method="post" onsubmit="return confirm('Êtes-vous sûr de vouloir supprimer cette period ?');">
                                    <input type="hidden" name="inscription_id" value="<?= htmlspecialchars($row['ID']) ?>">
                                    <button class="btn-delete" >
                                        <i class="fa-solid fa-trash"></i>               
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

<div id="extraDaysModal" class="modal" style="display:none; position:fixed; z-index:9999; left:0; top:0; width:100%; height:100%; overflow:auto; background-color: rgba(0,0,0,0.5);">
  <div class="modal-content" style="background-color:#fff; padding:20px; border-radius:8px; width:500px; margin:100px auto; position:relative;">
    <a href="#" class="close" onclick="closeExtraDaysModal(); return false;"
       style="position:absolute; top:10px; right:15px; font-size:28px; font-weight:bold; text-decoration:none;">&times;</a>
    <h2>Ajouter une période supplémentaire</h2>
    <form method="post" action="add_extra_days.php">
      <input type="hidden" name="period_id" id="extraDaysPeriodId">
      <div style="margin-bottom:10px;">
          <label>Date de début :</label><br>
          <input type="date" name="ad_deb" id="ad_deb" min="<?= date('Y-m-d') ?>" required>
      </div>
      <div style="margin-bottom:10px;">
          <label>Date de fin :</label><br>
          <input type="date" name="ad_fin" id="ad_fin" required>
      </div>
      <div style="text-align:right;">
           <input type="submit" id="submit-btn" name="submit" value="Ajouter">
      </div>
    </form>
  </div>
</div>
<div class="custom-modal" id="insertPeriodModal" style="display: <?= isset($period_to_edit) ? 'block' : 'none' ?>;">
    <div class="custom-modal-content">
       <span class="close-button" onclick="closeInsertPeriodModal()">&times;</span>
       <h5 class="modal-title">
                <?= $period_to_edit ? 'MODIFIER UNE PERIOD' : 'AJOUTER UNE PERIOD' ?>

       </h5>

       <form id="add_period" method="post">
           <div class="mb-3">
           <label for="annee" class="form-label">Exercice</label>
           <input type="text" class="form-control" name="annee" id="annee" readonly>
    </div>
    <div class="mb-3">
        <label for="role" class="form-label">Rôle</label>
        <select class="form-control" name="role" id="role" required>
           <option value="">-- Sélectionnez un rôle --</option>
           <option value="chef departement" <?= ($period_to_edit && $period_to_edit['ROLE'] == 'chef departement') ? 'selected' : '' ?>>Chef departement</option>
           <option value="directeur" <?= ($period_to_edit && $period_to_edit['ROLE'] == 'directeur') ? 'selected' : '' ?>>Dircteur</option>
        </select>
    </div>
    <div class="mb-3">
           <label for="date_debut" class="form-label">Date de début</label>
           <input type="date" class="form-control" name="date_debut" id="date_debut" required>
    </div>
    <div class="mb-3">
           <label for="date_fin" class="form-label">Date de fin</label>
           <input type="date" class="form-control" name="date_fin" id="date_fin" required>
    </div>
<input 
    type="submit" 
    name="submit" 
    id="submit-btn" 
    value="<?= $period_to_edit ? 'Modifier' : 'Ajouter' ?>"
>    </form>
  </div>
</div>


</div>
<script>
    function openExtraDaysModal(periodId) {
    document.getElementById('extraDaysPeriodId').value = periodId;
    document.getElementById('extraDaysModal').style.display = 'block';
}

function closeExtraDaysModal() {
    document.getElementById('extraDaysModal').style.display = 'none';
}

window.onclick = function(event) {
    const modal = document.getElementById('extraDaysModal');
    if (event.target === modal) {
        closeExtraDaysModal();
    }
};
</script>

<script>
function openInsertPeriodModal() {
    document.getElementById('insertPeriodModal').style.display = 'block';
}

function closeInsertPeriodModal() {
    document.getElementById('insertPeriodModal').style.display = 'none';
    document.getElementById('responseMessage').innerText = '';
}

window.onclick = function(event) {
    const modal = document.getElementById('insertPeriodModal');
    if (event.target === modal) {
        closeInsertPeriodModal();
    }
};

document.getElementById('periodForm').addEventListener('submit', function(e) {
    e.preventDefault();

    const formData = new FormData(this);
    formData.append("insert_period", "1");

    fetch("", {
        method: "POST",
        body: formData
    })
    .then(res => res.text())
    .then(data => {
        document.getElementById('responseMessage').innerText = data.trim();
        if (data.includes("succès")) {
            setTimeout(() => {
                closeInsertPeriodModal();
                window.location.reload();
            }, 1500);
        }
    })
    .catch(err => {
        document.getElementById('responseMessage').innerText = "Erreur lors de l’envoi.";
    });
});
</script>
<script>
  function openInsertPeriodModal() {
    const modal = document.getElementById("insertPeriodModal");
    modal.style.display = "block";

    const today = new Date();
    const yyyy = today.getFullYear();

    document.getElementById("annee").value = yyyy;

    const dateDebutInput = document.getElementById("date_debut");
    const dateFinInput = document.getElementById("date_fin");

    const todayStr = today.toISOString().split('T')[0]; // "YYYY-MM-DD"
    dateDebutInput.min = todayStr;
    dateDebutInput.value = todayStr;

    const tomorrow = new Date(today);
    tomorrow.setDate(tomorrow.getDate() + 1);
    const tomorrowStr = tomorrow.toISOString().split('T')[0];
    dateFinInput.min = tomorrowStr;
    dateFinInput.value = tomorrowStr;
  }

  document.getElementById("date_debut").addEventListener('change', function() {
    const startDate = new Date(this.value);
    const dateFinInput = document.getElementById("date_fin");

    const minEndDate = new Date(startDate);
    minEndDate.setDate(minEndDate.getDate() + 1);
    const minEndDateStr = minEndDate.toISOString().split('T')[0];

    dateFinInput.min = minEndDateStr;

    if (dateFinInput.value < minEndDateStr) {
      dateFinInput.value = minEndDateStr;
    }
  });

  function closeInsertPeriodModal() {
    document.getElementById("insertPeriodModal").style.display = "none";
  }

  window.onclick = function(event) {
    const modal = document.getElementById("insertPeriodModal");
    if (event.target === modal) {
      closeInsertPeriodModal();
    }
  }
</script>
<script>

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
    link.download = 'tableau_des_formations.xls';
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
    URL.revokeObjectURL(url);
}

function filtrerGlobalement() {
    const input = document.getElementById("filtreGlobal");
    const filtre = input.value.toUpperCase();
    const table = document.getElementById("monTableau");
    const tr = table.getElementsByTagName("tr");

    for (let i = 1; i < tr.length; i++) { // ignore thead
        const td = tr[i].getElementsByTagName("td");
        let match = false;

        for (let j = 0; j < td.length; j++) {
            const txtValue = td[j].textContent || td[j].innerText;
            if (txtValue.toUpperCase().indexOf(filtre) > -1) {
                match = true;
                break;
            }
        }

        tr[i].style.display = match ? "" : "none";
    }
}
</script>


<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="../formation_js/iconnavbar.js"> </script>
</body>
</html>
