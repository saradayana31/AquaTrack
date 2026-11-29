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

        let errorMassage = "";

        if (fullname === "") {
            errorMassage += "Please enter your name.\n";
        }

        if (email === "") {
            errorMassage += "Please enter your email address.\n";
        } else {
            const emailPattern = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

            if (!emailPattern.test(email)) {
                errorMassage += "Please enter a valid email address.\n";
            }
        }

        if (password === "") {
            errorMessage += "Please enter your password.\n";
        }

        if (confirmPassword === "") {
            errorMessage += "Please confirm your password.\n";
        }

        if (phoneNo !== "") {
            const phonePattern = /^\+?[\d\s-]{9,15}$/;

            if (!phonePattern.test(phoneNo)) {
                errorMessage += "Please enter a valid phone number.\n";
            }
        }

        if (password !== "" && confirmPassword !== "" && password !== confirmPassword) {
            errorMessage += "Passwords do not match.\n";
        }

        if (errorMessage !== "") {
            event.preventDefault();
            alert(errorMessage);
        }
    });
});