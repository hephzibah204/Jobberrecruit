<?php

namespace App\Controllers;

use App\Models\EmployerModel;
use App\Models\InterviewModel;
use CodeIgniter\Exceptions\PageNotFoundException;

class InterviewController extends BaseController
{
    public function __construct()
    {
        helper(['form', 'url', 'text']);
    }

    /**
     * Public interview page. The 64-character token in the URL is the only
     * credential — candidates (including guest applicants) have no account
     * to sign in with. Every interview row carries a token from creation,
     * so a found token is always viewable.
     */
    public function view($token)
    {
        $interview = model(InterviewModel::class)->where('view_token', $token)->first();

        if (!$interview) {
            throw PageNotFoundException::forPageNotFound('This interview link is invalid or has expired.');
        }

        $employer = model(EmployerModel::class)->find($interview->employer_id);

        return view('interviews/view', [
            'interview' => $interview,
            'employer'  => $employer,
        ]);
    }

    /**
     * Record the candidate's response. One response only: once the status
     * leaves 'scheduled', the recorded answer stands and the form
     * disappears. A cancelled interview accepts no response at all.
     */
    public function respond($token)
    {
        $interview = model(InterviewModel::class)->where('view_token', $token)->first();

        if (!$interview) {
            throw PageNotFoundException::forPageNotFound('This interview link is invalid or has expired.');
        }

        if ($interview->status === 'cancelled') {
            return redirect()->to('interview/view/' . $token)->with('error', 'This interview has been cancelled by the employer.');
        }

        if ($interview->status !== 'scheduled') {
            return redirect()->to('interview/view/' . $token)->with('error', 'You have already responded to this interview invitation.');
        }

        $decision = $this->request->getPost('decision');
        if (!in_array($decision, ['confirm', 'decline'], true)) {
            return redirect()->to('interview/view/' . $token)->with('error', 'Please choose Confirm Attendance or Decline.');
        }

        model(InterviewModel::class)->update($interview->id, [
            'status'       => $decision === 'confirm' ? 'confirmed' : 'declined',
            'responded_at' => date('Y-m-d H:i:s'),
        ]);

        // Notify the employer of the response (Round 61). Best-effort:
        // a mail failure must never undo or obscure the recorded answer.
        try {
            $employer = model(EmployerModel::class)->find($interview->employer_id);
            $to = $employer->contact_email ?? null;
            if (!filter_var($to, FILTER_VALIDATE_EMAIL) && !empty($employer->user_id)) {
                $account = model(\App\Models\UserModel::class)->find($employer->user_id);
                $to = $account->email ?? null;
            }
            if ($employer && filter_var($to, FILTER_VALIDATE_EMAIL)) {
                $contactName = $employer->contact_name ?: $employer->company_name;
                $ts = strtotime($interview->scheduled_at);
                $duration = (int) $interview->duration_minutes;
                $modeLabels = ['in_person' => 'In Person', 'phone' => 'Phone Call', 'video' => 'Video Call'];
                (new \App\Services\EmailTemplateService())->send(
                    'interview_response_notification',
                    $to,
                    [
                        'user_name'          => $contactName,
                        'name'               => $contactName,
                        'first_name'         => explode(' ', $contactName)[0] ?? $contactName,
                        'full_name'          => $contactName,
                        'candidate_name'     => $interview->candidate_name,
                        'job_title'          => $interview->job_title,
                        'company_name'       => $employer->company_name,
                        'companyName'        => $employer->company_name,
                        'response'           => $decision === 'confirm' ? 'Confirmed' : 'Declined',
                        'interview_date'     => $ts ? date('l, d F Y', $ts) : '',
                        'interview_time'     => $ts ? date('g:i A', $ts) : '',
                        'interview_duration' => $duration >= 60 && $duration % 60 === 0
                            ? ($duration / 60) . ' hour' . ($duration === 60 ? '' : 's')
                            : $duration . ' minutes',
                        'interview_mode'     => $modeLabels[$interview->mode] ?? 'In Person',
                        'dashboardUrl'       => base_url('employer/interviews'),
                    ]
                );
            }
        } catch (\Throwable $e) {
            log_message('error', 'Interview response notification failed for interview ' . $interview->id . ': ' . $e->getMessage());
        }

        $message = $decision === 'confirm'
            ? 'Thank you — your attendance is confirmed. The employer can see your response on their dashboard. We look forward to speaking with you.'
            : 'You have declined this interview invitation. Thank you for letting the employer know.';

        return redirect()->to('interview/view/' . $token)->with('success', $message);
    }
}
