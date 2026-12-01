<?php $page_title = 'Offers & Interviews'; ?>
<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<div class="content">

    <!-- Header Section -->
    <div class="page-head">
        <div>
            <h1><svg aria-hidden="true" style="width:22px;height:22px;fill:none;stroke:currentColor;stroke-width:2;"><use href="#i-briefcase"/></svg> Offers &amp; Interviews</h1>
            <p>Job offers and interview invitations employers have sent you. You can respond here or through the link in the email — both update the same record.</p>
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

    <!-- Offers -->
    <section class="card" aria-label="Your job offers">
        <div class="card-head">
            <span class="card-title"><svg aria-hidden="true" style="width:16px;height:16px;fill:none;stroke:currentColor;stroke-width:2;"><use href="#i-doc"/></svg> Job Offers</span>
        </div>
        <?php if (empty($offers)): ?>
        <div class="empty">
            <span class="empty-ic"><svg aria-hidden="true" style="width:26px;height:26px;fill:none;stroke:currentColor;stroke-width:2;"><use href="#i-doc"/></svg></span>
            <h3>No offers yet</h3>
            <p>When an employer sends you an offer of employment, it will appear here.</p>
        </div>
        <?php else: ?>
            <?php
            $symbols = ['NGN' => '₦', 'USD' => '$', 'GBP' => '£', 'EUR' => '€'];
            $offerStatusLabels = ['sent' => 'Awaiting your response', 'accepted' => 'Accepted', 'declined' => 'Declined'];
            ?>
            <?php foreach ($offers as $offer): ?>
            <?php
                $company = $employers[(int) $offer->employer_id]->company_name ?? 'Employer';
                $salaryDisplay = '';
                if (!empty($offer->salary)) {
                    $salaryDisplay = ($symbols[$offer->currency] ?? ($offer->currency . ' ')) . $offer->salary;
                }
                $paragraphs = preg_split('/\n{2,}/', trim((string) $offer->letter_body)) ?: [];
            ?>
            <div style="padding:16px;border-top:1px solid var(--border-c);">
                <div style="display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap;align-items:center;">
                    <div>
                        <b style="color:var(--brand-deep);font-size:1rem;"><?= esc($offer->job_title) ?></b>
                        <div style="color:var(--muted);font-size:.85rem;"><?= esc($company) ?></div>
                    </div>
                    <span class="pill" style="font-size:.78rem;padding:4px 10px;border-radius:999px;background:#eef4fb;color:var(--brand-deep);"><?= esc($offerStatusLabels[$offer->status] ?? ucfirst((string) $offer->status)) ?></span>
                </div>
                <table style="margin-top:10px;font-size:.9rem;">
                    <?php if (!empty($offer->employment_type)): ?>
                    <tr><td style="padding:2px 14px 2px 0;color:var(--muted);">Employment Type</td><td><?= esc(ucwords(str_replace('-', ' ', $offer->employment_type))) ?></td></tr>
                    <?php endif; ?>
                    <?php if ($salaryDisplay !== ''): ?>
                    <tr><td style="padding:2px 14px 2px 0;color:var(--muted);">Salary</td><td><?= esc($salaryDisplay) ?></td></tr>
                    <?php endif; ?>
                    <?php if (!empty($offer->start_date)): ?>
                    <tr><td style="padding:2px 14px 2px 0;color:var(--muted);">Start Date</td><td><?= esc(date('d F Y', strtotime((string) $offer->start_date))) ?></td></tr>
                    <?php endif; ?>
                    <?php if (!empty($offer->probation_months)): ?>
                    <tr><td style="padding:2px 14px 2px 0;color:var(--muted);">Probation</td><td><?= esc($offer->probation_months) ?> month(s)</td></tr>
                    <?php endif; ?>
                    <?php if (!empty($offer->sent_at)): ?>
                    <tr><td style="padding:2px 14px 2px 0;color:var(--muted);">Received</td><td><?= esc(date('d F Y, g:i A', strtotime((string) $offer->sent_at))) ?></td></tr>
                    <?php endif; ?>
                    <?php if (!empty($offer->responded_at)): ?>
                    <tr><td style="padding:2px 14px 2px 0;color:var(--muted);">You responded</td><td><?= esc(date('d F Y, g:i A', strtotime((string) $offer->responded_at))) ?></td></tr>
                    <?php endif; ?>
                </table>
                <?php if (!empty($offer->letter_body)): ?>
                <details style="margin-top:10px;">
                    <summary style="cursor:pointer;font-size:.9rem;color:var(--brand-deep);">Read the full offer letter</summary>
                    <div style="margin-top:8px;font-size:.92rem;line-height:1.65;background:#fdfcf8;border:1px solid #d9e2ee;border-radius:8px;padding:14px 16px;">
                        <?php foreach ($paragraphs as $para): ?>
                            <?php if (trim($para) !== ''): ?><p style="margin:0 0 10px;"><?= nl2br(esc($para)) ?></p><?php endif; ?>
                        <?php endforeach; ?>
                    </div>
                </details>
                <?php endif; ?>
                <div style="margin-top:12px;">
                    <a class="btn btn-outline btn-sm" href="<?= base_url('candidate/offers/pdf/' . $offer->id) ?>">Download Offer Letter (PDF)</a>
                </div>
                <?php if ($offer->status === 'sent'): ?>
                <form method="post" action="<?= base_url('candidate/offers/respond/' . $offer->id) ?>" style="display:flex;gap:8px;margin-top:12px;flex-wrap:wrap;">
                    <?= csrf_field() ?>
                    <button type="submit" name="decision" value="accept" class="btn btn-primary btn-sm">Accept Offer</button>
                    <button type="submit" name="decision" value="decline" class="btn btn-outline btn-sm">Decline Offer</button>
                </form>
                <?php endif; ?>
            </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </section>

    <!-- Interviews -->
    <section class="card" aria-label="Your interview invitations" style="margin-top:16px;">
        <div class="card-head">
            <span class="card-title"><svg aria-hidden="true" style="width:16px;height:16px;fill:none;stroke:currentColor;stroke-width:2;"><use href="#i-video"/></svg> Interview Invitations</span>
        </div>
        <?php if (empty($interviews)): ?>
        <div class="empty">
            <span class="empty-ic"><svg aria-hidden="true" style="width:26px;height:26px;fill:none;stroke:currentColor;stroke-width:2;"><use href="#i-video"/></svg></span>
            <h3>No interview invitations yet</h3>
            <p>When an employer invites you to an interview, it will appear here.</p>
        </div>
        <?php else: ?>
            <?php
            $modeLabels = ['in_person' => 'In Person', 'phone' => 'Phone Call', 'video' => 'Video Call'];
            $interviewStatusLabels = ['scheduled' => 'Awaiting your response', 'confirmed' => 'Attendance confirmed', 'declined' => 'Declined', 'cancelled' => 'Cancelled by employer'];
            ?>
            <?php foreach ($interviews as $interview): ?>
            <?php
                $company = $employers[(int) $interview->employer_id]->company_name ?? 'Employer';
                $ts = strtotime((string) $interview->scheduled_at) ?: null;
                $duration = (int) ($interview->duration_minutes ?: 60);
                $durationDisplay = $duration >= 60 && $duration % 60 === 0
                    ? ($duration / 60) . ' hour' . ($duration === 60 ? '' : 's')
                    : $duration . ' minutes';
            ?>
            <div style="padding:16px;border-top:1px solid var(--border-c);">
                <div style="display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap;align-items:center;">
                    <div>
                        <b style="color:var(--brand-deep);font-size:1rem;"><?= esc($interview->job_title) ?></b>
                        <div style="color:var(--muted);font-size:.85rem;"><?= esc($company) ?></div>
                    </div>
                    <span class="pill" style="font-size:.78rem;padding:4px 10px;border-radius:999px;background:#eef4fb;color:var(--brand-deep);"><?= esc($interviewStatusLabels[$interview->status] ?? ucfirst((string) $interview->status)) ?></span>
                </div>
                <table style="margin-top:10px;font-size:.9rem;">
                    <?php if ($ts): ?>
                    <tr><td style="padding:2px 14px 2px 0;color:var(--muted);">Date</td><td><?= esc(date('l, d F Y', $ts)) ?></td></tr>
                    <tr><td style="padding:2px 14px 2px 0;color:var(--muted);">Time</td><td><?= esc(date('g:i A', $ts)) ?></td></tr>
                    <?php endif; ?>
                    <tr><td style="padding:2px 14px 2px 0;color:var(--muted);">Duration</td><td><?= esc($durationDisplay) ?></td></tr>
                    <tr><td style="padding:2px 14px 2px 0;color:var(--muted);">Mode</td><td><?= esc($modeLabels[$interview->mode] ?? ucfirst((string) $interview->mode)) ?></td></tr>
                    <?php if (!empty($interview->location)): ?>
                    <tr><td style="padding:2px 14px 2px 0;color:var(--muted);">Venue / Link</td><td><?= esc($interview->location) ?></td></tr>
                    <?php endif; ?>
                    <?php if (!empty($interview->responded_at)): ?>
                    <tr><td style="padding:2px 14px 2px 0;color:var(--muted);">You responded</td><td><?= esc(date('d F Y, g:i A', strtotime((string) $interview->responded_at))) ?></td></tr>
                    <?php endif; ?>
                </table>
                <?php if (!empty($interview->notes)): ?>
                <div style="margin-top:10px;font-size:.92rem;line-height:1.6;background:#fdfcf8;border:1px solid #d9e2ee;border-radius:8px;padding:12px 14px;">
                    <b>Note from the employer:</b><br><?= nl2br(esc($interview->notes)) ?>
                </div>
                <?php endif; ?>
                <?php if ($interview->status === 'scheduled'): ?>
                <form method="post" action="<?= base_url('candidate/interviews/respond/' . $interview->id) ?>" style="display:flex;gap:8px;margin-top:12px;flex-wrap:wrap;">
                    <?= csrf_field() ?>
                    <button type="submit" name="decision" value="confirm" class="btn btn-primary btn-sm">Confirm Attendance</button>
                    <button type="submit" name="decision" value="decline" class="btn btn-outline btn-sm">Decline</button>
                </form>
                <?php elseif ($interview->status === 'cancelled'): ?>
                <p style="margin-top:10px;font-size:.9rem;color:var(--muted);">This interview was cancelled by the employer. If they wish to reschedule, they will send a new invitation.</p>
                <?php endif; ?>
            </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </section>

</div>
<?= $this->endSection() ?>
