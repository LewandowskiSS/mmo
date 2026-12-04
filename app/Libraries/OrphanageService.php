<?php

namespace App\Libraries;

use App\Models\CharacterModel;
use App\Models\OrphanageContributionModel;
use App\Models\OrphanageCycleModel;

/**
 * Приют (/orphanage): суточный серверный фонд пожертвований золота.
 *
 * Прогрессия тиров 1–3 закрывается общими пожертвованиями за игровые сутки,
 * а личный бафф игрока включается, когда он лично внёс не меньше DAILY_MIN
 * за сегодня и фонд закрыл хотя бы Tier 1. Цикл сбрасывается в 00:00 сервера
 * (cycle_date = CURDATE()).
 *
 * Бонусы складываются в Game::travelBonuses() и применяются на шаге/спринте
 * Путешествия (/walk).
 */
class OrphanageService
{
    /** Пороги тиров (в золоте) — балансировка в одном месте. */
    public const TIER_GOALS = [
        1 => 2000000,
        2 => 6000000,
        3 => 15000000,
    ];

    /** Личный дневной минимум для активации баффа. */
    public const DAILY_MIN = 25000;

    /** Минимальная сумма одного пожертвования. */
    public const MIN_DONATION = 100;

    /** Бонусы тиров в процентах: exp / gold / rarity. */
    public const TIER_BONUSES = [
        1 => ['exp' => 10, 'gold' => 5, 'rarity' => 15],
        2 => ['exp' => 20, 'gold' => 12, 'rarity' => 30],
        3 => ['exp' => 30, 'gold' => 20, 'rarity' => 50],
    ];

    /** Скольких последних пожертвований показывать в ленте. */
    private const RECENT_LIMIT = 10;

    /** Нет активных баффов. */
    public static function emptyBuffs(): array
    {
        return ['exp' => 0, 'gold' => 0, 'rarity' => 0, 'tier' => 0];
    }

    /** Текущие игровые сутки (сброс в 00:00 по времени сервера). */
    public static function today(): string
    {
        return date('Y-m-d');
    }

    /** Секунды до суточного сброса. */
    public static function secondsUntilReset(): int
    {
        return max(0, strtotime(self::today() . ' 00:00:00') + 86400 - time());
    }

    /**
     * Строка текущего цикла (создаётся при первом обращении за сутки).
     *
     * @return object
     */
    public static function currentCycle()
    {
        $model = new OrphanageCycleModel();
        $date  = self::today();

        $cycle = $model->where('cycle_date', $date)->first();
        if ($cycle) {
            return $cycle;
        }

        try {
            $model->insert([
                'cycle_date' => $date,
                'total_gold' => 0,
                'tier1_goal' => self::TIER_GOALS[1],
                'tier2_goal' => self::TIER_GOALS[2],
                'tier3_goal' => self::TIER_GOALS[3],
                'updated_at' => date('Y-m-d H:i:s'),
            ]);
        } catch (\Throwable $e) {
            // Параллельный запрос уже создал строку — читаем существующую.
            log_message('debug', 'Orphanage cycle insert race: {message}', ['message' => $e->getMessage()]);
        }

        $cycle = $model->where('cycle_date', $date)->first();
        if ($cycle) {
            return $cycle;
        }

        return (object) [
            'cycle_date' => $date,
            'total_gold' => 0,
            'tier1_goal' => self::TIER_GOALS[1],
            'tier2_goal' => self::TIER_GOALS[2],
            'tier3_goal' => self::TIER_GOALS[3],
            'updated_at' => date('Y-m-d H:i:s'),
        ];
    }

    /** Уровень закрытого тира по общей сумме фонда (0 — Tier 1 не закрыт). */
    public static function reachedTier(int $totalGold): int
    {
        $tier = 0;
        foreach (self::TIER_GOALS as $level => $goal) {
            if ($totalGold >= $goal) {
                $tier = $level;
            }
        }

        return $tier;
    }

    /** Статус Приюта для страницы и карточки на главной. */
    public static function getStatus(int $characterId): array
    {
        $cycle     = self::currentCycle();
        $totalGold = max(0, (int) $cycle->total_gold);
        $personal  = self::personalToday($characterId);

        $tiers = [];
        foreach (self::TIER_GOALS as $level => $goal) {
            $bonuses = self::TIER_BONUSES[$level];
            $tiers[] = [
                'tier'       => $level,
                'goal'       => $goal,
                'percent'    => $goal > 0 ? (int) min(100, floor($totalGold / $goal * 100)) : 0,
                'remaining'  => max(0, $goal - $totalGold),
                'reached'    => $totalGold >= $goal,
                'bonuses'    => $bonuses,
                'bonus_text' => [
                    '+' . $bonuses['exp'] . '% Опыт',
                    '+' . $bonuses['gold'] . '% Золото',
                    '+' . $bonuses['rarity'] . '% Шанс редкости',
                ],
            ];
        }

        $reached  = self::reachedTier($totalGold);
        $isActive = $reached >= 1 && $personal >= self::DAILY_MIN;

        return [
            'cycle_date'       => (string) $cycle->cycle_date,
            'total_gold'       => $totalGold,
            'tiers'            => $tiers,
            'reached_tier'     => $reached,
            'top_percent'      => $tiers[count($tiers) - 1]['percent'],
            'reset_in'         => self::secondsUntilReset(),
            'personal_today'   => $personal,
            'daily_min'        => self::DAILY_MIN,
            'personal_percent' => (int) min(100, floor($personal / self::DAILY_MIN * 100)),
            'is_active'        => $isActive,
            'active_tier'      => $isActive ? $reached : 0,
            'buffs'            => self::getActiveBuffs($characterId),
            'total_all_time'   => self::totalAllTime($characterId),
            'recent'           => self::recentContributions(),
            'min_donation'     => self::MIN_DONATION,
            'gold_balance'     => self::goldBalance($characterId),
        ];
    }

    /** Баланс золота персонажа для страницы Приюта. */
    public static function goldBalance(int $characterId): int
    {
        if ($characterId <= 0) {
            return 0;
        }

        $row = (new CharacterModel())->select('gold')->find($characterId);

        return max(0, (int) ($row->gold ?? 0));
    }

    /**
     * Активные бонусы Приюта для персонажа:
     * ['exp' => n, 'gold' => n, 'rarity' => n, 'tier' => n].
     */
    public static function getActiveBuffs(int $characterId): array
    {
        $cycle   = self::currentCycle();
        $reached = self::reachedTier(max(0, (int) $cycle->total_gold));

        if ($reached < 1 || self::personalToday($characterId) < self::DAILY_MIN) {
            return self::emptyBuffs();
        }

        $bonus = self::TIER_BONUSES[$reached];

        return [
            'exp'    => (int) $bonus['exp'],
            'gold'   => (int) $bonus['gold'],
            'rarity' => (int) $bonus['rarity'],
            'tier'   => $reached,
        ];
    }

    /** Личный вклад за текущие игровые сутки. */
    public static function personalToday(int $characterId): int
    {
        if ($characterId <= 0) {
            return 0;
        }

        $row = (new OrphanageContributionModel())
            ->selectSum('gold_amount')
            ->where('character_id', $characterId)
            ->where('cycle_date', self::today())
            ->first();

        return max(0, (int) ($row->gold_amount ?? 0));
    }

    /** Суммарный вклад игрока за всё время. */
    public static function totalAllTime(int $characterId): int
    {
        if ($characterId <= 0) {
            return 0;
        }

        return max(0, (int) ($row->gold_amount ?? 0));
    }

    /** Последние пожертвования (все игроки) для ленты на странице. */
    public static function recentContributions(): array
    {
        $rows = (new OrphanageContributionModel())
            ->orderBy('id', 'DESC')
            ->findAll(self::RECENT_LIMIT);

        $out = [];
        foreach ($rows as $row) {
            $out[] = [
                'character_id' => (int) $row->character_id,
                'name'         => 'Странник',
                'amount'       => (int) $row->gold_amount,
                'created_at'   => (string) $row->created_at,
            ];
        }

        if ($out === []) {
            return $out;
        }

        $ids   = array_values(array_unique(array_column($out, 'character_id')));
        $chars = (new CharacterModel())->whereIn('id', $ids)->findAll();
        $byId  = [];
        foreach ($chars as $c) {
            $byId[(int) $c->id] = $c;
        }

        foreach ($out as &$item) {
            $c = $byId[$item['character_id']] ?? null;
            if ($c) {
                $item['name'] = (string) $c->name . ' #' . (string) ($c->tag ?? '0000');
            }
        }
        unset($item);

        return $out;
    }

    /**
     * Пожертвование золота в Приют.
     * Строго в транзакции с SELECT ... FOR UPDATE по строке characters.
     *
     * @return array{success:bool, message:string, amount?:int, personal_today?:int, total_gold?:int, is_active?:bool}
     */
    public static function donate(int $characterId, int $amount): array
    {
        if ($amount < self::MIN_DONATION) {
            return ['success' => false, 'message' => 'Минимальное пожертвование — ' . self::MIN_DONATION . ' золота.'];
        }

        $db   = db_connect();
        $date = self::today();
        $newTotal = 0;

        $db->transBegin();
        try {
            $locked = $db->query('SELECT * FROM characters WHERE id = ? FOR UPDATE', [$characterId])->getRow();
            if (! $locked) {
                $db->transRollback();

                return ['success' => false, 'message' => 'Персонаж не найден.'];
            }
            if ((int) $locked->gold < $amount) {
                $db->transRollback();

                return ['success' => false, 'message' => 'Недостаточно золота для пожертвования.'];
            }

            $db->table('characters')->where('id', $characterId)->update([
                'gold' => (int) $locked->gold - $amount,
            ]);
            if ($db->transStatus() === false) {
                throw new \RuntimeException('Orphanage gold update failed');
            }

            // Строка цикла тоже блокируется: при гонке параллельные вклады не теряются.
            $cycleRow = $db->query('SELECT * FROM orphanage_cycles WHERE cycle_date = ? FOR UPDATE', [$date])->getRow();
            if ($cycleRow) {
                $newTotal = max(0, (int) $cycleRow->total_gold) + $amount;
                $db->table('orphanage_cycles')->where('id', (int) $cycleRow->id)->update([
                    'total_gold' => $newTotal,
                    'updated_at' => date('Y-m-d H:i:s'),
                ]);
            } else {
                $newTotal = $amount;
                $db->table('orphanage_cycles')->insert([
                    'cycle_date' => $date,
                    'total_gold' => $amount,
                    'tier1_goal' => self::TIER_GOALS[1],
                    'tier2_goal' => self::TIER_GOALS[2],
                    'tier3_goal' => self::TIER_GOALS[3],
                    'updated_at' => date('Y-m-d H:i:s'),
                ]);
            }

            $db->table('orphanage_contributions')->insert([
                'cycle_date'   => $date,
                'character_id' => $characterId,
                'gold_amount'  => $amount,
                'created_at'   => date('Y-m-d H:i:s'),
            ]);

            if ($db->transStatus() === false) {
                throw new \RuntimeException('Orphanage contribution failed');
            }

            $db->transCommit();
        } catch (\Throwable $e) {
            $db->transRollback();
            log_message('error', 'Orphanage donation failed: {message}', ['message' => $e->getMessage()]);

            return ['success' => false, 'message' => 'Не удалось сделать пожертвование.'];
        }

        $personal = self::personalToday($characterId);
        $isActive = self::reachedTier($newTotal) >= 1 && $personal >= self::DAILY_MIN;

        return [
            'success'        => true,
            'message'        => 'Вы пожертвовали ' . number_format($amount, 0, '.', ' ') . ' золота в Приют.',
            'amount'         => $amount,
            'personal_today' => $personal,
            'total_gold'     => $newTotal,
            'is_active'      => $isActive,
        ];
    }
}
