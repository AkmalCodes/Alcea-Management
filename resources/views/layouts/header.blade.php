{{-- Brand row + menu row, as in the original design. data-show="in|out" hides parts by login state. --}}
<div class="site-top">
    <div class="container d-flex align-items-center justify-content-between gap-2">
        <a class="brand" href="{{ $alcea['links']['home'] }}">
            <img src="/img/logo.svg" alt="">
            <span class="brand-text">Alcea <span class="brand-sub">Management</span></span>
        </a>

        <div class="d-flex align-items-center gap-1">
            {{-- Light / dark switch: the knob slides from the sun (left) to the moon (right). app.js keeps the choice. --}}
            <button type="button" class="theme-switch" role="switch" aria-checked="false" aria-label="Dark mode" title="Dark mode" data-theme-toggle>
                <svg class="theme-icon sun" width="13" height="13" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true"><path d="M8 11a3 3 0 1 1 0-6 3 3 0 0 1 0 6m0 1a4 4 0 1 0 0-8 4 4 0 0 0 0 8M8 0a.5.5 0 0 1 .5.5v2a.5.5 0 0 1-1 0v-2A.5.5 0 0 1 8 0m0 13a.5.5 0 0 1 .5.5v2a.5.5 0 0 1-1 0v-2A.5.5 0 0 1 8 13m8-5a.5.5 0 0 1-.5.5h-2a.5.5 0 0 1 0-1h2a.5.5 0 0 1 .5.5M3 8a.5.5 0 0 1-.5.5h-2a.5.5 0 0 1 0-1h2A.5.5 0 0 1 3 8m10.657-5.657a.5.5 0 0 1 0 .707l-1.414 1.415a.5.5 0 1 1-.707-.708l1.414-1.414a.5.5 0 0 1 .707 0m-9.193 9.193a.5.5 0 0 1 0 .707L3.05 13.657a.5.5 0 0 1-.707-.707l1.414-1.414a.5.5 0 0 1 .707 0m9.193 2.121a.5.5 0 0 1-.707 0l-1.414-1.414a.5.5 0 0 1 .707-.707l1.414 1.414a.5.5 0 0 1 0 .707M4.464 4.465a.5.5 0 0 1-.707 0L2.343 3.05a.5.5 0 1 1 .707-.707l1.414 1.414a.5.5 0 0 1 0 .708"/></svg>
                <svg class="theme-icon moon" width="12" height="12" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true"><path d="M6 .278a.77.77 0 0 1 .08.858 7.2 7.2 0 0 0-.878 3.46c0 4.021 3.278 7.277 7.318 7.277q.792-.001 1.533-.16a.79.79 0 0 1 .81.316.73.73 0 0 1-.031.893A8.35 8.35 0 0 1 8.344 16C3.734 16 0 12.286 0 7.71 0 4.266 2.114 1.312 5.124.06A.75.75 0 0 1 6 .278"/></svg>
                <span class="theme-knob" aria-hidden="true"></span>
            </button>

            <span class="top-user d-none d-sm-inline me-1" data-show="in">Hi, <strong data-user-name>{{ $user?->name }}</strong> <span class="role-badge" data-user-role>{{ $user?->role?->role_name }}</span></span>

            <button type="button" class="top-link" data-show="out" data-open="login-sheet" aria-label="Login">
                <span>Login</span>
                <svg width="16" height="16" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M6 3.5a.5.5 0 0 1 .5-.5h8a.5.5 0 0 1 .5.5v9a.5.5 0 0 1-.5.5h-8a.5.5 0 0 1-.5-.5v-2a.5.5 0 0 0-1 0v2A1.5 1.5 0 0 0 6.5 14h8a1.5 1.5 0 0 0 1.5-1.5v-9A1.5 1.5 0 0 0 14.5 2h-8A1.5 1.5 0 0 0 5 3.5v2a.5.5 0 0 0 1 0z"/><path fill-rule="evenodd" d="M11.854 8.354a.5.5 0 0 0 0-.708l-3-3a.5.5 0 1 0-.708.708L10.293 7.5H1.5a.5.5 0 0 0 0 1h8.793l-2.147 2.146a.5.5 0 0 0 .708.708z"/></svg>
            </button>
            <button type="button" class="top-link" data-show="out" data-open="register-sheet">
                <span>Register</span>
            </button>

            <button type="button" class="top-link" data-show="in" data-action="logout" aria-label="Logout" title="Logout">
                <span>Logout</span>
                <svg width="16" height="16" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M10 12.5a.5.5 0 0 1-.5.5h-8a.5.5 0 0 1-.5-.5v-9a.5.5 0 0 1 .5-.5h8a.5.5 0 0 1 .5.5v2a.5.5 0 0 0 1 0v-2A1.5 1.5 0 0 0 9.5 2h-8A1.5 1.5 0 0 0 0 3.5v9A1.5 1.5 0 0 0 1.5 14h8a1.5 1.5 0 0 0 1.5-1.5v-2a.5.5 0 0 0-1 0z"/><path fill-rule="evenodd" d="M15.854 8.354a.5.5 0 0 0 0-.708l-3-3a.5.5 0 0 0-.708.708L14.293 7.5H5.5a.5.5 0 0 0 0 1h8.793l-2.147 2.146a.5.5 0 0 0 .708.708z"/></svg>
            </button>

            {{-- Three bars that turn into a cross when the menu opens. --}}
            <button type="button" class="nav-toggle d-md-none" data-show="in" aria-controls="site-nav" aria-expanded="false" aria-label="Menu">
                <span class="nav-toggle-bars" aria-hidden="true"><span></span><span></span><span></span></span>
                <span class="nav-badge nav-toggle-badge" data-badge="tasks" hidden></span>
            </button>
        </div>
    </div>
</div>

{{--
    Menu. The links are swapped in place by app.js (only <main> reloads), so this bar stays put between pages.
    Badges are red circles on the top right of a label: open tasks on Tasks, returned requests on Requests.
    Logs, Workflows and Team sit in one "Manage" drop-down, shown when the user may open at least one of them.
--}}
<nav id="site-nav" class="site-nav" data-show="in" aria-label="Main">
    <div class="site-nav-inner">
        <div class="container">
            <ul>
                <li><a href="{{ $alcea['links']['dashboard'] }}" data-nav="dashboard" class="{{ $page === 'dashboard' ? 'active' : '' }}" @if ($page === 'dashboard') aria-current="page" @endif>Dashboard</a></li>
                <li><a href="{{ $alcea['links']['tasks'] }}" data-nav="tasks" class="{{ $page === 'tasks' ? 'active' : '' }}" @if ($page === 'tasks') aria-current="page" @endif><span class="nav-label">Tasks<span class="nav-badge" data-badge="tasks" hidden></span></span></a></li>
                <li><a href="{{ $alcea['links']['inventory'] }}" data-nav="inventory item" class="{{ in_array($page, ['inventory', 'item']) ? 'active' : '' }}" @if ($page === 'inventory') aria-current="page" @endif>Inventory</a></li>
                <li><a href="{{ $alcea['links']['requests'] }}" data-nav="requests request" class="{{ in_array($page, ['requests', 'request']) ? 'active' : '' }}" @if ($page === 'requests') aria-current="page" @endif><span class="nav-label">Requests<span class="nav-badge" data-badge="returned" hidden></span></span></a></li>
                <li><a href="{{ $alcea['links']['assets'] }}" data-nav="assets asset" class="{{ in_array($page, ['assets', 'asset']) ? 'active' : '' }}" @if ($page === 'assets') aria-current="page" @endif>Assets</a></li>
                <li class="nav-dropdown" data-permission-any="logs.view workflow.manage roles.manage" hidden>
                    <button type="button" class="nav-drop-toggle {{ in_array($page, ['logs', 'workflows', 'access']) ? 'active' : '' }}" data-nav="logs workflows access" aria-expanded="false" aria-controls="manage-menu">
                        Manage
                        <svg class="nav-chevron" width="12" height="12" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M1.646 4.646a.5.5 0 0 1 .708 0L8 10.293l5.646-5.647a.5.5 0 0 1 .708.708l-6 6a.5.5 0 0 1-.708 0l-6-6a.5.5 0 0 1 0-.708"/></svg>
                    </button>
                    <div class="nav-drop-panel" id="manage-menu">
                        <ul>
                            <li data-permission="logs.view" hidden><a href="{{ $alcea['links']['logs'] }}" data-nav="logs" class="{{ $page === 'logs' ? 'active' : '' }}">Transaction log<small>Every change, who and when</small></a></li>
                            <li data-permission="workflow.manage" hidden><a href="{{ $alcea['links']['workflows'] }}" data-nav="workflows" class="{{ $page === 'workflows' ? 'active' : '' }}">Workflow setup<small>Steps, receivers, due days</small></a></li>
                            <li data-permission="roles.manage" hidden><a href="{{ $alcea['links']['access'] }}" data-nav="access" class="{{ $page === 'access' ? 'active' : '' }}">Team &amp; roles<small>Roles, reports to, deactivate</small></a></li>
                        </ul>
                    </div>
                </li>
            </ul>
        </div>
    </div>
</nav>
<div class="nav-progress" aria-hidden="true"></div>
