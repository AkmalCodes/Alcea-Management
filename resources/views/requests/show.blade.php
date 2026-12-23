@extends('layouts.main')

@section('title', 'Request')
@section('page', 'requests')
@section('requires_auth', '1')

@section('content')
{{-- $requestId is set by Laravel (/requests/5); the static demo reads ?id= instead. --}}
<div class="container" id="request-page" data-request-id="{{ $requestId ?? '' }}">
    <div class="print-only mb-3">
        <strong class="brand-font fs-4">alcea coffee</strong>
        <div id="print-title">Request form</div>
    </div>
    <div class="page-head no-print">
        <a class="small text-decoration-none" href="{{ $alcea['links']['requests'] }}">‹ Back to requests</a>
    </div>
    <div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-3">
        <div>
            <h1 class="mb-1" id="request-title">Loading…</h1>
            <div id="request-subtitle"></div>
        </div>
        <button type="button" class="btn-alcea-outline no-print" data-print>Print / save as PDF</button>
    </div>

    <section class="soft-card mb-3">
        <div class="soft-card-header"><h2>Route</h2><span class="item-sub small" id="request-route-note"></span></div>
        <div class="soft-card-body"><ol class="route" id="request-route"></ol></div>
    </section>

    {{-- One task per receiver per step: who was given it, due time, and how it ended. --}}
    <section class="soft-card mb-3 no-print">
        <div class="soft-card-header"><h2>Tasks</h2><span class="d-flex gap-1" id="request-tasks-note"></span></div>
        <div class="soft-card-body" id="request-tasks"><div class="skeleton" style="height:60px"></div></div>
    </section>

    <div class="row g-3">
        <div class="col-lg-6">
            <section class="soft-card mb-3">
                <div class="soft-card-header"><h2>Details</h2></div>
                <div class="soft-card-body" id="request-detail"><div class="skeleton" style="height:160px"></div></div>
            </section>
            <section class="soft-card no-print" id="request-panel" hidden>
                <div class="soft-card-header"><h2 id="request-panel-title">Your decision</h2></div>
                <div class="soft-card-body" id="request-panel-body"></div>
            </section>
        </div>
        <div class="col-lg-6">
            <section class="soft-card">
                <div class="soft-card-header"><h2>History</h2></div>
                <div class="soft-card-body" id="request-history"><div class="skeleton" style="height:160px"></div></div>
            </section>
        </div>
    </div>

    <div class="signatures" id="request-signatures"></div>
</div>
@endsection

@section('scripts')
<script src="/js/requests.js"></script>
@endsection
