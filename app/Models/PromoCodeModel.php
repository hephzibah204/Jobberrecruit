<?php

namespace App\Models;

use CodeIgniter\Model;

class PromoCodeModel extends Model
{
    protected $table            = 'promo_codes';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'object';
    protected $useTimestamps    = true;
    protected $allowedFields    = [
        'code', 'description', 'discount_percent', 'applies_to',
        'max_uses', 'used_count', 'starts_at', 'expires_at', 'is_active',
    ];
}
