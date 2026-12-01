<?php

namespace App\Models;

use CodeIgniter\Model;
use App\Entities\Interview;

class InterviewModel extends Model
{
    protected $table            = 'interviews';
    protected $primaryKey       = 'id';
    protected $returnType       = Interview::class;
    protected $useTimestamps    = true;

    protected $allowedFields = [
        'employer_id',
        'job_id',
        'application_id',
        'candidate_name',
        'candidate_email',
        'job_title',
        'scheduled_at',
        'duration_minutes',
        'mode',
        'location',
        'notes',
        'view_token',
        'status',
        'responded_at',
        'reminder_sent_24h',
    ];

    /**
     * Round 62: every interview that belongs to a signed-in candidate —
     * either through one of their applications or because the invitation
     * was addressed to their account email (guest applications carry no
     * seeker link). Mirrors the aptitude-invitation matching.
     */
    public function getForCandidate(int $userId, string $email): array
    {
        $applicationIds = $this->candidateApplicationIds($userId);
        $email = strtolower(trim($email));

        $builder = $this->groupStart();
        if ($applicationIds !== []) {
            $builder->whereIn('application_id', $applicationIds);
        }
        if ($email !== '') {
            // utf8mb4_unicode_ci collation: equality is case-insensitive.
            $builder->orWhere('candidate_email', $email);
        }
        if ($applicationIds === [] && $email === '') {
            $builder->where('id', 0);
        }
        $builder->groupEnd();

        return $builder->orderBy('scheduled_at', 'DESC')->findAll();
    }

    public function belongsToCandidate(object $interview, int $userId, string $email): bool
    {
        $recipient = strtolower(trim((string) ($interview->candidate_email ?? '')));
        $email = strtolower(trim($email));
        if ($recipient !== '' && $email !== '' && $recipient === $email) {
            return true;
        }
        if (empty($interview->application_id)) {
            return false;
        }
        return in_array((int) $interview->application_id, $this->candidateApplicationIds($userId), true);
    }

    /** Interviews still awaiting the candidate's response (sidebar badge). */
    public function countPendingForCandidate(int $userId, string $email): int
    {
        return count(array_filter(
            $this->getForCandidate($userId, $email),
            static fn ($interview) => $interview->status === 'scheduled'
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
