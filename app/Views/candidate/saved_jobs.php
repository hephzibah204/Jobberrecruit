<?php $page_title = 'Saved Jobs'; ?>
<?= $this->extend('layouts/app') ?>

<?= $this->section('styles') ?>
<link rel="stylesheet" href="<?= base_url('css/candidate-profile.css') ?>">
<style>
/* Premium Polish Layer */
:root{
  --shadow-xs:0 1px 3px rgba(10,47,87,.06);
  --shadow-sm:0 2px 10px rgba(10,47,87,.07);
  --shadow-md:0 6px 24px rgba(10,47,87,.10);
  --shadow-lg-p:0 16px 44px rgba(10,47,87,.16);
  --border-c:#e2e8f2;
}
.card,.dash-card,.set-card,.plan,.info-card,.job-card,.les-detail,.cur-card,
.at-card,.faq-item,.modal,.q-block{
  box-shadow:var(--shadow-xs);
  border-color:var(--border-c);
}
.card:hover,.dash-card:hover,.job-card:hover,.cs-tool:hover,.res-item:hover{
  box-shadow:var(--shadow-sm);
}
.modal{box-shadow:var(--shadow-lg-p)}
.btn,.sb-link,.at-pal,.at-opt,.q-opt,.cs-tool,.job-card,.ach,.tpl-swatch,
.les,.res-item,.faq-item,.plan .btn,.icon-btn{
  transition:transform .12s cubic-bezier(.2,.8,.2,1),
             box-shadow .18s ease,
             background-color .18s ease,
             border-color .18s ease,
             opacity .18s ease;
}
.btn:active,.at-pal:active,.at-opt:active,.q-opt:active,.cs-tool:active,
.les:active,.res-item:active{
  transform:scale(.97);
}
.btn:not(:disabled):hover{transform:translateY(-1px)}
.btn:not(:disabled):active{transform:translateY(0) scale(.97)}
@media(prefers-reduced-motion:reduce){
  .btn,.sb-link,.at-pal,.at-opt,.q-opt,.cs-tool,.job-card,.ach,.les,.res-item{
    transition:background-color .12s ease,border-color .12s ease!important;
  }
  .btn:active,.btn:hover{transform:none!important}
}
</style>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<div class="content">

    <!-- Header Section -->
    <div class="page-head">
        <div>
            <h1><svg aria-hidden="true" style="width:22px;height:22px;fill:none;stroke:currentColor;stroke-width:2;"><use href="#i-bookmark"/></svg> Saved Jobs</h1>
            <p>Jobs you've saved for later review</p>
        </div>
    </div>

    <!-- Alert Notices -->
    <?php if (session()->getFlashdata('success')): ?>
        <div class="notice notice--info" style="margin-bottom: 16px;">
            <svg aria-hidden="true" style="width:16px;height:16px;fill:none;stroke:currentColor;stroke-width:2;"><use href="#i-check"/></svg>
            <span><?= esc(session()->getFlashdata('success')) ?></span>
        </div>
    <?php endif; ?>

    <?php if (session()->getFlashdata('error')): ?>
        <div class="notice notice--danger" style="margin-bottom: 16px; background:#fdf2f2; border-color:#fde8e8; color:#f05252;">
            <svg aria-hidden="true" style="width:16px;height:16px;fill:none;stroke:currentColor;stroke-width:2;"><use href="#i-x"/></svg>
            <span><?= esc(session()->getFlashdata('error')) ?></span>
        </div>
    <?php endif; ?>

    <!-- Saved Jobs Card -->
    <section class="card" aria-label="Saved Jobs list">
        <div class="card-head">
            <span class="card-title"><svg aria-hidden="true" style="width:16px;height:16px;fill:none;stroke:currentColor;stroke-width:2;"><use href="#i-bookmark"/></svg> Saved Jobs</span>
        </div>
        <?php if (empty($savedJobs) && empty($unavailableSaved)): ?>
        <div class="empty">
            <span class="empty-ic"><svg aria-hidden="true" style="width:26px;height:26px;fill:none;stroke:currentColor;stroke-width:2;"><use href="#i-bookmark"/></svg></span>
            <h3>No saved jobs yet</h3>
            <p>When you save a job, it will appear here so you can apply later.</p>
            <a href="<?= base_url('jobs') ?>" class="btn btn-primary btn-sm">Browse Jobs</a>
        </div>
        <?php elseif (!empty($savedJobs)): ?>
        <div class="tbl-wrap">
            <table class="tbl" id="saved-jobs-table" style="width:100%;">
                <thead>
                    <tr>
                        <th>Job Title</th>
                        <th>Company</th>
                        <th>Location</th>
                        <th>Category</th>
                        <th>Posted</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($savedJobs as $job): ?>
                        <tr>
                            <td><b style="color:var(--brand-deep);"><?= esc($job->title) ?></b></td>
                            <td><?= esc($job->company_name ?: 'N/A') ?></td>
                            <td><?= esc($job->location ?: 'N/A') ?></td>
                            <td><?= esc($job->category_name ?: 'N/A') ?></td>
                            <td style="font-size:.8rem;color:var(--muted);"><?= date('d M Y', strtotime($job->created_at)) ?></td>
                            <td>
                                <div style="display:flex; gap:8px;">
                                    <a href="<?= esc(format_job_url($job), 'attr') ?>" class="btn btn-primary btn-sm">
                                        <svg aria-hidden="true" style="width:12px;height:12px;fill:none;stroke:currentColor;stroke-width:2;"><use href="#i-eye"/></svg> View
                                    </a>
                                    <button type="button" class="btn btn-outline btn-sm unsave-job" data-job-id="<?= $job->id ?>">
                                        <svg aria-hidden="true" style="width:12px;height:12px;fill:none;stroke:currentColor;stroke-width:2;"><use href="#i-trash"/></svg> Unsave
                                    </button>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </section>

    <?php if (!empty($unavailableSaved)): ?>
    <!-- Round 58: saved jobs that closed or were removed. They no longer
         count toward the sidebar badge; the candidate can clear them here. -->
    <section class="card" aria-label="Unavailable saved jobs" style="margin-top:16px;">
        <div class="card-head">
            <span class="card-title"><svg aria-hidden="true" style="width:16px;height:16px;fill:none;stroke:currentColor;stroke-width:2;"><use href="#i-x"/></svg> No longer available</span>
        </div>
        <p style="padding:12px 16px 0;color:var(--muted);font-size:.9rem;">These jobs you saved have closed or been removed, so they no longer appear in your saved list. You can remove them below.</p>
        <div class="tbl-wrap">
            <table class="tbl" style="width:100%;">
                <tbody>
                    <?php foreach ($unavailableSaved as $stale): ?>
                        <tr>
                            <td><b style="color:var(--muted);"><?= esc($stale->job_title ?: 'A job that has been removed') ?></b></td>
                            <td style="font-size:.8rem;color:var(--muted);">Saved <?= date('d M Y', strtotime($stale->created_at)) ?></td>
                            <td>
                                <button type="button" class="btn btn-outline btn-sm unsave-job" data-job-id="<?= (int) $stale->job_id ?>">
                                    <svg aria-hidden="true" style="width:12px;height:12px;fill:none;stroke:currentColor;stroke-width:2;"><use href="#i-trash"/></svg> Remove
                                </button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
    <?php endif; ?>

</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
    document.querySelectorAll('.unsave-job').forEach(btn => {
        btn.addEventListener('click', function() {
            const jobId = this.dataset.jobId;
            const button = this;

            // Two-step in-page confirmation. The previous version gated the
            // action on the native confirm() dialog; where that dialog is
            // auto-dismissed (embedded/automated browsers) the handler
            // returned silently and Unsave appeared completely dead.
            if (!button.dataset.armed) {
                button.dataset.armed = '1';
                button.dataset.originalHtml = button.innerHTML;
                button.innerHTML = 'Click again to confirm';
                setTimeout(function() {
                    if (button.dataset.armed) {
                        delete button.dataset.armed;
                        button.innerHTML = button.dataset.originalHtml || 'Unsave';
                    }
                }, 4000);
                return;
            }
            delete button.dataset.armed;

            const body = new URLSearchParams();
            body.append('<?= csrf_token() ?>', '<?= csrf_hash() ?>');

            fetch('<?= base_url('job/unsave') ?>/' + jobId, {
                method: 'POST',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': '<?= csrf_hash() ?>'
                },
                body: body
            })
            .then(r => r.json())
            .then(data => {
                if (data.success !== false) {
                    button.closest('tr').remove();
                    if (typeof toastr !== 'undefined') toastr.success('Job removed from your saved list.');
                } else {
                    if (typeof toastr !== 'undefined') toastr.error(data.message || 'Failed to unsave job.');
                }
            })
            .catch(() => { if (typeof toastr !== 'undefined') toastr.error('Network error. Please try again.'); });
        });
    });
</script>
<?= $this->endSection() ?>

