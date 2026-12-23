@extends('layouts.main')

@section('title', 'Dashboard')
@section('page', 'dashboard')
@section('requires_auth', '1')

@section('content')
<div class="container" id="dashboard">
    <div class="page-head d-flex flex-wrap justify-content-between align-items-end gap-3">
        <div>
            <h1>Welcome back, <span class="accent" data-user-name>{{ $alcea['demo'] ? '' : auth()->user()?->name }}</span></h1>
            <p>Here is what needs attention in the kitchen today.</p>
        </div>
        <button type="button" class="btn-alcea" data-add-item data-permission="stock.request" hidden>
            <svg width="16" height="16" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true"><path d="M8 2a.75.75 0 0 1 .75.75v4.5h4.5a.75.75 0 0 1 0 1.5h-4.5v4.5a.75.75 0 0 1-1.5 0v-4.5h-4.5a.75.75 0 0 1 0-1.5h4.5v-4.5A.75.75 0 0 1 8 2"/></svg>
            Add item
        </button>
    </div>

    {{-- Totals --}}
    <div class="row g-3">
        <div class="col-6 col-lg-3">
            <a class="soft-card stat-card" href="{{ $alcea['links']['inventory'] }}">
                <span class="stat-icon"><svg width="22" height="22" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true"><path d="M8.19.04a.5.5 0 0 0-.38 0L1.25 2.7.5 3v9.71l7.31 2.93a.5.5 0 0 0 .38 0L15.5 12.7V3zM8 1.04 13.83 3.4 8 5.73 2.17 3.4zM1.5 4.14l6 2.4v8.2l-6-2.4zm7 10.6v-8.2l6-2.4v8.2z"/></svg></span>
                <span><span class="stat-value d-block" id="stat-items">–</span><span class="stat-label">Items in stock</span></span>
            </a>
        </div>
        <div class="col-6 col-lg-3">
            <a class="soft-card stat-card" href="{{ $alcea['links']['inventory'] }}?stock=low">
                <span class="stat-icon danger"><svg width="22" height="22" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true"><path d="M8.982 1.566a1.13 1.13 0 0 0-1.96 0L.165 13.233c-.457.778.091 1.767.98 1.767h13.713c.889 0 1.438-.99.98-1.767zM8 5c.535 0 .954.462.9.995l-.35 3.507a.552.552 0 0 1-1.1 0L7.1 5.995A.905.905 0 0 1 8 5m.002 6a1 1 0 1 1 0 2 1 1 0 0 1 0-2"/></svg></span>
                <span><span class="stat-value d-block" id="stat-low">–</span><span class="stat-label">To reorder</span></span>
            </a>
        </div>
        <div class="col-6 col-lg-3">
            <a class="soft-card stat-card" href="{{ $alcea['links']['inventory'] }}?stock=expiring">
                <span class="stat-icon amber"><svg width="22" height="22" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true"><path d="M8 3.5a.5.5 0 0 0-1 0V9a.5.5 0 0 0 .252.434l3.5 2a.5.5 0 0 0 .496-.868L8 8.71z"/><path d="M8 16A8 8 0 1 0 8 0a8 8 0 0 0 0 16m7-8A7 7 0 1 1 1 8a7 7 0 0 1 14 0"/></svg></span>
                <span><span class="stat-value d-block" id="stat-expiring">–</span><span class="stat-label">Expiring in 7 days</span></span>
            </a>
        </div>
        <div class="col-6 col-lg-3">
            <div class="soft-card stat-card">
                <span class="stat-icon"><svg width="22" height="22" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M1 11.5a.5.5 0 0 0 .5.5h11.793l-3.147 3.146a.5.5 0 0 0 .708.708l4-4a.5.5 0 0 0 0-.708l-4-4a.5.5 0 0 0-.708.708L13.293 11H1.5a.5.5 0 0 0-.5.5m14-7a.5.5 0 0 1-.5.5H2.707l3.147 3.146a.5.5 0 1 1-.708.708l-4-4a.5.5 0 0 1 0-.708l4-4a.5.5 0 1 1 .708.708L2.707 4H14.5a.5.5 0 0 1 .5.5"/></svg></span>
                <span><span class="stat-value d-block" id="stat-movements">–</span><span class="stat-label">Movements this week</span></span>
            </div>
        </div>
    </div>

    {{-- Stock by category --}}
    <div class="soft-card mt-3">
        <div class="soft-card-body">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                <strong class="brand-font">Stock by category</strong>
                <div id="category-legend" class="small"></div>
            </div>
            <div class="split-bar" id="category-bar"></div>
        </div>
    </div>

    <div class="row g-3 mt-0">
        {{-- Requests waiting for me --}}
        <div class="col-lg-6">
            <section class="soft-card h-100">
                <div class="soft-card-header">
                    <h2>Waiting for you <span class="tag amber ms-1" id="tasks-count">–</span></h2>
                    <a class="small" href="{{ $alcea['links']['requests'] }}">All requests</a>
                </div>
                <div class="soft-card-body pt-1" id="tasks-list"><div class="skeleton" style="height:140px"></div></div>
            </section>
        </div>

        {{-- ARIMA forecast --}}
        <div class="col-lg-6">
            <section class="soft-card h-100">
                <div class="soft-card-header">
                    <h2>Forecast this month</h2>
                    <span class="item-sub small">ARIMA(1,1,1) on monthly usage</span>
                </div>
                <div class="soft-card-body pt-1" id="forecast-list"><div class="skeleton" style="height:140px"></div></div>
            </section>
        </div>
    </div>

    <div class="row g-3 mt-0">
        {{-- Reorder list --}}
        <div class="col-lg-6">
            <section class="soft-card h-100">
                <div class="soft-card-header">
                    <h2>To reorder <span class="tag danger ms-1" id="low-stock-count">–</span></h2>
                    <a class="small" href="{{ $alcea['links']['inventory'] }}?stock=low">See all</a>
                </div>
                <div class="soft-card-body pt-1" id="low-stock-list"><div class="skeleton" style="height:140px"></div></div>
            </section>
        </div>

        {{-- Expiring soon --}}
        <div class="col-lg-6">
            <section class="soft-card h-100">
                <div class="soft-card-header">
                    <h2>Expiring soon <span class="tag amber ms-1" id="expiring-count">–</span></h2>
                    <a class="small" href="{{ $alcea['links']['inventory'] }}?stock=expiring">See all</a>
                </div>
                <div class="soft-card-body pt-1" id="expiring-list"><div class="skeleton" style="height:140px"></div></div>
            </section>
        </div>
    </div>

    {{-- Activity --}}
    <section class="soft-card mt-3">
        <div class="soft-card-header">
            <h2>Recent activity</h2>
            <span class="item-sub small">Last 7 days</span>
        </div>
        <div class="soft-card-body pt-1">
            <div id="activity-list"><div class="skeleton" style="height:200px"></div></div>
            <div class="pager mt-2" id="activity-pager"></div>
        </div>
    </section>
</div>
@endsection

@section('scripts')
    <script src="/js/dashboard.js"></script>
@endsection
