<?php

namespace App\Controllers;

use App\Controllers\BaseController;
use App\Libraries\Totp;
use App\Models\Admin2faModel;
use App\Models\AdminModel;
use App\Models\AuditLogModel;
use App\Models\BlogModel;
use App\Models\CountryModel;
use App\Models\EmployerIndustryModel;
use App\Models\EmployerModel;
use App\Models\IndustryModel;
use App\Models\JobApplicationModel;
use App\Models\JobCategoryModel;
use App\Models\JobClickModel;
use App\Models\JobModel;
use App\Models\JobSeekerModel;
use App\Models\StateModel;
use App\Models\SubscriptionPlanModel;
use App\Models\TestimonialModel;
use App\Models\UserModel;
use App\Models\PlanBundleModel;
use App\Models\PlanModel;
use App\Models\EmployerDocumentModel;
use App\Models\UserSubscriptionModel;
use App\Models\JobNotificationModel;
use App\Services\DatabaseBackupService;
use CodeIgniter\HTTP\ResponseInterface;
use CodeIgniter\I18n\Time;
use CodeIgniter\Shield\Exceptions\ValidationException;
use PaystackService;

class AdminController extends BaseController
{
    protected $auth;
    protected $config;
    protected $users;            // App\Models\UserModel
    protected $userProvider;     // Shield user provider (model)
    protected $userModel;        // Shield UserModel alias
    protected $session;
    protected $jobSeekerModel;
    protected $employerModel;
    protected $jobModel;
    protected $jobApplicationModel;
    protected $subscriptionModel;
    protected $adminModel;
    protected $admin;
    protected $employerIndustryModel;
    protected $industryModel;
    protected $countryModel;
    protected $stateModel;
    protected $categoryModel;

    public function __construct()
    {
        helper(['auth', 'text', 'form', 'url', 'env', 'date', 'image']);

        $this->auth           = service('auth');
        $this->config         = config('Auth');
        // $this->users          = model(UserModel::class);
        $this->userProvider   = model(setting('Auth.userProvider'));
        // $this->userModel      = model(ShieldUserModel::class);
        $this->session        = service('session');
        $this->jobSeekerModel = model(JobSeekerModel::class);
        $this->employerModel  = model(EmployerModel::class);
        $this->jobModel             = new JobModel();
        $this->jobApplicationModel  = new JobApplicationModel();
        $this->subscriptionModel    = new UserSubscriptionModel();
        $this->adminModel       = model(AdminModel::class);
        $this->employerIndustryModel = new EmployerIndustryModel();
        $this->industryModel         = new IndustryModel();
        $this->categoryModel             = new JobCategoryModel();

        $this->countryModel = new CountryModel();
        $this->stateModel = new StateModel();


        if ($this->auth->user()) {
            $this->admin = $this->adminModel->where('user_id', $this->auth->user()->id)->first();
        }
    }

    /**
     * Record an admin action in the audit log (see admin/audit-logs).
     * AuditLogModel::log() does not swallow database errors, so failures
     * are caught here: audit logging must never break the action itself.
     */
    private function auditLog(string $action, ?string $resource = null, ?int $resourceId = null, $details = null): void
    {
        try {
            model(AuditLogModel::class)->log($action, $resource, $resourceId, $details);
        } catch (\Throwable $e) {
            log_message('error', 'Audit log failed: ' . $e->getMessage());
        }
    }

    public function login()
    {
        if ($this->request->getMethod() === 'POST') {
            try {
                $email = trim((string) $this->request->getPost('email'));
                $password = (string) $this->request->getPost('password');

                // 1) Hard reset any previous session
                if ($this->auth->loggedIn()) {
                    $this->auth->logout();
                }
                session()->regenerate(true);

                // 2) Resolve user & identity from DB
                $db = db_connect();
                $identity = $db->table('auth_identities')
                    ->select('user_id, secret2')
                    ->where('type', 'email_password')
                    ->where('secret', $email)
                    ->get()
                    ->getRow();

                $userModel = model(UserModel::class);
                $user = $identity ? $userModel->find((int) $identity->user_id) : null;

                if (!$identity || !$user) {
                    return $this->response->setJSON([
                        'success' => false,
                        'message' => 'Invalid administrator credentials.'
                    ])->setStatusCode(401);
                }

                // 3) Verify password
                if (!service('passwords')->verify($password, (string) $identity->secret2)) {
                    return $this->response->setJSON([
                        'success' => false,
                        'message' => 'Invalid administrator credentials.'
                    ])->setStatusCode(401);
                }

                // 4) Ensure admin user_type
                if ($user->user_type !== 'admin') {
                    return $this->response->setJSON([
                        'success' => false,
                        'message' => 'Unauthorized access: administrator permissions required.'
                    ])->setStatusCode(403);
                }

                // 5) Log in admin
                $this->auth->remember(true)->login($user);

                $redirect = session()->get('admin_redirect') ?? base_url('admin/dashboard');
                session()->remove('admin_redirect');

                return $this->response->setJSON([
                    'success'  => true,
                    'message'  => 'Welcome back!',
                    'redirect' => $redirect
                ]);
            } catch (\Throwable $e) {
                return $this->response->setJSON([
                    'success' => false,
                    'message' => 'Authentication error: ' . $e->getMessage()
                ])->setStatusCode(500);
            }
        }

        // Already logged in admin? Resume
        if (auth()->loggedIn() && auth()->user()->user_type === 'admin') {
            return redirect()->to(
                session()->get('admin_redirect') ?? base_url('admin/dashboard')
            );
        }

        $data = [
            'title' => 'Login'
        ];
        return view('admin/login', $data);
    }

    public function logout()
    {
        session()->destroy();
        return redirect()->to('/admin/login');
    }

    public function index()
    {

        if ($this->auth->user()->user_type !== 'admin') {
            return redirect()->to('/');
        }
        helper('date');

        $currentYear  = (int) date('Y');
        $previousYear = $currentYear - 1;

        $currentStats  = $this->jobSeekerModel->countByYearAndGender($currentYear);
        $previousStats = $this->jobSeekerModel->countByYearAndGender($previousYear);

        $genderStats = $this->jobSeekerModel->countByGender();

        $maleCount = 0;
        $femaleCount = 0;

        foreach ($genderStats as $row) {
            if (strtolower((string) ($row->gender ?? '')) === 'male') {
                $maleCount = (int) $row->total;
            }
            if (strtolower((string) ($row->gender ?? '')) === 'female') {
                $femaleCount = (int) $row->total;
            }
        }

        $current  = $this->normalizeGenderStats($currentStats);
        $previous = $this->normalizeGenderStats($previousStats);

        /* Growth calculation */
        $genderGrowth = [];

        foreach ($current as $gender => $count) {
            $prev = $previous[$gender];

            $growth = 0;
            if ($prev > 0) {
                $growth = (($count - $prev) / $prev) * 100;
            }

            $genderGrowth[$gender] = [
                'current'  => $count,
                'previous' => $prev,
                'growth'   => round($growth, 2)
            ];
        }

        $applicationStats = $this->jobApplicationModel->countByStatus();

        /* Normalize statuses */
        $statuses = [
            'pending'      => 0,
            'hired'        => 0,
            'shortlisted'  => 0,
            'rejected'     => 0,
            'reviewed'     => 0,
        ];

        $totalApplications = 0;

        foreach ($applicationStats as $row) {
            $key = strtolower($row->status);
            if (array_key_exists($key, $statuses)) {
                $statuses[$key] = (int) $row->total;
                $totalApplications += (int) $row->total;
            }
        }

        /* Calculate percentages */
        $percentages = [];
        foreach ($statuses as $key => $count) {
            $percentages[$key] = $totalApplications > 0
                ? round(($count / $totalApplications) * 100)
                : 0;
        }

        $year = date('Y');

        $stats = $this->jobApplicationModel->performanceStats($year);

        $months = array_fill(1, 12, 0);

        $daily   = $months;
        $weekly  = $months;
        $monthly = $months;

        foreach ($stats['daily'] as $row) {
            $daily[(int)$row->m] = (int)$row->total;
        }
        foreach ($stats['weekly'] as $row) {
            $weekly[(int)$row->m] = (int)$row->total;
        }
        foreach ($stats['monthly'] as $row) {
            $monthly[(int)$row->m] = (int)$row->total;
        }

        // Items awaiting an admin decision, surfaced as the "Needs attention" queue
        $db = \Config\Database::connect();
        $docSubmittedSql = '(EXISTS (SELECT 1 FROM employer_documents WHERE employer_documents.employer_id = employers.id) OR (employers.verification_doc IS NOT NULL AND employers.verification_doc != "") OR (employers.verification_documents IS NOT NULL AND employers.verification_documents != "" AND employers.verification_documents != "[]"))';
        $pendingEmployersCount = (int) $db->table('employers')
            ->where('verification_status', 'pending')
            ->where($docSubmittedSql, null, false)
            ->countAllResults();
        $pendingJobsCount = (int) $this->jobModel->where('admin_status', 'pending')->countAllResults();

        $attention = [
            'jobs' => [
                'label' => 'Jobs awaiting approval',
                'count' => $pendingJobsCount,
                'url'   => base_url('admin/jobs?status=pending_approval'),
                'icon'  => 'ti-briefcase',
            ],
            'employers' => [
                'label' => 'Employers awaiting verification',
                'count' => $pendingEmployersCount,
                'url'   => base_url('admin/employers?status=pending'),
                'icon'  => 'ti-building',
            ],
            'reports' => [
                'label' => 'Job reports to resolve',
                'count' => (int) $db->table('job_reports')->where('status', 'pending')->countAllResults(),
                'url'   => base_url('admin/reports'),
                'icon'  => 'ti-flag',
            ],
            'cv_reviews' => [
                'label' => 'CV reviews in queue',
                'count' => (int) $db->table('cv_reviews')->where('status', 'pending')->countAllResults(),
                'url'   => base_url('admin/cv-reviews'),
                'icon'  => 'ti-file-text',
            ],
            'testimonials' => [
                'label' => 'Testimonials to moderate',
                'count' => (int) $db->table('testimonials')->where('status', 'pending')->countAllResults(),
                'url'   => base_url('admin/testimonials'),
                'icon'  => 'ti-message-star',
            ],
        ];

        $data = [
            'title' => 'Dashboard',
            'user' => $this->auth->user(),
            'admin' => $this->admin,
            'attention' => $attention,
            'totalEmployers'    => $this->employerModel->countAllResults(),
            'totalCandidates'   => $this->jobSeekerModel->countAllResults(),
            'totalJobs'         => $this->jobModel->countAllResults(),
            'totalApplications' => $this->jobApplicationModel->countAllResults(),
            'activeSubscribers' => (int) $db->table('newsletter_subscribers')->where('is_active', 1)->countAllResults(),
            'topEmployers'  => $this->employerModel->getTopEmployers(5),
            'maleCandidates' => $maleCount,
            'femaleCandidates' => $femaleCount,
            'candidateChart' => [
                'labels' => ['Male', 'Female', 'Not specified'],
                'series' => [$maleCount, $femaleCount, max(0, (int) $this->jobSeekerModel->countAllResults() - $maleCount - $femaleCount)],
            ],
            'candidateYoYByGender' => $genderGrowth,
            'topJobPositions' => $this->jobModel->getTopJobPositions(5),
            'applications' => [
                'total'       => $totalApplications,
                'counts'      => $statuses,
                'percentages' => $percentages,
            ],
            'lastCandidates' => $this->jobSeekerModel->getLastCandidates(5),
            'recentJobs' => $this->jobModel->getRecentJobs(10),
            'employeePerformance' => [
                'daily'   => array_values($daily),
                'weekly'  => array_values($weekly),
                'monthly' => array_values($monthly),
            ],
            'userGrowth' => (function() use ($year) {
                $db = db_connect();
                $userStats = $db->table('users')
                    ->select('MONTH(created_at) AS month, user_type, COUNT(id) AS total')
                    ->where('YEAR(created_at)', $year)
                    ->groupBy('MONTH(created_at), user_type')
                    ->get()->getResultArray();

                $monthlyCandidates = array_fill(1, 12, 0);
                $monthlyEmployers = array_fill(1, 12, 0);
                foreach ($userStats as $row) {
                    $m = (int)$row['month'];
                    if (($row['user_type'] ?? '') === 'candidate') {
                        $monthlyCandidates[$m] = (int)$row['total'];
                    } elseif (($row['user_type'] ?? '') === 'employer') {
                        $monthlyEmployers[$m] = (int)$row['total'];
                    }
                }
                return [
                    'candidates' => array_values($monthlyCandidates),
                    'employers'  => array_values($monthlyEmployers),
                ];
            })(),
            'transactionGrowth' => (function() use ($year) {
                $db = db_connect();
                $paymentStats = $db->table('payments')
                    ->select('MONTH(created_at) AS month, SUM(amount_paid) AS total')
                    ->where('YEAR(created_at)', $year)
                    ->where('status', 'paid')
                    ->groupBy('MONTH(created_at)')
                    ->get()->getResultArray();

                $monthlyTransactions = array_fill(1, 12, 0);
                foreach ($paymentStats as $row) {
                    $monthlyTransactions[(int)$row['month']] = (float)$row['total'];
                }
                return array_values($monthlyTransactions);
            })(),
        ];
        return view('admin/dashboard', $data);
    }

    /**
     * Global admin search (header search bar) — returns grouped JSON results.
     */
    public function globalSearch()
    {
        $q = trim((string) $this->request->getGet('q'));
        if (mb_strlen($q) < 2) {
            return $this->response->setJSON(['results' => []]);
        }

        $db = \Config\Database::connect();

        $jobs = $db->table('jobs')
            ->select('jobs.id, jobs.title, jobs.status, employers.company_name')
            ->join('employers', 'employers.id = jobs.employer_id', 'left')
            ->like('jobs.title', $q)
            ->orderBy('jobs.created_at', 'DESC')
            ->get(5)->getResult();

        $candidates = $db->table('job_seekers')
            ->select("job_seekers.id, job_seekers.full_name, ai.secret AS email")
            ->join("auth_identities ai", "ai.user_id = job_seekers.user_id AND ai.type = 'email_password'", 'left')
            ->groupStart()->like('job_seekers.full_name', $q)->orLike('ai.secret', $q)->groupEnd()
            ->orderBy('job_seekers.id', 'DESC')
            ->get(5)->getResult();

        $employers = $db->table('employers')
            ->select("employers.id, employers.company_name, ai.secret AS email")
            ->join("auth_identities ai", "ai.user_id = employers.user_id AND ai.type = 'email_password'", 'left')
            ->groupStart()->like('employers.company_name', $q)->orLike('ai.secret', $q)->groupEnd()
            ->orderBy('employers.id', 'DESC')
            ->get(5)->getResult();

        $results = [];
        foreach ($jobs as $j) {
            $results[] = [
                'group' => 'Jobs',
                'label' => $j->title,
                'sub'   => trim(($j->company_name ?? '') . ($j->status ? " · {$j->status}" : '')),
                'url'   => base_url('admin/jobs/view/' . $j->id),
            ];
        }
        foreach ($candidates as $c) {
            $results[] = [
                'group' => 'Candidates',
                'label' => $c->full_name ?: ($c->email ?? 'Candidate #' . $c->id),
                'sub'   => $c->email ?? '',
                'url'   => base_url('admin/candidates/view/' . $c->id),
            ];
        }
        foreach ($employers as $e) {
            $results[] = [
                'group' => 'Employers',
                'label' => $e->company_name ?: ($e->email ?? 'Employer #' . $e->id),
                'sub'   => $e->email ?? '',
                'url'   => base_url('admin/employers/view/' . $e->id),
            ];
        }

        return $this->response->setJSON(['results' => $results]);
    }

    public function profile()
    {
        return view('admin/profile', [
            'title' => 'My Profile',
            'user'  => $this->auth->user(),
            'admin' => $this->admin, // your current admin entity
        ]);
    }

    public function updateProfile()
    {
        if (! $this->request->isAJAX()) {
            return $this->response->setStatusCode(403);
        }

        $rules = [
            'full_name' => 'required|min_length[3]|max_length[100]',
        ];

        if (! $this->validate($rules)) {
            return $this->response->setJSON([
                'success' => false,
                'message' => 'Validation failed',
                'errors'  => $this->validator->getErrors()
            ]);
        }

        $adminModel = model(AdminModel::class);
        $updated = $adminModel->update($this->admin->id, [
            'full_name' => trim($this->request->getPost('full_name')),
        ]);

        if ($updated) {
            // Refresh session admin data
            $this->admin = $adminModel->find($this->admin->id);
            $this->auth->getAuthenticator()->getSession()->set('admin', $this->admin);

            return $this->response->setJSON([
                'success' => true,
                'message' => 'Profile updated successfully!'
            ]);
        }

        return $this->response->setJSON([
            'success' => false,
            'message' => 'Failed to update profile'
        ]);
    }

    public function changePassword()
    {
        if (! $this->request->isAJAX()) {
            return $this->response->setStatusCode(403);
        }

        $rules = [
            'current_password' => 'required',
            'new_password'     => 'required|min_length[8]|strong_password',
            'confirm_password' => 'required|matches[new_password]',
        ];

        if (! $this->validate($rules)) {
            return $this->response->setJSON([
                'success' => false,
                'message' => 'Validation failed',
                'errors'  => $this->validator->getErrors()
            ]);
        }

        $user = $this->auth->user();

        // Verify current password using Shield
        if (! $this->auth->getAuthenticator()->check([
            'password' => $this->request->getPost('current_password')
        ])) {
            return $this->response->setJSON([
                'success' => false,
                'message' => 'Current password is incorrect'
            ]);
        }

        // Update password via Shield
        $user->fill(['password' => $this->request->getPost('new_password')]);
        $userModel = model(UserModel::class);
        $saved = $userModel->save($user);

        if ($saved) {
            return $this->response->setJSON([
                'success' => true,
                'message' => 'Password changed successfully!'
            ]);
        }

        return $this->response->setJSON([
            'success' => false,
            'message' => 'Failed to change password'
        ]);
    }

    // Candidates
    public function candidates()
    {
        $filters = [
            'keyword'             => $this->request->getGet('keyword'),
            'state_id'            => $this->request->getGet('state') ?? $this->request->getGet('state_id'),
            'employment_type'     => $this->request->getGet('employment_type') ?? $this->request->getGet('job_type'),
            'experience_years'    => $this->request->getGet('experience') ?? $this->request->getGet('experience_years'),
            'job_title'           => $this->request->getGet('job_title'),
            'availability'        => $this->request->getGet('availability'),
            'education_level'     => $this->request->getGet('education_level'),
            'resume_status'       => $this->request->getGet('resume_status') ?? 'all',
            'verification_status' => $this->request->getGet('verification_status') ?? $this->request->getGet('status') ?? 'all',
            'visibility'          => $this->request->getGet('visibility') ?? 'all',
            'sort'                => $this->request->getGet('sort') ?? 'newest',
        ];

        $candidates = $this->jobSeekerModel->getCandidates($filters, 20, true);
        $candidateStats = $this->jobSeekerModel->getCandidateStats();
        $states = $this->stateModel->orderBy('name', 'ASC')->findAll();

        $data = [
            'title'               => 'Candidate Management',
            'user'                => $this->auth->user(),
            'admin'               => $this->admin,
            'candidates'          => $candidates,
            'pager'               => $this->jobSeekerModel->pager,
            'total'               => $this->jobSeekerModel->pager->getTotal(),
            'candidateStats'      => $candidateStats,
            'states'              => $states,
            'filters'             => $filters,
            'jobTitleCounts'      => $this->jobSeekerModel->countByJobTitle(),
            'availabilityCounts'  => $this->jobSeekerModel->countByAvailability(),
            'jobTypeCounts'       => $this->jobSeekerModel->countByEmploymentType(),
            'educationCounts'     => $this->jobSeekerModel->countByEducation(),
        ];

        if ($this->request->isAJAX()) {
            return view('admin/partials/candidates_results', [
                'candidates' => $candidates,
                'pager'      => $this->jobSeekerModel->pager,
                'filters'    => $filters,
            ]);
        }

        return view('admin/candidates', $data);
    }

    public function filterCandidates()
    {
        return $this->candidates();
    }

    /**
     * Toggle candidate verification status
     */
    public function toggleCandidateVerification($id)
    {
        if (!$this->request->isAJAX()) {
            return $this->response->setStatusCode(405)->setJSON(['success' => false, 'message' => 'Method not allowed']);
        }

        $candidate = $this->jobSeekerModel->find($id);
        if (!$candidate) {
            return $this->response->setJSON(['success' => false, 'message' => 'Candidate not found']);
        }

        $newStatus = empty($candidate->is_verified) ? 1 : 0;
        $this->jobSeekerModel->update($id, ['is_verified' => $newStatus]);

        return $this->response->setJSON([
            'success'     => true,
            'is_verified' => $newStatus,
            'message'     => $newStatus ? 'Candidate verified successfully' : 'Candidate unverified'
        ]);
    }

    // Single Candidate
    public function viewCandidate(int $id)
    {
        $candidate = $this->jobSeekerModel
            ->select('
                job_seekers.*,
                auth_identities.secret as email,
                states.name AS state_name,
                users.username,
                users.active as user_active
            ')
            ->join('users', 'users.id = job_seekers.user_id', 'left')
            ->join('states', 'states.id = job_seekers.state_id', 'left')
            ->join('auth_identities', 'auth_identities.user_id = job_seekers.user_id AND auth_identities.type = "email_password"', 'left')
            ->where('job_seekers.id', $id)
            ->first();

        if (!$candidate) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound('Candidate not found');
        }

        // Industries
        $industries = model('JobSeekerIndustryModel')
            ->select('industries.name')
            ->join('industries', 'industries.id = job_seeker_industries.industry_id')
            ->where('job_seeker_id', $id)
            ->findAll();

        // Applications
        $db = \Config\Database::connect();
        $applications = [];
        if ($db->tableExists('job_applications')) {
            $applications = $db->table('job_applications')
                ->select('job_applications.*, jobs.title as job_title, employers.company_name')
                ->join('jobs', 'jobs.id = job_applications.job_id', 'left')
                ->join('employers', 'employers.id = jobs.employer_id', 'left')
                ->where('job_applications.job_seeker_id', $id)
                ->orderBy('job_applications.created_at', 'DESC')
                ->get()
                ->getResultArray();
        }

        // Course enrollments
        $courses = [];
        if ($db->tableExists('course_enrollments')) {
            $courses = $db->table('course_enrollments')
                ->select('course_enrollments.*, courses.title as course_title')
                ->join('courses', 'courses.id = course_enrollments.course_id', 'left')
                ->where('course_enrollments.user_id', $candidate->user_id)
                ->orderBy('course_enrollments.created_at', 'DESC')
                ->get()
                ->getResultArray();
        }

        return view('admin/candidate', [
            'title'        => $candidate->full_name,
            'user'         => $this->auth->user(),
            'admin'        => $this->admin,
            'candidate'    => $candidate,
            'industries'   => $industries,
            'applications' => $applications,
            'courses'      => $courses,
        ]);
    }

    public function shortlistCandidate($id)
    {
        model('CandidateShortlistModel')->insert([
            'admin_id'      => $this->auth->user()->id,
            'job_seeker_id' => $id
        ]);

        return $this->response->setJSON(['success' => true]);
    }

    public function downloadCv($id)
    {
        $candidate = $this->jobSeekerModel->find($id);
        if (!$candidate || empty($candidate->resume)) {
            return redirect()->back()->with('error', 'Resume not available for this candidate');
        }

        $path = FCPATH . ltrim($candidate->resume, '/');
        if (file_exists($path)) {
            return $this->response->download($path, null);
        }

        if (str_starts_with($candidate->resume, 'http://') || str_starts_with($candidate->resume, 'https://')) {
            return redirect()->to($candidate->resume);
        }

        return redirect()->back()->with('error', 'Resume file not found');
    }

    // Employers
    public function employers()
    {
        $employerModel = model(\App\Models\EmployerModel::class);
        $search = $this->request->getGet('q');
        $search = is_string($search) ? mb_substr(trim($search), 0, 200) : '';
        $industries = $this->request->getGet('industries');
        $industries = is_array($industries) ? array_values(array_filter(array_map('intval', array_filter($industries, 'is_scalar')), static fn ($id) => $id > 0)) : [];
        $verificationStatus = $this->request->getGet('status') ?? 'all';
        $docSubmittedSql = '(EXISTS (SELECT 1 FROM employer_documents WHERE employer_documents.employer_id = employers.id) OR (employers.verification_doc IS NOT NULL AND employers.verification_doc != "") OR (employers.verification_documents IS NOT NULL AND employers.verification_documents != "" AND employers.verification_documents != "[]"))';

        // Build query with filters
        $builder = $employerModel
            ->select([
                'employers.*',
                'MAX(states.name) AS state_name',
                'COALESCE(MAX(CAST(auth_identities.secret AS CHAR)), MAX(CAST(employers.contact_email AS CHAR))) AS email',
                'MAX(users.username) AS username',
                'GROUP_CONCAT(DISTINCT industries.name SEPARATOR ", ") AS industries',
                'COUNT(DISTINCT jobs.id) AS total_jobs',
                'COUNT(DISTINCT employer_documents.id) AS submitted_docs_count'
            ])
            ->join('users', 'users.id = employers.user_id', 'left')
            ->join('auth_identities', 'auth_identities.user_id = employers.user_id AND auth_identities.type = "email_password"', 'left')
            ->join('states', 'states.id = employers.state_id', 'left')
            ->join('employer_industries', 'employer_industries.employer_id = employers.id', 'left')
            ->join('industries', 'industries.id = employer_industries.industry_id', 'left')
            ->join('jobs', 'jobs.employer_id = employers.id', 'left')
            ->join('employer_documents', 'employer_documents.employer_id = employers.id', 'left')
            ->groupBy('employers.id');

        // Apply verification status filter
        if ($verificationStatus === 'pending') {
            $builder->where('employers.verification_status', 'pending')
                    ->where($docSubmittedSql, null, false);
        } elseif ($verificationStatus === 'unverified' || $verificationStatus === 'no_documents') {
            $builder->where('(employers.verification_status = "unverified" OR (employers.verification_status = "pending" AND NOT ' . $docSubmittedSql . '))', null, false)
                    ->where('employers.verification_status !=', 'verified')
                    ->where('employers.verification_status !=', 'rejected');
        } elseif ($verificationStatus !== 'all') {
            $builder->where('employers.verification_status', $verificationStatus);
        }

        $builder->applyAdminSearch($search);
        if ($industries) {
            $builder->whereIn('employer_industries.industry_id', $industries);
        }
        $employers = $builder->orderBy('employers.id', 'DESC')->paginate(20);

        if ($this->request->isAJAX()) {
            return view('admin/partials/employers_results', [
                'employers' => $employers,
                'pager'     => $employerModel->pager
            ]);
        }

        // Get verification stats
        $verificationStats = $employerModel->getVerificationStats();

        $data = [
            'title'             => 'Employers',
            'user'              => $this->auth->user(),
            'admin'             => $this->admin,
            'employers'         => $employers,
            'pager'             => $employerModel->pager,
            'total'             => $employerModel->pager->getTotal(),
            'industryCounts'    => $this->industryCounts(),
            'verificationStats' => $verificationStats,
            'currentStatus'     => $verificationStatus,
            'search'            => $search,
            'selectedIndustries' => $industries
        ];

        return view('admin/employers', $data);
    }
    
    /**
     * Sidebar industry counts (cached)
     */
    protected function industryCounts(): array
    {
        return $this->industryModel
            ->select('industries.id, industries.name, COUNT(ei.employer_id) AS total')
            ->join('employer_industries ei', 'ei.industry_id = industries.id', 'left')
            ->groupBy('industries.id')
            ->orderBy('industries.name', 'ASC')
            ->findAll();
    }

    // Add AJAX filter for employers
    public function filterEmployers()
    {
        $employerModel = model(\App\Models\EmployerModel::class);

        $industries = $this->request->getGet('industries');
        $industries = is_array($industries) ? array_values(array_filter(array_map('intval', array_filter($industries, 'is_scalar')), static fn ($id) => $id > 0)) : [];
        $verificationStatus = $this->request->getGet('status') ?? 'all';
        $page = $this->request->getGet('page') ?? 1;
        $docSubmittedSql = '(EXISTS (SELECT 1 FROM employer_documents WHERE employer_documents.employer_id = employers.id) OR (employers.verification_doc IS NOT NULL AND employers.verification_doc != "") OR (employers.verification_documents IS NOT NULL AND employers.verification_documents != "" AND employers.verification_documents != "[]"))';

        $builder = $employerModel
            ->select([
                'employers.*',
                'MAX(states.name) AS state_name',
                'COALESCE(MAX(CAST(auth_identities.secret AS CHAR)), MAX(CAST(employers.contact_email AS CHAR))) AS email',
                'GROUP_CONCAT(DISTINCT industries.name SEPARATOR ", ") AS industries',
                'COUNT(DISTINCT jobs.id) AS total_jobs',
                'COUNT(DISTINCT employer_documents.id) AS submitted_docs_count'
            ])
            ->join('users', 'users.id = employers.user_id', 'left')
            ->join('auth_identities', 'auth_identities.user_id = employers.user_id AND auth_identities.type = "email_password"', 'left')
            ->join('states', 'states.id = employers.state_id', 'left')
            ->join('employer_industries', 'employer_industries.employer_id = employers.id', 'left')
            ->join('industries', 'industries.id = employer_industries.industry_id', 'left')
            ->join('jobs', 'jobs.employer_id = employers.id', 'left')
            ->join('employer_documents', 'employer_documents.employer_id = employers.id', 'left')
            ->groupBy('employers.id');

        // Apply verification status filter
        if ($verificationStatus === 'pending') {
            $builder->where('employers.verification_status', 'pending')
                    ->where($docSubmittedSql, null, false);
        } elseif ($verificationStatus === 'unverified' || $verificationStatus === 'no_documents') {
            $builder->where('(employers.verification_status = "unverified" OR (employers.verification_status = "pending" AND NOT ' . $docSubmittedSql . '))', null, false)
                    ->where('employers.verification_status !=', 'verified')
                    ->where('employers.verification_status !=', 'rejected');
        } elseif ($verificationStatus !== 'all') {
            $builder->where('employers.verification_status', $verificationStatus);
        }

        // Apply industry filter
        if (!empty($industries)) {
            $builder->whereIn('employer_industries.industry_id', $industries);
        }

        $builder->applyAdminSearch($this->request->getGet('q'));
        $employers = $builder->orderBy('employers.id', 'DESC')->paginate(20, 'default', max(1, (int) $page));

        return view('admin/partials/employers_results', [
            'employers' => $employers,
            'pager' => $employerModel->pager
        ]);
    }

    // Add verification action methods
    public function verifyEmployer($employerId)
    {
        if ($this->request->getMethod() === 'POST') {
            $employerModel = model(EmployerModel::class);
            $notes = $this->request->getPost('notes');

            $previousEmployer = $employerModel->find($employerId);
            $alreadyVerified = $previousEmployer && $previousEmployer->verification_status === 'verified' && !empty($previousEmployer->is_verified);

            if ($employerModel->verifyEmployer($employerId, $this->admin->id, $notes)) {
                // Send approval email
                try {
                    $employer = $employerModel->find($employerId);
                    if ($employer && !$alreadyVerified) {
                        $userModel = model(\CodeIgniter\Shield\Models\UserModel::class);
                        $user = $userModel->find($employer->user_id);
                        
                        $emailService = new \App\Services\EmailNotificationService();
                        $emailService->sendEmployerVerificationApprovedEmail($employer, $user, $notes ?? '');
                    }
                } catch (\Throwable $e) {
                    log_message('error', 'Failed to send verification approval email: ' . $e->getMessage());
                }
                
                return $this->response->setJSON([
                    'success' => true,
                    'message' => 'Employer verified successfully'
                ]);
            }
        }

        return $this->response->setJSON([
            'success' => false,
            'message' => 'Failed to verify employer'
        ]);
    }

    public function rejectEmployer($employerId)
    {
        if ($this->request->getMethod() === 'POST') {
            $employerModel = model(EmployerModel::class);
            $reason = $this->request->getPost('reason');

            if ($employerModel->rejectEmployer($employerId, $this->admin->id, $reason)) {
                // Send rejection email
                try {
                    $employer = $employerModel->find($employerId);
                    if ($employer) {
                        $userModel = model(\CodeIgniter\Shield\Models\UserModel::class);
                        $user = $userModel->find($employer->user_id);
                        
                        if ($user) {
                            $emailService = new \App\Services\EmailNotificationService();
                            $emailService->sendEmployerVerificationRejectedEmail($employer, $user, $reason ?? 'Documents did not meet our verification requirements.');
                        }
                    }
                } catch (\Throwable $e) {
                    log_message('error', 'Failed to send verification rejection email: ' . $e->getMessage());
                }
                
                return $this->response->setJSON([
                    'success' => true,
                    'message' => 'Employer rejected'
                ]);
            }
        }

        return $this->response->setJSON([
            'success' => false,
            'message' => 'Failed to reject employer'
        ]);
    }

    public function viewEmployerDocuments($employerId)
    {
        $documentModel = model(EmployerDocumentModel::class);
        $documents = $documentModel->where('employer_id', $employerId)->findAll();

        // Legacy uploads: older flows stored the CAC file only in
        // employers.verification_doc, with no employer_documents row. The
        // employers list counts that file as submitted, so the modal must
        // show it too - otherwise it claims "No documents uploaded yet"
        // for an employer whose document is on the server.
        $hasCacRow = false;
        foreach ($documents as $doc) {
            if (($doc['document_type'] ?? '') === 'cac_certificate') {
                $hasCacRow = true;
                break;
            }
        }
        if (!$hasCacRow) {
            $employer = model(EmployerModel::class)->find($employerId);
            $legacyPath = $employer->verification_doc ?? null;
            if (!empty($legacyPath)) {
                $fullPath = FCPATH . $legacyPath;
                $documents[] = [
                    'id'            => null,
                    'document_type' => 'cac_certificate',
                    'file_path'     => $legacyPath,
                    'file_name'     => basename($legacyPath),
                    'file_size'     => is_file($fullPath) ? filesize($fullPath) : 0,
                    'uploaded_at'   => is_file($fullPath) ? date('Y-m-d H:i:s', filemtime($fullPath)) : ($employer->updated_at ?? date('Y-m-d H:i:s')),
                    'status'        => 'pending',
                ];
            }
        }

        return view('admin/partials/employer_documents', ['documents' => $documents]);
    }

    /**
     * Verify a document (AJAX)
     */
    public function verifyDocument($documentId)
    {
        if ($this->request->getMethod() === 'POST') {
            $documentModel = model(EmployerDocumentModel::class);
            $document = $documentModel->find($documentId);

            if (!$document) {
                return $this->response->setJSON([
                    'success' => false,
                    'message' => 'Document not found'
                ]);
            }

            // Update document status
            $documentUpdated = $documentModel->update($documentId, [
                'status' => 'approved',
                'verified_at' => date('Y-m-d H:i:s'),
                'verified_by' => $this->admin->id
            ]);
            if (!$documentUpdated) {
                return $this->response->setJSON(['success' => false, 'message' => 'Failed to verify document']);
            }

            // Check if employer has all documents approved
            $employerModel = model(EmployerModel::class);
            $pendingDocs = $documentModel
                ->where('employer_id', $document['employer_id'])
                ->where('status !=', 'approved')
                ->countAllResults();

            // If no pending documents, mark employer as verified
            $previousEmployer = $employerModel->find($document['employer_id']);
            $alreadyVerified = $previousEmployer && $previousEmployer->verification_status === 'verified' && !empty($previousEmployer->is_verified);
            if ($pendingDocs == 0 && !$alreadyVerified && $employerModel->verifyEmployer(
                (int) $document['employer_id'],
                (int) $this->admin->id,
                'All submitted verification documents approved.'
            )) {

                try {
                    $employer = $employerModel->find($document['employer_id']);
                    if ($employer) {
                        $userModel = model(\CodeIgniter\Shield\Models\UserModel::class);
                        $user = $userModel->find($employer->user_id);
                        $emailService = new \App\Services\EmailNotificationService();
                        $emailService->sendEmployerVerificationApprovedEmail($employer, $user, 'All submitted verification documents approved.');
                    }
                } catch (\Throwable $e) {
                    log_message('error', 'Failed sending document verification approved email: ' . $e->getMessage());
                }
            }

            return $this->response->setJSON([
                'success' => true,
                'message' => 'Document verified successfully'
            ]);
        }

        return $this->response->setJSON([
            'success' => false,
            'message' => 'Invalid request method'
        ]);
    }

    /**
     * Reject a document (AJAX)
     */
    public function rejectDocument($documentId)
    {
        if ($this->request->getMethod() === 'POST') {
            $documentModel = model(EmployerDocumentModel::class);
            $document = $documentModel->find($documentId);

            if (!$document) {
                return $this->response->setJSON([
                    'success' => false,
                    'message' => 'Document not found'
                ]);
            }

            // Get rejection reason from request
            $data = $this->request->getJSON();
            $reason = $data->reason ?? null;

            // Update document status
            $documentModel->update($documentId, [
                'status' => 'rejected',
                'verified_at' => date('Y-m-d H:i:s'),
                'verified_by' => $this->admin->id
            ]);

            // Update employer verification status
            $employerModel = model(EmployerModel::class);
            $employerModel->update($document['employer_id'], [
                'verification_status' => 'rejected',
                'rejection_reason' => $reason,
                'is_verified' => 0
            ]);

            try {
                $employer = $employerModel->find($document['employer_id']);
                if ($employer) {
                    $userModel = model(\CodeIgniter\Shield\Models\UserModel::class);
                    $user = $userModel->find($employer->user_id);
                    if ($user) {
                        $emailService = new \App\Services\EmailNotificationService();
                        $emailService->sendEmployerVerificationRejectedEmail($employer, $user, $reason ?? 'Document rejected by administrator.');
                    }
                }
            } catch (\Throwable $e) {
                log_message('error', 'Failed sending document rejection email: ' . $e->getMessage());
            }

            return $this->response->setJSON([
                'success' => true,
                'message' => 'Document rejected'
            ]);
        }

        return $this->response->setJSON([
            'success' => false,
            'message' => 'Invalid request method'
        ]);
    }


    public function viewEmployer(int $id)
    {
        $employerModel = model(EmployerModel::class);
        $employer = $employerModel
            ->select([
                'employers.*',
                'states.name AS state_name',
                'COUNT(DISTINCT jobs.id) AS total_jobs'
            ])
            ->join('states', 'states.id = employers.state_id', 'left')
            ->join('jobs', 'jobs.employer_id = employers.id', 'left')
            ->where('employers.id', $id)
            ->groupBy('employers.id')
            ->first();

        if (! $employer) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        // Get CAC document
        $documentModel = model(EmployerDocumentModel::class);
        $cacDocument = $documentModel
            ->where('employer_id', $id)
            ->where('document_type', 'cac_certificate')
            ->first();

        // Industries (pivot)
        $industries = model(EmployerIndustryModel::class)
            ->select('industries.name')
            ->join('industries', 'industries.id = employer_industries.industry_id')
            ->where('employer_industries.employer_id', $id)
            ->findAll();

        // Recent Jobs
        $jobs = model(JobModel::class)
            ->where('employer_id', $id)
            ->orderBy('created_at', 'DESC')
            ->limit(10)
            ->findAll();

        // Check unlimited access
        $hasUnlimitedAccess = $this->hasUnlimitedAccess($employer->id);

        $accountDb = db_connect();
        $accountUserId = (int) $employer->user_id;
        $accountNow = date('Y-m-d H:i:s');
        $accountWallet = $accountDb->table('wallets')->where('user_id', $accountUserId)->get()->getRow();
        $accountCredits = $accountDb->table('job_credit_wallets')->selectSum('credits', 'total')
            ->where('user_id', $accountUserId)->where('credits >', 0)
            ->groupStart()->where('expires_at', null)->orWhere('expires_at >', $accountNow)->groupEnd()->get()->getRow();
        $accountSubscription = $accountDb->table('user_subscriptions')->select('user_subscriptions.*, plans.name AS plan_name')
            ->join('plans', 'plans.id = user_subscriptions.plan_id', 'left')
            ->where('user_subscriptions.user_id', $accountUserId)->where('user_subscriptions.is_active', 1)
            ->where('user_subscriptions.ends_at >', $accountNow)->orderBy('user_subscriptions.ends_at', 'DESC')->get()->getRow();
        $accountManagement = [
            'balance' => (float) ($accountWallet->balance ?? 0),
            'credits' => (int) ($accountCredits->total ?? 0),
            'subscription' => $accountSubscription,
            'plans' => $accountDb->table('plans')->where('is_active', 1)->whereIn('plan_type', ['starter', 'subscription', 'employer'])->orderBy('name')->get()->getResult(),
            'bundles' => $accountDb->table('plan_bundles')->where('is_active', 1)->orderBy('job_credits')->get()->getResult(),
            'history' => $accountDb->table('job_credit_transactions')->where('user_id', $accountUserId)
                ->like('reference', 'admin_account_', 'after')->orderBy('id', 'DESC')->limit(10)->get()->getResult(),
        ];

        return view('admin/employer', [
            'title'      => $employer->company_name,
            'user'       => $this->auth->user(),
            'admin'      => $this->admin,
            'employer'   => $employer,
            'industries' => $industries,
            'jobs'       => $jobs,
            'cacDocument' => $cacDocument,
            'hasUnlimitedAccess' => $hasUnlimitedAccess,
            'accountManagement' => $accountManagement,
        ]);
    }

    public function updateEmployerAccount($employerId)
    {
        $destination = base_url('admin/employers/view/' . (int) $employerId);
        try {
            $notified = (new \App\Services\AdminEmployerAccountService())->apply(
                (int) $employerId,
                (int) $this->admin->id,
                $this->request->getPost()
            );
            return redirect()->to($destination)->with($notified ? 'success' : 'error', $notified
                ? 'Employer account updated. Email notifications have been submitted.'
                : 'Employer account updated, but email notifications could not be submitted. Check the email logs.');
        } catch (\InvalidArgumentException $e) {
            return redirect()->to($destination)->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            log_message('error', 'Admin employer account update failed: ' . $e->getMessage());
            return redirect()->to($destination)->with('error', 'The account could not be updated. No changes were saved.');
        }
    }

    public function resendEmployerVerificationEmail($employerId)
    {
        $destination = base_url('admin/employers/view/' . (int) $employerId);
        $employer = model(EmployerModel::class)->find((int) $employerId);
        if (!$employer || empty($employer->is_verified)) {
            return redirect()->to($destination)->with('error', 'Verify this employer before sending a verification email.');
        }
        try {
            $user = model(\CodeIgniter\Shield\Models\UserModel::class)->find($employer->user_id);
            $sent = (new \App\Services\EmailNotificationService())->sendEmployerVerificationApprovedEmail($employer, $user, '', false);
            return redirect()->to($destination)->with($sent ? 'success' : 'error', $sent
                ? 'Verification emails submitted for delivery.' : 'Verification email could not be submitted. Check the email logs.');
        } catch (\Throwable $e) {
            log_message('error', 'Verification email resend failed: ' . $e->getMessage());
            return redirect()->to($destination)->with('error', 'Verification email could not be submitted. Check the email logs.');
        }
    }

    /**
     * Check unlimited access (helper)
     */
    private function hasUnlimitedAccess($employerId)
    {
        $employerModel = model(EmployerModel::class);
        $employer = $employerModel->find($employerId);

        if (!$employer) {
            return false;
        }

        if ($employer->unlimited_access == 1) {
            if (empty($employer->unlimited_until) || strtotime($employer->unlimited_until) > time()) {
                return true;
            }
        }

        return false;
    }

    /**
     * Toggle unlimited access for employer
     */
    public function toggleUnlimitedAccess()
    {
        if ($this->request->getMethod() === 'POST') {
            $data = $this->request->getJSON();
            $employerId = $data->employer_id;
            $enabled = $data->enabled;

            $employerModel = model(EmployerModel::class);
            $employerModel->update($employerId, [
                'unlimited_access' => $enabled ? 1 : 0
            ]);

            return $this->response->setJSON([
                'success' => true,
                'message' => $enabled ? 'Unlimited access granted' : 'Unlimited access revoked'
            ]);
        }

        return $this->response->setJSON([
            'success' => false,
            'message' => 'Invalid request'
        ]);
    }

    /**
     * Update unlimited access expiry
     */
    public function updateUnlimitedExpiry()
    {
        if ($this->request->getMethod() === 'POST') {
            $data = $this->request->getJSON();
            $employerId = $data->employer_id;
            $unlimitedUntil = $data->unlimited_until;

            $employerModel = model(EmployerModel::class);
            $employerModel->update($employerId, [
                'unlimited_until' => $unlimitedUntil ?: null
            ]);

            return $this->response->setJSON([
                'success' => true,
                'message' => 'Expiry date updated successfully'
            ]);
        }

        return $this->response->setJSON([
            'success' => false,
            'message' => 'Invalid request'
        ]);
    }

    public function applications()
    {
        $applications = $this->jobApplicationModel
            ->select([
                'job_applications.*',
                'jobs.title AS job_title',
                'employers.company_name',
            ])
            ->join('jobs', 'jobs.id = job_applications.job_id', 'left')
            ->join('employers', 'employers.id = jobs.employer_id', 'left')
            ->orderBy('job_applications.created_at', 'DESC')
            ->paginate(20);

        return view('admin/applications', [
            'title'        => 'Job Applications',
            'user'         => $this->auth->user(),
            'admin'        => $this->admin,
            'applications' => $applications,
            'pager'        => $this->jobApplicationModel->pager,
            'statusCounts' => $this->jobApplicationModel->countByStatus(),
        ]);
    }

    /**
     * Single application view
     */
    public function viewApplication(int $id)
    {
        $application = $this->jobApplicationModel
            ->select([
                'job_applications.*',
                'jobs.title AS job_title',
                'employers.company_name',
            ])
            ->join('jobs', 'jobs.id = job_applications.job_id', 'left')
            ->join('employers', 'employers.id = jobs.employer_id', 'left')
            ->where('job_applications.id', $id)
            ->first();

        if (! $application) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        // Get pre-screening answers
        $answerModel = model(\App\Models\ApplicationAnswerModel::class);
        $answers = $answerModel->select('application_answers.*, job_questions.question_text as question, job_questions.question_type as type, job_questions.options')
            ->join('job_questions', 'job_questions.id = application_answers.question_id')
            ->where('application_answers.application_id', $id)
            ->findAll();

        return view('admin/application', [
            'title'       => 'Application Details',
            'user'        => $this->auth->user(),
            'admin'       => $this->admin,
            'application' => $application,
            'answers'     => $answers,
        ]);
    }

    /**
     * Update a job application's status from the admin detail page.
     * Mirrors the employer's status set, plus 'withdrawn'.
     */
    public function saveApplicationStatus(int $id)
    {
        $status = (string) $this->request->getPost('status');
        $allowed = ['pending', 'reviewed', 'shortlisted', 'rejected', 'hired', 'withdrawn'];

        if (! in_array($status, $allowed, true)) {
            return redirect()->back()->with('error', 'Invalid application status.');
        }

        $application = $this->jobApplicationModel->find($id);

        if (! $application) {
            return redirect()->to('admin/applications')->with('error', 'Application not found.');
        }

        $data = ['status' => $status];
        if ($status !== 'pending' && empty($application->reviewed_at)) {
            $data['reviewed_at'] = date('Y-m-d H:i:s');
        }

        $this->jobApplicationModel->update($id, $data);

        $this->auditLog('application_status_changed', 'application', $id, ['status' => $status]);

        return redirect()->back()->with('success', 'Application status updated to ' . ucfirst($status) . '.');
    }

    /**
     * Bulk-update the status of the applications selected on the admin
     * applications list. Mirrors saveApplicationStatus() per application:
     * same canonical status set, and reviewed_at is stamped the first time
     * an application leaves 'pending'. (The single-record admin path sends
     * no notification emails, so neither does this.)
     */
    public function bulkUpdateApplicationStatus()
    {
        $status  = (string) $this->request->getPost('status');
        $allowed = ['pending', 'reviewed', 'shortlisted', 'rejected', 'hired', 'withdrawn'];

        if (! in_array($status, $allowed, true)) {
            return redirect()->back()->with('error', 'Invalid application status.');
        }

        $ids = array_filter(array_map('intval', (array) $this->request->getPost('ids')));

        if (empty($ids)) {
            return redirect()->back()->with('error', 'No applications selected.');
        }

        $applications = $this->jobApplicationModel
            ->select('id, reviewed_at')
            ->whereIn('id', $ids)
            ->findAll();

        if (empty($applications)) {
            return redirect()->back()->with('error', 'No valid applications found.');
        }

        $validIds   = [];
        $unstamped  = [];
        foreach ($applications as $application) {
            $validIds[] = (int) $application->id;
            if (empty($application->reviewed_at)) {
                $unstamped[] = (int) $application->id;
            }
        }

        $this->jobApplicationModel->whereIn('id', $validIds)
            ->set(['status' => $status])
            ->update();

        if ($status !== 'pending' && ! empty($unstamped)) {
            $this->jobApplicationModel->whereIn('id', $unstamped)
                ->set(['reviewed_at' => date('Y-m-d H:i:s')])
                ->update();
        }

        $this->auditLog('applications_bulk_status_changed', 'application', null, ['ids' => $validIds, 'status' => $status]);

        return redirect()->back()->with(
            'success',
            count($validIds) . ' application(s) updated to ' . ucfirst($status) . '.'
        );
    }

    /**
     * Bulk-delete the applications selected on the admin applications list,
     * cleaning up the same child rows as the employer bulk delete
     * (EmployerController::bulkDeleteApplications), plus the pre-screening
     * answers stored in application_answers.
     */
    public function bulkDeleteApplications()
    {
        $ids = array_filter(array_map('intval', (array) $this->request->getPost('ids')));

        if (empty($ids)) {
            return redirect()->back()->with('error', 'No applications selected.');
        }

        $applications = $this->jobApplicationModel
            ->select('id')
            ->whereIn('id', $ids)
            ->findAll();

        if (empty($applications)) {
            return redirect()->back()->with('error', 'No valid applications found.');
        }

        $validIds = [];
        foreach ($applications as $application) {
            $validIds[] = (int) $application->id;
        }

        $db = \Config\Database::connect();
        $db->table('application_notes')->whereIn('application_id', $validIds)->delete();
        $db->table('application_status_history')->whereIn('application_id', $validIds)->delete();
        $db->table('application_answers')->whereIn('application_id', $validIds)->delete();
        $db->table('job_application_answers')->whereIn('application_id', $validIds)->delete();
        $db->table('aptitude_test_invitations')->whereIn('application_id', $validIds)->delete();

        $this->jobApplicationModel->whereIn('id', $validIds)->delete();

        $this->auditLog('applications_bulk_deleted', 'application', null, ['ids' => $validIds]);

        return redirect()->back()->with(
            'success',
            count($validIds) . ' application(s) deleted.'
        );
    }

    /**
     * Audit Log viewer (read-only). Lists the rows AuditLogModel::log()
     * records for admin actions, newest first, with filters.
     */
    public function auditLogs()
    {
        $logModel = model(AuditLogModel::class);

        $userId   = (int) $this->request->getGet('user_id');
        $action   = trim((string) $this->request->getGet('action'));
        $dateFrom = trim((string) $this->request->getGet('date_from'));
        $dateTo   = trim((string) $this->request->getGet('date_to'));

        $query = $logModel
            ->select('audit_logs.*, auth_identities.secret AS admin_email')
            ->join('auth_identities', 'auth_identities.user_id = audit_logs.user_id AND auth_identities.type = \'email_password\'', 'left')
            ->orderBy('audit_logs.id', 'DESC');

        if ($userId > 0) {
            $query->where('audit_logs.user_id', $userId);
        }
        if ($action !== '') {
            $query->where('audit_logs.action', $action);
        }
        if ($dateFrom !== '') {
            $query->where('audit_logs.created_at >=', $dateFrom . ' 00:00:00');
        }
        if ($dateTo !== '') {
            $query->where('audit_logs.created_at <=', $dateTo . ' 23:59:59');
        }

        $logs  = $query->paginate(20);
        $pager = $logModel->pager;

        $admins = model(UserModel::class)
            ->select('users.id, auth_identities.secret AS email')
            ->join('auth_identities', 'auth_identities.user_id = users.id AND auth_identities.type = \'email_password\'', 'left')
            ->whereIn('users.user_type', ['admin', 'superadmin'])
            ->orderBy('auth_identities.secret', 'ASC')
            ->findAll();

        $actions = $logModel->db->table('audit_logs')
            ->distinct()
            ->select('action')
            ->orderBy('action', 'ASC')
            ->get()
            ->getResult();

        $data = [
            'title'   => 'Audit Logs',
            'user'    => $this->auth->user(),
            'admin'   => $this->admin,
            'logs'    => $logs,
            'pager'   => $pager,
            'admins'  => $admins,
            'actions' => $actions,
            'filters' => [
                'user_id'   => $userId,
                'action'    => $action,
                'date_from' => $dateFrom,
                'date_to'   => $dateTo,
            ],
        ];

        return view('admin/audit_logs', $data);
    }

    public function backups()
    {
        $data = [
            'title'   => 'Database Backups',
            'user'    => $this->auth->user(),
            'admin'   => $this->admin,
            'backups' => (new DatabaseBackupService())->listBackups(),
        ];

        return view('admin/backups', $data);
    }

    public function createBackup()
    {
        try {
            // A full dump can outlast the default script timeout on
            // shared hosting; give it room rather than fail halfway.
            set_time_limit(300);

            $result = (new DatabaseBackupService())->createBackup();
        } catch (\Throwable $e) {
            log_message('error', 'Database backup failed: ' . $e->getMessage());

            return redirect()->to('admin/backups')->with('error', 'The backup could not be created. Check the error log for details.');
        }

        $this->auditLog('backup_created', 'database_backup', null, [
            'file'   => $result['filename'],
            'size'   => $result['size'],
            'tables' => $result['tables'],
            'rows'   => $result['rows'],
        ]);

        return redirect()->to('admin/backups')->with('success', 'Backup created: ' . $result['filename']);
    }

    public function downloadBackup($filename)
    {
        $path = (new DatabaseBackupService())->backupPath((string) $filename);

        if ($path === null) {
            return redirect()->to('admin/backups')->with('error', 'Backup file not found.');
        }

        $this->auditLog('backup_downloaded', 'database_backup', null, ['file' => basename($path)]);

        return $this->response->download($path, null);
    }

    public function deleteBackup()
    {
        $filename = (string) $this->request->getPost('filename');

        if (! (new DatabaseBackupService())->deleteBackup($filename)) {
            return redirect()->to('admin/backups')->with('error', 'Backup file not found.');
        }

        $this->auditLog('backup_deleted', 'database_backup', null, ['file' => $filename]);

        return redirect()->to('admin/backups')->with('success', 'Backup deleted: ' . $filename);
    }

    /**
     * Look up an admin's own 2FA enrolment row. Fails soft (null) when
     * the admin_2fa table is unavailable, so the 2FA screens can never
     * break the admin area during a deploy.
     */
    private function twoFactorRow(int $userId)
    {
        try {
            return model(Admin2faModel::class)->find($userId);
        } catch (\Throwable $e) {
            log_message('error', 'Admin 2FA lookup failed: ' . $e->getMessage());

            return null;
        }
    }

    /**
     * Two-factor challenge, shown after password login when the admin
     * has an enabled admin_2fa row but this session has not passed yet.
     * The admin/2fa routes sit outside the adminAuth filter group (the
     * gate in AdminFilter redirects here), so this method performs its
     * own session checks. Five failed attempts end the session.
     */
    public function twoFactorChallenge()
    {
        $user = $this->auth->user();

        if (! $this->auth->loggedIn() || ! $user || $user->user_type !== 'admin') {
            return redirect()->to('/admin/login');
        }

        $row = $this->twoFactorRow((int) $user->id);

        // Not enrolled (or the table is unavailable): nothing to prove.
        if (! $row || ! $row->enabled) {
            return redirect()->to('admin/dashboard');
        }

        if (session()->get('admin_2fa_passed')) {
            $redirect = session()->get('admin_redirect') ?? base_url('admin/dashboard');
            session()->remove('admin_redirect');

            return redirect()->to($redirect);
        }

        if ($this->request->getMethod() === 'POST') {
            $code = (string) $this->request->getPost('code');

            if (Totp::verifyCode((string) $row->secret, $code)) {
                session()->set('admin_2fa_passed', true);
                session()->remove('admin_2fa_attempts');

                $redirect = session()->get('admin_redirect') ?? base_url('admin/dashboard');
                session()->remove('admin_redirect');

                return redirect()->to($redirect);
            }

            $attempts = (int) (session()->get('admin_2fa_attempts') ?? 0) + 1;

            if ($attempts >= 5) {
                session()->remove('admin_2fa_attempts');
                $this->auth->logout();

                return redirect()->to('/admin/login')
                    ->with('error', 'Too many incorrect two-factor codes. Please sign in again.');
            }

            session()->set('admin_2fa_attempts', $attempts);

            return redirect()->to('/admin/2fa')
                ->with('error', 'Incorrect code. Please check your authenticator app and try again.');
        }

        return view('admin/two_factor_challenge', [
            'title' => 'Two-Factor Authentication',
        ]);
    }

    /**
     * Two-factor authentication settings for the signed-in admin.
     * Enrolment is strictly per-admin: every action in this section
     * uses only the session user's own id.
     */
    public function twoFactor()
    {
        $user = $this->auth->user();
        $row  = $this->twoFactorRow((int) $user->id);

        $data = [
            'title'           => 'Two-Factor Authentication',
            'user'            => $user,
            'admin'           => $this->admin,
            'twoFactor'       => $row,
            'setupKey'        => null,
            'provisioningUri' => null,
        ];

        if ($row && ! $row->enabled) {
            $data['setupKey']        = (string) $row->secret;
            $data['provisioningUri'] = Totp::getProvisioningUri(
                (string) $row->secret,
                (string) ($user->email ?? 'admin'),
                'JobberRecruit Admin'
            );
        }

        return view('admin/two_factor', $data);
    }

    /**
     * Begin (or restart) 2FA setup: stores a fresh pending secret for
     * the signed-in admin. Nothing is enforced until twoFactorConfirm()
     * proves the admin can generate codes from it.
     */
    public function twoFactorStart()
    {
        $userId = (int) $this->auth->user()->id;
        $model  = model(Admin2faModel::class);

        try {
            $existing = $model->find($userId);

            if ($existing && $existing->enabled) {
                return redirect()->to('admin/two-factor')
                    ->with('error', 'Two-factor authentication is already enabled. Disable it first if you need to set it up again.');
            }

            $secret = Totp::generateSecret();

            if ($existing) {
                $model->update($userId, [
                    'secret'       => $secret,
                    'enabled'      => 0,
                    'confirmed_at' => null,
                ]);
            } else {
                $model->insert([
                    'user_id'      => $userId,
                    'secret'       => $secret,
                    'enabled'      => 0,
                    'confirmed_at' => null,
                ]);
            }
        } catch (\Throwable $e) {
            log_message('error', 'Admin 2FA setup failed: ' . $e->getMessage());

            return redirect()->to('admin/two-factor')
                ->with('error', 'Two-factor setup is unavailable right now. Please try again later.');
        }

        return redirect()->to('admin/two-factor')
            ->with('success', 'Setup key generated. Add it to your authenticator app, then confirm with a code below.');
    }

    /**
     * Confirm 2FA setup: a valid code against the pending secret turns
     * enforcement on for this admin.
     */
    public function twoFactorConfirm()
    {
        $userId = (int) $this->auth->user()->id;
        $row    = $this->twoFactorRow($userId);

        if (! $row || $row->enabled) {
            return redirect()->to('admin/two-factor')
                ->with('error', 'There is no pending two-factor setup to confirm.');
        }

        $code = (string) $this->request->getPost('code');

        if (! Totp::verifyCode((string) $row->secret, $code)) {
            return redirect()->to('admin/two-factor')
                ->with('error', 'Incorrect code. Setup was not enabled — check the key in your authenticator app and try again.');
        }

        model(Admin2faModel::class)->update($userId, [
            'enabled'      => 1,
            'confirmed_at' => date('Y-m-d H:i:s'),
        ]);

        // The admin just proved possession of the authenticator, so
        // this session counts as having passed the challenge.
        session()->set('admin_2fa_passed', true);

        $this->auditLog('two_factor_enabled', 'admin_2fa', $userId);

        return redirect()->to('admin/two-factor')
            ->with('success', 'Two-factor authentication is now enabled for your account.');
    }

    /**
     * Disable 2FA for the signed-in admin. Requires a current valid
     * code; deletes the enrolment row entirely (the same end state as
     * the database recovery path).
     */
    public function twoFactorDisable()
    {
        $userId = (int) $this->auth->user()->id;
        $row    = $this->twoFactorRow($userId);

        if (! $row || ! $row->enabled) {
            return redirect()->to('admin/two-factor')
                ->with('error', 'Two-factor authentication is not enabled for your account.');
        }

        $code = (string) $this->request->getPost('code');

        if (! Totp::verifyCode((string) $row->secret, $code)) {
            return redirect()->to('admin/two-factor')
                ->with('error', 'Incorrect code. Two-factor authentication is still enabled.');
        }

        model(Admin2faModel::class)->delete($userId);
        session()->remove('admin_2fa_passed');

        $this->auditLog('two_factor_disabled', 'admin_2fa', $userId);

        return redirect()->to('admin/two-factor')
            ->with('success', 'Two-factor authentication has been disabled for your account.');
    }

    /**
     * Build a CSV download response from header + data rows, following the
     * same pattern as the employer exports (EmployerController::exportJobs).
     */
    private function csvDownload(array $rows, string $filename)
    {
        $fh = fopen('php://temp', 'r+');
        foreach ($rows as $r) {
            fputcsv($fh, $r);
        }
        rewind($fh);
        $csv = stream_get_contents($fh);
        fclose($fh);

        return $this->response
            ->setHeader('Content-Type', 'text/csv')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $filename . '"')
            ->setBody($csv);
    }

    /**
     * Export all jobs as CSV.
     */
    public function exportJobs()
    {
        $jobs = model(JobModel::class)
            ->select('jobs.*, employers.company_name, states.name AS state_name')
            ->join('employers', 'employers.id = jobs.employer_id', 'left')
            ->join('states', 'states.id = jobs.state_id', 'left')
            ->orderBy('jobs.created_at', 'DESC')
            ->findAll();

        $rows   = [];
        $rows[] = ['ID', 'Title', 'Employer', 'Type', 'Location', 'Status', 'Admin Status', 'Featured', 'Views', 'Deadline', 'Created'];
        foreach ($jobs as $j) {
            $rows[] = [
                $j->id,
                $j->title,
                $j->company_name ?? '',
                $j->job_type ?? '',
                $j->state_name ?? '',
                $j->status ?? '',
                $j->admin_status ?? '',
                ! empty($j->is_featured) ? 'Yes' : 'No',
                (int) ($j->views ?? 0),
                ! empty($j->application_deadline) ? date('Y-m-d', strtotime($j->application_deadline)) : '',
                ! empty($j->created_at) ? date('Y-m-d H:i', strtotime($j->created_at)) : '',
            ];
        }

        return $this->csvDownload($rows, 'jobs-export-' . date('Y-m-d') . '.csv');
    }

    /**
     * Export all job applications as CSV.
     */
    public function exportApplications()
    {
        $applications = $this->jobApplicationModel
            ->select('job_applications.*, jobs.title AS job_title, job_seekers.full_name AS seeker_name')
            ->join('jobs', 'jobs.id = job_applications.job_id', 'left')
            ->join('job_seekers', 'job_seekers.id = job_applications.job_seeker_id', 'left')
            ->orderBy('job_applications.created_at', 'DESC')
            ->findAll();

        $rows   = [];
        $rows[] = ['ID', 'Job', 'Candidate', 'Email', 'Phone', 'Status', 'Guest', 'Applied'];
        foreach ($applications as $a) {
            $name = $a->seeker_name ?: trim(($a->first_name ?? '') . ' ' . ($a->last_name ?? ''));
            $rows[] = [
                $a->id,
                $a->job_title ?? '',
                $name,
                $a->email ?? '',
                $a->phone ?? '',
                $a->status ?? '',
                ! empty($a->is_guest) ? 'Yes' : 'No',
                ! empty($a->created_at) ? date('Y-m-d H:i', strtotime($a->created_at)) : '',
            ];
        }

        return $this->csvDownload($rows, 'applications-export-' . date('Y-m-d') . '.csv');
    }

    /**
     * Export all candidates as CSV.
     */
    public function exportCandidates()
    {
        $candidates = model(JobSeekerModel::class)
            ->select('job_seekers.*, auth_identities.secret AS account_email, states.name AS state_name')
            ->join('auth_identities', 'auth_identities.user_id = job_seekers.user_id AND auth_identities.type = \'email_password\'', 'left')
            ->join('states', 'states.id = job_seekers.state_id', 'left')
            ->orderBy('job_seekers.created_at', 'DESC')
            ->findAll();

        $rows   = [];
        $rows[] = ['ID', 'Full Name', 'Email', 'Phone', 'Job Title', 'Location', 'Experience (Years)', 'Education', 'Profile Completion %', 'Visible', 'Verified', 'Joined'];
        foreach ($candidates as $c) {
            $rows[] = [
                $c->id,
                $c->full_name ?? '',
                $c->account_email ?? '',
                $c->phone ?? '',
                $c->job_title ?? '',
                ($c->location ?? '') ?: ($c->state_name ?? ''),
                $c->experience_years ?? '',
                $c->education_level ?? '',
                (int) ($c->profile_completion ?? 0),
                ! empty($c->is_visible) ? 'Yes' : 'No',
                ! empty($c->is_verified) ? 'Yes' : 'No',
                ! empty($c->created_at) ? date('Y-m-d H:i', strtotime($c->created_at)) : '',
            ];
        }

        return $this->csvDownload($rows, 'candidates-export-' . date('Y-m-d') . '.csv');
    }

    /**
     * Export all employers as CSV.
     */
    public function exportEmployers()
    {
        $employers = model(EmployerModel::class)
            ->select('employers.*, states.name AS state_name')
            ->join('states', 'states.id = employers.state_id', 'left')
            ->orderBy('employers.created_at', 'DESC')
            ->findAll();

        $rows   = [];
        $rows[] = ['ID', 'Company', 'Contact Name', 'Contact Email', 'Contact Phone', 'State', 'Company Size', 'Verification Status', 'Unlimited Access', 'Joined'];
        foreach ($employers as $e) {
            $rows[] = [
                $e->id,
                $e->company_name ?? '',
                $e->contact_name ?? '',
                $e->contact_email ?? '',
                $e->contact_phone ?? '',
                $e->state_name ?? '',
                $e->company_size ?? '',
                $e->verification_status ?? '',
                ! empty($e->unlimited_access) ? 'Yes' : 'No',
                ! empty($e->created_at) ? date('Y-m-d H:i', strtotime($e->created_at)) : '',
            ];
        }

        return $this->csvDownload($rows, 'employers-export-' . date('Y-m-d') . '.csv');
    }

    /**
     * Export all payments (revenue) as CSV. Gateway response payloads are
     * deliberately excluded; only the recorded payment facts are exported.
     */
    public function exportPayments()
    {
        $payments = model(\App\Models\PaymentModel::class)
            ->orderBy('created_at', 'DESC')
            ->findAll();

        $rows   = [];
        $rows[] = ['ID', 'Reference', 'User ID', 'Employer ID', 'Amount', 'Amount Paid', 'Currency', 'Status', 'Payment Method', 'Channel', 'Paid At', 'Created'];
        foreach ($payments as $pay) {
            $rows[] = [
                $pay['id'],
                $pay['reference'] ?? '',
                $pay['user_id'] ?? '',
                $pay['employer_id'] ?? '',
                $pay['amount'] ?? '',
                $pay['amount_paid'] ?? '',
                $pay['currency'] ?? '',
                $pay['status'] ?? '',
                $pay['payment_method'] ?? '',
                $pay['channel'] ?? '',
                ! empty($pay['paid_at']) ? date('Y-m-d H:i', strtotime($pay['paid_at'])) : '',
                ! empty($pay['created_at']) ? date('Y-m-d H:i', strtotime($pay['created_at'])) : '',
            ];
        }

        return $this->csvDownload($rows, 'payments-export-' . date('Y-m-d') . '.csv');
    }

    public function locations()
    {

        if($this->request->getMethod() === 'POST'){
            $id = $this->request->getPost('id');
            $data = [
                'name' => trim($this->request->getPost('name')),
                'capital' => trim($this->request->getPost('capital')),
                'region' => $this->request->getPost('region'),
                'is_active' => $this->request->getPost('is_active') ? 1 : 0
            ];

            // Validate
            if (!$this->validateData($data, $this->stateModel->validationRules)) {
                return $this->response->setJSON([
                    'success' => false,
                    'message' => implode('<br>', $this->validator->getErrors())
                ]);
            }

            try {
                if ($id) {
                    if ($this->stateModel->update($id, $data)) {
                        return $this->response->setJSON([
                            'success' => true,
                            'message' => 'Location updated successfully'
                        ]);
                    }
                } else {
                    if ($this->stateModel->insert($data)) {
                        return $this->response->setJSON([
                            'success' => true,
                            'message' => 'Location added successfully'
                        ]);
                    }
                }

                return $this->response->setJSON([
                    'success' => false,
                    'message' => 'Failed to save location'
                ]);
            } catch (\Exception $e) {
                return $this->response->setJSON([
                    'success' => false,
                    'message' => 'Error: ' . $e->getMessage()
                ]);
            }
        }

        return view('admin/locations', [
            'title' => 'Location Management',
            'user'  => $this->auth->user(),
            'admin' => $this->admin,
            'states' => $this->stateModel->getStatesWithStats(),
            'regions' => $this->stateModel->getRegions()
        ]);
    }

    public function deleteLocation($id)
    {
        if (!$this->request->isAJAX()) {
            return $this->response->setStatusCode(405)->setJSON([
                'success' => false,
                'message' => 'Method not allowed'
            ]);
        }

        // Check if location has employers
        $employerCount = $this->stateModel->db->table('employers')
            ->where('state_id', $id)
            ->countAllResults();

        // Check if location has jobs
        $jobCount = $this->stateModel->db->table('jobs')
            ->where('state_id', $id)
            ->countAllResults();

        if ($employerCount > 0 || $jobCount > 0) {
            return $this->response->setJSON([
                'success' => false,
                'message' => 'Cannot delete location that has employers or jobs'
            ]);
        }

        if ($this->stateModel->delete($id)) {
            return $this->response->setJSON([
                'success' => true,
                'message' => 'Location deleted successfully'
            ]);
        }

        return $this->response->setJSON([
            'success' => false,
            'message' => 'Failed to delete location'
        ]);
    }

    public function toggleLocationStatus()
    {
        if (!$this->request->isAJAX()) {
            return $this->response->setStatusCode(405)->setJSON([
                'success' => false,
                'message' => 'Method not allowed'
            ]);
        }

        $id = $this->request->getVar('id');
        $isActive = $this->request->getVar('is_active');

        if (!$id) {
            return $this->response->setJSON([
                'success' => false,
                'message' => 'Invalid location ID'
            ]);
        }

        $data = ['is_active' => $isActive ? 1 : 0];

        if ($this->stateModel->update($id, $data)) {
            return $this->response->setJSON([
                'success' => true,
                'message' => 'Status updated successfully'
            ]);
        }

        return $this->response->setJSON([
            'success' => false,
            'message' => 'Failed to update status'
        ]);
    }

    public function locationBulkAction()
    {
        if (!$this->request->isAJAX()) {
            return $this->response->setStatusCode(405)->setJSON([
                'success' => false,
                'message' => 'Method not allowed'
            ]);
        }

        $action = $this->request->getVar('action');
        $ids = $this->request->getVar('ids');

        if (empty($ids)) {
            return $this->response->setJSON([
                'success' => false,
                'message' => 'No locations selected'
            ]);
        }

        switch ($action) {
            case 'activate':
                $data = ['is_active' => 1];
                $message = 'locations activated';
                break;

            case 'deactivate':
                $data = ['is_active' => 0];
                $message = 'locations deactivated';
                break;

            case 'delete':
                // Check if any location has employers or jobs
                foreach ($ids as $id) {
                    $employerCount = $this->stateModel->db->table('employers')
                        ->where('state_id', $id)
                        ->countAllResults();

                    if ($employerCount > 0) {
                        return $this->response->setJSON([
                            'success' => false,
                            'message' => 'Cannot delete locations that have employers'
                        ]);
                    }
                }

                $this->stateModel->delete($ids);
                return $this->response->setJSON([
                    'success' => true,
                    'message' => 'Selected locations deleted'
                ]);

            default:
                return $this->response->setJSON([
                    'success' => false,
                    'message' => 'Invalid action'
                ]);
        }

        $this->stateModel->update($ids, $data);

        return $this->response->setJSON([
            'success' => true,
            'message' => 'Selected ' . $message
        ]);
    }

    public function categories()
    {
        if($this->request->getMethod() === 'POST'){
            $id = $this->request->getPost('id');
            $data = [
                'name' => trim($this->request->getPost('name')),
                'slug' => trim($this->request->getPost('slug')),
                'is_active' => $this->request->getPost('is_active') ? 1 : 0
            ];

            // Generate slug if empty
            if (empty($data['slug']) && !empty($data['name'])) {
                $data['slug'] = $this->categoryModel->generateSlug($data['name']);
            }

            // Validate
            if (!$this->validateData($data, $this->categoryModel->validationRules)) {
                return $this->response->setJSON([
                    'success' => false,
                    'message' => implode('<br>', $this->validator->getErrors())
                ]);
            }

            try {
                if ($id) {
                    if ($this->categoryModel->update($id, $data)) {
                        return $this->response->setJSON([
                            'success' => true,
                            'message' => 'Category updated successfully'
                        ]);
                    }
                } else {
                    if ($this->categoryModel->insert($data)) {
                        return $this->response->setJSON([
                            'success' => true,
                            'message' => 'Category added successfully'
                        ]);
                    }
                }

                return $this->response->setJSON([
                    'success' => false,
                    'message' => 'Failed to save category'
                ]);
            } catch (\Exception $e) {
                return $this->response->setJSON([
                    'success' => false,
                    'message' => 'Error: ' . $e->getMessage()
                ]);
            }
        }
        return view('admin/categories', [
            'title' => 'Categories',
            'user'  => $this->auth->user(),
            'admin' => $this->admin,
            'categories' => $this->categoryModel->getCategoriesWithStats()
        ]);
    }

    public function deleteCategory($id)
    {
        if (!$this->request->isAJAX()) {
            return $this->response->setStatusCode(405)->setJSON([
                'success' => false,
                'message' => 'Method not allowed'
            ]);
        }

        // Check if category has jobs
        $jobCount = $this->categoryModel->db->table('jobs')
            ->where('category_id', $id)
            ->countAllResults();

        // Check if category has employers
        $employerCount = $this->categoryModel->db->table('employers')
            ->where('category_id', $id)
            ->countAllResults();

        if ($jobCount > 0 || $employerCount > 0) {
            return $this->response->setJSON([
                'success' => false,
                'message' => 'Cannot delete category that has jobs or employers'
            ]);
        }

        if ($this->categoryModel->delete($id)) {
            return $this->response->setJSON([
                'success' => true,
                'message' => 'Category deleted successfully'
            ]);
        }

        return $this->response->setJSON([
            'success' => false,
            'message' => 'Failed to delete category'
        ]);
    }

    public function toggleCategoryStatus()
    {
        if (!$this->request->isAJAX()) {
            return $this->response->setStatusCode(405)->setJSON([
                'success' => false,
                'message' => 'Method not allowed'
            ]);
        }

        $id = $this->request->getVar('id');
        $isActive = $this->request->getVar('is_active');

        if (!$id) {
            return $this->response->setJSON([
                'success' => false,
                'message' => 'Invalid category ID'
            ]);
        }

        $data = ['is_active' => $isActive ? 1 : 0];

        if ($this->categoryModel->update($id, $data)) {
            return $this->response->setJSON([
                'success' => true,
                'message' => 'Status updated successfully'
            ]);
        }

        return $this->response->setJSON([
            'success' => false,
            'message' => 'Failed to update status'
        ]);
    }

    public function categoryBulkAction()
    {
        if (!$this->request->isAJAX()) {
            return $this->response->setStatusCode(405)->setJSON([
                'success' => false,
                'message' => 'Method not allowed'
            ]);
        }

        $action = $this->request->getVar('action');
        $ids = $this->request->getVar('ids');

        if (empty($ids)) {
            return $this->response->setJSON([
                'success' => false,
                'message' => 'No categories selected'
            ]);
        }

        switch ($action) {
            case 'activate':
                $data = ['is_active' => 1];
                $message = 'Categories activated';
                break;

            case 'deactivate':
                $data = ['is_active' => 0];
                $message = 'Categories deactivated';
                break;

            case 'delete':
                // Check if any category has jobs or employers
                foreach ($ids as $id) {
                    $jobCount = $this->categoryModel->db->table('jobs')
                        ->where('category_id', $id)
                        ->countAllResults();

                    if ($jobCount > 0) {
                        return $this->response->setJSON([
                            'success' => false,
                            'message' => 'Cannot delete categories that have jobs'
                        ]);
                    }
                }

                $this->categoryModel->delete($ids);
                return $this->response->setJSON([
                    'success' => true,
                    'message' => 'Selected categories deleted'
                ]);

            default:
                return $this->response->setJSON([
                    'success' => false,
                    'message' => 'Invalid action'
                ]);
        }

        $this->categoryModel->update($ids, $data);

        return $this->response->setJSON([
            'success' => true,
            'message' => 'Selected ' . $message
        ]);
    }

    public function industries()
    {
        if($this->request->getMethod() === 'POST') {
            $id = $this->request->getPost('id');
            $data = [
                'name' => trim($this->request->getPost('name')),
                'slug' => trim($this->request->getPost('slug')),
                'parent_id' => $this->request->getPost('parent_id') ?: null,
                'is_active' => $this->request->getPost('is_active') ? 1 : 0
            ];

            // Generate slug if empty
            if (empty($data['slug']) && !empty($data['name'])) {
                $data['slug'] = $this->industryModel->generateSlug($data['name']);
            }

            // Validate
            if (!$this->validateData($data, $this->industryModel->validationRules)) {
                return $this->response->setJSON([
                    'success' => false,
                    'message' => implode('<br>', $this->validator->getErrors())
                ]);
            }

            // Check for self-parenting
            if ($id && $data['parent_id'] == $id) {
                return $this->response->setJSON([
                    'success' => false,
                    'message' => 'Cannot set industry as its own parent'
                ]);
            }

            try {
                if ($id) {
                    if ($this->industryModel->update($id, $data)) {
                        return $this->response->setJSON([
                            'success' => true,
                            'message' => 'Industry updated successfully'
                        ]);
                    }
                } else {
                    if ($this->industryModel->insert($data)) {
                        return $this->response->setJSON([
                            'success' => true,
                            'message' => 'Industry added successfully'
                        ]);
                    }
                }

                return $this->response->setJSON([
                    'success' => false,
                    'message' => 'Failed to save industry'
                ]);
            } catch (\Exception $e) {
                return $this->response->setJSON([
                    'success' => false,
                    'message' => 'Error: ' . $e->getMessage()
                ]);
            }
        }
        return view('admin/industries', [
            'title' => 'Industries Management',
            'user'  => $this->auth->user(),
            'admin' => $this->admin,
            'industries' => $this->industryModel->getIndustriesWithStats(),
            'parentIndustries' => $this->industryModel->getParentIndustries()
        ]);
    }

    public function deleteIndustry($id)
    {
        if (!$this->request->isAJAX()) {
            return $this->response->setStatusCode(405)->setJSON([
                'success' => false,
                'message' => 'Method not allowed'
            ]);
        }

        // Check if industry has children
        $childCount = $this->industryModel->where('parent_id', $id)->countAllResults();

        if ($childCount > 0) {
            return $this->response->setJSON([
                'success' => false,
                'message' => 'Cannot delete industry that has sub-industries. Please delete or reassign sub-industries first.'
            ]);
        }

        // Check if industry has employers
        $employerCount = $this->industryModel->db->table('employer_industries')
            ->where('industry_id', $id)
            ->countAllResults();

        // Check if industry has job seekers
        $jobSeekerCount = $this->industryModel->db->table('job_seeker_industries')
            ->where('industry_id', $id)
            ->countAllResults();

        if ($employerCount > 0 || $jobSeekerCount > 0) {
            return $this->response->setJSON([
                'success' => false,
                'message' => 'Cannot delete industry that has employers or job seekers'
            ]);
        }

        if ($this->industryModel->delete($id)) {
            return $this->response->setJSON([
                'success' => true,
                'message' => 'Industry deleted successfully'
            ]);
        }

        return $this->response->setJSON([
            'success' => false,
            'message' => 'Failed to delete industry'
        ]);
    }

    public function toggleIndustryStatus()
    {
        if (!$this->request->isAJAX()) {
            return $this->response->setStatusCode(405)->setJSON([
                'success' => false,
                'message' => 'Method not allowed'
            ]);
        }

        $id = $this->request->getVar('id');
        $isActive = $this->request->getVar('is_active');

        if (!$id) {
            return $this->response->setJSON([
                'success' => false,
                'message' => 'Invalid industry ID'
            ]);
        }

        $data = ['is_active' => $isActive ? 1 : 0];

        if ($this->industryModel->update($id, $data)) {
            return $this->response->setJSON([
                'success' => true,
                'message' => 'Status updated successfully'
            ]);
        }

        return $this->response->setJSON([
            'success' => false,
            'message' => 'Failed to update status'
        ]);
    }

    public function industryBulkAction()
    {
        if (!$this->request->isAJAX()) {
            return $this->response->setStatusCode(405)->setJSON([
                'success' => false,
                'message' => 'Method not allowed'
            ]);
        }

        $action = $this->request->getVar('action');
        $ids = $this->request->getVar('ids');

        if (empty($ids)) {
            return $this->response->setJSON([
                'success' => false,
                'message' => 'No industries selected'
            ]);
        }

        switch ($action) {
            case 'activate':
                $data = ['is_active' => 1];
                $message = 'Industries activated';
                break;

            case 'deactivate':
                $data = ['is_active' => 0];
                $message = 'Industries deactivated';
                break;

            case 'delete':
                // Check if any industry has children
                foreach ($ids as $id) {
                    $childCount = $this->industryModel->where('parent_id', $id)->countAllResults();
                    if ($childCount > 0) {
                        return $this->response->setJSON([
                            'success' => false,
                            'message' => 'Cannot delete industries that have sub-industries'
                        ]);
                    }
                }

                $this->industryModel->delete($ids);
                return $this->response->setJSON([
                    'success' => true,
                    'message' => 'Selected industries deleted'
                ]);

            default:
                return $this->response->setJSON([
                    'success' => false,
                    'message' => 'Invalid action'
                ]);
        }

        $this->industryModel->update($ids, $data);

        return $this->response->setJSON([
            'success' => true,
            'message' => 'Selected ' . $message
        ]);
    }

    /**
     * Jobs listing page
     */
    public function jobs()
    {
        $status = $this->request->getGet('status');

        $stats = [
            'total'            => $this->jobModel->countAll(),
            'open'             => $this->jobModel->where('status', 'open')->where('admin_status', 'approved')->countAllResults(),
            'pending_approval' => $this->jobModel->where('admin_status', 'pending')->countAllResults(),
            'closed'           => $this->jobModel->where('status', 'closed')->countAllResults(),
            'rejected'         => $this->jobModel->where('admin_status', 'rejected')->countAllResults(),
            'deleted'          => $this->jobModel->where('status', 'deleted')->countAllResults(),
        ];

        $builder = $this->jobModel
            ->select([
                'jobs.*',
                'employers.company_name',
                'states.name AS state_name',
                'COUNT(job_applications.id) AS applications_count'
            ])
            ->join('employers', 'employers.id = jobs.employer_id', 'left')
            ->join('states', 'states.id = jobs.state_id', 'left')
            ->join('job_applications', 'job_applications.job_id = jobs.id', 'left')
            ->groupBy('jobs.id');

        if ($status) {
            if ($status === 'pending_approval' || $status === 'pending') {
                $builder->where('jobs.admin_status', 'pending');
            } elseif ($status === 'rejected') {
                $builder->where('jobs.admin_status', 'rejected');
            } elseif ($status === 'open' || $status === 'active') {
                $builder->where('jobs.status', 'open')->where('jobs.admin_status', 'approved');
            } elseif ($status === 'closed') {
                $builder->where('jobs.status', 'closed');
            } elseif ($status === 'deleted') {
                $builder->where('jobs.status', 'deleted');
            } else {
                $builder->where('jobs.status', $status);
            }
        }

        // Manual pagination: paginate() miscounts this grouped/joined query
        // (pages overlapped and only part of the jobs ever surfaced), so the
        // total is counted on the jobs table alone and the page is sliced
        // with an explicit limit on a stable sort.
        $perPage = 20;
        $page = max(1, (int) ($this->request->getGet('page') ?? 1));

        $countModel = new JobModel();
        if ($status) {
            if ($status === 'pending_approval' || $status === 'pending') {
                $countModel->where('admin_status', 'pending');
            } elseif ($status === 'rejected') {
                $countModel->where('admin_status', 'rejected');
            } elseif ($status === 'open' || $status === 'active') {
                $countModel->where('status', 'open')->where('admin_status', 'approved');
            } elseif ($status === 'closed') {
                $countModel->where('status', 'closed');
            } elseif ($status === 'deleted') {
                $countModel->where('status', 'deleted');
            } else {
                $countModel->where('status', $status);
            }
        }
        $total = $countModel->countAllResults();

        $jobs = $builder->orderBy('jobs.created_at', 'DESC')
            ->orderBy('jobs.id', 'DESC')
            ->findAll($perPage, ($page - 1) * $perPage);

        $pager = service('pager');
        $pager->store('default', $page, $perPage, $total);

        return view('admin/jobs', [
            'title'          => 'Jobs',
            'user'           => $this->auth->user(),
            'admin'          => $this->admin,
            'jobs'           => $jobs,
            'pager'          => $pager,
            'stats'          => $stats,
            'selectedStatus' => $status ?? '',
        ]);
    }

    /**
     * Update job status (admin action)
     */
    public function updateStatus($id)
    {
        if (!$this->request->isAJAX()) {
            return $this->response->setStatusCode(403);
        }

        $jobModel = new JobModel();
        $job = $jobModel->find($id);

        if (!$job) {
            return $this->response->setJSON([
                'success' => false,
                'message' => 'Job not found'
            ]);
        }

        $newStatus = $this->request->getPost('status');
        $currentStatus = $job->status;
        $currentAdminStatus = $job->admin_status;

        // Define allowed transitions
        $allowedTransitions = [
            'pending_approval' => ['open', 'rejected', 'closed'],
            'open'             => ['closed', 'pending_approval'],
            'closed'           => ['open', 'pending_approval'],
            'rejected'         => ['open', 'pending_approval', 'closed'],
        ];

        // Handle admin status transitions
        if ($currentAdminStatus === 'pending') {
            if ($newStatus === 'open') {
                $updateData = [
                    'status' => 'open',
                    'admin_status' => 'approved',
                    'admin_reviewed_at' => date('Y-m-d H:i:s')
                ];
            } elseif ($newStatus === 'rejected') {
                $updateData = [
                    'status' => 'closed',
                    'admin_status' => 'rejected',
                    'admin_reviewed_at' => date('Y-m-d H:i:s')
                ];
            } else {
                return $this->response->setJSON([
                    'success' => false,
                    'message' => 'Invalid status transition for pending job'
                ]);
            }
        } else {
            // Regular status transition
            if (!in_array($newStatus, $allowedTransitions[$currentStatus] ?? [])) {
                return $this->response->setJSON([
                    'success' => false,
                    'message' => 'Invalid status transition'
                ]);
            }

            $updateData = ['status' => $newStatus];

            // If reopening a rejected job, reset admin status to approved
            if ($currentAdminStatus === 'rejected' && $newStatus === 'open') {
                $updateData['admin_status'] = 'approved';
            }
        }

        $jobModel->update($id, $updateData);

        // Dispatch immediate job alerts to matching candidates if status is open
        if ($newStatus === 'open') {
            try {
                (new \App\Services\JobAlertService())->sendImmediateMatchAlerts((int) $id);
            } catch (\Throwable $e) {
                log_message('error', 'Immediate job alert dispatch failed for job #' . $id . ': ' . $e->getMessage());
            }
        }

        // Send notification to employer about status change
        $this->sendJobStatusNotification($job, $newStatus);

        return $this->response->setJSON([
            'success' => true,
            'message' => 'Job status updated successfully'
        ]);
    }

    /**
     * Send job status notification to employer
     */
    private function sendJobStatusNotification($job, $newStatus)
    {
        $employerModel = model(EmployerModel::class);
        $employer = $employerModel->find($job->employer_id);

        if (!$employer) return;

        $emailService = new \App\Services\EmailNotificationService();

        if ($newStatus === 'open') {
            $emailService->sendJobApprovedNotification($job, $employer);
        } elseif ($newStatus === 'rejected') {
            $emailService->sendJobRejectedNotification($job, $employer, 'Your job posting did not meet our quality guidelines.');
        } elseif ($newStatus === 'closed') {
            $notificationModel = model(JobNotificationModel::class);
            $notificationModel->createNotification(
                (int) $job->employer_id,
                'job_closed',
                'Job Closed',
                "Your job '{$job->title}' has been closed by admin.",
                (int) $job->id
            );
        }
    }

    /**
     * Filter jobs via AJAX
     */
    public function filterJobs()
    {
        if (!$this->request->isAJAX()) {
            return redirect()->back();
        }

        $status    = $this->request->getGet('status');
        $fromDate  = $this->request->getGet('from');
        $toDate    = $this->request->getGet('to');
        $page      = $this->request->getGet('page') ?? 1;

        $builder = $this->jobModel
            ->select('jobs.*, employers.company_name, states.name AS state_name,
              COUNT(job_applications.id) AS applications_count')
            ->join('employers', 'employers.id = jobs.employer_id', 'left')
            ->join('states', 'states.id = jobs.state_id', 'left')
            ->join('job_applications', 'job_applications.job_id = jobs.id', 'left')
            ->groupBy('jobs.id');

        // Filter by status (can be regular status or admin_status)
        if ($status) {
            if ($status === 'pending_approval' || $status === 'pending') {
                $builder->where('jobs.admin_status', 'pending');
            } elseif ($status === 'rejected') {
                $builder->where('jobs.admin_status', 'rejected');
            } elseif ($status === 'open' || $status === 'active') {
                $builder->where('jobs.status', 'open')->where('jobs.admin_status', 'approved');
            } elseif ($status === 'closed') {
                $builder->where('jobs.status', 'closed');
            } elseif ($status === 'deleted') {
                $builder->where('jobs.status', 'deleted');
            } else {
                $builder->where('jobs.status', $status);
            }
        }

        if ($fromDate && $toDate) {
            $builder->where('DATE(jobs.created_at) >=', $fromDate)
                ->where('DATE(jobs.created_at) <=', $toDate);
        }

        // Manual pagination, same as jobs(): paginate() miscounts this
        // grouped/joined query, and this method previously had no ORDER BY
        // at all, so page boundaries shifted between requests.
        $perPage = 20;
        $page = max(1, (int) $page);

        $countModel = new JobModel();
        if ($status) {
            if ($status === 'pending_approval' || $status === 'pending') {
                $countModel->where('admin_status', 'pending');
            } elseif ($status === 'rejected') {
                $countModel->where('admin_status', 'rejected');
            } elseif ($status === 'open' || $status === 'active') {
                $countModel->where('status', 'open')->where('admin_status', 'approved');
            } elseif ($status === 'closed') {
                $countModel->where('status', 'closed');
            } elseif ($status === 'deleted') {
                $countModel->where('status', 'deleted');
            } else {
                $countModel->where('status', $status);
            }
        }
        if ($fromDate && $toDate) {
            $countModel->where('DATE(created_at) >=', $fromDate)
                ->where('DATE(created_at) <=', $toDate);
        }
        $total = $countModel->countAllResults();

        $jobs = $builder->orderBy('jobs.created_at', 'DESC')
            ->orderBy('jobs.id', 'DESC')
            ->findAll($perPage, ($page - 1) * $perPage);

        $pager = service('pager');
        $pager->store('default', $page, $perPage, $total);

        return view('admin/partials/jobs_results', [
            'jobs'  => $jobs,
            'pager' => $pager,
        ]);
    }

    /**
     * Delete job (AJAX)
     */
    public function deleteJob()
    {
        if (!$this->request->isAJAX()) {
            return $this->response->setJSON(['success' => false, 'message' => 'Invalid request']);
        }

        $jobId = $this->request->getPost('job_id');
        $job = $this->jobModel->find($jobId);

        if (!$job) {
            return $this->response->setJSON(['success' => false, 'message' => 'Job not found']);
        }

        // Delete associated applications first
        $applicationModel = model(JobApplicationModel::class);
        $applicationModel->where('job_id', $jobId)->delete();

        // Delete job
        $this->jobModel->delete($jobId);

        return $this->response->setJSON(['success' => true, 'message' => 'Job deleted successfully']);
    }


    public function performanceChart($jobId)
    {
        $stats = model('JobApplicationModel')
            ->select('MONTH(created_at) m, COUNT(*) total')
            ->where('job_id', $jobId)
            ->groupBy('MONTH(created_at)')
            ->findAll();

        return $this->response->setJSON($stats);
    }


    /**
     * Single Job View
     */
    // public function viewJob(int $id)
    // {
    //     $job = $this->jobModel
    //         ->select([
    //             'jobs.*',
    //             'employers.company_name',
    //             'states.name AS state_name'
    //         ])
    //         ->join('employers', 'employers.id = jobs.employer_id', 'left')
    //         ->join('states', 'states.id = jobs.state_id', 'left')
    //         ->where('jobs.id', $id)
    //         ->first();

    //     if (! $job) {
    //         throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
    //     }

    //     $applicationModel = model(JobApplicationModel::class);

    //     $applications = $applicationModel
    //         ->where('job_id', $id)
    //         ->orderBy('created_at', 'DESC')
    //         ->findAll();

    //     $applicationsCount = count($applications);

    //     // BASIC ANALYTICS
    //     $clickModel = model(JobClickModel::class);

    //     $analytics = [
    //         'views'        => $job->views ?? 0,
    //         'applications' => $applicationsCount,
    //         'clicks'       => $clickModel->totalClicks($job->id),
    //         'conversion'   => $job->views
    //             ? round(($applicationsCount / $job->views) * 100, 2)
    //             : 0,
    //     ];

    //     return view('admin/job', [
    //         'title' => 'Job Details',
    //         'user'  => $this->auth->user(),
    //         'admin' => $this->admin,
    //         'job'   => $job,
    //         'applications'       => $applications,
    //         'applicationsCount'  => $applicationsCount,
    //         'analytics'          => $analytics,
    //     ]);
    // }

    /**
     * Single Job View with Approval Actions
     */
    public function viewJob(int $id)
    {
        $job = $this->jobModel
            ->select([
                'jobs.*',
                'employers.company_name',
                'employers.id as employer_id',
                'states.name AS state_name'
            ])
            ->join('employers', 'employers.id = jobs.employer_id', 'left')
            ->join('states', 'states.id = jobs.state_id', 'left')
            ->where('jobs.id', $id)
            ->first();

        if (! $job) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        $applicationModel = model(JobApplicationModel::class);
        $applications = $applicationModel
            ->where('job_id', $id)
            ->orderBy('created_at', 'DESC')
            ->findAll();

        $applicationsCount = count($applications);

        // Basic Analytics
        $clickModel = model(JobClickModel::class);
        $analytics = [
            'views'        => $job->views ?? 0,
            'applications' => $applicationsCount,
            'clicks'       => $clickModel->totalClicks($job->id),
            'conversion'   => $job->views ? round(($applicationsCount / $job->views) * 100, 2) : 0,
        ];

        // Get daily analytics for chart
        $dailyAnalytics = $this->getJobDailyAnalytics($id);

        return view('admin/job', [
            'title'          => 'Job Details',
            'user'           => $this->auth->user(),
            'admin'          => $this->admin,
            'job'            => $job,
            'applications'   => $applications,
            'applicationsCount' => $applicationsCount,
            'analytics'      => $analytics,
            'dailyAnalytics' => $dailyAnalytics,
        ]);
    }

    /**
     * Approve Job (AJAX)
     */
    public function approveJob()
    {
        if ($this->request->getMethod() !== 'POST') {
            return $this->response->setJSON(['success' => false, 'message' => 'Invalid request']);
        }

        $jobId = $this->request->getPost('job_id');
        $job = $this->jobModel->find($jobId);

        if (!$job) {
            return $this->response->setJSON(['success' => false, 'message' => 'Job not found']);
        }

        // Update job status
        $this->jobModel->update($jobId, [
            'admin_status' => 'approved',
            'admin_reviewed_at' => date('Y-m-d H:i:s'),
            'status' => 'open'
        ]);

        $this->auditLog('job_approved', 'job', (int) $jobId);

        // Send approval email + in-app notification to employer
        try {
            $emailService = new \App\Services\EmailNotificationService();
            $emailService->sendJobApprovedNotification($job);
        } catch (\Throwable $e) {
            log_message('error', 'Job approved email notification error: ' . $e->getMessage());
        }

        // Dispatch immediate job alerts to matching candidates
        try {
            (new \App\Services\JobAlertService())->sendImmediateMatchAlerts((int) $jobId);
        } catch (\Throwable $e) {
            log_message('error', 'Immediate job alert dispatch failed for job #' . $jobId . ': ' . $e->getMessage());
        }

        // Invalidate homepage and listing caches
        try {
            $cache = \Config\Services::cache();
            $cache->delete('homepage_eight_jobs_with_employer_identity_v5');
            $cache->delete('homepage_eight_jobs_with_employer_identity_v4');
            $cache->delete('homepage_eight_jobs_with_employer_identity_v7');
            $cache->delete('homepage_eight_jobs_with_employer_identity_v6');
            $cache->delete('recent_jobs_home_v4');
            $cache->delete('recent_jobs_home_v3');
            $cache->delete('featured_jobs');
            $cache->delete('recent_jobs');
        } catch (\Throwable $e) {}

        return $this->response->setJSON([
            'success' => true,
            'message' => 'Job approved successfully'
        ]);
    }

    /**
     * Bulk Approve Jobs (AJAX)
     */
    public function bulkApproveJobs()
    {
        if ($this->request->getMethod() !== 'POST') {
            return $this->response->setJSON(['success' => false, 'message' => 'Invalid request']);
        }

        $jobIds = $this->request->getPost('job_ids');
        if (empty($jobIds) || !is_array($jobIds)) {
            return $this->response->setJSON(['success' => false, 'message' => 'No jobs selected']);
        }

        $approvedCount = 0;
        $now = date('Y-m-d H:i:s');
        $emailService = new \App\Services\EmailNotificationService();

        foreach ($jobIds as $jobId) {
            $job = $this->jobModel->find((int)$jobId);
            if (!$job) continue;

            $this->jobModel->update($job->id, [
                'admin_status'      => 'approved',
                'admin_reviewed_at' => $now,
                'status'            => 'open'
            ]);

            // Send approval email + in-app notification
            try {
                $emailService->sendJobApprovedNotification($job);
            } catch (\Throwable $e) {
                log_message('error', 'Bulk job approve notification error: ' . $e->getMessage());
            }

            // Dispatch immediate job alerts to matching candidates
            try {
                (new \App\Services\JobAlertService())->sendImmediateMatchAlerts((int) $job->id);
            } catch (\Throwable $e) {
                log_message('error', 'Immediate job alert dispatch failed for job #' . $job->id . ': ' . $e->getMessage());
            }

            $approvedCount++;
        }

        // Invalidate homepage and listing caches
        try {
            $cache = \Config\Services::cache();
            $cache->delete('homepage_eight_jobs_with_employer_identity_v5');
            $cache->delete('homepage_eight_jobs_with_employer_identity_v4');
            $cache->delete('homepage_eight_jobs_with_employer_identity_v7');
            $cache->delete('homepage_eight_jobs_with_employer_identity_v6');
            $cache->delete('recent_jobs_home_v4');
            $cache->delete('recent_jobs_home_v3');
            $cache->delete('featured_jobs');
            $cache->delete('recent_jobs');
        } catch (\Throwable $e) {}

        return $this->response->setJSON([
            'success' => true,
            'message' => "{$approvedCount} job(s) approved successfully!"
        ]);
    }

    /**
     * Bulk Reject Jobs (AJAX)
     */
    public function bulkRejectJobs()
    {
        if ($this->request->getMethod() !== 'POST') {
            return $this->response->setJSON(['success' => false, 'message' => 'Invalid request']);
        }

        $jobIds = $this->request->getPost('job_ids');
        $reason = trim((string)($this->request->getPost('reason') ?? 'Does not meet platform posting guidelines.'));

        if (empty($jobIds) || !is_array($jobIds)) {
            return $this->response->setJSON(['success' => false, 'message' => 'No jobs selected']);
        }

        $rejectedCount = 0;
        $now = date('Y-m-d H:i:s');
        $emailService = new \App\Services\EmailNotificationService();

        foreach ($jobIds as $jobId) {
            $job = $this->jobModel->find((int)$jobId);
            if (!$job) continue;

            $this->jobModel->update($job->id, [
                'admin_status'      => 'rejected',
                'admin_reviewed_at' => $now,
                'status'            => 'closed'
            ]);

            // Send rejection email + in-app notification
            try {
                $emailService->sendJobRejectedNotification($job, null, $reason);
            } catch (\Throwable $e) {
                log_message('error', 'Bulk job reject notification error: ' . $e->getMessage());
            }

            $rejectedCount++;
        }

        return $this->response->setJSON([
            'success' => true,
            'message' => "{$rejectedCount} job(s) rejected."
        ]);
    }

    /**
     * Unapprove Job (AJAX)
     */
    public function unapproveJob()
    {
        if ($this->request->getMethod() !== 'POST') {
            return $this->response->setJSON(['success' => false, 'message' => 'Invalid request']);
        }

        $jobId = $this->request->getPost('job_id');
        $job = $this->jobModel->find($jobId);

        if (!$job) {
            return $this->response->setJSON(['success' => false, 'message' => 'Job not found']);
        }

        // Update job status to pending & closed
        $this->jobModel->update($jobId, [
            'admin_status'      => 'pending',
            'admin_reviewed_at' => date('Y-m-d H:i:s'),
            'status'            => 'closed'
        ]);

        // Send notification to employer
        $notificationModel = model(JobNotificationModel::class);
        $notificationModel->createNotification(
            $job->employer_id,
            'job_unapproved',
            'Job Status Updated - ' . $job->title,
            "Your job '{$job->title}' status has been set back to pending review by an administrator.",
            $jobId
        );

        return $this->response->setJSON([
            'success' => true,
            'message' => 'Job unapproved successfully'
        ]);
    }

    /**
     * Bulk Unapprove Jobs (AJAX)
     */
    public function bulkUnapproveJobs()
    {
        if ($this->request->getMethod() !== 'POST') {
            return $this->response->setJSON(['success' => false, 'message' => 'Invalid request']);
        }

        $jobIds = $this->request->getPost('job_ids');
        if (empty($jobIds) || !is_array($jobIds)) {
            return $this->response->setJSON(['success' => false, 'message' => 'No jobs selected']);
        }

        $unapprovedCount = 0;
        $now = date('Y-m-d H:i:s');
        $notificationModel = model(JobNotificationModel::class);

        foreach ($jobIds as $jobId) {
            $job = $this->jobModel->find((int)$jobId);
            if (!$job) continue;

            $this->jobModel->update($job->id, [
                'admin_status'      => 'pending',
                'admin_reviewed_at' => $now,
                'status'            => 'closed'
            ]);

            $notificationModel->createNotification(
                $job->employer_id,
                'job_unapproved',
                'Job Status Updated - ' . $job->title,
                "Your job '{$job->title}' status has been set back to pending review by an administrator.",
                $job->id
            );

            $unapprovedCount++;
        }

        return $this->response->setJSON([
            'success' => true,
            'message' => "{$unapprovedCount} job(s) unapproved successfully!"
        ]);
    }

    /**
     * Preview Job on Candidate/Public Frontend (Before & After Live)
     */
    public function previewJob(int $id)
    {
        $job = $this->jobModel->find($id);
        if (!$job) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        $targetUrl = base_url('jobs/' . ($job->slug ?? $job->id)) . '?admin_preview=1';
        return redirect()->to($targetUrl);
    }

    /**
     * Verify Job (AJAX)
     */
    public function verifyJob()
    {
        if ($this->request->getMethod() !== 'POST') {
            return $this->response->setJSON(['success' => false, 'message' => 'Invalid request']);
        }

        $jobId = $this->request->getPost('job_id');
        $this->jobModel->update($jobId, ['is_verified' => 1]);

        return $this->response->setJSON([
            'success' => true,
            'message' => 'Job marked as verified'
        ]);
    }

    /**
     * Unverify Job (AJAX)
     */
    public function unverifyJob()
    {
        if ($this->request->getMethod() !== 'POST') {
            return $this->response->setJSON(['success' => false, 'message' => 'Invalid request']);
        }

        $jobId = $this->request->getPost('job_id');
        $this->jobModel->update($jobId, ['is_verified' => 0]);

        return $this->response->setJSON([
            'success' => true,
            'message' => 'Job verification removed'
        ]);
    }

    /**
     * Reject Job (AJAX)
     */
    public function rejectJob()
    {
        if ($this->request->getMethod() !== 'POST') {
            return $this->response->setJSON(['success' => false, 'message' => 'Invalid request']);
        }

        $jobId = $this->request->getPost('job_id');
        $reason = $this->request->getPost('reason');

        if (empty($reason)) {
            return $this->response->setJSON(['success' => false, 'message' => 'Please provide a rejection reason']);
        }

        $job = $this->jobModel->find($jobId);

        if (!$job) {
            return $this->response->setJSON(['success' => false, 'message' => 'Job not found']);
        }

        // Get employer info
        $employerModel = model(EmployerModel::class);
        $employer = $employerModel->find($job->employer_id);

        // Get job statistics for this employer
        $jobModel = model(JobModel::class);
        $totalJobsPosted = $jobModel->where('employer_id', $employer->id)->countAllResults();
        $pendingJobs = $jobModel->where('employer_id', $employer->id)
            ->where('admin_status', 'pending')
            ->countAllResults();
        $approvedJobs = $jobModel->where('employer_id', $employer->id)
            ->where('admin_status', 'approved')
            ->countAllResults();
        $rejectedJobs = $jobModel->where('employer_id', $employer->id)
            ->where('admin_status', 'rejected')
            ->countAllResults();

        // Get credit service and employer statistics
        $creditService = new \App\Services\CreditService();
        $creditBalance = $creditService->getAvailableCredits($employer->user_id);
        $hasUnlimitedAccess = $creditService->hasUnlimitedAccess($employer->user_id);
        $currentPlan = $creditService->getCurrentPlan($employer->user_id);

        // Get active subscription info
        $subscriptionModel = model(UserSubscriptionModel::class);
        $activeSubscription = $subscriptionModel
            ->where('user_id', $employer->user_id)
            ->where('is_active', 1)
            ->where('ends_at >', date('Y-m-d H:i:s'))
            ->first();

        $planName = null;
        $subscriptionEndsAt = null;
        if ($activeSubscription) {
            $planModel = model(PlanModel::class);
            $plan = $planModel->find($activeSubscription->plan_id);
            $planName = $plan ? $plan->name : null;
            $subscriptionEndsAt = $activeSubscription->ends_at;
        }

        // Update job status
        $this->jobModel->update($jobId, [
            'admin_status' => 'rejected',
            'admin_reviewed_at' => date('Y-m-d H:i:s'),
            'admin_notes' => $reason,
            'status' => 'closed'
        ]);

        $this->auditLog('job_rejected', 'job', (int) $jobId, ['reason' => $reason]);

        // Create in-app notification for employer
        $notificationModel = model(JobNotificationModel::class);
        $notificationModel->createNotification(
            $job->employer_id,
            'job_rejected',
            'Job Update - ' . $job->title,
            "Your job '{$job->title}' was not approved. Reason: " . substr($reason, 0, 100),
            $jobId
        );

        // Rejection email goes through the canonical templated notification
        // (single source of truth: the 'job_rejected' admin email template).
        try {
            $emailService = new \App\Services\EmailNotificationService();
            $emailService->sendJobRejectedNotification($job, $employer, (string) $reason);
        } catch (\Throwable $ex) {
            log_message('error', 'Error sending job rejection email: ' . $ex->getMessage());
        }

        return $this->response->setJSON([
            'success' => true,
            'message' => 'Job rejected successfully',
            'status' => 'rejected'
        ]);
    }

    /**
     * Get job daily analytics for chart
     */
    private function getJobDailyAnalytics($jobId)
    {
        $db = db_connect();
        $data = [];

        for ($i = 6; $i >= 0; $i--) {
            $date = date('Y-m-d', strtotime("-$i days"));
            $label = date('M d', strtotime($date));

            // Count applications for this day
            $applications = $db->table('job_applications')
                ->where('job_id', $jobId)
                ->where('DATE(created_at)', $date)
                ->countAllResults();

            // Count views for this day (from job_clicks table)
            $views = $db->table('job_clicks')
                ->where('job_id', $jobId)
                ->where('DATE(created_at)', $date)
                ->countAllResults();

            $data[] = [
                'date' => $label,
                'applications' => $applications,
                'views' => $views
            ];
        }

        return $data;
    }

    public function editJob(int $id)
    {
        $job = $this->jobModel->find($id);

        if (! $job) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        return view('admin/job-edit', [
            'title'      => 'Edit Job Post',
            'job'        => $job,
            'employers'  => model('EmployerModel')->orderBy('company_name', 'ASC')->findAll(),
            'states'     => model('StateModel')->findAll(),
            'industries' => model('IndustryModel')->findAll(),
            'categories' => model('JobCategoryModel')->findAll(),
            'user'       => $this->auth->user(),
            'admin'      => $this->admin,
        ]);
    }

    public function updateJob(int $id)
    {
        $job = $this->jobModel->find($id);
        if (!$job) {
            return $this->response->setJSON(['success' => false, 'message' => 'Job not found']);
        }

        $postData = $this->request->getPost();

        // Parse Tagify JSON skills if present
        if (isset($postData['skills']) && is_string($postData['skills']) && strpos($postData['skills'], '[{') !== false) {
            $decoded = json_decode($postData['skills'], true);
            if (is_array($decoded)) {
                $postData['skills'] = implode(', ', array_filter(array_column($decoded, 'value')));
            }
        }

        $actionType = $postData['action_type'] ?? 'save';
        $wasAlreadyApproved = ($job->admin_status === 'approved');

        if ($actionType === 'save_approve') {
            $postData['admin_status'] = 'approved';
            $postData['status']       = 'open';
        }

        // Auto update admin_reviewed_at if status updated
        if (isset($postData['admin_status']) && $postData['admin_status'] !== $job->admin_status) {
            $postData['admin_reviewed_at'] = date('Y-m-d H:i:s');
            if ($postData['admin_status'] === 'approved') {
                $postData['status'] = 'open';
            }
        }

        unset($postData['action_type']);

        // Round 59: when the admin renames the job URL (slug) from the SEO
        // Settings card, normalise it, keep it unique, and record the old
        // slug so the old URL 301-redirects to the new one (Home::view_job).
        $slugRenameTo = null;
        if (isset($postData['slug'])) {
            $newSlug = strtolower(trim((string) $postData['slug']));
            $newSlug = trim((string) preg_replace('/[^a-z0-9]+/', '-', $newSlug), '-');
            if ($newSlug === '') {
                $newSlug = (string) $job->slug;
            }
            if ($newSlug !== (string) $job->slug) {
                $dupe = $this->jobModel->where('slug', $newSlug)->where('id !=', $id)->first();
                if ($dupe) {
                    $newSlug .= '-' . $id;
                }
                try {
                    $db = \Config\Database::connect();
                    $db->table('job_slug_history')->insert([
                        'job_id'   => $id,
                        'old_slug' => $job->slug,
                    ]);
                    $this->auditLog('job_slug_changed', 'job', (int) $id, ['old_slug' => $job->slug, 'new_slug' => $newSlug]);
                    $slugRenameTo = $newSlug;
                } catch (\Throwable $ex) {
                    log_message('error', 'Slug history insert failed: ' . $ex->getMessage());
                }
            }
            $postData['slug'] = $newSlug;
        }

        $this->jobModel->update($id, $postData);

        // JobModel's beforeUpdate generateSlug() callback regenerates the
        // slug from the title on every save, which would silently undo an
        // admin rename. Apply an approved rename directly (the query
        // builder does not fire model callbacks).
        if ($slugRenameTo !== null) {
            try {
                $db = \Config\Database::connect();
                $db->table('jobs')->where('id', $id)->update(['slug' => $slugRenameTo]);
            } catch (\Throwable $ex) {
                log_message('error', 'Slug rename apply failed: ' . $ex->getMessage());
            }
        }

        // If job was just approved during edit, trigger approval notifications
        if (!$wasAlreadyApproved && isset($postData['admin_status']) && $postData['admin_status'] === 'approved') {
            try {
                $employerModel = model(EmployerModel::class);
                $employer = $employerModel->find($job->employer_id);

                if ($employer) {
                    $notificationModel = model(JobNotificationModel::class);
                    $notificationModel->createNotification(
                        $job->employer_id,
                        'job_approved',
                        'Job Approved - ' . ($postData['title'] ?? $job->title),
                        "Your job '" . ($postData['title'] ?? $job->title) . "' has been approved and is now live on our platform.",
                        $id
                    );

                    // Approval email goes through the same templated notification
                    // as the Approve button (single source of truth: the
                    // 'job_approved' admin email template).
                    $emailService = new \App\Services\EmailNotificationService();
                    $emailService->sendJobApprovedNotification($job);
                }
            } catch (\Throwable $ex) {
                log_message('error', 'Error sending job approval email during edit: ' . $ex->getMessage());
            }
        }

        $msg = ($actionType === 'save_approve' || (!$wasAlreadyApproved && isset($postData['admin_status']) && $postData['admin_status'] === 'approved'))
            ? 'Job saved and approved successfully!'
            : 'Job updated successfully';

        return $this->response->setJSON([
            'success' => true,
            'message' => $msg
        ]);
    }

    public function updateApplicationStatus()
    {
        if (! $this->request->isAJAX()) {
            return $this->response->setStatusCode(403);
        }

        $data = $this->request->getJSON(true);

        model(\App\Models\JobApplicationModel::class)
            ->update($data['id'], [
                'status' => $data['status'],
            ]);

        $this->auditLog('application_status_changed', 'application', (int) $data['id'], ['status' => $data['status']]);

        return $this->response->setJSON(['success' => true]);
    }

    // Add to your existing admin controller
    public function grantUnlimitedAccess()
    {
        if ($this->request->getMethod() === 'POST') {
            $employerId = $this->request->getPost('employer_id');
            $unlimitedUntil = $this->request->getPost('unlimited_until');

            $employerModel = model(EmployerModel::class);
            $employer = $employerModel->find($employerId);

            if (!$employer) {
                return $this->response->setJSON([
                    'success' => false,
                    'message' => 'Employer not found'
                ]);
            }

            $data = [
                'unlimited_access' => 1,
                'unlimited_until' => $unlimitedUntil ?: null
            ];

            $employerModel->update($employerId, $data);

            // Log the action
            log_message('info', "Unlimited access granted to employer {$employer->company_name} (ID: {$employerId})");

            return $this->response->setJSON([
                'success' => true,
                'message' => 'Unlimited access granted successfully'
            ]);
        }
    }

    public function revokeUnlimitedAccess()
    {
        $employerId = $this->request->getJSON()->employer_id;

        $employerModel = model(EmployerModel::class);
        $employerModel->update($employerId, [
            'unlimited_access' => 0,
            'unlimited_until' => null
        ]);

        return $this->response->setJSON([
            'success' => true,
            'message' => 'Unlimited access revoked'
        ]);
    }

    public function plans()
    {
        $planModel = model(PlanModel::class);

        if ($this->request->getMethod() === 'POST') {
            $id = $this->request->getPost('id');
            $name = trim($this->request->getPost('name'));
            $code = trim($this->request->getPost('code')) ?: strtolower(str_replace(' ', '_', $name));
            $planType = $this->request->getPost('plan_type') ?: 'employer';
            $basePrice = (float) ($this->request->getPost('base_price') ?? 0);
            $monthlyCredits = (int) ($this->request->getPost('monthly_job_credits') ?? 0);
            $duration = (int) ($this->request->getPost('duration') ?? 30);

            if ($planType === 'candidate') {
                $candidateFeaturesRaw = $this->request->getPost('candidate_features') ?? '';
                $candidateFeaturesList = array_filter(array_map('trim', explode(',', $candidateFeaturesRaw)));
                $features = [];
                foreach ($candidateFeaturesList as $f) {
                    $features[$f] = true;
                }
            } else {
                $features = [
                    'featured' => (bool) $this->request->getPost('feat_featured'),
                    'network_blast' => (bool) $this->request->getPost('feat_network_blast'),
                    'anonymous' => (bool) $this->request->getPost('feat_anonymous'),
                    'trust_badge' => (bool) $this->request->getPost('feat_trust_badge'),
                    'priority_support' => (bool) $this->request->getPost('feat_priority_support'),
                    'url_redirect' => (bool) $this->request->getPost('feat_url_redirect'),
                    'ai_resume' => (bool) $this->request->getPost('feat_ai_resume'),
                    'ai_cover_letter' => (bool) $this->request->getPost('feat_ai_cover_letter'),
                    'ai_career_tools' => (bool) $this->request->getPost('feat_ai_career_tools'),
                    'unlimited_applications' => (bool) $this->request->getPost('feat_unlimited_applications'),
                    'candidate_messaging' => (bool) $this->request->getPost('feat_candidate_messaging'),
                    'profile_highlight' => (bool) $this->request->getPost('feat_profile_highlight'),
                    'unlimited_job_postings' => (bool) $this->request->getPost('feat_unlimited_job_postings'),
                ];
            }

            $data = [
                'name' => $name,
                'code' => $code,
                'plan_type' => $planType,
                'base_price' => $basePrice,
                'monthly_job_credits' => $monthlyCredits,
                'features' => json_encode($features),
                'is_active' => (int) ($this->request->getPost('is_active') ?? 1),
            ];

            if ($id) {
                $planModel->update($id, $data);
            } else {
                $planModel->insert($data);
            }

            return redirect()->back()->with('success', 'Plan saved successfully');
        }

        $subscriptionModel = model(UserSubscriptionModel::class);
        $employerModel = model(EmployerModel::class);
        $candidateModel = model(JobSeekerModel::class);
        $bundleModel = model(PlanBundleModel::class);

        $employerPlans = $planModel->whereIn('plan_type', ['employer', 'subscription'])->orderBy('base_price', 'ASC')->findAll();
        
        // Auto-seed default candidate search plans if empty
        if (empty($employerPlans)) {
            $defaultSearchPlans = [
                ['name' => 'Monthly Search Plan', 'code' => 'monthly_search', 'base_price' => 150000.00, 'billing_type' => 'subscription', 'plan_type' => 'employer', 'monthly_job_credits' => 10, 'features' => json_encode(['candidate_search_credits' => 10, 'duration_months' => 1, 'candidate_messaging' => true, 'priority_support' => true]), 'is_active' => 1],
                ['name' => 'Quarterly Search Plan', 'code' => 'quarterly_search', 'base_price' => 250000.00, 'billing_type' => 'subscription', 'plan_type' => 'employer', 'monthly_job_credits' => 35, 'features' => json_encode(['candidate_search_credits' => 35, 'duration_months' => 3, 'candidate_messaging' => true, 'priority_support' => true]), 'is_active' => 1],
                ['name' => 'Semi-Annual Search Plan', 'code' => 'semi_annual_search', 'base_price' => 450000.00, 'billing_type' => 'subscription', 'plan_type' => 'employer', 'monthly_job_credits' => 80, 'features' => json_encode(['candidate_search_credits' => 80, 'duration_months' => 6, 'candidate_messaging' => true, 'priority_support' => true]), 'is_active' => 1],
                ['name' => 'Annual Search Plan', 'code' => 'annual_search', 'base_price' => 750000.00, 'billing_type' => 'subscription', 'plan_type' => 'employer', 'monthly_job_credits' => 180, 'features' => json_encode(['candidate_search_credits' => 180, 'duration_months' => 12, 'candidate_messaging' => true, 'priority_support' => true]), 'is_active' => 1],
            ];
            foreach ($defaultSearchPlans as $dsp) {
                try {
                    $planModel->insert($dsp);
                } catch (\Throwable $e) {}
            }
            $employerPlans = $planModel->whereIn('plan_type', ['employer', 'subscription'])->orderBy('base_price', 'ASC')->findAll();
        }
        $candidatePlans = $planModel->where('plan_type', 'candidate')->orderBy('base_price', 'ASC')->findAll();
        $bundles = $bundleModel->orderBy('job_credits', 'ASC')->findAll();

        $subscriptions = $subscriptionModel
            ->asObject()
            ->select('user_subscriptions.*, plans.name AS plan_name, plans.plan_type, employers.id AS employer_id, employers.company_name, employers.user_id AS emp_user_id, job_seekers.id AS candidate_id, job_seekers.full_name AS candidate_name, job_seekers.user_id AS cand_user_id, users.username, users.user_type, auth_identities.secret AS user_email')
            ->join('plans', 'plans.id = user_subscriptions.plan_id', 'left')
            ->join('employers', 'employers.user_id = user_subscriptions.user_id', 'left')
            ->join('job_seekers', 'job_seekers.user_id = user_subscriptions.user_id', 'left')
            ->join('users', 'users.id = user_subscriptions.user_id', 'left')
            ->join('auth_identities', 'auth_identities.user_id = user_subscriptions.user_id', 'left')
            ->orderBy('user_subscriptions.ends_at', 'ASC')
            ->findAll();

        $planStats = $subscriptionModel
            ->select('plans.name, plans.plan_type, COUNT(user_subscriptions.id) AS total')
            ->join('plans', 'plans.id = user_subscriptions.plan_id')
            ->groupBy('plans.id')
            ->findAll();

        $db = db_connect();
        $year = date('Y');
        $revenue = $db->table('payments')
            ->select('MONTH(created_at) AS month, SUM(amount_paid) AS total')
            ->where('YEAR(created_at)', $year)
            ->where('status', 'paid')
            ->groupBy('MONTH(created_at)')
            ->get()->getResultArray();

        $monthlyRevenue = array_fill(1, 12, 0);
        foreach ($revenue as $row) {
            $monthlyRevenue[(int)$row['month']] = (float)$row['total'];
        }

        $employersWithUnlimited = $employerModel
            ->where('unlimited_access', 1)
            ->findAll();

        $allEmployers = $employerModel->findAll();
        $allCandidates = $candidateModel->findAll();

        $isFreeMode = is_site_free_mode();

        return view('admin/plans', [
            'title' => 'Plans & Subscriptions',
            'user' => $this->auth->user(),
            'admin' => $this->admin,
            'employerPlans' => $employerPlans,
            'candidatePlans' => $candidatePlans,
            'bundles' => $bundles,
            'subscriptions' => $subscriptions,
            'planStats' => $planStats,
            'monthlyRevenue' => $monthlyRevenue,
            'employersWithUnlimited' => $employersWithUnlimited,
            'allEmployers' => $allEmployers,
            'allCandidates' => $allCandidates,
            'isFreeMode' => $isFreeMode,
        ]);
    }

    public function deletePlan($id)
    {
        $planModel = model(PlanModel::class);
        $plan = $planModel->find($id);

        if (!$plan) {
            return $this->response->setJSON(['success' => false, 'message' => 'Plan not found']);
        }

        $activeSubs = model(UserSubscriptionModel::class)
            ->where('plan_id', $id)
            ->where('is_active', 1)
            ->countAllResults();

        if ($activeSubs > 0) {
            return $this->response->setJSON(['success' => false, 'message' => "Cannot delete: {$activeSubs} active subscriptions"]);
        }

        $planModel->delete($id);
        return $this->response->setJSON(['success' => true, 'message' => 'Plan deleted']);
    }

    public function toggleFreeMode()
    {
        if (!auth()->user()->inGroup('admin')) {
            return $this->response->setJSON(['success' => false, 'message' => 'Unauthorized']);
        }

        $current = is_site_free_mode();
        $newValue = !$current;

        set_site_setting('site_free_mode', $newValue ? 'true' : 'false');

        return $this->response->setJSON([
            'success'    => true,
            'isFreeMode' => $newValue,
            'message'    => "Site Free Access " . ($newValue ? 'enabled' : 'disabled') . ' (Saved to Database Configuration)'
        ]);
    }

    public function features()
    {
        $paystackSecret = paystack_secret_key();
        $paystackSecretMasked = $paystackSecret ? str_repeat('•', 8) . substr($paystackSecret, -4) : '';
        $paystackSecretSource = '';
        if ($paystackSecret) {
            $paystackSecretSource = ! empty(setting('Site.paystack_secret_key')) ? 'settings' : 'env';
        }

        $data = [
            'title'                     => 'Feature Management',
            'feature_webinars'          => get_site_setting('feature_webinars', true),
            'feature_elearning'         => get_site_setting('feature_elearning', true),
            'feature_ai_resume'         => get_site_setting('feature_ai_resume', true),
            'feature_ai_career_tools'   => get_site_setting('feature_ai_career_tools', true),
            'ai_tools_paid_mode'        => is_ai_tools_paid_mode(),
            'feature_messaging'         => get_site_setting('feature_messaging', true),
            'feature_referrals'         => get_site_setting('feature_referrals', true),
            'email_use_queue'           => get_site_setting('email_use_queue', true),
            'site_free_mode'            => is_site_free_mode(),
            'cv_review_pro_price'       => (int) get_site_setting('cv_review_pro_price', 15000),
            'cv_review_prem_price'      => (int) get_site_setting('cv_review_prem_price', 30000),
            'cv_review_mode'            => get_site_setting('cv_review_mode', 'semi'),
            'paystack_public_key'       => paystack_public_key() ?? '',
            'paystack_secret_key_masked' => $paystackSecretMasked,
            'paystack_secret_key_source' => $paystackSecretSource,
        ];

        return view('admin/feature_settings', $data);
    }

    public function saveFeatures()
    {
        $keys = [
            'feature_webinars',
            'feature_elearning',
            'feature_ai_resume',
            'feature_ai_career_tools',
            'ai_tools_paid_mode',
            'feature_messaging',
            'feature_referrals',
            'email_use_queue',
            'site_free_mode',
            'cv_review_pro_price',
            'cv_review_prem_price',
            'cv_review_mode',
        ];

        foreach ($keys as $key) {
            if ($key === 'cv_review_mode') {
                $val = $this->request->getPost($key) === 'auto' ? 'auto' : 'semi';
            } elseif ($key === 'cv_review_pro_price' || $key === 'cv_review_prem_price') {
                $val = (int)$this->request->getPost($key);
            } else {
                $val = $this->request->getPost($key) ? 'true' : 'false';
            }
            set_site_setting($key, (string)$val);
        }

        // Payment gateway keys (Paystack). The public key is saved as
        // entered (clearing it reverts to the .env value). The secret key
        // is only replaced when a new value is submitted: the field is
        // never rendered back in full, so an empty submission keeps the
        // currently stored key.
        set_site_setting('paystack_public_key', trim((string) $this->request->getPost('paystack_public_key')));

        $paystackSecretKey = trim((string) $this->request->getPost('paystack_secret_key'));
        if ($paystackSecretKey !== '') {
            set_site_setting('paystack_secret_key', $paystackSecretKey);
        }

        $this->auditLog('feature_settings_updated', 'settings');

        return redirect()->back()->with('success', 'Feature settings updated and saved to Database Configuration.');
    }

    /**
     * Chatbot Settings Page
     */
    public function chatbotSettings()
    {
        $data = [
            'title' => 'Chatbot Management',
            'chatbot_enabled' => get_site_setting('chatbot_enabled', true),
            'chatbot_welcome_message' => get_site_setting('chatbot_welcome_message', 'Hello! How can I help you today?'),
            'chatbot_suggestions' => get_site_setting('chatbot_suggestions', 'Browse Jobs,Post a Job,Resume Builder,Career Advice'),
        ];

        return view('admin/chatbot_settings', $data);
    }

    /**
     * Save Chatbot Settings
     */
    public function saveChatbotSettings()
    {
        $updates = [
            'chatbot_enabled' => $this->request->getPost('chatbot_enabled') ? 'true' : 'false',
            'chatbot_welcome_message' => trim($this->request->getPost('chatbot_welcome_message') ?? 'Hello! How can I help you today?'),
            'chatbot_suggestions' => trim($this->request->getPost('chatbot_suggestions') ?? 'Browse Jobs,Post a Job,Resume Builder,Career Advice'),
        ];

        foreach ($updates as $key => $value) {
            set_site_setting($key, (string)$value);
        }

        return redirect()->back()->with('success', 'Chatbot settings updated and saved to Database Configuration.');
    }


    public function bundles()
    {
        $bundleModel = model(PlanBundleModel::class);

        if ($this->request->getMethod() === 'POST') {

            $id       = $this->request->getPost('id');
            $name     = trim($this->request->getPost('name'));
            // $code     = trim($this->request->getPost('code'));
            $slug     = trim($this->request->getPost('slug'));
            $credits  = (int) $this->request->getPost('job_credits');   // Changed to match your model
            $price    = (float) $this->request->getPost('price');
            $cost     = (float) $this->request->getPost('price_per_credit');
            $isBest   = (bool) $this->request->getPost('is_best_value');

            // Basic validation
            if ($credits <= 0 || $price <= 0) {
                return $this->response->setJSON([
                    'success' => false,
                    'message' => 'Credits and Price must be greater than zero.'
                ]);
            }

            if (empty($name) || empty($slug)) {
                return $this->response->setJSON([
                    'success' => false,
                    'message' => 'Name and Code are required.'
                ]);
            }

            if ($id) {
                $data = [
                    'name'            => $name,
                    'slug'            => $slug ?: strtolower(str_replace(' ', '-', $name)),
                    // 'code'            => $code,
                    'price'           => $price,
                    'job_credits'     => $credits,
                    'price_per_credit' => $cost ? round($cost, 2) : round($price / $credits, 2),
                    'is_best_value'   => $isBest,
                    'is_active'       => 1
                ];
                $bundleModel->update($id, $data);
            } else {
                $data = [
                    'name'            => $name,
                    'slug'            => $slug ?: strtolower(str_replace(' ', '-', $name)),
                    // 'code'            => $code,
                    'price'           => $price,
                    'job_credits'     => $credits,
                    'price_per_credit' => $cost ? round($cost, 2) : round($price / $credits, 2),
                    'is_best_value'   => $isBest,
                    'is_active'       => 1
                ];
                $bundleModel->insert($data);
            }

            return $this->response->setJSON([
                'success' => true,
                'message' => 'Bundle saved successfully'
            ]);
        }

        /* -------------------------------------------------
     * GET - Show Bundles Page
     * ------------------------------------------------- */
        return redirect()->to(base_url('admin/plans#bundleTab'));
    }

    public function assignPlan()
    {
        if ($this->request->getMethod() !== 'POST') {
            return redirect()->back();
        }

        $userId = $this->request->getPost('user_id') ?: $this->request->getPost('employer_id');
        $startsAt = $this->request->getPost('starts_at') ?: $this->request->getPost('start_date');
        $endsAt = $this->request->getPost('ends_at') ?: $this->request->getPost('end_date');

        if (!$userId || !$startsAt) {
            return $this->response->setJSON([
                'success' => false,
                'message' => 'User ID and Start Date are required'
            ]);
        }

        $planModel = model(PlanModel::class);
        $subModel  = model(UserSubscriptionModel::class);

        $plan = $planModel->find($this->request->getPost('plan_id'));
        if (!$plan) {
            return $this->response->setJSON([
                'success' => false,
                'message' => 'Plan not found'
            ]);
        }

        // 🚫 Block paid plans
        if (($plan->base_price ?? 0) > 0) {
            return $this->response->setJSON([
                'success' => false,
                'message' => 'Paid plans must be purchased via Paystack'
            ]);
        }

        // Deactivate existing subscription
        $subModel->where('user_id', $userId)
            ->set(['is_active' => 0])
            ->update();

        // Assign new subscription
        $subModel->insert([
            'user_id'    => $userId,
            'plan_id'    => $plan->id,
            'starts_at'  => $startsAt,
            'ends_at'    => $endsAt ?: null,
            'is_active'  => 1,
        ]);

        return $this->response->setJSON([
            'success' => true,
            'message' => 'Subscription assigned successfully'
        ]);
    }

    // Blogs
    public function blogs()
    {
        helper('text');

        $blogModel = new BlogModel();
        $data = [
            'title' => 'Blogs',
            'user' => $this->auth->user(),
            'admin' => $this->admin,
            'blogs' => $blogModel->orderBy('created_at', 'DESC')->findAll(),
        ];
        return view('admin/blogs', $data);
    }

    /**
     * Category suggestions for the blog editor's datalist: sensible defaults
     * merged with the distinct category names already used by posts. Falls
     * back to the defaults alone if the lookup fails for any reason.
     */
    private function blogCategorySuggestions(): array
    {
        $defaults = ['Career Tips', 'Job Search', 'Career Advice', 'Workplace', 'Interviews'];

        try {
            $rows = (new BlogModel())
                ->select('category')
                ->distinct()
                ->where('category IS NOT NULL')
                ->where('category !=', '')
                ->orderBy('category', 'ASC')
                ->findAll();

            foreach ($rows as $row) {
                $category = trim((string) ($row->category ?? ''));
                if ($category !== '' && ! in_array($category, $defaults, true)) {
                    $defaults[] = $category;
                }
            }
        } catch (\Throwable $e) {
            log_message('error', 'Blog category lookup failed: ' . $e->getMessage());
        }

        return $defaults;
    }

    public function createBlog()
    {
        $data = [
            'title' => 'Create Blog',
            'user' => $this->auth->user(),
            'admin' => $this->admin,
            'blog' => null,
            'blogCategories' => $this->blogCategorySuggestions()
        ];
        return view('admin/blog_editor', $data);
    }

    public function editBlog($id)
    {
        $model = new BlogModel();
        $blog = $model->find($id);
        if (!$blog) {
            return redirect()->to('admin/blogs')->with('error', 'Blog not found');
        }
        $data = [
            'title' => 'Edit Blog',
            'user' => $this->auth->user(),
            'admin' => $this->admin,
            'blog' => $blog,
            'blogCategories' => $this->blogCategorySuggestions()
        ];
        return view('admin/blog_editor', $data);
    }

    public function saveBlog()
    {
        if (! $this->request->isAJAX()) {
            return $this->response->setStatusCode(ResponseInterface::HTTP_FORBIDDEN);
        }

        // -------------------------------------------------
        // 1. Validate thumbnail
        // -------------------------------------------------
        $rules = [
            'thumbnail' => [
                'label' => 'Thumbnail',
                'rules' => 'if_exist|is_image[thumbnail]|mime_in[thumbnail,image/jpg,image/jpeg,image/png,image/webp]|max_size[thumbnail,2048]',
            ],
        ];

        if (! $this->validate($rules)) {
            return $this->response->setJSON([
                'success' => false,
                'message' => $this->validator->getError('thumbnail'),
            ]);
        }

        $model = new BlogModel();
        $allowed = ['id', 'title', 'slug', 'content', 'excerpt', 'meta_title', 'meta_description', 'meta_keywords', 'status', 'category', 'tags', 'is_featured', 'existing_thumbnail'];
        $data  = $this->request->getPost($allowed);
        $data['admin_id'] = $this->admin->id;

        // Category / tags / featured: these were previously whitelisted as
        // category_id/tags/is_featured here but silently discarded because
        // BlogModel::$allowedFields did not list them. The public views read
        // a category NAME string ($blog->category), so persist 'category',
        // and normalize the three fields for the model.
        $data['category']    = trim((string) ($data['category'] ?? ''));
        $data['category']    = $data['category'] !== '' ? $data['category'] : null;
        $data['tags']        = trim((string) ($data['tags'] ?? ''));
        $data['tags']        = $data['tags'] !== '' ? $data['tags'] : null;
        $data['is_featured'] = ! empty($data['is_featured']) ? 1 : 0;

        // -------------------------------------------------
        // 2. SLUG UNIQUENESS (AUTO-APPEND)
        // -------------------------------------------------
        $baseSlug = $data['slug'];
        $slug     = $baseSlug;
        $counter  = 0;

        while (
            $model->where('slug', $slug)
            ->where('id !=', $data['id'] ?? 0)
            ->countAllResults() > 0
        ) {
            $counter++;
            $slug = $baseSlug . '-' . substr(bin2hex(random_bytes(3)), 0, 5);
        }

        $data['slug'] = $slug;

        // -------------------------------------------------
        // 3. Thumbnail Upload
        // -------------------------------------------------
        $file         = $this->request->getFile('thumbnail');
        $oldThumbnail = $data['existing_thumbnail'] ?? null;

        if ($file && $file->isValid() && ! $file->hasMoved()) {

            // ---------------- CLOUDINARY (PRIMARY) ----------------
            if (
                env('CLOUDINARY_NAME') &&
                env('CLOUDINARY_API_KEY') &&
                env('CLOUDINARY_API_SECRET')
            ) {
                $cloudinary = new \Cloudinary\Cloudinary([
                    'cloud' => [
                        'cloud_name' => env('CLOUDINARY_NAME'),
                        'api_key'    => env('CLOUDINARY_API_KEY'),
                        'api_secret' => env('CLOUDINARY_API_SECRET'),
                    ],
                ]);

                $upload = $cloudinary->uploadApi()->upload(
                    $file->getRealPath(),
                    [
                        'folder' => 'blogs',
                        'resource_type' => 'image',
                        'format' => 'webp',
                        'quality' => 'auto',
                        'verify' => false
                    ]
                );

                $data['thumbnail'] = $upload['secure_url'];
            } else {
                // ---------------- LOCAL FALLBACK ----------------
                $uploadPath = FCPATH . 'uploads/blogs';
                if (! is_dir($uploadPath)) {
                    mkdir($uploadPath, 0777, true);
                }

                $newName = $file->getRandomName();
                $file->move($uploadPath, $newName);

                $fullPath = $uploadPath . '/' . $newName;
                $webpPath = $this->convertToWebP($fullPath);

                $data['thumbnail'] = base_url(
                    'uploads/blogs/' . basename($webpPath ?? $newName)
                );
            }

            // -------------------------------------------------
            // 4. Delete old LOCAL thumbnail only
            // -------------------------------------------------
            if (
                $oldThumbnail &&
                str_contains($oldThumbnail, base_url('uploads/blogs'))
            ) {
                $oldPath = FCPATH . str_replace(base_url('/'), '', $oldThumbnail);
                if (is_file($oldPath)) {
                    unlink($oldPath);
                }
            }
        } else {
            $data['thumbnail'] = $oldThumbnail ?? null;
        }

        unset($data['existing_thumbnail']);

        if (
            ($data['status'] ?? 'draft') === 'draft' &&
            empty($data['preview_token'])
        ) {
            $data['preview_token'] = bin2hex(random_bytes(24));
        }

        // -------------------------------------------------
        // 5. Insert or Update
        // -------------------------------------------------
        if (! empty($data['id'])) {
            $model->update($data['id'], $data);
            return $this->response->setJSON([
                'success' => true,
                'message' => 'Blog updated successfully',
            ]);
        }

        $model->insert($data);

        return $this->response->setJSON([
            'success' => true,
            'message' => 'Blog created successfully',
        ]);
    }

    public function previewBlog($token)
    {
        $blog = (new BlogModel())
            ->where('preview_token', $token)
            ->first();

        if (! $blog) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        return view('blog-post', [
            'blog'      => $blog,
            'isPreview' => true,
        ]);
    }

    public function deleteBlog($id)
    {
        if (! $this->request->isAJAX()) {
            return $this->response->setStatusCode(ResponseInterface::HTTP_FORBIDDEN);
        }

        $model = new BlogModel();
        $blog  = $model->find($id);

        if (! $blog) {
            return $this->response->setJSON([
                'success' => false,
                'message' => 'Blog not found',
            ]);
        }

        // Delete local thumbnail only
        if (
            ! empty($blog->thumbnail) &&
            str_contains($blog->thumbnail, base_url('uploads/blogs'))
        ) {
            $path = FCPATH . str_replace(base_url('/'), '', $blog->thumbnail);
            if (is_file($path)) {
                unlink($path);
            }
        }

        $model->delete($id);

        return $this->response->setJSON([
            'success' => true,
            'message' => 'Blog deleted successfully',
        ]);
    }

    public function uploadEditorImage()
    {
        if (! $this->request->isAJAX()) {
            return $this->response->setStatusCode(ResponseInterface::HTTP_FORBIDDEN);
        }

        $file = $this->request->getFile('image');

        if (! $file || ! $file->isValid() || ! $file->isImage()) {
            return $this->response->setJSON([
                'success' => false,
                'message' => 'Invalid image upload',
            ]);
        }

        if ($file->getSizeByUnit('mb') > 2) {
            return $this->response->setJSON([
                'success' => false,
                'message' => 'Image size must not exceed 2MB',
            ]);
        }

        // ---------------- CLOUDINARY ----------------
        if (
            env('CLOUDINARY_NAME') &&
            env('CLOUDINARY_API_KEY') &&
            env('CLOUDINARY_API_SECRET')
        ) {
            $cloudinary = new \Cloudinary\Cloudinary([
                'cloud' => [
                    'cloud_name' => env('CLOUDINARY_NAME'),
                    'api_key'    => env('CLOUDINARY_API_KEY'),
                    'api_secret' => env('CLOUDINARY_API_SECRET'),
                ],
            ]);

            $upload = $cloudinary->uploadApi()->upload(
                $file->getRealPath(),
                [
                    'folder' => 'blogs/editor',
                    'resource_type' => 'image',
                    'quality' => 'auto',
                    'format' => 'webp',
                ]
            );

            $url = $upload['secure_url'];
        } else {
            // Local fallback
            $path = FCPATH . 'uploads/blogs/editor';
            if (! is_dir($path)) {
                mkdir($path, 0777, true);
            }

            $name = $file->getRandomName();
            $file->move($path, $name);
            $url = base_url('uploads/blogs/editor/' . $name);
        }

        return $this->response->setJSON([
            'success' => true,
            'url'     => $url,
        ]);
     }

    public function uploadEditorImageCk4()
    {
        $file = $this->request->getFile('upload'); // CKEditor sends file as 'upload'
        if (!$file || !$file->isValid() || !$file->isImage()) {
            $funcNum = $this->request->getGet('CKEditorFuncNum');
            return $this->response->setBody("<script type='text/javascript'>window.parent.CKEDITOR.tools.callFunction($funcNum, '', 'Invalid image upload');</script>");
        }

        if ($file->getSizeByUnit('mb') > 2) {
            $funcNum = $this->request->getGet('CKEditorFuncNum');
            return $this->response->setBody("<script type='text/javascript'>window.parent.CKEDITOR.tools.callFunction($funcNum, '', 'Image size must not exceed 2MB');</script>");
        }

        // ---------------- CLOUDINARY ----------------
        if (
            env('CLOUDINARY_NAME') &&
            env('CLOUDINARY_API_KEY') &&
            env('CLOUDINARY_API_SECRET')
        ) {
            $cloudinary = new \Cloudinary\Cloudinary([
                'cloud' => [
                    'cloud_name' => env('CLOUDINARY_NAME'),
                    'api_key'    => env('CLOUDINARY_API_KEY'),
                    'api_secret' => env('CLOUDINARY_API_SECRET'),
                ],
            ]);

            $upload = $cloudinary->uploadApi()->upload(
                $file->getRealPath(),
                [
                    'folder' => 'blogs/editor',
                    'resource_type' => 'image',
                    'quality' => 'auto',
                    'format' => 'webp',
                ]
            );

            $url = $upload['secure_url'];
        } else {
            // Local fallback
            $path = FCPATH . 'uploads/blogs/editor';
            if (! is_dir($path)) {
                mkdir($path, 0777, true);
            }

            $name = $file->getRandomName();
            $file->move($path, $name);
            $url = base_url('uploads/blogs/editor/' . $name);
        }

        $funcNum = $this->request->getGet('CKEditorFuncNum');
        return $this->response->setBody("<script type='text/javascript'>window.parent.CKEDITOR.tools.callFunction($funcNum, '$url', 'Image uploaded successfully');</script>");
    }

    /**
     * Generate a full blog post draft using AI (two-step).
     * Step 1 – metadata JSON (title, slug, excerpt, meta fields).
     * Step 2 – HTML body content as plain text (avoids JSON-encoding HTML).
     * Accepts POST: prompt (string), tone (string).
     * Returns JSON: { success, title, slug, excerpt, content, meta_title, meta_description }
     */
    public function aiGenerateBlog()
    {
        if (! $this->request->isAJAX()) {
            return $this->response->setStatusCode(403);
        }

        $prompt = trim((string) ($this->request->getPost('prompt') ?? ''));
        $tone   = trim((string) ($this->request->getPost('tone')   ?? 'professional'));

        if (empty($prompt)) {
            return $this->response->setJSON([
                'success' => false,
                'message' => 'Please provide a topic or prompt for the blog post.',
            ]);
        }

        $aiService = new \App\Services\AiService();

        // ── STEP 1: Generate metadata only (small, clean JSON) ──────────────
        $metaPrompt  = "You are an SEO and content expert. Given the blog topic below, produce ONLY a raw JSON object (no markdown fences, no extra text) with exactly these keys:\n";
        $metaPrompt .= '{"title":"","slug":"","excerpt":"","meta_title":"","meta_description":""}' . "\n\n";
        $metaPrompt .= "Rules:\n";
        $metaPrompt .= "- title: compelling blog title, max 70 characters\n";
        $metaPrompt .= "- slug: lowercase, hyphens only, max 80 characters\n";
        $metaPrompt .= "- excerpt: 1-2 sentence teaser, max 180 characters, plain text\n";
        $metaPrompt .= "- meta_title: SEO title, max 60 characters\n";
        $metaPrompt .= "- meta_description: SEO description, max 160 characters, plain text\n";
        $metaPrompt .= "- Tone: {$tone}\n";
        $metaPrompt .= "Topic: {$prompt}";

        $metaRaw = $aiService->generate($metaPrompt);

        // Parse the metadata JSON
        $meta = null;
        if (is_string($metaRaw)) {
            // Strip any markdown code fences
            $cleaned = preg_replace('/^```(?:json)?\s*/i', '', trim($metaRaw));
            $cleaned = preg_replace('/\s*```\s*$/i', '', trim($cleaned));
            $meta    = json_decode(trim($cleaned), true);

            // Fallback: extract first {...} object from response
            if (! is_array($meta)) {
                if (preg_match('/\{[^{}]*\}/s', $cleaned, $m)) {
                    $meta = json_decode($m[0], true);
                }
            }
        }

        if (! is_array($meta) || empty($meta['title'])) {
            return $this->response->setJSON([
                'success' => false,
                'message' => 'AI could not generate blog metadata. Please try a different topic.',
            ]);
        }

        // Sanitise metadata fields
        $title           = trim(strip_tags((string) ($meta['title']            ?? '')));
        $slug            = trim(strip_tags((string) ($meta['slug']             ?? '')));
        $excerpt         = trim(strip_tags((string) ($meta['excerpt']          ?? '')));
        $metaTitle       = trim(strip_tags((string) ($meta['meta_title']       ?? $title)));
        $metaDescription = trim(strip_tags((string) ($meta['meta_description'] ?? $excerpt)));

        // Auto-generate slug from title if empty
        if (empty($slug) && ! empty($title)) {
            $slug = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($title)), '-');
        }

        // ── STEP 2: Generate the full HTML body separately ───────────────────
        $bodyPrompt  = "You are a professional content writer. Write a complete blog post body in clean HTML.\n";
        $bodyPrompt .= "Topic: {$prompt}\n";
        $bodyPrompt .= "Title: {$title}\n";
        $bodyPrompt .= "Tone: {$tone}\n\n";
        $bodyPrompt .= "Requirements:\n";
        $bodyPrompt .= "- Output ONLY the HTML body — no <html>, <head>, or <body> tags\n";
        $bodyPrompt .= "- Use h2, h3, p, ul, ol, li, strong, em tags only\n";
        $bodyPrompt .= "- No inline styles, no class attributes, no script or style tags\n";
        $bodyPrompt .= "- Aim for 600–900 words, engaging and well-structured\n";
        $bodyPrompt .= "- Start directly with an <h2> or <p> — no introduction like 'Here is your blog post:'";

        $content = $aiService->generate($bodyPrompt);

        // Strip any accidental markdown fences from the HTML body
        if (is_string($content)) {
            $content = preg_replace('/^```(?:html)?\s*/i', '', trim($content));
            $content = preg_replace('/\s*```\s*$/i', '', trim($content));
            $content = trim($content);
        }

        if (empty($content) || ! is_string($content)) {
            return $this->response->setJSON([
                'success' => false,
                'message' => 'AI could not generate the blog body. Metadata was created — please try again.',
            ]);
        }

        return $this->response->setJSON([
            'success'          => true,
            'title'            => $title,
            'slug'             => $slug,
            'excerpt'          => $excerpt,
            'content'          => $content,
            'meta_title'       => $metaTitle,
            'meta_description' => $metaDescription,
        ]);
    }

    /**
     * Generate an image using AI or fallback service based on a prompt.
     * Returns JSON with 'success' and 'url' fields.
     */
    public function aiGenerateImage()
    {
        if (! $this->request->isAJAX()) {
            return $this->response->setStatusCode(403);
        }

        $prompt = trim((string) ($this->request->getPost('prompt') ?? ''));
        $style  = trim((string) ($this->request->getPost('style') ?? 'photo'));

        if (empty($prompt)) {
            return $this->response->setJSON([
                'success' => false,
                'message' => 'Please provide an image description.'
            ]);
        }

        // Try Gemini image generation if key is set (placeholder – actual endpoint may differ)
        $geminiKey = env('GEMINI_API_KEY');
        if ($geminiKey) {
            try {
                $client = \Config\Services::curlrequest();
                $url = "https://generativelanguage.googleapis.com/v1beta/models/gemini-3.8-flash:generateContent?key=" . $geminiKey;
                $payload = [
                    'contents' => [
                        [
                            'parts' => [
                                ['text' => "Generate a $style image URL for the following description: $prompt. Respond ONLY with a direct HTTPS image URL."]
                            ]
                        ]
                    ]
                ];
                $response = $client->post($url, [
                    'headers' => ['Content-Type' => 'application/json'],
                    'json'    => $payload
                ]);
                if ($response->getStatusCode() === 200) {
                    $data = json_decode($response->getBody(), true);
                    $text = $data['candidates'][0]['content']['parts'][0]['text'] ?? '';
                    $imageUrl = trim($text);
                    if (filter_var($imageUrl, FILTER_VALIDATE_URL)) {
                        return $this->response->setJSON([
                            'success' => true,
                            'url'     => $imageUrl
                        ]);
                    }
                }
            } catch (\Exception $e) {
                // fall back to Unsplash
            }
        }

        // Fallback: Unsplash random image based on search terms extracted from prompt
        $search = urlencode($prompt);
        $unsplashUrl = "https://source.unsplash.com/800x600/?" . $search;
        return $this->response->setJSON([
            'success' => true,
            'url'     => $unsplashUrl
        ]);
    }


    public function checkTitle()
    {
        if (! $this->request->isAJAX()) {
            return $this->response->setStatusCode(403);
        }

        $title = trim($this->request->getPost('title'));
        $id    = (int) ($this->request->getPost('id') ?? 0);

        if ($title === '') {
            return $this->response->setJSON(['valid' => false]);
        }

        $blogModel = new BlogModel();

        $baseTitle = $title;
        $counter   = 1;

        while (
            $blogModel
            ->where('title', $title)
            ->where('id !=', $id)
            ->countAllResults() > 0
        ) {
            $title = $baseTitle . ' (' . $counter++ . ')';
        }

        return $this->response->setJSON([
            'valid' => $title === $baseTitle,
            'title' => $title,
        ]);
    }

    public function checkSlug()
    {
        if (! $this->request->isAJAX()) {
            return $this->response->setStatusCode(403);
        }

        $slug = trim($this->request->getPost('slug'));
        $id   = (int) ($this->request->getPost('id') ?? 0);

        if ($slug === '') {
            return $this->response->setJSON(['valid' => false]);
        }

        $blogModel = new BlogModel();

        $exists = $blogModel
            ->where('slug', $slug)
            ->where('id !=', $id)
            ->countAllResults() > 0;

        if (! $exists) {
            return $this->response->setJSON([
                'valid' => true,
                'slug'  => $slug,
            ]);
        }

        // Append random characters until unique
        do {
            $newSlug = $slug . '-' . substr(bin2hex(random_bytes(3)), 0, 6);
            $exists = $blogModel
                ->where('slug', $newSlug)
                ->where('id !=', $id)
                ->countAllResults() > 0;
        } while ($exists);

        return $this->response->setJSON([
            'valid' => false,
            'slug'  => $newSlug,
        ]);
    }

    private function convertToWebP(string $sourcePath): ?string
    {
        $info = getimagesize($sourcePath);
        if (! $info) return null;

        switch ($info['mime']) {
            case 'image/jpeg':
                $image = imagecreatefromjpeg($sourcePath);
                break;
            case 'image/png':
                $image = imagecreatefrompng($sourcePath);
                imagepalettetotruecolor($image);
                imagealphablending($image, true);
                imagesavealpha($image, true);
                break;
            default:
                return null;
        }

        $webpPath = preg_replace('/\.(jpg|jpeg|png)$/i', '.webp', $sourcePath);
        imagewebp($image, $webpPath, 80);
        imagedestroy($image);

        unlink($sourcePath);

        return $webpPath;
    }

    /* Normalize results */
    private function normalizeGenderStats(array $rows): array
    {
        $data = ['male' => 0, 'female' => 0];

        foreach ($rows as $row) {
            $key = strtolower((string) ($row->gender ?? ''));
            if (isset($data[$key])) {
                $data[$key] = (int) $row->total;
            }
        }
        return $data;
    }

    private function paystackPost($endpoint, $data)
    {
        $key = paystack_secret_key();

        $curl = curl_init();

        curl_setopt_array($curl, [
            CURLOPT_URL => "https://api.paystack.co" . $endpoint,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => [
                "Authorization: Bearer $key",
                "Content-Type: application/json"
            ],
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($data)
        ]);

        $res = curl_exec($curl);
        curl_close($curl);

        return json_decode($res);
    }

    // Testimonials
    public function testimonials()
    {
        $perPage = 20; // adjust as needed

        $testimonialModel = model('TestimonialModel');

        $data = [
            'title'        => 'Testimonials',
            'user'         => $this->auth->user(),
            'admin'        => $this->admin,
            'testimonials' => $testimonialModel
                ->orderBy('created_at', 'DESC')
                ->paginate($perPage),
            'pager'        => $testimonialModel->pager,
        ];
        return view('admin/testimonials', $data);
    }

    public function saveTestimonial()
    {
        if (! $this->request->isAJAX()) {
            return $this->response
                ->setStatusCode(ResponseInterface::HTTP_FORBIDDEN);
        }

        // -------------------------------------------------
        // 1. Validate Avatar
        // -------------------------------------------------
        $rules = [
            'avatar' => [
                'label' => 'Avatar',
                'rules' => 'if_exist|is_image[avatar]|mime_in[avatar,image/jpg,image/jpeg,image/png,image/webp]|max_size[avatar,2048]',
            ],
            'name'    => 'required|min_length[2]|max_length[150]',
            'message' => 'required|min_length[5]',
            'rating'  => 'required|integer|greater_than_equal_to[1]|less_than_equal_to[5]',
            'status'  => 'required|in_list[active,inactive]',
            'is_featured' => 'permit_empty|in_list[0,1]',
        ];

        if (! $this->validate($rules)) {
            return $this->response->setJSON([
                'success' => false,
                'message' => implode(', ', $this->validator->getErrors()),
            ]);
        }

        $model = new TestimonialModel();
        $data  = $this->request->getPost();

        // -------------------------------------------------
        // 2. Avatar Upload
        // -------------------------------------------------
        $file      = $this->request->getFile('avatar');
        $oldAvatar = $data['existing_avatar'] ?? null;

        if ($file && $file->isValid() && ! $file->hasMoved()) {

            // ---------------- CLOUDINARY (PRIMARY) ----------------
            if (
                env('CLOUDINARY_NAME') &&
                env('CLOUDINARY_API_KEY') &&
                env('CLOUDINARY_API_SECRET')
            ) {
                $cloudinary = new \Cloudinary\Cloudinary([
                    'cloud' => [
                        'cloud_name' => env('CLOUDINARY_NAME'),
                        'api_key'    => env('CLOUDINARY_API_KEY'),
                        'api_secret' => env('CLOUDINARY_API_SECRET'),
                    ],
                ]);

                $upload = $cloudinary->uploadApi()->upload(
                    $file->getRealPath(),
                    [
                        'folder'        => 'testimonials',
                        'resource_type' => 'image',

                        // --- AUTO CROP TO SQUARE ---
                        'aspect_ratio'  => '1:1',
                        'crop'          => 'fill',
                        'gravity'       => 'face',

                        // --- OPTIMIZATION ---
                        'format'        => 'webp',
                        'quality'       => 'auto',
                        'fetch_format'  => 'auto',

                        'verify'        => false,
                    ]
                );

                $data['avatar'] = $upload['secure_url'];
            } else {
                // ---------------- LOCAL FALLBACK ----------------
                $uploadPath = FCPATH . 'uploads/testimonials';
                if (! is_dir($uploadPath)) {
                    mkdir($uploadPath, 0777, true);
                }

                $newName = $file->getRandomName();
                $file->move($uploadPath, $newName);

                $data['avatar'] = base_url('uploads/testimonials/' . $newName);
            }

            // -------------------------------------------------
            // 3. Delete old LOCAL avatar only
            // -------------------------------------------------
            if (
                $oldAvatar &&
                str_contains($oldAvatar, base_url('uploads/testimonials'))
            ) {
                $oldPath = FCPATH . str_replace(base_url('/'), '', $oldAvatar);
                if (is_file($oldPath)) {
                    unlink($oldPath);
                }
            }
        } else {
            $data['avatar'] = $oldAvatar ?? null;
        }

        unset($data['existing_avatar']);

        // -------------------------------------------------
        // 4. Normalize Fields
        // -------------------------------------------------
        $payload = [
            'name'        => trim($data['name']),
            'role'        => trim($data['role'] ?? ''),
            'company'     => trim($data['company'] ?? ''),
            'message'     => trim($data['message']),
            'rating'      => (int) $data['rating'],
            'status'      => $data['status'],
            'is_featured' => (int) ($data['is_featured'] ?? 0),
            'avatar'      => $data['avatar'],
        ];

        // -------------------------------------------------
        // 5. Insert or Update
        // -------------------------------------------------
        if (! empty($data['id'])) {
            $model->update($data['id'], $payload);

            $this->auditLog('testimonial_updated', 'testimonial', (int) $data['id']);

            return $this->response->setJSON([
                'success' => true,
                'message' => 'Testimonial updated successfully',
            ]);
        }

        $model->insert($payload);

        $this->auditLog('testimonial_created', 'testimonial', (int) $model->getInsertID());

        return $this->response->setJSON([
            'success' => true,
            'message' => 'Testimonial created successfully',
        ]);
    }

    public function deleteTestimonial($id)
    {
        if (! $this->request->isAJAX()) {
            return $this->response
                ->setStatusCode(ResponseInterface::HTTP_FORBIDDEN);
        }

        $model = new TestimonialModel();
        $testimonial = $model->find($id);

        if (! $testimonial) {
            return $this->response->setJSON([
                'success' => false,
                'message' => 'Testimonial not found',
            ]);
        }

        $model->delete($id);

        $this->auditLog('testimonial_deleted', 'testimonial', (int) $id);

        return $this->response->setJSON([
            'success' => true,
            'message' => 'Testimonial deleted successfully',
        ]);
    }

    /**
     * The section labels the public FAQ page renders. FAQs saved with one of
     * these categories appear in that section; any other category is grouped
     * under 'General Inquiries & Support' by Home::faq().
     */
    private function faqCategories(): array
    {
        return [
            'Job Posting & Advert Management',
            'Employer Account & Profile Management',
            'Application Management',
            'Posting Timelines & Approval',
            'Payments & Pricing',
            'Supported Job Types & Posting Guidelines',
            'Troubleshooting & Technical Issues',
            'Recruitment Services',
            'General Inquiries & Support',
        ];
    }

    public function faqs()
    {
        $perPage = 20; // adjust as needed

        $faqModel = model('FaqModel');

        $data = [
            'title'         => 'FAQs',
            'user'          => $this->auth->user(),
            'admin'         => $this->admin,
            'faqs'          => $faqModel
                ->orderBy('sort_order', 'ASC')
                ->orderBy('id', 'ASC')
                ->paginate($perPage),
            'pager'         => $faqModel->pager,
            'faqCategories' => $this->faqCategories(),
        ];
        return view('admin/faqs', $data);
    }

    public function saveFaq()
    {
        if (! $this->request->isAJAX()) {
            return $this->response
                ->setStatusCode(ResponseInterface::HTTP_FORBIDDEN);
        }

        $rules = [
            'question'   => 'required|min_length[5]|max_length[500]',
            'answer'     => 'required|min_length[5]',
            'category'   => 'permit_empty|max_length[100]',
            'sort_order' => 'permit_empty|integer',
            'is_active'  => 'permit_empty|in_list[0,1]',
        ];

        if (! $this->validate($rules)) {
            return $this->response->setJSON([
                'success' => false,
                'message' => implode(', ', $this->validator->getErrors()),
            ]);
        }

        $model = new \App\Models\FaqModel();
        $data  = $this->request->getPost();

        $payload = [
            'question'   => trim($data['question']),
            'answer'     => trim($data['answer']),
            'category'   => trim($data['category'] ?? '') ?: null,
            'sort_order' => (int) ($data['sort_order'] ?? 0),
            'is_active'  => (int) ($data['is_active'] ?? 1),
        ];

        if (! empty($data['id'])) {
            $model->update($data['id'], $payload);

            $this->auditLog('faq_updated', 'faq', (int) $data['id']);

            return $this->response->setJSON([
                'success' => true,
                'message' => 'FAQ updated successfully',
            ]);
        }

        $model->insert($payload);

        $this->auditLog('faq_created', 'faq', (int) $model->getInsertID());

        return $this->response->setJSON([
            'success' => true,
            'message' => 'FAQ created successfully',
        ]);
    }

    public function deleteFaq($id)
    {
        if (! $this->request->isAJAX()) {
            return $this->response
                ->setStatusCode(ResponseInterface::HTTP_FORBIDDEN);
        }

        $model = new \App\Models\FaqModel();
        $faq = $model->find($id);

        if (! $faq) {
            return $this->response->setJSON([
                'success' => false,
                'message' => 'FAQ not found',
            ]);
        }

        $model->delete($id);

        $this->auditLog('faq_deleted', 'faq', (int) $id);

        return $this->response->setJSON([
            'success' => true,
            'message' => 'FAQ deleted successfully',
        ]);
    }

    public function pages()
    {
        $perPage = 20; // adjust as needed

        $pageModel = model('PageModel');

        $data = [
            'title' => 'Pages',
            'user'  => $this->auth->user(),
            'admin' => $this->admin,
            'pages' => $pageModel
                ->orderBy('title', 'ASC')
                ->orderBy('id', 'ASC')
                ->paginate($perPage),
            'pager' => $pageModel->pager,
        ];
        return view('admin/pages', $data);
    }

    public function createPage()
    {
        $data = [
            'title' => 'New Page',
            'user'  => $this->auth->user(),
            'admin' => $this->admin,
            'page'  => null,
        ];
        return view('admin/page_editor', $data);
    }

    public function editPage($id)
    {
        $page = model('PageModel')->find($id);

        if (! $page) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound('Page not found');
        }

        $data = [
            'title' => 'Edit Page',
            'user'  => $this->auth->user(),
            'admin' => $this->admin,
            'page'  => $page,
        ];
        return view('admin/page_editor', $data);
    }

    public function savePage()
    {
        if (! $this->request->isAJAX()) {
            return $this->response
                ->setStatusCode(ResponseInterface::HTTP_FORBIDDEN);
        }

        $id = (int) $this->request->getPost('id');

        $rules = [
            'title'     => 'required|min_length[3]|max_length[255]',
            'content'   => 'required|min_length[10]',
            'is_active' => 'permit_empty|in_list[0,1]',
        ];

        // The slug is chosen when the page is created and never changes:
        // the built-in pages are looked up by it, and public URLs use it.
        if (empty($id)) {
            $rules['slug'] = 'required|alpha_dash|max_length[100]|is_unique[pages.slug]';
        }

        if (! $this->validate($rules)) {
            return $this->response->setJSON([
                'success' => false,
                'message' => implode(', ', $this->validator->getErrors()),
            ]);
        }

        $model = new \App\Models\PageModel();
        $data  = $this->request->getPost();

        if (! empty($id)) {
            $page = $model->find($id);

            if (! $page) {
                return $this->response->setJSON([
                    'success' => false,
                    'message' => 'Page not found',
                ]);
            }

            $model->update($id, [
                'title'     => trim($data['title']),
                'content'   => $data['content'],
                'is_active' => (int) ($data['is_active'] ?? 1),
            ]);

            $this->auditLog('page_updated', 'page', $id);

            return $this->response->setJSON([
                'success' => true,
                'message' => 'Page updated successfully',
            ]);
        }

        $model->insert([
            'slug'      => trim($data['slug']),
            'title'     => trim($data['title']),
            'content'   => $data['content'],
            'is_active' => (int) ($data['is_active'] ?? 1),
        ]);

        $this->auditLog('page_created', 'page', (int) $model->getInsertID());

        return $this->response->setJSON([
            'success' => true,
            'message' => 'Page created successfully',
        ]);
    }

    public function deletePage($id)
    {
        if (! $this->request->isAJAX()) {
            return $this->response
                ->setStatusCode(ResponseInterface::HTTP_FORBIDDEN);
        }

        $model = new \App\Models\PageModel();
        $page = $model->find($id);

        if (! $page) {
            return $this->response->setJSON([
                'success' => false,
                'message' => 'Page not found',
            ]);
        }

        $model->delete($id);

        $this->auditLog('page_deleted', 'page', (int) $id);

        return $this->response->setJSON([
            'success' => true,
            'message' => 'Page deleted successfully',
        ]);
    }

    /**
     * Round 57 (CMS rewire): editable marketing-page sections.
     * The layout of each page stays in code; the copy lives in the
     * page_sections table and is edited here, with a revision snapshot
     * taken before every change so any edit can be rolled back.
     */
    private function sectionPageLabels(): array
    {
        return [
            'home'              => 'Homepage',
            'employers'         => 'Employers (Job Ads)',
            'recruitment'       => 'Recruitment',
            'cv-review'         => 'CV Review',
            'candidate-hub'     => 'Candidate Hub',
            'training'          => 'Training',
            'candidate-pricing' => 'Candidate Pricing',
            'webinars'          => 'Webinars',
        ];
    }

    public function pageSections()
    {
        $sections = (new \App\Models\PageSectionModel())
            ->orderBy('page_key', 'ASC')
            ->orderBy('sort_order', 'ASC')
            ->orderBy('id', 'ASC')
            ->findAll();

        $grouped = [];
        foreach ($sections as $section) {
            $grouped[$section->page_key][] = $section;
        }

        $data = [
            'title'      => 'Page Sections',
            'user'       => $this->auth->user(),
            'admin'      => $this->admin,
            'grouped'    => $grouped,
            'pageLabels' => $this->sectionPageLabels(),
        ];
        return view('admin/page_sections', $data);
    }

    public function editPageSection($id)
    {
        $section = (new \App\Models\PageSectionModel())->find($id);

        if (! $section) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound('Section not found');
        }

        $revisions = (new \App\Models\PageSectionRevisionModel())
            ->where('section_id', (int) $id)
            ->orderBy('id', 'DESC')
            ->findAll(10);

        $data = [
            'title'      => 'Edit Page Section',
            'user'       => $this->auth->user(),
            'admin'      => $this->admin,
            'section'    => $section,
            'revisions'  => $revisions,
            'pageLabels' => $this->sectionPageLabels(),
        ];
        return view('admin/page_section_editor', $data);
    }

    public function savePageSection()
    {
        if (! $this->request->isAJAX()) {
            return $this->response
                ->setStatusCode(ResponseInterface::HTTP_FORBIDDEN);
        }

        $id = (int) $this->request->getPost('id');

        if (! $this->validate([
            'content'   => 'permit_empty|max_length[60000]',
            'is_active' => 'permit_empty|in_list[0,1]',
        ])) {
            return $this->response->setJSON([
                'success' => false,
                'message' => implode(', ', $this->validator->getErrors()),
            ]);
        }

        $model   = new \App\Models\PageSectionModel();
        $section = $model->find($id);

        if (! $section) {
            return $this->response->setJSON([
                'success' => false,
                'message' => 'Section not found',
            ]);
        }

        $newContent = (string) $this->request->getPost('content');

        // Snapshot the current value before overwriting it, so the edit
        // can be rolled back from the revision list on the edit screen.
        if ($newContent !== (string) $section->content) {
            (new \App\Models\PageSectionRevisionModel())->insert([
                'section_id'  => $id,
                'old_content' => (string) $section->content,
                'changed_by'  => (int) ($this->auth->user()->id ?? 0),
                'created_at'  => date('Y-m-d H:i:s'),
            ]);
        }

        $model->update($id, [
            'content'   => $newContent,
            'is_active' => (int) ($this->request->getPost('is_active') ?? $section->is_active),
        ]);

        $this->auditLog('page_section_updated', 'page_section', $id);

        return $this->response->setJSON([
            'success' => true,
            'message' => 'Section updated successfully',
        ]);
    }

    public function restoreSectionRevision($revisionId)
    {
        if (! $this->request->isAJAX()) {
            return $this->response
                ->setStatusCode(ResponseInterface::HTTP_FORBIDDEN);
        }

        $revisionModel = new \App\Models\PageSectionRevisionModel();
        $revision      = $revisionModel->find($revisionId);

        if (! $revision) {
            return $this->response->setJSON([
                'success' => false,
                'message' => 'Revision not found',
            ]);
        }

        $model   = new \App\Models\PageSectionModel();
        $section = $model->find((int) $revision->section_id);

        if (! $section) {
            return $this->response->setJSON([
                'success' => false,
                'message' => 'Section not found',
            ]);
        }

        // Restoring is itself an edit: snapshot the value being replaced.
        $revisionModel->insert([
            'section_id'  => (int) $section->id,
            'old_content' => (string) $section->content,
            'changed_by'  => (int) ($this->auth->user()->id ?? 0),
            'created_at'  => date('Y-m-d H:i:s'),
        ]);

        $model->update((int) $section->id, [
            'content' => (string) $revision->old_content,
        ]);

        $this->auditLog('page_section_restored', 'page_section', (int) $section->id);

        return $this->response->setJSON([
            'success' => true,
            'message' => 'Section restored to the selected version',
        ]);
    }

    /**
     * Delete a single candidate
     */
    public function deleteCandidate($id)
    {
        if (!$this->request->isAJAX()) {
            return $this->response->setStatusCode(405)->setJSON([
                'success' => false,
                'message' => 'Method not allowed'
            ]);
        }

        $candidate = $this->jobSeekerModel->find($id);

        if (!$candidate) {
            return $this->response->setJSON([
                'success' => false,
                'message' => 'Candidate not found'
            ]);
        }

        // Delete related data first
        try {
            // Delete from job_seeker_industries
            $this->jobSeekerModel->db->table('job_seeker_industries')
                ->where('job_seeker_id', $id)
                ->delete();

            // Delete from job_applications
            $this->jobSeekerModel->db->table('job_applications')
                ->where('job_seeker_id', $id)
                ->delete();

            // Delete from job_alerts
            $this->jobSeekerModel->db->table('job_alerts')
                ->where('job_seeker_id', $id)
                ->delete();

            // Delete from candidate_shortlist
            $this->jobSeekerModel->db->table('candidate_shortlists')
                ->where('job_seeker_id', $id)
                ->delete();

            // Delete the candidate
            $this->jobSeekerModel->delete($id);

            // Delete the user account if exists
            if ($candidate->user_id) {
                $this->jobSeekerModel->db->table('users')
                    ->where('id', $candidate->user_id)
                    ->delete();

                $this->jobSeekerModel->db->table('auth_identities')
                    ->where('user_id', $candidate->user_id)
                    ->delete();
            }

            $this->auditLog('candidate_deleted', 'candidate', (int) $id);

            return $this->response->setJSON([
                'success' => true,
                'message' => 'Candidate deleted successfully'
            ]);
        } catch (\Exception $e) {
            return $this->response->setJSON([
                'success' => false,
                'message' => 'Failed to delete candidate: ' . $e->getMessage()
            ]);
        }
    }

    /**
     * Bulk delete candidates
     */
    public function bulkDeleteCandidates()
    {
        if (!$this->request->isAJAX() || $this->request->getMethod() !== 'POST') {
            return $this->response->setStatusCode(405)->setJSON([
                'success' => false,
                'message' => 'Method not allowed'
            ]);
        }

        $ids = $this->request->getJSON()->ids ?? [];

        if (empty($ids)) {
            return $this->response->setJSON([
                'success' => false,
                'message' => 'No candidates selected'
            ]);
        }

        try {
            foreach ($ids as $id) {
                $candidate = $this->jobSeekerModel->find($id);
                
                if ($candidate) {
                    // Delete related data
                    $this->jobSeekerModel->db->table('job_seeker_industries')
                        ->where('job_seeker_id', $id)
                        ->delete();

                    $this->jobSeekerModel->db->table('job_applications')
                        ->where('job_seeker_id', $id)
                        ->delete();

                    $this->jobSeekerModel->db->table('job_alerts')
                        ->where('job_seeker_id', $id)
                        ->delete();

                    $this->jobSeekerModel->db->table('candidate_shortlists')
                        ->where('job_seeker_id', $id)
                        ->delete();

                    // Delete the candidate
                    $this->jobSeekerModel->delete($id);

                    // Delete user account
                    if ($candidate->user_id) {
                        $this->jobSeekerModel->db->table('users')
                            ->where('id', $candidate->user_id)
                            ->delete();

                        $this->jobSeekerModel->db->table('auth_identities')
                            ->where('user_id', $candidate->user_id)
                            ->delete();
                    }
                }
            }

            $this->auditLog('candidates_bulk_deleted', 'candidate', null, ['ids' => array_map('intval', $ids)]);

            return $this->response->setJSON([
                'success' => true,
                'message' => count($ids) . ' candidate(s) deleted successfully'
            ]);
        } catch (\Exception $e) {
            return $this->response->setJSON([
                'success' => false,
                'message' => 'Failed to delete candidates: ' . $e->getMessage()
            ]);
        }
    }

    /**
     * Delete a single employer
     */
    public function deleteEmployer($id)
    {
        if (!$this->request->isAJAX()) {
            return $this->response->setStatusCode(405)->setJSON([
                'success' => false,
                'message' => 'Method not allowed'
            ]);
        }

        $employer = $this->employerModel->find($id);

        if (!$employer) {
            return $this->response->setJSON([
                'success' => false,
                'message' => 'Employer not found'
            ]);
        }

        try {
            // Delete related data first
            $this->employerModel->db->table('jobs')
                ->where('employer_id', $id)
                ->delete();

            $this->employerModel->db->table('employer_industries')
                ->where('employer_id', $id)
                ->delete();

            $this->employerModel->db->table('employer_documents')
                ->where('employer_id', $id)
                ->delete();

            // $this->employerModel->db->table('job_applications')
            //     ->where('employer_id', $id)
            //     ->delete();

            $this->employerModel->db->table('user_subscriptions')
                ->where('user_id', $employer->user_id)
                ->delete();

            // Delete the employer
            $this->employerModel->delete($id);

            // Delete the user account if exists
            if ($employer->user_id) {
                $this->employerModel->db->table('users')
                    ->where('id', $employer->user_id)
                    ->delete();

                $this->employerModel->db->table('auth_identities')
                    ->where('user_id', $employer->user_id)
                    ->delete();
            }

            $this->auditLog('employer_deleted', 'employer', (int) $id);

            return $this->response->setJSON([
                'success' => true,
                'message' => 'Employer deleted successfully'
            ]);
        } catch (\Exception $e) {
            return $this->response->setJSON([
                'success' => false,
                'message' => 'Failed to delete employer: ' . $e->getMessage()
            ]);
        }
    }

    /**
     * Bulk delete employers
     */
    public function bulkDeleteEmployers()
    {
        if (!$this->request->isAJAX() || $this->request->getMethod() !== 'POST') {
            return $this->response->setStatusCode(405)->setJSON([
                'success' => false,
                'message' => 'Method not allowed'
            ]);
        }

        $ids = $this->request->getJSON()->ids ?? [];

        if (empty($ids)) {
            return $this->response->setJSON([
                'success' => false,
                'message' => 'No employers selected'
            ]);
        }

        try {
            foreach ($ids as $id) {
                $employer = $this->employerModel->find($id);
                
                if ($employer) {
                    // Delete related data
                    $this->employerModel->db->table('jobs')
                        ->where('employer_id', $id)
                        ->delete();

                    $this->employerModel->db->table('employer_industries')
                        ->where('employer_id', $id)
                        ->delete();

                    $this->employerModel->db->table('employer_documents')
                        ->where('employer_id', $id)
                        ->delete();

                    $this->employerModel->db->table('job_applications')
                        ->where('employer_id', $id)
                        ->delete();

                    $this->employerModel->db->table('user_subscriptions')
                        ->where('user_id', $employer->user_id)
                        ->delete();

                    // Delete the employer
                    $this->employerModel->delete($id);

                    // Delete user account
                    if ($employer->user_id) {
                        $this->employerModel->db->table('users')
                            ->where('id', $employer->user_id)
                            ->delete();

                        $this->employerModel->db->table('auth_identities')
                            ->where('user_id', $employer->user_id)
                            ->delete();
                    }
                }
            }

            $this->auditLog('employers_bulk_deleted', 'employer', null, ['ids' => array_map('intval', $ids)]);

            return $this->response->setJSON([
                'success' => true,
                'message' => count($ids) . ' employer(s) deleted successfully'
            ]);
        } catch (\Exception $e) {
            return $this->response->setJSON([
                'success' => false,
                'message' => 'Failed to delete employers: ' . $e->getMessage()
            ]);
        }
    }

    /**
     * CV Review Management
     */
    public function cvReviews()
    {
        $reviewModel = model(\App\Models\CvReviewModel::class);
        $reviews = $reviewModel->orderBy('created_at', 'DESC')->findAll();

        return view('admin/cv_reviews', [
            'title'   => 'CV Review Management',
            'reviews' => $reviews,
        ]);
    }

    public function cvReviewDetail($id)
    {
        $reviewModel = model(\App\Models\CvReviewModel::class);
        $review = $reviewModel->find($id);

        if (!$review) {
            return redirect()->to('admin/cv-reviews')->with('error', 'CV Review not found.');
        }

        return view('admin/cv_review_detail', [
            'title'  => 'CV Review #' . $id,
            'review' => $review,
        ]);
    }

    public function cvReviewDownload($id)
    {
        $reviewModel = model(\App\Models\CvReviewModel::class);
        $review = $reviewModel->find($id);

        $filePathVal = is_array($review) ? ($review['file_path'] ?? null) : ($review->file_path ?? null);
        if (!$review || !$filePathVal) {
            return redirect()->to('admin/cv-reviews')->with('error', 'File not found.');
        }

        $filePath = FCPATH . $filePathVal;
        if (!is_file($filePath)) {
            return redirect()->to('admin/cv-reviews')->with('error', 'File does not exist on disk.');
        }

        if ($this->request->getGet('inline') === '1'
            && strtolower(pathinfo($filePath, PATHINFO_EXTENSION)) === 'pdf') {
            return $this->response
                ->setHeader('Content-Type', 'application/pdf')
                ->setHeader('Content-Disposition', 'inline; filename="' . basename($filePath) . '"')
                ->setBody((string) file_get_contents($filePath));
        }

        return $this->response->download($filePath, null);
    }

    public function cvReviewAiGenerate($id)
    {
        $reviewModel = model(\App\Models\CvReviewModel::class);
        $review = $reviewModel->find($id);

        if (!$review) {
            return redirect()->to('admin/cv-reviews')->with('error', 'CV Review not found.');
        }

        $filePathVal = is_array($review) ? ($review['file_path'] ?? '') : ($review->file_path ?? '');
        $filePath = FCPATH . $filePathVal;
        $cvContent = '';

        if ($filePathVal && is_file($filePath)) {
            $ext = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
            $cvContent = file_get_contents($filePath);

            if (in_array($ext, ['doc', 'docx']) && $cvContent === false) {
                $cvContent = '[Binary document format — unable to extract text. Please review manually.]';
            }
        }

        if (empty($cvContent)) {
            $cvContent = '[No CV file content available — review based on candidate info]';
        }

        $fullNameVal = is_array($review) ? ($review['full_name'] ?? 'Candidate') : ($review->full_name ?? 'Candidate');
        $targetRoleVal = is_array($review) ? ($review['target_role'] ?? '') : ($review->target_role ?? '');
        $industryVal = is_array($review) ? ($review['industry'] ?? '') : ($review->industry ?? '');
        $feedbackRequestVal = is_array($review) ? ($review['feedback_request'] ?? '') : ($review->feedback_request ?? '');
        $planVal = is_array($review) ? ($review['plan'] ?? 'basic') : ($review->plan ?? 'basic');

        $aiService = new \App\Services\AiService();
        $aiReview = $aiService->generateCvReview([
            'full_name'        => $fullNameVal,
            'target_role'      => $targetRoleVal,
            'industry'         => $industryVal,
            'feedback_request' => $feedbackRequestVal,
            'cv_content'       => $cvContent,
            'plan'             => $planVal,
        ]);

        $reviewModel->update($id, [
            'ai_review'   => $aiReview,
            'admin_id'    => auth()->id(),
            'status'      => 'in_review',
            'review_mode' => 'semi',
            'reviewed_at' => date('Y-m-d H:i:s'),
        ]);

        return redirect()->to('admin/cv-reviews/view/' . $id)
            ->with('success', 'AI review generated successfully.');
    }

    public function cvReviewMarkInReview($id)
    {
        model(\App\Models\CvReviewModel::class)->update($id, [
            'status' => 'in_review',
        ]);

        return redirect()->to('admin/cv-reviews/view/' . $id)
            ->with('success', 'Review marked as in progress.');
    }

    public function cvReviewComplete($id)
    {
        $reviewModel = model(\App\Models\CvReviewModel::class);
        $reviewModel->update($id, [
            'status' => 'completed',
        ]);

        $review = $reviewModel->find($id);
        if ($review && !empty($review['email'])) {
            (new \App\Services\EmailTemplateService())->send(
                'cv_review_completed',
                $review['email'],
                [
                    'user_name' => $review['full_name'] ?? 'Candidate',
                    'name'      => $review['full_name'] ?? 'Candidate',
                ]
            );
        }

        return redirect()->to('admin/cv-reviews/view/' . $id)
            ->with('success', 'Review marked as completed.');
    }

    public function cvReviewSaveNotes($id)
    {
        $notes = $this->request->getPost('admin_notes');
        model(\App\Models\CvReviewModel::class)->update($id, [
            'admin_notes' => $notes,
        ]);

        return redirect()->to('admin/cv-reviews/view/' . $id)
            ->with('success', 'Notes saved successfully.');
    }

    public function cvReviewDeliver($id)
    {
        model(\App\Models\CvReviewModel::class)->update($id, [
            'feedback_delivered' => 1,
            'delivered_at'       => date('Y-m-d H:i:s'),
            'status'             => 'completed',
        ]);

        return redirect()->to('admin/cv-reviews/view/' . $id)
            ->with('success', 'Feedback marked as delivered. The candidate has been notified.');
    }

    // ---------------------------------------------------------------
    // Round 69: Promo / discount codes
    // ---------------------------------------------------------------

    public function promoCodes()
    {
        $model = model('PromoCodeModel');
        $uses = [];
        try {
            $rows = db_connect()->table('promo_code_uses')
                ->select('promo_code_id, COUNT(*) AS total, SUM(discount_amount) AS saved')
                ->groupBy('promo_code_id')->get()->getResult();
            foreach ($rows as $r) {
                $uses[(int) $r->promo_code_id] = $r;
            }
        } catch (\Throwable $e) {
            $uses = [];
        }

        return view('admin/promo_codes', [
            'title' => 'Promo Codes',
            'user'  => $this->auth->user(),
            'admin' => $this->admin,
            'codes' => $model->orderBy('id', 'DESC')->findAll(),
            'uses'  => $uses,
        ]);
    }

    public function savePromoCode()
    {
        if (! $this->request->isAJAX()) {
            return $this->response->setStatusCode(ResponseInterface::HTTP_FORBIDDEN);
        }

        $rules = [
            'code'             => 'required|alpha_dash|max_length[50]',
            'discount_percent' => 'required|integer|greater_than[0]|less_than[100]',
            'applies_to'       => 'permit_empty|in_list[all,employer,candidate]',
            'max_uses'         => 'permit_empty|integer|greater_than[0]',
            'description'      => 'permit_empty|max_length[255]',
            'is_active'        => 'permit_empty|in_list[0,1]',
        ];

        if (! $this->validate($rules)) {
            return $this->response->setJSON([
                'success' => false,
                'message' => implode(', ', $this->validator->getErrors()),
            ]);
        }

        $data = $this->request->getPost();
        $code = strtoupper(trim((string) $data['code']));
        $id = (int) ($data['id'] ?? 0);

        $model = model('PromoCodeModel');
        $dupe = $model->where('code', $code)->where('id !=', $id)->first();
        if ($dupe) {
            return $this->response->setJSON(['success' => false, 'message' => 'A promo code with this code already exists.']);
        }

        $dateOrNull = static function ($v) {
            $v = trim((string) ($v ?? ''));
            if ($v === '') return null;
            $v = str_replace('T', ' ', $v);
            if (strlen($v) === 16) $v .= ':00';
            return $v;
        };

        $payload = [
            'code'             => $code,
            'description'      => trim((string) ($data['description'] ?? '')) ?: null,
            'discount_percent' => (int) $data['discount_percent'],
            'applies_to'       => $data['applies_to'] ?? 'all',
            'max_uses'         => ($data['max_uses'] ?? '') === '' ? null : (int) $data['max_uses'],
            'starts_at'        => $dateOrNull($data['starts_at'] ?? null),
            'expires_at'       => $dateOrNull($data['expires_at'] ?? null),
            'is_active'        => (int) ($data['is_active'] ?? 1),
        ];

        if ($id > 0) {
            $model->update($id, $payload);
            $this->auditLog('promo_code_updated', 'promo_code', $id, ['code' => $code]);
            return $this->response->setJSON(['success' => true, 'message' => 'Promo code updated successfully']);
        }

        $model->insert($payload);
        $this->auditLog('promo_code_created', 'promo_code', (int) $model->getInsertID(), ['code' => $code]);
        return $this->response->setJSON(['success' => true, 'message' => 'Promo code created successfully']);
    }

    public function deletePromoCode($id)
    {
        if (! $this->request->isAJAX()) {
            return $this->response->setStatusCode(ResponseInterface::HTTP_FORBIDDEN);
        }

        $model = model('PromoCodeModel');
        $promo = $model->find($id);
        if (! $promo) {
            return $this->response->setJSON(['success' => false, 'message' => 'Promo code not found']);
        }

        $model->delete($id);
        $this->auditLog('promo_code_deleted', 'promo_code', (int) $id, ['code' => $promo->code]);

        return $this->response->setJSON(['success' => true, 'message' => 'Promo code deleted successfully']);
    }
}
