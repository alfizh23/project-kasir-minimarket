// Menampilkan / menyembunyikan password pada halaman login.
document.querySelectorAll('[data-toggle-password]').forEach((button) => {
    button.addEventListener('click', () => {
        const inputId = button.getAttribute('data-toggle-password');
        const input = document.getElementById(inputId);
        if (!input) return;

        const shouldShow = input.type === 'password';
        input.type = shouldShow ? 'text' : 'password';
        button.textContent = shouldShow ? 'Sembunyikan' : 'Lihat';
    });
});

// Toggle sidebar pada layar kecil.
const menuToggle = document.getElementById('menuToggle');
const sidebar = document.getElementById('sidebar');
if (menuToggle && sidebar) {
    menuToggle.addEventListener('click', () => sidebar.classList.toggle('sidebar-open'));
}

// Menutup sidebar jika pengguna memilih area utama pada layar kecil.
document.addEventListener('click', (event) => {
    if (!sidebar || !menuToggle || window.innerWidth > 900) return;
    const clickedInsideSidebar = sidebar.contains(event.target);
    const clickedToggle = menuToggle.contains(event.target);
    if (!clickedInsideSidebar && !clickedToggle) sidebar.classList.remove('sidebar-open');
});

// Filter jabatan berdasarkan divisi dan isi saran gaji acuan.
const departmentSelect = document.getElementById('departmentSelect');
const positionSelect = document.getElementById('positionSelect');
const baseSalaryInput = document.getElementById('baseSalary');

if (departmentSelect && positionSelect) {
    const filterPositions = (keepCurrent = true) => {
        const selectedDepartment = departmentSelect.value;
        const currentPosition = keepCurrent ? positionSelect.value : '';
        Array.from(positionSelect.options).forEach((option, index) => {
            if (index === 0) {
                option.hidden = false;
                return;
            }
            const optionDepartment = option.dataset.department || '0';
            const isAvailable = selectedDepartment === '' || optionDepartment === '0' || optionDepartment === selectedDepartment;
            option.hidden = !isAvailable;
            if (!isAvailable && option.selected) option.selected = false;
        });
        if (currentPosition) {
            const currentOption = Array.from(positionSelect.options).find((option) => option.value === currentPosition && !option.hidden);
            if (currentOption) positionSelect.value = currentPosition;
        }
    };

    filterPositions(true);
    departmentSelect.addEventListener('change', () => filterPositions(false));
    positionSelect.addEventListener('change', () => {
        if (!baseSalaryInput) return;
        const selectedOption = positionSelect.options[positionSelect.selectedIndex];
        const suggestedSalary = selectedOption ? Number(selectedOption.dataset.salary || 0) : 0;
        if (suggestedSalary > 0 && (baseSalaryInput.value === '' || Number(baseSalaryInput.value) === 0)) {
            baseSalaryInput.value = String(suggestedSalary);
        }
    });
}
