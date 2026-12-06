(() => {
    const sidebar = document.getElementById('admin-sidebar');
    const toggle = document.getElementById('admin-menu-toggle');
    const close = document.getElementById('admin-sidebar-close');
    const backdrop = document.getElementById('admin-backdrop');
    const workspace = document.querySelector('.main-content');
    const mobile = window.matchMedia('(max-width: 800px)');
    const setDrawerOpen = (open, restoreFocus = false) => {
        const visible = open && mobile.matches;
        sidebar.classList.toggle('admin-sidebar-open', visible);
        sidebar.inert = mobile.matches && !visible;
        backdrop.classList.toggle('active', visible);
        workspace.inert = visible;
        toggle.setAttribute('aria-expanded', String(visible));
        if (visible) close.focus();
        if (restoreFocus && mobile.matches) toggle.focus();
    };

    toggle.addEventListener('click', () => setDrawerOpen(true));
    close.addEventListener('click', () => setDrawerOpen(false, true));
    backdrop.addEventListener('click', () => setDrawerOpen(false, true));
    document.addEventListener('keydown', event => {
        if (event.key === 'Escape' && sidebar.classList.contains('admin-sidebar-open')) {
            setDrawerOpen(false, true);
        }
    });
    mobile.addEventListener('change', () => setDrawerOpen(false));
    setDrawerOpen(false);
})();

(() => {
    const comparison = document.getElementById('plan-comparison');
    if (!comparison) return;

    const controls = comparison.querySelector('.plan-comparison-filters');
    const buttons = [...controls.querySelectorAll('[data-plan-view]')];
    const groups = [...comparison.querySelectorAll('[data-plan-group]')].map(group => ({
        group,
        rows: [...group.querySelectorAll('[data-plan-gain]')],
    }));
    const note = comparison.querySelector('[data-plan-note]');
    buttons.forEach(button => {
        button.addEventListener('click', () => {
            const gainsOnly = button.dataset.planView === 'gains';
            buttons.forEach(option => option.setAttribute('aria-pressed', String(option === button)));
            groups.forEach(({group, rows}) => {
                rows.forEach(row => { row.hidden = gainsOnly && row.dataset.planGain !== 'true'; });
                group.hidden = rows.every(row => row.hidden);
            });
            note.hidden = !gainsOnly || (note.dataset.planNote !== 'pro' && groups.some(({group}) => !group.hidden));
        });
    });
    controls.hidden = false;
})();

(() => {
    const dialog = document.getElementById('staff-permissions-dialog');
    if (!dialog) return;

    const makeEditor = (fieldset, role) => {
        const mode = fieldset.querySelector('[data-staff-mode]');
        const scope = fieldset.querySelector('[data-staff-scope]');
        const boxes = [...scope.querySelectorAll('input[type="checkbox"]')];
        const otpGroup = fieldset.querySelector('[data-staff-otp-group]');
        const branch = scope.querySelector('[name="branch_id"]');
        const refresh = () => {
            const visible = !role || role.value === 'admin';
            const scoped = mode.value === 'scoped';
            fieldset.hidden = !visible;
            fieldset.disabled = !visible;
            scope.hidden = !scoped;
            scope.disabled = !scoped;
            if (otpGroup) {
                const otp = otpGroup.querySelector('input');
                otpGroup.hidden = scoped;
                otp.disabled = scoped;
                otp.required = !scoped;
                if (scoped) otp.value = '';
            }
        };
        const setGrants = grants => {
            boxes.forEach(box => { box.checked = grants.includes(box.value); });
        };
        scope.querySelectorAll('[data-staff-preset]').forEach(button => {
            button.addEventListener('click', () => setGrants(button.dataset.staffPreset.split(' ')));
        });
        mode.addEventListener('change', refresh);
        role?.addEventListener('change', refresh);
        refresh();
        return (value, grants, assignedBranch) => {
            mode.value = value;
            setGrants(grants);
            if (branch) {
                branch.value = assignedBranch === '0' ? '' : assignedBranch;
                if (assignedBranch !== '0' && !branch.value) branch.selectedIndex = -1;
                branch.required = branch.selectedIndex === -1;
            }
            if (otpGroup) otpGroup.querySelector('input').value = '';
            refresh();
        };
    };

    const addForm = document.querySelector('#addUserModal form');
    makeEditor(addForm.querySelector('[data-staff-editor]'), addForm.querySelector('[name="role"]'));
    const edit = makeEditor(dialog.querySelector('[data-staff-editor]'));
    document.querySelectorAll('[data-staff-edit]').forEach(button => {
        button.addEventListener('click', () => {
            dialog.querySelector('[name="user_id"]').value = button.dataset.staffEdit;
            dialog.querySelector('[data-staff-email]').textContent = button.dataset.staffEmail;
            edit(button.dataset.staffModeValue, button.dataset.staffGrants.split(' '), button.dataset.staffBranch);
            dialog.showModal();
        });
    });
    dialog.querySelector('[data-staff-close]').addEventListener('click', () => dialog.close());
})();
