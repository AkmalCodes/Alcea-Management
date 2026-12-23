/*
 * Team & roles (Employer only): change a team member's role, station or who they report to straight
 * from the list, switch people off and on, see the team tree,
 * create / edit / delete roles in the role sheet. (The approval limit moved to Workflows.)
 * Every call returns the whole page state again, so the screen never drifts from the data.
 */
document.addEventListener('alcea:ready', () => {
    'use strict';

    const { api, ui } = window.Alcea;
    const root = document.getElementById('access');
    if (!root) return;

    const teamList = document.getElementById('team-list');
    const roleList = document.getElementById('role-list');
    const roleForm = document.getElementById('role-form');
    const permissionBox = document.getElementById('role-permissions');
    const deleteButton = roleForm.querySelector('[data-delete-role]');
    let state = null;
    let editingRole = null;

    function options(list, selected, valueKey, labelKey) {
        return list.map((entry) => `<option value="${ui.esc(entry[valueKey])}" ${String(entry[valueKey]) === String(selected ?? '') ? 'selected' : ''}>${ui.esc(entry[labelKey])}</option>`).join('');
    }

    function renderTeam() {
        document.getElementById('team-count').textContent = `${state.users.length} people`;
        const me = api.currentUser();
        teamList.innerHTML = `<ul class="plain-list team-list">${state.users.map((user) => `
            <li data-user="${user.id}" class="${user.active ? '' : 'inactive'}">
                <span class="avatar">${ui.esc(ui.initials(user.name))}</span>
                <div class="grow">
                    <div class="truncate"><strong>${ui.esc(user.name)}</strong>${me && me.email === user.email ? ' <span class="tag">You</span>' : ''}${user.active ? '' : ' <span class="tag muted">Deactivated</span>'}</div>
                    <span class="item-sub truncate d-block">${ui.esc(user.email)}</span>
                </div>
                <label class="visually-hidden" for="role-${user.id}">Role of ${ui.esc(user.name)}</label>
                <select class="form-select form-select-sm member-select" id="role-${user.id}" data-field="role_id">${options(state.roles, user.role_id, 'id', 'name')}</select>
                <label class="visually-hidden" for="station-${user.id}">Station of ${ui.esc(user.name)}</label>
                <select class="form-select form-select-sm member-select" id="station-${user.id}" data-field="station">
                    <option value="" ${user.station ? '' : 'selected'}>All stations</option>
                    ${options(state.stations, user.station, 'code', 'label')}
                </select>
                <label class="visually-hidden" for="boss-${user.id}">${ui.esc(user.name)} reports to</label>
                <select class="form-select form-select-sm member-select" id="boss-${user.id}" data-field="reports_to" title="Reports to">
                    <option value="" ${user.reports_to ? '' : 'selected'}>Reports to nobody</option>
                    ${state.users.filter((other) => other.id !== user.id).map((other) => `<option value="${other.id}" ${other.id === user.reports_to ? 'selected' : ''}>Reports to ${ui.esc(other.name)}</option>`).join('')}
                </select>
                ${me && me.email === user.email ? '' : `<button type="button" class="btn-alcea-outline btn-sm" data-toggle-active="${user.active ? '0' : '1'}">${user.active ? 'Deactivate' : 'Turn on'}</button>`}
            </li>`).join('')}</ul>`;
        renderTree();
    }

    /** Who reports to whom, as a nested list (people nobody manages at the top). */
    function renderTree() {
        const box = document.getElementById('team-tree');
        if (!box) return;
        const childrenOf = (id) => state.users.filter((user) => (user.reports_to ?? null) === id);
        const branch = (users) => (users.length ? `<ul>${users.map((user) => `<li><span class="${user.active ? '' : 'text-decoration-line-through text-muted'}">${ui.esc(user.name)}</span> <span class="item-sub">· ${ui.esc(user.role || '')}${user.station ? `, ${ui.esc(user.station_label)}` : ''}</span>${branch(childrenOf(user.id))}</li>`).join('')}</ul>` : '');
        box.innerHTML = `<div class="team-tree">${branch(childrenOf(null))}</div>`;
    }

    function renderRoles() {
        roleList.innerHTML = `<ul class="plain-list">${state.roles.map((role) => `
            <li>
                <div class="grow">
                    <div><strong>${ui.esc(role.name)}</strong> ${role.is_system ? '<span class="tag">Built-in</span>' : '<span class="tag amber">Custom</span>'}</div>
                    <span class="item-sub d-block">${ui.esc(role.description || '')}</span>
                    <span class="item-sub d-block">${role.is_employer ? 'Every permission' : `${role.permissions.length} of ${state.permissions.length} permissions`} · ${role.users_count} ${role.users_count === 1 ? 'person' : 'people'}</span>
                </div>
                <button type="button" class="btn-alcea-outline btn-sm" data-edit-role="${role.id}">Edit</button>
            </li>`).join('')}</ul>`;
    }

    function render(next) {
        state = next;
        renderTeam();
        renderRoles();
    }

    async function load() {
        try {
            render(await api.accessData());
        } catch (error) {
            ui.toast(error.message, 'error');
        }
    }

    // ---------- team: change role / station on the spot ----------
    teamList.addEventListener('change', async (event) => {
        const select = event.target.closest('.member-select');
        if (!select) return;
        const row = select.closest('[data-user]');
        const fields = {
            role_id: Number(row.querySelector('[data-field="role_id"]').value),
            station: row.querySelector('[data-field="station"]').value || null,
            reports_to: Number(row.querySelector('[data-field="reports_to"]').value) || null,
        };
        try {
            const result = await api.updateMember(row.dataset.user, fields);
            render(result);
            ui.toast(result.message);
        } catch (error) {
            ui.toast(error.message, 'error');
            render(state); // put the selects back
        }
    });

    // ---------- deactivate / turn on ----------
    teamList.addEventListener('click', async (event) => {
        const button = event.target.closest('[data-toggle-active]');
        if (!button) return;
        const row = button.closest('[data-user]');
        const person = state.users.find((user) => user.id === Number(row.dataset.user));
        const turnOn = button.dataset.toggleActive === '1';
        if (!turnOn) {
            const ok = await ui.confirmDialog({
                title: `Deactivate ${person.name}?`,
                message: 'They are signed out and cannot sign in. Their open tasks go to the others who can act. You can turn them back on later.',
                confirmText: 'Deactivate',
            });
            if (!ok) return;
        }
        try {
            const result = await api.updateMember(person.id, { active: turnOn });
            render(result);
            ui.toast(result.message);
        } catch (error) {
            ui.toast(error.message, 'error');
        }
    });

    // ---------- role sheet ----------
    function openRoleSheet(role) {
        editingRole = role;
        ui.clearErrors(roleForm);
        document.getElementById('role-sheet-title').textContent = role ? `Edit ${role.name}` : 'New role';
        roleForm.name.value = role ? role.name : '';
        roleForm.name.readOnly = Boolean(role && role.is_system);
        roleForm.description.value = role ? role.description || '' : '';
        const locked = Boolean(role && role.is_employer);
        roleForm.querySelector('[data-employer-note]').hidden = !locked;
        permissionBox.innerHTML = state.permissions.map((permission) => `
            <label class="form-check">
                <input class="form-check-input" type="checkbox" name="permissions[]" value="${ui.esc(permission.code)}"
                    ${role && role.permissions.includes(permission.code) ? 'checked' : ''} ${locked ? 'disabled' : ''}>
                <span class="form-check-label">${ui.esc(permission.label)} <code class="small text-muted">${ui.esc(permission.code)}</code></span>
            </label>`).join('');
        deleteButton.hidden = !role || role.is_system;
        ui.openSheet('role-sheet');
    }

    root.querySelector('[data-new-role]').addEventListener('click', () => openRoleSheet(null));
    roleList.addEventListener('click', (event) => {
        const button = event.target.closest('[data-edit-role]');
        if (button) openRoleSheet(state.roles.find((role) => String(role.id) === button.dataset.editRole));
    });

    roleForm.addEventListener('submit', async (event) => {
        event.preventDefault();
        ui.clearErrors(roleForm);
        const fields = {
            name: roleForm.name.value.trim(),
            description: roleForm.description.value.trim() || null,
            permissions: [...permissionBox.querySelectorAll('input:checked')].map((input) => input.value),
        };
        try {
            const result = editingRole ? await api.updateRole(editingRole.id, fields) : await api.createRole(fields);
            render(result);
            ui.closeSheet('role-sheet');
            ui.toast(result.message);
        } catch (error) {
            ui.showErrors(roleForm, error);
        }
    });

    deleteButton.addEventListener('click', async () => {
        if (!editingRole) return;
        const ok = await ui.confirmDialog({
            title: `Delete ${editingRole.name}?`,
            message: 'The role and its permissions are removed. Nobody may still have this role.',
            confirmText: 'Delete role',
        });
        if (!ok) return;
        try {
            const result = await api.deleteRole(editingRole.id);
            render(result);
            ui.toast(result.message);
        } catch (error) {
            ui.toast(error.message, 'error');
            ui.openSheet('role-sheet');
        }
    });

    load();
});
