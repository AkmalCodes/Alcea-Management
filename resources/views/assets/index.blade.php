@extends('layouts.main')

@section('title', 'Assets')
@section('page', 'assets')
@section('requires_auth', '1')

@section('content')
<div class="container" id="assets-page">
    <div class="page-head d-flex flex-wrap justify-content-between align-items-end gap-3">
        <div>
            <h1>Assets</h1>
            <p>Equipment the café owns. Damage is assessed by the station manager; disposal is inspected, approved, then recorded with proof.</p>
        </div>
        <button type="button" class="btn-alcea" data-register-asset data-permission="asset.register" hidden>+ Register asset</button>
    </div>

    <div class="toolbar d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div class="pill-tabs" role="tablist" aria-label="Asset status">
            <button type="button" role="tab" data-status="">All</button>
            <button type="button" role="tab" data-status="active">Active</button>
            <button type="button" role="tab" data-status="damaged">Damaged <span class="nav-badge" data-asset-count="damaged" hidden></span></button>
            <button type="button" role="tab" data-status="disposal_pending">Disposal pending</button>
            <button type="button" role="tab" data-status="disposed">Disposed</button>
        </div>
        <div class="search-box">
            <svg width="16" height="16" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true"><path d="M11.742 10.344a6.5 6.5 0 1 0-1.397 1.398h-.001q.044.06.098.115l3.85 3.85a1 1 0 0 0 1.415-1.414l-3.85-3.85a1 1 0 0 0-.115-.1zM12 6.5a5.5 5.5 0 1 1-11 0 5.5 5.5 0 0 1 11 0"/></svg>
            <label class="visually-hidden" for="asset-search">Search assets</label>
            <input class="form-control" id="asset-search" type="search" placeholder="Search name or tag">
        </div>
    </div>

    <section class="soft-card">
        <div class="soft-card-body pt-1" id="asset-list"><div class="skeleton" style="height:220px"></div></div>
    </section>
    <div class="pager mt-3" id="asset-pager"></div>
</div>
@endsection

@section('sheets')
    @include('assets.sheets')
@endsection

@section('scripts')
<script src="/js/assets.js"></script>
@endsection
