<?php
// Shared job card (Round 58): the homepage card, verbatim. Every listing
// surface renders jobs through this partial so employer presentation
// (confidential masking, verified badge, logo, salary, save button)
// can never drift between pages again. Expects $job (already passed
// through Home::presentJobs()) and $savedJobIds.
helper('public_job'); $job = public_job($job);
$isFeatured = !empty($job->is_featured);
$isConfidential = !empty($job->is_confidential) || !empty($job->anonymous) || !empty($job->is_anonymous);
$coName = $isConfidential ? 'Confidential Employer' : ($job->employer_name ?? 'Company');
$coLogo = $isConfidential ? '' : resolve_image_url($job->company_logo ?? '', 'company', $coName);
$isVerified = !$isConfidential && (!empty($job->is_verified) || !empty($job->show_trust_badge) || !empty($job->employer_is_verified) || (($job->employer_verification_status ?? '') === 'verified'));
$timeAgo = time_ago($job->created_at);
$isSaved = in_array((int)$job->id, $savedJobIds ?? []);
?>

            <article class="job-card <?= $isFeatured ? 'job-card--featured' : '' ?>" aria-label="<?= esc($job->title) ?> – Jobs in Nigeria">
              <?php if ($isFeatured): ?>
                <span class="badge-featured"><svg aria-hidden="true"><use href="#i-star"/></svg> Featured</span>
              <?php endif; ?>
              <div class="job-card-top">
                <div>
                  <h3 class="job-title" title="<?= esc($job->title) ?>"><a href="<?= esc(format_job_url($job), 'attr') ?>" class="text-decoration-none text-reset"><?= esc($job->title) ?></a></h3>
                  <div class="job-company">
                    <span class="job-company-name"><?= esc($coName) ?></span>
                    <?php if ($isVerified): ?>
                      <button type="button" class="verified-check" aria-label="Verified employer — tap for details">
                        <svg aria-hidden="true"><use href="#i-verified-disc"/></svg>
                        <span class="verified-tip" role="tooltip"><svg aria-hidden="true"><use href="#i-verified-disc"/></svg><strong>Verified employer</strong></span>
                      </button>
                    <?php endif; ?>
                  </div>
                  <?php if (!$isConfidential && !empty($job->employer_tagline)): ?><div class="job-tagline" style="margin-top:2px;color:var(--muted);font-size:.75rem;line-height:1.35;"><?= esc($job->employer_tagline) ?></div><?php endif; ?>
                </div>
                <div class="job-logo<?= $isConfidential ? ' is-confidential' : '' ?>" aria-hidden="true">
                  <?php if ($isConfidential): ?>
                    <svg aria-hidden="true" width="20" height="20" style="color:var(--muted);"><use href="#i-lock"/></svg>
                  <?php elseif (!empty($coLogo)): ?>
                    <img src="<?= $coLogo ?>" alt="<?= esc($coName) ?> logo" loading="lazy">
                  <?php else: ?>
                    <?= esc(substr($coName, 0, 2)) ?>
                  <?php endif; ?>
                </div>
              </div>
              <div class="job-meta">
                <span><svg aria-hidden="true"><use href="#i-pin"/></svg> <?= esc($job->location ?? 'Nigeria') ?></span>
                <span><svg aria-hidden="true"><use href="#i-bag"/></svg> <?= esc($job->job_type ?? 'Full-time') ?></span>
                <span><svg aria-hidden="true"><use href="#i-clock"/></svg> <?= $timeAgo ?></span>
              </div>
              <div class="job-salary-row">
                <span class="job-salary">
                  <?php 
                  if (!empty($job->salary_details)) {
                      echo esc($job->salary_details);
                  } elseif (!empty($job->salary)) {
                      echo '₦' . number_format((float) $job->salary);
                  } elseif (!empty($job->min_salary) && !empty($job->max_salary)) {
                      echo '₦' . number_format($job->min_salary) . ' - ₦' . number_format($job->max_salary);
                  } elseif (!empty($job->min_salary)) {
                      echo '₦' . number_format($job->min_salary);
                  } else {
                      echo 'Negotiable';
                  }
                  ?>
                </span>
              </div>
              <div class="job-actions">
                <a href="<?= esc(format_job_url($job), 'attr') ?>" class="btn btn-primary">Quick apply</a>
                <button type="button" class="save-btn" data-job-id="<?= $job->id ?>" aria-label="<?= $isSaved ? 'Job saved — click to remove' : 'Save job' ?>" data-saved="<?= $isSaved ? 'true' : 'false' ?>">
                  <svg aria-hidden="true"><use href="<?= $isSaved ? '#i-bookmark-fill' : '#i-bookmark' ?>"/></svg> <?= $isSaved ? 'Saved' : 'Save' ?>
                </button>
              </div>
            </article>
          