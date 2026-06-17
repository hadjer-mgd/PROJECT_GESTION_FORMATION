
var inputUsername = document.getElementById("username");
var inputPassword = document.getElementById("password");
var errorName = document.getElementById("errorname");
var errorPassword = document.getElementById("errormdps");


function resetError(input, errorElement) {
    input.style.border = "2px solid "; 
    errorElement.textContent = ""; 
}


function validateform() {
    let isValid = true; 

    
    if (inputUsername.value === "") {
        inputUsername.style.border = "2px solid red";
        errorName.textContent = "Veuillez remplir votre username";
        errorName.style.color = "red";
        isValid = false;
     
    } else {
        resetError(inputUsername, errorName);
    }

   
    if (inputPassword.value === "") {
        inputPassword.style.border = "2px solid red";
        errorPassword.textContent = "Veuillez remplir votre mot de passe";
        errorPassword.style.color = "red";
        isValid = false;
    } else if (inputPassword.value.length < 6 || inputPassword.value.length > 10) {
        inputPassword.style.border = "2px solid red";
        errorPassword.textContent = "Votre mot de passe doit être entre 6 et 10 caractères";
        errorPassword.style.color = "red";
        isValid = false;
    } else {
        resetError(inputPassword, errorPassword);
    }

    return isValid;
}

inputUsername.addEventListener("input", function () {
    if (inputUsername.value.length >= 6 && inputUsername.value.length <= 10) {
        resetError(inputUsername, errorName);
    }
});

inputPassword.addEventListener("input", function () {
    if (inputPassword.value.length >= 6 && inputPassword.value.length <= 10) {
        resetError(inputPassword, errorPassword);
    }
});



