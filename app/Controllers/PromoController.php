<?php

namespace App\Controllers;

use App\Services\PromoCodeService;

/**
 * Promo code preview endpoint for the checkout pages (Round 69).
 * Preview only: every payment path re-validates the code server-side
 * before a discount is applied.
 */
class PromoController extends BaseController
{
    public function validateEmployer()
    {
        return $this->runValidation('employer');
    }

    public function validateCandidate()
    {
        return $this->runValidation('candidate');
    }

    private function runValidation(string $scope)
    {
        if (!auth()->loggedIn()) {
            return $this->response->setJSON(['success' => false, 'message' => 'Please sign in first.']);
        }
        $payload = str_contains($this->request->getHeaderLine('Content-Type'), 'application/json')
            ? ($this->request->getJSON(true) ?? []) : $this->request->getPost();
        $code = trim((string) ($payload['code'] ?? $payload['promo_code'] ?? ''));

        $result = PromoCodeService::findValid($code, $scope, (int) auth()->id());
        if (!$result['ok']) {
            return $this->response->setJSON(['success' => false, 'message' => $result['message']]);
        }

        return $this->response->setJSON([
            'success' => true,
            'code'    => $result['promo']->code,
            'percent' => (int) $result['promo']->discount_percent,
            'message' => $result['promo']->discount_percent . '% discount applied.',
        ]);
    }
}
