@extends('layouts.main')

@section('title', 'Asset')
@section('page', 'assets')
@section('requires_auth', '1')

@section('content')
{{-- $assetId is set by Laravel (/assets/5); the static demo reads ?id= instead. --}}
<div class="container" id="asset-page" data-asset-id="{{ $assetId ?? '' }}">
    <div class="page-head">
        <a class="small text-decoration-none" href="{{ $alcea['links']['assets'] }}">‹ Back to assets</a>
        <div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mt-2">
            <div>
                <h1 id="asset-title">Loading…</h1>
                <div class="mt-1" id="asset-subtitle"></div>
            </div>
            <div class="d-flex flex-wrap gap-2" id="asset-actions"></div>
        </div>
    </div>
    <div class="row g-3">
        <div class="col-lg-5">
            <section class="soft-card">
                <div class="soft-card-header"><h2>Details</h2></div>
                <div class="soft-card-body" id="asset-detail"><div class="skeleton" style="height:200px"></div></div>
            </section>
        </div>
        <div class="col-lg-7">
            <section class="soft-card">
                <div class="soft-card-header"><h2>Requests</h2><span class="item-sub small">Newest first</span></div>
                <div class="soft-card-body pt-1" id="asset-requests"><div class="skeleton" style="height:200px"></div></div>
            </section>
        </div>
    </div>
</div>
@endsection

@section('sheets')
    @include('assets.sheets')
@endsection

@section('scripts')
<script src="/js/assets.js"></script>
@endsection
