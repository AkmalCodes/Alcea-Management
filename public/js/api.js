/*
 * Alcea data layer.
 *
 * The screens never call fetch() directly. They call Alcea.api.<method>(), which is either:
 *   - HttpApi  : talks to the Laravel routes (normal app), or
 *   - LocalApi : keeps everything in the browser's localStorage (static demo, see demo-store.js).
 * Both return the same JSON shapes, so every screen works the same way in both modes.
 */
window.Alcea = window.Alcea || {};

(function (Alcea) {
    'use strict';

    const config = window.ALCEA_CONFIG || { demo: false, links: {} };

    /** Error with the HTTP status and Laravel-style field errors ({ field: ['message'] }). */
    class ApiError extends Error {
        constructor(message, status = 500, errors = {}) {
            super(message);
            this.status = status;
            this.errors = errors;
        }
    }

    function firstError(errors) {
        const first = errors && Object.values(errors)[0];
        return Array.isArray(first) ? first[0] : first;
    }

    function toQuery(params) {
        const query = new URLSearchParams();
        Object.entries(params || {}).forEach(([key, value]) => {
            if (value !== undefined && value !== null && value !== '' && value !== 'all') {
                query.set(key, value);
            }
        });
        const text = query.toString();
        return text ? `?${text}` : '';
    }

    async function request(method, url, body) {
        const headers = { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' };
        if (method !== 'GET') {
            headers['X-CSRF-TOKEN'] = document.querySelector('meta[name="csrf-token"]')?.content || '';
        }

        let payload = body;
        if (body && !(body instanceof FormData)) {
            headers['Content-Type'] = 'application/json';
            payload = JSON.stringify(body);
        }

        let response;
        try {
            response = await fetch(url, { method, headers, body: payload, credentials: 'same-origin' });
        } catch (networkError) {
            throw new ApiError('Could not reach the server. Check your connection and try again.', 0);
        }

        if (response.status === 204) {
            return {};
        }

        const data = await response.json().catch(() => ({}));

        // Session ended or page open too long (expired CSRF token): back to the login pop-up.
        if (response.status === 401 || response.status === 419) {
            window.location.href = `${config.links.home || '/'}?login=1`;
            throw new ApiError('Your session has ended. Please log in again.', response.status);
        }

        if (!response.ok) {
            const failure = new ApiError(data.message || firstError(data.errors) || 'Something went wrong.', response.status, data.errors || {});
            failure.warnings = data.warnings; // workflow setup: "nobody can receive this step" notes
            throw failure;
        }

        return data;
    }

    const HttpApi = {
        login: ({ email, password, remember }) => request('POST', '/login', { email, password, remember: remember ? 1 : 0 }),
        register: (fields) => request('POST', '/register', fields),
        logout: () => request('POST', '/logout'),
        currentUser: () => config.user || null,

        listInventory: (filters) => request('GET', `/inventory${toQuery(filters)}`),
        getItem: (id) => request('GET', `/inventory/${encodeURIComponent(id)}/data`),
        createItem: (formData) => request('POST', '/inventory', formData),
        updateItem: (id, formData) => {
            // Browsers cannot send files with PATCH, so Laravel's method spoofing is used.
            formData.append('_method', 'PATCH');
            return request('POST', `/inventory/${encodeURIComponent(id)}`, formData);
        },
        adjustStock: (id, change, reason) => request('POST', `/inventory/${encodeURIComponent(id)}/adjust`, { change, reason }),
        countStock: (id, counted, reason) => request('POST', `/inventory/${encodeURIComponent(id)}/count`, { counted, reason }),
        deleteItem: (id) => request('DELETE', `/inventory/${encodeURIComponent(id)}`),

        dashboard: (activityPage = 1) => request('GET', `/dashboard/data${toQuery({ page: activityPage })}`),

        // Team & roles (Employer)
        accessData: () => request('GET', '/admin/access/data'),
        createRole: (fields) => request('POST', '/admin/roles', fields),
        updateRole: (id, fields) => request('PATCH', `/admin/roles/${encodeURIComponent(id)}`, fields),
        deleteRole: (id) => request('DELETE', `/admin/roles/${encodeURIComponent(id)}`),
        updateMember: (id, fields) => request('PATCH', `/admin/users/${encodeURIComponent(id)}`, fields),

        // Workflow setup (workflow.manage)
        workflowsData: () => request('GET', '/admin/workflows/data'),
        workflowDetail: (process) => request('GET', `/admin/workflows/${encodeURIComponent(process)}/data`),
        saveWorkflowDraft: (process, fields) => request('PUT', `/admin/workflows/${encodeURIComponent(process)}/draft`, fields),
        discardWorkflowDraft: (process) => request('DELETE', `/admin/workflows/${encodeURIComponent(process)}/draft`),
        publishWorkflow: (process, fields) => request('POST', `/admin/workflows/${encodeURIComponent(process)}/publish`, fields),
        copyWorkflowVersion: (process, versionId) => request('POST', `/admin/workflows/${encodeURIComponent(process)}/versions/${encodeURIComponent(versionId)}/copy`),
        saveSettings: (fields) => request('PATCH', '/admin/workflows/limit', fields),

        // Transaction log (logs.view). The CSV is a plain link: exportLogsUrl() builds it with the filters.
        listLogs: (filters = {}) => request('GET', `/admin/logs/data${toQuery(filters)}`),
        exportLogsUrl: (filters = {}) => `/admin/logs/export${toQuery(filters)}`,

        // Requests (approvals). act() takes FormData when a photo is attached (disposal proof).
        listRequests: (filters = {}) => request('GET', `/requests/list${toQuery(filters)}`),
        requestCounts: () => request('GET', '/requests/counts'),
        getRequest: (id) => request('GET', `/requests/${encodeURIComponent(id)}/data`),
        actOnRequest: (id, fields) => request('POST', `/requests/${encodeURIComponent(id)}/act`, fields),
        cancelRequest: (id, remark) => request('POST', `/requests/${encodeURIComponent(id)}/cancel`, { remark }),
        resubmitRequest: (id, fields) => request('POST', `/requests/${encodeURIComponent(id)}/resubmit`, fields),

        // Tasks inbox
        listTasks: (filters = {}) => request('GET', `/tasks/data${toQuery(filters)}`),

        // Assets
        listAssets: (filters = {}) => request('GET', `/assets${toQuery(filters)}`),
        getAsset: (id) => request('GET', `/assets/${encodeURIComponent(id)}/data`),
        registerAsset: (fields) => request('POST', '/assets', fields),
        reportDamage: (id, reason) => request('POST', `/assets/${encodeURIComponent(id)}/damage`, { reason }),
        raiseDisposal: (id, fields) => request('POST', `/assets/${encodeURIComponent(id)}/dispose`, fields),
    };

    Alcea.ApiError = ApiError;
    Alcea.firstError = firstError;
    Alcea.HttpApi = HttpApi;
})(window.Alcea);
