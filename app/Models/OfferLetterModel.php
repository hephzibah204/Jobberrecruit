<?php

namespace App\Models;

use CodeIgniter\Model;
use App\Entities\OfferLetter;

class OfferLetterModel extends Model
{
    protected $table            = 'offer_letters';
    protected $primaryKey       = 'id';
    protected $returnType       = OfferLetter::class;
    protected $useTimestamps    = true;

    protected $allowedFields = [
        'employer_id',
        'job_id',
        'application_id',
        'candidate_name',
        'candidate_email',
        'job_title',
        'salary',
        'currency',
        'employment_type',
        'start_date',
        'probation_months',
        'letter_body',
        'view_token',
        'status',
        'sent_at',
        'responded_at',
    ];

    /**
     * Round 62: every non-draft offer that belongs to a signed-in
     * candidate — either through one of their applications or because
     * the offer was addressed to their account email (guest applications
     * carry no seeker link). Mirrors the aptitude-invitation matching.
     */
    public function getForCandidate(int $userId, string $email): array
    {
        $applicationIds = $this->candidateApplicationIds($userId);
        $email = strtolower(trim($email));

        $builder = $this->where('status !=', 'draft')->groupStart();
        if ($applicationIds !== []) {
            $builder->whereIn('application_id', $applicationIds);
        }
        if ($email !== '') {
            // email_templates/jobs use utf8mb4_unicode_ci: the equality
            // comparison is case-insensitive under that collation.
            $builder->orWhere('candidate_email', $email);
        }
        if ($applicationIds === [] && $email === '') {
            $builder->where('id', 0);
        }
        $builder->groupEnd();

        return $builder->orderBy('created_at', 'DESC')->findAll();
    }

    public function belongsToCandidate(object $offer, int $userId, string $email): bool
    {
        $recipient = strtolower(trim((string) ($offer->candidate_email ?? '')));
        $email = strtolower(trim($email));
        if ($recipient !== '' && $email !== '' && $recipient === $email) {
            return true;
        }
        if (empty($offer->application_id)) {
            return false;
        }
        return in_array((int) $offer->application_id, $this->candidateApplicationIds($userId), true);
    }

    /** Offers still awaiting the candidate's response (sidebar badge). */
    public function countPendingForCandidate(int $userId, string $email): int
    {
        return count(array_filter(
            $this->getForCandidate($userId, $email),
            static fn ($offer) => $offer->status === 'sent'
        ));
    }

    /** Application ids owned by the candidate's seeker profile. */
    private function candidateApplicationIds(int $userId): array
    {
        $seeker = $this->db->table('job_seekers')->select('id')->where('user_id', $userId)->get()->getRow();
        if (!$seeker) {
            return [];
        }
        $rows = $this->db->table('job_applications')->select('id')->where('job_seeker_id', $seeker->id)->get()->getResult();
        return array_map(static fn ($row) => (int) $row->id, $rows);
    }
}
