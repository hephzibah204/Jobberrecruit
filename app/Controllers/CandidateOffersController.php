<?php

namespace App\Controllers;

use App\Models\EmployerModel;
use App\Models\InterviewModel;
use App\Models\JobSeekerModel;
use App\Models\OfferLetterModel;

/**
 * Round 62: offers and interview invitations inside the candidate
 * dashboard. These act on the SAME offer_letters / interviews records
 * as the private email links (OfferController / InterviewController),
 * so whichever route the candidate answers through, the employer's
 * lists and the recorded response are identical — including the
 * Round 61 employer notification emails, which are sent from here too.
 */
class CandidateOffersController extends BaseController
{
    protected $auth;

    public function __construct()
    {
        $this->auth = service('auth');
        helper(['form', 'url', 'text']);
    }

    public function index()
    {
        $user = $this->auth->user();

        $candidate = model(JobSeekerModel::class)->where('user_id', $user->id)->first();
        if (!$candidate) {
            return redirect()->to('candidate/profile/edit')->with('error', 'Please complete your profile first.');
        }

        $email = (string) ($user->email ?? '');

        $offers = model(OfferLetterModel::class)->getForCandidate((int) $user->id, $email);
        $interviews = model(InterviewModel::class)->getForCandidate((int) $user->id, $email);

        $employers = [];
        $employerModel = model(EmployerModel::class);
        foreach (array_merge($offers, $interviews) as $record) {
            $employerId = (int) $record->employer_id;
            if ($employerId && !isset($employers[$employerId])) {
                $employers[$employerId] = $employerModel->find($employerId);
            }
        }

        return view('candidate/offers_interviews', [
            'title'     => 'Offers & Interviews',
            'user'      => $user,
            'candidate' => $candidate,
            'offers'    => $offers,
            'interviews' => $interviews,
            'employers' => $employers,
        ]);
    }

    /**
     * Record an offer response from the dashboard. Mirrors
     * OfferController::respond() (same status change, same timestamp,
     * same Round 61 employer notification).
     */
    /**
     * Round 63: download one of the candidate's offers as a PDF.
     * Ownership-checked exactly like the respond actions; the PDF comes
     * from the shared OfferLetterPdfService — identical to the email
     * attachment and the private-link download.
     */
    public function downloadOfferPdf($id)
    {
        $user       = $this->auth->user();
        $offerModel = model(OfferLetterModel::class);
        $offer      = $offerModel->find((int) $id);

        if (!$offer || $offer->status === 'draft'
            || !$offerModel->belongsToCandidate($offer, (int) $user->id, (string) ($user->email ?? ''))) {
            return redirect()->to('candidate/offers-interviews')->with('error', 'That offer letter could not be found.');
        }

        $employer = model(EmployerModel::class)->find($offer->employer_id);
        $pdfPath  = \App\Services\OfferLetterPdfService::generate($offer, $employer);

        if (!$pdfPath) {
            return redirect()->to('candidate/offers-interviews')->with('error', 'The PDF could not be generated just now. Please try again shortly.');
        }

        return $this->response->download($pdfPath, null)
            ->setFileName(\App\Services\OfferLetterPdfService::fileName($offer));
    }

    public function respondOffer($id)
    {
        $user = $this->auth->user();
        $offerModel = model(OfferLetterModel::class);
        $offer = $offerModel->find((int) $id);

        if (!$offer || $offer->status === 'draft'
            || !$offerModel->belongsToCandidate($offer, (int) $user->id, (string) ($user->email ?? ''))) {
            return redirect()->to('candidate/offers-interviews')->with('error', 'That offer could not be found.');
        }

        if ($offer->status !== 'sent') {
            return redirect()->to('candidate/offers-interviews')->with('error', 'You have already responded to this offer.');
        }

        $decision = $this->request->getPost('decision');
        if (!in_array($decision, ['accept', 'decline'], true)) {
            return redirect()->to('candidate/offers-interviews')->with('error', 'Please choose Accept or Decline.');
        }

        $offerModel->update($offer->id, [
            'status'       => $decision === 'accept' ? 'accepted' : 'declined',
            'responded_at' => date('Y-m-d H:i:s'),
        ]);

        $this->notifyEmployerOfOfferResponse($offer, $decision);

        $message = $decision === 'accept'
            ? 'Thank you — you have accepted this offer. The employer has been notified and will contact you with the next steps.'
            : 'You have declined this offer. The employer has been notified.';
        return redirect()->to('candidate/offers-interviews')->with('success', $message);
    }

    /**
     * Record an interview response from the dashboard. Mirrors
     * InterviewController::respond() (same status change, same
     * timestamp, same Round 61 employer notification).
     */
    public function respondInterview($id)
    {
        $user = $this->auth->user();
        $interviewModel = model(InterviewModel::class);
        $interview = $interviewModel->find((int) $id);

        if (!$interview
            || !$interviewModel->belongsToCandidate($interview, (int) $user->id, (string) ($user->email ?? ''))) {
            return redirect()->to('candidate/offers-interviews')->with('error', 'That interview could not be found.');
        }

        if ($interview->status === 'cancelled') {
            return redirect()->to('candidate/offers-interviews')->with('error', 'This interview has been cancelled by the employer.');
        }

        if ($interview->status !== 'scheduled') {
            return redirect()->to('candidate/offers-interviews')->with('error', 'You have already responded to this interview invitation.');
        }

        $decision = $this->request->getPost('decision');
        if (!in_array($decision, ['confirm', 'decline'], true)) {
            return redirect()->to('candidate/offers-interviews')->with('error', 'Please choose Confirm Attendance or Decline.');
        }

        $interviewModel->update($interview->id, [
            'status'       => $decision === 'confirm' ? 'confirmed' : 'declined',
            'responded_at' => date('Y-m-d H:i:s'),
        ]);

        $this->notifyEmployerOfInterviewResponse($interview, $decision);

        $message = $decision === 'confirm'
            ? 'Thank you — your attendance is confirmed. The employer has been notified.'
            : 'You have declined this interview invitation. The employer has been notified.';
        return redirect()->to('candidate/offers-interviews')->with('success', $message);
    }

    /** Round 61 notification, identical to OfferController's. */
    private function notifyEmployerOfOfferResponse($offer, string $decision): void
    {
        try {
            $employer = model(EmployerModel::class)->find($offer->employer_id);
            $to = $employer->contact_email ?? null;
            if (!filter_var($to, FILTER_VALIDATE_EMAIL) && !empty($employer->user_id)) {
                $account = model(\App\Models\UserModel::class)->find($employer->user_id);
                $to = $account->email ?? null;
            }
            if ($employer && filter_var($to, FILTER_VALIDATE_EMAIL)) {
                $contactName = $employer->contact_name ?: $employer->company_name;
                (new \App\Services\EmailTemplateService())->send(
                    'offer_response_notification',
                    $to,
                    [
                        'user_name'      => $contactName,
                        'name'           => $contactName,
                        'first_name'     => explode(' ', $contactName)[0] ?? $contactName,
                        'full_name'      => $contactName,
                        'candidate_name' => $offer->candidate_name,
                        'job_title'      => $offer->job_title,
                        'company_name'   => $employer->company_name,
                        'companyName'    => $employer->company_name,
                        'response'       => $decision === 'accept' ? 'Accepted' : 'Declined',
                        'dashboardUrl'   => base_url('employer/offers'),
                    ]
                );
            }
        } catch (\Throwable $e) {
            log_message('error', 'Offer response notification failed for offer ' . $offer->id . ': ' . $e->getMessage());
        }
    }

    /** Round 61 notification, identical to InterviewController's. */
    private function notifyEmployerOfInterviewResponse($interview, string $decision): void
    {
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
    }
}
