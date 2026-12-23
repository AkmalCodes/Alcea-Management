{{-- ================= Register asset ================= --}}
<div class="sheet-backdrop" id="asset-sheet" role="dialog" aria-modal="true" aria-labelledby="asset-sheet-title" aria-hidden="true">
    <div class="sheet wide">
        <div class="sheet-head">
            <h2 id="asset-sheet-title">Register asset <x-info label="About registering">The owner approves new assets. The tag is the request number.</x-info></h2>
            <button type="button" class="btn-close" data-close aria-label="Close"></button>
        </div>
        <form id="asset-form" class="sheet-body" novalidate>
            <div class="alert alert-danger py-2 small d-none" data-form-error></div>
            <div class="row g-2">
                <div class="col-md-6"><div class="field-group"><label for="asset-name">Name *</label><input class="form-control" id="asset-name" name="name" maxlength="255" required></div></div>
                <div class="col-md-6"><div class="field-group"><label for="asset-type">Type *</label>
                    <select class="form-select" id="asset-type" name="type"><option value="equipment">Equipment</option><option value="appliance">Appliance</option><option value="furniture">Furniture</option><option value="electronics">Electronics</option></select></div></div>
                <div class="col-md-6"><div class="field-group"><label for="asset-station">Station *</label>
                    <select class="form-select" id="asset-station" name="station"><option value="bar">Bar</option><option value="kitchen">Kitchen</option><option value="store">Store</option></select></div></div>
                <div class="col-md-6"><div class="field-group"><label for="asset-cost">Cost (RM) *</label><input class="form-control" id="asset-cost" name="cost" type="number" min="0" step="0.01" inputmode="decimal" required></div></div>
                <div class="col-md-6"><div class="field-group"><label for="asset-date">Purchase date</label><input class="form-control" id="asset-date" name="purchase_date" type="date"></div></div>
                <div class="col-md-6"><div class="field-group"><label for="asset-supplier">Supplier</label><input class="form-control" id="asset-supplier" name="supplier" maxlength="255"></div></div>
                <div class="col-12"><div class="field-group"><label for="asset-notes">Notes</label><textarea class="form-control" id="asset-notes" name="notes" rows="2" maxlength="1000"></textarea></div></div>
            </div>
            <div class="d-flex justify-content-end gap-2 mt-3">
                <button type="button" class="btn-alcea-outline" data-close>Cancel</button>
                <button type="submit" class="btn-alcea">Send for approval</button>
            </div>
        </form>
    </div>
</div>

{{-- ================= Report damage ================= --}}
<div class="sheet-backdrop" id="damage-sheet" role="dialog" aria-modal="true" aria-labelledby="damage-sheet-title" aria-hidden="true">
    <div class="sheet">
        <div class="sheet-head">
            <div><h2 id="damage-sheet-title">Report damage <x-info label="What happens next">The asset is marked damaged until the station manager decides: repair or write off.</x-info></h2><div class="item-sub" data-asset-name></div></div>
            <button type="button" class="btn-close" data-close aria-label="Close"></button>
        </div>
        <form id="damage-form" class="sheet-body" novalidate>
            <div class="alert alert-danger py-2 small d-none" data-form-error></div>
            <div class="field-group mb-2"><label class="form-label small" for="damage-reason">What is wrong? *</label>
                <textarea class="form-control" id="damage-reason" name="reason" rows="3" maxlength="1000" required></textarea></div>
            <button type="submit" class="btn-alcea w-100">Send report</button>
        </form>
    </div>
</div>

{{-- ================= Raise disposal ================= --}}
<div class="sheet-backdrop" id="dispose-sheet" role="dialog" aria-modal="true" aria-labelledby="dispose-sheet-title" aria-hidden="true">
    <div class="sheet">
        <div class="sheet-head">
            <div><h2 id="dispose-sheet-title">Raise disposal <x-info label="Disposal steps">Inspection (never by you), the owner's approval, then the station records how it went, with a photo.</x-info></h2><div class="item-sub" data-asset-name></div></div>
            <button type="button" class="btn-close" data-close aria-label="Close"></button>
        </div>
        <form id="dispose-form" class="sheet-body" novalidate>
            <div class="alert alert-danger py-2 small d-none" data-form-error></div>
            <div class="field-group mb-2"><label class="form-label small" for="dispose-proposed">Proposed method *</label>
                <select class="form-select" id="dispose-proposed" name="method"><option value="sell">Sell</option><option value="donate">Donate</option><option value="scrap">Scrap</option><option value="trade_in">Trade in</option></select></div>
            <div class="field-group mb-2"><label class="form-label small" for="dispose-reason">Why? *</label>
                <textarea class="form-control" id="dispose-reason" name="reason" rows="3" maxlength="1000" required></textarea></div>
            <button type="submit" class="btn-alcea w-100">Send for inspection</button>
        </form>
    </div>
</div>
