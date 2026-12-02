<?php

namespace App\Services;

use App\Models\PromoCodeModel;

/**
 * Promo / discount codes (Round 69).
 *
 * A code is validated at checkout initiation (never trusted from the
 * browser preview) and the use is recorded once, at fulfillment, keyed
 * by the payment reference so replays and webhook/browser double
 * fulfillment cannot double-count.
 */
final class PromoCodeService
{
    /**
     * @return array{ok: bool, message: string, promo: ?object}
     */
    public static function findValid(string $code, string $scope, int $userId): array
    {
        $code = strtoupper(trim($code));
        if ($code === '') {
            return ['ok' => false, 'message' => 'Enter a promo code.', 'promo' => null];
        }

        $promo = (new PromoCodeModel())->where('code', $code)->first();
        if (!$promo) {
            return ['ok' => false, 'message' => 'Promo code not found.', 'promo' => null];
        }
        if (!(int) $promo->is_active) {
            return ['ok' => false, 'message' => 'This promo code is not active.', 'promo' => null];
        }
        $now = date('Y-m-d H:i:s');
        if (!empty($promo->starts_at) && $promo->starts_at > $now) {
            return ['ok' => false, 'message' => 'This promo code is not yet valid.', 'promo' => null];
        }
        if (!empty($promo->expires_at) && $promo->expires_at < $now) {
            return ['ok' => false, 'message' => 'This promo code has expired.', 'promo' => null];
        }
        if (($promo->applies_to ?? 'all') !== 'all' && $promo->applies_to !== $scope) {
            return ['ok' => false, 'message' => 'This promo code is not valid for your account type.', 'promo' => null];
        }
        if ($promo->max_uses !== null && (int) $promo->used_count >= (int) $promo->max_uses) {
            return ['ok' => false, 'message' => 'This promo code has reached its usage limit.', 'promo' => null];
        }
        if ($userId > 0) {
            $used = db_connect()->table('promo_code_uses')
                ->where('promo_code_id', (int) $promo->id)
                ->where('user_id', $userId)
                ->countAllResults();
            if ($used > 0) {
                return ['ok' => false, 'message' => 'You have already used this promo code.', 'promo' => null];
            }
        }

        return ['ok' => true, 'message' => 'Promo code applied.', 'promo' => $promo];
    }

    public static function discountFor(float $amount, object $promo): float
    {
        $percent = max(0, min(99, (int) $promo->discount_percent));
        $discount = round($amount * $percent / 100, 2);
        return max(0.0, min($discount, $amount));
    }

    /**
     * Record a redemption after a payment has actually been fulfilled.
     * Idempotent by payment reference; never throws (a promo bookkeeping
     * failure must not break a completed purchase).
     */
    public static function recordUse(string $reference, string $code, int $userId, float $discount): void
    {
        try {
            $code = strtoupper(trim($code));
            if ($reference === '' || $code === '' || $userId < 1) {
                return;
            }
            $db = db_connect();
            $promo = (new PromoCodeModel())->where('code', $code)->first();
            if (!$promo) {
                return;
            }
            $exists = $db->table('promo_code_uses')->where('reference', $reference)->countAllResults();
            if ($exists > 0) {
                return;
            }
            $db->table('promo_code_uses')->insert([
                'promo_code_id'   => (int) $promo->id,
                'user_id'         => $userId,
                'reference'       => $reference,
                'discount_amount' => round($discount, 2),
                'created_at'      => date('Y-m-d H:i:s'),
            ]);
            $db->table('promo_codes')->where('id', (int) $promo->id)
                ->set('used_count', 'used_count + 1', false)->update();
        } catch (\Throwable $e) {
            log_message('error', 'Promo use recording failed: ' . $e->getMessage());
        }
    }
}
