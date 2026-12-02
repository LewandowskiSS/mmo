<?php

namespace App\Models;

use CodeIgniter\Model;

class MarketListingModel extends Model
{
    protected $table         = 'market_listings';
    protected $primaryKey    = 'id';
    protected $returnType    = 'object';
    protected $useTimestamps = false;
    protected $allowedFields = [
        'seller_id', 'item_id', 'quantity', 'price', 'item_level', 'rolled_value',
        'payout_to_bank', 'status', 'created_at', 'sold_at', 'buyer_id',
    ];
}
