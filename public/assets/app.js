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

const floorButtons = [...document.querySelectorAll('[data-floor-filter]')];
const floorRooms = [...document.querySelectorAll('[data-room-floor]')];
floorButtons.forEach(button => button.addEventListener('click', () => {
    const floor = button.dataset.floorFilter;
    floorButtons.forEach(b => b.setAttribute('aria-pressed', String(b === button)));
    floorRooms.forEach(room => { room.hidden = floor !== 'all' && room.dataset.roomFloor !== floor; });
}));
document.querySelectorAll('.pagination[data-sort-key]').forEach(pager => {
    let options;
    try { options = JSON.parse(pager.dataset.sortOptions); } catch (_) { return; }
    if (!Object.keys(options).length) return;
    const panel = pager.closest('.panel');
    const header = document.getElementById(pager.dataset.sortKey) ?? panel?.querySelector('.panel-head');
    if (!header) return;
    const label = document.createElement('label');
    label.className = 'list-sort';
    label.textContent = '정렬';
    const select = document.createElement('select');
    select.setAttribute('aria-label', '목록 정렬');
    select.add(new Option('기본 정렬', ''));
    Object.entries(options).forEach(([value, name]) => select.add(new Option(name, value)));
    select.value = pager.dataset.sortValue;
    select.addEventListener('change', () => {
        const url = new URL(location.href);
        url.searchParams.set(pager.dataset.sortKey, '1');
        url.searchParams.set(pager.dataset.sortKey + '_sort', select.value);
        url.hash = pager.dataset.sortKey;
        location.assign(url.href);
    });
    label.append(select);
    header.append(label);
});
// Non-paginated tables are complete datasets; sort their visible rows locally.
document.querySelectorAll('.table-wrap').forEach(wrap => {
    const panel = wrap.closest('.panel');
    if (panel?.querySelector('.pagination[data-sort-key]')) return;
    const table = wrap.querySelector('table');
    const body = table?.tBodies[0];
    if (!body) return;
    const cols = [...table.querySelectorAll('thead th')];
    const label = document.createElement('label');
    label.className = 'list-sort local-sort';
    label.textContent = '정렬';
    const select = document.createElement('select');
    select.setAttribute('aria-label', '표 정렬');
    const original = [...body.rows];
    select.add(new Option('기본 정렬', ''));
    cols.forEach((th, index) => {
        if (['처리','편집','변경','차트','상세','작업','결과 입력','병상 배정'].includes(th.textContent.trim())) return;
        select.add(new Option(th.textContent.trim() + ' 오름차순', index + ':1'));
        select.add(new Option(th.textContent.trim() + ' 내림차순', index + ':-1'));
    });
    select.addEventListener('change', () => {
        const [index, direction] = select.value.split(':').map(Number);
        const rows = select.value ? [...original].sort((a,b) => {
            const x = a.cells[index]?.textContent.trim() || '';
            const y = b.cells[index]?.textContent.trim() || '';
            return direction * x.localeCompare(y, 'ko', {numeric:true});
        }) : original;
        rows.forEach(row => body.append(row));
    });
    label.append(select);
    wrap.before(label);
});

const menuToggle = document.querySelector('.menu-toggle');
if (menuToggle) {
    const sidebar = menuToggle.closest('.sidebar');
    const mobile = window.matchMedia('(max-width: 700px)');
    const isOpen = () => menuToggle.getAttribute('aria-expanded') === 'true';
    const setMenuOpen = open => {
        menuToggle.setAttribute('aria-expanded', String(open));
        menuToggle.setAttribute('aria-label', open ? '주 메뉴 닫기' : '주 메뉴 열기');
    };

    menuToggle.addEventListener('click', () => setMenuOpen(!isOpen()));
    document.addEventListener('click', event => {
        if (isOpen() && !sidebar.contains(event.target)) setMenuOpen(false);
    });
    document.addEventListener('keydown', event => {
        if (event.key === 'Escape' && isOpen()) {
            event.preventDefault();
            setMenuOpen(false);
            menuToggle.focus();
        }
    }, true);
    mobile.addEventListener('change', () => setMenuOpen(false));
    menuToggle.hidden = false;
}

// An actual name link handles keyboard/new-tab use. Clicking other non-interactive
// cells is a shortcut; forms, buttons, text selection and scrolling keep their jobs.
document.querySelectorAll('[data-patient-row]').forEach(row => {
    let origin = null;
    row.addEventListener('pointerdown', event => { origin = {x: event.clientX, y: event.clientY}; });
    row.addEventListener('click', event => {
        if (event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        if (event.target.closest('a, button, input, select, textarea, label, form, summary')) return;
        if (window.getSelection()?.toString()) return;
        if (origin && Math.hypot(event.clientX - origin.x, event.clientY - origin.y) > 8) return;
        const link = row.querySelector('a.patient-link');
        if (link) link.click();
    });
});
