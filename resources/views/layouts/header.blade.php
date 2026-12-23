{{-- Brand row + menu row, as in the original design. data-show="in|out" hides parts by login state. --}}
<div class="site-top">
    <div class="container d-flex align-items-center justify-content-between gap-2">
        <a class="brand" href="{{ $alcea['links']['home'] }}">
            <img src="/img/logo.svg" alt="">
            <span>alcea coffee <span aria-hidden="true">&copy;</span></span>
        </a>

        <div class="d-flex align-items-center gap-1">
            <span class="top-user d-none d-sm-inline me-1" data-show="in">Hi, <strong data-user-name>{{ $user?->name }}</strong> <span class="role-badge" data-user-role>{{ $user?->role?->role_name }}</span></span>

            <button type="button" class="top-link" data-show="out" data-open="login-sheet">
                <span>Login</span>
                <svg width="16" height="16" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M6 3.5a.5.5 0 0 1 .5-.5h8a.5.5 0 0 1 .5.5v9a.5.5 0 0 1-.5.5h-8a.5.5 0 0 1-.5-.5v-2a.5.5 0 0 0-1 0v2A1.5 1.5 0 0 0 6.5 14h8a1.5 1.5 0 0 0 1.5-1.5v-9A1.5 1.5 0 0 0 14.5 2h-8A1.5 1.5 0 0 0 5 3.5v2a.5.5 0 0 0 1 0z"/><path fill-rule="evenodd" d="M11.854 8.354a.5.5 0 0 0 0-.708l-3-3a.5.5 0 1 0-.708.708L10.293 7.5H1.5a.5.5 0 0 0 0 1h8.793l-2.147 2.146a.5.5 0 0 0 .708.708z"/></svg>
            </button>
            <button type="button" class="top-link" data-show="out" data-open="register-sheet">
                <span>Register</span>
            </button>

            <button type="button" class="top-link" data-show="in" data-action="logout">
                <span>Logout</span>
                <svg width="16" height="16" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M10 12.5a.5.5 0 0 1-.5.5h-8a.5.5 0 0 1-.5-.5v-9a.5.5 0 0 1 .5-.5h8a.5.5 0 0 1 .5.5v2a.5.5 0 0 0 1 0v-2A1.5 1.5 0 0 0 9.5 2h-8A1.5 1.5 0 0 0 0 3.5v9A1.5 1.5 0 0 0 1.5 14h8a1.5 1.5 0 0 0 1.5-1.5v-2a.5.5 0 0 0-1 0z"/><path fill-rule="evenodd" d="M15.854 8.354a.5.5 0 0 0 0-.708l-3-3a.5.5 0 0 0-.708.708L14.293 7.5H5.5a.5.5 0 0 0 0 1h8.793l-2.147 2.146a.5.5 0 0 0 .708.708z"/></svg>
            </button>

            <button type="button" class="nav-toggle d-md-none" data-show="in" aria-controls="site-nav" aria-expanded="false" aria-label="Menu">
                <svg width="20" height="20" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M2.5 12a.5.5 0 0 1 .5-.5h10a.5.5 0 0 1 0 1H3a.5.5 0 0 1-.5-.5m0-4a.5.5 0 0 1 .5-.5h10a.5.5 0 0 1 0 1H3a.5.5 0 0 1-.5-.5m0-4a.5.5 0 0 1 .5-.5h10a.5.5 0 0 1 0 1H3a.5.5 0 0 1-.5-.5"/></svg>
            </button>
        </div>
    </div>
</div>

<nav id="site-nav" class="site-nav" data-show="in" aria-label="Main">
    <div class="container">
        <ul>
            <li><a href="{{ $alcea['links']['dashboard'] }}" class="{{ $page === 'dashboard' ? 'active' : '' }}" @if ($page === 'dashboard') aria-current="page" @endif>Dashboard</a></li>
            <li><a href="{{ $alcea['links']['tasks'] }}" class="{{ $page === 'tasks' ? 'active' : '' }}" @if ($page === 'tasks') aria-current="page" @endif>Tasks<span class="nav-badge" data-badge="tasks" hidden></span></a></li>
            <li><a href="{{ $alcea['links']['inventory'] }}" class="{{ in_array($page, ['inventory', 'item']) ? 'active' : '' }}" @if ($page === 'inventory') aria-current="page" @endif>Inventory</a></li>
            <li><a href="{{ $alcea['links']['inventory'] }}?stock=low">Reorder list</a></li>
            <li><a href="{{ $alcea['links']['requests'] }}" class="{{ $page === 'requests' ? 'active' : '' }}" @if ($page === 'requests') aria-current="page" @endif>Requests<span class="nav-badge" data-badge="returned" hidden></span></a></li>
            <li><a href="{{ $alcea['links']['assets'] }}" class="{{ $page === 'assets' ? 'active' : '' }}" @if ($page === 'assets') aria-current="page" @endif>Assets</a></li>
            <li data-permission="logs.view" hidden><a href="{{ $alcea['links']['logs'] }}" class="{{ $page === 'logs' ? 'active' : '' }}" @if ($page === 'logs') aria-current="page" @endif>Logs</a></li>
            <li data-permission="workflow.manage" hidden><a href="{{ $alcea['links']['workflows'] }}" class="{{ $page === 'workflows' ? 'active' : '' }}" @if ($page === 'workflows') aria-current="page" @endif>Workflows</a></li>
            <li data-permission="roles.manage" hidden><a href="{{ $alcea['links']['access'] }}" class="{{ $page === 'access' ? 'active' : '' }}" @if ($page === 'access') aria-current="page" @endif>Team</a></li>
        </ul>
    </div>
</nav>
