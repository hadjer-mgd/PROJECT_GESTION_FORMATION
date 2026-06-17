<?php
session_start();

if (!isset($_SESSION['username'])) {
    header("Location: login.php");
    exit();
}

// Connexion à la base de données Oracle
$conn = oci_connect('GESFOR', 'gesfor123', 'localhost/XEPDB1');
if (!$conn) {
    $e = oci_error();
    die("Connexion échouée : " . $e['message']);
}

// Récupération des paramètres
if (!isset($_GET['unite_id'])) {
    header("Location: acceuil.php");
    exit();
}

$unite_id = $_GET['unite_id'];

// Récupération du rôle de l'utilisateur
$role = $_SESSION['role'];
$unite_id_user = $_SESSION['unite']; // L'unité de l'utilisateur connecté
$is_rpc = ($unite_id_user == 9); // Vérifie si l'utilisateur appartient au siège RPC

// Récupérer l'ID de l'unité demandée dans l'URL
$unite_id_requested = intval($_GET['unite_id']);

// GESTION DES PERMISSIONS RENFORCÉE
$accesToutesUnites = false;

// Cas 1: L'utilisateur est du siège RPC avec un rôle approprié ET demande l'accès global
if (($role === 'admin' || $role === 'admin formation' || $role === 'service formation') && 
    $is_rpc && 
    isset($_GET['is_rpc']) && 
    $_GET['is_rpc'] == 1) {
    $accesToutesUnites = true;
}

// Cas 2: L'utilisateur demande les détails de sa propre unité (toujours autorisé)
if ($unite_id_user == $unite_id_requested) {
    $accesToutesUnites = true;
}

// Si l'accès n'est pas autorisé, rediriger vers la page d'accueil
if (!$accesToutesUnites) {
    $_SESSION['error_message'] = "Vous n'avez pas l'autorisation d'accéder aux détails de cette unité.";
    header("Location: acceuil.php");
    exit();
}

// Récupérer le nom de l'unité
$sql_unite = "SELECT NOM FROM PFE_UNITE WHERE ID = :unite_id";
$stid_unite = oci_parse($conn, $sql_unite);
oci_bind_by_name($stid_unite, ":unite_id", $unite_id);
oci_execute($stid_unite);
$unite_info = oci_fetch_assoc($stid_unite);
$unite_nom = $unite_info ? $unite_info['NOM'] : 'Unité inconnue';

// Récupération des années disponibles dans la base de données pour cette unité
$sql_annees = "
SELECT DISTINCT EXERCICE 
FROM (
    SELECT EXERCICE FROM PFE_PLAN 
    WHERE EXERCICE IS NOT NULL AND ID_PERSON IN (SELECT ID FROM PFE_INFO_PERSON WHERE ID_UNITE = :unite_id)
    UNION
    SELECT EXERCICE FROM PFE_NOUV_INSC 
    WHERE EXERCICE IS NOT NULL AND ID_PER IN (SELECT ID FROM PFE_INFO_PERSON WHERE ID_UNITE = :unite_id)
)
ORDER BY EXERCICE DESC
";
$stid_annees = oci_parse($conn, $sql_annees);
oci_bind_by_name($stid_annees, ":unite_id", $unite_id);
oci_execute($stid_annees);

// Stockage des années disponibles
$annees_disponibles = [];
while ($row = oci_fetch_assoc($stid_annees)) {
    $annees_disponibles[] = $row['EXERCICE'];
}

// Si aucune année n'est disponible, utiliser l'année courante
if (empty($annees_disponibles)) {
    $annees_disponibles[] = date('Y');
}

// Utiliser la première année disponible par défaut, ou celle sélectionnée
$annee = isset($_GET['annee']) ? $_GET['annee'] : $annees_disponibles[0];

// Statistiques globales DÉTAILLÉES pour cette unité (avec toutes les catégories de formations)
$sql_global = "
SELECT
    COUNT(DISTINCT CASE WHEN plan.REALISE = 1 AND plan.CONFIRMER = 1 THEN plan.ID END) AS formations_realisees,
    COUNT(DISTINCT CASE WHEN plan.REALISE = 2 AND plan.CONFIRMER = 1 THEN plan.ID END) AS formations_non_assistees,
    COUNT(DISTINCT CASE WHEN plan.REALISE = 0 AND plan.CONFIRMER = 2 THEN plan.ID END) AS formations_reportees,
    COUNT(DISTINCT CASE WHEN plan.REALISE = 0 AND plan.CONFIRMER = 1 THEN plan.ID END) AS formations_en_cours,
    COUNT(DISTINCT CASE WHEN plan.REALISE = 0 AND plan.CONFIRMER = 0 THEN plan.ID END) AS formations_en_attente,
    COUNT(DISTINCT CASE WHEN plan.REALISE = 1 AND plan.EXTRA = 1 THEN plan.ID END) AS formations_hors_plan,
    COUNT(DISTINCT plan.ID) AS total_formations,
    COUNT(DISTINCT insc.ID) AS total_inscriptions,
    COUNT(DISTINCT CASE WHEN insc.VAL_DIR = 1 AND insc.VAL_FOR = 1 THEN insc.ID END) AS inscriptions_acceptees,
    COUNT(DISTINCT CASE WHEN (insc.VAL_DIR = 2 OR insc.VAL_FOR = 2) THEN insc.ID END) AS inscriptions_refuses,
    COUNT(DISTINCT CASE WHEN (insc.VAL_DIR = 0 OR insc.VAL_FOR = 0) THEN insc.ID END) AS inscriptions_attente
FROM 
    PFE_INFO_PERSON pers
LEFT JOIN PFE_PLAN plan ON plan.ID_PERSON = pers.ID AND plan.EXERCICE = :annee
LEFT JOIN PFE_NOUV_INSC insc ON insc.ID_PER = pers.ID AND insc.EXERCICE = :annee
WHERE 
    pers.ID_UNITE = :unite_id
";

$stid_global = oci_parse($conn, $sql_global);
oci_bind_by_name($stid_global, ":unite_id", $unite_id);
oci_bind_by_name($stid_global, ":annee", $annee);
oci_execute($stid_global);
$donnees_global = oci_fetch_assoc($stid_global);

// Requête DÉTAILLÉE pour récupérer les statistiques par direction (avec toutes les catégories)
$sql = "
SELECT
    dir.ID AS ID_DIRECTION,
    dir.NOM AS NOM_DIRECTION,
    COUNT(DISTINCT CASE WHEN plan.REALISE = 1 AND plan.CONFIRMER = 1 AND plan.EXERCICE = :annee THEN plan.ID END) AS formations_realisees,
    COUNT(DISTINCT CASE WHEN plan.REALISE = 2 AND plan.CONFIRMER = 1 AND plan.EXERCICE = :annee THEN plan.ID END) AS formations_non_assistees,
    COUNT(DISTINCT CASE WHEN plan.REALISE = 0 AND plan.CONFIRMER = 2 AND plan.EXERCICE = :annee THEN plan.ID END) AS formations_reportees,
    COUNT(DISTINCT CASE WHEN plan.REALISE = 0 AND plan.CONFIRMER = 1 AND plan.EXERCICE = :annee THEN plan.ID END) AS formations_en_cours,
    COUNT(DISTINCT CASE WHEN plan.REALISE = 0 AND plan.CONFIRMER = 0 AND plan.EXERCICE = :annee THEN plan.ID END) AS formations_en_attente,
    COUNT(DISTINCT CASE WHEN plan.REALISE = 1 AND plan.EXTRA = 1 AND plan.EXERCICE = :annee THEN plan.ID END) AS formations_hors_plan,
    COUNT(DISTINCT CASE WHEN plan.EXERCICE = :annee THEN plan.ID END) AS total_formations,
    COUNT(DISTINCT CASE WHEN insc.VAL_DIR = 1 AND insc.VAL_FOR = 1 AND insc.EXERCICE = :annee THEN insc.ID END) AS inscriptions_acceptees,
    COUNT(DISTINCT CASE WHEN (insc.VAL_DIR = 2 OR insc.VAL_FOR = 2) AND insc.EXERCICE = :annee THEN insc.ID END) AS inscriptions_refuses,
    COUNT(DISTINCT CASE WHEN (insc.VAL_DIR = 0 OR insc.VAL_FOR = 0) AND insc.EXERCICE = :annee THEN insc.ID END) AS inscriptions_attente,
    COUNT(DISTINCT CASE WHEN insc.EXERCICE = :annee THEN insc.ID END) AS total_inscriptions
FROM PFE_DIRECTION dir
JOIN PFE_INFO_PERSON pers ON pers.ID_DIRECTION = dir.ID AND pers.ID_UNITE = :unite_id
LEFT JOIN PFE_NOUV_INSC insc ON insc.ID_PER = pers.ID
LEFT JOIN PFE_PLAN plan ON plan.ID_PERSON = pers.ID
GROUP BY dir.ID, dir.NOM
HAVING 
    COUNT(DISTINCT CASE WHEN plan.EXERCICE = :annee THEN plan.ID END) > 0
    OR COUNT(DISTINCT CASE WHEN insc.EXERCICE = :annee THEN insc.ID END) > 0
ORDER BY dir.NOM
";

$stid = oci_parse($conn, $sql);
oci_bind_by_name($stid, ":unite_id", $unite_id);
oci_bind_by_name($stid, ":annee", $annee);
$result = oci_execute($stid);

// Vérification des erreurs
if (!$result) {
    $e = oci_error($stid);
    echo "Erreur lors de l'exécution de la requête : " . $e['message'];
}

// Création du lien de retour
$lien_retour = "acceuil.php?statType=formations&annee=" . $annee;
if (isset($_GET['is_rpc']) && $_GET['is_rpc'] == 1) {
    $lien_retour .= "&is_rpc=1";
}

// Calcul du taux de conversion pour cette unité
$taux_conversion = 0;
if (isset($donnees_global['TOTAL_INSCRIPTIONS']) && $donnees_global['TOTAL_INSCRIPTIONS'] > 0) {
    $taux_conversion = round(($donnees_global['INSCRIPTIONS_ACCEPTEES'] / $donnees_global['TOTAL_INSCRIPTIONS']) * 100);
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons/font/bootstrap-icons.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">
    <link rel="stylesheet" href="../formation_css/css/bootstrap.css">
    <link rel="stylesheet" href="../formation_css/navbar.css">
    <link rel="stylesheet" href="../formation_css/acceuil.css?v=2">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <link rel="icon" type="image/x-icon" href="../images/logotrans.png">
    <script src="https://kit.fontawesome.com/96dcb489df.js" crossorigin="anonymous"></script>
    <title>Détails - <?= htmlspecialchars($unite_nom) ?></title>
</head>
<body>
<?php include 'navbar.php'; ?>

<div class="dashboard-container">
    <div class="stats-header">
        <div class="d-flex justify-content-between align-items-center">
            <h2 class="titre">
                <i class="fas fa-building me-2"></i>
                Statistiques par Direction - <?= htmlspecialchars($annee)  ?>
                <small class="dashboard-text-muted">( <?= htmlspecialchars($unite_nom) ?>)</small>
            </h2>
            
            <div class="d-flex align-items-center gap-3">
                <!-- Sélecteur d'année -->
                <form method="get" class="d-inline-block">
                    <input type="hidden" name="unite_id" value="<?= $unite_id ?>">
                    <?php if (isset($_GET['is_rpc']) && $_GET['is_rpc'] == 1): ?>
                        <input type="hidden" name="is_rpc" value="1">
                    <?php endif; ?>
                    <select name="annee" id="annee" onchange="this.form.submit()" class="form-select">
                        <?php foreach ($annees_disponibles as $annee_option): ?>
                            <option value="<?= $annee_option ?>" <?= $annee == $annee_option ? 'selected' : '' ?>>
                                <?= $annee_option ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </form>
                
                <!-- Bouton de retour -->
                <a href="<?= $lien_retour ?>" class="dashboard-btn dashboard-btn-outline-primary">
                    <i class="fas fa-arrow-left me-1"></i> Retour
                </a>
            </div>
        </div>
    </div>

    <!-- Alert pour les permissions -->
    <?php if (isset($_GET['is_rpc']) && $_GET['is_rpc'] == 1 && $is_rpc): ?>
        <div class="dashboard-alert alert-success mb-4">
            <i class="fas fa-globe me-2"></i>
            <strong>Mode administrateur :</strong> Vous consultez les détails en tant qu'utilisateur du siège RPC.
        </div>
    <?php else: ?>
        <div class="dashboard-alert alert-info mb-4">
            <i class="fas fa-info-circle me-2"></i>
            <strong>Portée des données :</strong> Vous consultez uniquement les statistiques de votre unité (<?= htmlspecialchars($unite_nom) ?>).
        </div>
    <?php endif; ?>

    <!-- Résumé global DÉTAILLÉ de l'unité -->
    <div class="dashboard-summary">
        <h3>Résumé général des formations - <?= htmlspecialchars($unite_nom) ?></h3>
        <div class="row mb-4">
            <!-- Formations réalisées -->
            <div class="col-md-2 col-sm-4 col-6 mb-3">
                <div class="dashboard-card bg-success text-white h-100">
                    <div class="dashboard-card-body text-center">
                        <i class="fas fa-check-circle fa-2x mb-2"></i>
                        <h4 class="mb-0"><?= isset($donnees_global['FORMATIONS_REALISEES']) ? $donnees_global['FORMATIONS_REALISEES'] : '0' ?></h4>
                        <p class="mb-0 small">Formations réalisées</p>
                    </div>
                </div>
            </div>
            
            <!-- Formations hors plan -->
            <div class="col-md-2 col-sm-4 col-6 mb-3">
                <div class="dashboard-card bg-warning text-dark h-100">
                    <div class="dashboard-card-body text-center">
                        <i class="fas fa-lightbulb fa-2x mb-2"></i>
                        <h4 class="mb-0"><?= isset($donnees_global['FORMATIONS_HORS_PLAN']) ? $donnees_global['FORMATIONS_HORS_PLAN'] : '0' ?></h4>
                        <p class="mb-0 small">Formations hors plan</p>
                    </div>
                </div>
            </div>
            
            <!-- Formations non assistées -->
            <div class="col-md-2 col-sm-4 col-6 mb-3">
                <div class="dashboard-card bg-danger text-white h-100">
                    <div class="dashboard-card-body text-center">
                        <i class="fas fa-user-times fa-2x mb-2"></i>
                        <h4 class="mb-0"><?= isset($donnees_global['FORMATIONS_NON_ASSISTEES']) ? $donnees_global['FORMATIONS_NON_ASSISTEES'] : '0' ?></h4>
                        <p class="mb-0 small">Non assistées</p>
                    </div>
                </div>
            </div>
            
            <!-- Formations reportées -->
            <div class="col-md-2 col-sm-4 col-6 mb-3">
                <div class="dashboard-card bg-secondary text-white h-100">
                    <div class="dashboard-card-body text-center">
                        <i class="fas fa-calendar-times fa-2x mb-2"></i>
                        <h4 class="mb-0"><?= isset($donnees_global['FORMATIONS_REPORTEES']) ? $donnees_global['FORMATIONS_REPORTEES'] : '0' ?></h4>
                        <p class="mb-0 small">Formations reportées</p>
                    </div>
                </div>
            </div>
            
            <!-- Formations en cours -->
            <div class="col-md-2 col-sm-4 col-6 mb-3">
                <div class="dashboard-card bg-primary text-white h-100">
                    <div class="dashboard-card-body text-center">
                        <i class="fas fa-play-circle fa-2x mb-2"></i>
                        <h4 class="mb-0"><?= isset($donnees_global['FORMATIONS_EN_COURS']) ? $donnees_global['FORMATIONS_EN_COURS'] : '0' ?></h4>
                        <p class="mb-0 small">En cours</p>
                    </div>
                </div>
            </div>
            
            <!-- Formations en attente -->
            <div class="col-md-2 col-sm-4 col-6 mb-3">
                <div class="dashboard-card bg-dark text-white h-100">
                    <div class="dashboard-card-body text-center">
                        <i class="fas fa-hourglass-half fa-2x mb-2"></i>
                        <h4 class="mb-0"><?= isset($donnees_global['FORMATIONS_EN_ATTENTE']) ? $donnees_global['FORMATIONS_EN_ATTENTE'] : '0' ?></h4>
                        <p class="mb-0 small">En attente</p>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Résumé des inscriptions -->
        <h3>Résumé général des inscriptions - <?= htmlspecialchars($unite_nom) ?></h3>
        <div class="row">
            <div class="col-md-3 col-sm-6 mb-3">
                <div class="dashboard-flex-card success-border">
                    <i class="fas fa-clipboard-list fa-2x dashboard-text-success me-3"></i>
                    <div>
                        <h5 class="mb-0"><?= isset($donnees_global['INSCRIPTIONS_ACCEPTEES']) ? $donnees_global['INSCRIPTIONS_ACCEPTEES'] : '0' ?></h5>
                        <p class="dashboard-text-muted mb-0">Inscriptions acceptées</p>
                    </div>
                </div>
            </div>
            <div class="col-md-3 col-sm-6 mb-3">
                <div class="dashboard-flex-card danger-border">
                    <i class="fas fa-times-circle fa-2x text-danger me-3"></i>
                    <div>
                        <h5 class="mb-0"><?= isset($donnees_global['INSCRIPTIONS_REFUSES']) ? $donnees_global['INSCRIPTIONS_REFUSES'] : '0' ?></h5>
                        <p class="dashboard-text-muted mb-0">Inscriptions refusées</p>
                    </div>
                </div>
            </div>
            <div class="col-md-3 col-sm-6 mb-3">
                <div class="dashboard-flex-card warning-border">
                    <i class="fas fa-clock fa-2x text-warning me-3"></i>
                    <div>
                        <h5 class="mb-0"><?= isset($donnees_global['INSCRIPTIONS_ATTENTE']) ? $donnees_global['INSCRIPTIONS_ATTENTE'] : '0' ?></h5>
                        <p class="dashboard-text-muted mb-0">Inscriptions en attente</p>
                    </div>
                </div>
            </div>
            <div class="col-md-3 col-sm-6 mb-3">
                <div class="dashboard-flex-card info-border">
                    <i class="fas fa-percentage fa-2x dashboard-text-info me-3"></i>
                    <div>
                        <h5 class="mb-0"><?= $taux_conversion ?>%</h5>
                        <p class="dashboard-text-muted mb-0">Taux de conversion</p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Graphiques pour cette unité -->
    <div class="row mb-4">
        <!-- Graphique des formations par statut -->
        <div class="col-lg-6">
            <div class="dashboard-card">
                <div class="dashboard-card-header bg-primary text-white">
                    <h5 class="mb-0"><i class="fas fa-chart-pie me-2"></i> Répartition des formations - <?= htmlspecialchars($unite_nom) ?></h5>
                </div>
                <div class="dashboard-card-body">
                    <div class="dashboard-chart-container">
                        <canvas id="formationsStatusChart" height="200"></canvas>
                    </div>
                </div>
            </div>
        </div>

        <!-- Graphique des inscriptions par statut -->
        <div class="col-lg-6">
            <div class="dashboard-card">
                <div class="dashboard-card-header bg-success text-white">
                    <h5 class="mb-0"><i class="fas fa-chart-pie me-2"></i> Répartition des inscriptions - <?= htmlspecialchars($unite_nom) ?></h5>
                </div>
                <div class="dashboard-card-body">
                    <div class="dashboard-chart-container">
                        <canvas id="inscriptionsStatusChart" height="200"></canvas>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Statistiques détaillées par direction -->
    <div class="row">
        <div class="col-12">
            <h3 class="mb-4">
                <i class="fas fa-sitemap me-2"></i>
                Détails par Direction
            </h3>
        </div>
        
        <?php
        // Vérifier si des résultats existent
        $has_results = false;
        $directions_data = [];
        
        // Récupérer tous les résultats
        while ($row = oci_fetch_assoc($stid)) {
            $has_results = true;
            $directions_data[] = $row;
        }
        
        if ($has_results):
            foreach ($directions_data as $row):
        ?>
        
        <div class="col-lg-6 col-md-12 mb-4">
            <div class="dashboard-card h-100">
                <div class="dashboard-card-header bg-secondary text-white">
                    <h6 class="mb-0">
                        <i class="fas fa-building me-2"></i>
                        <?= htmlspecialchars($row['NOM_DIRECTION']) ?>
                    </h6>
                </div>
                <div class="dashboard-card-body">
                    <!-- Statistiques des formations détaillées -->
                    <h6 class="dashboard-text-primary mb-3"><i class="fas fa-chalkboard-teacher me-2"></i>Formations</h6>
                    <div class="row mb-3">
                        <div class="col-4">
                            <div class="text-center">
                                <div class="h5 mb-1 dashboard-text-success"><?= $row['FORMATIONS_REALISEES'] ?></div>
                                <small class="dashboard-text-muted">Réalisées</small>
                            </div>
                        </div>
                        <div class="col-4">
                            <div class="text-center">
                                <div class="h5 mb-1 text-warning"><?= $row['FORMATIONS_HORS_PLAN'] ?></div>
                                <small class="dashboard-text-muted">Hors plan</small>
                            </div>
                        </div>
                        <div class="col-4">
                            <div class="text-center">
                                <div class="h5 mb-1 text-danger"><?= $row['FORMATIONS_NON_ASSISTEES'] ?></div>
                                <small class="dashboard-text-muted">Non assistées</small>
                            </div>
                        </div>
                    </div>
                    
                    <div class="row mb-3">
                        <div class="col-4">
                            <div class="text-center">
                                <div class="h5 mb-1 text-secondary"><?= $row['FORMATIONS_REPORTEES'] ?></div>
                                <small class="dashboard-text-muted">Reportées</small>
                            </div>
                        </div>
                        <div class="col-4">
                            <div class="text-center">
                                <div class="h5 mb-1 dashboard-text-primary"><?= $row['FORMATIONS_EN_COURS'] ?></div>
                                <small class="dashboard-text-muted">En cours</small>
                            </div>
                        </div>
                        <div class="col-4">
                            <div class="text-center">
                                <div class="h5 mb-1 text-dark"><?= $row['FORMATIONS_EN_ATTENTE'] ?></div>
                                <small class="dashboard-text-muted">En attente</small>
                            </div>
                        </div>
                    </div>
                    
                    <hr class="my-3">
                    
                    <!-- Statistiques des inscriptions détaillées -->
                    <h6 class="dashboard-text-primary mb-3"><i class="fas fa-user-check me-2"></i>Inscriptions</h6>
                    <div class="d-flex justify-content-between mb-2">
                        <span class="dashboard-text-success">
                            <i class="fas fa-check-circle me-1"></i>Acceptées
                        </span>
                        <strong class="dashboard-text-success"><?= $row['INSCRIPTIONS_ACCEPTEES'] ?></strong>
                    </div>
                    <div class="d-flex justify-content-between mb-2">
                        <span class="text-danger">
                            <i class="fas fa-times-circle me-1"></i>Refusées
                        </span>
                        <strong class="text-danger"><?= $row['INSCRIPTIONS_REFUSES'] ?></strong>
                    </div>
                    <div class="d-flex justify-content-between mb-2">
                        <span class="text-warning">
                            <i class="fas fa-clock me-1"></i>En attente
                        </span>
                        <strong class="text-warning"><?= $row['INSCRIPTIONS_ATTENTE'] ?></strong>
                    </div>
                    <hr class="my-2">
                    <div class="d-flex justify-content-between">
                        <span class="dashboard-text-info">
                            <i class="fas fa-sum me-1"></i>Total inscriptions
                        </span>
                        <strong class="dashboard-text-info"><?= $row['TOTAL_INSCRIPTIONS'] ?></strong>
                    </div>
                </div>
                
                <div class="card-footer">
                    <small class="dashboard-text-muted">
                        <i class="fas fa-chart-line me-1"></i>
                        <strong><?= $row['TOTAL_FORMATIONS'] ?></strong> formation(s) • 
                        <strong><?= $row['TOTAL_INSCRIPTIONS'] ?></strong> inscription(s)
                    </small>
                </div>
            </div>
        </div>
        
        <?php 
            endforeach;
        else: 
        ?>
        
        <div class="col-12">
            <div class="dashboard-alert alert-info text-center">
                <i class="fas fa-info-circle fa-2x mb-3"></i>
                <h5>Aucune donnée disponible</h5>
                <p class="mb-0">
                    Aucune direction avec des formations ou inscriptions n'a été trouvée 
                    pour l'année <?= htmlspecialchars($annee) ?> dans l'unité 
                    <strong><?= htmlspecialchars($unite_nom) ?></strong>.
                </p>
            </div>
        </div>
        
        <?php endif; ?>
    </div>
</div>

<script>
document.addEventListener("DOMContentLoaded", function() {
    console.log("Initialisation des graphiques détaillés...");
    
    // Données globales de l'unité
    const formations_realisees = <?= isset($donnees_global['FORMATIONS_REALISEES']) ? $donnees_global['FORMATIONS_REALISEES'] : 0 ?>;
    const formations_hors_plan = <?= isset($donnees_global['FORMATIONS_HORS_PLAN']) ? $donnees_global['FORMATIONS_HORS_PLAN'] : 0 ?>;
    const formations_non_assistees = <?= isset($donnees_global['FORMATIONS_NON_ASSISTEES']) ? $donnees_global['FORMATIONS_NON_ASSISTEES'] : 0 ?>;
    const formations_reportees = <?= isset($donnees_global['FORMATIONS_REPORTEES']) ? $donnees_global['FORMATIONS_REPORTEES'] : 0 ?>;
    const formations_en_cours = <?= isset($donnees_global['FORMATIONS_EN_COURS']) ? $donnees_global['FORMATIONS_EN_COURS'] : 0 ?>;
    const formations_en_attente = <?= isset($donnees_global['FORMATIONS_EN_ATTENTE']) ? $donnees_global['FORMATIONS_EN_ATTENTE'] : 0 ?>;
    
    const inscriptions_acceptees = <?= isset($donnees_global['INSCRIPTIONS_ACCEPTEES']) ? $donnees_global['INSCRIPTIONS_ACCEPTEES'] : 0 ?>;
    const inscriptions_refusees = <?= isset($donnees_global['INSCRIPTIONS_REFUSES']) ? $donnees_global['INSCRIPTIONS_REFUSES'] : 0 ?>;
    const inscriptions_attente = <?= isset($donnees_global['INSCRIPTIONS_ATTENTE']) ? $donnees_global['INSCRIPTIONS_ATTENTE'] : 0 ?>;
    
    console.log("Données unité:", {
        formations: { formations_realisees, formations_hors_plan, formations_non_assistees, formations_reportees, formations_en_cours, formations_en_attente },
        inscriptions: { inscriptions_acceptees, inscriptions_refusees, inscriptions_attente }
    });

    // 1. Graphique de répartition des formations par statut pour cette unité
    const formationsStatusCtx = document.getElementById('formationsStatusChart');
    if (formationsStatusCtx) {
        const formationsStatusChart = formationsStatusCtx.getContext('2d');
        
        new Chart(formationsStatusChart, {
            type: 'doughnut',
            data: {
                labels: ['Réalisées', 'Hors plan', 'Non assistées', 'Reportées', 'En cours', 'En attente'],
                datasets: [{
                    data: [formations_realisees, formations_hors_plan, formations_non_assistees, formations_reportees, formations_en_cours, formations_en_attente],
                    backgroundColor: [
                        'rgba(40, 167, 69, 0.8)',   // Vert pour réalisées
                        'rgba(255, 193, 7, 0.8)',   // Jaune pour hors plan
                        'rgba(220, 53, 69, 0.8)',   // Rouge pour non assistées
                        'rgba(108, 117, 125, 0.8)', // Gris pour reportées
                        'rgba(0, 123, 255, 0.8)',   // Bleu pour en cours
                        'rgba(52, 58, 64, 0.8)'     // Noir pour en attente
                    ],
                    borderColor: [
                        'rgba(40, 167, 69, 1)',
                        'rgba(255, 193, 7, 1)',
                        'rgba(220, 53, 69, 1)',
                        'rgba(108, 117, 125, 1)',
                        'rgba(0, 123, 255, 1)',
                        'rgba(52, 58, 64, 1)'
                    ],
                    borderWidth: 2
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        position: 'bottom',
                        labels: {
                            padding: 15,
                            usePointStyle: true,
                            font: { size: 12 }
                        }
                    },
                    tooltip: {
                        callbacks: {
                            label: function(context) {
                                const total = formations_realisees + formations_hors_plan + formations_non_assistees + formations_reportees + formations_en_cours + formations_en_attente;
                                const percentage = total > 0 ? Math.round((context.raw / total) * 100) : 0;
                                return `${context.label}: ${context.raw} (${percentage}%)`;
                            }
                        }
                    }
                }
            }
        });
        console.log("Graphique formations de l'unité créé");
    }

    // 2. Graphique de répartition des inscriptions par statut pour cette unité
    const inscriptionsStatusCtx = document.getElementById('inscriptionsStatusChart');
    if (inscriptionsStatusCtx) {
        const inscriptionsStatusChart = inscriptionsStatusCtx.getContext('2d');
        
        new Chart(inscriptionsStatusChart, {
            type: 'doughnut',
            data: {
                labels: ['Acceptées', 'Refusées', 'En attente'],
                datasets: [{
                    data: [inscriptions_acceptees, inscriptions_refusees, inscriptions_attente],
                    backgroundColor: [
                        'rgba(40, 167, 69, 0.8)',
                        'rgba(220, 53, 69, 0.8)',
                        'rgba(255, 193, 7, 0.8)'
                    ],
                    borderColor: [
                        'rgba(40, 167, 69, 1)',
                        'rgba(220, 53, 69, 1)',
                        'rgba(255, 193, 7, 1)'
                    ],
                    borderWidth: 2
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        position: 'bottom',
                        labels: {
                            padding: 15,
                            usePointStyle: true,
                            font: { size: 12 }
                        }
                    },
                    tooltip: {
                        callbacks: {
                            label: function(context) {
                                const total = inscriptions_acceptees + inscriptions_refusees + inscriptions_attente;
                                const percentage = total > 0 ? Math.round((context.raw / total) * 100) : 0;
                                return `${context.label}: ${context.raw} (${percentage}%)`;
                            }
                        }
                    }
                }
            }
        });
        console.log("Graphique inscriptions de l'unité créé");
    }

    console.log("Graphiques détaillés initialisés");
});
</script>


<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="../formation_js/iconnavbar.js"> </script>

</body>
</html><?php oci_close($conn); ?>