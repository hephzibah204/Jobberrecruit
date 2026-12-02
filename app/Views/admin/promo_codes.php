<?= $this->extend('admin/layouts/app') ?>

<?= $this->section('section') ?>

<div class="container-fluid page-container main-body-container">

    <div class="page-header-breadcrumb mb-3">
        <div class="d-flex justify-content-between align-items-center flex-wrap">
            <div>
                <h1 class="page-title fw-medium fs-18 mb-0">Promo Codes</h1>
                <ol class="breadcrumb mb-0">
                    <li class="breadcrumb-item">
                        <a href="<?= base_url('admin/dashboard') ?>">Dashboard</a>
                    </li>
                    <li class="breadcrumb-item active">Promo Codes</li>
                </ol>
            </div>

            <button class="btn btn-primary" onclick="openPromoModal()">
                <i class="ti ti-plus"></i> New Promo Code
            </button>
        </div>
    </div>

    <div class="card custom-card">
        <div class="card-body p-0 mb-2">
            <div class="table-responsive">
                <table class="table mb-0">
                    <thead>
                        <tr>
                            <th>Code</th>
                            <th>Discount</th>
                            <th>Applies To</th>
                            <th>Uses</th>
                            <th>Total Saved</th>
                            <th>Validity</th>
                            <th>Status</th>
                            <th class="text-center">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($codes)): ?>
                            <?php foreach ($codes as $promo): ?>
                                <?php $u = $uses[(int) $promo->id] ?? null; ?>
                                <tr>
                                    <td>
                                        <div class="fw-medium"><?= esc($promo->code) ?></div>
                                        <?php if (!empty($promo->description)): ?>
                                            <div class="text-muted small"><?= esc($promo->description) ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td><?= (int) $promo->discount_percent ?>%</td>
                                    <td><?= esc(ucfirst($promo->applies_to ?? 'all')) ?></td>
                                    <td><?= (int) $promo->used_count ?><?= $promo->max_uses !== null ? ' / ' . (int) $promo->max_uses : '' ?></td>
                                    <td>₦<?= number_format((float) ($u->saved ?? 0), 2) ?></td>
                                    <td class="small">
                                        <?php if (!empty($promo->starts_at)): ?>From <?= esc(date('M j, Y', strtotime($promo->starts_at))) ?><br><?php endif; ?>
                                        <?php if (!empty($promo->expires_at)): ?>Until <?= esc(date('M j, Y', strtotime($promo->expires_at))) ?><?php endif; ?>
                                        <?php if (empty($promo->starts_at) && empty($promo->expires_at)): ?>No window<?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ((int) $promo->is_active): ?>
                                            <span class="badge bg-success">Active</span>
                                        <?php else: ?>
                                            <span class="badge bg-secondary">Inactive</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-center">
                                        <button class="btn btn-sm btn-outline-primary" onclick='openPromoModal(<?= json_encode($promo) ?>)'>Edit</button>
                                        <button class="btn btn-sm btn-outline-danger" onclick="deletePromo(<?= (int) $promo->id ?>, '<?= esc($promo->code, 'js') ?>')">Delete</button>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="8" class="text-center text-muted py-4">No promo codes yet. Create one to offer a discount at checkout.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Promo modal -->
<div class="modal fade" id="promoModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form id="promoForm">
                <?= csrf_field() ?>
                <input type="hidden" name="id" id="promo_id">
                <div class="modal-header">
                    <h5 class="modal-title" id="promoModalTitle">New Promo Code</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Code *</label>
                        <input type="text" name="code" id="promo_code" class="form-control" maxlength="50" placeholder="e.g. WELCOME20" required>
                        <div class="form-text">Letters, numbers, dashes and underscores. Stored in upper case.</div>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Discount % *</label>
                            <input type="number" name="discount_percent" id="promo_percent" class="form-control" min="1" max="99" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Applies To</label>
                            <select name="applies_to" id="promo_applies" class="form-select">
                                <option value="all">Everyone</option>
                                <option value="employer">Employers only</option>
                                <option value="candidate">Candidates only</option>
                            </select>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Max Uses (blank = unlimited)</label>
                            <input type="number" name="max_uses" id="promo_max_uses" class="form-control" min="1">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Status</label>
                            <select name="is_active" id="promo_active" class="form-select">
                                <option value="1">Active</option>
                                <option value="0">Inactive</option>
                            </select>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Starts At</label>
                            <input type="datetime-local" name="starts_at" id="promo_starts" class="form-control">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Expires At</label>
                            <input type="datetime-local" name="expires_at" id="promo_expires" class="form-control">
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Description</label>
                        <input type="text" name="description" id="promo_description" class="form-control" maxlength="255" placeholder="What is this code for? (internal note)">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Save Promo Code</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
    var promoModal = null;

    function promoModalEl() {
        if (!promoModal) promoModal = new bootstrap.Modal(document.getElementById('promoModal'));
        return promoModal;
    }

    function toLocalInput(v) {
        if (!v) return '';
        return String(v).replace(' ', 'T').slice(0, 16);
    }

    function openPromoModal(promo) {
        var form = document.getElementById('promoForm');
        form.reset();
        document.getElementById('promo_id').value = promo ? promo.id : '';
        document.getElementById('promoModalTitle').textContent = promo ? 'Edit Promo Code' : 'New Promo Code';
        if (promo) {
            document.getElementById('promo_code').value = promo.code || '';
            document.getElementById('promo_percent').value = promo.discount_percent || '';
            document.getElementById('promo_applies').value = promo.applies_to || 'all';
            document.getElementById('promo_max_uses').value = promo.max_uses || '';
            document.getElementById('promo_active').value = String(promo.is_active);
            document.getElementById('promo_starts').value = toLocalInput(promo.starts_at);
            document.getElementById('promo_expires').value = toLocalInput(promo.expires_at);
            document.getElementById('promo_description').value = promo.description || '';
        }
        promoModalEl().show();
    }

    document.getElementById('promoForm').addEventListener('submit', function(e) {
        e.preventDefault();
        var formData = new FormData(this);
        fetch('<?= base_url('admin/promo-codes/save') ?>', {
            method: 'POST',
            headers: {'X-Requested-With': 'XMLHttpRequest'},
            body: formData
        })
        .then(function(r) { return r.json(); })
        .then(function(res) {
            if (res.success) {
                promoModalEl().hide();
                location.reload();
            } else {
                alert(res.message || 'Could not save the promo code.');
            }
        })
        .catch(function() { alert('Network error. Please try again.'); });
    });

    function deletePromo(id, code) {
        if (!confirm('Delete promo code ' + code + '? Past redemptions stay on record.')) return;
        var formData = new FormData();
        var csrf = document.querySelector('#promoForm input[name^="csrf"]');
        if (csrf) formData.append(csrf.name, csrf.value);
        fetch('<?= base_url('admin/promo-codes/delete') ?>/' + id, {
            method: 'POST',
            headers: {'X-Requested-With': 'XMLHttpRequest'},
            body: formData
        })
        .then(function(r) { return r.json(); })
        .then(function(res) {
            if (res.success) location.reload();
            else alert(res.message || 'Could not delete the promo code.');
        })
        .catch(function() { alert('Network error. Please try again.'); });
    }
</script>
<?= $this->endSection() ?>
