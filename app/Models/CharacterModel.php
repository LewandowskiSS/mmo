<?php

namespace App\Models;

use CodeIgniter\Model;

class CharacterModel extends Model
{
    protected $table         = 'characters';
    protected $primaryKey    = 'id';
    protected $returnType    = 'object';
    protected $useTimestamps = true;
    // Массовое заполнение запрещено: все апдейты персонажа идут точечно
    // (`update($id, [...])` / сырой SQL под `FOR UPDATE`). Если оставить
    // `allowedFields`, любой `save()`/`insert()` с массивом из запроса
    // позволял бы перезаписать валюты и характеристики (mass assignment).
    protected $allowedFields = [
        'user_id', 'name', 'tag', 'gender', 'profile_bg', 'profile_avatar', 'bio', 'motto', 'level', 'xp', 'gold',
        'hp', 'max_hp', 'attack', 'defense',
        'stat_points', 'allocated_attack', 'allocated_defense', 'bonus_attack', 'bonus_defense',
        'energy', 'max_energy', 'last_energy_at', 'last_hp_at', 'last_step_at',
        'bronze_keys', 'silver_keys', 'gold_keys', 'diamonds', 'bank_balance',
        'invested_gold', 'last_interest_at', 'auto_invest_percent',
        'steps_total', 'npc_kills', 'boss_kills', 'quests_done', 'player_kills', 'chests_opened',
        'heal_count', 'heal_last_date', 'healer_intro_seen',
        'location_id',
        'mining_level', 'mining_xp',
        'crafting_level', 'crafting_xp', 'crafting_claimed_level', 'craft_rewards_claimed',
        'active_username_colour_id', 'quest_points', 'max_quest_points',
    ];
}
