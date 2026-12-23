@extends('layouts.main')

@section('title', 'Workflows')
@section('page', 'workflows')
@section('requires_auth', '1')

@section('content')
<div class="container" id="workflows" data-needs-permission="workflow.manage">
    <div class="page-head">
        <h1>Workflows</h1>
        <p>The steps every request goes through, who receives each step and how long they have.
            Changes are made as a draft and go live when published; requests already on their way keep their version.</p>
    </div>

    <div class="row g-3">
        <div class="col-lg-4">
            <section class="soft-card" aria-labelledby="process-title">
                <div class="soft-card-header"><h2 id="process-title">Processes</h2></div>
                <div class="soft-card-body pt-1" id="process-list"><div class="skeleton" style="height:240px"></div></div>
            </section>
            <section class="soft-card mt-3" aria-labelledby="limit-title">
                <div class="soft-card-header"><h2 id="limit-title">Approval limit</h2></div>
                <form class="soft-card-body" id="limit-form" novalidate>
                    <p class="small text-muted mb-2">Steps set to "Only over the approval limit" apply when a request is worth more than this.</p>
                    <div class="d-flex gap-2 align-items-start">
                        <div class="field-group flex-grow-1 mb-0">
                            <label class="visually-hidden" for="approval-limit">Approval limit (RM)</label>
                            <div class="input-group">
                                <span class="input-group-text">RM</span>
                                <input class="form-control" id="approval-limit" name="approval_limit" type="number" min="0" step="0.01" inputmode="decimal">
                            </div>
                        </div>
                        <button type="submit" class="btn-alcea">Save</button>
                    </div>
                </form>
            </section>
        </div>

        <div class="col-lg-8">
            <section class="soft-card" aria-labelledby="editor-title">
                <div class="soft-card-header flex-wrap gap-2">
                    <h2 id="editor-title">Pick a process</h2>
                    <span class="d-flex gap-1" id="editor-tags"></span>
                </div>
                <div class="soft-card-body">
                    <p class="route-line" id="route-preview" aria-live="polite"></p>
                    <div id="setup-messages" aria-live="polite"></div>
                    <div id="step-list"><p class="item-sub mb-0">Choose a process on the left to see its steps.</p></div>
                    <div class="workflow-actions no-print" id="editor-actions" hidden>
                        <button type="button" class="btn-alcea-outline" data-add-step>Add step</button>
                        <div class="field-group mb-0 flex-grow-1">
                            <label class="visually-hidden" for="version-note">What changed (note)</label>
                            <input class="form-control" id="version-note" maxlength="255" placeholder="What changed (shown in the version list)">
                        </div>
                        <button type="button" class="btn-danger-soft" data-discard>Discard draft</button>
                        <button type="button" class="btn-alcea-outline" data-save>Save draft</button>
                        <button type="button" class="btn-alcea" data-publish>Publish</button>
                    </div>
                    <div class="no-print" id="start-draft" hidden>
                        <button type="button" class="btn-alcea" data-start-draft>Edit steps (start a draft)</button>
                    </div>
                </div>
            </section>

            <section class="soft-card mt-3" aria-labelledby="versions-title">
                <div class="soft-card-header"><h2 id="versions-title">Versions</h2></div>
                <div class="soft-card-body pt-1" id="version-list"><p class="item-sub mb-0">No process chosen.</p></div>
            </section>
        </div>
    </div>
</div>
@endsection

@section('scripts')
<script src="/js/workflows.js"></script>
@endsection
