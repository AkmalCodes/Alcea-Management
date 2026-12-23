{{--
    Pop-up forms shared by every page. They open over the blurred page (body.is-blurred)
    and close with the X, Escape, or a click outside. Logic lives in public/js/app.js.
--}}

{{-- ================= Login ================= --}}
<div class="sheet-backdrop" id="login-sheet" role="dialog" aria-modal="true" aria-labelledby="login-title" aria-hidden="true">
    <div class="sheet">
        <div class="sheet-head">
            <h2 id="login-title">Login</h2>
            <button type="button" class="btn-close" data-close aria-label="Close"></button>
        </div>
        <form id="login-form" class="sheet-body" novalidate>
            <div class="alert alert-danger py-2 small d-none" data-form-error></div>
            <div class="mb-3">
                <label class="form-label small" for="login-email">Email</label>
                <input class="form-control" type="email" id="login-email" name="email" autocomplete="username" required>
            </div>
            <div class="mb-3">
                <label class="form-label small" for="login-password">Password</label>
                <input class="form-control" type="password" id="login-password" name="password" autocomplete="current-password" required>
            </div>
            <div class="d-flex justify-content-between align-items-center mb-3">
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" id="login-remember" name="remember">
                    <label class="form-check-label small" for="login-remember">Remember me</label>
                </div>
                <button type="button" class="btn btn-link btn-sm p-0" data-open="register-sheet">Create an account</button>
            </div>
            <button type="submit" class="btn-alcea w-100">Login</button>
            <div class="demo-login mt-3">
                Just looking? Sample logins (password <code>password</code>):
                <code>owner@alcea.test</code>, <code>manager@alcea.test</code>, <code>barista@alcea.test</code>
                <button type="button" class="btn btn-link btn-sm p-0 ms-1 align-baseline" data-login-as="owner@alcea.test">Sign in as the owner</button>
            </div>
        </form>
    </div>
</div>

{{-- ================= Register ================= --}}
<div class="sheet-backdrop" id="register-sheet" role="dialog" aria-modal="true" aria-labelledby="register-title" aria-hidden="true">
    <div class="sheet">
        <div class="sheet-head">
            <h2 id="register-title">Create an account</h2>
            <button type="button" class="btn-close" data-close aria-label="Close"></button>
        </div>
        <form id="register-form" class="sheet-body" novalidate>
            <div class="alert alert-danger py-2 small d-none" data-form-error></div>
            <div class="mb-3">
                <label class="form-label small" for="register-name">Name</label>
                <input class="form-control" type="text" id="register-name" name="name" autocomplete="name" required>
            </div>
            <div class="mb-3">
                <label class="form-label small" for="register-email">Email</label>
                <input class="form-control" type="email" id="register-email" name="email" autocomplete="email" required>
            </div>
            <div class="mb-3">
                <label class="form-label small" for="register-password">Password</label>
                <input class="form-control" type="password" id="register-password" name="password" autocomplete="new-password" minlength="8" required>
                <div class="form-hint mt-1">At least 8 characters.</div>
            </div>
            <div class="mb-3">
                <label class="form-label small" for="register-password-confirm">Confirm password</label>
                <input class="form-control" type="password" id="register-password-confirm" name="password_confirmation" autocomplete="new-password" required>
            </div>
            <button type="submit" class="btn-alcea w-100">Register</button>
            @if ($alcea['demo'])
                <p class="form-hint mt-2 mb-0">Demo: the account is stored in this browser only.</p>
            @endif
        </form>
    </div>
</div>

{{-- ================= Add / edit item ================= --}}
<div class="sheet-backdrop" id="item-sheet" role="dialog" aria-modal="true" aria-labelledby="item-sheet-title" aria-hidden="true">
    <div class="sheet wide">
        <div class="sheet-head">
            <h2 id="item-sheet-title">Add inventory item</h2>
            <button type="button" class="btn-close" data-close aria-label="Close"></button>
        </div>
        <form id="item-form" class="sheet-body" enctype="multipart/form-data" novalidate>
            <div class="alert alert-danger py-2 small d-none" data-form-error></div>
            <input type="hidden" name="remove_image" value="0">

            <div class="image-picker mb-3">
                <img id="item-image-preview" src="/img/items/dry.svg" alt="Item photo preview">
                <div>
                    <label class="btn-alcea-outline btn-sm mb-1" for="item-image">Choose photo</label>
                    <x-info label="Photo formats">Optional. JPG, PNG, WebP or GIF, up to 2 MB.</x-info>
                    <input class="visually-hidden" type="file" id="item-image" name="image" accept="image/jpeg,image/png,image/webp,image/gif">
                    <button type="button" class="btn btn-link btn-sm text-danger d-none" id="item-remove-image">Remove photo</button>
                </div>
            </div>

            <div class="row g-2">
                <div class="col-md-6">
                    <div class="field-group"><label for="item-name">Name *</label><input class="form-control" id="item-name" name="name" maxlength="255" required></div>
                </div>
                <div class="col-md-6">
                    <div class="field-group">
                        <label for="item-category">Category *</label>
                        <select class="form-select" id="item-category" name="category" required>
                            <option value="dry">Dry</option>
                            <option value="wet">Wet</option>
                            <option value="frozen">Frozen</option>
                        </select>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="field-group">
                        <label for="item-station">Station * <x-info label="About station">That station's manager verifies this item's requests.</x-info></label>
                        <select class="form-select" id="item-station" name="station" required>
                            <option value="bar">Bar</option>
                            <option value="kitchen">Kitchen</option>
                            <option value="store">Store</option>
                        </select>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="field-group">
                        <label for="item-quantity">Quantity * <x-info label="Why quantity is locked" id="item-quantity-hint" class="d-none">Change stock with Stock in, Stock out or Count, so every change is approved and logged.</x-info></label>
                        <input class="form-control" id="item-quantity" name="quantity" type="number" min="0" step="0.01" inputmode="decimal" required>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="field-group"><label for="item-unit">Unit *</label><input class="form-control" id="item-unit" name="unit" list="unit-options" maxlength="50" placeholder="kg, liters, pcs…" required></div>
                    <datalist id="unit-options">
                        <option value="kg"><option value="g"><option value="liters"><option value="ml">
                        <option value="pcs"><option value="bottles"><option value="packs"><option value="boxes">
                    </datalist>
                </div>
                <div class="col-md-6">
                    <div class="field-group">
                        <label for="item-unit-cost">Cost per unit (RM)</label>
                        <input class="form-control" id="item-unit-cost" name="unit_cost" type="number" min="0" step="0.01" inputmode="decimal" placeholder="0.00">
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="field-group"><label for="item-reorder">Reorder level</label><input class="form-control" id="item-reorder" name="reorder_level" type="number" min="0" step="0.01" inputmode="decimal" placeholder="Alert at or below"></div>
                </div>
                <div class="col-md-6">
                    <div class="field-group"><label for="item-expiry">Expiry date</label><input class="form-control" id="item-expiry" name="expiration_date" type="date"></div>
                </div>
                <div class="col-md-6">
                    <div class="field-group"><label for="item-location">Storage</label><input class="form-control" id="item-location" name="storage_location" maxlength="255" placeholder="e.g. Bar chiller"></div>
                </div>
                <div class="col-md-6">
                    <div class="field-group"><label for="item-supplier">Supplier</label><input class="form-control" id="item-supplier" name="supplier_name" maxlength="255"></div>
                </div>
                <div class="col-md-6">
                    <div class="field-group"><label for="item-contact">Supplier contact</label><input class="form-control" id="item-contact" name="supplier_contact" maxlength="255"></div>
                </div>
                <div class="col-12">
                    <div class="field-group"><label for="item-description">Description</label><textarea class="form-control" id="item-description" name="description" rows="2" maxlength="1000"></textarea></div>
                </div>
            </div>

            <div class="d-flex justify-content-end gap-2 mt-3">
                <button type="button" class="btn-alcea-outline" data-close>Cancel</button>
                <button type="submit" class="btn-alcea">Send for approval</button>
            </div>
        </form>
    </div>
</div>

{{-- ================= Stock in / out ================= --}}
<div class="sheet-backdrop" id="adjust-sheet" role="dialog" aria-modal="true" aria-labelledby="adjust-title" aria-hidden="true">
    <div class="sheet">
        <div class="sheet-head">
            <div>
                <h2 id="adjust-title">Update stock</h2>
                <div class="item-sub"><span id="adjust-item-name"></span> · <span id="adjust-current"></span></div>
            </div>
            <button type="button" class="btn-close" data-close aria-label="Close"></button>
        </div>
        <form id="adjust-form" class="sheet-body" novalidate>
            <div class="alert alert-danger py-2 small d-none" data-form-error></div>
            <div class="segmented mb-3" role="group" aria-label="Direction">
                <button type="button" data-direction="1">+ Stock in</button>
                <button type="button" data-direction="-1" class="out">− Stock out</button>
                <button type="button" data-direction="0">Count</button>
            </div>
            <label class="form-label small" for="adjust-amount"><span id="adjust-amount-label">Amount</span> (<span data-unit></span>)</label>
            <div class="step-input mb-2">
                <input class="form-control" id="adjust-amount" name="amount" type="number" min="0" step="0.01" inputmode="decimal" placeholder="0" required>
            </div>
            <div class="quick-amounts mb-3">
                <button type="button" data-quick="1">+1</button>
                <button type="button" data-quick="5">+5</button>
                <button type="button" data-quick="10">+10</button>
                <button type="button" data-quick="0.5">+0.5</button>
                <span class="item-sub ms-auto align-self-center" id="adjust-after"></span>
            </div>
            <label class="form-label small" for="adjust-reason">Reason</label>
            <input class="form-control mb-3" id="adjust-reason" name="reason" list="adjust-reasons" maxlength="255" placeholder="Optional, e.g. Delivery received">
            <datalist id="adjust-reasons"></datalist>
            <p class="form-hint mb-2" id="adjust-count-note" aria-live="polite"></p>
            <div class="d-flex align-items-center gap-2">
                <button type="submit" class="btn-alcea flex-grow-1">Send</button>
                <x-info label="What happens next">Sent as a request for approval. It applies at once if your role may approve it.</x-info>
            </div>
        </form>
    </div>
</div>

{{-- ================= Confirm ================= --}}
<div class="sheet-backdrop" id="confirm-sheet" role="alertdialog" aria-modal="true" aria-labelledby="confirm-title" aria-hidden="true">
    <div class="sheet" style="max-width:400px">
        <div class="sheet-head">
            <h2 id="confirm-title" data-confirm-title>Are you sure?</h2>
        </div>
        <div class="sheet-body pb-2"><p class="mb-0 item-sub" data-confirm-message></p></div>
        <div class="sheet-foot">
            <button type="button" class="btn-alcea-outline" data-close>Cancel</button>
            <button type="button" class="btn-danger-soft" data-confirm-yes>Delete</button>
        </div>
    </div>
</div>
