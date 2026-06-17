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

// Récupérer les formations
function getFormation($conn) {
    $sql = "
    SELECT DISTINCT
    f.ID,
    f.INTITULE,
    f.DURE_J,
    f.DURE_H,
    f.PAYS,
    f.LIEU,
    f.NB_SESSION,
    d.CODE AS DOMAINE,
    c.CODE AS CODAGE,
    n.NOM AS NIVEAU,
    nat.NOM AS NATURE,
    s.NOM AS SOURCE,
    t.NOM AS TYPE,
    m.NOM AS MODE_FORMATION,  
    cf.CODE AS CODE,
    org.CODE AS ORGANISME,
    e.NOM AS ETAT
    FROM PFE_INFO_FORMATION f
    LEFT JOIN PFE_DOMAINE_FORMATION d ON f.ID_DOMAINE = d.ID
    LEFT JOIN PFE_CODAGE_FORMATION c ON f.ID_CODAGE = c.ID
    LEFT JOIN PFE_NIVEAU_DE_CIBLE n ON f.ID_NIVEAU = n.ID
    LEFT JOIN PFE_NATURE_DE_FORMATION nat ON f.ID_NATURE = nat.ID
    LEFT JOIN PFE_SOURCE_DE_BESOIN s ON f.ID_SOURCE = s.ID
    LEFT JOIN PFE_TYPE_FORMATION t ON f.ID_TYPE = t.ID
    LEFT JOIN PFE_MODE_FORMATION m ON f.ID_MODE_FORMATION = m.ID  
    LEFT JOIN PFE_CODE_FORMATION cf ON f.ID_CODE = cf.ID
    LEFT JOIN PFE_CODE_ORGANISM org ON f.ID_ORGANISM = org.ID
    LEFT JOIN PFE_ETAT e ON f.ID_ETAT = e.ID
    ORDER BY f.INTITULE

    ";
    return fetchData($conn, $sql);
}

// Affichage des données
$conn = getConnection();
$formations = getFormation($conn);
$results = [];

foreach ($formations as $form) {
     $results[] = [
        "ID"           => $form['ID'] ?? 'Inconnu',
        "DOMAINE"      => $form['DOMAINE'] ?? 'Inconnu',
        "CODAGE"       => $form['CODAGE'] ?? 'Inconnu',
        "INTITULE"     => $form['INTITULE'] ?? 'Inconnu',
        "NIVEAU"       => $form['NIVEAU'] ?? 'Inconnu',
        "NATURE"       => $form['NATURE'] ?? 'Inconnu',
        "SOURCE"       => $form['SOURCE'] ?? 'Inconnu',
        "TYPE"         => $form['TYPE'] ?? 'Inconnu',
        "MODE"         => $form['MODE_FORMATION'] ?? 'Inconnu',
        "CODE"         => $form['CODE'] ?? 'Inconnu',
        "ORGANISME"    => $form['ORGANISME'] ?? 'Inconnu',
        "LIEU"         => $form['LIEU'] ?? 'Inconnu',
        "PAYS"         => $form['PAYS'] ?? 'Inconnu',
        "H"            => $form['DURE_H'] ?? 'Inconnu',
        "J"            => $form['DURE_J'] ?? 'Inconnu',
        "NB_SESSION"   => $form['NB_SESSION'] ?? 'Inconnu',
        "ETAT"         => $form['ETAT'] ?? 'Inconnu',
    ];
}

// Fonction d'insertion
function NewFormation($data) {
    $conn = getConnection();
    $sql = "INSERT INTO PFE_INFO_FORMATION (
                ID, INTITULE, DURE_J, DURE_H, PAYS, LIEU, ID_NATURE, ID_NIVEAU,
                ID_TYPE, ID_DOMAINE, ID_CODAGE, ID_CODE, ID_SOURCE, ID_ORGANISM ,ID_MODE_FORMATION ,NB_SESSION
            ) VALUES (
                SEQ_INFO_FORMATION.NEXTVAL, :intitule, :dure_j, :dure_h, :pays, :lieu, :id_nature,
                :id_niveau, :id_type, :id_domaine, :id_codage, :id_code, :id_source, :id_organisme, :id_mode ,:nb_session
            )";
    $stmt = oci_parse($conn, $sql);
    foreach ($data as $key => $val) {
        oci_bind_by_name($stmt, ':' . $key, $data[$key]);
    }
    oci_execute($stmt);
    oci_free_statement($stmt);
    oci_close($conn);
}

// Fonction de mise à jour
function updateFormation($data) {
    $conn = getConnection();
    $sql = "UPDATE PFE_INFO_FORMATION SET 
                INTITULE = :intitule, 
                DURE_J = :dure_j, 
                DURE_H = :dure_h, 
                PAYS = :pays, 
                LIEU = :lieu, 
                ID_NATURE = :id_nature, 
                ID_NIVEAU = :id_niveau, 
                ID_TYPE = :id_type, 
                ID_MODE_FORMATION = :id_mode, 
                ID_DOMAINE = :id_domaine, 
                ID_CODAGE = :id_codage, 
                ID_CODE = :id_code, 
                ID_SOURCE = :id_source, 
                ID_ORGANISM = :id_organisme,
                ID_ETAT = :id_etat,
                NB_SESSION = :nb_session
            WHERE ID = :id";
    $stmt = oci_parse($conn, $sql);
    foreach ($data as $key => $val) {
        oci_bind_by_name($stmt, ':' . $key, $data[$key]);
    }
    oci_execute($stmt);
    oci_free_statement($stmt);
    oci_close($conn);
}

// Récupération d'une formation par ID
function getFormationById($conn, $id) {
    $query = "SELECT * FROM PFE_INFO_FORMATION WHERE ID = :id";
    $stid = oci_parse($conn, $query);
    oci_bind_by_name($stid, ':id', $id);
    oci_execute($stid);
    $formation = oci_fetch_assoc($stid);
    oci_free_statement($stid);
    return $formation;
}

// Traitement de formulaire : ajout ou modification
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $data = [
        'id_domaine'    => $_POST['id_domaine'],
        'id_codage'     => $_POST['id_codage'],
        'intitule'      => $_POST['intitule'],
        'id_niveau'     => $_POST['id_niveau'],
        'id_nature'     => $_POST['id_nature'],
        'id_source'     => $_POST['id_source'],
        'id_type'       => $_POST['id_type'],
        'id_mode'       => $_POST['id_mode'],
        'id_code'       => $_POST['id_code'],
        'id_organisme'  => $_POST['id_organisme'],
        'pays'          => $_POST['pays'],
        'lieu'          => $_POST['lieu'],
        'dure_h'        => $_POST['dure_h'],
        'dure_j'        => $_POST['dure_j'],
        'nb_session'    => $_POST['nb_session'],
        'id_etat'       => $_POST['id_etat'], // Valeur par défaut
    ];


    if (!empty($_POST['formation_id'])) {
        $data['id'] = $_POST['formation_id'];
         updateFormation($data);
        $_SESSION['success']['formation'] = "La formation a été mis à jour avec succès.";
        header("Location: formation.php");
        exit();
    } else {
        if (NewFormation($data)) {
            $_SESSION['success']['formation'] = "La formation a été ajouté avec succès.";
            header("Location: formation.php");
            exit();
        }else{
            $_SESSION['error']['formation'] = "Erreur lors de l'ajout de la formation.";
            header("Location: formation.php");
            exit();
        }
    }
     header("Location: formation.php");
    exit();


}

// AJAX : récupération d'une formation pour édition
if (isset($_GET['action']) && $_GET['action'] === 'getFormation' && isset($_GET['id'])) {
    $conn = getConnection();
    $formationId = $_GET['id'];
    $formation = getFormationById($conn, $formationId);

    header('Content-Type: application/json');
    echo json_encode($formation);
    exit();
}

// AJAX : chargement des codages par domaine
if (isset($_GET['ajax']) && $_GET['ajax'] === 'codage' && isset($_GET['id_domaine'])) {
    $conn = getConnection();
    $idDomaine = $_GET['id_domaine'];
    $query = "SELECT ID, CODE FROM PFE_CODAGE_FORMATION WHERE ID_DOMAINE = :id";
    $stid = oci_parse($conn, $query);
    oci_bind_by_name($stid, ":id", $idDomaine);
    oci_execute($stid);

    while ($row = oci_fetch_assoc($stid)) {
        echo "<option value='{$row['ID']}'>{$row['CODE']}</option>";
    }

    oci_free_statement($stid);
    oci_close($conn);
    exit();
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
    <link rel="stylesheet" href="../formation_css/modall.css?v=2">
    <link rel="stylesheet" href="../formation_css/nouvelle.css">
    <script src="https://kit.fontawesome.com/96dcb489df.js" crossorigin="anonymous"></script>
    <title>Formation</title>
    <link rel="icon" type="logotrans/x-icon" href="../images/logotrans.png">
</head>
<body>
   

   
<!----------------------------------navbar------------------------------------->
<?php include 'navbar.php'; ?>

    
    
  
    
          <div class="header-container">
            <h2 class="titre">Liste de formation </h2>
          </div>
          <div class="card-container">
            <div class="d-flex justify-content-between align-items-center">
            <a href="javascript:void(0);" class="btn btn-primary" id="open-modal-btn"> <i class="fas fa-plus"></i> Ajouter formation </a>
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
                            <!---<th>ID</th>-->
                            <th>CODE DOMAINE DE FORMATION</th>
                            <th>DOMAINE DE FORMATION</th>
                            <th>INTITULE DE FONCTION</th>
                            <th>NIVEAU DE FORMATION</th>
                            <th>NATURE DE FORMATION</th>
                            <th>SOURCE DE BESOIN</th>
                            <th>TYPE FORMATION</th>
                            <th>MODE FORMATION</th>
                            <th>CODE FORMATION</th>
                            <th>CODE ORGANISME</th>
                            <th>LIEU DE DEROULEMENT</th>
                            <th>PAYS</th>
                            <th>DURE EN HEURES</th>
                            <th>DURE EN JOURS</th>
                            <th>NOMBRE DE PERIOD </th>
                            <th>ETAT</th>
                            <th class="action-column">ACTION</th>
                        </tr>
                        </thead>
                         <tbody>
                            <?php foreach ($results as $row): ?>
                            <tr>
                              <!---   <td><?= htmlspecialchars($row["ID"] ?? 'Inconnu') ?></td>-->
                                 <td><?= htmlspecialchars($row["DOMAINE"] ?? 'Inconnu') ?></td>
                                 <td><?= htmlspecialchars($row["CODAGE"] ?? 'Inconnu') ?></td>
                                 <td><?= htmlspecialchars($row["INTITULE"] ?? 'Inconnu') ?></td>
                                 <td><?= htmlspecialchars($row["NIVEAU"] ?? 'Inconnu') ?></td>
                                 <td><?= htmlspecialchars($row["NATURE"] ?? 'Inconnu') ?></td>
                                 <td><?= htmlspecialchars($row["SOURCE"] ?? 'Inconnu') ?></td>
                                 <td><?= htmlspecialchars($row["TYPE"] ?? 'Inconnu') ?></td>
                                 <td><?= htmlspecialchars($row["MODE"] ?? 'Inconnu') ?></td>
                                 <td><?= htmlspecialchars($row["CODE"] ?? 'Inconnu') ?></td>
                                 <td><?= htmlspecialchars($row["ORGANISME"] ?? 'Inconnu') ?></td>
                                 <td><?= htmlspecialchars($row["LIEU"] ?? 'Inconnu') ?></td>
                                 <td><?= htmlspecialchars($row["PAYS"] ?? 'Inconnu') ?></td>
                                 <td><?= htmlspecialchars($row["H"] ?? 'Inconnu') ?></td>
                                 <td><?= htmlspecialchars($row["J"] ?? 'Inconnu') ?></td>
                                 <td><?= htmlspecialchars($row["NB_SESSION"] ?? 'Inconnu') ?></td>   
                                <td><?= htmlspecialchars($row["ETAT"] ?? 'Inconnu') ?></td>
                                 <td class="action-column">
                                    <a class="btn-edit" href="#insert" onclick="editFormation(<?= htmlspecialchars($row['ID']) ?>, event)">
                                        <i class="fas fa-edit" ></i>
                                    </a>
                                    <form action="supprimeformation.php" method="post" onsubmit="return confirm('Êtes-vous sûr de vouloir supprimer cette formation ?');">
                                        <input type="hidden" name="inscription_id" value="<?= htmlspecialchars($row['ID']) ?>">
                                        <button class="btn-delete" >
                                            <i class="fa-solid fa-trash" ></i>               
                                        </button>
                                   </form>
                                 </td>
                                </tr>
                            <?php endforeach; ?>
                        </thead>
                   </tbody>
                </table>
            </div>
        </div>  


        <!------------------POUP FORMAITON ------------->

<div id="insert" class="moda" >
    <div class="modal-conten">
        <a href="#" class="close">&times;</a>
        <h2 id="modal-title" style="font-size: 35px; font-weight: bold;">AJOUTER UNE FORMATION</h2>
        <form method="post">
    <input type="hidden" id="formation_id" name="formation_id" value="">

    <div class="form-group full-width">
        <label for="intitule">Intitulé :</label>
        <input type="text" id="intitule" name="intitule" required>
    </div>

    <div class="form-row">
  <div class="form-group short-field">
    <label for="dure_h">Durée (H):</label>
    <input type="number" id="dure_h" name="dure_h" min="1" step="1" required>
  </div>
  <div class="form-group short-field">
    <label for="dure_j">Durée (J):</label>
    <input type="number" id="dure_j" name="dure_j" min="1" step="1" required>
  </div>
  <div class="form-group">
    <label for="pays">Pays:</label>
    <input type="text" id="pays" name="pays" required>
  </div>
  <div class="form-group">
    <label for="lieu">Lieu:</label>
    <input type="text" id="lieu" name="lieu" required>
  </div>
</div>


    <div class="form-row">
        <div class="form-group short-field">
            <label for="id_domaine">Code domaine :</label>
            <select name="id_domaine" id="id_domaine" onchange="loadCodages(this.value)">
                <?php foreach (fetchData($conn, "SELECT ID, CODE FROM PFE_DOMAINE_FORMATION") as $un): ?>
                    <option value="<?= $un['ID'] ?>"><?= $un['CODE'] ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="form-group short-field">
            <label for="id_codage short-field">Domaine :</label>
            <select name="id_codage" id="id_codage">
                <?php foreach (fetchData($conn, "SELECT ID, CODE FROM PFE_CODAGE_FORMATION") as $un): ?>
                    <option value="<?= $un['ID'] ?>"><?= $un['CODE'] ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="form-group ">
            <label for="id_niveau">Niveau :</label>
            <select name="id_niveau" id="id_niveau">
                <?php foreach (fetchData($conn, "SELECT ID, NOM FROM PFE_NIVEAU_DE_CIBLE") as $un): ?>
                    <option value="<?= $un['ID'] ?>"><?= $un['NOM'] ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="form-group">
            <label for="id_nature">Nature :</label>
            <select name="id_nature" id="id_nature">
                <?php foreach (fetchData($conn, "SELECT ID, NOM FROM PFE_NATURE_DE_FORMATION") as $un): ?>
                    <option value="<?= $un['ID'] ?>"><?= $un['NOM'] ?></option>
                <?php endforeach; ?>
            </select>
        </div>
    </div>

    <div class="form-row">
        <div class="form-group">
            <label for="id_source">Source de besoin :</label>
            <select name="id_source" id="id_source">
                <?php foreach (fetchData($conn, "SELECT ID, NOM FROM PFE_SOURCE_DE_BESOIN") as $un): ?>
                    <option value="<?= $un['ID'] ?>"><?= $un['NOM'] ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="form-group">
            <label for="id_type">Type formation :</label>
            <select name="id_type" id="id_type" required>
                <?php foreach (fetchData($conn, "SELECT ID, NOM FROM PFE_TYPE_FORMATION") as $un): ?>
                    <option value="<?= $un['ID'] ?>"><?= $un['NOM'] ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="form-group">
            <label for="id_mode">Mode :</label>
            <select name="id_mode" id="id_mode">
                <?php foreach (fetchData($conn, "SELECT ID, NOM FROM PFE_MODE_FORMATION") as $un): ?>
                    <option value="<?= $un['ID'] ?>"><?= $un['NOM'] ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="form-group short-field">
            <label for="id_code">Code :</label>
            <select name="id_code" id="id_code" required>
                <?php foreach (fetchData($conn, "SELECT ID, CODE FROM PFE_CODE_FORMATION") as $un): ?>
                    <option value="<?= $un['ID'] ?>"><?= $un['CODE'] ?></option>
                <?php endforeach; ?>
            </select>
        </div>
    </div>

    <div class="form-row">
        <div class="form-group short-field">
            <label for="id_organisme">Organisme :</label>
            <select name="id_organisme" id="id_organisme">
                <?php foreach (fetchData($conn, "SELECT ID, CODE FROM PFE_CODE_ORGANISM") as $un): ?>
                    <option value="<?= $un['ID'] ?>"><?= $un['CODE'] ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="form-group short-field">
            <label for="nb_session">Nombre de formation :</label>
            <input type="number" min="0" step="1" max="4" id="nb_session" name="nb_session" required>
        </div>

        <div class="form-group short-field">
            <label for="id_etat">État :</label>
            <select name="id_etat" id="id_etat">
                <?php foreach (fetchData($conn, "SELECT ID, NOM FROM PFE_ETAT") as $un): ?>
                    <option value="<?= $un['ID'] ?>"><?= $un['NOM'] ?></option>
                <?php endforeach; ?>
            </select>
        </div>
    </div>

    <div class="form-actions">
        <input type="submit" id="submit-btn" name="submit" value="Ajouter">
    </div>
</form>

    </div>
</div>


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
    var input, filtre, table, tr, i, j, td, txtValue, match;
    input = document.getElementById("filtreGlobal");
    filtre = input.value.toUpperCase();
    table = document.getElementById("monTableau");
    tr = table.getElementsByTagName("tr");

    for (i = 1; i < tr.length; i++) { // commence à 1 pour ignorer le thead
        td = tr[i].getElementsByTagName("td");
        match = false;

        for (j = 0; j < td.length; j++) { // on parcourt toutes les colonnes de la ligne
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

function loadCodages(idDomaine) {
    fetch(`formation.php?ajax=codage&id_domaine=${encodeURIComponent(idDomaine)}`)
        .then(response => response.text())
        .then(data => {
            document.getElementById("id_codage").innerHTML = data;
        })
        .catch(error => console.error("Erreur lors du chargement des codages :", error));
}

function setFieldValue(id, value) {
    const el = document.getElementById(id);
    if (el) el.value = value || '';
}

function editFormation(id, event) {
    if (event) event.preventDefault();

    fetch(`formation.php?action=getFormation&id=${id}`)
        .then(response => response.json())
        .then(data => {
            setFieldValue('formation_id', data.ID);
            setFieldValue('intitule', data.INTITULE);
            setFieldValue('dure_h', data.DURE_H);
            setFieldValue('dure_j', data.DURE_J);
            setFieldValue('pays', data.PAYS);
            setFieldValue('lieu', data.LIEU);
            setFieldValue('nb_session', data.NB_SESSION);
            setFieldValue('id_domaine', data.ID_DOMAINE);
            setFieldValue('id_niveau', data.ID_NIVEAU);
            setFieldValue('id_nature', data.ID_NATURE);
            setFieldValue('id_source', data.ID_SOURCE);
            setFieldValue('id_type', data.ID_TYPE);
            setFieldValue('id_mode', data.ID_MODE_FORMATION);
            setFieldValue('id_code', data.ID_CODE);
            setFieldValue('id_organisme', data.ID_ORGANISM);
            setFieldValue('id_etat', data.ID_ETAT);

            loadCodages(data.ID_DOMAINE, () => {
                setFieldValue('id_codage', data.ID_CODAGE);
            });

            document.getElementById('modal-title').textContent = 'MODIFIER UNE FORMATION';
            document.getElementById('submit-btn').value = 'Modifier';

            const modal = document.getElementById('insert');
            if (modal) {
                modal.style.display = 'block';
                document.getElementById('intitule').focus();
            }
        })
        .catch(error => {
            console.error('Erreur lors de la récupération des données :', error);
            alert("Erreur lors du chargement de la formation.");
        });
}

function loadCodages(id_domaine, callback = null) {
    fetch(`formation.php?ajax=codage&id_domaine=${id_domaine}`)
        .then(response => response.text())
        .then(html => {
            document.getElementById('id_codage').innerHTML = html;
            if (callback) callback();
        })
        .catch(error => console.error('Erreur chargement codage :', error));
}

// Gestion du modal
document.getElementById('open-modal-btn').addEventListener('click', function () {
    // Réinitialise tous les champs du formulaire
    document.getElementById('modal-title').textContent = 'AJOUTER UNE FORMATION';
    document.getElementById('submit-btn').value = 'Ajouter';
    document.getElementById('formation_id').value = '';
    document.getElementById('intitule').value = '';
    document.getElementById('dure_h').value = '';
    document.getElementById('dure_j').value = '';
    document.getElementById('pays').value = '';
    document.getElementById('lieu').value = '';
    document.getElementById('nb_session').value = '';
    document.getElementById('id_domaine').value = '';
    document.getElementById('id_codage').innerHTML = '<option value="">-- Sélectionnez un codage --</option>';
    document.getElementById('id_niveau').value = '';
    document.getElementById('id_nature').value = '';
    document.getElementById('id_source').value = '';
    document.getElementById('id_type').value = '';
    document.getElementById('id_mode').value = '';
    document.getElementById('id_code').value = '';
    document.getElementById('id_organisme').value = '';
    document.getElementById('id_etat').value = '';

    // Affiche le modal
    document.getElementById('insert').style.display = 'block';
});

document.querySelector('.close')?.addEventListener('click', (e) => {
    e.preventDefault();
    document.getElementById('insert').style.display = 'none';
});

window.addEventListener('click', (event) => {
    const modal = document.getElementById('insert');
    if (event.target === modal) {
        modal.style.display = 'none';
    }
});

</script>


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


<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="../formation_js/iconnavbar.js"> </script>
</body>
</html>