<?php
session_start();
if (!isset($_SESSION['username'])) {
    header("Location: login.php");
    exit();
}

$username = $_SESSION['username'];
$conn = oci_connect("GESFOR", "gesfor123", "localhost:1521/XEPDB1");

// Set the username as client identifier
if (isset($_SESSION['username'])) {
    // Use DBMS_SESSION.SET_IDENTIFIER to set the client identifier
    $stmt = oci_parse($conn, "BEGIN DBMS_SESSION.SET_IDENTIFIER(:username); END;");
    oci_bind_by_name($stmt, ":username", $_SESSION['username']);
    oci_execute($stmt);
    oci_free_statement($stmt);
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['exercice'], $_POST['id_organism'], $_FILES['lien'])) {
        $exercice = $_POST['exercice'];
        $id_organism = $_POST['id_organism'];

        if ($_FILES['lien']['error'] == 0) {
            $fileTmpName = $_FILES['lien']['tmp_name'];
            $fileName = $_FILES['lien']['name'];
            $uploadDir = 'uploads/';
            $filePath = $uploadDir . basename($fileName);

            if (!is_dir($uploadDir)) {
                mkdir($uploadDir, 0777, true);
            }

            if (move_uploaded_file($fileTmpName, $filePath)) {
                // Vérifier si l'exercice existe déjà pour cet organisme
                $check_sql = "SELECT COUNT(*) AS COUNT FROM CATALOGUE WHERE EXERCICE = :exercice AND ID_ORGANISM = :id_organism";
                $check_stmt = oci_parse($conn, $check_sql);
                oci_bind_by_name($check_stmt, ':exercice', $exercice);
                oci_bind_by_name($check_stmt, ':id_organism', $id_organism);
                oci_execute($check_stmt);
                $row = oci_fetch_assoc($check_stmt);
                oci_free_statement($check_stmt);
                
                if ($row['COUNT'] > 0) {
                    // Mise à jour du catalogue existant
                    $sql = "UPDATE CATALOGUE SET LIEN = :lien WHERE EXERCICE = :exercice AND ID_ORGANISM = :id_organism";
                    
                    $stid = oci_parse($conn, $sql);
                    oci_bind_by_name($stid, ':exercice', $exercice);
                    oci_bind_by_name($stid, ':id_organism', $id_organism);
                    oci_bind_by_name($stid, ':lien', $filePath);

                    if (oci_execute($stid)) {
                        // Récupérer le nom de l'organisme pour le message
                        $org_sql = "SELECT NOM FROM PFE_CODE_ORGANISM WHERE ID = :id_organism";
                        $org_stmt = oci_parse($conn, $org_sql);
                        oci_bind_by_name($org_stmt, ':id_organism', $id_organism);
                        oci_execute($org_stmt);
                        $org_row = oci_fetch_assoc($org_stmt);
                        $org_name = $org_row['NOM'];
                        oci_free_statement($org_stmt);

                        $_SESSION['success']['catalogue'] = "Catalogue modifié avec succès";
                        header("Location: catalogue.php");
                        exit();
                    } else {
                        $error = oci_error($stid);
                        $_SESSION['error']['catalogue'] = "Erreur lors de la mise à jour : " . $error['message'];
                    }
                    oci_free_statement($stid);

                } else {
                    // Insertion d'un nouveau catalogue
                    // Générer un nouvel ID pour le catalogue
                    $id_sql = "SELECT NVL(MAX(ID_CATALOGUE), 0) + 1 AS NEW_ID FROM CATALOGUE";
                    $id_stmt = oci_parse($conn, $id_sql);
                    oci_execute($id_stmt);
                    $id_row = oci_fetch_assoc($id_stmt);
                    $new_id = $id_row['NEW_ID'];
                    oci_free_statement($id_stmt);

                    $sql = "INSERT INTO CATALOGUE (ID_CATALOGUE, EXERCICE, LIEN, ID_ORGANISM) VALUES (:id_catalogue, :exercice, :lien, :id_organism)";
                    
                    $stid = oci_parse($conn, $sql);
                    oci_bind_by_name($stid, ':id_catalogue', $new_id);
                    oci_bind_by_name($stid, ':exercice', $exercice);
                    oci_bind_by_name($stid, ':lien', $filePath);
                    oci_bind_by_name($stid, ':id_organism', $id_organism);

                    if (oci_execute($stid)) {
                        // Récupérer le nom de l'organisme pour le message
                        $org_sql = "SELECT NOM FROM PFE_CODE_ORGANISM WHERE ID = :id_organism";
                        $org_stmt = oci_parse($conn, $org_sql);
                        oci_bind_by_name($org_stmt, ':id_organism', $id_organism);
                        oci_execute($org_stmt);
                        $org_row = oci_fetch_assoc($org_stmt);
                        $org_name = $org_row['NOM'];
                        oci_free_statement($org_stmt);

                        $_SESSION['success']['catalogue'] = "Catalogue ajouté avec succès";
                        header("Location: catalogue.php");
                        exit();
                    } else {
                        $error = oci_error($stid);
                        $_SESSION['error']['catalogue'] = "Erreur lors de l'insertion : " . $error['message'];
                    }
                    oci_free_statement($stid);
                }
            } else {
                $_SESSION['error']['catalogue'] = "Erreur lors du téléchargement du fichier.";
            }
        } else {
            switch ($_FILES['lien']['error']) {
                case UPLOAD_ERR_INI_SIZE:
                case UPLOAD_ERR_FORM_SIZE:
                    $_SESSION['error']['catalogue'] = "Le fichier est trop volumineux.";
                    break;
                case UPLOAD_ERR_PARTIAL:
                    $_SESSION['error']['catalogue'] = "Le fichier n'a été que partiellement téléchargé.";
                    break;
                case UPLOAD_ERR_NO_FILE:
                    $_SESSION['error']['catalogue'] = "Aucun fichier n'a été sélectionné.";
                    break;
                default:
                    $_SESSION['error']['catalogue'] = "Erreur lors du téléchargement du fichier.";
                    break;
            }
        }
    } else {
        $_SESSION['error']['catalogue'] = "Veuillez remplir tous les champs requis.";
    }
    
    // Redirection en cas d'erreur
    header("Location: catalogue.php");
    exit();
}

oci_close($conn);
?>