

// Fonction de vérification en temps réel
document.getElementById('nouveau-mot-de-passe').addEventListener('input', checkPasswords);
document.getElementById('confirmer-mot-de-passe').addEventListener('input', checkPasswords);

function checkPasswords() {
    var nouveauMotDePasse = document.getElementById('nouveau-mot-de-passe').value;
    var confirmerMotDePasse = document.getElementById('confirmer-mot-de-passe').value;
    var errorMessage = document.getElementById('password-error');
    var submitButton = document.getElementById('submit-btn');

    // Vérification que les mots de passe correspondent
    if (nouveauMotDePasse !== confirmerMotDePasse) {
        errorMessage.style.display = 'block'; // Afficher le message d'erreur
        submitButton.disabled = true; // Désactiver le bouton de soumission
    } else {
        errorMessage.style.display = 'none'; // Cacher le message d'erreur
        submitButton.disabled = false; // Réactiver le bouton de soumission
    }
}

// Vérification à la soumission du formulaire
document.getElementById('change-password-form').addEventListener('submit', function(event) {
    var nouveauMotDePasse = document.getElementById('nouveau-mot-de-passe').value;
    var confirmerMotDePasse = document.getElementById('confirmer-mot-de-passe').value;

    // Si les mots de passe ne correspondent, empêcher la soumission du formulaire
    if (nouveauMotDePasse !== confirmerMotDePasse) {
        event.preventDefault();
        alert("Les mots de passe ne correspondent pas. Veuillez vérifier.");
    }
});