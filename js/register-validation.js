document.addEventListener("DOMContentLoaded", function () {
    const registerForm = document.querySelector('form[method="POST"]');

    if (!registerForm) return;

    registerForm.addEventListener("submit", function (event) {
        const fullname = registerForm.querySelector('[name="fullname"]').value.trim();
        const phoneNo = registerForm.querySelector('[name="phoneNo"]').value.trim();
        const email = registerForm.querySelector('[name="email"]').value.trim();
        const deliveryAddress = registerForm.querySelector('[name="deliveryAddress"]').value.trim();
        const password = registerForm.querySelector('[name="password"]').value;
        const confirmPassword = registerForm.querySelector('[name="confirmPassword"]').value;

        let errorMessage = "";

        if (fullname === "") {
            errorMessage += "Please enter your name.\n";
        }

        const phonePattern = /^\+?[\d\s-]{9,15}$/;

        if (phoneNo === "") {
            errorMessage += "Please enter your phone number.\n";
        } else if (!phonePattern.test(phoneNo)) {
            errorMessage += "Please enter a valid phone number.\n";
        }

        const emailPattern = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

        if (email === "") {
            errorMessage += "Please enter your email address.\n";
        } else  if (!emailPattern.test(email)) {
            errorMessage += "Please enter a valid email address.\n";
        }

        if (deliveryAddress === "") {
            errorMessage += "Please enter your delivery address.\n";
        }

        if (password === "") {
            errorMessage += "Please enter your password.\n";
        } else {
            if (password.length < 8 || password.length > 20) {
                errorMessage += "Password must be 8-20 characters long.\n";
            }
            if (!/[A-Z]/.test(password)) {
                errorMessage += "Password must contain at least one uppercase letter.\n";
            }
            if (!/[a-z]/.test(password)) {
                errorMessage += "Password must contain at least one lowercase letter.\n";
            }
            if (!/[0-9]/.test(password)) {
                errorMessage += "Password must contain at least one number.\n";
            }
            if (!/[!@#$%^&*]/.test(password)) {
                errorMessage += "Password must contain at least one special character.\n";
            }
            if (/\s/.test(password)) {
                errorMessage += "Password cannot contain spaces.\n";
            }
        }

        if (confirmPassword === "") {
            errorMessage += "Please confirm your password.\n";
        } else if (password !== confirmPassword) {
            errorMessage += "Passwords do not match.\n";
        }

        if (errorMessage !== "") {
            event.preventDefault();
            alert(errorMessage);
        }
    });
});