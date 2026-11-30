<?= $this->extend('admin/layouts/app') ?>

<?= $this->section('section') ?>

<div class="container-fluid page-container main-body-container">

    <!-- HEADER -->
    <div class="page-header-breadcrumb mb-3">
        <div class="d-flex justify-content-between align-items-center flex-wrap">
            <div>
                <h1 class="page-title fw-medium fs-18 mb-0">Page Sections</h1>
                <ol class="breadcrumb mb-0">
                    <li class="breadcrumb-item">
                        <a href="<?= base_url('admin/dashboard') ?>">Dashboard</a>
                    </li>
                    <li class="breadcrumb-item active">Page Sections</li>
                </ol>
            </div>
        </div>
    </div>

    <div class="alert alert-info">
        <i class="ti ti-info-circle me-1"></i>
        These are the editable text sections of the site's marketing pages. The design and layout of each page stay as built; only the words listed here change. Clearing a field restores the built-in text. Every save keeps a copy of the previous text, so any change can be rolled back from the edit screen.
    </div>

    <?php if (empty($grouped)): ?>
        <div class="card custom-card">
            <div class="card-body text-center py-5">
                <p class="text-muted mb-0">No editable sections have been set up yet.</p>
            </div>
        </div>
    <?php endif; ?>

    <?php foreach ($grouped as $pageKey => $sections): ?>
        <div class="card custom-card mb-3">
            <div class="card-header">
                <h5 class="card-title mb-0"><?= esc($pageLabels[$pageKey] ?? ucwords(str_replace('-', ' ', $pageKey))) ?></h5>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead>
                            <tr>
                                <th style="width:26%">Section</th>
                                <th>Current text</th>
                                <th style="width:10%">Status</th>
                                <th style="width:10%">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($sections as $section): ?>
                                <tr>
                                    <td>
                                        <span class="fw-medium"><?= esc($section->label ?: $section->section_key) ?></span><br>
                                        <small class="text-muted font-monospace"><?= esc($section->section_key) ?></small>
                                    </td>
                                    <td>
                                        <span class="text-muted"><?= esc(mb_strimwidth(strip_tags((string) $section->content), 0, 140, '...')) ?></span>
                                    </td>
                                    <td>
                                        <?php if ((int) $section->is_active === 1): ?>
                                            <span class="badge bg-success-transparent">Active</span>
                                        <?php else: ?>
                                            <span class="badge bg-danger-transparent">Inactive</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <a href="<?= base_url('admin/page-sections/edit/' . (int) $section->id) ?>" class="btn btn-sm btn-primary">
                                            <i class="ti ti-edit me-1"></i> Edit
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    <?php endforeach; ?>

</div>

<?= $this->endSection() ?>
