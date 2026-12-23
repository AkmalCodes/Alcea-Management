@extends('layouts.main')

@section('title', 'My tasks')
@section('page', 'tasks')
@section('requires_auth', '1')

@section('content')
<div class="container" id="tasks-page">
    <div class="page-head">
        <h1>My tasks</h1>
        <p>Every step given to you. Open one to act on it; when someone else acts first, your task closes on its own.</p>
    </div>

    <div class="toolbar d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div class="pill-tabs" role="tablist" aria-label="Which tasks">
            <button type="button" role="tab" data-tab="open">Open <span class="nav-badge" data-count="open" hidden></span></button>
            <button type="button" role="tab" data-tab="overdue">Overdue <span class="nav-badge" data-count="overdue" hidden></span></button>
            <button type="button" role="tab" data-tab="done">Done or closed</button>
        </div>
    </div>

    <section class="soft-card">
        <div class="soft-card-body pt-1" id="task-list"><div class="skeleton" style="height:220px"></div></div>
    </section>
    <div class="pager mt-3" id="task-pager"></div>
</div>
@endsection

@section('scripts')
<script src="/js/tasks.js"></script>
@endsection
