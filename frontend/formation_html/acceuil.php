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

// Récupération du rôle de l'utilisateur
$role = $_SESSION['role'];
$unite_id = $_SESSION['unite'];



$is_rpc = ($unite_id == 9); 
$accesToutesUnites = $is_rpc && in_array($role, ['admin', 'admin formation', 'service formation']);
$accesDashboardComplet = $accesToutesUnites;


// Vérifiez si le formulaire de sélection est soumis
$statType = isset($_GET['statType']) ? $_GET['statType'] : ($role == 'admin' ? 'utilisateurs' : 'formations');

// CORRECTION : Statistiques des utilisateurs selon l'unité
if ($is_rpc) {
    // Si l'utilisateur est du siège RPC, récupérer toutes les statistiques
    $requete = "
        SELECT
            COUNT(*) AS total_utilisateurs,
            COUNT(CASE WHEN ROLE_AGENT = 'chef departement' THEN 1 END) AS total_chef_departement,
            COUNT(CASE WHEN ROLE_AGENT = 'directeur' THEN 1 END) AS total_directeur,
            COUNT(CASE WHEN ROLE_AGENT = 'admin' THEN 1 END) AS total_admin,
            COUNT(CASE WHEN ROLE_AGENT = 'admin formation' THEN 1 END) AS total_admin_formation,
            COUNT(CASE WHEN ROLE_AGENT = 'service formation' THEN 1 END) AS total_service_formation
        FROM AGENTUSER
    ";
} else {
    // Si l'utilisateur n'est pas du siège RPC, filtrer par son unité
    $requete = "
        SELECT
            COUNT(*) AS total_utilisateurs,
            COUNT(CASE WHEN ROLE_AGENT = 'chef departement' THEN 1 END) AS total_chef_departement,
            COUNT(CASE WHEN ROLE_AGENT = 'directeur' THEN 1 END) AS total_directeur,
            COUNT(CASE WHEN ROLE_AGENT = 'admin' THEN 1 END) AS total_admin,
            COUNT(CASE WHEN ROLE_AGENT = 'admin formation' THEN 1 END) AS total_admin_formation,
            COUNT(CASE WHEN ROLE_AGENT = 'service formation' THEN 1 END) AS total_service_formation
        FROM AGENTUSER
        WHERE UNITE = :unite_id
    ";
}

$statistiques = oci_parse($conn, $requete);

// Lier l'unité seulement si nécessaire
if (!$is_rpc) {
    oci_bind_by_name($statistiques, ":unite_id", $unite_id);
}

oci_execute($statistiques);
$donnees = oci_fetch_assoc($statistiques);

// Récupérer le nombre d'admins par unité (filtré selon les permissions)
$requete_admins = "
    SELECT PFE_UNITE.NOM AS NOM_UNITE, COUNT(*) AS nombre
    FROM AGENTUSER
    JOIN PFE_UNITE ON AGENTUSER.UNITE = PFE_UNITE.ID
    WHERE ROLE_AGENT = 'admin'
";
if (!$is_rpc) {
    $requete_admins .= " AND PFE_UNITE.ID = :unite_id";
}
$requete_admins .= " GROUP BY PFE_UNITE.NOM";

$admins = oci_parse($conn, $requete_admins);
if (!$is_rpc) {
    oci_bind_by_name($admins, ":unite_id", $unite_id);
}
oci_execute($admins);

// Requêtes similaires pour les autres rôles
$requete_admins_formation = "
    SELECT PFE_UNITE.NOM AS NOM_UNITE, COUNT(*) AS nombre
    FROM AGENTUSER
    JOIN PFE_UNITE ON AGENTUSER.UNITE = PFE_UNITE.ID
    WHERE ROLE_AGENT = 'admin formation'
";
if (!$is_rpc) {
    $requete_admins_formation .= " AND PFE_UNITE.ID = :unite_id";
}
$requete_admins_formation .= " GROUP BY PFE_UNITE.NOM";

$admins_formation = oci_parse($conn, $requete_admins_formation);
if (!$is_rpc) {
    oci_bind_by_name($admins_formation, ":unite_id", $unite_id);
}
oci_execute($admins_formation);

$requete_services_formation = "
    SELECT PFE_UNITE.NOM AS NOM_UNITE, COUNT(*) AS nombre
    FROM AGENTUSER
    JOIN PFE_UNITE ON AGENTUSER.UNITE = PFE_UNITE.ID
    WHERE ROLE_AGENT = 'service formation'
";
if (!$is_rpc) {
    $requete_services_formation .= " AND PFE_UNITE.ID = :unite_id";
}
$requete_services_formation .= " GROUP BY PFE_UNITE.NOM";

$services_formation = oci_parse($conn, $requete_services_formation);
if (!$is_rpc) {
    oci_bind_by_name($services_formation, ":unite_id", $unite_id);
}
oci_execute($services_formation);

// Récupération des directeurs par unité
$requete_directeurs = "
    SELECT PFE_UNITE.NOM AS NOM_UNITE, COUNT(*) AS nombre
    FROM AGENTUSER
    JOIN PFE_UNITE ON AGENTUSER.UNITE = PFE_UNITE.ID
    WHERE ROLE_AGENT = 'directeur'
";
if (!$is_rpc) {
    $requete_directeurs .= " AND PFE_UNITE.ID = :unite_id";
}
$requete_directeurs .= " GROUP BY PFE_UNITE.NOM";

$directeurs = oci_parse($conn, $requete_directeurs);
if (!$is_rpc) {
    oci_bind_by_name($directeurs, ":unite_id", $unite_id);
}
oci_execute($directeurs);

// Récupération des chefs de département par unité
$requete_chefs_departement = "
    SELECT PFE_UNITE.NOM AS NOM_UNITE, COUNT(*) AS nombre
    FROM AGENTUSER
    JOIN PFE_UNITE ON AGENTUSER.UNITE = PFE_UNITE.ID
    WHERE ROLE_AGENT = 'chef departement'
";
if (!$is_rpc) {
    $requete_chefs_departement .= " AND PFE_UNITE.ID = :unite_id";
}
$requete_chefs_departement .= " GROUP BY PFE_UNITE.NOM";

$chefs_departement = oci_parse($conn, $requete_chefs_departement);
if (!$is_rpc) {
    oci_bind_by_name($chefs_departement, ":unite_id", $unite_id);
}
oci_execute($chefs_departement);

// Récupération de toutes les unités pour les graphiques (filtré selon les permissions)
$requete_unites = "
    SELECT ID, NOM FROM PFE_UNITE
";
if (!$is_rpc) {
    $requete_unites .= " WHERE ID = :unite_id";
}
$requete_unites .= " ORDER BY NOM";

$unites = oci_parse($conn, $requete_unites);
if (!$is_rpc) {
    oci_bind_by_name($unites, ":unite_id", $unite_id);
}
oci_execute($unites);

$liste_unites = [];
while ($row = oci_fetch_assoc($unites)) {
    $liste_unites[$row['ID']] = $row['NOM'];
}

// Récupération du nombre total d'utilisateurs par unité (filtré selon les permissions)
$requete_users_par_unite = "
    SELECT PFE_UNITE.ID AS ID_UNITE, PFE_UNITE.NOM AS NOM_UNITE, COUNT(*) AS nombre
    FROM AGENTUSER
    JOIN PFE_UNITE ON AGENTUSER.UNITE = PFE_UNITE.ID
";
if (!$is_rpc) {
    $requete_users_par_unite .= " WHERE PFE_UNITE.ID = :unite_id";
}
$requete_users_par_unite .= " GROUP BY PFE_UNITE.ID, PFE_UNITE.NOM ORDER BY PFE_UNITE.NOM";

$users_par_unite = oci_parse($conn, $requete_users_par_unite);
if (!$is_rpc) {
    oci_bind_by_name($users_par_unite, ":unite_id", $unite_id);
}
oci_execute($users_par_unite);

$total_par_unite = [];
while ($row = oci_fetch_assoc($users_par_unite)) {
    $total_par_unite[$row['ID_UNITE']] = $row['NOMBRE'];
}

// Récupération des statistiques détaillées par rôle et par unité
$requete_detail_roles = "
    SELECT 
        PFE_UNITE.ID AS ID_UNITE, 
        PFE_UNITE.NOM AS NOM_UNITE, 
        ROLE_AGENT,
        COUNT(*) AS NOMBRE
    FROM AGENTUSER
    JOIN PFE_UNITE ON AGENTUSER.UNITE = PFE_UNITE.ID
";

if (!$is_rpc) { // Pour les utilisateurs qui ne sont pas du siège RPC
    $requete_detail_roles .= " WHERE PFE_UNITE.ID = :unite_id"; 
}

$requete_detail_roles .= " GROUP BY PFE_UNITE.ID, PFE_UNITE.NOM, ROLE_AGENT ORDER BY PFE_UNITE.NOM, ROLE_AGENT";

$detail_roles = oci_parse($conn, $requete_detail_roles);

// Lier l'unité seulement si nécessaire
if (!$is_rpc) {
    oci_bind_by_name($detail_roles, ":unite_id", $unite_id);
}

oci_execute($detail_roles);

// Initialisation de la structure des données
$stats_par_unite_et_role = [];
$roles = ['admin', 'admin formation', 'service formation', 'directeur', 'chef departement'];

foreach ($liste_unites as $id_unite => $nom_unite) {
    $stats_par_unite_et_role[$id_unite] = [
        'nom' => $nom_unite,
        'roles' => []
    ];

    foreach ($roles as $role_name) {
        $stats_par_unite_et_role[$id_unite]['roles'][$role_name] = 0;
    }
}

while ($row = oci_fetch_assoc($detail_roles)) {
    $id_unite = $row['ID_UNITE'];
    $role_name = strtolower($row['ROLE_AGENT']);
    if (isset($stats_par_unite_et_role[$id_unite]['roles'][$role_name])) {
        $stats_par_unite_et_role[$id_unite]['roles'][$role_name] = $row['NOMBRE'];
    }
}

// CORRECTION : Pour obtenir les totaux par rôle selon l'unité
$total_par_role = [];
foreach ($roles as $role_name) {
    $total_par_role[$role_name] = 0;
    if ($is_rpc) {
        // Si siège RPC, calculer le total de toutes les unités
        foreach ($stats_par_unite_et_role as $unite) {
            $total_par_role[$role_name] += $unite['roles'][$role_name];
        }
    } else {
        // Si autre unité, prendre seulement les stats de cette unité
        if (isset($stats_par_unite_et_role[$unite_id])) {
            $total_par_role[$role_name] = $stats_par_unite_et_role[$unite_id]['roles'][$role_name];
        }
    }
}

// Statistiques des formations et inscriptions
$annee = isset($_GET['annee']) ? $_GET['annee'] : date('Y');


// ==========================
// REQUÊTES CORRIGÉES POUR LES FORMATIONS ET INSCRIPTIONS AVEC NOUVELLES STATISTIQUES
// ==========================

// 1. STATISTIQUES GLOBALES (pour le résumé en haut) - AVEC NOUVELLES STATS
$sql_global = "
SELECT
    COUNT(DISTINCT CASE WHEN p.REALISE = 1 AND p.CONFIRMER = 1 AND p.EXERCICE = :annee THEN p.ID END) AS FORMATIONS_REALISEES,
    COUNT(DISTINCT CASE WHEN p.REALISE = 2 AND p.CONFIRMER = 1 AND p.EXERCICE = :annee THEN p.ID END) AS FORMATIONS_NON_ASSISTEES,
    COUNT(DISTINCT CASE WHEN p.REALISE = 0 AND p.CONFIRMER = 2 AND p.EXERCICE = :annee THEN p.ID END) AS FORMATIONS_REPORTEES,
    COUNT(DISTINCT CASE WHEN p.REALISE = 0 AND p.CONFIRMER = 1 AND p.EXERCICE = :annee THEN p.ID END) AS FORMATIONS_EN_COURS,
    COUNT(DISTINCT CASE WHEN p.REALISE = 0 AND p.CONFIRMER = 0 AND p.EXERCICE = :annee THEN p.ID END) AS FORMATIONS_EN_ATTENTE,
    COUNT(DISTINCT CASE WHEN p.REALISE = 1 AND p.EXTRA = 1 AND p.EXERCICE = :annee THEN p.ID END) AS FORMATIONS_HORS_PLAN,
    COUNT(DISTINCT CASE WHEN i.VAL_DIR = 1 AND i.VAL_FOR = 1 AND i.EXERCICE = :annee THEN i.ID END) AS INSCRIPTIONS_ACCEPTEES,
    COUNT(DISTINCT CASE WHEN (i.VAL_DIR = 2 OR i.VAL_FOR = 2) AND i.EXERCICE = :annee THEN i.ID END) AS INSCRIPTIONS_REFUSES,
    COUNT(DISTINCT CASE WHEN (i.VAL_DIR = 0 OR i.VAL_FOR = 0) AND i.EXERCICE = :annee THEN i.ID END) AS INSCRIPTIONS_ATTENTE,
    COUNT(DISTINCT CASE WHEN i.EXERCICE = :annee THEN i.ID END) AS TOTAL_INSCRIPTIONS,
    COUNT(DISTINCT CASE WHEN p.EXERCICE = :annee THEN p.ID END) AS TOTAL_FORMATIONS
FROM PFE_PLAN p
LEFT JOIN PFE_INFO_PERSON pers ON p.ID_PERSON = pers.ID
LEFT JOIN PFE_NOUV_INSC i ON i.EXERCICE = :annee AND i.ID_PER = pers.ID
WHERE 
    (p.EXERCICE = :annee OR i.EXERCICE = :annee)
";

// Si l'utilisateur n'a pas accès à toutes les unités, filtrer par son unité
if (!$accesToutesUnites) {
    $sql_global .= " AND pers.ID_UNITE = :unite_id";
}

$stid_global = oci_parse($conn, $sql_global);
oci_bind_by_name($stid_global, ":annee", $annee);

if (!$accesToutesUnites) {
    oci_bind_by_name($stid_global, ":unite_id", $unite_id);
}

$result_global = oci_execute($stid_global);

if (!$result_global) {
    $e = oci_error($stid_global);
    echo "Erreur lors de l'exécution de la requête globale : " . $e['message'];
} else {
    $donnees_global = oci_fetch_assoc($stid_global);
}

// 2. STATISTIQUES DÉTAILLÉES PAR UNITÉ (pour le tableau en bas) - AVEC NOUVELLES STATS
$sql_detail = "
SELECT
    uni.ID AS ID_UNITE,
    uni.NOM AS NOM_UNITE,
    COUNT(DISTINCT CASE WHEN plan.REALISE = 1 AND plan.CONFIRMER = 1 AND plan.EXERCICE = :annee THEN plan.ID END) AS FORMATIONS_REALISEES,
    COUNT(DISTINCT CASE WHEN plan.REALISE = 2 AND plan.CONFIRMER = 1 AND plan.EXERCICE = :annee THEN plan.ID END) AS FORMATIONS_NON_ASSISTEES,
    COUNT(DISTINCT CASE WHEN plan.REALISE = 0 AND plan.CONFIRMER = 2 AND plan.EXERCICE = :annee THEN plan.ID END) AS FORMATIONS_REPORTEES,
    COUNT(DISTINCT CASE WHEN plan.REALISE = 0 AND plan.CONFIRMER = 1 AND plan.EXERCICE = :annee THEN plan.ID END) AS FORMATIONS_EN_COURS,
    COUNT(DISTINCT CASE WHEN plan.REALISE = 0 AND plan.CONFIRMER = 0 AND plan.EXERCICE = :annee THEN plan.ID END) AS FORMATIONS_EN_ATTENTE,
    COUNT(DISTINCT CASE WHEN plan.REALISE = 1 AND plan.EXTRA = 1 AND plan.EXERCICE = :annee THEN plan.ID END) AS FORMATIONS_HORS_PLAN,
    COUNT(DISTINCT CASE WHEN insc.VAL_DIR = 1 AND insc.VAL_FOR = 1 AND insc.EXERCICE = :annee THEN insc.ID END) AS INSCRIPTIONS_ACCEPTEES,
    COUNT(DISTINCT CASE WHEN (insc.VAL_DIR = 2 OR insc.VAL_FOR = 2) AND insc.EXERCICE = :annee THEN insc.ID END) AS INSCRIPTIONS_REFUSES,
    COUNT(DISTINCT CASE WHEN (insc.VAL_DIR = 0 OR insc.VAL_FOR = 0) AND insc.EXERCICE = :annee THEN insc.ID END) AS INSCRIPTIONS_ATTENTE,
    COUNT(DISTINCT CASE WHEN insc.EXERCICE = :annee THEN insc.ID END) AS TOTAL_INSCRIPTIONS,
    COUNT(DISTINCT CASE WHEN plan.EXERCICE = :annee THEN plan.ID END) AS TOTAL_FORMATIONS,
    COUNT(DISTINCT 
        CASE WHEN 
            (
                (plan.EXERCICE = :annee) OR 
                (insc.ID IS NOT NULL AND insc.EXERCICE = :annee)
            ) 
            THEN dir.ID 
        END
    ) AS NOMBRE_DIRECTIONS_ACTIVES
FROM PFE_UNITE uni
LEFT JOIN PFE_INFO_PERSON pers ON pers.ID_UNITE = uni.ID
LEFT JOIN PFE_DIRECTION dir ON pers.ID_DIRECTION = dir.ID
LEFT JOIN PFE_PLAN plan ON plan.ID_PERSON = pers.ID
LEFT JOIN PFE_NOUV_INSC insc ON insc.ID_PER = pers.ID
WHERE 1=1
";

// Si l'utilisateur n'est pas du siège RPC, filtrer par son unité
if (!$accesToutesUnites) {
    $sql_detail .= " AND uni.ID = :unite_id";
}

$sql_detail .= "
GROUP BY uni.ID, uni.NOM
HAVING (
    COUNT(DISTINCT CASE WHEN plan.EXERCICE = :annee THEN plan.ID END) > 0
    OR COUNT(DISTINCT CASE WHEN insc.EXERCICE = :annee THEN insc.ID END) > 0
)
ORDER BY uni.NOM
";

$stid_detail = oci_parse($conn, $sql_detail);
oci_bind_by_name($stid_detail, ":annee", $annee);

if (!$accesToutesUnites) {
    oci_bind_by_name($stid_detail, ":unite_id", $unite_id);
}

$result_detail = oci_execute($stid_detail);

if (!$result_detail) {
    $e = oci_error($stid_detail);
    echo "Erreur lors de l'exécution de la requête détaillée : " . $e['message'];
}



// 4. TOP 5 DES DIRECTIONS AVEC LE PLUS D'INSCRIPTIONS (filtré selon les permissions)
$sql_top_directions = "
SELECT
    d.NOM AS nom_direction,
    COUNT(DISTINCT i.ID) AS nb_inscriptions
FROM PFE_NOUV_INSC i
JOIN PFE_INFO_PERSON pers ON i.ID_PER = pers.ID
JOIN PFE_DIRECTION d ON pers.ID_DIRECTION = d.ID
WHERE i.EXERCICE = :annee
";

if (!$accesToutesUnites) {
    $sql_top_directions .= " AND pers.ID_UNITE = :unite_id";
}

$sql_top_directions .= " GROUP BY d.NOM ORDER BY nb_inscriptions DESC FETCH FIRST 5 ROWS ONLY";

$stid_top_directions = oci_parse($conn, $sql_top_directions);
oci_bind_by_name($stid_top_directions, ":annee", $annee);

if (!$accesToutesUnites) {
    oci_bind_by_name($stid_top_directions, ":unite_id", $unite_id);
}

$result_top_directions = oci_execute($stid_top_directions);
$top_directions = [];

if ($result_top_directions) {
    while ($row = oci_fetch_assoc($stid_top_directions)) {
        $top_directions[] = $row;
    }
}

// 5. COMPARAISON AVEC L'ANNÉE PRÉCÉDENTE (avec nouvelles stats)
$annee_precedente = $annee - 1;

$sql_comparaison_annees = "
SELECT
    COUNT(DISTINCT CASE WHEN p.REALISE = 1 AND p.CONFIRMER = 1 AND p.EXERCICE = :annee_actuelle THEN p.ID END) AS formations_realisees_actuelle,
    COUNT(DISTINCT CASE WHEN i.VAL_DIR = 1 AND i.VAL_FOR = 1 AND i.EXERCICE = :annee_actuelle THEN i.ID END) AS inscriptions_acceptees_actuelle,
    COUNT(DISTINCT CASE WHEN p.REALISE = 1 AND p.CONFIRMER = 1 AND p.EXERCICE = :annee_precedente THEN p.ID END) AS formations_realisees_precedente,
    COUNT(DISTINCT CASE WHEN i.VAL_DIR = 1 AND i.VAL_FOR = 1 AND i.EXERCICE = :annee_precedente THEN i.ID END) AS inscriptions_acceptees_precedente,
    COUNT(DISTINCT CASE WHEN p.EXERCICE = :annee_actuelle THEN p.ID END) AS total_formations_actuelle,
    COUNT(DISTINCT CASE WHEN p.EXERCICE = :annee_precedente THEN p.ID END) AS total_formations_precedente
FROM PFE_PLAN p
LEFT JOIN PFE_INFO_PERSON pers ON p.ID_PERSON = pers.ID
LEFT JOIN PFE_NOUV_INSC i ON (i.EXERCICE = :annee_actuelle OR i.EXERCICE = :annee_precedente) AND i.ID_PER = pers.ID
WHERE 
    (p.EXERCICE = :annee_actuelle OR p.EXERCICE = :annee_precedente OR i.EXERCICE = :annee_actuelle OR i.EXERCICE = :annee_precedente)
";

if (!$accesToutesUnites) {
    $sql_comparaison_annees .= " AND pers.ID_UNITE = :unite_id";
}

$stid_comparaison = oci_parse($conn, $sql_comparaison_annees);
oci_bind_by_name($stid_comparaison, ":annee_actuelle", $annee);
oci_bind_by_name($stid_comparaison, ":annee_precedente", $annee_precedente);

if (!$accesToutesUnites) {
    oci_bind_by_name($stid_comparaison, ":unite_id", $unite_id);
}

$result_comparaison = oci_execute($stid_comparaison);
$comparaison_annees = [];

if ($result_comparaison) {
    $comparaison_annees = oci_fetch_assoc($stid_comparaison);
}

// CALCUL DU TAUX DE CONVERSION
$taux_conversion = 0;
if (isset($donnees_global['TOTAL_INSCRIPTIONS']) && $donnees_global['TOTAL_INSCRIPTIONS'] > 0) {
    $taux_conversion = round(($donnees_global['INSCRIPTIONS_ACCEPTEES'] / $donnees_global['TOTAL_INSCRIPTIONS']) * 100);
}

// RÉPARTITION DES UTILISATEURS PAR RÔLE (pour les admins)
if ($role === 'admin') {
    $utilisateurs_par_role = [
        [
            'role' => 'Chefs de département',
            'nombre' => $donnees['TOTAL_CHEF_DEPARTEMENT']
        ],
        [
            'role' => 'Directeurs',
            'nombre' => $donnees['TOTAL_DIRECTEUR']
        ],
        [
            'role' => 'Admins',
            'nombre' => $donnees['TOTAL_ADMIN']
        ],
        [
            'role' => 'Admins formation',
            'nombre' => $donnees['TOTAL_ADMIN_FORMATION']
        ],
        [
            'role' => 'Services formation',
            'nombre' => $donnees['TOTAL_SERVICE_FORMATION']
        ]
    ];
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
    <link rel="stylesheet" href="../formation_css/navbar.css?v=2">
    <link rel="stylesheet" href="../formation_css/acceuil.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <link rel="icon" type="image/x-icon" href="../images/logotrans.png">
    <script src="https://kit.fontawesome.com/96dcb489df.js" crossorigin="anonymous"></script>
    <title>Acceuil</title>
</head>
<body>

<?php include 'navbar.php'; ?>

<?php if ($statType == 'formations' && in_array($role, ['admin', 'admin formation', 'service formation'])) : ?>
  <div class="dashboard-container">
    <div class="stats-header">
         <h2 class="titre">
    Statistiques des Formations/Inscriptions - <?= htmlspecialchars($annee) ?>
    <?php if (!$accesToutesUnites): ?>
        <small class="text-primary">(<?= htmlspecialchars($liste_unites[$unite_id] ?? 'Votre unité') ?>)</small>
    <?php else: ?>
        <br><small class="text-success">(Vue globale)</small>
    <?php endif; ?>
</h2>

        <div>
            <?php if ($role === 'admin') : ?>
            <form method="get" style="display: inline-block;">
                <select name="statType" id="statType" onchange="this.form.submit()" class="form-select">
                    <option value="formations" <?= $statType == 'formations' ? 'selected' : '' ?>>Stat Formations</option>
                    <option value="utilisateurs" <?= $statType == 'utilisateurs' ? 'selected' : '' ?>>Stat Utilisateurs</option>
                </select>
            </form>
            <?php endif; ?>

            <form method="get" style="display: inline-block; margin-left: 10px;">
                <input type="hidden" name="statType" value="<?= $statType ?>">
                <select name="annee" id="annee" onchange="this.form.submit()" class="form-select">
                    <?php
                      $currentYear = date('Y');
                    $selectedYear = isset($_GET['annee']) ? $_GET['annee'] : $currentYear;
                    for ($y = $currentYear; $y >= $currentYear - 2; $y--) {
                        echo "<option value='$y'" . ($selectedYear == $y ? ' selected' : '') . ">$y</option>";
                    }
                    ?>
                </select>
            </form>
        </div>
    </div>

 <!-- Alert améliorée pour indiquer le niveau d'accès -->
<?php if (!$accesToutesUnites): ?>
    <div class="dashboard-alert alert-info mb-4">
        <i class="fas fa-info-circle me-2"></i>
        <strong>Portée des données :</strong> Vous consultez uniquement les statistiques de votre unité : 
        <strong><?= htmlspecialchars($liste_unites[$unite_id] ?? 'Votre unité') ?></strong>
    </div>
<?php else: ?>
    <div class="dashboard-alert alert-success mb-4">
        <i class="fas fa-globe me-2"></i>
        <strong>Vue administrative globale :</strong> Vous consultez les statistiques de toutes les unités en tant qu'utilisateur autorisé du siège RPC.
    </div>
<?php endif; ?>

<?php

// Réexécuter la requête pour calculer les vrais totaux
oci_execute($stid_detail);

// Variables pour les totaux corrects
$total_formations_realisees_correct = 0;
$total_formations_non_assistees_correct = 0;
$total_formations_reportees_correct = 0;
$total_formations_en_cours_correct = 0;
$total_formations_en_attente_correct = 0;
$total_formations_hors_plan_correct = 0;
$total_inscriptions_acceptees_correct = 0;
$total_inscriptions_refusees_correct = 0;
$total_inscriptions_attente_correct = 0;

// Parcourir les résultats pour calculer les totaux corrects
while ($row = oci_fetch_assoc($stid_detail)) {
    // Vérifier si on doit inclure cette ligne selon les permissions
    if ($accesToutesUnites || $row['ID_UNITE'] == $unite_id) {
        $total_formations_realisees_correct += $row['FORMATIONS_REALISEES'];
        $total_formations_non_assistees_correct += $row['FORMATIONS_NON_ASSISTEES'];
        $total_formations_reportees_correct += $row['FORMATIONS_REPORTEES'];
        $total_formations_en_cours_correct += $row['FORMATIONS_EN_COURS'];
        $total_formations_en_attente_correct += $row['FORMATIONS_EN_ATTENTE'];
        $total_formations_hors_plan_correct += $row['FORMATIONS_HORS_PLAN'];
        $total_inscriptions_acceptees_correct += $row['INSCRIPTIONS_ACCEPTEES'];
        $total_inscriptions_refusees_correct += $row['INSCRIPTIONS_REFUSES'];
        $total_inscriptions_attente_correct += $row['INSCRIPTIONS_ATTENTE'];
    }
}

// Calculer le taux de conversion 
$total_inscriptions_correct = $total_inscriptions_acceptees_correct + $total_inscriptions_refusees_correct + $total_inscriptions_attente_correct;
$taux_conversion_correct = $total_inscriptions_correct > 0 ? round(($total_inscriptions_acceptees_correct / $total_inscriptions_correct) * 100, 1) : 0;
?>

    <!-- Résumé du tableau de bord DÉTAILLÉ -->
    <div class="dashboard-summary">
        <h3>Résumé général des formations</h3>
        <div class="row mb-4">
            <!-- Formations réalisées -->
            <div class="col-md-2 col-sm-4 col-6 mb-3">
                <div class="dashboard-card bg-success text-white h-100">
                    <div class="dashboard-card-body text-center">
                        <i class="fas fa-check-circle fa-2x mb-2"></i>
                        <h4 class="mb-0"><?= $total_formations_realisees_correct ?></h4>
                        <p class="mb-0 small">Formations réalisées</p>
                    </div>
                </div>
            </div>
            
            <!-- Formations hors plan -->
            <div class="col-md-2 col-sm-4 col-6 mb-3">
                <div class="dashboard-card bg-warning text-dark h-100">
                    <div class="dashboard-card-body text-center">
                        <i class="fas fa-lightbulb fa-2x mb-2"></i>
                        <h4 class="mb-0"><?= $total_formations_hors_plan_correct ?></h4>
                        <p class="mb-0 small">Formations hors plan</p>
                    </div>
                </div>
            </div>
            
            <!-- Formations non assistées -->
            <div class="col-md-2 col-sm-4 col-6 mb-3">
                <div class="dashboard-card bg-danger text-white h-100">
                    <div class="dashboard-card-body text-center">
                        <i class="fas fa-user-times fa-2x mb-2"></i>
                        <h4 class="mb-0"><?= $total_formations_non_assistees_correct ?></h4>
                        <p class="mb-0 small">Non assistées</p>
                    </div>
                </div>
            </div>
            
            <!-- Formations reportées -->
            <div class="col-md-2 col-sm-4 col-6 mb-3">
                <div class="dashboard-card bg-secondary text-white h-100">
                    <div class="dashboard-card-body text-center">
                        <i class="fas fa-calendar-times fa-2x mb-2"></i>
                        <h4 class="mb-0"><?= $total_formations_reportees_correct ?></h4>
                        <p class="mb-0 small">Formations reportées</p>
                    </div>
                </div>
            </div>
            
            <!-- Formations en cours -->
            <div class="col-md-2 col-sm-4 col-6 mb-3">
                <div class="dashboard-card bg-primary text-white h-100">
                    <div class="dashboard-card-body text-center">
                        <i class="fas fa-play-circle fa-2x mb-2"></i>
                        <h4 class="mb-0"><?= $total_formations_en_cours_correct ?></h4>
                        <p class="mb-0 small">En cours</p>
                    </div>
                </div>
            </div>
            
            <!-- Formations en attente -->
            <div class="col-md-2 col-sm-4 col-6 mb-3">
                <div class="dashboard-card bg-dark text-white h-100">
                    <div class="dashboard-card-body text-center">
                        <i class="fas fa-hourglass-half fa-2x mb-2"></i>
                        <h4 class="mb-0"><?= $total_formations_en_attente_correct ?></h4>
                        <p class="mb-0 small">En attente</p>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Résumé des inscriptions  -->
       <h3>Résumé général des inscriptions</h3>
<div class="row">
    <div class="col-md-3 col-sm-6 mb-3">
        <div class="dashboard-flex-card success-border">
            <i class="fas fa-clipboard-list fa-2x text-success me-3"></i>
            <div>
                <h5 class="mb-0"><?= $total_inscriptions_acceptees_correct ?></h5>
                <p class="text-muted mb-0">Inscriptions acceptées</p>
            </div>
        </div>
    </div>
    <div class="col-md-3 col-sm-6 mb-3">
        <div class="dashboard-flex-card danger-border">
            <i class="fas fa-times-circle fa-2x text-danger me-3"></i>
            <div>
                <h5 class="mb-0"><?= $total_inscriptions_refusees_correct ?></h5>
                <p class="text-muted mb-0">Inscriptions refusées</p>
            </div>
        </div>
    </div>
    <div class="col-md-3 col-sm-6 mb-3">
        <div class="dashboard-flex-card warning-border">
            <i class="fas fa-clock fa-2x text-warning me-3"></i>
            <div>
                <h5 class="mb-0"><?= $total_inscriptions_attente_correct ?></h5>
                <p class="text-muted mb-0">Inscriptions en attente</p>
            </div>
        </div>
    </div>
    <div class="col-md-3 col-sm-6 mb-3">
        <div class="dashboard-flex-card info-border">
            <i class="fas fa-percentage fa-2x text-info me-3"></i>
            <div>
                <h5 class="mb-0"><?= $taux_conversion_correct ?>%</h5>
                <p class="text-muted mb-0">Taux de conversion</p>
            </div>
        </div>
    </div>
</div>

    <div class="row">
      <div class="col-lg-6">
            <div class="dashboard-card">
                <div class="dashboard-card-header bg-primary text-white">
                    <h5 class="mb-0">
                        <i class="fas fa-chart-pie me-2"></i> 
                        Répartition des formations par statut
                        <?php if (!$accesToutesUnites): ?>
                            <br><small>(<?= htmlspecialchars($liste_unites[$unite_id] ?? 'Votre unité') ?>)</small>
                        <?php endif; ?>
                    </h5>
                </div>
                <div class="dashboard-card-body">
                    <div class="dashboard-chart-container">
                        <canvas id="formationsStatusChart"></canvas>
                    </div>
                </div>
            </div>
        </div>


       <!-- Graphique des inscriptions par statut -->
<div class="col-lg-6">
    <div class="dashboard-card">
        <div class="dashboard-card-header bg-success text-white">
            <h5 class="mb-0">
                <i class="fas fa-chart-pie me-2"></i> 
                Répartition des inscriptions par statut
                <?php if (!$accesToutesUnites): ?>
                    <br><small>(<?= htmlspecialchars($liste_unites[$unite_id] ?? 'Votre unité') ?>)</small>
                <?php endif; ?>
            </h5>
        </div>
        <div class="dashboard-card-body">
            <div class="dashboard-chart-container">
                <canvas id="inscriptionsStatusChart"></canvas>
            </div>
        </div>
    </div>
</div>

   
<!-- Comparaison avec l'année précédente -->
<div class="col-lg-6">
    <div class="dashboard-card">
        <div class="dashboard-card-header bg-info text-white">
            <h5 class="mb-0">
                <i class="fas fa-balance-scale me-2"></i> 
                Comparaison avec <?= $annee_precedente ?>
                <?php if (!$accesToutesUnites): ?>
                    <br><small>(<?= htmlspecialchars($liste_unites[$unite_id] ?? 'Votre unité') ?>)</small>
                <?php endif; ?>
            </h5>
        </div>
        <div class="dashboard-card-body">
            <div class="row">
                <div class="col-md-6">
                    <div class="dashboard-comparison-card">
                        <div class="dashboard-comparison-item">
                            <div class="year"><?= $annee_precedente ?></div>
                            <div class="value"><?= isset($comparaison_annees['FORMATIONS_REALISEES_PRECEDENTE']) ? $comparaison_annees['FORMATIONS_REALISEES_PRECEDENTE'] : '0' ?></div>
                        </div>
                        <div class="dashboard-comparison-arrow">
                            <?php
                            $formations_actuelle = isset($comparaison_annees['FORMATIONS_REALISEES_ACTUELLE']) ? $comparaison_annees['FORMATIONS_REALISEES_ACTUELLE'] : 0;
                            $formations_precedente = isset($comparaison_annees['FORMATIONS_REALISEES_PRECEDENTE']) ? $comparaison_annees['FORMATIONS_REALISEES_PRECEDENTE'] : 0;
                            if ($formations_actuelle > $formations_precedente) {
                                echo '<i class="fas fa-arrow-up dashboard-trend-positive"></i>';
                            } elseif ($formations_actuelle < $formations_precedente) {
                                echo '<i class="fas fa-arrow-down dashboard-trend-negative"></i>';
                            } else {
                                echo '<i class="fas fa-equals dashboard-trend-neutral"></i>';
                            }
                            ?>
                        </div>
                        <div class="dashboard-comparison-item">
                            <div class="year"><?= $annee ?></div>
                            <div class="value"><?= isset($comparaison_annees['FORMATIONS_REALISEES_ACTUELLE']) ? $comparaison_annees['FORMATIONS_REALISEES_ACTUELLE'] : '0' ?></div>
                        </div>
                    </div>
                    <div class="text-center mt-2">Formations réalisées</div>
                </div>
                <div class="col-md-6">
                    <div class="dashboard-comparison-card">
                        <div class="dashboard-comparison-item">
                            <div class="year"><?= $annee_precedente ?></div>
                            <div class="value"><?= isset($comparaison_annees['INSCRIPTIONS_ACCEPTEES_PRECEDENTE']) ? $comparaison_annees['INSCRIPTIONS_ACCEPTEES_PRECEDENTE'] : '0' ?></div>
                        </div>
                        <div class="dashboard-comparison-arrow">
                            <?php
                            $inscriptions_actuelle = isset($comparaison_annees['INSCRIPTIONS_ACCEPTEES_ACTUELLE']) ? $comparaison_annees['INSCRIPTIONS_ACCEPTEES_ACTUELLE'] : 0;
                            $inscriptions_precedente = isset($comparaison_annees['INSCRIPTIONS_ACCEPTEES_PRECEDENTE']) ? $comparaison_annees['INSCRIPTIONS_ACCEPTEES_PRECEDENTE'] : 0;
                            if ($inscriptions_actuelle > $inscriptions_precedente) {
                                echo '<i class="fas fa-arrow-up dashboard-trend-positive"></i>';
                            } elseif ($inscriptions_actuelle < $inscriptions_precedente) {
                                echo '<i class="fas fa-arrow-down dashboard-trend-negative"></i>';
                            } else {
                                echo '<i class="fas fa-equals dashboard-trend-neutral"></i>';
                            }
                            ?>
                        </div>
                        <div class="dashboard-comparison-item">
                            <div class="year"><?= $annee ?></div>
                            <div class="value"><?= isset($comparaison_annees['INSCRIPTIONS_ACCEPTEES_ACTUELLE']) ? $comparaison_annees['INSCRIPTIONS_ACCEPTEES_ACTUELLE'] : '0' ?></div>
                        </div>
                    </div>
                    <div class="text-center mt-2">Inscriptions acceptées</div>
                </div>
            </div>
        </div>
    </div>
</div>


    <!-- Top 5 des directions -->
<div class="col-lg-6">
    <div class="dashboard-card">
        <div class="dashboard-card-header bg-warning text-dark">
            <h5 class="mb-0">
                <i class="fas fa-trophy me-2"></i> 
                Top 5 des directions
                <?php if (!$is_rpc): ?>
                    <small>(<?= htmlspecialchars($liste_unites[$unite_id] ?? 'Votre unité') ?>)</small>
                <?php endif; ?>
            </h5>
        </div>
        <div class="dashboard-card-body">
            <ul class="dashboard-top-list">
                <?php if (!empty($top_directions)) : ?>
                    <?php foreach ($top_directions as $direction) : ?>
                        <li>
                            <span><?= htmlspecialchars($direction['NOM_DIRECTION']) ?></span>
                            <span class="dashboard-badge bg-primary"><?= $direction['NB_INSCRIPTIONS'] ?> inscriptions</span>
                        </li>
                    <?php endforeach; ?>
                <?php else : ?>
                    <li class="text-center">Aucune direction trouvée</li>
                <?php endif; ?>
            </ul>
        </div>
    </div>
</div>

<!-- Statistiques détaillées par unité -->
<div class="dashboard-card mt-4">
    <div class="dashboard-card-header bg-dark text-white">
        <h5 class="mb-0">
            <i class="fas fa-building me-2"></i> 
            <?php if ($is_rpc): ?>
                Statistiques détaillées par unité - Vue globale
            <?php else: ?>
                Statistiques détaillées de votre unité
            <?php endif; ?>
        </h5>
    </div>
    <div class="dashboard-card-body">
        <div class="dashboard-table-responsive">
            <table class="dashboard-table dashboard-table-striped dashboard-table-hover">
                <thead>
                    <tr>
                        <?php if ($is_rpc): ?>
                            <th>Unité</th>
                        <?php endif; ?>
                        <th class="text-center">Réalisées</th>
                        <th class="text-center">Non assistées</th>
                        <th class="text-center">Reportées</th>
                        <th class="text-center">En cours</th>
                        <th class="text-center">En attente</th>
                        <th class="text-center">Hors plan</th>
                        <th class="text-center">Total formations</th>
                        <th class="text-center">Insc. acceptées</th>
                        <th class="text-center">Insc. refusées</th>
                        <th class="text-center">Insc. en attente</th>
                        <th class="text-center">Total inscriptions</th>
                        <?php if ($is_rpc): ?>
                            <th class="text-center">Directions actives</th>
                        <?php endif; ?>
                        <th class="text-center">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    // Variables pour calculer les totaux
                    $total_formations_realisees = 0;
                    $total_formations_non_assistees = 0;
                    $total_formations_reportees = 0;
                    $total_formations_en_cours = 0;
                    $total_formations_en_attente = 0;
                    $total_formations_hors_plan = 0;
                    $total_inscriptions_acceptees = 0;
                    $total_inscriptions_refusees = 0;
                    $total_inscriptions_attente = 0;
                    $total_directions_actives = 0;
                    $total_formations_globale = 0;
                    $total_inscriptions_globale = 0;

                    // Réexécuter la requête pour le tableau si nécessaire
                    oci_execute($stid_detail);
                    
                    // Récupération et affichage des statistiques par unité
                    while ($row = oci_fetch_assoc($stid_detail)) {
                        // Calculer les totaux pour cette ligne
                        $total_formations_ligne = $row['TOTAL_FORMATIONS'];
                        $total_inscriptions_ligne = $row['TOTAL_INSCRIPTIONS'];
                        
                        // Accumuler les totaux généraux
                        $total_formations_realisees += $row['FORMATIONS_REALISEES'];
                        $total_formations_non_assistees += $row['FORMATIONS_NON_ASSISTEES'];
                        $total_formations_reportees += $row['FORMATIONS_REPORTEES'];
                        $total_formations_en_cours += $row['FORMATIONS_EN_COURS'];
                        $total_formations_en_attente += $row['FORMATIONS_EN_ATTENTE'];
                        $total_formations_hors_plan += $row['FORMATIONS_HORS_PLAN'];
                        $total_inscriptions_acceptees += $row['INSCRIPTIONS_ACCEPTEES'];
                        $total_inscriptions_refusees += $row['INSCRIPTIONS_REFUSES'];
                        $total_inscriptions_attente += $row['INSCRIPTIONS_ATTENTE'];
                        $total_directions_actives += $row['NOMBRE_DIRECTIONS_ACTIVES'];
                        $total_formations_globale += $total_formations_ligne;
                        $total_inscriptions_globale += $total_inscriptions_ligne;

                        echo "<tr>";
                        
                        // Afficher le nom de l'unité seulement si c'est le siège RPC
                        if ($is_rpc) {
                            echo "<td><strong>" . htmlspecialchars($row['NOM_UNITE']) . "</strong></td>";
                        }
                        
                        echo "<td class='text-center'><span class='dashboard-badge bg-success'>" . $row['FORMATIONS_REALISEES'] . "</span></td>";
                        echo "<td class='text-center'><span class='dashboard-badge bg-danger'>" . $row['FORMATIONS_NON_ASSISTEES'] . "</span></td>";
                        echo "<td class='text-center'><span class='dashboard-badge bg-secondary'>" . $row['FORMATIONS_REPORTEES'] . "</span></td>";
                        echo "<td class='text-center'><span class='dashboard-badge bg-primary'>" . $row['FORMATIONS_EN_COURS'] . "</span></td>";
                        echo "<td class='text-center'><span class='dashboard-badge bg-dark'>" . $row['FORMATIONS_EN_ATTENTE'] . "</span></td>";
                        echo "<td class='text-center'><span class='dashboard-badge bg-warning text-dark'>" . $row['FORMATIONS_HORS_PLAN'] . "</span></td>";
                        echo "<td class='text-center'><strong class='dashboard-text-info'>" . $total_formations_ligne . "</strong></td>";
                        echo "<td class='text-center'><span class='dashboard-badge bg-success'>" . $row['INSCRIPTIONS_ACCEPTEES'] . "</span></td>";
                        echo "<td class='text-center'><span class='dashboard-badge bg-danger'>" . $row['INSCRIPTIONS_REFUSES'] . "</span></td>";
                        echo "<td class='text-center'><span class='dashboard-badge bg-warning text-dark'>" . $row['INSCRIPTIONS_ATTENTE'] . "</span></td>";
                        echo "<td class='text-center'><strong class='dashboard-text-info'>" . $total_inscriptions_ligne . "</strong></td>";
                        
                        if ($is_rpc) {
                            echo "<td class='text-center'><span class='dashboard-badge bg-info'>" . $row['NOMBRE_DIRECTIONS_ACTIVES'] . "</span></td>";
                        }
                        
                        echo "<td class='text-center'>";
                        $detail_link = "detail_unite.php?unite_id=" . $row['ID_UNITE'] . "&annee=" . $annee;
                        if ($is_rpc) {
                            $detail_link .= "&is_rpc=1";
                        }
                        
                        if ($total_formations_ligne > 0 || $total_inscriptions_ligne > 0) {
                            echo '<a href="' . $detail_link . '" class="dashboard-btn dashboard-btn-sm dashboard-btn-outline-primary">';
                            echo 'Détails';
                            echo '</a>';
                        } else {
                            echo '<span class="text-muted small">Aucune donnée</span>';
                        }
                        echo "</td>";
                        echo "</tr>";
                    }

                    if ($accesToutesUnites && ($total_formations_globale > 0 || $total_inscriptions_globale > 0)):
                    ?>
                    <tr class="dashboard-table-warning">
                        <td><strong>TOTAL GÉNÉRAL</strong></td>
                        <td class="text-center"><strong><?= $total_formations_realisees ?></strong></td>
                        <td class="text-center"><strong><?= $total_formations_non_assistees ?></strong></td>
                        <td class="text-center"><strong><?= $total_formations_reportees ?></strong></td>
                        <td class="text-center"><strong><?= $total_formations_en_cours ?></strong></td>
                        <td class="text-center"><strong><?= $total_formations_en_attente ?></strong></td>
                        <td class="text-center"><strong><?= $total_formations_hors_plan ?></strong></td>
                        <td class="text-center"><strong class="dashboard-text-primary"><?= $total_formations_globale ?></strong></td>
                        <td class="text-center"><strong><?= $total_inscriptions_acceptees ?></strong></td>
                        <td class="text-center"><strong><?= $total_inscriptions_refusees ?></strong></td>
                        <td class="text-center"><strong><?= $total_inscriptions_attente ?></strong></td>
                        <td class="text-center"><strong class="dashboard-text-primary"><?= $total_inscriptions_globale ?></strong></td>
                        <td class="text-center"><strong><?= $total_directions_actives ?></strong></td>
                        <td class="text-center"><strong>-</strong></td>
                    </tr>
                    <?php endif; ?>
                </tbody>
            </table>
            
            <?php if (!$accesToutesUnites): ?>
            <div class="dashboard-alert alert-info mt-3">
                <i class="fas fa-info-circle me-2"></i>
                <strong>Note:</strong> Vous consultez uniquement les statistiques de votre unité (<?= htmlspecialchars($liste_unites[$unite_id] ?? 'Votre unité') ?>). 
                Seuls les utilisateurs autorisés du siège RPC ont accès aux statistiques globales de toutes les unités.
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>
            
 <!--------------------------------------STAT DES UTILISATEUR ------------------------------------------------------>

<?php elseif ($statType == 'utilisateurs' && $role === 'admin') : ?>
    <!-- Section des statistiques d'utilisateurs pour les admins -->
    <div class="dashboard-container">
        <div class="stats-header">
            <h2 class="titre">Statistiques des Utilisateurs</h2>
            <form method="get">
                <select name="statType" id="statType" onchange="this.form.submit()" class="form-select">
                    <option value="formations" <?= $statType == 'formations' ? 'selected' : '' ?>>Stat Formations</option>
                    <option value="utilisateurs" <?= $statType == 'utilisateurs' ? 'selected' : '' ?>>Stat Utilisateurs</option>
                </select>
            </form>
        </div>

        <!-- Résumé général des utilisateurs -->
        <div class="dashboard-summary">
            <h3>Résumé général</h3>
            <div class="row">
                <div class="col-md-4 col-sm-6 mb-3">
                    <div class="dashboard-flex-card info-border">
                        <i class="fas fa-users fa-2x dashboard-text-primary me-3"></i>
                        <div>
                            <h5 class="mb-0"><?= $donnees['TOTAL_UTILISATEURS'] ?></h5>
                            <p class="dashboard-text-muted mb-0">Utilisateurs totaux</p>
                        </div>
                    </div>
                </div>
                <div class="col-md-4 col-sm-6 mb-3">
                    <div class="dashboard-flex-card success-border">
                        <i class="fas fa-user-shield fa-2x dashboard-text-success me-3"></i>
                        <div>
                            <h5 class="mb-0"><?= $donnees['TOTAL_ADMIN'] ?></h5>
                            <p class="dashboard-text-muted mb-0">Administrateurs</p>
                        </div>
                    </div>
                </div>
                <div class="col-md-4 col-sm-6 mb-3">
                    <div class="dashboard-flex-card info-border">
                        <i class="fas fa-user-cog fa-2x dashboard-text-info me-3"></i>
                        <div>
                            <h5 class="mb-0"><?= $donnees['TOTAL_ADMIN_FORMATION'] ?></h5>
                            <p class="dashboard-text-muted mb-0">Admin Formation</p>
                        </div>
                    </div>
                </div>
                <div class="col-md-4 col-sm-6 mb-3">
                    <div class="dashboard-flex-card warning-border">
                        <i class="fas fa-user-tie fa-2x text-warning me-3"></i>
                        <div>
                            <h5 class="mb-0"><?= $donnees['TOTAL_DIRECTEUR'] ?></h5>
                            <p class="dashboard-text-muted mb-0">Directeurs</p>
                        </div>
                    </div>
                </div>
                <div class="col-md-4 col-sm-6 mb-3">
                    <div class="dashboard-flex-card danger-border">
                        <i class="fas fa-user-tie fa-2x text-danger me-3"></i>
                        <div>
                            <h5 class="mb-0"><?= $donnees['TOTAL_CHEF_DEPARTEMENT'] ?></h5>
                            <p class="dashboard-text-muted mb-0">Chefs département</p>
                        </div>
                    </div>
                </div>
                <div class="col-md-4 col-sm-6 mb-3">
                    <div class="dashboard-flex-card">
                        <i class="fas fa-graduation-cap fa-2x text-dark me-3"></i>
                        <div>
                            <h5 class="mb-0"><?= $donnees['TOTAL_SERVICE_FORMATION'] ?></h5>
                            <p class="dashboard-text-muted mb-0">Service formation</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Section pour la distribution par rôle -->
        <div class="dashboard-container">
            <div class="stats-header">
                <h2 class="titre">Répartition des utilisateurs par unité</h2>
            </div>

            <div class="row">
                <?php foreach ($stats_par_unite_et_role as $id_unite => $unite_data): ?>
                    <?php 
                    // CORRECTION: Vérification de l'accès améliorée
                    if ($is_rpc || ($unite_id == $id_unite)): 
                        // Calculer le total pour cette unité
                        $total_unite = isset($total_par_unite[$id_unite]) ? $total_par_unite[$id_unite] : 0;
                    ?>
                    <div class="col-md-6 col-lg-4 mb-4">
                        <div class="dashboard-card">
                            <div class="dashboard-card-header bg-secondary text-white">
                                <h6 class="mb-0"><?= htmlspecialchars($unite_data['nom']) ?> - Distribution par Rôle (Total: <?= $total_unite ?>)</h6>
                            </div>
                            <div class="dashboard-card-body">
                                <?php if ($total_unite > 0): ?>
                                <div class="dashboard-chart-container">
                                    <canvas id="roleDistributionChart<?= $id_unite ?>" height="200"></canvas>
                                </div>
                                <?php else: ?>
                                <p class="text-center dashboard-text-muted">Aucun utilisateur dans cette unité</p>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- Scripts pour les graphiques utilisateur -->
        <script>
        document.addEventListener("DOMContentLoaded", function() {
            <?php foreach ($stats_par_unite_et_role as $id_unite => $unite_data): ?>
                <?php 
                // CORRECTION: Vérifier si cette unité doit être affichée
                if (($is_rpc || ($unite_id == $id_unite)) && isset($total_par_unite[$id_unite]) && $total_par_unite[$id_unite] > 0): 
                ?>
                
                console.log('Création du graphique pour l\'unité <?= $unite_data['nom'] ?> (ID: <?= $id_unite ?>)');
                
                const ctx<?= $id_unite ?> = document.getElementById('roleDistributionChart<?= $id_unite ?>');
                if (ctx<?= $id_unite ?>) {
                    const chartContext = ctx<?= $id_unite ?>.getContext('2d');

                    // Données pour cette unité
                    let data = [
                        <?= $unite_data['roles']['admin'] ?>,
                        <?= $unite_data['roles']['admin formation'] ?>,
                        <?= $unite_data['roles']['service formation'] ?>,
                        <?= $unite_data['roles']['directeur'] ?>,
                        <?= $unite_data['roles']['chef departement'] ?>
                    ];

                    const totalCount = <?= $total_par_unite[$id_unite] ?>;
                    console.log('Données pour l\'unité <?= htmlspecialchars($unite_data['nom']) ?>:', data, 'Total:', totalCount);

                    // Filtrer les données pour ne garder que celles > 0 pour un meilleur affichage
                    let filteredData = [];
                    let filteredLabels = [];
                    let filteredColors = [];
                    let filteredBorderColors = [];
                    
                    const allLabels = ['Admins', 'Admins Formation', 'Service Formation', 'Directeurs', 'Chefs de Département'];
                    const allColors = [
                        'rgba(255, 206, 86, 0.7)',
                        'rgba(75, 192, 192, 0.7)',
                        'rgba(153, 102, 255, 0.7)',
                        'rgba(54, 162, 235, 0.7)',
                        'rgba(255, 99, 132, 0.7)'
                    ];
                    const allBorderColors = [
                        'rgba(255, 206, 86, 1)',
                        'rgba(75, 192, 192, 1)',
                        'rgba(153, 102, 255, 1)',
                        'rgba(54, 162, 235, 1)',
                        'rgba(255, 99, 132, 1)'
                    ];

                    for (let i = 0; i < data.length; i++) {
                        if (data[i] > 0) {
                            filteredData.push(data[i]);
                            filteredLabels.push(allLabels[i]);
                            filteredColors.push(allColors[i]);
                            filteredBorderColors.push(allBorderColors[i]);
                        }
                    }

                    // Si aucune donnée filtrée, utiliser toutes les données
                    if (filteredData.length === 0) {
                        filteredData = data;
                        filteredLabels = allLabels;
                        filteredColors = allColors;
                        filteredBorderColors = allBorderColors;
                    }

                    new Chart(chartContext, {
                        type: 'doughnut',
                        data: {
                            labels: filteredLabels,
                            datasets: [{
                                data: filteredData,
                                backgroundColor: filteredColors,
                                borderColor: filteredBorderColors,
                                borderWidth: 1
                            }]
                        },
                        options: {
                            responsive: true,
                            maintainAspectRatio: false,
                            plugins: {
                                legend: {
                                    position: 'bottom',
                                    labels: {
                                        padding: 10,
                                        usePointStyle: true
                                    }
                                },
                                tooltip: {
                                    callbacks: {
                                        label: function(context) {
                                            var label = context.label || '';
                                            var value = context.raw || 0;
                                            var percentage = totalCount > 0 ? Math.round((value / totalCount) * 100) : 0;
                                            return `${label}: ${value} (${percentage}%)`;
                                        }
                                    }
                                }
                            }
                        }
                    });
                    
                    console.log('Graphique créé avec succès pour <?= htmlspecialchars($unite_data['nom']) ?>');
                } else {
                    console.error('Canvas non trouvé pour l\'unité <?= htmlspecialchars($unite_data['nom']) ?>');
                }
                
                <?php endif; ?>
            <?php endforeach; ?>
        });
        </script>

        <!-- Tableau récapitulatif -->
        <div class="dashboard-card mb-4">
            <div class="dashboard-card-header bg-dark text-white">
                <h5 class="mb-0"><i class="fas fa-table me-2"></i> Récapitulatif détaillé par unité</h5>
            </div>
            <div class="dashboard-card-body">
                <div class="dashboard-table-responsive">
                    <table class="dashboard-table dashboard-table-striped dashboard-table-hover">
                        <thead>
                            <tr>
                                <th>Unité</th>
                                <th>Total Utilisateurs</th>
                                <th>Admins</th>
                                <th>Admins Formation</th>
                                <th>Services Formation</th>
                                <th>Directeurs</th>
                                <th>Chefs Département</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($stats_par_unite_et_role as $id_unite => $unite_data): ?>
                                <?php 
                                // Afficher uniquement si accès à toutes les unités ou si c'est l'unité de l'utilisateur
                                if ($accesToutesUnites || $id_unite == $unite_id): 
                                ?>
                                <tr>
                                    <td><?= htmlspecialchars($unite_data['nom']) ?></td>
                                    <td><?= isset($total_par_unite[$id_unite]) ? $total_par_unite[$id_unite] : 0 ?></td>
                                    <td><?= $unite_data['roles']['admin'] ?></td>
                                    <td><?= $unite_data['roles']['admin formation'] ?></td>
                                    <td><?= $unite_data['roles']['service formation'] ?></td>
                                    <td><?= $unite_data['roles']['directeur'] ?></td>
                                    <td><?= $unite_data['roles']['chef departement'] ?></td>
                                </tr>
                                <?php endif; ?>
                            <?php endforeach; ?>
                            <!-- Ligne de total -->
                            <tr class="dashboard-table-warning">
                                <td><strong>Total</strong></td>
                                <td><strong><?= $donnees['TOTAL_UTILISATEURS'] ?></strong></td>
                                <td><strong><?= $total_par_role['admin'] ?></strong></td>
                                <td><strong><?= $total_par_role['admin formation'] ?></strong></td>
                                <td><strong><?= $total_par_role['service formation'] ?></strong></td>
                                <td><strong><?= $total_par_role['directeur'] ?></strong></td>
                                <td><strong><?= $total_par_role['chef departement'] ?></strong></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
<?php endif; ?>



<!--- Scripts pour les graphiques des formations--->
<script>
    
document.addEventListener("DOMContentLoaded", function() {
    console.log("Initialisation des graphiques...");
    
    // Débogage : afficher toutes les données PHP
    console.log("=== DONNÉES PHP POUR DÉBOGAGE ===");
    console.log("FORMATIONS_REALISEES:", <?= $total_formations_realisees_correct ?>);
    console.log("FORMATIONS_HORS_PLAN:", <?= $total_formations_hors_plan_correct ?>);
    console.log("FORMATIONS_NON_ASSISTEES:", <?= $total_formations_non_assistees_correct ?>);
    console.log("FORMATIONS_REPORTEES:", <?= $total_formations_reportees_correct ?>);
    console.log("FORMATIONS_EN_COURS:", <?= $total_formations_en_cours_correct ?>);
    console.log("FORMATIONS_EN_ATTENTE:", <?= $total_formations_en_attente_correct ?>);
    console.log("INSCRIPTIONS_ACCEPTEES:", <?= $total_inscriptions_acceptees_correct ?>);
    console.log("INSCRIPTIONS_REFUSES:", <?= $total_inscriptions_refusees_correct ?>);
    console.log("INSCRIPTIONS_ATTENTE:", <?= $total_inscriptions_attente_correct ?>);
    console.log("Accès toutes unités:", <?= $accesToutesUnites ? 'true' : 'false' ?>);
    console.log("Is RPC:", <?= $is_rpc ? 'true' : 'false' ?>);
    console.log("Unité ID:", <?= $unite_id ?>);
    console.log("=== FIN DONNÉES PHP ===");

    // 1. Graphique de répartition des formations par statut
    const formationsStatusCtx = document.getElementById('formationsStatusChart');
    if (formationsStatusCtx) {
        console.log("Création du graphique des formations...");
        
        const formations_realisees = <?= $total_formations_realisees_correct ?>;
        const formations_hors_plan = <?= $total_formations_hors_plan_correct ?>;
        const formations_non_assistees = <?= $total_formations_non_assistees_correct ?>;
        const formations_reportees = <?= $total_formations_reportees_correct ?>;
        const formations_en_cours = <?= $total_formations_en_cours_correct ?>;
        const formations_en_attente = <?= $total_formations_en_attente_correct ?>;
        
        console.log("Données formations pour graphique:", {
            formations_realisees,
            formations_hors_plan,
            formations_non_assistees,
            formations_reportees,
            formations_en_cours,
            formations_en_attente
        });
        
        // Calculer le total pour vérifier si on a des données
        const total_formations = formations_realisees + formations_hors_plan + formations_non_assistees + formations_reportees + formations_en_cours + formations_en_attente;
        
        if (total_formations === 0) {
            console.warn("Aucune donnée de formation trouvée");
            // Afficher un message dans le conteneur du graphique
            formationsStatusCtx.parentElement.innerHTML = '<div class="text-center text-muted p-4">Aucune donnée de formation disponible pour cette période</div>';
        } else {
            new Chart(formationsStatusCtx, {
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
                                    const percentage = total_formations > 0 ? Math.round((context.raw / total_formations) * 100) : 0;
                                    return `${context.label}: ${context.raw} (${percentage}%)`;
                                }
                            }
                        }
                    }
                }
            });
        }
        console.log("Graphique formations créé avec succès");
    } else {
        console.error("Element formationsStatusChart non trouvé");
    }

    // 2. Graphique de répartition des inscriptions par statut - CORRIGÉ
    const inscriptionsStatusCtx = document.getElementById('inscriptionsStatusChart');
    if (inscriptionsStatusCtx) {
        console.log("Création du graphique des inscriptions...");
        
        // CORRECTION : Utilisation des bonnes variables PHP
        const inscriptions_acceptees = <?= $total_inscriptions_acceptees_correct ?>;
        const inscriptions_refusees = <?= $total_inscriptions_refusees_correct ?>;
        const inscriptions_attente = <?= $total_inscriptions_attente_correct ?>;
        
        console.log("Données inscriptions pour graphique:", {
            inscriptions_acceptees,
            inscriptions_refusees,
            inscriptions_attente
        });
        
        // Vérification si nous avons des données
        const total_inscriptions = inscriptions_acceptees + inscriptions_refusees + inscriptions_attente;
        console.log("Total inscriptions calculé:", total_inscriptions);
        
        if (total_inscriptions === 0) {
            console.warn("Aucune donnée d'inscription trouvée - affichage message");
            // Afficher un message dans le conteneur du graphique
            inscriptionsStatusCtx.parentElement.innerHTML = '<div class="text-center text-muted p-4">Aucune donnée d\'inscription disponible pour cette période</div>';
        } else {
            new Chart(inscriptionsStatusCtx, {
                type: 'doughnut',
                data: {
                    labels: ['Acceptées', 'Refusées', 'En attente'],
                    datasets: [{
                        data: [inscriptions_acceptees, inscriptions_refusees, inscriptions_attente],
                        backgroundColor: [
                            'rgba(40, 167, 69, 0.8)',   // Vert pour acceptées
                            'rgba(220, 53, 69, 0.8)',   // Rouge pour refusées
                            'rgba(255, 193, 7, 0.8)'    // Jaune pour en attente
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
                                    const percentage = total_inscriptions > 0 ? Math.round((context.raw / total_inscriptions) * 100) : 0;
                                    return `${context.label}: ${context.raw} (${percentage}%)`;
                                }
                            }
                        }
                    }
                }
            });
        }
        console.log("Graphique inscriptions créé avec succès");
    } else {
        console.error("Element inscriptionsStatusChart non trouvé");
    }

    console.log("Initialisation des graphiques terminée");
});
</script>




<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="../formation_js/iconnavbar.js"> </script>

</body>
</html><?php oci_close($conn); ?>