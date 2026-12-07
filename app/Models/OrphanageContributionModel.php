<?php

namespace App\Models;

use CodeIgniter\Model;

/**
 * История пожертвований Приюта: личный прогресс игрока за сутки и за всё время.
 */
class OrphanageContributionModel extends Model
{
    protected $table         = 'orphanage_contributions';
    protected $primaryKey    = 'id';
    protected $returnType    = 'object';
    protected $useTimestamps = false;
    protected $allowedFields = [
        'cycle_date',
        'character_id',
        'gold_amount',
        'currency',
        'fee_paid',
        'diamonds_amount',
        'created_at',
    ];
}
