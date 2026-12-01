<?php

namespace App\Services;

/**
 * Interview reminders (Round 61), modelled on WebinarReminderService:
 * one reminder email 24 hours before the interview, sent through the
 * Admin Email Templates system (template key: interview_reminder).
 *
 * An interview qualifies when it is still scheduled or confirmed, its
 * reminder has not been sent, and its start time falls inside the
 * 23–25 hour window ahead of the run — the same frame the webinar
 * reminders use, so an hourly cron pass sends exactly one reminder.
 */
class InterviewReminderService
{
    public function run(?\DateTimeInterface $now = null): int
    {
        $tz  = new \DateTimeZone(config('App')->appTimezone);
        $now ??= new \DateTimeImmutable('now', $tz);

        $windowStart = $now->modify('+23 hours')->format('Y-m-d H:i:s');
        $windowEnd   = $now->modify('+25 hours')->format('Y-m-d H:i:s');

        $interviewModel = new \App\Models\InterviewModel();
        $employerModel  = new \App\Models\EmployerModel();
        $mailer         = new EmailTemplateService();

        $due = $interviewModel
            ->whereIn('status', ['scheduled', 'confirmed'])
            ->where('reminder_sent_24h', 0)
            ->where('scheduled_at >=', $windowStart)
            ->where('scheduled_at <=', $windowEnd)
            ->findAll();

        $modeLabels = ['in_person' => 'In Person', 'phone' => 'Phone Call', 'video' => 'Video Call'];
        $sent = 0;

        foreach ($due as $interview) {
            if (!filter_var($interview->candidate_email, FILTER_VALIDATE_EMAIL)) {
                continue;
            }

            $employer = $employerModel->find($interview->employer_id);
            $ts       = strtotime($interview->scheduled_at);
            $duration = (int) $interview->duration_minutes;
            $firstName = explode(' ', $interview->candidate_name)[0] ?? $interview->candidate_name;

            $ok = $mailer->send(
                'interview_reminder',
                $interview->candidate_email,
                [
                    'user_name'          => $interview->candidate_name,
                    'name'               => $interview->candidate_name,
                    'first_name'         => $firstName,
                    'full_name'          => $interview->candidate_name,
                    'candidate_name'     => $interview->candidate_name,
                    'job_title'          => $interview->job_title,
                    'company_name'       => $employer->company_name ?? '',
                    'companyName'        => $employer->company_name ?? '',
                    'interview_date'     => $ts ? date('l, d F Y', $ts) : '',
                    'interview_time'     => $ts ? date('g:i A', $ts) : '',
                    'interview_duration' => $duration >= 60 && $duration % 60 === 0
                        ? ($duration / 60) . ' hour' . ($duration === 60 ? '' : 's')
                        : $duration . ' minutes',
                    'interview_mode'     => $modeLabels[$interview->mode] ?? 'In Person',
                    'interview_location' => $interview->location ?: 'To be confirmed by the employer',
                    'interviewUrl'       => base_url('interview/view/' . $interview->view_token),
                ]
            );

            if ($ok) {
                if (!$interviewModel->update($interview->id, ['reminder_sent_24h' => 1])) {
                    throw new \RuntimeException('Interview reminder status could not be saved.');
                }
                $sent++;
            }
        }

        return $sent;
    }
}
