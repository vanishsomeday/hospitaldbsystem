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

document.querySelectorAll('[data-open-dialog]').forEach(button => {
    button.addEventListener('click', () => document.getElementById(button.dataset.openDialog)?.showModal());
});
document.querySelectorAll('[data-close-registration]').forEach(button => {
    button.addEventListener('click', () => button.closest('dialog')?.close());
});
const workflowTabs = [...document.querySelectorAll('[data-workflow-tab]')];
const workflowPanels = [...document.querySelectorAll('[data-workflow-panel]')];
if (workflowTabs.length) {
    const key = 'hospital.workflow.' + new URLSearchParams(location.search).get('page');
    const activate = index => {
        workflowTabs.forEach(tab => tab.setAttribute('aria-pressed', String(tab.dataset.workflowTab === index)));
        workflowPanels.forEach(panel => { panel.hidden = panel.dataset.workflowPanel !== index; });
        try { sessionStorage.setItem(key, index); } catch (_) {}
    };
    let selected = '0';
    try { selected = sessionStorage.getItem(key) || '0'; } catch (_) {}
    const anchor = location.hash.slice(1);
    const target = anchor && document.getElementById(anchor)?.closest('[data-workflow-panel]');
    if (target) selected = target.dataset.workflowPanel;
    if (!workflowTabs.some(tab => tab.dataset.workflowTab === selected)) selected = '0';
    activate(selected);
    workflowTabs.forEach(tab => tab.addEventListener('click', () => activate(tab.dataset.workflowTab)));
}
