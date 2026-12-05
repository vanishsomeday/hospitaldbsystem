const visitType = document.querySelector('select[name="kind"]');
const appointment = document.querySelector('input[name="appointment"]');
if (visitType && appointment) {
    const syncAppointment = () => {
        const scheduled = visitType.value === 'scheduled';
        appointment.required = scheduled;
        appointment.disabled = !scheduled;
    };
    visitType.addEventListener('change', syncAppointment);
    syncAppointment();
}

// Preserve the list position across server-rendered patient selection.
const patientList = document.querySelector('.patient-list');
if (patientList) {
    const key = 'hospital.patientList.position';
    try {
        const saved = sessionStorage.getItem(key);
        if (saved) {
            sessionStorage.removeItem(key);
            const position = JSON.parse(saved);
            if (position.path === location.pathname) {
                const table = patientList.querySelector('.table-wrap');
                if (table) { table.scrollTop = position.list; table.scrollLeft = position.horizontal; }
                window.scrollTo(0, position.page);
            }
        }
        document.querySelectorAll('.patient-open, .patient-close').forEach(link => {
            link.addEventListener('click', event => {
                if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
                try {
                    sessionStorage.setItem(key, JSON.stringify({path: location.pathname, list: patientList.querySelector('.table-wrap')?.scrollTop || 0, horizontal: patientList.querySelector('.table-wrap')?.scrollLeft || 0, page: window.scrollY}));
                } catch (_) { /* Storage may be disabled. */ }
            });
        });
    } catch (_) { /* Storage may be disabled. */ }
    document.addEventListener('keydown', event => {
        if (event.key === 'Escape' && !event.defaultPrevented) document.querySelector('.patient-close')?.click();
    });
}
