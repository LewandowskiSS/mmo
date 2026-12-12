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

    /** Источники пожертвования: комиссия в процентах (внутреннее золото фонда). */
    public const SOURCE_FEES = [
        'gold'      => 0.025, // золото на руках
        'bank_gold' => 0.05,  // золото в банке
        'diamonds'  => 0.0,   // изумруды
    ];

    /** Курс пересчёта: 1 изумруд = 5 000 золота фонда. */
    public const DIAMOND_GOLD_RATE = 5000;

    /** Минимум изумрудов за одно пожертвование. */
    public const MIN_DIAMOND_DONATION = 1;

    /** Персональный бонус опыта (процентов) при активации личного баффа. */
    public const PERSONAL_XP_BONUS = 5;

    /** Длительность персонального бонуса в секундах. */
    public const PERSONAL_BONUS_SECONDS = 3600;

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

    /** Ключ кеша серверной части статуса Приюта (Redis/кеш CI4, TTL 10 с). */
    public const CACHE_STATUS_KEY = 'orphanage:status_v1';
    public const CACHE_STATUS_TTL = 10;

    /**
     * Статус Приюта для страницы и карточки на главной.
     *
     * Серверная часть (строка цикла, тиры, лента последних вкладов) кешируется
     * на CACHE_STATUS_TTL секунд, чтобы частые шаги /walk и удары /battle не
     * дёргали лишний SELECT в MySQL. Личные данные (сегодняшний вклад, истории,
     * балансы) всегда читаются свежими.
     */
    public static function getStatus(int $characterId): array
    {
        $base = self::cycleBase();

        $cycle     = $base['cycle'];
        $totalGold = max(0, (int) $cycle->total_gold);
        $personal  = self::personalToday($characterId);

        $reached  = self::reachedTier($totalGold);
        $isActive = $reached >= 1 && $personal >= self::DAILY_MIN;

        $totals = self::totalAllTime($characterId);

        return [
            'cycle_date'       => (string) $cycle->cycle_date,
            'total_gold'       => $totalGold,
            'tiers'            => $base['tiers'],
            'reached_tier'     => $reached,
            'top_percent'      => $base['top_percent'],
            'reset_in'         => self::secondsUntilReset(),
            'personal_today'   => $personal,
            'daily_min'        => self::DAILY_MIN,
            'personal_percent' => (int) min(100, floor($personal / self::DAILY_MIN * 100)),
            'is_active'        => $isActive,
            'active_tier'      => $isActive ? $reached : 0,
            'buffs'            => self::getActiveBuffs($characterId),
            'personal_bonus'   => self::PERSONAL_XP_BONUS,
            'personal_bonus_active' => $isActive,
            'total_all_time'   => $totals['gold'],
            'totals'           => $totals,
            'mine'             => self::personalContributions($characterId),
            'recent'           => $base['recent'],
            'min_donation'     => self::MIN_DONATION,
            'min_diamond_donation' => self::MIN_DIAMOND_DONATION,
            'diamond_rate'     => self::DIAMOND_GOLD_RATE,
            'sources'          => [
                ['key' => 'gold', 'label' => 'Золото на руках', 'fee' => 2.5, 'currency' => 'gold'],
                ['key' => 'bank_gold', 'label' => 'Золото в банке', 'fee' => 5.0, 'currency' => 'gold'],
                ['key' => 'diamonds', 'label' => 'Изумруды', 'fee' => 0.0, 'currency' => 'diamonds'],
            ],
            'gold_balance'     => self::goldBalance($characterId),
            'bank_balance'     => self::bankBalance($characterId),
            'diamond_balance'  => self::diamondBalance($characterId),
            'history'          => self::contributionHistory($characterId),
        ];
    }

    /**
     * Серверная часть статуса за 10 секунд (Redis-кеш, backup — файловый кеш CI4):
     * строка цикла, описание тиров, лента последних пожертвований.
     *
     * @return array{cycle:object, tiers:array<int,array<string,mixed>>, top_percent:int, recent:array<int,array<string,mixed>>}
     */
    private static function cycleBase(): array
    {
        try {
            $cached = cache(self::CACHE_STATUS_KEY);
            if (is_array($cached) && isset($cached['cycle'], $cached['tiers'])) {
                return $cached;
            }
        } catch (\Throwable $e) {
            log_message('debug', 'Orphanage cache read failed: {message}', ['message' => $e->getMessage()]);
        }

        $cycle     = self::currentCycle();
        $totalGold = max(0, (int) $cycle->total_gold);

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

        $base = [
            'cycle'       => $cycle,
            'tiers'       => $tiers,
            'top_percent' => $tiers[count($tiers) - 1]['percent'],
            'recent'      => self::recentContributions(),
        ];

        try {
            cache()->save(self::CACHE_STATUS_KEY, $base, self::CACHE_STATUS_TTL);
        } catch (\Throwable $e) {
            log_message('debug', 'Orphanage cache save failed: {message}', ['message' => $e->getMessage()]);
        }

        return $base;
    }

    /**
     * Инвалидация кеша серверной части — вызывается сразу после успешной
     * транзакции пожертвования, чтобы прогресс тиров был виден мгновенно.
     */
    public static function invalidateStatusCache(): void
    {
        try {
            cache()->delete(self::CACHE_STATUS_KEY);
        } catch (\Throwable $e) {
            log_message('debug', 'Orphanage cache delete failed: {message}', ['message' => $e->getMessage()]);
        }
    }


    /** Баланс золота персонажа для страницы Приюта. */
    public static function goldBalance(int $characterId): int
    {
        return self::balances($characterId)['gold'];
    }

    /** Баланс на банковском счёте (отдельная колонка той же строки `characters`). */
    public static function bankBalance(int $characterId): int
    {
        return self::balances($characterId)['bank'];
    }

    /** Баланс изумрудов. */
    public static function diamondBalance(int $characterId): int
    {
        return self::balances($characterId)['diamonds'];
    }

    /**
     * Балансы персонажа для формы пожертвования.
     *
     * @return array{gold:int, bank:int, diamonds:int}
     */
    public static function balances(int $characterId): array
    {
        if ($characterId <= 0) {
            return ['gold' => 0, 'bank' => 0, 'diamonds' => 0];
        }

        $row = (new CharacterModel())->select('gold, bank_balance, diamonds')->find($characterId);

        return [
            'gold'     => max(0, (int) ($row->gold ?? 0)),
            'bank'     => max(0, (int) ($row->bank_balance ?? 0)),
            'diamonds' => max(0, (int) ($row->diamonds ?? 0)),
        ];
    }

    /** Комиссия источника в процентах (0 для неизвестного/изумрудов). */
    public static function feePercent(string $source): float
    {
        return (float) (self::SOURCE_FEES[$source] ?? 0.0);
    }

    /**
     * Итоговая стоимость списания: amount + комиссия (ceil, только для золота).
     */
    public static function totalCost(string $source, int $amount): int
    {
        $amount = max(0, $amount);
        if ($source === 'diamonds') {
            return $amount; // изумруды без комиссии
        }
        $fee = self::feePercent($source);

        return $fee > 0 ? (int) ceil($amount * (1 + $fee)) : $amount;
    }

    /** Комиссия в золоте для суммы `amount` и источника. */
    public static function feeAmount(string $source, int $amount): int
    {
        return max(0, self::totalCost($source, $amount) - max(0, $amount));
    }

    /**
     * Золото, зачисляемое в фонд/личный вклад: изумруды пересчитываются по курсу.
     */
    public static function creditGold(string $source, int $amount): int
    {
        $amount = max(0, $amount);

        return $source === 'diamonds' ? $amount * self::DIAMOND_GOLD_RATE : $amount;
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

    /**
     * Личный вклад за текущие игровые сутки в золотом эквиваленте
     * (изумруды пересчитываются по курсу DIAMOND_GOLD_RATE).
     */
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

    /**
     * Суммарный вклад игрока за всё время (золото и изумруды отдельно).
     *
     * @return array{gold:int, diamonds:int, donated_gold:int, donated_bank:int, fees:int, count:int}
     */
    public static function totalAllTime(int $characterId): array
    {
        $empty = ['gold' => 0, 'diamonds' => 0, 'donated_gold' => 0, 'donated_bank' => 0, 'fees' => 0, 'count' => 0];
        if ($characterId <= 0) {
            return $empty;
        }

        $rows = (new OrphanageContributionModel())
            ->where('character_id', $characterId)
            ->findAll();

        return self::aggregate($rows);
    }

    /**
     * Слагаемые вкладов: суммы по источникам, изумруды и общий золотой эквивалент.
     *
     * @param array<int, object|array> $rows
     *
     * @return array{gold:int, diamonds:int, donated_gold:int, donated_bank:int, fees:int, count:int}
     */
    private static function aggregate(array $rows): array
    {
        $out = [
            'gold'         => 0, // золотой эквивалент всех вкладов (включая изумруды по курсу)
            'diamonds'     => 0, // вложенные изумруды
            'donated_gold' => 0, // золото с кошелька (gold)
            'donated_bank' => 0, // золото с банка (bank_gold)
            'fees'         => 0, // уплаченные комиссии
            'count'        => 0, // число пожертвований
        ];

        foreach ($rows as $row) {
            $r            = is_array($row) ? (object) $row : $row;
            $currency     = (string) ($r->currency ?? 'gold');
            $goldAmount   = max(0, (int) ($r->gold_amount ?? 0));
            $diamondAmt   = max(0, (int) ($r->diamonds_amount ?? 0));

            $out['gold']   += $goldAmount;
            $out['fees']   += max(0, (int) ($r->fee_paid ?? 0));
            $out['count']  += 1;

            if ($currency === 'diamonds') {
                $out['diamonds'] += $diamondAmt;
            } elseif ($currency === 'bank_gold') {
                $out['donated_bank'] += $goldAmount;
            } else {
                $out['donated_gold'] += $goldAmount;
            }
        }

        return $out;
    }

    /** Личные пожертвования персонажа для модалки «История пожертвований». */
    public static function personalContributions(int $characterId, int $limit = 25): array
    {
        if ($characterId <= 0) {
            return [];
        }

        $rows = (new OrphanageContributionModel())
            ->where('character_id', $characterId)
            ->orderBy('id', 'DESC')
            ->findAll($limit);

        $out = [];
        foreach ($rows as $row) {
            $currency = (string) ($row->currency ?? 'gold');
            $out[]    = [
                'id'              => (int) $row->id,
                'cycle_date'      => (string) $row->cycle_date,
                'currency'        => $currency,
                'gold'            => max(0, (int) $row->gold_amount),
                'diamonds'        => max(0, (int) ($row->diamonds_amount ?? 0)),
                'fee'             => max(0, (int) ($row->fee_paid ?? 0)),
                'created_at'      => (string) $row->created_at,
                'created_ts'      => strtotime((string) $row->created_at) ?: 0,
            ];
        }

        return $out;
    }

    /** Синоним personalContributions() с ограничением для модалки истории. */
    public static function contributionHistory(int $characterId, int $limit = 25): array
    {
        return self::personalContributions($characterId, $limit);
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
                'currency'     => (string) ($row->currency ?? 'gold'),
                'diamonds'     => (int) ($row->diamonds_amount ?? 0),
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
     * Пожертвование в Приют.
     *
     * Источники:
     *  - `gold`      (золото на руках): комиссия 2.5%, списание ceil(amount * 1.025);
     *  - `bank_gold` (золото на банковском счёте): комиссия 5%, списание ceil(amount * 1.05);
     *  - `diamonds`  (изумруды): без комиссии, в фонд зачисляется amount * DIAMOND_GOLD_RATE.
     *
     * Строго в транзакции с SELECT ... FOR UPDATE по строке `characters`
     * (банковский счёт и изумруды лежат в той же строке) и строке `orphanage_cycles`.
     *
     * @return array{success:bool, message:string, amount?:int, cost?:int, fee?:int, currency?:string, credited?:int, personal_today?:int, total_gold?:int, is_active?:bool}
     */
    public static function donate(int $characterId, string $source = 'gold', int $amount = 0): array
    {
        $source = isset(self::SOURCE_FEES[$source]) ? $source : 'gold';
        $amount = max(0, $amount);

        $min = $source === 'diamonds' ? self::MIN_DIAMOND_DONATION : self::MIN_DONATION;
        if ($amount < $min) {
            return [
                'success' => false,
                'message' => $source === 'diamonds'
                    ? 'Минимальное пожертвование — ' . self::MIN_DIAMOND_DONATION . ' изумруд(а).'
                    : 'Минимальное пожертвование — ' . self::MIN_DONATION . ' золота.',
            ];
        }

        $cost     = self::totalCost($source, $amount);
        $feePaid  = $source === 'diamonds' ? 0 : self::feeAmount($source, $amount);
        $credited = self::creditGold($source, $amount);

        $db       = db_connect();
        $date     = self::today();
        $now      = date('Y-m-d H:i:s');
        $newTotal = 0;

        $db->transBegin();
        try {
            $locked = $db->query('SELECT * FROM characters WHERE id = ? FOR UPDATE', [$characterId])->getRow();
            if (! $locked) {
                $db->transRollback();

                return ['success' => false, 'message' => 'Персонаж не найден.'];
            }

            if ($source === 'diamonds') {
                if ((int) ($locked->diamonds ?? 0) < $cost) {
                    $db->transRollback();

                    return ['success' => false, 'message' => 'Недостаточно изумрудов для пожертвования.'];
                }
                $db->table('characters')->where('id', $characterId)->update([
                    'diamonds' => (int) $locked->diamonds - $cost,
                ]);
            } elseif ($source === 'bank_gold') {
                if ((int) ($locked->bank_balance ?? 0) < $cost) {
                    $db->transRollback();

                    return ['success' => false, 'message' => 'Недостаточно золота на банковском счёте.'];
                }
                $db->table('characters')->where('id', $characterId)->update([
                    'bank_balance' => (int) $locked->bank_balance - $cost,
                ]);
            } else {
                if ((int) $locked->gold < $cost) {
                    $db->transRollback();

                    return ['success' => false, 'message' => 'Недостаточно золота для пожертвования (с комиссией 2.5%).'];
                }
                $db->table('characters')->where('id', $characterId)->update([
                    'gold' => (int) $locked->gold - $cost,
                ]);
            }
            if ($db->transStatus() === false) {
                throw new \RuntimeException('Orphanage currency update failed');
            }

            // Списание с банка — обычная банковская операция: фиксируем в истории (аддитивно).
            if ($source === 'bank_gold' && $cost > 0) {
                $db->table('bank_transactions')->insert([
                    'character_id'     => $characterId,
                    'type'             => 'withdraw',
                    'amount'           => $cost,
                    'transaction_hash' => hash('sha256', $characterId . '|orphanage|' . $cost . '|' . microtime(true) . '|' . bin2hex(random_bytes(16))),
                    'created_at'       => $now,
                ]);
            }

            // Строка цикла тоже блокируется: при гонке параллельные вклады не теряются.
            $cycleRow = $db->query('SELECT * FROM orphanage_cycles WHERE cycle_date = ? FOR UPDATE', [$date])->getRow();
            if ($cycleRow) {
                $newTotal = max(0, (int) $cycleRow->total_gold) + $credited;
                $db->table('orphanage_cycles')->where('id', (int) $cycleRow->id)->update([
                    'total_gold' => $newTotal,
                    'updated_at' => $now,
                ]);
            } else {
                $newTotal = $credited;
                $db->table('orphanage_cycles')->insert([
                    'cycle_date' => $date,
                    'total_gold' => $credited,
                    'tier1_goal' => self::TIER_GOALS[1],
                    'tier2_goal' => self::TIER_GOALS[2],
                    'tier3_goal' => self::TIER_GOALS[3],
                    'updated_at' => $now,
                ]);
            }

            $db->table('orphanage_contributions')->insert([
                'cycle_date'      => $date,
                'character_id'    => $characterId,
                'gold_amount'     => $credited,
                'currency'        => $source,
                'fee_paid'        => $feePaid,
                'diamonds_amount' => $source === 'diamonds' ? $amount : 0,
                'created_at'      => $now,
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

        // Сразу после успешной транзакции сбрасываем 10-секундный кеш фонда,
        // чтобы прогресс тиров и лента вкладов обновились мгновенно.
        self::invalidateStatusCache();

        if ($source === 'diamonds') {
            $message = 'Вы пожертвовали ' . number_format($amount, 0, '.', ' ') . ' изумруд(ов) в Приют ('
                . number_format($credited, 0, '.', ' ') . ' золота фонда).';
        } else {
            $label   = $source === 'bank_gold' ? 'золота с банковского счёта' : 'золота';
            $message = 'Вы пожертвовали ' . number_format($amount, 0, '.', ' ') . ' ' . $label . ' в Приют';
            if ($feePaid > 0) {
                $message .= ' (списано ' . number_format($cost, 0, '.', ' ') . ', комиссия ' . number_format($feePaid, 0, '.', ' ') . ').';
            } else {
                $message .= '.';
            }
        }

        return [
            'success'        => true,
            'message'        => $message,
            'amount'         => $amount,
            'cost'           => $cost,
            'fee'            => $feePaid,
            'currency'       => $source,
            'credited'       => $credited,
            'personal_today' => $personal,
            'total_gold'     => $newTotal,
            'is_active'      => $isActive,
        ];
    }
}
