<?php

namespace App\Models;

use CodeIgniter\Model;

class MarketHistoryModel extends Model
{
    protected $table         = 'market_history';
    protected $primaryKey    = 'id';
    protected $returnType    = 'object';
    protected $useTimestamps = false;
    protected $allowedFields = [
        'listing_id', 'item_id', 'seller_id', 'buyer_id',
        'quantity', 'unit_price', 'total_price', 'fee_paid', 'sold_at',
    ];
}
