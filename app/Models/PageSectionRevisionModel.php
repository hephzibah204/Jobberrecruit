<?php

namespace App\Models;

use CodeIgniter\Model;

class PageSectionRevisionModel extends Model
{
    protected $table            = 'page_section_revisions';
    protected $primaryKey       = 'id';
    protected $returnType       = 'object';
    protected $useTimestamps    = false;

    protected $allowedFields = [
        'section_id',
        'old_content',
        'changed_by',
        'created_at',
    ];
}
