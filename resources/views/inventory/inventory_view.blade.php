@extends('layouts.main')

@section('title', 'Inventory')
@section('page', 'inventory')
@section('requires_auth', '1')

@section('content')
<div class="container" id="inventory-top">
    <div class="page-head d-flex flex-wrap justify-content-between align-items-end gap-3">
        <div>
            <h1>Inventory</h1>
            <p id="inventory-summary">Loading…</p>
        </div>
        <button type="button" class="btn-alcea" data-add-item data-permission="stock.request" hidden>
            <svg width="16" height="16" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true"><path d="M8 2a.75.75 0 0 1 .75.75v4.5h4.5a.75.75 0 0 1 0 1.5h-4.5v4.5a.75.75 0 0 1-1.5 0v-4.5h-4.5a.75.75 0 0 1 0-1.5h4.5v-4.5A.75.75 0 0 1 8 2"/></svg>
            Add item
        </button>
    </div>

    {{-- Search + filters --}}
    <div class="toolbar mb-3">
        <form class="search-box" id="inventory-search-form" role="search">
            <svg width="16" height="16" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true"><path d="M11.742 10.344a6.5 6.5 0 1 0-1.397 1.398h-.001q.044.06.098.115l3.85 3.85a1 1 0 0 0 1.415-1.414l-3.85-3.85a1 1 0 0 0-.115-.1zM12 6.5a5.5 5.5 0 1 1-11 0 5.5 5.5 0 0 1 11 0"/></svg>
            <label class="visually-hidden" for="inventory-search">Search items</label>
            <input class="form-control" id="inventory-search" type="search" placeholder="Search by item, supplier or location" autocomplete="off">
        </form>

        <div class="pill-tabs" role="group" aria-label="Category">
            <button type="button" data-category="all">All</button>
            <button type="button" data-category="dry">Dry</button>
            <button type="button" data-category="wet">Wet</button>
            <button type="button" data-category="frozen">Frozen</button>
        </div>

        <div class="pill-tabs" role="group" aria-label="Stock status">
            <button type="button" data-stock="low" title="Items at or below their reorder level">Reorder list</button>
            <button type="button" data-stock="expiring">Expiring</button>
        </div>
    </div>

    <div id="inventory-list">
        {{-- Desktop: table --}}
        <div class="soft-card d-none d-md-block">
            <div class="table-responsive">
                <table class="inv-table">
                    <thead>
                        <tr>
                            <th scope="col">Product</th>
                            <th scope="col">Category</th>
                            <th scope="col">Quantity</th>
                            <th scope="col">Supplier</th>
                            <th scope="col">Expiry</th>
                            <th scope="col" class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody id="inventory-rows"></tbody>
                </table>
            </div>
        </div>

        {{-- Phone: cards --}}
        <div class="inv-cards d-md-none" id="inventory-cards"></div>
    </div>

    <div class="pager mt-3" id="inventory-pager"></div>
</div>
@endsection

@section('scripts')
    <script src="/js/inventory.js"></script>
@endsection
