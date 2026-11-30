<?= $this->extend('admin/layouts/app') ?>

<?= $this->section('styles') ?>
<style>
    .code-editor-textarea {
        font-family: 'Consolas', 'Monaco', 'Courier New', monospace;
        font-size: 13.5px;
        line-height: 1.5;
        background: #0F172A;
        color: #E2E8F0;
        border-radius: 8px;
        padding: 16px;
        width: 100%;
        min-height: 200px;
        border: 1px solid #334155;
    }
</style>
<?= $this->endSection() ?>

<?= $this->section('section') ?>

<div class="container-fluid page-container main-body-container">

    <!-- PAGE HEADER -->
    <div class="page-header-breadcrumb mb-3">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h1 class="page-title fw-medium fs-18 mb-0">Edit Section: <?= esc($section->label ?: $section->section_key) ?></h1>
                <ol class="breadcrumb mb-0">
                    <li class="breadcrumb-item"><a href="<?= base_url('admin/dashboard') ?>">Dashboard</a></li>
                    <li class="breadcrumb-item"><a href="<?= base_url('admin/page-sections') ?>">Page Sections</a></li>
                    <li class="breadcrumb-item active">Edit</li>
                </ol>
            </div>
        </div>
    </div>

    <form method="POST" action="<?= base_url('admin/page-sections/save') ?>" id="sectionForm">
        <?= csrf_field() ?>
        <input type="hidden" name="id" value="<?= (int) $section->id ?>">

        <div class="row">
            <div class="col-xl-8">
                <div class="card custom-card mb-3">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h5 class="card-title mb-0"><?= esc($pageLabels[$section->page_key] ?? $section->page_key) ?></h5>
                        <span class="badge bg-primary-transparent font-monospace"><?= esc($section->page_key) ?> / <?= esc($section->section_key) ?></span>
                    </div>
                    <div class="card-body">
                        <label class="form-label fw-bold">Text</label>
                        <?php if ($section->field_type === 'text'): ?>
                            <input type="text" name="content" class="form-control" value="<?= esc((string) $section->content) ?>">
                        <?php elseif ($section->field_type === 'richtext'): ?>
                            <textarea name="content" class="code-editor-textarea"><?= esc((string) $section->content) ?></textarea>
                            <small class="text-muted">This section accepts HTML, like the Pages editor. Leave it empty to restore the built-in text.</small>
                        <?php else: ?>
                            <textarea name="content" class="form-control" rows="4"><?= esc((string) $section->content) ?></textarea>
                            <small class="text-muted">Plain text. Leave it empty to restore the built-in text.</small>
                        <?php endif; ?>
                    </div>
                </div>

                <?php if (! empty($revisions)): ?>
                    <div class="card custom-card mb-3">
                        <div class="card-header">
                            <h5 class="card-title mb-0">Previous versions</h5>
                        </div>
                        <div class="card-body p-0">
                            <div class="table-responsive">
                                <table class="table table-hover mb-0">
                                    <thead>
                                        <tr>
                                            <th style="width:22%">Saved on</th>
                                            <th>Text that was replaced</th>
                                            <th style="width:14%">Action</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($revisions as $revision): ?>
                                            <tr>
                                                <td><?= esc((string) $revision->created_at) ?></td>
                                                <td><span class="text-muted"><?= esc(mb_strimwidth(strip_tags((string) $revision->old_content), 0, 120, '...')) ?></span></td>
                                                <td>
                                                    <button type="button" class="btn btn-sm btn-outline-primary restore-btn" data-restore="<?= (int) $revision->id ?>">
                                                        <i class="ti ti-history me-1"></i> Restore
                                                    </button>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <div class="col-xl-4">
                <div class="card custom-card mb-3">
                    <div class="card-header">
                        <h5 class="card-title mb-0">Settings</h5>
                    </div>
                    <div class="card-body">
                        <div class="mb-3">
                            <label class="form-label fw-bold">Status</label>
                            <select name="is_active" class="form-select">
                                <option value="1" <?= (int) $section->is_active === 1 ? 'selected' : '' ?>>Active</option>
                                <option value="0" <?= (int) $section->is_active === 0 ? 'selected' : '' ?>>Inactive</option>
                            </select>
                            <small class="text-muted">An inactive section shows the built-in text instead.</small>
                        </div>

                        <div class="d-grid">
                            <button type="submit" class="btn btn-primary" id="sectionSubmitBtn">
                                <i class="ti ti-device-floppy me-1"></i> Save Section
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </form>

</div>

<?= $this->endSection() ?>

<?= $this->section('scripts') ?>

<script>
    toastr.options = {
        closeButton: true,
        progressBar: true,
        positionClass: 'toast-top-right'
    };

    document.getElementById('sectionForm').addEventListener('submit', function(e) {
        e.preventDefault();

        const btn = document.getElementById('sectionSubmitBtn');
        btn.disabled = true;
        btn.innerHTML = 'Saving...';

        fetch("<?= base_url('admin/page-sections/save') ?>", {
                method: 'POST',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: new FormData(this)
            })
            .then(res => res.json())
            .then(res => {
                if (res.success) {
                    toastr.success(res.message);
                    setTimeout(() => location.href = "<?= base_url('admin/page-sections') ?>", 700);
                } else {
                    toastr.error(res.message || 'Save failed');
                }
            })
            .catch(() => toastr.error('Server error'))
            .finally(() => {
                btn.disabled = false;
                btn.innerHTML = '<i class="ti ti-device-floppy me-1"></i> Save Section';
            });
    });

    document.querySelectorAll('.restore-btn').forEach(function(btn) {
        btn.addEventListener('click', function() {
            const revisionId = this.getAttribute('data-restore');
            btn.disabled = true;

            const formData = new FormData();
            formData.append('<?= csrf_token() ?>', '<?= csrf_hash() ?>');

            fetch("<?= base_url('admin/page-sections/restore') ?>/" + revisionId, {
                    method: 'POST',
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    body: formData
                })
                .then(res => res.json())
                .then(res => {
                    if (res.success) {
                        toastr.success(res.message);
                        setTimeout(() => location.reload(), 700);
                    } else {
                        toastr.error(res.message || 'Restore failed');
                        btn.disabled = false;
                    }
                })
                .catch(() => {
                    toastr.error('Server error');
                    btn.disabled = false;
                });
        });
    });
</script>

<?= $this->endSection() ?>
