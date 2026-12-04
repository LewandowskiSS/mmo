<?php

namespace App\Models;

use CodeIgniter\Model;

/**
 * Суточный цикл фонда Приюта (одна строка на игровые сутки).
 */
class OrphanageCycleModel extends Model
{
    protected $table         = 'orphanage_cycles';
    protected $primaryKey    = 'id';
    protected $returnType    = 'object';
    protected $useTimestamps = false;
    protected $allowedFields = [
        'cycle_date',
        'total_gold',
        'tier1_goal',
        'tier2_goal',
        'tier3_goal',
        'updated_at',
    ];
}
