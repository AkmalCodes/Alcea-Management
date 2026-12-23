@extends('layouts.main')

@section('title', 'Team & roles')
@section('page', 'access')
@section('requires_auth', '1')

@section('content')
<div class="container" id="access" data-needs-permission="roles.manage">
    <div class="page-head d-flex flex-wrap justify-content-between align-items-end gap-3">
        <div>
            <h1>Team &amp; roles</h1>
            <p>Who does what. Approval steps follow permissions, so a new role works in every process straight away.</p>
        </div>
        <button type="button" class="btn-alcea" data-new-role>
            <svg width="16" height="16" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true"><path d="M8 2a.75.75 0 0 1 .75.75v4.5h4.5a.75.75 0 0 1 0 1.5h-4.5v4.5a.75.75 0 0 1-1.5 0v-4.5h-4.5a.75.75 0 0 1 0-1.5h4.5v-4.5A.75.75 0 0 1 8 2"/></svg>
            New role
        </button>
    </div>

    <div class="row g-3">
        <div class="col-lg-7">
            <section class="soft-card h-100" aria-labelledby="team-title">
                <div class="soft-card-header"><h2 id="team-title">Team</h2><span class="small text-muted" id="team-count"></span></div>
                <div class="soft-card-body pt-1" id="team-list"><div class="skeleton" style="height:180px"></div></div>
            </section>
        </div>
        <div class="col-lg-5">
            <section class="soft-card" aria-labelledby="roles-title">
                <div class="soft-card-header"><h2 id="roles-title">Roles</h2></div>
                <div class="soft-card-body pt-1" id="role-list"><div class="skeleton" style="height:180px"></div></div>
            </section>
            <section class="soft-card mt-3" aria-labelledby="limit-title">
                <div class="soft-card-header"><h2 id="limit-title">Approval limit</h2></div>
                <form class="soft-card-body" id="limit-form" novalidate>
                    <p class="small text-muted mb-2">Stock requests worth more than this need the Employer's approval.
                        Smaller ones end at the station Manager. New items and deletions always need the Employer.</p>
                    <div class="d-flex gap-2 align-items-start">
                        <div class="field-group flex-grow-1 mb-0">
                            <label class="visually-hidden" for="approval-limit">Approval limit (RM)</label>
                            <div class="input-group">
                                <span class="input-group-text">RM</span>
                                <input class="form-control" id="approval-limit" name="approval_limit" type="number" min="0" step="0.01" inputmode="decimal">
                            </div>
                        </div>
                        <button type="submit" class="btn-alcea">Save</button>
                    </div>
                </form>
            </section>
        </div>
    </div>
</div>

{{-- Role editor --}}
<div class="sheet-backdrop" id="role-sheet" role="dialog" aria-modal="true" aria-labelledby="role-sheet-title" aria-hidden="true">
    <form class="sheet" id="role-form" novalidate>
        <div class="sheet-head">
            <h2 id="role-sheet-title">New role</h2>
            <button type="button" class="icon-btn" data-close aria-label="Close">
                <svg width="18" height="18" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true"><path d="M4.646 4.646a.5.5 0 0 1 .708 0L8 7.293l2.646-2.647a.5.5 0 0 1 .708.708L8.707 8l2.647 2.646a.5.5 0 0 1-.708.708L8 8.707l-2.646 2.647a.5.5 0 0 1-.708-.708L7.293 8 4.646 5.354a.5.5 0 0 1 0-.708"/></svg>
            </button>
        </div>
        <div class="sheet-body">
            <div class="field-group">
                <label for="role-name">Name</label>
                <input class="form-control" id="role-name" name="name" maxlength="50" required autofocus>
            </div>
            <div class="field-group">
                <label for="role-description">What this role does <span class="form-hint">(optional)</span></label>
                <input class="form-control" id="role-description" name="description" maxlength="255">
            </div>
            <fieldset class="field-group mb-0">
                <legend class="h6 mb-1" style="font-size:.9rem">Permissions</legend>
                <p class="form-hint mb-2" data-employer-note hidden>The Employer always has every permission.</p>
                <div id="role-permissions" class="permission-list"></div>
            </fieldset>
            <div class="alert alert-danger py-2 small d-none mt-3 mb-0" data-form-error role="alert"></div>
        </div>
        <div class="sheet-foot">
            <button type="button" class="btn-danger-soft me-auto" data-delete-role hidden>Delete role</button>
            <button type="button" class="btn-alcea-outline" data-close>Cancel</button>
            <button type="submit" class="btn-alcea">Save role</button>
        </div>
    </form>
</div>
@endsection

@section('scripts')
<script src="/js/admin.js"></script>
@endsection
