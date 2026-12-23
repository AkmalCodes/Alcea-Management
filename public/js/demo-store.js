/*
 * LocalApi: the same methods as HttpApi (api.js), but everything lives in localStorage.
 * Used by the static demo (php artisan demo:build), so the app works on GitHub Pages
 * with no server. Rules copy the Laravel side: same validation, same low-stock and
 * "expiring soon" logic, same stock history and soft delete.
 *
 * Sample data comes from window.ALCEA_DEMO_DATA (written by demo:build from
 * database/seeders/data/*.php), with dates worked out from "today".
 */
window.Alcea = window.Alcea || {};

(function (Alcea) {
    'use strict';

    // v2: roles, team and settings were added; an old v1 copy is simply ignored.
    // v3: requests, assets and forecasts were added; an older copy is simply ignored.
    const STORE_KEY = 'alcea-demo-v5';
    const SESSION_KEY = 'alcea-demo-session';
    const CATEGORIES = ['dry', 'frozen', 'wet'];
    const PER_PAGE = 10;
    const ACTIVITY_PER_PAGE = 8;
    const EXPIRY_WARNING_DAYS = 7;
    const MAX_IMAGE_BYTES = 2 * 1024 * 1024;
    // The fixed ids of the built-in roles, the same as database/seeders/RolesTableSeeder.php.
    const ROLE_IDS = { employer: 1, employee: 2, manager: 3, inspector: 4 };

    const ApiError = Alcea.ApiError;
    const day = 24 * 60 * 60 * 1000;

    // ---------- helpers ----------
    const nowIso = () => new Date().toISOString();
    const round2 = (value) => Math.round(value * 100) / 100;
    const dateOnly = (date) => {
        const local = new Date(date.getTime() - date.getTimezoneOffset() * 60000);
        return local.toISOString().slice(0, 10);
    };
    // A short pause so the demo behaves like a network call (loading states show) without feeling slow.
    // While the sample story replays (demo-admin.js) the pause is skipped.
    let fast = false;
    const wait = (ms = 60) => (fast ? Promise.resolve() : new Promise((resolve) => setTimeout(resolve, ms)));
    const setFast = (on) => { fast = Boolean(on); };
    const clone = (value) => JSON.parse(JSON.stringify(value));

    function validationError(errors) {
        return new ApiError(Alcea.firstError(errors), 422, errors);
    }

    // ---------- seeding ----------
    function seed() {
        const data = window.ALCEA_DEMO_DATA || { items: [], actions: [], team: [], rules: {} };
        const now = Date.now();
        const state = {
            items: [], actions: [], roles: [], users: [], settings: { approval_limit: data.approval_limit ?? 100 },
            requests: [], assets: [], counters: {}, tasks: [], workflowVersions: [], auditLogs: [],
            nextItemId: 1, nextActionId: 1, nextRoleId: 5, nextUserId: 1, nextRequestId: 1, nextAssetId: 1, nextTaskId: 1, nextVersionId: 1, nextLogId: 1,
        };

        // Roles and the sample team come from config/workflows.json and database/seeders/data/team.php.
        Object.entries(rules().roles || {}).forEach(([slug, role]) => {
            state.roles.push({
                id: ROLE_IDS[slug] ?? state.nextRoleId++,
                name: role.label,
                slug,
                description: role.description,
                permissions: role.permissions === '*' ? [] : role.permissions,
                is_system: role.system,
            });
        });
        state.roles.sort((a, b) => a.id - b.id);
        (data.team || []).forEach((member) => {
            state.users.push({
                id: state.nextUserId++,
                name: member.name,
                email: member.email,
                password: 'password',
                role_id: state.roles.find((role) => role.slug === member.role)?.id ?? ROLE_IDS.employee,
                station: member.station,
                active: true,
                reports_to: null,
            });
        });
        (data.team || []).forEach((member) => {
            const user = state.users.find((candidate) => candidate.email === member.email);
            user.reports_to = state.users.find((candidate) => candidate.email === member.reports_to)?.id ?? null;
        });

        // 18 months of monthly usage (for the forecast) + the last week of movements, as in InventoryTableSeeder.
        const allActions = [...(data.history || []), ...data.actions];
        const monthStart = new Date(); monthStart.setDate(1); monthStart.setHours(0, 0, 0, 0);
        const monthsBack = (months, plusDays, minutes) => {
            const date = new Date(monthStart);
            date.setMonth(date.getMonth() - months);
            date.setDate(date.getDate() + plusDays);
            date.setMinutes(minutes);
            return date.toISOString();
        };

        data.items.forEach((row) => {
            const movements = allActions.filter((action) => action.item === row.name);
            const netChange = movements.reduce((sum, action) => sum + action.change, 0);
            const openedAt = monthsBack(19, 0, 0);
            const item = {
                id: state.nextItemId++,
                name: row.name,
                category: row.category,
                station: row.station || 'store',
                description: row.description,
                quantity: row.quantity,
                unit: row.unit,
                unit_cost: row.unit_cost || 0,
                reorder_level: row.reorder_level,
                storage_location: row.storage_location,
                expiration_date: row.expires_in_days === null ? null : dateOnly(new Date(now + row.expires_in_days * day)),
                supplier_name: row.supplier_name,
                supplier_contact: row.supplier_contact,
                image: null,
                created_at: openedAt,
                updated_at: openedAt,
                deleted_at: null,
                // ARIMA forecast from demo:build: this month first, then the next months.
                forecast: (data.forecast || {})[row.name] || [],
            };
            state.items.push(item);
            pushAction(state, item, 'added', round2(row.quantity - netChange), 'Opening stock count', 'Daniel', openedAt);
        });

        allActions.forEach((action) => {
            const item = state.items.find((candidate) => candidate.name === action.item);
            if (!item) return;
            const when = action.months_ago !== undefined
                ? monthsBack(action.months_ago, 14, action.minutes || 0)
                : new Date(now - action.days_ago * day - 30 * (1 + action.days_ago) * 60000).toISOString();
            pushAction(state, item, 'adjusted', action.change, action.reason, action.by, when);
            if (when > item.updated_at) item.updated_at = when;
        });

        (data.assets || []).forEach((row) => {
            const bought = new Date(); bought.setMonth(bought.getMonth() - row.bought_months_ago);
            const { bought_months_ago: ignored, ...fields } = row;
            state.assets.push({ id: state.nextAssetId++, ...fields, purchase_date: dateOnly(bought), disposal: null, created_at: bought.toISOString() });
        });

        save(state);
        return state;
    }

    function pushAction(state, item, type, change, reason, by, when = nowIso()) {
        state.actions.push({
            id: state.nextActionId++,
            inventory_id: item.id,
            action_type: type,
            quantity_changed: change,
            reason_for_action: reason,
            performed_by: by,
            created_at: when,
            updated_at: when,
        });
    }

    /**
     * One transaction-log line, same fields as App\Support\Audit::record(). by = the user row
     * (defaults to whoever is signed in).
     */
    function audit(state, event, summary, { subjectType = null, subjectId = null, before = null, after = null, reference = null, station = null, by = undefined } = {}) {
        state.auditLogs = state.auditLogs || [];
        state.nextLogId = state.nextLogId || 1;
        let actor = by;
        if (actor === undefined) {
            const client = currentUser();
            actor = client ? state.users.find((user) => user.id === client.id) : null;
        }
        state.auditLogs.push({
            id: state.nextLogId++,
            occurred_at: nowIso(),
            user_id: actor?.id ?? null,
            user_name: actor?.name ?? null,
            role_name: actor ? (state.roles.find((role) => role.id === actor.role_id)?.name ?? null) : null,
            event,
            group: event.split('.')[0],
            subject_type: subjectType,
            subject_id: subjectId,
            reference,
            station,
            summary: String(summary).slice(0, 255),
            before,
            after,
            ip: null,
        });
    }

    /** Only the keys that changed, as [before, after]. */
    function diff(before, after) {
        const changedBefore = {};
        const changedAfter = {};
        new Set([...Object.keys(before), ...Object.keys(after)]).forEach((key) => {
            if (JSON.stringify(before[key] ?? null) !== JSON.stringify(after[key] ?? null)) {
                changedBefore[key] = before[key] ?? null;
                changedAfter[key] = after[key] ?? null;
            }
        });
        return [changedBefore, changedAfter];
    }

    function load() {
        try {
            const raw = localStorage.getItem(STORE_KEY);
            return raw ? JSON.parse(raw) : seed();
        } catch (error) {
            return seed();
        }
    }

    function save(state) {
        try {
            localStorage.setItem(STORE_KEY, JSON.stringify(state));
        } catch (error) {
            throw new ApiError('Your browser storage is full. Use a smaller photo or reset the demo.', 507);
        }
    }

    // ---------- shaping (same extra fields the Laravel model appends) ----------
    function present(item) {
        const today = new Date();
        today.setHours(23, 59, 59, 999);
        const warnUntil = new Date(today.getTime() + EXPIRY_WARNING_DAYS * day);
        return {
            ...item,
            image_url: item.image || `/img/items/${item.category || 'dry'}.svg`,
            is_low_stock: item.reorder_level > 0 && item.quantity <= item.reorder_level,
            expires_soon: item.expiration_date !== null && new Date(`${item.expiration_date}T00:00:00`) <= warnUntil,
        };
    }

    function findItem(state, id) {
        const item = state.items.find((candidate) => String(candidate.id) === String(id) && !candidate.deleted_at);
        if (!item) throw new ApiError('That item no longer exists.', 404);
        return item;
    }

    function paginate(rows, page, perPage) {
        const total = rows.length;
        const lastPage = Math.max(1, Math.ceil(total / perPage));
        const current = Math.min(Math.max(1, parseInt(page, 10) || 1), lastPage);
        const start = (current - 1) * perPage;
        return {
            items: rows.slice(start, start + perPage),
            meta: {
                current_page: current,
                last_page: lastPage,
                per_page: perPage,
                total,
                from: total ? start + 1 : null,
                to: total ? Math.min(start + perPage, total) : null,
            },
        };
    }

    // ---------- validation (mirrors App\Http\Requests\InventoryRequest) ----------
    async function readItemForm(formData, existing) {
        const text = (name) => String(formData.get(name) ?? '').trim();
        const errors = {};
        const fields = {
            name: text('name'),
            category: text('category').toLowerCase(),
            station: text('station'),
            description: text('description') || null,
            quantity: text('quantity'),
            unit: text('unit'),
            unit_cost: text('unit_cost'),
            reorder_level: text('reorder_level'),
            storage_location: text('storage_location') || null,
            expiration_date: text('expiration_date') || null,
            supplier_name: text('supplier_name') || null,
            supplier_contact: text('supplier_contact') || null,
        };

        if (!fields.name) errors.name = ['The name field is required.'];
        else if (fields.name.length > 255) errors.name = ['The name may not be longer than 255 characters.'];
        if (!CATEGORIES.includes(fields.category)) errors.category = ['Pick dry, frozen or wet.'];
        if (!['bar', 'kitchen', 'store'].includes(fields.station)) errors.station = ['The station field is required.'];
        // Only a new item takes a quantity; an existing item's stock changes through in / out / count.
        if (existing) fields.quantity = String(existing.quantity);
        else if (fields.quantity === '' || Number.isNaN(Number(fields.quantity))) errors.quantity = ['The quantity field is required.'];
        else if (Number(fields.quantity) < 0) errors.quantity = ['The quantity must be at least 0.'];
        if (fields.unit_cost !== '' && (Number.isNaN(Number(fields.unit_cost)) || Number(fields.unit_cost) < 0)) {
            errors.unit_cost = ['The cost must be at least 0.'];
        }
        if (!fields.unit) errors.unit = ['The unit field is required.'];
        if (fields.reorder_level !== '' && (Number.isNaN(Number(fields.reorder_level)) || Number(fields.reorder_level) < 0)) {
            errors.reorder_level = ['The reorder level must be at least 0.'];
        }
        if (fields.expiration_date && Number.isNaN(Date.parse(fields.expiration_date))) {
            errors.expiration_date = ['The expiration date is not a valid date.'];
        }

        let image = existing ? existing.image : null;
        const file = formData.get('image');
        if (file && file.size > 0) {
            if (!/^image\/(jpeg|png|webp|gif)$/.test(file.type)) errors.image = ['The image must be a jpeg, png, webp or gif file.'];
            else if (file.size > MAX_IMAGE_BYTES) errors.image = ['The image may not be larger than 2 MB.'];
            else image = await shrinkImage(file);
        } else if (formData.get('remove_image') === '1') {
            image = null;
        }

        if (Object.keys(errors).length) throw validationError(errors);

        fields.quantity = round2(Number(fields.quantity));
        fields.reorder_level = fields.reorder_level === '' ? 0 : round2(Number(fields.reorder_level));
        fields.unit_cost = fields.unit_cost === '' ? 0 : round2(Number(fields.unit_cost));
        fields.image = image;
        return fields;
    }

    /** Photos are resized to 480px and stored as JPEG data so localStorage does not fill up. */
    function shrinkImage(file) {
        return new Promise((resolve, reject) => {
            const reader = new FileReader();
            reader.onerror = () => reject(validationError({ image: ['That image could not be read.'] }));
            reader.onload = () => {
                const img = new Image();
                img.onerror = () => reject(validationError({ image: ['That image could not be read.'] }));
                img.onload = () => {
                    const scale = Math.min(1, 480 / Math.max(img.width, img.height));
                    const canvas = document.createElement('canvas');
                    canvas.width = Math.round(img.width * scale);
                    canvas.height = Math.round(img.height * scale);
                    canvas.getContext('2d').drawImage(img, 0, 0, canvas.width, canvas.height);
                    resolve(canvas.toDataURL('image/jpeg', 0.82));
                };
                img.src = reader.result;
            };
            reader.readAsDataURL(file);
        });
    }

    // ---------- roles and permissions (same rules as app/Models/Role.php and User.php) ----------
    function rules() {
        return (window.ALCEA_DEMO_DATA && window.ALCEA_DEMO_DATA.rules) || { permissions: {}, stations: {}, roles: {} };
    }

    const permissionCodes = () => Object.keys(rules().permissions || {});

    function rolePermissions(role) {
        if (!role) return [];
        if (role.slug === 'employer') return permissionCodes(); // the owner always has everything
        return permissionCodes().filter((code) => role.permissions.includes(code));
    }

    function stationLabel(station) {
        return station ? (rules().stations[station] || station) : 'All stations';
    }

    /** The signed-in user in the same shape as User::toClient(); read fresh, so a role change shows at once. */
    function toClient(state, user) {
        const role = state.roles.find((candidate) => candidate.id === user.role_id);
        return {
            id: user.id,
            name: user.name,
            email: user.email,
            role: role ? role.name : null,
            role_slug: role ? role.slug : null,
            station: user.station,
            station_label: stationLabel(user.station),
            permissions: rolePermissions(role),
        };
    }

    function currentUser() {
        try {
            const session = JSON.parse(localStorage.getItem(SESSION_KEY));
            if (!session) return null;
            const state = load();
            const user = state.users.find((candidate) => candidate.email === session.email);
            if (user && user.active === false) {
                // Deactivated while signed in: signed out at once, as EnsureUserIsActive does.
                localStorage.removeItem(SESSION_KEY);
                return null;
            }
            return user ? toClient(state, user) : null;
        } catch (error) {
            return null;
        }
    }

    function requirePermission(permission) {
        const user = requireUser();
        if (!user.permissions.includes(permission)) throw new ApiError('You do not have permission to do that.', 403);
        return user;
    }

    function refuse(message) {
        return validationError({ access: [message] });
    }

    /** Same shape as Admin\AccessController::snapshot(). */
    function accessSnapshot(state, message) {
        const byName = (a, b) => a.name.localeCompare(b.name);
        return {
            message,
            permissions: Object.entries(rules().permissions).map(([code, label]) => ({ code, label })),
            stations: Object.entries(rules().stations).map(([code, label]) => ({ code, label })),
            roles: state.roles.map((role) => ({
                id: role.id,
                name: role.name,
                slug: role.slug,
                description: role.description,
                permissions: rolePermissions(role),
                is_system: role.is_system,
                is_employer: role.slug === 'employer',
                users_count: state.users.filter((user) => user.role_id === role.id).length,
            })),
            users: [...state.users].sort(byName).map((user) => ({
                id: user.id,
                name: user.name,
                email: user.email,
                role_id: user.role_id,
                role: state.roles.find((role) => role.id === user.role_id)?.name ?? null,
                station: user.station,
                station_label: stationLabel(user.station),
                reports_to: user.reports_to ?? null,
                reports_to_name: state.users.find((other) => other.id === user.reports_to)?.name ?? null,
                staff_count: state.users.filter((other) => other.reports_to === user.id).length,
                active: user.active !== false,
            })),
            approval_limit: state.settings.approval_limit,
        };
    }

    /** True when the change would leave nobody able to manage roles (no lock-out). */
    function wouldLeaveNoManager(state, { userId = null, roleId = null } = {}) {
        return !state.users.some((user) => {
            if (user.id === userId || user.role_id === roleId || user.active === false) return false;
            return rolePermissions(state.roles.find((role) => role.id === user.role_id)).includes('roles.manage');
        });
    }

    function readRole(state, fields, existing) {
        const name = String(fields.name || '').trim();
        const errors = {};
        if (!name) errors.name = ['The name field is required.'];
        else if (name.length > 50) errors.name = ['The name may not be greater than 50 characters.'];
        else if (state.roles.some((role) => role.name.toLowerCase() === name.toLowerCase() && role !== existing)) errors.name = ['There is already a role with that name.'];
        if (Object.keys(errors).length) throw validationError(errors);
        const description = String(fields.description || '').trim().slice(0, 255) || null;
        const permissions = permissionCodes().filter((code) => (fields.permissions || []).includes(code));
        return { name, description, permissions };
    }

    function roleFacts(role) {
        return { name: role.name, description: role.description ?? null, permissions: rolePermissions(role) };
    }

    function uniqueSlug(state, name) {
        const base = name.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/(^-|-$)/g, '') || 'role';
        let slug = base;
        for (let i = 2; state.roles.some((role) => role.slug === slug); i++) slug = `${base}-${i}`;
        return slug;
    }

    function requireUser() {
        const user = currentUser();
        if (!user) {
            window.location.href = '/?login=1';
            throw new ApiError('Please log in first.', 401);
        }
        return user;
    }

    // ---------- the API ----------
    const LocalApi = {
        async login({ email, password }) {
            await wait();
            const state = load();
            const user = state.users.find((candidate) => candidate.email.toLowerCase() === String(email || '').trim().toLowerCase());
            if (!email || !password) {
                throw validationError({ email: ['Enter your email and password.'] });
            }
            if (!user || user.password !== password || user.active === false) {
                audit(state, 'auth.login_failed', `Failed sign-in for ${String(email).slice(0, 120)}`, { subjectType: user ? 'User' : null, subjectId: user ? user.id : null, by: user || null });
                save(state);
                throw validationError({ email: [user && user.password === password
                    ? 'This account has been deactivated. Ask the owner to turn it back on.'
                    : 'These credentials do not match our records.'] });
            }
            localStorage.setItem(SESSION_KEY, JSON.stringify({ email: user.email }));
            audit(state, 'auth.login', `${user.name} signed in`, { subjectType: 'User', subjectId: user.id, by: user });
            save(state);
            return { redirect: '/dashboard/' };
        },

        async register({ name, email, password, password_confirmation: confirmation }) {
            await wait();
            const state = load();
            const errors = {};
            const cleanEmail = String(email || '').trim();
            if (!String(name || '').trim()) errors.name = ['The name field is required.'];
            if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(cleanEmail)) errors.email = ['Enter a valid email address.'];
            else if (state.users.some((user) => user.email.toLowerCase() === cleanEmail.toLowerCase())) errors.email = ['The email has already been taken.'];
            if (!password || password.length < 8) errors.password = ['The password must be at least 8 characters.'];
            else if (password !== confirmation) errors.password = ['The password confirmation does not match.'];
            if (Object.keys(errors).length) throw validationError(errors);

            // Demo only: kept in this browser, never sent anywhere.
            // Everyone starts as an Employee with no station, as in RegisterController.
            state.users.push({ id: state.nextUserId++, name: name.trim(), email: cleanEmail, password, role_id: ROLE_IDS.employee, station: null, active: true });
            save(state);
            localStorage.setItem(SESSION_KEY, JSON.stringify({ email: cleanEmail }));
            return { message: 'Welcome to Alcea!', redirect: '/dashboard/' };
        },

        async logout() {
            const state = load();
            const client = currentUser();
            const user = client ? state.users.find((candidate) => candidate.id === client.id) : null;
            if (user) {
                audit(state, 'auth.logout', `${user.name} signed out`, { subjectType: 'User', subjectId: user.id, by: user });
                save(state);
            }
            localStorage.removeItem(SESSION_KEY);
            return {};
        },

        currentUser,

        async listInventory(filters = {}) {
            await wait();
            requireUser();
            const state = load();
            const search = String(filters.search || '').trim().toLowerCase();
            const category = String(filters.category || 'all').toLowerCase();

            let rows = state.items.filter((item) => !item.deleted_at).map(present);
            if (CATEGORIES.includes(category)) rows = rows.filter((item) => item.category === category);
            if (search) {
                rows = rows.filter((item) => [item.name, item.supplier_name, item.storage_location]
                    .some((value) => String(value || '').toLowerCase().includes(search)));
            }
            if (filters.stock === 'low') rows = rows.filter((item) => item.is_low_stock);
            if (filters.stock === 'expiring') rows = rows.filter((item) => item.expires_soon);
            rows.sort((a, b) => a.name.localeCompare(b.name));

            return paginate(rows, filters.page, PER_PAGE);
        },

        async getItem(id) {
            await wait();
            requireUser();
            const state = load();
            const item = findItem(state, id);
            const history = state.actions
                .filter((action) => action.inventory_id === item.id)
                .sort((a, b) => b.created_at.localeCompare(a.created_at))
                .slice(0, 50);
            return { item: present(item), history };
        },

        async dashboard(activityPage = 1) {
            await wait();
            requireUser();
            const state = load();
            const live = state.items.filter((item) => !item.deleted_at).map(present);
            const lowStock = live.filter((item) => item.is_low_stock)
                .sort((a, b) => a.quantity / a.reorder_level - b.quantity / b.reorder_level);
            const expiring = live.filter((item) => item.expires_soon)
                .sort((a, b) => a.expiration_date.localeCompare(b.expiration_date));
            const weekAgo = new Date(Date.now() - 7 * day).toISOString();
            const recent = state.actions
                .filter((action) => action.created_at >= weekAgo)
                .sort((a, b) => b.created_at.localeCompare(a.created_at))
                .map((action) => ({ ...action, inventory: present(state.items.find((item) => item.id === action.inventory_id)) }));
            const activity = paginate(recent, activityPage, ACTIVITY_PER_PAGE);

            return {
                totals: {
                    items: live.length,
                    low_stock: lowStock.length,
                    expiring_soon: expiring.length,
                    movements_this_week: recent.length,
                },
                categories: Object.fromEntries(CATEGORIES.map((category) => [category, live.filter((item) => item.category === category).length])),
                low_stock: lowStock,
                expiring,
                activity: { items: activity.items, meta: activity.meta },
            };
        },

        // ---------- Team & roles (Employer: roles.manage) ----------
        async accessData() {
            await wait();
            requirePermission('roles.manage');
            return accessSnapshot(load());
        },

        async createRole(fields) {
            await wait();
            requirePermission('roles.manage');
            const state = load();
            const clean = readRole(state, fields, null);
            const role = { id: state.nextRoleId++, slug: uniqueSlug(state, clean.name), is_system: false, ...clean };
            state.roles.push(role);
            audit(state, 'role.created', `Role ${role.name} created`, { subjectType: 'Role', subjectId: role.id, after: roleFacts(role) });
            save(state);
            return accessSnapshot(state, `Role "${role.name}" created.`);
        },

        async updateRole(id, fields) {
            await wait();
            requirePermission('roles.manage');
            const state = load();
            const role = state.roles.find((candidate) => candidate.id === Number(id));
            if (!role) throw new ApiError('That role no longer exists.', 404);
            const clean = readRole(state, fields, role);
            const before = roleFacts(role);
            if (role.slug === 'employer') {
                role.description = clean.description ?? role.description;
            } else {
                if (!clean.permissions.includes('roles.manage') && rolePermissions(role).includes('roles.manage') && wouldLeaveNoManager(state, { roleId: role.id })) {
                    throw refuse('Someone must keep "Manage roles". Give it to another role first.');
                }
                if (!role.is_system) role.name = clean.name;
                role.description = clean.description;
                role.permissions = clean.permissions;
            }
            const [changedBefore, changedAfter] = diff(before, roleFacts(role));
            if (Object.keys(changedAfter).length) {
                audit(state, 'role.updated', `Role ${role.name} changed`, { subjectType: 'Role', subjectId: role.id, before: changedBefore, after: changedAfter });
            }
            save(state);
            return accessSnapshot(state, `Role "${role.name}" saved.`);
        },

        async deleteRole(id) {
            await wait();
            requirePermission('roles.manage');
            const state = load();
            const role = state.roles.find((candidate) => candidate.id === Number(id));
            if (!role) throw new ApiError('That role no longer exists.', 404);
            if (role.is_system) throw refuse(`"${role.name}" is a built-in role and cannot be deleted.`);
            const count = state.users.filter((user) => user.role_id === role.id).length;
            if (count > 0) throw refuse(`Move the ${count} ${count === 1 ? 'person' : 'people'} with this role to another role first.`);
            audit(state, 'role.deleted', `Role ${role.name} deleted`, { subjectType: 'Role', subjectId: role.id, before: roleFacts(role) });
            state.roles = state.roles.filter((candidate) => candidate !== role);
            save(state);
            return accessSnapshot(state, `Role "${role.name}" deleted.`);
        },

        async updateMember(id, fields) {
            await wait();
            requirePermission('roles.manage');
            const state = load();
            const user = state.users.find((candidate) => candidate.id === Number(id));
            const role = state.roles.find((candidate) => candidate.id === Number(fields.role_id));
            if (!user) throw new ApiError('That person no longer exists.', 404);
            if (!role) throw validationError({ role_id: ['The selected role is invalid.'] });
            const station = fields.station || null;
            if (station && !rules().stations[station]) throw validationError({ station: ['The selected station is invalid.'] });
            const isOwner = rolePermissions(state.roles.find((candidate) => candidate.id === user.role_id)).includes('roles.manage');
            if (isOwner && !rolePermissions(role).includes('roles.manage') && wouldLeaveNoManager(state, { userId: user.id })) {
                throw refuse(`${user.name} is the last person who can manage roles, so their role cannot change.`);
            }
            user.role_id = role.id;
            user.station = station;
            save(state);
            return accessSnapshot(state, `${user.name} is now ${role.name} (${stationLabel(station)}).`);
        },

        async saveSettings(fields) {
            await wait();
            requirePermission('roles.manage');
            const limit = Number(fields.approval_limit);
            if (fields.approval_limit === '' || !Number.isFinite(limit) || limit < 0 || limit > 1000000) {
                throw validationError({ approval_limit: ['Enter an amount between 0 and 1,000,000.'] });
            }
            const state = load();
            state.settings.approval_limit = round2(limit);
            save(state);
            return accessSnapshot(state, 'Approval limit saved.');
        },

        /** Demo only: throw away every change and start again from the sample data. */
        reset() {
            localStorage.removeItem(STORE_KEY);
            seed();
        },
    };

    Alcea.LocalApi = LocalApi;
    // Shared with demo-workflow.js (requests, assets, forecast), which adds its methods to LocalApi.
    Alcea.demoInternals = {
        load, save, wait, nowIso, round2, dateOnly, clone, day, validationError, ApiError, audit, diff, refuse, accessSnapshot,
        requireUser, requirePermission, currentUser, toClient, rules, rolePermissions, stationLabel,
        present, findItem, paginate, pushAction, readItemForm, shrinkImage, PER_PAGE,
        setFast, STORE_KEY, SESSION_KEY,
    };
})(window.Alcea);
