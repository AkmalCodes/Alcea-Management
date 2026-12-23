@extends('layouts.main')

@section('title', 'Requests')
@section('page', 'requests')
@section('requires_auth', '1')

@section('content')
<div class="container" id="requests-page">
    <div class="page-head">
        <h1>Requests</h1>
        <p>Every stock change, item change and asset step goes through here: raised, verified, approved, then applied.</p>
    </div>

    <div class="toolbar d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div class="pill-tabs" role="tablist" aria-label="Which requests">
            <button type="button" role="tab" data-tab="tasks">Waiting for me <span class="nav-badge" data-count="tasks" hidden></span></button>
            <button type="button" role="tab" data-tab="mine">My requests <span class="nav-badge" data-count="returned" hidden></span></button>
            <button type="button" role="tab" data-tab="all" hidden>All</button>
        </div>
        <div>
            <label class="visually-hidden" for="request-status">Status</label>
            <select class="form-select form-select-sm" id="request-status">
                <option value="">Any status</option>
                <option value="pending">Pending</option>
                <option value="returned">Returned</option>
                <option value="approved">Approved</option>
                <option value="rejected">Rejected</option>
                <option value="cancelled">Cancelled</option>
            </select>
        </div>
    </div>

    <section class="soft-card">
        <div class="soft-card-body pt-1" id="request-list"><div class="skeleton" style="height:220px"></div></div>
    </section>
    <div class="pager mt-3" id="request-pager"></div>
</div>
@endsection

@section('scripts')
<script src="/js/requests.js"></script>
@endsection
