<?php

namespace App\Models;

use CodeIgniter\Model;

class BankInvestmentHistoryModel extends Model
{
    protected $table         = 'bank_investment_history';
    protected $primaryKey    = 'id';
    protected $returnType    = 'object';
    protected $useTimestamps = false;
    protected $allowedFields = [
        'character_id',
        'balance_after',
        'event_type',
        'recorded_at',
    ];
}
