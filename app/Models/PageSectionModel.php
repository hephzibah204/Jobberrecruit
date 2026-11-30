<?php

namespace App\Models;

use CodeIgniter\Model;

class PageSectionModel extends Model
{
    protected $table            = 'page_sections';
    protected $primaryKey       = 'id';
    protected $returnType       = 'object';
    protected $useTimestamps    = true;

    protected $allowedFields = [
        'page_key',
        'section_key',
        'label',
        'field_type',
        'content',
        'sort_order',
        'is_active',
    ];
}
