<?php

namespace App\Models;

use CodeIgniter\Model;

class CharacterCosmeticModel extends Model
{
    protected $table         = 'character_cosmetics';
    protected $primaryKey    = 'id';
    protected $returnType    = 'object';
    protected $useTimestamps = false;
    protected $allowedFields = [
        'character_id', 'type', 'code', 'name', 'rarity', 'image_path', 'value', 'is_default', 'unlocked_at', 'created_at',
    ];
}
