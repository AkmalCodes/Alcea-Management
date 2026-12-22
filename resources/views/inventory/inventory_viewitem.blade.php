@extends('layouts.main')

@section('title', 'Item')
@section('page', 'item')
@section('requires_auth', '1')

@section('content')
{{-- $itemId is set by Laravel (/inventory/5); the static demo reads ?id= instead. --}}
<div class="container" id="item-page" data-item-id="{{ $itemId ?? '' }}">
    <div class="page-head">
        <a class="small text-decoration-none" href="{{ $alcea['links']['inventory'] }}">‹ Back to inventory</a>
        <div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mt-2">
            <div>
                <h1 id="item-title">Loading…</h1>
                <div class="mt-1" id="item-subtitle"></div>
            </div>
            <div class="d-flex flex-wrap gap-2" id="item-actions">
                <button type="button" class="btn-alcea" data-act="in">+ Stock in</button>
                <button type="button" class="btn-alcea-outline" data-act="out">− Stock out</button>
                <button type="button" class="btn-alcea-outline" data-act="edit">Edit</button>
                <button type="button" class="btn-alcea-outline text-danger" data-act="delete">Delete</button>
            </div>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-lg-5">
            <section class="soft-card">
                <div class="soft-card-header"><h2>Details</h2></div>
                <div class="soft-card-body" id="item-detail"><div class="skeleton" style="height:220px"></div></div>
            </section>
        </div>
        <div class="col-lg-7">
            <section class="soft-card">
                <div class="soft-card-header"><h2>Stock history</h2><span class="item-sub small">Newest first</span></div>
                <div class="soft-card-body pt-1" id="item-history"><div class="skeleton" style="height:220px"></div></div>
            </section>
        </div>
    </div>
</div>
@endsection

@section('scripts')
    <script src="/js/item.js"></script>
@endsection
