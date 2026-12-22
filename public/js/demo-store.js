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

    const STORE_KEY = 'alcea-demo-v1';
    const SESSION_KEY = 'alcea-demo-session';
    const CATEGORIES = ['dry', 'frozen', 'wet'];
    const PER_PAGE = 10;
    const ACTIVITY_PER_PAGE = 8;
    const EXPIRY_WARNING_DAYS = 7;
    const MAX_IMAGE_BYTES = 2 * 1024 * 1024;
    const DEMO_USER = { name: 'Demo Barista', email: 'demo@alcea.test', password: 'password' };

    const ApiError = Alcea.ApiError;
    const day = 24 * 60 * 60 * 1000;

    // ---------- helpers ----------
    const nowIso = () => new Date().toISOString();
    const round2 = (value) => Math.round(value * 100) / 100;
    const dateOnly = (date) => {
        const local = new Date(date.getTime() - date.getTimezoneOffset() * 60000);
        return local.toISOString().slice(0, 10);
    };
    const wait = (ms = 120) => new Promise((resolve) => setTimeout(resolve, ms));
    const clone = (value) => JSON.parse(JSON.stringify(value));

    function validationError(errors) {
        return new ApiError(Alcea.firstError(errors), 422, errors);
    }

    // ---------- seeding ----------
    function seed() {
        const data = window.ALCEA_DEMO_DATA || { items: [], actions: [] };
        const now = Date.now();
        const state = { items: [], actions: [], users: [clone(DEMO_USER)], nextItemId: 1, nextActionId: 1 };

        data.items.forEach((row) => {
            const movements = data.actions.filter((action) => action.item === row.name);
            const netChange = movements.reduce((sum, action) => sum + action.change, 0);
            const openedAt = new Date(now - 9 * day).toISOString();
            const item = {
                id: state.nextItemId++,
                name: row.name,
                category: row.category,
                description: row.description,
                quantity: row.quantity,
                unit: row.unit,
                reorder_level: row.reorder_level,
                storage_location: row.storage_location,
                expiration_date: row.expires_in_days === null ? null : dateOnly(new Date(now + row.expires_in_days * day)),
                supplier_name: row.supplier_name,
                supplier_contact: row.supplier_contact,
                image: null,
                created_at: openedAt,
                updated_at: openedAt,
                deleted_at: null,
            };
            state.items.push(item);
            pushAction(state, item, 'added', round2(row.quantity - netChange), 'Opening stock count', 'Daniel', openedAt);
        });

        data.actions.forEach((action) => {
            const item = state.items.find((candidate) => candidate.name === action.item);
            if (!item) return;
            const when = new Date(now - action.days_ago * day - 30 * (1 + action.days_ago) * 60000).toISOString();
            pushAction(state, item, 'adjusted', action.change, action.reason, action.by, when);
            if (when > item.updated_at) item.updated_at = when;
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
            description: text('description') || null,
            quantity: text('quantity'),
            unit: text('unit'),
            reorder_level: text('reorder_level'),
            storage_location: text('storage_location') || null,
            expiration_date: text('expiration_date') || null,
            supplier_name: text('supplier_name') || null,
            supplier_contact: text('supplier_contact') || null,
        };

        if (!fields.name) errors.name = ['The name field is required.'];
        else if (fields.name.length > 255) errors.name = ['The name may not be longer than 255 characters.'];
        if (!CATEGORIES.includes(fields.category)) errors.category = ['Pick dry, frozen or wet.'];
        if (fields.quantity === '' || Number.isNaN(Number(fields.quantity))) errors.quantity = ['The quantity field is required.'];
        else if (Number(fields.quantity) < 0) errors.quantity = ['The quantity must be at least 0.'];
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

    function currentUser() {
        try {
            return JSON.parse(localStorage.getItem(SESSION_KEY)) || null;
        } catch (error) {
            return null;
        }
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
            if (!user || user.password !== password) {
                throw validationError({ email: ['These credentials do not match our records.'] });
            }
            localStorage.setItem(SESSION_KEY, JSON.stringify({ name: user.name, email: user.email }));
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
            state.users.push({ name: name.trim(), email: cleanEmail, password });
            save(state);
            localStorage.setItem(SESSION_KEY, JSON.stringify({ name: name.trim(), email: cleanEmail }));
            return { message: 'Welcome to Alcea!', redirect: '/dashboard/' };
        },

        async logout() {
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

        async createItem(formData) {
            const user = requireUser();
            const fields = await readItemForm(formData, null);
            const state = load();
            const when = nowIso();
            const item = { id: state.nextItemId++, ...fields, created_at: when, updated_at: when, deleted_at: null };
            state.items.push(item);
            pushAction(state, item, 'added', item.quantity, 'New item', user.name);
            save(state);
            return { message: `${item.name} added to inventory.`, item: present(item) };
        },

        async updateItem(id, formData) {
            const user = requireUser();
            const state = load();
            const item = findItem(state, id);
            const fields = await readItemForm(formData, item);
            const difference = round2(fields.quantity - item.quantity);
            Object.assign(item, fields, { updated_at: nowIso() });
            if (difference !== 0) pushAction(state, item, 'adjusted', difference, 'Edited stock count', user.name);
            save(state);
            return { message: `${item.name} updated.`, item: present(item) };
        },

        async adjustStock(id, change, reason) {
            await wait();
            const user = requireUser();
            const state = load();
            const item = findItem(state, id);
            const amount = round2(Number(change));
            if (!amount || Number.isNaN(amount)) throw validationError({ change: ['Enter an amount other than 0.'] });
            if (item.quantity + amount < 0) {
                throw validationError({ change: [`Only ${item.quantity} ${item.unit} in stock.`] });
            }
            item.quantity = round2(item.quantity + amount);
            item.updated_at = nowIso();
            pushAction(state, item, 'adjusted', amount, String(reason || '').trim() || (amount > 0 ? 'Stock received' : 'Stock used'), user.name);
            save(state);
            return { message: `${item.name}: ${amount > 0 ? '+' : ''}${amount} ${item.unit}.`, item: present(item) };
        },

        async deleteItem(id) {
            await wait();
            const user = requireUser();
            const state = load();
            const item = findItem(state, id);
            pushAction(state, item, 'removed', -item.quantity, 'Item deleted', user.name);
            item.deleted_at = nowIso();
            save(state);
            return { message: `${item.name} deleted.` };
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

        /** Demo only: throw away every change and start again from the sample data. */
        reset() {
            localStorage.removeItem(STORE_KEY);
            seed();
        },
    };

    Alcea.LocalApi = LocalApi;
})(window.Alcea);
