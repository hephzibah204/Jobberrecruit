<?php

use CodeIgniter\Router\RouteCollection;

/**
 * @var RouteCollection $routes
 */

// $routes->get('uploads/(:segment)/(:num)/(:any)', 'FileController::serve/$1/$2/$3');
// // Language switcher
// $routes->get('lang/(:segment)', 'Language::switch/$1');
$routes->get('ping', function () {
    return response()->setStatusCode(200)->setBody('OK');
});

// Automated Cron & Queue Execution Routes (No Terminal Required)
$routes->get('cron/run-all-automations', 'CronController::runAllAutomations');
$routes->get('cron/process-queue', 'CronController::processQueue');
$routes->get('cron/process-email-queue', 'CronController::processEmailQueue');
$routes->get('cron/send-interview-reminders', 'CronController::sendInterviewReminders');
$routes->get('cron/send-job-alerts', 'CronController::sendJobAlerts');
$routes->get('cron/send-weekly-digest', 'CronController::sendWeeklyDigest');
$routes->get('cron/populate-slugs', 'CronController::populateSlugs');
$routes->get('cron/verify-seo', 'CronController::verifySeo');


$routes->get('llms.txt', function() {
    $path = FCPATH . 'llms.txt';
    if (file_exists($path)) {
        return response()->setHeader('Content-Type', 'text/plain; charset=utf-8')->setBody(file_get_contents($path));
    }
    return response()->setStatusCode(404);
});

$routes->get('llms-full.txt', function() {
    $path = FCPATH . 'llms-full.txt';
    if (file_exists($path)) {
        return response()->setHeader('Content-Type', 'text/plain; charset=utf-8')->setBody(file_get_contents($path));
    }
    return response()->setStatusCode(404);
});

$routes->get('/', 'Home::home');
// Keep links from older homepage designs and external bookmarks working.
$routes->addRedirect('ai-tools/resume-builder', 'candidate/resumes/build', 301);
$routes->addRedirect('ai-tools/mock-interview', 'candidate/career-tools/mock-interview', 301);
$routes->addRedirect('training/cv-revamp', 'cv-review', 301);
$routes->addRedirect('referral', '/#referral', 301);
$routes->get('candidate/subscription/pricing', 'CandidateSubscriptionController::pricing');
$routes->get('candidate/pricing', 'CandidateSubscriptionController::pricing');
$routes->get('home/ajaxRecentJobs', 'Home::ajaxRecentJobs');
$routes->get('home/ajaxCategories', 'Home::ajaxCategories');
$routes->get('jobs', 'Home::jobs');
$routes->get('job', 'Home::jobs');
// Redirect legacy/alternate location paths to canonical URLs
$routes->addRedirect('jobs-in-remote', 'jobs/remote', 301);
$routes->addRedirect('jobs-in-nigeria-nationwide', 'jobs/nigeria-nationwide', 301);
$routes->addRedirect('jobs-in-nationwide', 'jobs/nigeria-nationwide', 301);
$routes->addRedirect('remote-jobs', 'jobs/remote', 301);
$routes->addRedirect('nationwide-jobs', 'jobs/nigeria-nationwide', 301);
$routes->addRedirect('nigeria-nationwide', 'jobs/nigeria-nationwide', 301);
$routes->addRedirect('nigeria-nationwide-jobs', 'jobs/nigeria-nationwide', 301);
$routes->addRedirect('jobs/nationwide', 'jobs/nigeria-nationwide', 301);
$routes->addRedirect('jobs/work-from-home', 'jobs/remote', 301);
$routes->get('jobs-in-(:segment)', 'Home::location_hub/$1');

// E-Learning & CV Review — must be before (:segment)-jobs wildcard to avoid collision
$routes->get('training', 'Home::training');
$routes->get('training/course/(:num)', 'ElearningController::show/$1');
$routes->get('training/content/(:num)', 'ElearningController::content/$1');
$routes->match(['GET', 'POST'], 'training/enroll', 'ElearningController::enroll');
$routes->match(['GET', 'POST'], 'training/enroll/(:num)', 'ElearningController::enroll/$1');
$routes->post('training/course/(:num)/enroll', 'ElearningController::enroll/$1');
$routes->get('training/verify/(:num)', 'ElearningController::verify/$1');
$routes->get('training/payment-acknowledgement/(:num)', 'ElearningController::paymentAcknowledgement/$1');
$routes->get('training/certificate/view/course/(:num)', 'ElearningController::viewCertificate/course/$1');
$routes->get('training/certificate/download/course/(:num)', 'ElearningController::downloadCertificate/course/$1');
$routes->get('training/certificate/view/(:any)', 'ElearningController::viewCertificate/$1');
$routes->get('training/certificate/download/(:any)', 'ElearningController::downloadCertificate/$1');
$routes->get('training/certificates', 'ElearningController::myCertificates');
$routes->post('training/complete/(:num)', 'ElearningController::completeCourse/$1');
$routes->post('training/progress/(:num)', 'ElearningController::updateCourseProgress/$1');
$routes->get('training/webinars/registered', 'NewsletterController::registered');
$routes->get('training/webinars/registered/(:num)', 'NewsletterController::registered/$1');
$routes->get('training/webinars/verify/(:num)', 'NewsletterController::verifyWebinarPayment/$1');
$routes->get('cv-review', 'Home::cvReview');
$routes->get('cv-review/submit', 'ElearningController::cvReviewSubmit');
$routes->post('cv-review/upload', 'ElearningController::uploadCvReview');
$routes->post('cv-review/pay', 'ElearningController::initiateCvPayment');
$routes->get('cv-review/verify', 'ElearningController::verifyCvPayment');
$routes->get('certificate', 'ElearningController::publicViewCertificate');
$routes->get('verify/(:segment)', 'ElearningController::verifyCertificateByCode/$1');
$routes->get('certificates/verify', 'ElearningController::verifyCertificateForm');
// Public offer-letter page (token is the credential; candidates may be guests)
$routes->get('offer/view/(:segment)', 'OfferController::view/$1');
$routes->get('offer/pdf/(:segment)', 'OfferController::pdf/$1');
$routes->post('offer/respond/(:segment)', 'OfferController::respond/$1');
// Public interview page (token is the credential; candidates may be guests)
$routes->get('interview/view/(:segment)', 'InterviewController::view/$1');
$routes->post('interview/respond/(:segment)', 'InterviewController::respond/$1');
$routes->get('aptitude', 'AptitudeController::index', ['filter' => 'auth']);
$routes->get('aptitude/daily', 'AptitudeController::daily', ['filter' => 'auth']);
$routes->get('aptitude/test/(:num)', 'AptitudeController::testEngine/$1', ['filter' => 'auth']);
$routes->get('aptitude/result/(:num)', 'AptitudeController::result/$1', ['filter' => 'auth']);
$routes->get('aptitude/results/(:num)', 'AptitudeController::result/$1', ['filter' => 'auth']);
$routes->get('aptitude/(:segment)/practice', 'AptitudeController::practice/$1', ['filter' => 'auth']);
$routes->get('aptitude/(:segment)/start', 'AptitudeController::official/$1', ['filter' => 'auth']);
$routes->get('aptitude/invite/(:segment)', 'AptitudeController::acceptInvitation/$1', ['filter' => 'auth']);
$routes->get('webinars', 'NewsletterController::webinars');

$routes->get('(:segment)-jobs', 'Home::industry_hub/$1');
// Canonical category hub routes from Category_SEO_Copy.docx
$categorySlugs = [
    'accounting-finance-banking',
    'administration-office-support',
    'agriculture-agribusiness',
    'construction-real-estate',
    'customer-service-call-center',
    'education-training',
    'energy-oil-gas',
    'engineering-technical',
    'graduate-trainee-nysc-internships',
    'healthcare-pharmaceuticals',
    'hospitality-travel-tourism',
    'human-resources-recruitment',
    'information-technology-software',
    'legal-compliance',
    'logistics-supply-chain-procurement',
    'manufacturing-production',
    'marketing-advertising-communications',
    'media-creative-design',
    'ngo-non-profit',
    'procurement-supply-chain',
    'sales-business-development',
    'science-research',
    'security-safety',
];
foreach ($categorySlugs as $cSlug) {
    $routes->get($cSlug, 'Home::industry_hub/' . $cSlug);
}
$routes->get('jobs/featured', 'Home::featuredJobs');
$routes->get('jobs/remote', 'Home::location_hub/remote');
$routes->get('jobs/nigeria-nationwide', 'Home::location_hub/nigeria-nationwide');
$routes->get('jobs/(:any)', 'Home::view_job/$1');
$routes->get('job/view/(:any)', 'Home::view_job/$1');
$routes->get('job/start-application/(:num)', 'Home::startApplication/$1');
$routes->get('job/application/(:num)', 'Home::apply_job/$1');
$routes->post('job/application/(:num)', 'Home::apply_job/$1');
$routes->get('job/applied/(:num)', 'Home::applied/$1');
$routes->post('jobs/toggle-save/(:num)', 'Home::toggleSave/$1');
$routes->post('job/unsave/(:num)', 'Home::unsave_job/$1');
$routes->get('candidates', 'Home::candidateHub');

$routes->get('about-us', 'Home::aboutUs');
$routes->get('contact-us', 'Home::contactUs');
$routes->post('contact-us', 'Home::contactUs');
$routes->get('blog', 'Home::blogs');
$routes->get('blog/(:segment)', 'Home::blogPost/$1');
// RSS
$routes->get('rss/blog', 'Home::rss');
$routes->get('privacy-policy', 'Home::privacyPolicy');
$routes->addRedirect('terms-of-service', 'terms-and-conditions', 301);
$routes->get('terms-and-conditions', 'Home::termsOfService');
$routes->get('faq', 'Home::faq');
$routes->get('page/(:segment)', 'Home::page/$1');
$routes->get('recruitment', 'Home::recruitment');
$routes->post('submit-recruitment-inquiry', 'Home::submitRecruitmentInquiry');
$routes->get('employers', 'Home::employers');
$routes->get('career-advice', 'Home::careerAdvice');
$routes->get('job-ads', 'Home::adPage');

$routes->get('job-alerts', 'JobSeekerController::notifications', ['filter' => 'auth']);

// -----------------------------------------------------------
// AUTH ROUTES
// -----------------------------------------------------------

// Login
$routes->addRedirect('signin', 'login', 301);
$routes->get('login', 'AuthController::login');
$routes->post('login', 'AuthController::login', ['filter' => 'throttle:10,60']);

// Registration
$routes->get('register', 'AuthController::register', ['as' => 'register']);
$routes->post('register', 'AuthController::register', ['filter' => 'throttle:5,60']);

// Forgot & Reset Password
$routes->get('forgot-password', 'AuthController::forgotPassword');
$routes->post('forgot-password/send', 'AuthController::forgotPassword', ['filter' => 'throttle:5,60']);

$routes->get('auth/reset-password/(:segment)', 'AuthController::resetPassword/$1');
$routes->post('auth/reset-password/(:segment)', 'AuthController::resetPassword/$1', ['filter' => 'throttle:5,60']);

// -----------------------------------------------------------
// SOCIAL LOGINS
// -----------------------------------------------------------

// LinkedIn OAuth
$routes->get('auth/linkedin', 'AuthController::linkedinLogin');
$routes->get('auth/linkedin/callback', 'AuthController::linkedinCallback');

// Google OAuth
$routes->get('auth/google', 'AuthController::googleLogin');
$routes->get('auth/google/callback', 'AuthController::googleCallback');

// -----------------------------------------------------------
// SOCIAL ONBOARDING ("Resume where user left off")
// -----------------------------------------------------------
$routes->get('auth/social/complete', 'AuthController::socialComplete');
$routes->post('auth/social/finalize', 'AuthController::socialFinalize');

// -----------------------------------------------------------
// EMAIL VERIFICATION (Hybrid + Token + Resend)
// -----------------------------------------------------------

// Hybrid verification page (logged-in or logged-out)
$routes->get('auth/verify-email', 'AuthController::verifyEmailPage');

// Token-based verification (Option B: auto-login after verifying)
$routes->get('auth/verify-email/(:segment)', 'AuthController::verifyEmailToken/$1');

// Resend verification email
$routes->post('auth/resend-verification', 'AuthController::resendVerification', ['filter' => 'throttle:3,60']);
$routes->post('webhooks/mailtrap', 'MailtrapWebhookController::receive');



$routes->get('dashboard', 'EmployerController::dashboard', ['filter' => 'auth']);
$routes->get('logout', 'AuthController::logout', ['filter' => 'auth']);

// Employer Routes
$routes->group('employer', ['filter' => 'auth'], function ($routes) {
    $routes->get('', 'EmployerController::dashboard');
    $routes->get('dashboard', 'EmployerController::dashboard');

    // No access
    $routes->get('no-access', 'EmployerController::no_access');
    // Jobs
    $routes->get('jobs', 'EmployerController::myJobs');
    $routes->post('jobs/delete/(:num)', 'EmployerController::deleteJob/$1');
    $routes->get('jobs/edit/(:num)', 'EmployerController::editJob/$1');
    $routes->post('jobs/update', 'EmployerController::updateJob');
    $routes->get('post-job', 'EmployerController::post_job');
    $routes->post('post-job', 'EmployerController::post_job');
    $routes->get('jobs/create', 'EmployerController::post_job');
    $routes->post('jobs/create', 'EmployerController::post_job');

    $routes->post('jobs/promote/(:num)', 'EmployerController::promoteJob/$1');
    $routes->get('jobs/view/(:num)', 'EmployerController::viewJob/$1');
    $routes->get('jobs/preview/(:num)', 'EmployerController::previewJob/$1');
    $routes->post('jobs/feature/(:num)', 'EmployerController::featureJob/$1');

    $routes->post('jobs/stop-featured/(:num)', 'EmployerController::stopFeatured/$1');
    $routes->post('jobs/toggle-anonymous/(:num)', 'EmployerController::toggleAnonymous/$1');
    $routes->post('jobs/pause/(:num)', 'EmployerController::toggleJobStatus/$1');
    $routes->post('jobs/close/(:num)', 'EmployerController::closeJob/$1');
    $routes->get('jobs/repost/(:num)', 'EmployerController::repostJob/$1');
    $routes->post('jobs/repost/(:num)', 'EmployerController::processRepostJob/$1');
    $routes->post('jobs/extend/(:num)', 'EmployerController::extendJob/$1');
    $routes->get('jobs/export', 'EmployerController::exportJobs');

    // Applications
    $routes->get('applications', 'EmployerController::applications');
    $routes->get('applications/view/(:num)', 'EmployerController::viewApplication/$1');
    $routes->post('applications/delete/(:num)', 'EmployerController::deleteApplication/$1');
    $routes->get('applications/export', 'EmployerController::exportApplications');
    $routes->post('applications/bulk-update-status', 'EmployerController::bulkUpdateApplicationStatus');
    $routes->post('applications/bulk-delete', 'EmployerController::bulkDeleteApplications');

    $routes->post('applications/add-note', 'EmployerController::addApplicationNote');
    $routes->post('applications/delete-note/(:num)', 'EmployerController::deleteApplicationNote/$1');

    $routes->post('applications/update-status', 'EmployerController::updateApplicationStatus');

    // Offer Letters
    $routes->get('offers', 'EmployerController::offers');
    $routes->get('offers/create/(:num)', 'EmployerController::createOffer/$1');
    $routes->post('offers/save', 'EmployerController::saveOffer');
    $routes->get('offers/pdf/(:num)', 'EmployerController::offerPdf/$1');

    // Interview Scheduling
    $routes->get('interviews', 'EmployerController::interviews');
    $routes->get('interviews/create/(:num)', 'EmployerController::createInterview/$1');
    $routes->post('interviews/save', 'EmployerController::saveInterview');
    $routes->post('interviews/cancel/(:num)', 'EmployerController::cancelInterview/$1');
    $routes->get('tests', 'EmployerController::aptitudeTests');
    $routes->get('aptitude-tests', 'EmployerController::aptitudeTests');
    $routes->get('aptitude-tests/list', 'EmployerController::getAvailableAptitudeTests');
    $routes->get('aptitude-tests/result/(:num)', 'EmployerController::getAptitudeAttemptResult/$1');
    $routes->get('aptitude-tests/analytics/(:num)', 'EmployerController::getAptitudeTestAnalytics/$1');
    $routes->post('aptitude-tests/advance-stage', 'EmployerController::advanceCandidateStage');
    $routes->post('aptitude-tests/resend-invite', 'EmployerController::resendAptitudeInvite');
    $routes->post('applications/invite-test', 'EmployerController::inviteToAptitudeTest');
    // Employer Custom Tests
    $routes->get('aptitude-tests/my-tests', 'EmployerController::myTests');
    $routes->post('aptitude-tests/create', 'EmployerController::createCustomTest');
    $routes->post('aptitude-tests/update/(:num)', 'EmployerController::updateCustomTest/$1');
    $routes->post('aptitude-tests/delete/(:num)', 'EmployerController::deleteCustomTest/$1');
    $routes->get('aptitude-tests/questions/(:num)', 'EmployerController::getCustomTestQuestions/$1');
    $routes->post('aptitude-tests/ai-generate', 'EmployerController::aiGenerateTestQuestions');

    // Profile
    $routes->get('profile', 'EmployerController::profile');
    $routes->get('profile/edit', 'EmployerController::edit_profile');
    $routes->post('profile/edit', 'EmployerController::edit_profile');
    $routes->get('profile/upload-document', 'EmployerController::upload_document');
    $routes->post('profile/process-document-upload', 'EmployerController::process_document_upload');
    // $routes->post('profile/update/(:num)', 'EmployerController::update_profile/$1');

    // Security
    $routes->get('settings/security', 'EmployerController::security');
    // $routes->get('security/edit', 'EmployerController::edit_security');
    $routes->post('settings/security/change-password', 'EmployerController::changePassword');

    // Pricing
    $routes->get('bundles', 'EmployerController::bundles');
    $routes->post('bundles/buy/(:segment)', 'EmployerController::checkoutBundle/$1');
    $routes->post('bundles/payments/verify', 'EmployerController::verifyPaystackBundlePayment');

    $routes->get('pricing', 'EmployerController::pricing');
    $routes->post('initiate-payment', 'EmployerController::initiate_payment');
    $routes->post('promo/validate', 'PromoController::validateEmployer');
    $routes->get('verify-payment', 'EmployerController::verify_payment');
    
    $routes->post('checkout-subscription/(:num)', 'EmployerController::checkoutSubscription/$1');
    $routes->post('verify-subscription', 'EmployerController::verifyPaystackSubscription');

    $routes->get('pricing/cancel', 'EmployerController::cancelSubscription');
    $routes->get('pricing/reactivate', 'EmployerController::reactivateSubscription');

    $routes->post('pricing/process-ajax', 'EmployerController::processCheckoutAjax');
    $routes->post('pricing/verify-ajax', 'EmployerController::verifyAjax');
    $routes->post('pricing/calculate-proration', 'EmployerController::calculateProrationAjax');
    // optional contact sales
    $routes->get('contact/sales', 'ContactController::sales', ['as' => 'contact.sales']);

    $routes->get('pricing/verify', 'EmployerController::verify'); // callback URL

    // Transactions
    $routes->get('transactions', 'EmployerController::transactions');
    $routes->get('receipt/(:segment)', 'EmployerController::receipt/$1');
    $routes->get('wallet', 'WalletController::employerWallet');
    $routes->post('wallet/pay-with-wallet', 'WalletController::payWithWallet');

    $routes->get('notifications', 'EmployerController::notifications');
    $routes->get('candidate-alerts', 'EmployerController::notifications');
    $routes->post('notifications/mark-read', 'EmployerController::markNotificationRead');
    $routes->post('notifications/mark-all-read', 'EmployerController::markAllNotificationsRead');
    $routes->post('notifications/delete', 'EmployerController::deleteNotification');

    // Candidate Alerts
    $routes->post('candidate-alerts', 'EmployerController::createCandidateAlert');
    $routes->post('candidate-alerts/update/(:num)', 'EmployerController::updateCandidateAlert/$1');
    $routes->post('candidate-alerts/delete/(:num)', 'EmployerController::deleteCandidateAlert/$1');

    // Candidate Search (Paid Feature)
    $routes->get('candidates', 'EmployerController::candidates');
    $routes->get('candidates/view/(:num)', 'EmployerController::viewCandidate/$1');
    $routes->get('download-cv/(:num)', 'EmployerController::downloadCv/$1');
    $routes->post('candidates/unlock', 'EmployerController::unlockCandidate');
    $routes->post('candidates/unlock-verify', 'EmployerController::verifyUnlockAjax');
    $routes->post('candidates/toggle-save', 'EmployerController::toggleSaveCandidate');

    // Messaging
    $routes->get('messages', 'MessageController::inbox');
    $routes->get('messages/alerts', 'MessageController::alerts');
    $routes->get('messages/conversation/(:num)', 'MessageController::conversation/$1');
    $routes->post('messages/send', 'MessageController::send');
    $routes->post('messages/start', 'MessageController::startConversation');

    // GDPR Data Export
    $routes->get('settings/export-data', 'EmployerController::exportData');

    // General Settings
    $routes->get('settings', 'EmployerController::settings');
    $routes->get('settings/account', 'EmployerController::settings');
    $routes->post('settings/deactivate', 'EmployerController::deactivateAccount');
    $routes->post('settings/delete-account', 'EmployerController::deleteAccount');

    // AI generation
    $routes->post('jobs/ai-generate', 'EmployerController::generateJobDescription');

    // Referrals
    $routes->get('referrals', 'ReferralController::index');
    $routes->post('referrals/accept-terms', 'ReferralController::acceptTerms');
});

// Public company profile page — must come AFTER the employer group to avoid catching /employer/dashboard etc.
$routes->get('employer/(:segment)', 'Home::viewCompany/$1');

// Candidate
$routes->group('candidate', ['filter' => 'auth'], function ($routes) {
    $routes->get('', 'JobSeekerController::dashboard');
    $routes->get('dashboard', 'JobSeekerController::dashboard');
    $routes->get('applications', 'JobSeekerController::applications');
    $routes->get('applications/view/(:num)', 'JobSeekerController::viewApplication/$1');
    $routes->post('applications/withdraw/(:num)', 'JobSeekerController::withdrawApplication/$1');

    // Offers & Interviews (Round 62)
    $routes->get('offers-interviews', 'CandidateOffersController::index');
    $routes->get('offers/pdf/(:num)', 'CandidateOffersController::downloadOfferPdf/$1');
    $routes->post('offers/respond/(:num)', 'CandidateOffersController::respondOffer/$1');
    $routes->post('interviews/respond/(:num)', 'CandidateOffersController::respondInterview/$1');

    $routes->get('notifications', 'JobSeekerController::notifications');
    $routes->get('saved-jobs', 'JobSeekerController::savedJobs');
    $routes->post('alerts/save', 'JobSeekerController::saveAlert');
    $routes->post('alerts/delete/(:num)', 'JobSeekerController::deleteAlert/$1');
    $routes->post('alerts/pause/(:num)', 'JobSeekerController::pauseAlert/$1');
    $routes->post('alerts/resume/(:num)', 'JobSeekerController::resumeAlert/$1');
    $routes->post('alerts/snooze/(:num)', 'JobSeekerController::snoozeAlert/$1');

    // Profile
    $routes->get('profile', 'JobSeekerController::profile');
    $routes->get('profile/edit', 'JobSeekerController::edit_profile');
    $routes->post('profile/edit', 'JobSeekerController::edit_profile');
    $routes->post('profile/visibility', 'JobSeekerController::toggleVisibility');
    $routes->get('settings', 'JobSeekerController::security');
    $routes->get('settings/security', 'JobSeekerController::security');
    // $routes->get('security/edit', 'JobSeekerController::edit_security');
    $routes->post('settings/security/change-password', 'JobSeekerController::changePassword');
    $routes->post('settings/notifications', 'JobSeekerController::saveNotificationPreferences');
    $routes->post('settings/delete-account', 'JobSeekerController::deleteAccount');

    // Candidate Aptitude Tests
    $routes->get('aptitude', 'AptitudeController::index');
    $routes->get('aptitude-tests', 'AptitudeController::index');
    $routes->get('tests', 'AptitudeController::index');

    // Resume Builder
    $routes->get('resume-builder', 'ResumeController::build');
    $routes->get('resumes', 'ResumeController::index');
    $routes->get('resumes/build', 'ResumeController::build');
    $routes->get('resumes/build/(:num)', 'ResumeController::build/$1');
    $routes->post('resumes/save', 'ResumeController::save');
    $routes->post('resumes/import-profile', 'ResumeController::importFromProfile');
    $routes->get('resumes/profile-data', 'ResumeController::getProfileData');
    $routes->post('resumes/profile-data', 'ResumeController::getProfileData');
    $routes->get('resumes/clone/(:num)', 'ResumeController::cloneResume/$1');
    $routes->post('resumes/ai/generate-summary', 'ResumeController::generateSummary');
    $routes->post('resumes/ai/generate-bullets', 'ResumeController::generateBullets');
    $routes->post('resumes/ai/improve-description', 'ResumeController::improveDescription');
    $routes->post('resumes/autosave', 'ResumeController::autosave');
    $routes->get('resumes/(:num)/autosaves', 'ResumeController::listAutosaves/$1');
    $routes->post('resumes/(:num)/restore-autosave', 'ResumeController::restoreAutosave/$1');
    $routes->post('resumes/generate-cover-letter', 'ResumeController::generateCoverLetter');
    $routes->post('resumes/save-cover-letter', 'ResumeController::saveCoverLetter');
    $routes->post('resumes/ai/generate-cover-letter', 'ResumeController::generateCoverLetter');
    $routes->post('resumes/parse-cv-file', 'ResumeController::parseCvFile');
    $routes->post('resumes/ai/chat', 'ResumeController::chat');
    $routes->post('resumes/ai/proxy-image', 'ResumeController::proxyAiImage');
    $routes->post('resumes/ai/generate-output', 'ResumeController::generateAiOutput');
    $routes->post('resumes/ai/writing-review', 'ResumeController::generateWritingReview');
    $routes->post('resumes/ai/recruiter-view', 'ResumeController::generateRecruiterView');
    $routes->post('resumes/ai/career-tools', 'ResumeController::generateCareerTools');
    $routes->post('resumes/ai/tailor-resume', 'ResumeController::tailorResume');
    $routes->get('resumes/download/(:num)', 'ResumeController::download/$1');
    $routes->get('resumes/download-docx/(:num)', 'ResumeController::downloadDocx/$1');
    $routes->get('resumes/download-txt/(:num)', 'ResumeController::downloadTxt/$1');
    $routes->get('resumes/download-json/(:num)', 'ResumeController::downloadJson/$1');
    $routes->match(['GET', 'POST'], 'resumes/delete/(:num)', 'ResumeController::delete/$1');

    // Referrals
    $routes->get('referrals', 'ReferralController::index');
    $routes->post('referrals/accept-terms', 'ReferralController::acceptTerms');

    // Messaging
    $routes->get('messages', 'MessageController::inbox');
    $routes->get('messages/alerts', 'MessageController::alerts');
    $routes->get('messages/conversation/(:num)', 'MessageController::conversation/$1');
    $routes->post('messages/send', 'MessageController::send');

    // GDPR Data Export
    $routes->get('settings/export-data', 'JobSeekerController::exportData');

    // Candidate Subscription
    $routes->get('subscription/pricing', 'CandidateSubscriptionController::pricing');
    $routes->post('subscription/checkout', 'CandidateSubscriptionController::checkout');
    $routes->post('promo/validate', 'PromoController::validateCandidate');
    $routes->get('subscription/verify', 'CandidateSubscriptionController::verify');

    // AI Career Tools
    $routes->group('career-tools', function ($routes) {
        $routes->get('', 'CareerToolsController::index');
        $routes->get('mock-interview', 'CareerToolsController::mockInterview');
        $routes->get('mock-interview/start', 'CareerToolsController::startInterviewSession');
        $routes->get('mock-interview/session/(:num)', 'CareerToolsController::getSessionDetails/$1');
        $routes->get('salary-negotiation', 'CareerToolsController::salaryNegotiation');
        $routes->get('career-advice', 'CareerToolsController::careerAdvice');
        $routes->post('send-message', 'CareerToolsController::sendMessage');
        $routes->post('speak', 'CareerToolsController::speak');
        $routes->post('evaluate-interview', 'CareerToolsController::evaluateInterview');
        $routes->post('save-negotiation-session', 'CareerToolsController::saveNegotiationSession');
    });
    $routes->post('coach/generate', 'CareerToolsController::generateAdvice');

    // My Courses & Certificates
    $routes->get('my-courses', 'ElearningController::myCourses');
    $routes->get('my-courses/(:num)', 'ElearningController::classroom/$1');
    $routes->get('courses', 'ElearningController::browseCourses');
    $routes->get('certificates', 'ElearningController::myCertificates');

    // Transactions
    $routes->get('transactions', 'JobSeekerController::transactions');
    $routes->get('receipt/(:segment)', 'JobSeekerController::receipt/$1');
    $routes->get('wallet', 'WalletController::candidateWallet');
    $routes->post('wallet/pay-with-wallet', 'WalletController::payWithWallet');
});


$routes->get('track/open/(:num)', 'Home::trackOpen/$1');
$routes->get('track/click/(:num)/(:num)', 'Home::trackClick/$1/$2');
$routes->get('track/click/(:num)', 'Home::trackClick/$1');

$routes->post('pricing/webhook', 'EmployerController::webhook'); // webhook endpoint (no CSRF)

// Global Wallet Routes
$routes->post('wallet/initialize', 'WalletController::initializeFunding', ['filter' => 'auth']);
$routes->get('wallet/callback', 'WalletController::paymentCallback');
$routes->post('wallet/pay-with-wallet', 'WalletController::payWithWallet', ['filter' => 'auth']);
$routes->post('candidate/wallet/pay-with-wallet', 'WalletController::payWithWallet', ['filter' => 'auth']);
$routes->post('employer/wallet/pay-with-wallet', 'WalletController::payWithWallet', ['filter' => 'auth']);


// Admin
$routes->get('admin/login', 'AdminController::login');
$routes->post('admin/login', 'AdminController::login');
// Admin 2FA challenge: outside the adminAuth group (the gate lives in
// AdminFilter), but the controller still requires the password-
// authenticated admin session.
$routes->get('admin/2fa', 'AdminController::twoFactorChallenge');
$routes->post('admin/2fa', 'AdminController::twoFactorChallenge');
$routes->group('admin', ['filter' => 'adminAuth'], function ($routes) {
    $routes->get('', 'AdminController::index');
    // Logout
    $routes->get('logout', 'AdminController::logout');
    $routes->get('dashboard', 'AdminController::index');
    $routes->get('search', 'AdminController::globalSearch');
    $routes->get('users', 'AdminUserController::index');
    $routes->post('users/fund', 'AdminUserController::fundWallet');
    $routes->post('users/reset-password', 'AdminUserController::resetPassword');
    $routes->post('users/toggle-status', 'AdminUserController::toggleStatus');
    $routes->post('users/delete', 'AdminUserController::deleteUser');
    $routes->post('users/bulk-delete', 'AdminUserController::bulkDelete');
    $routes->post('users/reset-account', 'AdminUserController::resetAccount');
    $routes->get('settings', 'AdminController::features');
    $routes->get('features', 'AdminController::features');
    $routes->post('features/save', 'AdminController::saveFeatures');
    $routes->get('audit-logs', 'AdminController::auditLogs');
    $routes->get('backups', 'AdminController::backups');
    $routes->post('backups/create', 'AdminController::createBackup');
    $routes->get('backups/download/(:segment)', 'AdminController::downloadBackup/$1');
    $routes->post('backups/delete', 'AdminController::deleteBackup');
    $routes->get('two-factor', 'AdminController::twoFactor');
    $routes->post('two-factor/start', 'AdminController::twoFactorStart');
    $routes->post('two-factor/confirm', 'AdminController::twoFactorConfirm');
    $routes->post('two-factor/disable', 'AdminController::twoFactorDisable');

    // Chatbot Management
    $routes->get('chatbot', 'AdminController::chatbotSettings');
    $routes->post('chatbot/save', 'AdminController::saveChatbotSettings');

    $routes->get('profile', 'AdminController::profile');
    $routes->post('profile/update', 'AdminController::updateProfile');
    $routes->post('profile/change-password', 'AdminController::changePassword');

    // Jobs
    $routes->get('locations', 'AdminController::locations');
    $routes->post('locations/save', 'AdminController::locations');
    $routes->post('locations/delete/(:num)', 'AdminController::deleteLocation/$1');
    $routes->post('locations/toggleStatus', 'AdminController::toggleLocationStatus');
    $routes->post('locations/bulkAction', 'AdminController::locationBulkAction');
    $routes->get('categories', 'AdminController::categories');
    $routes->post('categories/save', 'AdminController::categories');
    $routes->post('categories/delete/(:num)', 'AdminController::deleteCategory/$1');
    $routes->post('categories/toggleStatus', 'AdminController::toggleCategoryStatus');
    $routes->post('categories/bulkAction', 'AdminController::categoryBulkAction');
    $routes->get('industries', 'AdminController::industries');
    $routes->post('industries/save', 'AdminController::industries');
    $routes->post('industries/delete/(:num)', 'AdminController::deleteIndustry/$1');
    $routes->post('industries/toggleStatus', 'AdminController::toggleIndustryStatus');
    $routes->post('industries/bulkAction', 'AdminController::industryBulkAction');
    
    $routes->get('jobs', 'AdminController::jobs');
    $routes->get('jobs/filter', 'AdminController::filterJobs');
    $routes->post('jobs/update-status/(:num)', 'AdminController::updateStatus/$1');
    $routes->post('jobs/delete', 'AdminController::deleteJob');
    $routes->get('jobs/view/(:num)', 'AdminController::viewJob/$1');
    $routes->get('jobs/performance/(:num)', 'AdminController::performanceChart/$1');
    $routes->post('jobs/approve', 'AdminController::approveJob');
    $routes->post('jobs/reject', 'AdminController::rejectJob');
    $routes->post('jobs/unapprove', 'AdminController::unapproveJob');
    $routes->post('jobs/bulk-approve', 'AdminController::bulkApproveJobs');
    $routes->post('jobs/bulk-reject', 'AdminController::bulkRejectJobs');
    $routes->post('jobs/bulk-unapprove', 'AdminController::bulkUnapproveJobs');
    $routes->get('jobs/preview/(:num)', 'AdminController::previewJob/$1');

    $routes->get('jobs/edit/(:num)', 'AdminController::editJob/$1');
    $routes->post('jobs/update/(:num)', 'AdminController::updateJob/$1');

    // Applications
    $routes->get('applications', 'AdminController::applications');
    $routes->get('applications/view/(:num)', 'AdminController::viewApplication/$1');
    $routes->post('applications/update-status/(:num)', 'AdminController::saveApplicationStatus/$1');
    $routes->post('applications/bulk-update-status', 'AdminController::bulkUpdateApplicationStatus');
    $routes->post('applications/bulk-delete', 'AdminController::bulkDeleteApplications');
    // CSV Exports
    $routes->get('jobs/export', 'AdminController::exportJobs');
    $routes->get('applications/export', 'AdminController::exportApplications');
    $routes->get('candidates/export', 'AdminController::exportCandidates');
    $routes->get('employers/export', 'AdminController::exportEmployers');
    $routes->get('payments/export', 'AdminController::exportPayments');
    // Candidates
    $routes->get('candidates', 'AdminController::candidates');
    $routes->get('candidates/filter', 'AdminController::filterCandidates');
    $routes->get('candidates/view/(:num)', 'AdminController::viewCandidate/$1');
    $routes->get('candidates/download-cv/(:num)', 'AdminController::downloadCv/$1');
    $routes->post('candidates/toggle-verification/(:num)', 'AdminController::toggleCandidateVerification/$1');
    $routes->post('candidates/delete/(:num)', 'AdminController::deleteCandidate/$1');
    $routes->post('candidates/bulk-delete', 'AdminController::bulkDeleteCandidates');
    // Employers
    $routes->get('employers', 'AdminController::employers');
    $routes->get('employers/filter', 'AdminController::filterEmployers');
    $routes->get('employers/view/(:num)', 'AdminController::viewEmployer/$1');
    $routes->post('employers/account/(:num)', 'AdminController::updateEmployerAccount/$1');
    $routes->post('employers/verification-email/(:num)', 'AdminController::resendEmployerVerificationEmail/$1');
    $routes->get('employers/documents/(:num)', 'AdminController::viewEmployerDocuments/$1');
    $routes->post('documents/verify/(:num)', 'AdminController::verifyDocument/$1');
    $routes->post('documents/reject/(:num)', 'AdminController::rejectDocument/$1');
    // Compatibility for employer detail pages opened before the URL correction.
    $routes->post('employers/documents/verify/(:num)', 'AdminController::verifyDocument/$1');
    $routes->post('employers/documents/reject/(:num)', 'AdminController::rejectDocument/$1');
    $routes->post('employers/verify/(:num)', 'AdminController::verifyEmployer/$1');
    $routes->post('employers/reject/(:num)', 'AdminController::rejectEmployer/$1');
    $routes->post('employers/delete/(:num)', 'AdminController::deleteEmployer/$1');
    $routes->post('employers/bulk-delete', 'AdminController::bulkDeleteEmployers');

    $routes->post('employers/toggle-unlimited-access', 'AdminController::toggleUnlimitedAccess');
    $routes->post('employers/update-unlimited-expiry', 'AdminController::updateUnlimitedExpiry');
    // Pricing
    $routes->get('bundles', 'AdminController::bundles');
    $routes->post('bundles', 'AdminController::bundles');
    $routes->get('plans', 'AdminController::plans');
    $routes->post('plans', 'AdminController::plans');
    $routes->get('plans/assign', 'AdminController::assignPlan');
    $routes->post('plans/assign', 'AdminController::assignPlan');
    $routes->post('plans/delete/(:num)', 'AdminController::deletePlan/$1');
    $routes->post('plans/grant-unlimited-access', 'AdminController::grantUnlimitedAccess');
    $routes->post('plans/revoke-unlimited-access', 'AdminController::revokeUnlimitedAccess');
    $routes->post('plans/toggle-free-mode', 'AdminController::toggleFreeMode');


    // Blog
    $routes->get('blogs', 'AdminController::blogs');
    $routes->get('blogs/create', 'AdminController::createBlog');
    $routes->get('blogs/edit/(:num)', 'AdminController::editBlog/$1');
    $routes->post('blogs/save', 'AdminController::saveBlog');
    $routes->get('blogs/preview/(:segment)', 'AdminController::previewBlog/$1');
    $routes->post('blogs/check-slug', 'AdminController::checkSlug');
    $routes->post('blogs/check-title', 'AdminController::checkTitle');
    $routes->post('blogs/delete/(:num)', 'AdminController::deleteBlog/$1');
    $routes->post('blogs/upload-editor-image', 'AdminController::uploadEditorImage');
    $routes->post('blogs/upload-editor-image-ck4', 'AdminController::uploadEditorImageCk4');
    $routes->post('blogs/ai-generate', 'AdminController::aiGenerateBlog');
    $routes->post('blogs/ai-image', 'AdminController::aiGenerateImage');

    // Testimonials
    $routes->get('testimonials', 'AdminController::testimonials');
    $routes->post('testimonials/save', 'AdminController::saveTestimonial');
    $routes->post('testimonials/delete/(:num)', 'AdminController::deleteTestimonial/$1');

    // FAQs
    $routes->get('faqs', 'AdminController::faqs');
    $routes->post('faqs/save', 'AdminController::saveFaq');
    $routes->post('faqs/delete/(:num)', 'AdminController::deleteFaq/$1');

    // Promo Codes (Round 69)
    $routes->get('promo-codes', 'AdminController::promoCodes');
    $routes->post('promo-codes/save', 'AdminController::savePromoCode');
    $routes->post('promo-codes/delete/(:num)', 'AdminController::deletePromoCode/$1');

    // Pages
    $routes->get('pages', 'AdminController::pages');
    $routes->get('pages/create', 'AdminController::createPage');
    $routes->get('pages/edit/(:num)', 'AdminController::editPage/$1');
    $routes->post('pages/save', 'AdminController::savePage');
    $routes->post('pages/delete/(:num)', 'AdminController::deletePage/$1');
    $routes->get('page-sections', 'AdminController::pageSections');
    $routes->get('page-sections/edit/(:num)', 'AdminController::editPageSection/$1');
    $routes->post('page-sections/save', 'AdminController::savePageSection');
    $routes->post('page-sections/restore/(:num)', 'AdminController::restoreSectionRevision/$1');

    // Affiliate Program
    $routes->get('affiliate/settings', 'ReferralController::adminSettings');
    $routes->post('affiliate/settings', 'ReferralController::updateSettings');

    // Email Templates Management
    $routes->get('email-templates', 'AdminEmailTemplateController::index');
    $routes->get('email-templates/create', 'AdminEmailTemplateController::create');
    $routes->post('email-templates/store', 'AdminEmailTemplateController::store');
    $routes->get('email-templates/edit/(:num)', 'AdminEmailTemplateController::edit/$1');
    $routes->post('email-templates/update/(:num)', 'AdminEmailTemplateController::update/$1');
    $routes->get('email-templates/preview/(:num)', 'AdminEmailTemplateController::preview/$1');
    $routes->post('email-templates/send-test/(:num)', 'AdminEmailTemplateController::sendTest/$1');
    $routes->get('email-templates/reset/(:num)', 'AdminEmailTemplateController::reset/$1');
    $routes->post('email-templates/toggle-status', 'AdminEmailTemplateController::toggleStatus');
    $routes->post('email-templates/toggle-status/(:num)', 'AdminEmailTemplateController::toggleStatus/$1');
});

$routes->get('sitemap.xml', 'SitemapController::index', ['as' => 'sitemap']);
$routes->post('webhooks/paystack', 'WebhookController::paystack');
service('auth')->routes($routes, ['except' => ['register']]);

// Chatbot Routes
$routes->post('chatbot/send', 'ChatbotController::sendMessage');
$routes->post('chatbot/clear', 'ChatbotController::clearHistory');

// Debug Routes (Development Only)
if (ENVIRONMENT === 'development') {
    $routes->get('debug', 'DebugController::index');
    $routes->get('debug/seed', 'DebugController::seed');
}

// Newsletter & Webinar Routes
$routes->post('newsletter/subscribe', 'NewsletterController::subscribe', ['filter' => 'throttle:3,3600']);
$routes->post('webinars/register/(:num)', 'NewsletterController::registerWebinar/$1');

// Job Reporting Routes
$routes->post('jobs/report', 'JobReportController::submit');

// AI Interview Studio Routes (auth-required + rate limited)
$routes->group('api/interview', ['filter' => ['auth', 'throttle:60,60']], function ($routes) {
    $routes->post('questions',  'InterviewQuestions::generate');
    $routes->post('reply',      'InterviewReply::respond');
    $routes->post('tts',        'InterviewVoice::speak');
    $routes->post('transcribe', 'InterviewTranscription::process');
});

// Aptitude API Routes (auth-required group)
$routes->group('api/aptitude', ['filter' => 'auth'], function ($routes) {
    $routes->post('attempts', 'AptitudeController::startAttempt');
    $routes->get('attempts/(:num)', 'AptitudeController::fetchTest/$1');
    $routes->post('attempts/(:num)/answer', 'AptitudeController::saveAnswer/$1');
    $routes->post('attempts/(:num)/submit', 'AptitudeController::submitTest/$1');
});

    // Admin Newsletter & Webinar Management
    $routes->group('admin', ['filter' => 'adminAuth'], function ($routes) {
        $routes->get('newsletters', 'NewsletterController::adminIndex');
        $routes->get('newsletters/create', 'NewsletterController::create');
        $routes->get('newsletters/edit/(:num)', 'NewsletterController::edit/$1');
        $routes->post('newsletters/save', 'NewsletterController::saveNewsletter');
        $routes->post('newsletters/send/(:num)', 'NewsletterController::sendNewsletter/$1');
        $routes->post('newsletters/delete/(:num)', 'NewsletterController::deleteNewsletter/$1');
        $routes->get('newsletters/subscribers', 'NewsletterController::adminSubscribers');
        $routes->post('newsletters/subscribers/delete/(:num)', 'NewsletterController::deleteSubscriber/$1');
        $routes->get('newsletters/subscribers/export', 'NewsletterController::exportSubscribers');
        $routes->get('newsletters/preview-content/(:num)', 'NewsletterController::previewContent/$1');
        $routes->get('newsletters/templates/list', 'NewsletterController::listTemplates');
        $routes->post('newsletters/templates/store', 'NewsletterController::storeTemplate');
        // Audience Segments
        $routes->get('newsletters/segments', 'NewsletterSegmentController::index');
        $routes->get('newsletters/segments/create', 'NewsletterSegmentController::create');
        $routes->post('newsletters/segments/store', 'NewsletterSegmentController::store');
        $routes->post('newsletters/segments/test', 'NewsletterSegmentController::testSegment');
        $routes->post('newsletters/segments/refresh/(:num)', 'NewsletterSegmentController::refresh/$1');
        $routes->post('webinars/save', 'NewsletterController::saveWebinar');
        $routes->post('webinars/delete/(:num)', 'NewsletterController::deleteWebinar/$1');
        $routes->get('webinars', 'NewsletterController::adminWebinarsIndex');
        $routes->get('webinars/attendees/(:num)', 'NewsletterController::getWebinarAttendees/$1');
        $routes->get('webinars/export-attendees/(:num)', 'NewsletterController::exportWebinarAttendees/$1');
        $routes->get('webinars/email-info/(:num)', 'NewsletterController::webinarEmailInfo/$1');
        $routes->post('webinars/email-attendees/(:num)', 'NewsletterController::emailWebinarAttendees/$1');

    // Automations
        $routes->get('newsletters/automations', 'NewsletterAutomationController::index');
        $routes->get('newsletters/automations/builder', 'NewsletterAutomationController::builder');
        $routes->get('newsletters/automations/builder/(:num)', 'NewsletterAutomationController::builder/$1');
        $routes->post('newsletters/automations/save', 'NewsletterAutomationController::save');
    });

$routes->group('admin', ['filter' => 'adminAuth'], function ($routes) {
    // Aptitude Tests
    $routes->get('aptitude', 'AdminAptitudeController::index');
    $routes->match(['GET', 'POST'], 'aptitude/create', 'AdminAptitudeController::createTest');
    $routes->get('aptitude/edit/(:num)', 'AdminAptitudeController::editTest/$1');
    $routes->post('aptitude/update/(:num)', 'AdminAptitudeController::updateTest/$1');
    $routes->post('aptitude/delete/(:num)', 'AdminAptitudeController::deleteTest/$1');
    $routes->get('aptitude/questions/(:num)', 'AdminAptitudeController::questions/$1');
    $routes->post('aptitude/questions/save/(:num)', 'AdminAptitudeController::saveQuestions/$1');
    $routes->post('aptitude/ai-generate', 'AdminAptitudeController::aiGenerateQuestions');
    $routes->match(['GET', 'POST'], 'aptitude/import/(:num)', 'AdminAptitudeController::importQuestions/$1');

    // Job Reports
    $routes->get('reports', 'JobReportController::adminIndex');
    $routes->post('reports/update-status', 'JobReportController::updateStatus');

    // E-Learning
    $routes->get('elearning', 'ElearningController::adminIndex');
    $routes->post('elearning/save', 'ElearningController::saveCourse');
    $routes->post('elearning/delete/(:num)', 'ElearningController::adminDeleteCourse/$1');
    $routes->post('elearning/toggle-status/(:num)', 'ElearningController::adminToggleStatus/$1');
    $routes->get('elearning/modules/(:num)', 'ElearningController::adminModules/$1');
    $routes->post('elearning/modules/save', 'ElearningController::adminSaveModule');
    $routes->post('elearning/modules/delete/(:num)', 'ElearningController::adminDeleteModule/$1');
    $routes->get('elearning/certificates', 'ElearningController::adminCertificates');
    $routes->post('elearning/certificates/upload-manual/(:num)', 'ElearningController::uploadManualCertificate/$1');
    $routes->get('elearning/certificates/settings', 'ElearningController::adminCertificateSettings');
    $routes->post('elearning/certificates/settings/save', 'ElearningController::saveCertificateSettings');
    $routes->post('elearning/settings/save', 'ElearningController::saveCertificateSettings');
    $routes->get('elearning/certificates/editor', 'ElearningController::adminCertificateEditor');
    $routes->post('elearning/certificates/editor/save', 'ElearningController::saveCertificateTemplate');
    $routes->post('elearning/save-certificate-template', 'ElearningController::saveCertificateTemplate');
    $routes->post('elearning/generate-test', 'ElearningController::adminGenerateTest');
    $routes->post('elearning/save-test', 'ElearningController::adminSaveTest');
    $routes->get('elearning/aptitude-tests', 'ElearningController::adminGetAptitudeTests');
    $routes->post('elearning/import-aptitude-questions', 'ElearningController::adminImportAptitudeQuestions');

    // CV Review Admin
    $routes->get('cv-reviews', 'AdminController::cvReviews');
    $routes->get('cv-reviews/view/(:num)', 'AdminController::cvReviewDetail/$1');
    $routes->get('cv-reviews/download/(:num)', 'AdminController::cvReviewDownload/$1');
    $routes->post('cv-reviews/ai-review/(:num)', 'AdminController::cvReviewAiGenerate/$1');
    $routes->post('cv-reviews/mark-in-review/(:num)', 'AdminController::cvReviewMarkInReview/$1');
    $routes->post('cv-reviews/complete/(:num)', 'AdminController::cvReviewComplete/$1');
    $routes->post('cv-reviews/save-notes/(:num)', 'AdminController::cvReviewSaveNotes/$1');
    $routes->post('cv-reviews/deliver/(:num)', 'AdminController::cvReviewDeliver/$1');
});
