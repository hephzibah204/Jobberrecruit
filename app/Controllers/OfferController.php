<?php

namespace App\Controllers;

use App\Models\EmployerModel;
use App\Models\OfferLetterModel;
use CodeIgniter\Exceptions\PageNotFoundException;

class OfferController extends BaseController
{
    public function __construct()
    {
        helper(['form', 'url', 'text']);
    }

    /**
     * Public offer page. The 64-character token in the URL is the only
     * credential — candidates (including guest applicants) have no account
     * to sign in with. Draft offers are never exposed here.
     */
    public function view($token)
    {
        $offer = model(OfferLetterModel::class)->where('view_token', $token)->first();

        if (!$offer || $offer->status === 'draft') {
            throw PageNotFoundException::forPageNotFound('This offer link is invalid or has expired.');
        }

        $employer = model(EmployerModel::class)->find($offer->employer_id);

        return view('offers/view', [
            'offer'    => $offer,
            'employer' => $employer,
        ]);
    }

    /**
     * Round 63: download this offer as a PDF from the private link.
     * Same token credential as the page itself; the PDF comes from the
     * shared OfferLetterPdfService, identical to the email attachment
     * and the dashboard download.
     */
    public function pdf($token)
    {
        $offer = model(OfferLetterModel::class)->where('view_token', $token)->first();

        if (!$offer || $offer->status === 'draft') {
            throw PageNotFoundException::forPageNotFound('This offer link is invalid or has expired.');
        }

        $employer = model(EmployerModel::class)->find($offer->employer_id);
        $pdfPath  = \App\Services\OfferLetterPdfService::generate($offer, $employer);

        if (!$pdfPath) {
            return redirect()->to('offer/view/' . $token)->with('error', 'The PDF could not be generated just now. Please try again shortly.');
        }

        return $this->response->download($pdfPath, null)
            ->setFileName(\App\Services\OfferLetterPdfService::fileName($offer));
    }

    /**
     * Record the candidate's response. One response only: once the status
     * leaves 'sent', the recorded answer stands and the form disappears.
     */
    public function respond($token)
    {
        $offer = model(OfferLetterModel::class)->where('view_token', $token)->first();

        if (!$offer || $offer->status === 'draft') {
            throw PageNotFoundException::forPageNotFound('This offer link is invalid or has expired.');
        }

        if ($offer->status !== 'sent') {
            return redirect()->to('offer/view/' . $token)->with('error', 'You have already responded to this offer.');
        }

        $decision = $this->request->getPost('decision');
        if (!in_array($decision, ['accept', 'decline'], true)) {
            return redirect()->to('offer/view/' . $token)->with('error', 'Please choose Accept or Decline.');
        }

        model(OfferLetterModel::class)->update($offer->id, [
            'status'       => $decision === 'accept' ? 'accepted' : 'declined',
            'responded_at' => date('Y-m-d H:i:s'),
        ]);

        // Notify the employer of the response (Round 61). Best-effort:
        // a mail failure must never undo or obscure the recorded answer.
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

        $message = $decision === 'accept'
            ? 'Thank you — you have accepted this offer. The employer can see your response on their dashboard and will contact you with the next steps.'
            : 'You have declined this offer. Thank you for letting the employer know.';

        return redirect()->to('offer/view/' . $token)->with('success', $message);
    }
}
