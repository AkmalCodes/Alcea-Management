@extends('layouts.main')

@section('title', 'Transaction log')
@section('page', 'logs')
@section('requires_auth', '1')

@section('content')
<div class="container" id="logs-page" data-needs-permission="logs.view">
    <div class="page-head d-flex flex-wrap justify-content-between align-items-end gap-3">
        <div>
            <h1>Transaction log</h1>
            <p id="log-scope">Every change in the app: requests, tasks, stock, items, assets, setup and sign-ins. Lines are never edited or deleted.</p>
        </div>
        <a class="btn-alcea-outline" id="log-export" href="#" download>Download CSV</a>
    </div>

    <form class="log-filters soft-card mb-3" id="log-filters" novalidate>
        <div class="soft-card-body">
            <div class="field-group"><label for="log-from">From</label><input class="form-control" type="date" id="log-from" name="from"></div>
            <div class="field-group"><label for="log-to">To</label><input class="form-control" type="date" id="log-to" name="to"></div>
            <div class="field-group"><label for="log-user">Person</label><select class="form-select" id="log-user" name="user_id"><option value="">Anyone</option></select></div>
            <div class="field-group"><label for="log-group">Kind</label><select class="form-select" id="log-group" name="group"><option value="">Everything</option></select></div>
            <div class="field-group"><label for="log-station">Station</label><select class="form-select" id="log-station" name="station"><option value="">Any station</option></select></div>
            <div class="field-group"><label for="log-search">Search</label><input class="form-control" type="search" id="log-search" name="search" maxlength="100" placeholder="Reference or words"></div>
        </div>
    </form>

    <section class="soft-card">
        <div class="soft-card-body pt-1" id="log-list"><div class="skeleton" style="height:260px"></div></div>
    </section>
    <div class="pager mt-3" id="log-pager"></div>
</div>
@endsection

@section('scripts')
<script src="/js/logs.js"></script>
@endsection
