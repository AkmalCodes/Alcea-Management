@extends('layouts.main')

@section('title', 'Kitchen inventory')
@section('page', 'home')

@section('content')
<section class="hero">
    <div class="container">
        <div class="row align-items-center g-4">
            <div class="col-lg-6">
                <span class="tag mb-3">Alcea Management · for café owners, managers and staff</span>
                <h1>Every change approved, <span class="accent">every step on record.</span></h1>
                <p class="lead mt-3">Requests go to the right people automatically with due dates, every action lands in
                    a transaction log, and each role gets its own dashboard. Stock, assets and demand forecasts included.</p>
                <div class="d-flex flex-wrap gap-2 mt-4" data-show="in">
                    <a class="btn-alcea" href="{{ $alcea['links']['dashboard'] }}">Open dashboard</a>
                    <a class="btn-alcea-outline" href="{{ $alcea['links']['inventory'] }}">Go to inventory</a>
                </div>
                {{-- One-click sample logins, one per role, so every step of every process can be tried. --}}
                <div class="mt-4" data-show="out">
                    <p class="small mb-2"><strong>Try it as any role.</strong> Raise a request as the barista, verify it as the bar Manager, approve it as the owner.</p>
                    <div class="role-cards">
                        @foreach ($sampleTeam as $member)
                            <button type="button" class="role-card" data-login-as="{{ $member['email'] }}">
                                <strong>{{ $member['label'] }}</strong>
                                <span>{{ $member['name'] }}{{ $member['station'] ? ' · '.$member['station'] : '' }}</span>
                            </button>
                        @endforeach
                    </div>
                    <p class="form-hint mt-2 mb-0">Sample logins use the password <code>password</code>.
                        Or <button type="button" class="btn btn-link p-0 align-baseline form-hint" data-open="register-sheet">create your own account</button> (you start as an Employee).</p>
                </div>
            </div>

            <div class="col-lg-6">
                {{-- A static preview of the inventory list, so the page shows what the app does. --}}
                <div class="soft-card hero-art" aria-hidden="true">
                    <div class="d-flex justify-content-between align-items-center px-1 pb-2">
                        <strong class="brand-font">Today's stock</strong>
                        <span class="tag danger">3 to reorder</span>
                    </div>
                    <div class="mini-row">
                        <img class="item-thumb" src="/img/items/dry.svg" alt="">
                        <div class="flex-grow-1"><div class="item-name">Arabica Beans</div><div class="item-sub">Dry store, shelf A</div></div>
                        <span class="qty">12 <small>kg</small></span>
                    </div>
                    <div class="mini-row">
                        <img class="item-thumb" src="/img/items/wet.svg" alt="">
                        <div class="flex-grow-1"><div class="item-name">Oat Milk</div><div class="item-sub">Bar chiller · <span class="tag danger">Low stock</span></div></div>
                        <span class="qty">4 <small>liters</small></span>
                    </div>
                    <div class="mini-row">
                        <img class="item-thumb" src="/img/items/wet.svg" alt="">
                        <div class="flex-grow-1"><div class="item-name">Fresh Milk</div><div class="item-sub">Bar chiller · <span class="tag amber">Expiring</span></div></div>
                        <span class="qty">18 <small>liters</small></span>
                    </div>
                    <div class="mini-row">
                        <img class="item-thumb" src="/img/items/frozen.svg" alt="">
                        <div class="flex-grow-1"><div class="item-name">Croissant Dough</div><div class="item-sub">Freezer 1</div></div>
                        <span class="qty">40 <small>pcs</small></span>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<section class="pb-4">
    <div class="container">
        <div class="row g-3">
            <div class="col-md-6 col-lg-3">
                <div class="soft-card feature">
                    <span class="stat-icon"><svg width="22" height="22" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true"><path d="M0 1.5A.5.5 0 0 1 .5 1H2a.5.5 0 0 1 .485.379L2.89 3H14.5a.5.5 0 0 1 .491.592l-1.5 8A.5.5 0 0 1 13 12H4a.5.5 0 0 1-.491-.408L2.01 3.607 1.61 2H.5a.5.5 0 0 1-.5-.5M5 12a2 2 0 1 0 0 4 2 2 0 0 0 0-4m7 0a2 2 0 1 0 0 4 2 2 0 0 0 0-4"/></svg></span>
                    <h3>Stock at a glance</h3>
                    <p>Search, filter by dry, wet or frozen, and see every item's level on one screen.</p>
                </div>
            </div>
            <div class="col-md-6 col-lg-3">
                <div class="soft-card feature">
                    <span class="stat-icon danger"><svg width="22" height="22" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true"><path d="M8.982 1.566a1.13 1.13 0 0 0-1.96 0L.165 13.233c-.457.778.091 1.767.98 1.767h13.713c.889 0 1.438-.99.98-1.767zM8 5c.535 0 .954.462.9.995l-.35 3.507a.552.552 0 0 1-1.1 0L7.1 5.995A.905.905 0 0 1 8 5m.002 6a1 1 0 1 1 0 2 1 1 0 0 1 0-2"/></svg></span>
                    <h3>Reorder alerts</h3>
                    <p>Set a reorder level per item. Anything at or below it lands on the reorder list.</p>
                </div>
            </div>
            <div class="col-md-6 col-lg-3">
                <div class="soft-card feature">
                    <span class="stat-icon amber"><svg width="22" height="22" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true"><path d="M8 3.5a.5.5 0 0 0-1 0V9a.5.5 0 0 0 .252.434l3.5 2a.5.5 0 0 0 .496-.868L8 8.71z"/><path d="M8 16A8 8 0 1 0 8 0a8 8 0 0 0 0 16m7-8A7 7 0 1 1 1 8a7 7 0 0 1 14 0"/></svg></span>
                    <h3>Expiry tracking</h3>
                    <p>Items expiring within 7 days are flagged, so milk and cream get used first.</p>
                </div>
            </div>
            <div class="col-md-6 col-lg-3">
                <div class="soft-card feature">
                    <span class="stat-icon"><svg width="22" height="22" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true"><path d="M8.515 1.019A7 7 0 0 0 8 1V0a8 8 0 0 1 .589.022zm2.004.45a7 7 0 0 0-.985-.299l.219-.976q.576.129 1.126.342zm1.37.71a7 7 0 0 0-.439-.27l.493-.87a8 8 0 0 1 .979.654l-.615.789a7 7 0 0 0-.418-.302zM8 1a7 7 0 1 0 4.95 11.95l.707.707A8.001 8.001 0 1 1 8 0z"/><path d="M7.5 3a.5.5 0 0 1 .5.5v5.21l3.248 1.856a.5.5 0 0 1-.496.868l-3.5-2A.5.5 0 0 1 7 9V3.5a.5.5 0 0 1 .5-.5"/></svg></span>
                    <h3>Full stock history</h3>
                    <p>Every delivery, use and wastage is logged with who did it and why.</p>
                </div>
            </div>
        </div>
    </div>
</section>
@endsection
