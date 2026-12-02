document.addEventListener("DOMContentLoaded", function () {
    const loginForm = document.querySelector('form[method="POST"]');

    if (!loginForm) return;

    loginForm.addEventListener("submit", function (event) {
        const email = loginForm.querySelector('[name="email"]').value.trim();
        const password = loginForm.querySelector('[name="password"]').value;
       
        let errorMessage = "";

        if (email === "") {
            errorMessage += "Please enter your email address.\n";
        } else {
            const emailPattern = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

            if (!emailPattern.test(email)) {
                errorMessage += "Please enter a valid email address.\n";
            }
        }

        if (password.trim() === "") {
            errorMessage += "Please enter your password.\n";
        }

        if (errorMessage !== "") {
            event.preventDefault();
            alert(errorMessage);
        }
    });
});