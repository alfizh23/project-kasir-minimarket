document.addEventListener('DOMContentLoaded', function () {
    const navToggle = document.querySelector('.nav-toggle');
    const nav = document.querySelector('.main-nav');
    if (navToggle && nav) {
        navToggle.addEventListener('click', function () {
            const isOpen = nav.classList.toggle('nav-open');
            navToggle.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
        });
    }

    document.querySelectorAll('.alert-close').forEach(function (button) {
        button.addEventListener('click', function () {
            const alert = button.closest('.alert');
            if (alert) alert.remove();
        });
    });

    const paymentInput = document.getElementById('bayarInput');
    document.querySelectorAll('.quick-pay').forEach(function (button) {
        button.addEventListener('click', function () {
            if (paymentInput) {
                paymentInput.value = button.dataset.amount || '';
                paymentInput.focus();
            }
        });
    });
});
