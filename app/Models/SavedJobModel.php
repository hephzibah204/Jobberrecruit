<?php

namespace App\Models;

use CodeIgniter\Model;

class SavedJobModel extends Model
{
    protected $table            = 'saved_jobs';
    protected $primaryKey       = 'id';
    protected $returnType       = 'array';
    protected $useAutoIncrement = true;

    protected $allowedFields = [
        'user_id',
        'job_id',
        'created_at'
    ];

    protected $useTimestamps = false; // we manually set created_at

    /**
     * Save a job for the user
     */
    public function saveJob(int $userId, int $jobId): bool
    {
        // Prevent duplicate saves
        if ($this->isSaved($userId, $jobId)) {
            return true;
        }

        return $this->insert([
            'user_id'    => $userId,
            'job_id'     => $jobId,
            'created_at' => date('Y-m-d H:i:s')
        ]);
    }

    /**
     * Check if a job is already saved
     */
    public function isSaved(int $userId, int $jobId): bool
    {
        return $this->where([
            'user_id' => $userId,
            'job_id'  => $jobId
        ])->countAllResults() > 0;
    }

    /**
     * Remove a saved job
     */
    public function removeJob(int $userId, int $jobId): bool
    {
        return $this->where([
            'user_id' => $userId,
            'job_id'  => $jobId
        ])->delete();
    }

    /**
     * Get all saved jobs for a user
     */
    public function getSavedJobs(int $userId)
    {
        return $this->where('user_id', $userId)
            ->orderBy('created_at', 'DESC')
            ->findAll();
    }

    /**
     * Count saved jobs
     */
    public function countSavedJobs(int $userId): int
    {
        return $this->where('user_id', $userId)->countAllResults();
    }

    /**
     * The one definition of a displayable saved job, shared by the
     * sidebar badge and the Saved Jobs page so the two can never
     * disagree (Round 58): the job still exists and is open.
     */
    public function countDisplayableSavedJobs(int $userId): int
    {
        return (int) $this->builder()
            ->join('jobs', 'jobs.id = saved_jobs.job_id', 'inner')
            ->where('saved_jobs.user_id', $userId)
            ->where('jobs.status', 'open')
            ->countAllResults();
    }

    /**
     * Saved records whose job is closed or has been deleted, with the
     * job title when the job row still exists, so the Saved Jobs page
     * can say what became unavailable instead of showing the plain
     * nothing-saved state while a stale record exists (Round 58).
     */
    public function getUnavailableSavedJobs(int $userId): array
    {
        return $this->builder()
            ->select('saved_jobs.job_id, saved_jobs.created_at, jobs.title AS job_title, jobs.status AS job_status')
            ->join('jobs', 'jobs.id = saved_jobs.job_id', 'left')
            ->where('saved_jobs.user_id', $userId)
            ->groupStart()
                ->where('jobs.id IS NULL', null, false)
                ->orWhere('jobs.status !=', 'open')
            ->groupEnd()
            ->orderBy('saved_jobs.created_at', 'DESC')
            ->get()->getResult();
    }
}
