
<?php

if (!isset($_SESSION['username'])) {
    header("Location: login.php");
    exit();
}

$current_page = basename($_SERVER['PHP_SELF']); // Récupère le nom du fichier en cours
$role = isset($_SESSION['role']) ? strtolower($_SESSION['role']) : '';
$parametreactvie = in_array($current_page, ['utilisateur.php', 'audit.php', 'creer-compte.php']);
$isuseractive = in_array($current_page, ['changer_email.php','chngmp2.php', 'logout.php', 'period.php']);


?>



    <!----------------------------------navbar------------------------------------->

  

<nav class="navbar navbar-expand-sm navbar-dark">
    <div class="container-fluid">
        <a class="navbar-brand">
            <img src="../images/logotrans.png" alt="Sonatrach Logo" style="width:55px; height:2%;">
        </a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#collapsibleNavbar">
            <span class="navbar-toggler-icon"></span>
        </button>

        <div class="collapse navbar-collapse" id="collapsibleNavbar">
            <ul class="navbar-nav">
        
            <?php if ($role === 'admin' || $role === 'admin formation' || $role === 'service formation'): ?>

               <li class="nav-item">
                    <a class="nav-link <?= ($current_page == 'acceuil.php') ? 'active' : ''; ?>" href="../formation_html/acceuil.php">Acceuil</a>
                </li>
         <?php endif; ?>

                <li class="nav-item">
                    <a class="nav-link <?= ($current_page == 'catalogue.php') ? 'active' : ''; ?>" href="../formation_html/catalogue.php">Catalogue</a>
                </li>

                <li class="nav-item">
                        <a class="nav-link <?= ($current_page == 'nouvelle.php') ? 'active' : ''; ?>" href="../formation_html/nouvelle.php">Liste des inscriptions</a>
                    </li>


            <?php if ($role === 'admin' || $role === 'admin formation' || $role === 'service formation'): ?>

                    <li class="nav-item">
                        <a class="nav-link <?= ($current_page == 'plan.php') ? 'active' : ''; ?>" href="../formation_html/plan.php">Projet Plan</a>
                    </li>
         <?php endif; ?>


                    <?php if ($role === 'admin' ||$role === 'admin formation' || $role === 'service formation'): ?>

                    <li class="nav-item">
                        <a class="nav-link <?= ($current_page == 'formation.php') ? 'active' : ''; ?>" href="../formation_html/formation.php">Liste des formations</a>
                    </li>

                    <li class="nav-item">
                        <a class="nav-link <?= ($current_page == 'person.php') ? 'active' : ''; ?>" href="../formation_html/person.php">Liste des employés</a>
                    </li>
                   <?php endif; ?>

             <?php if ($role === 'admin' || $role === 'admin formation' || $role === 'service formation'): ?>

                     <li class="nav-item">
                        <a class="nav-link <?= ($current_page == 'realise.php') ? 'active' : ''; ?>" href="../formation_html/realise.php">plan realisé</a>
                    </li>
         <?php endif; ?>

                
            </ul>

            <!-- Conteneur pour les icônes à droite -->
            <div class="icon-container">
               

                <!-- Icône Paramètres (visible seulement pour les admins) -->
                <?php if ($role === 'admin'): ?>
                    <li class="nav-item dropdown settings">
                        <a class="nav-link settings-icon <?= $parametreactvie ? 'active' : ''; ?>" href="#" id="settingsDropdown" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                            <span class="tooltip-icon" data-bs-toggle="tooltip" data-bs-placement="bottom" title="Gestion des utilisateur">
                                <i class="fa-solid fa-gears fa-xl"></i>
                            </span>
                        </a>
                        <ul class="dropdown-menu dropdown-menu-end shadow" aria-labelledby="settingsDropdown">
                            <li>
                                <a class="dropdown-item d-flex align-items-center <?= ($current_page == 'utilisateur.php') ? 'active' : ''; ?>" href="../formation_html/utilisateur.php">
                                    <i class="fas fa-users-cog me-2"></i> Gestion des comptes
                                </a>
                            </li>
                            <li>
                                <a class="dropdown-item d-flex align-items-center <?= ($current_page == 'audit.php') ? 'active' : ''; ?>" href="../formation_html/audit.php">
                                    <i class="fas fa-history me-2"></i> Historique des utilisateurs
                                </a>
                            </li>
                            <li>
                                <a class="dropdown-item d-flex align-items-center <?= ($current_page == 'creer-compte.php') ? 'active' : ''; ?>" href="../formation_html/creer-compte.php">
                                    <i class="fas fa-user-plus me-2"></i> Créer un compte
                                </a>
                            </li>
                        </ul>
                    </li>
                <?php endif; ?>

                 <!-- Icône Utilisateur -->
                <li class="nav-item dropdown user">
                    <a class="nav-link user-icon <?= $isuseractive ? 'active' : ''; ?>" href="#" id="userDropdown" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                        <span class="tooltip-icon" data-bs-toggle="tooltip" data-bs-placement="bottom" title="Utilisateur connecté">
                            <i class="fa fa-user fa-xl"></i>
                        </span>
                    </a>
                    <ul class="dropdown-menu dropdown-menu-end shadow" aria-labelledby="userDropdown">
                        <li class="dropdown-header text-center">
                             <strong class="username-display"><?= htmlspecialchars($_SESSION['username']) ?></strong><br>
                              <span class="user-email"><?= isset($_SESSION['EMAIL']) ? htmlspecialchars($_SESSION['EMAIL']) : 'Aucune adresse email'; ?></span>
                         </li>
        </li>
                        <li><hr class="dropdown-divider"></li>
            <?php if ($role === 'admin' || $role === 'admin formation' || $role === 'service formation'): ?>

                        <li>
                            <a class="dropdown-item d-flex align-items-center <?= ($current_page == 'period.php') ? 'active' : ''; ?>" href="../formation_html/period.php">
                               <i class="fa-solid fa-calendar-day"></i> Periode d'ouverture
                            </a>
                        </li>
                 <?php endif; ?>  
                 
                     

                        <li>
                            <a class="dropdown-item d-flex align-items-center <?= ($current_page == 'chngmp2.php') ? 'active' : ''; ?>" href="../formation_html/chngmp2.php">
                                <i class="fas fa-key me-2"></i> Changer mot de passe
                            </a>
                        </li>
                        <li>
                            <a class="dropdown-item d-flex align-items-center <?= ($current_page == 'logout.php') ? 'active' : ''; ?>" href="../formation_html/logout.php">
                                <i class="fas fa-sign-out-alt me-2"></i> Se déconnecter
                            </a>
                        </li>
                    </ul>
                </li>

            </div>
        </div>
    </div>
</nav>


<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="../formation_js/iconnavbar.js"> </script>
 <script src="https://kit.fontawesome.com/96dcb489df.js" crossorigin="anonymous"></script>
    <script src="https://kit.fontawesome.com/96dcb489df.js" crossorigin="anonymous"></script>

          