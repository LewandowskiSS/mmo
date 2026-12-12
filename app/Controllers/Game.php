<?php

namespace App\Controllers;

use App\Config\ItemLevels;
use App\Libraries\LootGenerator;
use App\Models\BattleLogModel;
use App\Models\CharacterModel;
use App\Models\BankTransactionModel;
use App\Models\BankInvestmentHistoryModel;
use App\Models\BattleSessionModel;
use App\Models\CharacterTaskModel;
use App\Models\ChestModel;
use App\Models\DailyTaskModel;
use App\Models\EventLogModel;
use App\Models\FlavorTextModel;
use App\Models\InventoryModel;
use App\Models\ItemModel;
use App\Models\LocationModel;
use App\Models\MiningSessionModel;
use App\Models\MonsterModel;
use App\Models\StorageModel;

class Game extends BaseController
{
    // 1 энергия восстанавливается за это число секунд.
    private const ENERGY_REGEN_SECONDS = 180;
    private const HP_REGEN_SECONDS = 180;
    private const INVENTORY_CAPACITY = 10000;
    // Предметов сумки на одну страницу инвентаря.
    protected const INVENTORY_PER_PAGE = 25;
    // Свободных очков характеристик за каждый новый уровень.
    protected const STAT_POINTS_PER_LEVEL = 4;
    // Инвестиционный вклад: ставка 5% за каждые полные 24 часа и лимит вклада.
    protected const INVESTMENT_RATE = 0.05;
    protected const INTEREST_PERIOD_SECONDS = 86400;
    public const MAX_INVESTMENT = 1000000;
    // Авто-инвестирование добычи золота: допустимые проценты отчислений.
    public const AUTO_INVEST_PERCENTS = [0, 5, 10, 20];
    // Допустимые масштабы графика динамики вклада.
    public const INVESTMENT_CHART_PERIODS = ['24h', '7d', 'all'];
    // Сцена путешествия (/walk): максимум шагов за одну серию (только тратит энергию).
    public const TRAVEL_MAX_BATCH = 10;
    /**
     * Оригинальные фоны биомов (public/img/bg/, генератор tools/generate_bg.php)
     * для сцены путешествия. Привязка идёт по slug локации (фолбэк — префикс
     * slug и название), дефолт — «Шепчущая чаща».
     */
    protected const TRAVEL_BIOME_MAP = [
        'quiet_valley' => 'forest_whisper',
        'stone_pass'   => 'dunes_ash',
        'sunset_coast' => 'dunes_ash',
    ];
    protected const TRAVEL_BIOME_DEFAULT = 'forest_whisper';
    /** ID предмета «Медная руда» в items — определяется по названию и типу. */
    private function copperOreItemId(): int
    {
        $item = (new ItemModel())
            ->where('name', 'Медная руда')
            ->where('type', 'material')
            ->first();

        return $item ? (int) $item->id : 0;
    }

    public function index()
    {
        $character = $this->currentCharacter();
        if (! $character) {
            return redirect()->to('/login');
        }

        $character = $this->regenEnergy($character);
        $character = $this->regenHp($character);

        $xpNeeded = $this->xpNeeded($character->level);

        // Карточки на главной: выполненные задания сегодня и суммарные ключи
        // Ensure daily tasks are assigned before counting them
        $this->assignTasks($character);

        $taskRows = (new CharacterTaskModel())
            ->where('character_id', $character->id)
            ->where('period', 'daily')
            ->where('task_date', date('Y-m-d'))
            ->findAll();
        $tasksCompleted = 0;
        foreach ($taskRows as $r) {
            if ((bool) $r->claimed || (int) $r->progress >= (int) $r->target) {
                $tasksCompleted++;
            }
        }
        $keysTotal = (int) ($character->bronze_keys ?? 0) + (int) ($character->silver_keys ?? 0) + (int) ($character->gold_keys ?? 0);

        // Карточка «Цель Приюта» на главной: прогресс суточного фонда и личный бафф.
        $orphanage = \App\Libraries\OrphanageService::getStatus((int) $character->id);

        // Живой счётчик «В игре» (Redis, Sorted Set online:characters).
        $onlineCount = (int) (self::$layoutData['onlineCount'] ?? \App\Libraries\RedisTracker::onlineCount());

        return view('game/dashboard', [
            'character'       => $character,
            'tasks_completed' => $tasksCompleted,
            'tasks_total'     => self::TASK_LIMITS['daily'] ?? 5,
            'keys_total'      => $keysTotal,
            'orphanage'       => $orphanage,
            'online_count'    => $onlineCount,
            'redis_online'    => (bool) (self::$layoutData['redisOnline'] ?? \App\Libraries\RedisTracker::isAvailable()),
        ]);
    }

    public function walkPage()
    {
        $character = $this->currentCharacter();
        if (! $character) {
            return redirect()->to('/login');
        }

        $character = $this->regenEnergy($character);
        $character = $this->regenHp($character);
        $xpNeeded  = $this->xpNeeded($character->level);
        $location  = $this->currentLocation($character);

        return view('game/walk', array_merge([
            'character'      => $character,
            'location'       => $location,
            'xp_needed'      => $xpNeeded,
            'xp_percent'     => min(100, (int) round($character->xp / $xpNeeded * 100)),
            'hp_percent'     => (int) round($character->hp / $character->max_hp * 100),
            'energy_percent' => (int) round($character->energy / $character->max_energy * 100),
            'rest_cost'      => max(1, $character->max_hp - $character->hp),
            'event_log'      => (new EventLogModel())
                ->where('character_id', $character->id)
                ->orderBy('id', 'DESC')
                ->findAll(5),
        ], $this->travelScene($character, $location)));
    }

    /**
     * Данные сцены путешествия для `/walk`: фон биома текущей локации
     * (только оригинальные изображения из public/img/bg/), косметика и цвет
     * активного никнейма, бейджи бонусов, доступные локации и стартовые
     * зелья из сумки. Никаких сторонних иллюстраций на странице нет.
     *
     * @return array<string,mixed>
     */
    protected function travelScene($character, ?object $location = null): array
    {
        $character = $character ?? $this->currentCharacter();
        if (! $character) {
            return [];
        }

        $xc = \App\Libraries\UsernameColour::activeStyle((int) $character->id);

        return [
            'scene_biome'     => $this->travelBiome($location),
            'scene_bg'        => $this->travelBackground($location),
            'scene_avatar'    => \App\Libraries\Cosmetics::avatarPath($character->profile_avatar ?? null),
            'scene_name'      => (string) $character->name,
            'scene_tag'       => (string) ($character->tag ?? '0000'),
            'scene_style'     => (string) $xc['style'],
            'scene_class'     => (string) $xc['class'],
            'scene_bonuses'   => $this->travelBonuses($character),
            'scene_locations' => $this->travelLocations($character),
            'scene_potions'   => $this->travelPotions($character),
            'scene_state'     => $this->characterState($character),
            'scene_max_batch' => self::TRAVEL_MAX_BATCH,
        ];
    }

    /**
     * Код биома локации для сцены путешествия:
     * forest_whisper (лес) / dunes_ash (пустыня, камни) / frost_gorge (горы, зима) /
     * basalt_gates (вулканы) / exotic_astral_rift (астрал).
     */
    protected function travelBiome(?object $location): string
    {
        $slug = strtolower((string) ($location->slug ?? ''));
        $name = mb_strtolower((string) ($location->name ?? ''));
        $hay  = $slug . ' ' . $name;

        if ($slug !== '' && isset(self::TRAVEL_BIOME_MAP[$slug])) {
            return self::TRAVEL_BIOME_MAP[$slug];
        }

        $patterns = [
            'exotic_astral_rift' => ['astral', 'rift', 'astra', 'void', 'астрал', 'разлом', 'косм'],
            'basalt_gates'       => ['volcan', 'basalt', 'lava', 'вулкан', 'базальт', 'лав'],
            'frost_gorge'        => ['frost', 'ice', 'snow', 'winter', 'гор', 'зим', 'лёд', 'лед', 'снег', 'мороз'],
            'dunes_ash'          => ['desert', 'dune', 'sand', 'stone', 'canyon', 'пуст', 'дюн', 'пес', 'камен', 'скал'],
            'forest_whisper'     => ['forest', 'wood', 'valley', 'meadow', 'лес', 'чащ', 'долин', 'луг'],
        ];
        foreach ($patterns as $biome => $needles) {
            foreach ($needles as $needle) {
                if ($needle !== '' && str_contains($hay, $needle)) {
                    return $biome;
                }
            }
        }

        return self::TRAVEL_BIOME_DEFAULT;
    }

    /** Относительный путь фона биома из оригинального набора public/img/bg/. */
    protected function travelBackground(?object $location): string
    {
        $biome = $this->travelBiome($location);
        $path  = 'img/bg/' . $biome . '.png';

        return is_file(FCPATH . $path) ? $path : 'img/bg/' . self::TRAVEL_BIOME_DEFAULT . '.png';
    }

    /**
     * Бонусы сцены путешествия в процентах: опыт, золото, шанс редкости.
     * Считаются от надетого снаряжения по формуле SimpleMMO: опыт — 3% за
     * уровень экипировки (максимум 30%), золото — 2% (максимум 30%),
     * шанс редкости — 1.5% + бонус удачи амулета (максимум 15%), плюс
     * активные баффы Приюта (/orphanage, OrphanageService::getActiveBuffs()).
     *
     * Ключи `gear`/`orphanage` — разбивка для подсказки на капсулах /walk.
     *
     * @return array{xp:int, gold:int, rarity:int, tier:int, gear:array, orphanage:array}
     */
    protected function travelBonuses($character): array
    {
        $characterId = (int) ($character->id ?? 0);

        $rows = db_connect()->table('inventory')
            ->select('inventory.item_level, items.required_level, items.type')
            ->join('items', 'items.id = inventory.item_id')
            ->where('inventory.character_id', $characterId)
            ->where('inventory.equipped', 1)
            ->get()->getResult();

        $gearLevelSum = 0;
        $amuletLevel  = 0;
        foreach ($rows as $row) {
            $level = (int) ($row->item_level ?? 0) ?: (int) ($row->required_level ?? 0);
            $gearLevelSum += max(0, $level);
            if ((string) $row->type === 'amulet') {
                $amuletLevel = max(0, $level);
            }
        }

        $gear = [
            'xp'     => min(30, (int) floor($gearLevelSum * 0.03)),
            'gold'   => min(30, (int) floor($gearLevelSum * 0.02)),
            'rarity' => min(15, (int) floor($gearLevelSum * 0.015) + (int) floor($amuletLevel * 0.02)),
        ];

        $orphanage = \App\Libraries\OrphanageService::getActiveBuffs($characterId);

        return [
            'xp'        => $gear['xp'] + (int) $orphanage['exp'],
            'gold'      => $gear['gold'] + (int) $orphanage['gold'],
            'rarity'    => $gear['rarity'] + (int) $orphanage['rarity'],
            'tier'      => (int) $orphanage['tier'],
            'gear'      => $gear,
            'orphanage' => [
                'xp'     => (int) $orphanage['exp'],
                'gold'   => (int) $orphanage['gold'],
                'rarity' => (int) $orphanage['rarity'],
            ],
        ];
    }


    /**
     * Доступные персонажу локации для кнопки «Сменить локацию» на сцене путешествия.
     * WIP-локации выводим, но помечаем флагом `wip` (переход сервер всё равно отклонит).
     *
     * @return array<int,array<string,mixed>>
     */
    protected function travelLocations($character): array
    {
        $level = (int) $character->level;
        $out   = [];

        foreach ((new LocationModel())->orderBy('sort_order', 'ASC')->orderBy('id', 'ASC')->findAll() as $loc) {
            $wip      = (int) $loc->is_wip === 1;
            $minLevel = (int) $loc->min_level;
            $out[] = [
                'id'          => (int) $loc->id,
                'slug'        => (string) $loc->slug,
                'name'        => (string) $loc->name,
                'description' => (string) ($loc->description ?? ''),
                'image'       => (string) ($loc->image ?? ''),
                'biome'       => $this->travelBiome($loc),
                'min_level'   => $minLevel,
                'travel_cost' => (int) $loc->travel_cost,
                'wip'         => $wip,
                'current'     => (int) $loc->id === (int) ($character->location_id ?? 1),
                'locked'      => $wip || $level < $minLevel,
            ];
        }

        return $out;
    }

    /**
     * Лечебные и энергетические зелья из сумки для мгновенного использования
     * на сцене путешествия. Только расходники с реальным эффектом
     * (`stat = hp|energy`); надетые и заблокированные строки не участвуют.
     *
     * @return array<int,array<string,mixed>>
     */
    protected function travelPotions($character): array
    {
        $rows = db_connect()->table('inventory')
            ->select('inventory.id AS inv_id, inventory.quantity, items.name, items.stat, items.value, items.emoji, items.rarity')
            ->join('items', 'items.id = inventory.item_id')
            ->where('inventory.character_id', (int) $character->id)
            ->where('inventory.equipped', 0)
            ->where('items.type', 'consumable')
            ->whereIn('items.stat', ['hp', 'energy'])
            ->orderBy('items.stat', 'ASC')
            ->orderBy('items.value', 'ASC')
            ->get()->getResult();

        $out = [];
        foreach ($rows as $row) {
            $icon = (string) game_icon_src((string) $row->emoji, 'consumable');
            if ($icon === '') {
                $icon = (string) $row->stat === 'energy' ? '/img/misc/energy_potion.png' : '/img/misc/health_potion.png';
            }
            $out[] = [
                'inv_id'   => (int) $row->inv_id,
                'name'     => (string) $row->name,
                'stat'     => (string) $row->stat,
                'value'    => (int) $row->value,
                'quantity' => (int) $row->quantity,
                'rarity'   => (string) ($row->rarity ?: 'common'),
                'icon'     => $icon,
            ];
        }

        return $out;
    }

    public function walk()
    {
        $character = $this->currentCharacter();
        if (! $character) {
            return $this->response->setStatusCode(401)->setJSON(['success' => false, 'message' => 'Не авторизован']);
        }

        // Прогулка не требует энергии. Анти-бот задержка:
        if ($character->last_step_at && (time() - strtotime($character->last_step_at)) < 2) {
            return $this->response->setJSON([
                'success' => false,
                'type'    => 'cooldown',
                'message' => 'Не так быстро! Подожди пару секунд.',
                'state'   => $this->characterState($character),
            ]);
        }

        (new CharacterModel())->update($character->id, ['last_step_at' => date('Y-m-d H:i:s')]);
        $this->progressTask($character->id, 'walk');
        $this->incrementCounter($character->id, 'steps_total');

        return $this->response->setJSON($this->walkEvent($character));
    }

    /**
     * Серия шагов («Спринт») со сцены путешествия: до TRAVEL_MAX_BATCH шагов одним
     * запросом. Каждый шаг списывает 1 энергию (обычная прогулка бесплатна),
     * поэтому быстрый путь честно ограничен ресурсом. Розыгрыш идёт той же
     * функцией walkEvent(), но событие боя прерывает серию (бой нужно отыграть).
     * Списывание энергии и персонаж-строка блокируются в транзакции FOR UPDATE.
     */
    public function walkBatch()
    {
        $character = $this->currentCharacter();
        if (! $character) {
            return $this->response->setStatusCode(401)->setJSON(['success' => false, 'message' => 'Не авторизован']);
        }

        if ($character->last_step_at && (time() - strtotime($character->last_step_at)) < 2) {
            return $this->response->setJSON([
                'success' => false,
                'type'    => 'cooldown',
                'message' => 'Не так быстро! Подожди пару секунд.',
                'state'   => $this->characterState($character),
            ]);
        }

        $steps = (int) $this->request->getPost('steps');
        if ($steps < 1) {
            $steps = 3;
        }
        $steps = min(self::TRAVEL_MAX_BATCH, $steps);

        if ((int) $character->energy < $steps) {
            return $this->response->setJSON([
                'success' => false,
                'type'    => 'no_energy',
                'message' => 'Недостаточно энергии: спринт требует 1 энергию за шаг.',
                'state'   => $this->characterState($character),
            ]);
        }

        $db = db_connect();
        $db->transBegin();
        try {
            $fresh = $db->query('SELECT * FROM characters WHERE id = ? FOR UPDATE', [(int) $character->id])->getRow();
            if (! $fresh || (int) $fresh->energy < $steps) {
                $db->transRollback();
                return $this->response->setJSON([
                    'success' => false,
                    'type'    => 'no_energy',
                    'message' => 'Недостаточно энергии: спринт требует 1 энергию за шаг.',
                    'state'   => $this->characterState($character),
                ]);
            }

            $db->table('characters')->where('id', (int) $fresh->id)->update([
                'energy'          => (int) $fresh->energy - $steps,
                'last_energy_at'  => date('Y-m-d H:i:s'),
                'last_step_at'    => date('Y-m-d H:i:s'),
                'steps_total'     => (int) $fresh->steps_total + $steps,
            ]);
            if ($db->transStatus() === false) {
                throw new \RuntimeException('Sprint energy update failed');
            }
            $db->transCommit();
        } catch (\Throwable $e) {
            $db->transRollback();
            log_message('error', 'Walk sprint failed: {message}', ['message' => $e->getMessage()]);

            return $this->response->setStatusCode(500)->setJSON(['success' => false, 'message' => 'Не удалось выполнить спринт']);
        }

        $character = (new CharacterModel())->find($character->id);
        $this->progressTask($character->id, 'walk', $steps);

        $event = $this->walkEvent($character);
        $event['batch'] = ['steps' => $steps, 'energy_spent' => $steps];

        return $this->response->setJSON($event);
    }

    /**
     * JSON для быстрого меню «Зелья» на сцене путешествия: актуальный список
     * зелий из сумки и состояние персонажа (после лечения список обновляется).
     */
    public function walkPotions()
    {
        $character = $this->currentCharacter();
        if (! $character) {
            return $this->response->setStatusCode(401)->setJSON(['success' => false, 'message' => 'Не авторизован']);
        }

        $character = $this->regenHp($this->regenEnergy($character));

        return $this->response->setJSON([
            'success' => true,
            'potions' => $this->travelPotions($character),
            'state'   => $this->characterState($character),
        ]);
    }

    public function locations()
    {
        $character = $this->currentCharacter();
        if (! $character) {
            return redirect()->to('/login');
        }

        return view('game/locations', [
            'character'         => $character,
            'locations'         => (new LocationModel())->orderBy('sort_order', 'ASC')->orderBy('id', 'ASC')->findAll(),
            'currentLocationId' => (int) ($character->location_id ?? 1),
        ]);
    }

    public function travelLocation()
    {
        $character = $this->currentCharacter();
        if (! $character) {
            return $this->response->setStatusCode(401)->setJSON(['ok' => false, 'message' => 'Не авторизован']);
        }

        $locationId = (int) $this->request->getPost('location_id');
        if ($locationId <= 0) {
            return $this->response->setJSON(['ok' => false, 'message' => 'Не указана локация']);
        }

        if ($locationId === (int) ($character->location_id ?? 1)) {
            return $this->response->setJSON(['ok' => false, 'message' => 'Ты уже находишься в этой локации']);
        }

        $location = (new LocationModel())->find($locationId);
        if (! $location) {
            return $this->response->setJSON(['ok' => false, 'message' => 'Локация не найдена']);
        }

        if ((int) $location->is_wip === 1) {
            return $this->response->setJSON(['ok' => false, 'message' => 'Локация в разработке (WIP)']);
        }

        if ((int) $character->level < (int) $location->min_level) {
            return $this->response->setJSON(['ok' => false, 'message' => "Нужен уровень {$location->min_level}"]);
        }

        $cost = (int) $location->travel_cost;
        if ($cost > 0 && (int) $character->gold < $cost) {
            return $this->response->setJSON(['ok' => false, 'message' => 'Недостаточно золота']);
        }

        (new CharacterModel())->update($character->id, [
            'location_id' => $location->id,
            'gold'        => (int) $character->gold - $cost,
        ]);

        $this->logEvent($character->id, 'walk', "Ты отправился в путь: {$location->name}.");

        return $this->response->setJSON([
            'ok'         => true,
            'message'    => 'Ты прибыл в новую локацию!',
            'location'   => [
                'id'     => (int) $location->id,
                'slug'   => $location->slug,
                'name'   => $location->name,
                'image'  => $location->image,
            ],
            'state'      => $this->characterState($character),
        ]);
    }

    protected function currentLocation($character): ?object
    {
        $locationModel = new LocationModel();
        $locationId = (int) ($character->location_id ?? 1);
        $location = $locationId > 0 ? $locationModel->find($locationId) : null;

        // Если локация не найдена — используем локацию с id = 1 («Тихая долина»)
        if (! $location) {
            $location = $locationModel->find(1);
        }

        return $location;
    }

    public function skip()
    {
        $character = $this->currentCharacter();
        if (! $character) {
            return $this->response->setStatusCode(401)->setJSON(['success' => false, 'message' => 'Не авторизован']);
        }

        // Пропуск боя энергии не требует (только анти-бот задержка)
        if ($character->last_step_at && (time() - strtotime($character->last_step_at)) < 2) {
            return $this->response->setJSON([
                'success' => false,
                'type'    => 'cooldown',
                'message' => 'Не так быстро! Подожди пару секунд.',
                'state'   => $this->characterState($character),
            ]);
        }

        (new CharacterModel())->update($character->id, ['last_step_at' => date('Y-m-d H:i:s')]);

        // Пропуск: 15% — новый монстр, 85% — просто текст (без наград)
        $roll = random_int(1, 100);

        if ($roll <= 15) {
            return $this->response->setJSON($this->battleResponse($character, $this->spawnMonster($character->level)));
        }

        $text = $this->randomFlavorText();
        $this->logEvent($character->id, 'walk', $text);

        return $this->response->setJSON([
            'success' => true,
            'type'    => 'text',
            'message' => $text,
            'state'   => $this->characterState($character),
        ]);
    }

    public function battle()
    {
        $character = $this->currentCharacter();
        if (! $character) {
            return redirect()->to('/login');
        }

        $active = (new BattleSessionModel())
            ->where('character_id', $character->id)
            ->where('status', 'active')
            ->orderBy('id', 'DESC')
            ->first();

        if ($active) {
            return redirect()->to('/battle/' . $active->battle_hash);
        }

        return redirect()->to('/walk');
    }

    public function healer()
    {
        $character = $this->currentCharacter();
        if (! $character) {
            return redirect()->to('/login');
        }

        $showIntro = (int) ($character->healer_intro_seen ?? 0) === 0;
        if ($showIntro) {
            (new CharacterModel())->update($character->id, ['healer_intro_seen' => 1]);
        }

        return view('game/healer', ['character' => $character, 'showIntro' => $showIntro]);
    }

    public function heal()
    {
        $character = $this->currentCharacter();
        if (! $character) {
            return $this->response->setStatusCode(401)->setJSON(['success' => false, 'message' => 'Не авторизован']);
        }

        $today = date('Y-m-d');
        $healCount = $character->heal_last_date === $today ? (int) $character->heal_count : 0;

        if ($healCount >= 3) {
            return $this->response->setJSON([
                'success' => false,
                'message' => 'Лимит лечения на сегодня (3 раза) исчерпан.',
                'state'   => $this->characterState($character),
            ]);
        }

        if ((int) $character->hp >= (int) $character->max_hp) {
            return $this->response->setJSON([
                'success' => false,
                'message' => 'Здоровье и так полное.',
                'state'   => $this->characterState($character),
            ]);
        }

        $healCount++;
        $updated = (new CharacterModel())->update($character->id, [
            'hp'             => $character->max_hp,
            'heal_count'     => $healCount,
            'heal_last_date' => $today,
        ]);

        if (! $updated) {
            return $this->response->setStatusCode(500)->setJSON(['success' => false, 'message' => 'Не удалось завершить лечение.']);
        }

        $this->logEvent($character->id, 'heal', 'Целитель полностью восстановил здоровье.', null, '🧪');

        return $this->response->setJSON([
            'success'  => true,
            'message'  => "Здоровье полностью восстановлено! Лечений сегодня: {$healCount}/3.",
            'state'      => array_merge($this->characterState($character), ['hp' => (int) $character->max_hp]),
            'heal_count' => $healCount,
            'hp'         => (int) $character->max_hp,
            'max_hp'     => (int) $character->max_hp,
        ]);
    }

    public function rest()
    {
        $character = $this->currentCharacter();
        if (! $character) {
            return $this->response->setStatusCode(401)->setJSON(['success' => false, 'message' => 'Не авторизован']);
        }

        if ($character->hp >= $character->max_hp) {
            return $this->response->setJSON(['success' => false, 'message' => 'Здоровье и так полное.', 'state' => $this->characterState($character)]);
        }

        $cost = max(1, $character->max_hp - $character->hp);

        if ($character->gold < $cost) {
            return $this->response->setJSON(['success' => false, 'message' => 'Не хватает золота для отдыха.', 'state' => $this->characterState($character)]);
        }

        (new CharacterModel())->update($character->id, [
            'hp'         => $character->max_hp,
            'gold'       => $character->gold - $cost,
            'last_hp_at' => null,
        ]);

        return $this->response->setJSON([
            'success' => true,
            'message' => "Ты отдохнул и полностью восстановил здоровье (-{$cost} золота).",
            'state'   => $this->characterState($character),
        ]);
    }

    public function state()
    {
        $character = $this->currentCharacter();
        if (! $character) {
            return $this->response->setStatusCode(401)->setJSON(['error' => 'unauthorized']);
        }

        return $this->response->setJSON($this->characterState($character));
    }

    public function inventory()
    {
        $character = $this->currentCharacter();
        if (! $character) {
            return redirect()->to('/login');
        }

        $data = $this->inventoryData($character);

        return view('game/inventory', $data + [
            'character'     => $character,
            'equippedItems' => $data['equippedItems'],
            'limit'         => self::INVENTORY_CAPACITY,
        ]);
    }

    /**
     * JSON-эндпоинт инвентаря: GET /game/inventoryItems?page=N (+ фильтры и сортировка).
     * Список предметов сумки с учётом фильтров, 25 штук на страницу.
     */
    public function inventoryItems()
    {
        $character = $this->currentCharacter();
        if (! $character) {
            return $this->response->setStatusCode(401)->setJSON(['success' => false, 'message' => 'Не авторизован']);
        }

        $data = $this->inventoryData($character);

        return $this->response->setJSON([
            'success'     => true,
            'items'       => $data['items'],
            'page'        => $data['page'],
            'per_page'    => self::INVENTORY_PER_PAGE,
            'total_items' => $data['total'],
            'total_pages' => $data['totalPages'],
            'from'        => $data['from'],
            'to'          => $data['to'],
            'used'        => $data['used'],
            'filters'     => [
                'item_name' => $data['filterName'],
                'rarities'  => $data['filterRarities'],
                'types'     => $data['filterTypes'],
                'level_min' => $data['filterLevelMin'],
                'level_max' => $data['filterLevelMax'],
                'level_available' => $data['filterLevelAvailable'],
                'order_col' => $data['order_col'],
                'order'     => $data['order'],
            ],
        ]);
    }

    /**
     * Сериализация строки инвентаря для вьюхи и JSON `/game/inventoryItems`.
     * Возвращает РОВНО тот же набор полей, что отдаёт `window.__INV_SEED__`
     * (icon/typeName/rarityClass/rolled_value/quantity числом и т.д.), иначе
     * после AJAX-обновления Alpine рендерит сырые пути вместо `<img>`,
     * теряет колонку «Тип» и кнопки действий.
     *
     * @return array<string,mixed>
     */
    protected function inventoryItemPayload(object $it, int $characterLevel): array
    {
        $rarityColorMap = [
            'common'    => 'rarity-common',
            'uncommon'  => 'rarity-uncommon',
            'rare'      => 'rarity-rare',
            'elite'     => 'rarity-elite',
            'epic'      => 'rarity-epic',
            'legendary' => 'rarity-legendary',
            'celestial' => 'rarity-celestial',
            'exotic'    => 'rarity-exotic',
            'mythic'    => 'rarity-mythic',
            'ancient'   => 'rarity-ancient-textured',
        ];
        $rarityHex = [
            'common'    => '#cbd5e1',
            'uncommon'  => '#86efac',
            'rare'      => '#7dd3fc',
            'elite'     => '#9146ff',
            'epic'      => '#ff69ff',
            'legendary' => '#fbbf24',
            'celestial' => '#b1eb34',
            'exotic'    => '#b1eb34',
            'mythic'    => '#ff9e00',
            'ancient'   => '#ff007b',
        ];

        $type      = (string) $it->type;
        $rarity    = (string) ($it->rarity ?: 'common');
        $itemLevel = (int) ($it->item_level ?? 0) ?: (int) ($it->required_level ?? 0);
        $iconSrc   = (string) game_icon_src((string) $it->emoji, $type);
        // Материалы без собственной PNG-иконки — общая иконка руды.
        if ($iconSrc === '' && $type === 'material') {
            $iconSrc = '/img/ores/copper_ore.png';
        }

        return [
            'inv_id'       => (int) $it->inv_id,
            'item_id'      => (int) $it->item_id,
            'name'         => (string) $it->name,
            'type'         => $type,
            'typeName'     => ItemModel::TYPE_NAMES[$type] ?? $type,
            'stat'         => (string) ($it->stat ?? ''),
            'value'        => (int) $it->value,
            'rolled_value' => (int) ($it->rolled_value ?? 0) ?: (int) $it->value,
            'price'        => (int) ($it->price ?? 0),
            'description'  => (string) ($it->description ?? ''),
            'quantity'     => (int) $it->quantity,
            'equipped'     => (int) $it->equipped,
            'is_locked'    => (int) ($it->is_locked ?? 0),
            'item_level'   => $itemLevel,
            'levelLow'     => $itemLevel > 0 && $characterLevel < $itemLevel,
            'rarity'       => $rarity,
            'rarityClass'  => $rarityColorMap[$rarity] ?? 'text-slate-300',
            'rarityHex'    => $rarityHex[$rarity] ?? '#cbd5e1',
            'emoji'        => (string) $it->emoji,
            'icon'         => $iconSrc,
            'cmp'          => $it->cmp ?? null,
        ];
    }

    /**
     * Данные инвентаря (сумка) с пагинацией 25/страницу и учётом фильтров.
     * Выборка всегда привязана к character_id из сессии.
     *
     * @return array<string,mixed>
     */
    protected function inventoryData(object $character): array
    {
        $characterLevel = (int) ($character->level ?? 1);
        $orderCol = (string) ($this->request->getGet('order_col') ?: '');
        $order    = strtolower((string) ($this->request->getGet('order') ?: 'asc')) === 'desc' ? 'desc' : 'asc';
        $filterName = trim((string) ($this->request->getGet('item_name') ?? ''));
        $filterRarities = array_values(array_intersect(
            (array) $this->request->getGet('rarities'),
            ['common', 'uncommon', 'rare', 'elite', 'epic', 'legendary', 'celestial', 'exotic', 'mythic', 'ancient']
        ));
        $filterTypes = array_values(array_intersect(
            (array) $this->request->getGet('types'),
            array_keys(ItemModel::TYPE_NAMES)
        ));

        // Фильтр по уровню: диапазон От–До и «доступные по уровню» (level <= персонажа)
        $filterLevelMin = (int) ($this->request->getGet('level_min') ?: 0);
        $filterLevelMax = (int) ($this->request->getGet('level_max') ?: 0);
        $filterLevelAvailable = (int) ($this->request->getGet('level_available') ?: 0) === 1;

        $applyInventoryFilters = static function ($builder) use ($filterName, $filterRarities, $filterTypes, $filterLevelMin, $filterLevelMax, $filterLevelAvailable, $character) {
            if ($filterName !== '') {
                $builder->like('items.name', $filterName);
            }
            if ($filterRarities !== []) {
                $builder->whereIn('items.rarity', $filterRarities);
            }
            if ($filterTypes !== []) {
                $builder->whereIn('items.type', $filterTypes);
            }
            if ($filterLevelMin > 0) {
                $builder->where('inventory.item_level >=', $filterLevelMin);
            }
            if ($filterLevelMax > 0) {
                $builder->where('inventory.item_level <=', $filterLevelMax);
            }
            if ($filterLevelAvailable) {
                $builder->where('inventory.item_level <=', (int) $character->level);
            }
            return $builder;
        };

        $sortMap = [
            'qty'   => 'inventory.quantity',
            'name'  => 'items.name',
            'price' => 'items.price',
            'type'  => 'items.type',
            'stat'  => 'items.value',
            'level' => 'inventory.item_level',
        ];
        $orderSql = $sortMap[$orderCol] ?? 'inventory.id';

        // Пагинация: 25 предметов на страницу (сумка — без надетых)
        $perPage = self::INVENTORY_PER_PAGE;
        $totalQuery = (new InventoryModel())
            ->join('items', 'items.id = inventory.item_id')
            ->where('character_id', $character->id)
            ->where('inventory.equipped', 0);
        $total = $applyInventoryFilters($totalQuery)->countAllResults();
        $totalPages = max(1, (int) ceil($total / $perPage));
        $page       = (int) ($this->request->getGet('page') ?: 1);
        $page       = $page > 0 ? min($page, 10000) : 1;
        $page       = min($page, $totalPages);
        $offset     = ($page - 1) * $perPage;

        $itemsQuery = (new InventoryModel())
            ->select('inventory.id AS inv_id, inventory.quantity, inventory.equipped, inventory.is_locked, inventory.item_level, inventory.rolled_value, items.id AS item_id, items.name, items.type, items.stat, items.value, items.price, items.description, items.emoji, items.rarity, items.required_level')
            ->join('items', 'items.id = inventory.item_id')
            ->where('inventory.character_id', $character->id)
            ->where('inventory.equipped', 0);
        $items = $applyInventoryFilters($itemsQuery)
            ->orderBy($orderSql, $order)
            ->orderBy('inventory.id', 'ASC')
            ->findAll($perPage, $offset);

        // Заполненность инвентаря (сумка)
        $used = (int) ((new InventoryModel())
            ->selectSum('quantity')
            ->where('character_id', $character->id)
            ->where('inventory.equipped', 0)
            ->first()->quantity ?? 0);

        // Надетые предметы (подвкладка «Экипировано»)
        $equippedItems = (new InventoryModel())
            ->select('inventory.id AS inv_id, inventory.quantity, inventory.equipped, inventory.item_level, inventory.rolled_value, items.id AS item_id, items.name, items.type, items.stat, items.value, items.price, items.description, items.emoji, items.rarity, items.required_level')
            ->join('items', 'items.id = inventory.item_id')
            ->where('inventory.character_id', $character->id)
            ->where('inventory.equipped', 1)
            ->orderBy('inventory.id', 'ASC')
            ->findAll();

        $equippedValue = [];
        foreach ($equippedItems as $eq) {
            $slot = ItemLevels::slotFor((string) $eq->type) ?? (string) $eq->type;
            $equippedValue[$slot] = (int) ($eq->rolled_value ?? 0) ?: (int) $eq->value;
        }

        foreach ($items as $it) {
            if ($it->type === 'consumable') {
                $it->cmp = null;
                continue;
            }

            if ($it->equipped) {
                $it->cmp = 'equipped';
                continue;
            }

            $slot = ItemLevels::slotFor((string) $it->type) ?? (string) $it->type;
            $current = $equippedValue[$slot] ?? null;
            $value   = (int) ($it->rolled_value ?? 0) ?: (int) $it->value;

            if ($current === null) {
                $it->cmp = 'up'; // ничего не надето — апгрейд
            } elseif ($value > $current) {
                $it->cmp = 'up';
            } elseif ($value < $current) {
                $it->cmp = 'down';
            } else {
                $it->cmp = 'equal';
            }
        }
        // Счётчики редкости — по всему инвентарю, а не по текущей странице
        $counts = [];
        $rarityRows = (new InventoryModel())
            ->select('items.rarity AS rarity')
            ->join('items', 'items.id = inventory.item_id')
            ->where('inventory.character_id', $character->id)
            ->where('inventory.equipped', 0)
            ->findAll();
        foreach ($rarityRows as $r) {
            $counts[$r->rarity] = ($counts[$r->rarity] ?? 0) + 1;
        }

        return [
            'items'         => array_map(fn ($it) => $this->inventoryItemPayload($it, $characterLevel), $items),
            'equippedItems' => $equippedItems,
            'counts'        => $counts,
            'order_col'     => $orderCol,
            'order'         => $order,
            'page'          => $page,
            'perPage'       => $perPage,
            'total'         => $total,
            'totalPages'    => $totalPages,
            'from'          => $total > 0 ? $offset + 1 : 0,
            'to'            => min($offset + $perPage, (int) $total),
            'used'          => $used,
            'filterName'    => $filterName,
            'filterRarities'=> $filterRarities,
            'filterTypes'   => $filterTypes,
            'filterLevelMin'=> $filterLevelMin,
            'filterLevelMax'=> $filterLevelMax,
            'filterLevelAvailable' => $filterLevelAvailable,
        ];
    }

    public function storage()
    {
        $character = $this->currentCharacter();
        if (! $character) {
            return redirect()->to('/login');
        }

        $filterName = trim((string) ($this->request->getGet('item_name') ?? ''));
        $rarityOptions = ['common', 'uncommon', 'rare', 'elite', 'epic', 'legendary', 'celestial', 'exotic', 'mythic', 'ancient'];
        $filterRarities = array_values(array_intersect((array) $this->request->getGet('rarities'), $rarityOptions));
        $filterTypes = array_values(array_intersect((array) $this->request->getGet('types'), array_keys(ItemModel::TYPE_NAMES)));

        $applyFilters = static function ($builder) use ($filterName, $filterRarities, $filterTypes) {
            if ($filterName !== '') {
                $builder->like('items.name', $filterName);
            }
            if ($filterRarities !== []) {
                $builder->whereIn('items.rarity', $filterRarities);
            }
            if ($filterTypes !== []) {
                $builder->whereIn('items.type', $filterTypes);
            }
            return $builder;
        };

        $sortMap = [
            'qty' => 'storage.quantity',
            'name' => 'items.name',
            'type' => 'items.type',
            'stat' => 'items.value',
        ];
        $orderCol = (string) ($this->request->getGet('order_col') ?? '');
        $order = strtolower((string) ($this->request->getGet('order') ?? 'asc')) === 'desc' ? 'desc' : 'asc';
        $perPage = 25;
        $totalQuery = (new StorageModel())
            ->join('items', 'items.id = storage.item_id')
            ->where('storage.character_id', $character->id);
        $total = $applyFilters($totalQuery)->countAllResults();
        $totalPages = max(1, (int) ceil($total / $perPage));
        $page = min(max(1, (int) ($this->request->getGet('page') ?: 1)), $totalPages);
        $offset = ($page - 1) * $perPage;

        $itemsQuery = (new StorageModel())
            ->select('storage.id AS store_id, storage.quantity, items.id AS item_id, items.name, items.type, items.stat, items.value, items.price, items.description, items.emoji, items.rarity')
            ->join('items', 'items.id = storage.item_id')
            ->where('storage.character_id', $character->id);
        $items = $applyFilters($itemsQuery)
            ->orderBy($sortMap[$orderCol] ?? 'storage.id', $order)
            ->orderBy('storage.id', 'ASC')
            ->findAll($perPage, $offset);

        // Надетые предметы (для индикатора сравнения в хранилище)
        $equippedItems = (new InventoryModel())
            ->select('inventory.id AS inv_id, inventory.quantity, inventory.equipped, inventory.item_level, inventory.rolled_value, items.id AS item_id, items.name, items.type, items.stat, items.value, items.price, items.description, items.emoji, items.rarity, items.required_level')
            ->join('items', 'items.id = inventory.item_id')
            ->where('inventory.character_id', $character->id)
            ->where('inventory.equipped', 1)
            ->orderBy('inventory.id', 'ASC')
            ->findAll();

        $equippedValue = [];
        foreach ($equippedItems as $eq) {
            $equippedValue[$eq->type] = (int) $eq->value;
        }

        foreach ($items as $it) {
            if ($it->type === 'consumable') {
                $it->cmp = null;
                continue;
            }

            $current = $equippedValue[$it->type] ?? null;

            if ($current === null) {
                $it->cmp = 'up'; // ничего не надето — апгрейд
            } elseif ((int) $it->value > $current) {
                $it->cmp = 'up';
            } elseif ((int) $it->value < $current) {
                $it->cmp = 'down';
            } else {
                $it->cmp = 'equal';
            }
        }

        $counts = [];
        foreach ((new StorageModel())->select('items.rarity AS rarity')->join('items', 'items.id = storage.item_id')->where('storage.character_id', $character->id)->findAll() as $row) {
            $counts[$row->rarity] = ($counts[$row->rarity] ?? 0) + 1;
        }
        $used = (int) ((new StorageModel())->selectSum('quantity')->where('character_id', $character->id)->first()->quantity ?? 0);

        return view('game/storage', [
            'character' => $character,
            'items' => $items,
            'counts' => $counts,
            'used' => $used,
            'filterName' => $filterName,
            'filterRarities' => $filterRarities,
            'filterTypes' => $filterTypes,
            'order_col' => $orderCol,
            'order' => $order,
            'page' => $page,
            'total' => $total,
            'totalPages' => $totalPages,
        ]);
    }

    public function moveItem()
    {
        $character = $this->currentCharacter();
        if (! $character) {
            return $this->response->setStatusCode(401)->setJSON(['success' => false, 'message' => 'Не авторизован']);
        }

        $direction = (string) $this->request->getPost('direction');
        $id = (int) $this->request->getPost('id');
        $quantity = max(1, (int) $this->request->getPost('quantity'));
        if (! in_array($direction, ['to_storage', 'to_inventory'], true) || $id < 1) {
            return $this->response->setStatusCode(400)->setJSON(['success' => false, 'message' => 'Некорректный запрос']);
        }

        $db = db_connect();
        $sourceTable = $direction === 'to_storage' ? 'inventory' : 'storage';
        $targetTable = $direction === 'to_storage' ? 'storage' : 'inventory';
        $db->transBegin();

        try {
            $source = $db->table($sourceTable)
                ->select($sourceTable . '.*, items.type AS item_type')
                ->join('items', 'items.id = ' . $sourceTable . '.item_id')
                ->where($sourceTable . '.id', $id)
                ->where($sourceTable . '.character_id', $character->id)
                ->get()->getRow();
            if (! $source || ($sourceTable === 'inventory' && (int) ($source->equipped ?? 0) === 1)) {
                $db->transRollback();
                return $this->response->setJSON(['success' => false, 'message' => 'Предмет не найден или экипирован']);
            }

            // Заблокированный предмет нельзя перемещать (как и продавать/выставлять).
            if ($sourceTable === 'inventory' && (int) ($source->is_locked ?? 0) === 1) {
                $db->transRollback();
                return $this->response->setJSON(['success' => false, 'message' => 'Предмет заблокирован — снимите блокировку в инвентаре']);
            }

            $quantity = min($quantity, (int) $source->quantity);
            $targetBuilder = $db->table($targetTable)
                ->where('character_id', $character->id)
                ->where('item_id', $source->item_id);
            // Экземплярная экипировка переносится/стакуется только с полным совпадением уровня и стата.
            if (ItemLevels::isInstanceType((string) ($source->item_type ?? ''))) {
                $targetBuilder->where('item_level', (int) ($source->item_level ?? 0))
                    ->where('rolled_value', $source->rolled_value !== null ? (int) $source->rolled_value : 0);
            }
            $target = $targetBuilder->get()->getRow();

            if ($target) {
                $db->table($targetTable)->where('id', $target->id)->where('character_id', $character->id)
                    ->update(['quantity' => (int) $target->quantity + $quantity]);
            } else {
                $db->table($targetTable)->insert([
                    'character_id' => $character->id,
                    'item_id' => $source->item_id,
                    'quantity' => $quantity,
                    'item_level' => (int) ($source->item_level ?? 0),
                    'rolled_value' => $source->rolled_value !== null ? (int) $source->rolled_value : null,
                    ...($targetTable === 'inventory' ? ['equipped' => 0] : []),
                ]);
            }

            if ((int) $source->quantity === $quantity) {
                $db->table($sourceTable)->where('id', $id)->where('character_id', $character->id)->delete();
            } else {
                $db->table($sourceTable)->where('id', $id)->where('character_id', $character->id)
                    ->update(['quantity' => (int) $source->quantity - $quantity]);
            }

            if ($db->transStatus() === false) {
                throw new \RuntimeException('Storage transfer failed');
            }
            $db->transCommit();
            return $this->response->setJSON(['success' => true, 'message' => $direction === 'to_storage' ? 'Предмет перемещён в хранилище' : 'Предмет перемещён в инвентарь']);
        } catch (\Throwable $e) {
            $db->transRollback();
            log_message('error', 'Storage transfer failed: {message}', ['message' => $e->getMessage()]);
            return $this->response->setStatusCode(500)->setJSON(['success' => false, 'message' => 'Не удалось переместить предмет']);
        }
    }

    public function equip()
    {
        $character = $this->currentCharacter();
        if (! $character) {
            return $this->response->setStatusCode(401)->setJSON(['success' => false, 'message' => 'Не авторизован']);
        }

        $invId = (int) $this->request->getPost('inv_id');
        $inventory = new InventoryModel();
        $db = db_connect();
        $db->transBegin();
        try {
            $inv = $db->table('inventory')->where('id', $invId)
                ->where('character_id', $character->id)->where('equipped', 0)
                ->get()->getRow();
            if (! $inv || (int) $inv->quantity < 1) {
                $db->transRollback();
                return $this->response->setJSON(['success' => false, 'message' => 'Предмет не найден в сумке']);
            }

            $item = (new ItemModel())->find($inv->item_id);
            $isTool = $item !== null && in_array((string) $item->type, ['pickaxe', 'tool'], true);
            if (! $item || in_array($item->type, ['consumable', 'material', 'ore'], true)
                || ! (ItemLevels::isEquippable((string) $item->type) || $isTool)
            ) {
                $db->transRollback();
                return $this->response->setJSON(['success' => false, 'message' => 'Этот предмет нельзя надеть']);
            }

            // Серверная защита по уровню: уровень экземпляра (или required_level предмета).
            $reqLevel = $this->equipRequiredLevel($inv, $item);
            if ($reqLevel > 0 && (int) $character->level < $reqLevel) {
                $db->transRollback();
                $charLevel = (int) $character->level;
                $message = sprintf(
                    'Невозможно надеть «%s» (Ур. %d): требуется %d уровень (ваш уровень: %d).',
                    $item->name,
                    $reqLevel,
                    $reqLevel,
                    $charLevel
                );

                return $this->response->setJSON([
                    'success' => false,
                    'level_gate' => true,
                    'required_level' => $reqLevel,
                    'character_level' => $charLevel,
                    'message' => $message,
                ]);
            }

            $this->unequipType($character->id, $item->type, $inventory);
            // После снятия прежнего экземпляра исходная строка могла измениться.
            $inv = $db->table('inventory')->where('id', $invId)
                ->where('character_id', $character->id)->where('equipped', 0)->get()->getRow();
            if (! $inv || (int) $inv->quantity < 1) {
                throw new \RuntimeException('Equipment source disappeared');
            }
            if ((int) $inv->quantity > 1) {
                $db->table('inventory')->where('id', $invId)
                    ->set('quantity', 'quantity - 1', false)->update();
                $inventory->insert([
                    'character_id' => $character->id, 'item_id' => $inv->item_id,
                    'quantity' => 1, 'equipped' => 1,
                    'item_level' => (int) ($inv->item_level ?? 0),
                    'rolled_value' => $inv->rolled_value !== null ? (int) $inv->rolled_value : null,
                ]);
            } else {
                $db->table('inventory')->where('id', $invId)->update(['equipped' => 1, 'quantity' => 1]);
            }
            if ($db->transStatus() === false) {
                throw new \RuntimeException('Equipment update failed');
            }
            $db->transCommit();
        } catch (\Throwable $e) {
            $db->transRollback();
            log_message('error', 'Equip failed: {message}', ['message' => $e->getMessage()]);
            return $this->response->setStatusCode(500)->setJSON(['success' => false, 'message' => 'Не удалось надеть предмет']);
        }

        return $this->response->setJSON([
            'success' => true,
            'message' => $this->iconPrefix($item->emoji) . "{$item->name} — надето",
            'state'   => $this->characterState((new CharacterModel())->find($character->id)),
        ]);
    }

    public function unequip()
    {
        $character = $this->currentCharacter();
        if (! $character) {
            return $this->response->setStatusCode(401)->setJSON(['success' => false, 'message' => 'Не авторизован']);
        }

        $invId = (int) $this->request->getPost('inv_id');
        $db = db_connect();
        $db->transBegin();
        try {
            $inv = $db->table('inventory')->where('id', $invId)
                ->where('character_id', $character->id)->where('equipped', 1)
                ->get()->getRow();
            if (! $inv) {
                $db->transRollback();
                return $this->response->setJSON(['success' => false, 'message' => 'Надетый предмет не найден']);
            }
            (new InventoryModel())->returnToBag($inv);
            if ($db->transStatus() === false) {
                throw new \RuntimeException('Unequip update failed');
            }
            $db->transCommit();
        } catch (\Throwable $e) {
            $db->transRollback();
            log_message('error', 'Unequip failed: {message}', ['message' => $e->getMessage()]);
            return $this->response->setStatusCode(500)->setJSON(['success' => false, 'message' => 'Не удалось снять предмет']);
        }

        return $this->response->setJSON([
            'success' => true,
            'message' => 'Предмет снят',
            'state'   => $this->characterState((new CharacterModel())->find($character->id)),
        ]);
    }

    public function useItem()
    {
        $character = $this->currentCharacter();
        if (! $character) {
            return $this->response->setStatusCode(401)->setJSON(['success' => false, 'message' => 'Не авторизован']);
        }

        $invId = (int) $this->request->getPost('inv_id');

        $db = db_connect();
        $db->transBegin();
        try {
            // Блокировка строки слота: два параллельных запроса не съедят один и тот же стак.
            $inv = $db->query('SELECT * FROM inventory WHERE id = ? AND character_id = ? FOR UPDATE', [$invId, (int) $character->id])->getRow();
            if (! $inv) {
                $db->transRollback();
                return $this->response->setJSON(['success' => false, 'message' => 'Предмет не найден']);
            }

            $item = (new ItemModel())->find($inv->item_id);
            if (! $item || $item->type !== 'consumable') {
                $db->transRollback();
                return $this->response->setJSON(['success' => false, 'message' => 'Этот предмет нельзя использовать']);
            }

            $char = $db->query('SELECT * FROM characters WHERE id = ? FOR UPDATE', [(int) $character->id])->getRow();
            if (! $char) {
                throw new \RuntimeException('Character not found');
            }

            if ($item->stat === 'hp') {
                $newHp = min((int) $char->max_hp, (int) $char->hp + (int) $item->value);
                $data  = ['hp' => $newHp];
                if ($newHp >= (int) $char->max_hp) {
                    $data['last_hp_at'] = null;
                }
                $db->table('characters')->where('id', (int) $char->id)->update($data);
            } elseif ($item->stat === 'energy') {
                $newEnergy = min((int) $char->max_energy, (int) $char->energy + (int) $item->value);
                $db->table('characters')->where('id', (int) $char->id)->update([
                    'energy'        => $newEnergy,
                    'last_energy_at' => date('Y-m-d H:i:s'),
                ]);
            } else {
                $db->transRollback();
                return $this->response->setJSON(['success' => false, 'message' => 'Этот предмет нельзя использовать']);
            }

            if ((int) $inv->quantity > 1) {
                $db->table('inventory')->where('id', $inv->id)->update([
                    'quantity'   => (int) $inv->quantity - 1,
                    'updated_at' => date('Y-m-d H:i:s'),
                ]);
            } else {
                $db->table('inventory')->where('id', $inv->id)->delete();
            }

            if ($db->transStatus() === false) {
                throw new \RuntimeException('Consumable update failed');
            }
            $db->transCommit();
        } catch (\Throwable $e) {
            $db->transRollback();
            log_message('error', 'Use item failed: {message}', ['message' => $e->getMessage()]);
            return $this->response->setStatusCode(500)->setJSON(['success' => false, 'message' => 'Не удалось использовать предмет']);
        }

        return $this->response->setJSON([
            'success' => true,
            'message' => 'Использовано: ' . $this->iconPrefix($item->emoji) . $item->name,
            'state'   => $this->characterState((new CharacterModel())->find($character->id)),
        ]);
    }


    public function sell()
    {
        $character = $this->currentCharacter();
        if (! $character) {
            return $this->response->setStatusCode(401)->setJSON(['success' => false, 'message' => 'Не авторизован']);
        }

        $invId = (int) $this->request->getPost('inv_id');

        $db = db_connect();
        $db->transBegin();
        try {
            // Блокировка слота и строки персонажа: параллельные продажи/использование
            // одного стака больше не могут начислить золото дважды.
            $inv = $db->query('SELECT * FROM inventory WHERE id = ? AND character_id = ? FOR UPDATE', [$invId, (int) $character->id])->getRow();
            if (! $inv) {
                $db->transRollback();
                return $this->response->setJSON(['success' => false, 'message' => 'Предмет не найден']);
            }
            if ((int) $inv->equipped === 1) {
                $db->transRollback();
                return $this->response->setJSON(['success' => false, 'message' => 'Сначала сними предмет']);
            }
            if ((int) ($inv->is_locked ?? 0) === 1) {
                $db->transRollback();
                return $this->response->setJSON(['success' => false, 'message' => 'Предмет заблокирован — снимите блокировку']);
            }

            $item = (new ItemModel())->find($inv->item_id);
            if (! $item) {
                $db->transRollback();
                return $this->response->setJSON(['success' => false, 'message' => 'Предмет не найден']);
            }

            $char = $db->query('SELECT * FROM characters WHERE id = ? FOR UPDATE', [(int) $character->id])->getRow();
            if (! $char) {
                throw new \RuntimeException('Character not found');
            }

            $maxQty   = (int) $inv->quantity;
            $quantity = (int) ($this->request->getPost('quantity') ?: 1);
            $quantity = max(1, min($quantity, $maxQty));

            $price = $this->sellPrice($item, $inv) * $quantity;

            if ($quantity < $maxQty) {
                $db->table('inventory')->where('id', $inv->id)->update([
                    'quantity'   => $maxQty - $quantity,
                    'updated_at' => date('Y-m-d H:i:s'),
                ]);
            } else {
                $db->table('inventory')->where('id', $inv->id)->delete();
            }

            $db->table('characters')->where('id', (int) $char->id)->update([
                'gold' => (int) $char->gold + $price,
            ]);

            if ($db->transStatus() === false) {
                throw new \RuntimeException('Sell update failed');
            }
            $db->transCommit();
        } catch (\Throwable $e) {
            $db->transRollback();
            log_message('error', 'Sell item failed: {message}', ['message' => $e->getMessage()]);
            return $this->response->setStatusCode(500)->setJSON(['success' => false, 'message' => 'Не удалось продать предмет']);
        }

        return $this->response->setJSON([
            'success' => true,
            'message' => 'Продано: ' . $this->iconPrefix($item->emoji) . "{$item->name} (+{$price} золота)",
            'state'   => $this->characterState((new CharacterModel())->find($character->id)),
        ]);
    }

    /**
     * POST /inventory/toggle-lock — переключить блокировку предмета в сумке.
     * Заблокированный предмет нельзя быстро продать NPC, выставить на рынок
     * или переместить. Операция атомарна и привязана к character_id из сессии.
     */
    public function toggleLock()
    {
        $character = $this->currentCharacter();
        if (! $character) {
            return $this->response->setStatusCode(401)->setJSON(['success' => false, 'message' => 'Не авторизован']);
        }

        $invId = (int) $this->request->getPost('inv_id');
        if ($invId <= 0) {
            return $this->response->setJSON(['success' => false, 'message' => 'Некорректный предмет']);
        }

        $db = db_connect();
        $db->transBegin();

        try {
            $inv = $db->query('SELECT * FROM inventory WHERE id = ? FOR UPDATE', [$invId])->getRow();
            if (! $inv || (int) $inv->character_id !== (int) $character->id) {
                $db->transRollback();
                return $this->response->setJSON(['success' => false, 'message' => 'Предмет не найден в инвентаре']);
            }
            if ((int) $inv->equipped === 1) {
                $db->transRollback();
                return $this->response->setJSON(['success' => false, 'message' => 'Нельзя заблокировать надетый предмет']);
            }

            $locked = (int) ($inv->is_locked ?? 0) === 1 ? 0 : 1;
            $db->table('inventory')->where('id', $inv->id)->update([
                'is_locked'  => $locked,
                'updated_at' => date('Y-m-d H:i:s'),
            ]);

            if ($db->transStatus() === false) {
                $db->transRollback();
                return $this->response->setJSON(['success' => false, 'message' => 'Не удалось изменить блокировку']);
            }
            $db->transCommit();
        } catch (\Throwable $e) {
            $db->transRollback();
            log_message('error', 'Inventory toggle lock failed: {message}', ['message' => $e->getMessage()]);
            return $this->response->setStatusCode(500)->setJSON(['success' => false, 'message' => 'Не удалось изменить блокировку']);
        }

        return $this->json([
            'success' => true,
            'locked'  => $locked === 1,
            'inv_id'  => $invId,
            'message' => $locked === 1 ? 'Предмет заблокирован' : 'Предмет разблокирован',
        ]);
    }

    public function sellSelected()
    {
        $character = $this->currentCharacter();
        if (! $character) {
            return $this->response->setStatusCode(401)->setJSON(['success' => false, 'message' => 'Не авторизован']);
        }

        $raw = (string) $this->request->getPost('ids');
        $ids = array_values(array_filter(array_map('intval', explode(',', $raw))));
        if (empty($ids)) {
            return $this->response->setJSON(['success' => false, 'message' => 'Ничего не выбрано']);
        }

        $inventory = new InventoryModel();
        $gold = 0;
        $sold = 0;

        foreach ($ids as $id) {
            $inv = $inventory
                ->where('id', $id)
                ->where('character_id', $character->id)
                ->first();

            if (! $inv || (int) $inv->equipped === 1) {
                continue;
            }

            // Заблокированные предметы не продаются.
            if ((int) ($inv->is_locked ?? 0) === 1) {
                continue;
            }

            $item = (new ItemModel())->find($inv->item_id);
            if (! $item) {
                continue;
            }

            $gold += $this->sellPrice($item, $inv) * (int) $inv->quantity;
            $sold += (int) $inv->quantity;
            $inventory->delete($inv->id);
        }

        if ($sold === 0) {
            return $this->response->setJSON(['success' => false, 'message' => 'Нечего продавать (надетые пропущены)']);
        }

        (new CharacterModel())->update($character->id, [
            'gold' => (int) $character->gold + $gold,
        ]);

        return $this->response->setJSON([
            'success' => true,
            'message' => "Продано предметов: {$sold} (+{$gold} золота)",
            'state'   => $this->characterState($character),
        ]);
    }

    public function shop()
    {
        $character = $this->currentCharacter();
        if (! $character) {
            return redirect()->to('/login');
        }

        return view('game/shop', ['character' => $character]);
    }

    public function shopCategory(string $category)
    {
        $character = $this->currentCharacter();
        if (! $character) {
            return redirect()->to('/login');
        }

        $categories = [
            'gear' => ['title' => 'Оружейная лавка', 'icon' => '⚔️', 'desc' => 'Оружие и броня для твоего героя. Лучший выбор для тех, кто идёт в бой!'],
            'potions' => ['title' => 'Аптека зелий', 'icon' => '🧪', 'desc' => 'Зелья на любой случай: здоровье, энергия — всё для выживания.'],
            'tools' => ['title' => 'Лавка инструментов', 'icon' => '/img/tools/iron_pickaxe.png', 'desc' => 'Кирки и снаряжение для добычи руды'],
        ];

        if (! isset($categories[$category])) {
            return redirect()->to('/game/shop');
        }

        $types = match ($category) {
            'potions' => ['consumable'],
            'tools' => ['pickaxe', 'tool'],
            default => ['weapon', 'shield', 'helmet', 'armor', 'gauntlet', 'greaves', 'boots', 'amulet',
                'chestplate', 'gloves', 'leggings'],
        };

        $items = (new ItemModel())
            ->whereIn('type', $types)
            ->orderBy('price', 'ASC')
            ->findAll();

        return view('game/shop_category', [
            'character' => $character,
            'items'     => $items,
            'category'  => $category,
            'shopInfo'  => $categories[$category],
            'initialGold' => (int) $character->gold,
            'characterLevel' => (int) $character->level,
        ]);
    }

    public function buy()
    {
        $character = $this->currentCharacter();
        if (! $character) {
            return $this->response->setStatusCode(401)->setJSON(['success' => false, 'message' => 'Не авторизован']);
        }

        $itemId = (int) $this->request->getPost('item_id');
        $item   = (new ItemModel())->find($itemId);

        if (! $item) {
            return $this->response->setJSON(['success' => false, 'message' => 'Предмет не найден']);
        }

        if ($character->gold < $item->price) {
            return $this->response->setJSON([
                'success' => false,
                'message' => 'Не хватает золота',
                'state'   => $this->characterState($character),
            ]);
        }

        (new CharacterModel())->update($character->id, ['gold' => $character->gold - $item->price]);
        $instance = $this->giveItem($character->id, $item->id, (int) $character->level);
        $reqLevel = (int) ($instance['item_level'] ?? 0);

        return $this->response->setJSON([
            'success' => true,
            'message' => 'Куплено: ' . $this->iconPrefix($item->emoji) . "{$item->name}" . ($reqLevel > 0 ? " (Ур. {$reqLevel})" : '') . " (-{$item->price} золота)",
            'state'   => $this->characterState($character),
        ]);
    }

    public function leaderboard()
    {
        $top = (new CharacterModel())
            ->orderBy('level', 'DESC')
            ->orderBy('xp', 'DESC')
            ->findAll(50);

        return view('game/leaderboard', ['top' => $top]);
    }

    public function tasks()
    {
        $character = $this->currentCharacter();
        if (! $character) {
            return redirect()->to('/login');
        }

        $this->assignTasks($character);

        $periods = [];
        foreach (self::TASK_PERIODS as $period) {
            $periods[$period] = $this->periodTasksData($character, $period);
        }

        return view('game/tasks', [
            'character' => $character,
            'periods'   => $periods,
        ]);
    }

    public function tasksState()
    {
        $character = $this->currentCharacter();
        if (! $character) {
            return $this->response->setStatusCode(401)->setJSON(['success' => false, 'message' => 'Не авторизован']);
        }

        $this->assignTasks($character);

        $periods = [];
        foreach (self::TASK_PERIODS as $period) {
            $periods[$period] = $this->periodTasksData($character, $period);
        }

        return $this->response->setJSON(['success' => true, 'periods' => $periods]);
    }

    private function materialEvent($character): array
    {
        $itemId = $this->copperOreItemId();
        $pickaxe = $this->equippedPickaxe($character);
        $strikes = $pickaxe ? max(1, (int) $pickaxe->value) : 3;
        $hash = bin2hex(random_bytes(6));

        if ($itemId > 0) {
            $sessions = new MiningSessionModel();
            $sessions->where('character_id', (int) $character->id)->delete();
            $sessions->insert([
                'hash'              => $hash,
                'character_id'      => (int) $character->id,
                'location_id'       => (int) ($character->location_id ?? 1),
                'ore_item_id'       => $itemId,
                'deposit_name'      => 'Медная залежь',
                'deposit_image'     => '/img/ores/copper_deposit.png',
                'remaining_strikes' => $strikes,
                'max_strikes'       => $strikes,
                'mined_total'       => 0,
                'expires_at'        => null,
                'created_at'        => date('Y-m-d H:i:s'),
            ]);

            $miningLevel = (int) ($character->mining_level ?? 1);
            return [
                'success' => true,
                'type'    => 'material',
                'session_hash' => $hash,
                'deposit_name' => 'Медная залежь',
                'deposit_image' => '/img/ores/copper_deposit.png',
                'ore_name' => 'Медная руда',
                'ore_image' => '/img/ores/copper_ore.png',
                'ore_rarity' => 'common',
                'ore_level' => 1,
                'mining_level' => $miningLevel,
                'mining_xp' => (int) ($character->mining_xp ?? 0),
                'mining_xp_needed' => 50 + ($miningLevel - 1) * 25,
            'pickaxe' => $pickaxe ? ['name' => $pickaxe->name, 'image' => '/img/tools/' . (str_contains(mb_strtolower($pickaxe->name), 'золот') ? 'gold' : (str_contains(mb_strtolower($pickaxe->name), 'желез') ? 'iron' : 'stone')) . '_pickaxe.png', 'rarity' => $pickaxe->rarity ?? 'common', 'strikes' => (int) $pickaxe->value] : null,
                'remaining_strikes' => $strikes,
                'max_strikes' => $strikes,
                'depleted' => false,
                'title' => 'Медная залежь',
                'image' => '/img/ores/copper_deposit.png',
                'message' => 'Среди камней поблескивает медная жила.',
                'state'   => $this->characterState($character),
            ];
        }

        return [
            'success' => true,
            'type'    => 'material',
            'session_hash' => $hash,
            'deposit_name' => 'Медная залежь',
            'deposit_image' => '/img/ores/copper_deposit.png',
            'ore_name' => 'Медная руда', 'ore_image' => '/img/ores/copper_ore.png', 'ore_rarity' => 'common', 'ore_level' => 1,
            'mining_level' => (int) ($character->mining_level ?? 1), 'mining_xp' => (int) ($character->mining_xp ?? 0),
            'mining_xp_needed' => 50 + ((int) ($character->mining_level ?? 1) - 1) * 25,
            'pickaxe' => null, 'remaining_strikes' => 0, 'max_strikes' => $strikes, 'depleted' => true,
            'title' => 'Медная залежь', 'image' => '/img/ores/copper_deposit.png',
            'message' => 'Медная руда пока недоступна.',
            'state'   => $this->characterState($character),
        ];
    }

    /**
     * Возвращает надетую кирку персонажа (type = 'pickaxe') или null.
     */
    private function equippedPickaxe($character): ?object
    {
        if (! $character || empty($character->id)) {
            return null;
        }

        $item = (new InventoryModel())
            ->select('items.id, items.name, items.value, items.rarity, items.emoji')
            ->join('items', 'items.id = inventory.item_id')
            ->where('inventory.character_id', $character->id)
            ->where('inventory.equipped', 1)
            ->where('items.type', 'pickaxe')
            ->first();

        return $item ?: null;
    }

    private function periodTasksData($character, string $period): array
    {
        $rows = (new CharacterTaskModel())
            ->where('character_id', $character->id)
            ->where('period', $period)
            ->where('task_date', $this->periodKey($period))
            ->findAll();

        $taskModel = new DailyTaskModel();
        $items = [];
        foreach ($rows as $row) {
            $task = $taskModel->find($row->task_id);
            if (! $task) {
                continue;
            }
            // Иконка задания: путь приводится к существующему файлу (защита от обрезанных путей из старых БД).
            $icon = (string) $task->emoji;
            if ($icon !== '' && str_starts_with($icon, '/')) {
                $resolved = game_icon_src($icon);
                $icon     = $resolved !== '' ? $resolved : $icon;
            }
            $items[] = [
                'id'          => (int) $row->id,
                'emoji'       => $icon,
                'name'        => $this->taskDisplayText((string) $task->name, (int) $row->target),
                'description' => $task->description ? $this->taskDisplayText((string) $task->description, (int) $row->target) : '',
                'type'        => (string) $task->type,
                'progress'    => (int) $row->progress,
                'target'      => (int) $row->target,
                'claimed'     => (bool) $row->claimed,
                'reward_gold' => (int) $row->reward_gold,
                'reward_xp'   => (int) $row->reward_xp,
            ];
        }

        $total     = count($items);
        $completed = 0;
        foreach ($items as $it) {
            if ($it['claimed'] || $it['progress'] >= $it['target']) {
                $completed++;
            }
        }
        $percent = $total > 0 ? (int) floor($completed / $total * 100) : 0;

        $milestones        = $this->taskMilestones($period);
        $claimedMilestones = [];
        if ($rows) {
            $claimedMilestones = array_filter(explode(',', (string) ($rows[0]->milestones_claimed ?? '')));
        }
        foreach ($milestones as &$m) {
            $m['icon']      = ($m['percent'] === 100 || $m['percent'] === 75) ? 'gold' : (($m['percent'] === 50) ? 'silver' : 'bronze');
            $m['claimable'] = $percent >= $m['percent'] && ! in_array((string) $m['percent'], $claimedMilestones, true);
            $m['claimed']   = in_array((string) $m['percent'], $claimedMilestones, true);
        }
        unset($m);

        // Первый неоткрытый порог — подпись «сундука выполнения»
        $nextReward = '';
        foreach ($milestones as $m) {
            if (! $m['claimed']) {
                $nextReward = $m['label'];
                break;
            }
        }

        return [
            'items'       => $items,
            'total'       => $total,
            'completed'   => $completed,
            'percent'     => $percent,
            'milestones'  => $milestones,
            'reset_in'    => $this->periodEndsIn($period),
            'next_reward' => $nextReward,
        ];
    }

    public function claimTask()
    {
        $character = $this->currentCharacter();
        if (! $character) {
            return $this->response->setStatusCode(401)->setJSON(['success' => false, 'message' => 'Не авторизован']);
        }

        $taskId = (int) $this->request->getPost('task_id');
        $row = (new CharacterTaskModel())
            ->where('id', $taskId)
            ->where('character_id', $character->id)
            ->first();

        if (! $row) {
            return $this->response->setJSON(['success' => false, 'message' => 'Задание не найдено']);
        }

        if ((bool) $row->claimed) {
            return $this->response->setJSON(['success' => false, 'message' => 'Награда уже получена']);
        }

        if ((int) $row->progress < (int) $row->target) {
            return $this->response->setJSON(['success' => false, 'message' => 'Задание ещё не выполнено']);
        }

        (new CharacterTaskModel())->update($row->id, ['claimed' => 1]);
        $rewardGold   = (int) $row->reward_gold;
        $autoInvested = $this->autoInvestGold($character, $rewardGold);
        $this->grantRewards($character, (int) $row->reward_xp, $rewardGold - $autoInvested);
        $this->incrementCounter($character->id, 'quests_done');

        $coinIcon   = '<img src="' . base_url('img/misc/coin.png') . '" class="inline-block w-3.5 h-3.5 align-text-bottom object-contain" alt="">';
        $autoNote   = $autoInvested > 0 ? " (вклад: +{$autoInvested} золота)" : '';
        $walletGold = $rewardGold - $autoInvested;

        // message — чистый текст (используется в toast), html — для модалки Swal с иконкой монеты.
        $text = 'Награда получена: +' . $this->formatAmount($walletGold) . " золота{$autoNote} +{$row->reward_xp} XP";
        $html = 'Награда получена: +' . $this->formatAmount($walletGold) . ' золота ' . $coinIcon
            . ($autoInvested > 0 ? " (вклад: +{$autoInvested} {$coinIcon})" : '')
            . " +{$row->reward_xp} XP";

        return $this->response->setJSON([
            'success' => true,
            'message' => $text,
            'html'    => $html,
            'state'   => $this->characterState($character),
        ]);
    }

    public function refreshTasks()
    {
        $character = $this->currentCharacter();
        if (! $character) {
            return $this->response->setStatusCode(401)->setJSON(['success' => false, 'message' => 'Не авторизован']);
        }

        $period = (string) ($this->request->getPost('period') ?: 'daily');
        if (! in_array($period, self::TASK_PERIODS, true)) {
            return $this->response->setJSON(['success' => false, 'message' => 'Неизвестный период']);
        }

        $cost = 5;
        if ((int) ($character->diamonds ?? 0) < $cost) {
            return $this->response->setJSON(['success' => false, 'message' => "Не хватает изумрудов (нужно {$cost})"]);
        }

        $rows = (new CharacterTaskModel())
            ->where('character_id', $character->id)
            ->where('period', $period)
            ->where('task_date', $this->periodKey($period))
            ->findAll();

        if (empty($rows)) {
            return $this->response->setJSON(['success' => false, 'message' => 'Нет заданий для обновления']);
        }

        foreach ($rows as $row) {
            if ((bool) $row->claimed || (int) $row->progress > 0) {
                return $this->response->setJSON(['success' => false, 'message' => 'Нельзя обновить: по заданиям уже есть прогресс']);
            }
        }

        (new CharacterTaskModel())
            ->where('character_id', $character->id)
            ->where('period', $period)
            ->where('task_date', $this->periodKey($period))
            ->delete();

        (new CharacterModel())->update($character->id, [
            'diamonds' => (int) ($character->diamonds ?? 0) - $cost,
        ]);

        $this->assignPeriodTasks($character, $period);

        return $this->response->setJSON([
            'success' => true,
            'message' => "Задания обновлены (-{$cost} изумрудов)",
            'state'   => $this->characterState($character),
        ]);
    }

    public function claimMilestone()
    {
        $character = $this->currentCharacter();
        if (! $character) {
            return $this->response->setStatusCode(401)->setJSON(['success' => false, 'message' => 'Не авторизован']);
        }

        $percent = (int) $this->request->getPost('percent');
        if (! in_array($percent, [25, 50, 75, 100], true)) {
            return $this->response->setJSON(['success' => false, 'message' => 'Неизвестная награда']);
        }

        $period = (string) ($this->request->getPost('period') ?: 'daily');
        if (! in_array($period, self::TASK_PERIODS, true)) {
            return $this->response->setJSON(['success' => false, 'message' => 'Неизвестный период']);
        }

        $key  = $this->periodKey($period);
        $rows = (new CharacterTaskModel())
            ->where('character_id', $character->id)
            ->where('period', $period)
            ->where('task_date', $key)
            ->findAll();

        if (empty($rows)) {
            return $this->response->setJSON(['success' => false, 'message' => 'Нет заданий в этом периоде']);
        }

        // Проверка процента выполнения
        $total     = count($rows);
        $completed = 0;
        foreach ($rows as $row) {
            if ($row->claimed || (int) $row->progress >= (int) $row->target) {
                $completed++;
            }
        }
        $currentPercent = $total > 0 ? (int) floor($completed / $total * 100) : 0;

        if ($currentPercent < $percent) {
            return $this->response->setJSON(['success' => false, 'message' => 'Порог ещё не достигнут']);
        }

        // Уже получена?
        $claimedStr        = (string) ($rows[0]->milestones_claimed ?? '');
        $claimedMilestones = array_filter(explode(',', $claimedStr));
        if (in_array((string) $percent, $claimedMilestones, true)) {
            return $this->response->setJSON(['success' => false, 'message' => 'Награда уже получена']);
        }

        // Выдаём награду по порогу
        $rewards = $this->milestoneReward($percent, $character, $period);
        $claimedMilestones[] = (string) $percent;
        (new CharacterTaskModel())
            ->where('character_id', $character->id)
            ->where('period', $period)
            ->where('task_date', $key)
            ->set(['milestones_claimed' => implode(',', $claimedMilestones)])
            ->update();

        return $this->response->setJSON([
            'success' => true,
            'message' => 'Награда получена: ' . $rewards,
            'state'   => $this->characterState($character),
        ]);
    }

    public function chests()
    {
        $character = $this->currentCharacter();
        if (! $character) {
            return redirect()->to('/login');
        }

        $chests = (new ChestModel())->orderBy('key_price', 'ASC')->findAll();

        return view('game/chests', [
            'character' => $character,
            'chests'    => $chests,
        ]);
    }

    public function openChest()
    {
        $character = $this->currentCharacter();
        if (! $character) {
            return $this->response->setStatusCode(401)->setJSON(['success' => false, 'message' => 'Не авторизован']);
        }

        $chestId = (int) $this->request->getPost('chest_id');
        $chest   = (new ChestModel())->find($chestId);

        if (! $chest) {
            return $this->response->setJSON(['success' => false, 'message' => 'Сундук не найден']);
        }

        $keyField = $this->keyFieldFor($chest->key_type);
        $keyCount = (int) ($character->$keyField ?? 0);

        if ($keyCount < 1) {
            return $this->response->setJSON([
                'success' => false,
                'message' => 'Нет ключа! Купи или найди ключ.',
                'state'   => $this->characterState($character),
            ]);
        }

        $rawQty = $this->request->getPost('quantity');
        if ($rawQty === null || $rawQty === '') {
            $quantity = 1;
        } else {
            $quantity = (int) $rawQty;
        }

        if ($quantity <= 0) {
            $quantity = $keyCount; // 0 = открыть все
        }
        $quantity = max(1, min($quantity, $keyCount));

        $results = [];
        for ($i = 0; $i < $quantity; $i++) {
            $rarity = $this->rollRarity($chest);
            $item   = $this->randomItemByRarity($rarity);
            $instance = $this->giveItem($character->id, $item->id, (int) $character->level);
            $results[] = [
                'name' => $item->name, 'emoji' => $item->emoji, 'rarity' => $rarity,
                'item_level' => $instance['item_level'] ?? 0,
                'rolled_value' => $instance['rolled_value'] ?? (int) $item->value,
            ];
        }

        (new CharacterModel())->update($character->id, [$keyField => $keyCount - $quantity]);
        $this->incrementCounter($character->id, 'chests_opened', $quantity);

        return $this->response->setJSON([
            'success'  => true,
            'quantity' => $quantity,
            'results'  => $results,
            'state'    => $this->characterState($character),
        ]);
    }

    public function buyKey()
    {
        $character = $this->currentCharacter();
        if (! $character) {
            return $this->response->setStatusCode(401)->setJSON(['success' => false, 'message' => 'Не авторизован']);
        }

        $keyType  = (string) $this->request->getPost('key_type');
        $quantity = max(1, min(10, (int) ($this->request->getPost('quantity') ?: 1)));
        $chest    = (new ChestModel())->where('key_type', $keyType)->first();

        if (! $chest) {
            return $this->response->setJSON(['success' => false, 'message' => 'Ключ не найден']);
        }

        $total = (int) $chest->key_price * $quantity;

        if ($character->gold < $total) {
            return $this->response->setJSON([
                'success' => false,
                'type'    => 'no_gold',
                'message' => 'Не хватает золота',
                'state'   => $this->characterState($character),
            ]);
        }

        $keyField = $this->keyFieldFor($keyType);
        (new CharacterModel())->update($character->id, [
            'gold'    => $character->gold - $total,
            $keyField => ((int) ($character->$keyField ?? 0)) + $quantity,
        ]);

        return $this->response->setJSON([
            'success'  => true,
            'message'  => "Куплено ключей: {$quantity} для {$chest->name}!",
            'quantity' => $quantity,
            'state'    => $this->characterState($character),
        ]);
    }

    public function bank()
    {
        $character = $this->currentCharacter();
        if (! $character) {
            return redirect()->to('/login');
        }

        // Ленивое начисление процентов при загрузке страницы Банка.
        $character = $this->bankAccrueInterest($character);
        if (! $character) {
            return redirect()->to('/login');
        }

        return view('game/bank', [
            'seed' => $this->bankSummary($character),
        ]);
    }

    public function bankState()
    {
        $character = $this->currentCharacter();
        if (! $character) {
            return $this->response->setStatusCode(401)->setJSON(['success' => false, 'message' => 'Не авторизован']);
        }

        $character = $this->bankAccrueInterest($character);
        if (! $character) {
            return $this->response->setStatusCode(401)->setJSON(['success' => false, 'message' => 'Не авторизован']);
        }

        return $this->response->setJSON(array_merge(
            ['success' => true],
            $this->bankSummary($character)
        ));
    }

    public function bankTransactions()
    {
        $character = $this->currentCharacter();
        if (! $character) {
            return $this->response->setStatusCode(401)->setJSON(['success' => false, 'message' => 'Не авторизован']);
        }

        $page = (int) $this->request->getGet('page');
        $page = $page > 0 ? min($page, 10000) : 1;
        $pager = (new BankTransactionModel())
            ->where('character_id', $character->id)
            ->orderBy('created_at', 'DESC')
            ->orderBy('id', 'DESC')
            ->paginate(5, 'bank', $page);

        return $this->response->setJSON([
            'success' => true,
            'transactions' => array_map(static function ($transaction): array {
                return [
                    'id' => (int) $transaction->id,
                    'type' => $transaction->type,
                    'amount' => (int) $transaction->amount,
                    'hash' => $transaction->transaction_hash,
                    'short_hash' => substr($transaction->transaction_hash, -4),
                    'created_at' => $transaction->created_at,
                ];
            }, $pager),
            'pagination' => [
                'current' => $page,
                'total' => (new BankTransactionModel())->where('character_id', $character->id)->countAllResults(),
                'per_page' => 5,
            ],
        ]);
    }

    public function bankDeposit()
    {
        $character = $this->currentCharacter();
        if (! $character) {
            return $this->response->setStatusCode(401)->setJSON(['success' => false, 'message' => 'Не авторизован']);
        }

        $amount = $this->parseAmount($this->request->getPost('amount'));
        if ($amount <= 0) {
            return $this->response->setJSON(['success' => false, 'message' => 'Некорректная сумма или недостаточно золота']);
        }

        $db = db_connect();
        $db->transBegin();

        try {
            // Пессимистическая блокировка: параллельные запросы не могут дважды
            // списать одно и то же золото с кошелька.
            $locked = $db->query('SELECT * FROM characters WHERE id = ? FOR UPDATE', [$character->id])->getRow();
            if (! $locked) {
                $db->transRollback();
                return $this->response->setStatusCode(404)->setJSON(['success' => false, 'message' => 'Персонаж не найден']);
            }

            $goldNow = (int) $locked->gold;
            $bankNow = (int) ($locked->bank_balance ?? 0);
            if ($amount > $goldNow) {
                $db->transRollback();
                return $this->response->setJSON(['success' => false, 'message' => 'Некорректная сумма или недостаточно золота']);
            }

            $newGold = $goldNow - $amount;
            $newBank = $bankNow + $amount;

            $db->table('characters')->where('id', $character->id)->update([
                'gold'         => $newGold,
                'bank_balance' => $newBank,
            ]);

            $transactionHash = hash('sha256', $character->id . '|deposit|' . $amount . '|' . microtime(true) . '|' . bin2hex(random_bytes(16)));
            $db->table('bank_transactions')->insert([
                'character_id'     => $character->id,
                'type'             => 'deposit',
                'amount'           => $amount,
                'transaction_hash' => $transactionHash,
                'created_at'       => date('Y-m-d H:i:s'),
            ]);

            $db->transCommit();
        } catch (\Throwable $e) {
            $db->transRollback();
            log_message('error', 'Bank deposit failed: ' . $e->getMessage());
            return $this->response->setStatusCode(500)->setJSON(['success' => false, 'message' => 'Операция не сохранена']);
        }

        return $this->response->setJSON([
            'success' => true,
            'gold'     => $newGold,
            'bank'     => $newBank,
            'transaction_hash' => $transactionHash,
            'short_hash' => substr($transactionHash, -4),
            'message'  => 'На банк положено ' . $this->formatAmount($amount) . ' золота',
        ]);
    }

    public function bankWithdraw()
    {
        $character = $this->currentCharacter();
        if (! $character) {
            return $this->response->setStatusCode(401)->setJSON(['success' => false, 'message' => 'Не авторизован']);
        }

        $amount = $this->parseAmount($this->request->getPost('amount'));
        if ($amount <= 0) {
            return $this->response->setJSON(['success' => false, 'message' => 'Некорректная сумма или недостаточно на счету']);
        }

        $db = db_connect();
        $db->transBegin();

        try {
            // Блокировка строки исключает двойное снятие при параллельных запросах.
            $locked = $db->query('SELECT * FROM characters WHERE id = ? FOR UPDATE', [$character->id])->getRow();
            if (! $locked) {
                $db->transRollback();
                return $this->response->setStatusCode(404)->setJSON(['success' => false, 'message' => 'Персонаж не найден']);
            }

            $goldNow = (int) $locked->gold;
            $bankNow = (int) ($locked->bank_balance ?? 0);
            if ($amount > $bankNow) {
                $db->transRollback();
                return $this->response->setJSON(['success' => false, 'message' => 'Некорректная сумма или недостаточно на счету']);
            }

            $newGold = $goldNow + $amount;
            $newBank = $bankNow - $amount;

            $db->table('characters')->where('id', $character->id)->update([
                'gold'         => $newGold,
                'bank_balance' => $newBank,
            ]);

            $transactionHash = hash('sha256', $character->id . '|withdraw|' . $amount . '|' . microtime(true) . '|' . bin2hex(random_bytes(16)));
            $db->table('bank_transactions')->insert([
                'character_id'     => $character->id,
                'type'             => 'withdraw',
                'amount'           => $amount,
                'transaction_hash' => $transactionHash,
                'created_at'       => date('Y-m-d H:i:s'),
            ]);

            $db->transCommit();
        } catch (\Throwable $e) {
            $db->transRollback();
            log_message('error', 'Bank withdraw failed: ' . $e->getMessage());
            return $this->response->setStatusCode(500)->setJSON(['success' => false, 'message' => 'Операция не сохранена']);
        }

        return $this->response->setJSON([
            'success' => true,
            'gold'     => $newGold,
            'bank'     => $newBank,
            'transaction_hash' => $transactionHash,
            'short_hash' => substr($transactionHash, -4),
            'message'  => 'Со счёта снято ' . $this->formatAmount($amount) . ' золота',
        ]);
    }

    // ---------- Инвестиционный вклад (+5%) ----------

    /**
     * Строгая серверная валидация денежной суммы из POST: только целое положительное
     * число (без дробей, экспоненты, знаков и прочих «-1»/«1.5»/«1e3»), иначе 0.
     */
    protected function parseAmount($raw): int
    {
        if (! is_scalar($raw)) {
            return 0;
        }

        $value = trim((string) $raw);
        if ($value === '' || ! preg_match('/^\d{1,12}$/', $value)) {
            return 0;
        }

        return (int) $value;
    }

    /** Форматирование суммы для текстовых уведомлений: 665930 → «665 930». */
    protected function formatAmount(int $amount): string
    {
        return number_format($amount, 0, '.', ' ');
    }

    /** История точек для графика «Золото / Время» (динамика инвестиционного вклада). */
    public function bankInvestmentHistory()
    {
        $character = $this->currentCharacter();
        if (! $character) {
            return $this->response->setStatusCode(401)->setJSON(['success' => false, 'message' => 'Не авторизован']);
        }

        $character = $this->bankAccrueInterest($character);
        if (! $character) {
            return $this->response->setStatusCode(401)->setJSON(['success' => false, 'message' => 'Не авторизован']);
        }

        // Масштаб графика: 24ч / 7д / всё время (по умолчанию всё).
        $period = (string) ($this->request->getGet('period') ?: 'all');
        if (! in_array($period, self::INVESTMENT_CHART_PERIODS, true)) {
            $period = 'all';
        }

        $rows = (new BankInvestmentHistoryModel())
            ->where('character_id', $character->id)
            ->orderBy('recorded_at', 'ASC')
            ->orderBy('id', 'ASC')
            ->findAll(500);

        // Частые авто-отчисления не должны засорять график: точки одного часа
        // склеиваются в одну (остаётся последний баланс часа).
        $points   = [];
        $lastHour = null;
        foreach ($rows as $row) {
            $at   = (string) $row->recorded_at;
            $hour = substr($at, 0, 13); // Y-m-d H

            $point = [
                'balance' => (int) $row->balance_after,
                'type'    => $row->event_type,
                'at'      => $at,
            ];

            if ($lastHour !== null && $hour === $lastHour) {
                $points[count($points) - 1] = $point;
            } else {
                $points[] = $point;
            }
            $lastHour = $hour;
        }

        $cutoff = match ($period) {
            '24h'   => time() - 86400,
            '7d'    => time() - 7 * 86400,
            default => null,
        };

        if ($cutoff !== null) {
            $points = array_values(array_filter($points, static function (array $point) use ($cutoff): bool {
                $ts = strtotime((string) $point['at']);

                return $ts !== false && $ts >= $cutoff;
            }));
        }

        return $this->response->setJSON([
            'success' => true,
            'period'  => $period,
            'points'  => $points,
            'current' => (int) ($character->invested_gold ?? 0),
        ]);
    }

    /** POST /bank/invest — перевод золота с основного банковского счёта на инвестиционный вклад. */
    public function bankInvest()
    {
        $character = $this->currentCharacter();
        if (! $character) {
            return $this->response->setStatusCode(401)->setJSON(['success' => false, 'message' => 'Не авторизован']);
        }

        $amount = $this->parseAmount($this->request->getPost('amount'));
        if ($amount <= 0) {
            return $this->response->setJSON(['success' => false, 'message' => 'Укажите сумму больше нуля'])->setHeader('X-CSRF-TOKEN', csrf_hash());
        }

        $db = db_connect();
        $db->transBegin();

        try {
            $locked = $db->query('SELECT * FROM characters WHERE id = ? FOR UPDATE', [$character->id])->getRow();
            if (! $locked) {
                $db->transRollback();
                return $this->response->setStatusCode(404)->setJSON(['success' => false, 'message' => 'Персонаж не найден']);
            }

            // Проценты начисляем под блокировкой строки, затем перечитываем.
            $this->bankAccrueInterest($locked, $db);
            $locked = $db->query('SELECT * FROM characters WHERE id = ? FOR UPDATE', [$character->id])->getRow();

            $bankNow     = (int) ($locked->bank_balance ?? 0);
            $investedNow = (int) ($locked->invested_gold ?? 0);
            $freeSlot    = self::MAX_INVESTMENT - $investedNow;

            if ($freeSlot <= 0) {
                $db->transRollback();
                return $this->response->setJSON(['success' => false, 'limit' => true, 'message' => 'Достигнут лимит вклада 1 000 000 золота']);
            }

            if ($amount > $bankNow) {
                $db->transRollback();
                return $this->response->setJSON(['success' => false, 'message' => 'Недостаточно золота на банковском счёте']);
            }

            if ($amount > $freeSlot) {
                $db->transRollback();
                return $this->response->setJSON([
                    'success' => false,
                    'limit'   => true,
                    'message' => 'Максимум можно вложить ещё ' . number_format($freeSlot, 0, '.', ' ') . ' золота (лимит 1 000 000)',
                ]);
            }

            $newInvested = $investedNow + $amount;
            $newBank     = $bankNow - $amount;
            $db->table('characters')->where('id', $character->id)->update([
                'bank_balance'     => $newBank,
                'invested_gold'    => $newInvested,
                'last_interest_at' => $locked->last_interest_at ?: date('Y-m-d H:i:s'),
            ]);

            $transactionHash = hash('sha256', $character->id . '|invest|' . $amount . '|' . microtime(true) . '|' . bin2hex(random_bytes(16)));
            $db->table('bank_transactions')->insert([
                'character_id'     => $character->id,
                'type'             => 'invest',
                'amount'           => $amount,
                'transaction_hash' => $transactionHash,
                'created_at'       => date('Y-m-d H:i:s'),
            ]);
            $this->logBankInvestment($character->id, $newInvested, 'deposit', $db);
            $db->transCommit();
        } catch (\Throwable $e) {
            $db->transRollback();
            log_message('error', 'Bank invest failed: ' . $e->getMessage());
            return $this->response->setStatusCode(500)->setJSON(['success' => false, 'message' => 'Операция не сохранена']);
        }

        return $this->response->setJSON(array_merge([
            'message' => 'Вложено ' . $this->formatAmount($amount) . ' золота под +5%',
        ], $this->bankSummary((new CharacterModel())->find($character->id))));
    }

    /** POST /bank/invest/withdraw — вывод золота с инвестиционного вклада на основной счёт. */
    public function bankInvestWithdraw()
    {
        $character = $this->currentCharacter();
        if (! $character) {
            return $this->response->setStatusCode(401)->setJSON(['success' => false, 'message' => 'Не авторизован']);
        }

        $amount = $this->parseAmount($this->request->getPost('amount'));
        if ($amount <= 0) {
            return $this->response->setJSON(['success' => false, 'message' => 'Укажите сумму больше нуля'])->setHeader('X-CSRF-TOKEN', csrf_hash());
        }

        $db = db_connect();
        $db->transBegin();

        try {
            $locked = $db->query('SELECT * FROM characters WHERE id = ? FOR UPDATE', [$character->id])->getRow();
            if (! $locked) {
                $db->transRollback();
                return $this->response->setStatusCode(404)->setJSON(['success' => false, 'message' => 'Персонаж не найден']);
            }

            $this->bankAccrueInterest($locked, $db);
            $locked = $db->query('SELECT * FROM characters WHERE id = ? FOR UPDATE', [$character->id])->getRow();

            $bankNow     = (int) ($locked->bank_balance ?? 0);
            $investedNow = (int) ($locked->invested_gold ?? 0);

            if ($amount > $investedNow) {
                $db->transRollback();
                return $this->response->setJSON(['success' => false, 'message' => 'Недостаточно золота на вкладе']);
            }

            $newInvested = $investedNow - $amount;
            $newBank     = $bankNow + $amount;
            $db->table('characters')->where('id', $character->id)->update([
                'bank_balance'  => $newBank,
                'invested_gold' => $newInvested,
            ]);

            $transactionHash = hash('sha256', $character->id . '|invest_withdraw|' . $amount . '|' . microtime(true) . '|' . bin2hex(random_bytes(16)));
            $db->table('bank_transactions')->insert([
                'character_id'     => $character->id,
                'type'             => 'invest_withdraw',
                'amount'           => $amount,
                'transaction_hash' => $transactionHash,
                'created_at'       => date('Y-m-d H:i:s'),
            ]);
            $this->logBankInvestment($character->id, $newInvested, 'withdraw', $db);
            $db->transCommit();
        } catch (\Throwable $e) {
            $db->transRollback();
            log_message('error', 'Bank invest withdraw failed: ' . $e->getMessage());
            return $this->response->setStatusCode(500)->setJSON(['success' => false, 'message' => 'Операция не сохранена']);
        }

        return $this->response->setJSON(array_merge([
            'message' => 'Выведено ' . $this->formatAmount($amount) . ' золота со вклада',
        ], $this->bankSummary((new CharacterModel())->find($character->id))));
    }

    /** POST /bank/invest/settings — настройка авто-инвестирования добычи золота. */
    public function bankInvestSettings()
    {
        $character = $this->currentCharacter();
        if (! $character) {
            return $this->response->setStatusCode(401)->setJSON(['success' => false, 'message' => 'Не авторизован']);
        }

        $raw = trim((string) $this->request->getPost('percent'));
        if ($raw === '' || ! preg_match('/^\d{1,3}$/', $raw) || ! in_array((int) $raw, self::AUTO_INVEST_PERCENTS, true)) {
            return $this->response->setJSON([
                'success' => false,
                'message' => 'Допустимые значения: 0, 5, 10 или 20%',
            ]);
        }

        $percent = (int) $raw;

        // Обновляем под блокировкой строки, чтобы параллельный авто-инвест видел
        // новое значение атомарно (без «потерянных» записей).
        $db = db_connect();
        $db->transBegin();

        try {
            $locked = $db->query('SELECT id FROM characters WHERE id = ? FOR UPDATE', [$character->id])->getRow();
            if (! $locked) {
                $db->transRollback();
                return $this->response->setStatusCode(404)->setJSON(['success' => false, 'message' => 'Персонаж не найден']);
            }

            $db->table('characters')->where('id', $character->id)->update(['auto_invest_percent' => $percent]);
            $db->transCommit();
        } catch (\Throwable $e) {
            $db->transRollback();
            log_message('error', 'Bank invest settings failed: ' . $e->getMessage());
            return $this->response->setStatusCode(500)->setJSON(['success' => false, 'message' => 'Настройка не сохранена']);
        }

        $message = $percent > 0
            ? "Авто-инвестирование включено: {$percent}% золота с боёв и заданий уходит во вклад"
            : 'Авто-инвестирование выключено';

        return $this->response->setJSON(array_merge([
            'success'             => true,
            'message'             => $message,
            'auto_invest_percent' => $percent,
        ], $this->bankSummary((new CharacterModel())->find($character->id))));
    }

    /** Сводка Банка и инвестиционного вклада для страницы и AJAX-ответов. */
    protected function bankSummary($character): array
    {
        if (! $character) {
            return [
                'gold' => 0, 'bank' => 0, 'invested' => 0, 'invest_max' => self::MAX_INVESTMENT,
                'next_payout_timestamp' => null, 'next_payout_amount' => 0, 'next_payout_in' => 0,
                'total_interest_earned' => 0, 'auto_invest_percent' => 0,
            ];
        }

        $invested = (int) ($character->invested_gold ?? 0);
        $payout   = $this->nextInvestmentPayout($character);

        // Всего заработано на процентах — сумма всех начислений по истории операций.
        $earned = (int) (db_connect()->table('bank_transactions')
            ->selectSum('amount', 'total')
            ->where('character_id', $character->id)
            ->where('type', 'interest')
            ->get()
            ->getRow()
            ->total ?? 0);

        return [
            'gold'                  => (int) $character->gold,
            'bank'                  => (int) ($character->bank_balance ?? 0),
            'invested'              => $invested,
            'invest_max'            => self::MAX_INVESTMENT,
            'next_payout_timestamp' => $payout['timestamp'],
            'next_payout_amount'    => $payout['amount'],
            'next_payout_in'        => $payout['seconds_left'],
            'total_interest_earned' => $earned,
            'auto_invest_percent'   => (int) ($character->auto_invest_percent ?? 0),
        ];
    }

    /** Время и сумма следующего начисления 5%. */
    protected function nextInvestmentPayout($character): array
    {
        $invested = (int) ($character->invested_gold ?? 0);
        if ($invested <= 0) {
            return ['timestamp' => null, 'amount' => 0, 'seconds_left' => null];
        }

        $base = ! empty($character->last_interest_at) ? strtotime((string) $character->last_interest_at) : time();
        $next = ($base ?: time()) + self::INTEREST_PERIOD_SECONDS;

        return [
            'timestamp'    => date('c', $next),
            'amount'       => (int) floor($invested * self::INVESTMENT_RATE),
            'seconds_left' => max(0, $next - time()),
        ];
    }

    /**
     * Авто-инвестирование добычи золота: часть награды сразу уходит на вклад
     * (до лимита 1 000 000), остаток награды — в кошелёк.
     *
     * @return int сколько золота ушло на вклад (0, если автопилот выключен)
     */
    protected function autoInvestGold($character, int $goldEarned): int
    {
        $percent = (int) ($character->auto_invest_percent ?? 0);
        if ($goldEarned <= 0 || $percent <= 0 || ! in_array($percent, self::AUTO_INVEST_PERCENTS, true)) {
            return 0;
        }

        $invested = (int) ($character->invested_gold ?? 0);
        $freeSlot = self::MAX_INVESTMENT - $invested;

        if ($freeSlot <= 0) {
            return 0;
        }

        $db = db_connect();
        $db->transBegin();

        try {
            $locked = $db->query('SELECT * FROM characters WHERE id = ? FOR UPDATE', [$character->id])->getRow();
            if (! $locked) {
                $db->transRollback();
                return 0;
            }

            // Проценты начисляем под блокировкой, чтобы автопилот не «съел» начисление.
            $this->bankAccrueInterest($locked, $db);
            $locked = $db->query('SELECT * FROM characters WHERE id = ? FOR UPDATE', [$character->id])->getRow();

            // Настройку перепроверяем по заблокированной строке: игрок мог только что
            // выключить автопилот, а параллельный запрос пришёл со старым процентом.
            $lockedPercent = (int) ($locked->auto_invest_percent ?? 0);
            if (! in_array($lockedPercent, self::AUTO_INVEST_PERCENTS, true) || $lockedPercent <= 0) {
                $db->transCommit();
                return 0;
            }

            $investedNow = (int) ($locked->invested_gold ?? 0);
            $autoInvest  = (int) floor($goldEarned * $lockedPercent / 100);
            $amount      = min($autoInvest, self::MAX_INVESTMENT - $investedNow, $goldEarned);
            if ($amount <= 0) {
                $db->transCommit();
                return 0;
            }

            $now = date('Y-m-d H:i:s');
            $db->table('characters')->where('id', $character->id)->update([
                'invested_gold'    => $investedNow + $amount,
                'last_interest_at' => $locked->last_interest_at ?: $now,
            ]);

            // Отдельный тип в истории, чтобы автопилот не путался с ручным вложением.
            $db->table('bank_transactions')->insert([
                'character_id'     => $character->id,
                'type'             => 'auto_invest',
                'amount'           => $amount,
                'transaction_hash' => hash('sha256', $character->id . '|auto_invest|' . $amount . '|' . microtime(true) . '|' . bin2hex(random_bytes(16))),
                'created_at'       => $now,
            ]);

            // Точки графика склеиваются по часу при выборке, чтобы не перегружать график.
            $this->logBankInvestment($character->id, $investedNow + $amount, 'auto_invest', $db);
            $db->transCommit();
        } catch (\Throwable $e) {
            $db->transRollback();
            log_message('error', 'Bank auto invest failed: ' . $e->getMessage());
            return 0;
        }

        return $amount;
    }

    /**
     * Ленивое начисление 5% за каждые полные 24 часа с last_interest_at.
     * Излишек сверх лимита 1 000 000 зачисляется на основной счёт.
     *
     * Без переданной транзакции ($db === null) метод сам открывает транзакцию и
     * берёт пессимистическую блокировку строки персонажа (SELECT ... FOR UPDATE),
     * иначе параллельные запросы (bankState + bankInvestmentHistory + invest)
     * могли бы начислить проценты дважды. Вызывающий код обязан передавать $db,
     * если уже держит блокировку строки.
     */
    protected function bankAccrueInterest($character, $db = null)
    {
        if (! $character) {
            return $character;
        }

        if ((int) ($character->invested_gold ?? 0) <= 0) {
            return $character;
        }

        $ownsTransaction = $db === null;

        if ($ownsTransaction) {
            $db = db_connect();
            $db->transBegin();

            try {
                // Перечитываем актуальную строку под блокировкой: между
                // currentCharacter() и этим SELECT данные могли измениться.
                $character = $db->query('SELECT * FROM characters WHERE id = ? FOR UPDATE', [$character->id])->getRow();
                if (! $character) {
                    $db->transRollback();
                    return null;
                }

                $result = $this->bankAccrueInterestLocked($character, $db);
                $db->transCommit();

                return $result;
            } catch (\Throwable $e) {
                $db->transRollback();
                log_message('error', 'Bank interest failed: ' . $e->getMessage());
                return $character;
            }
        }

        return $this->bankAccrueInterestLocked($character, $db);
    }

    /** Начисление процентов по уже заблокированной строке персонажа. */
    private function bankAccrueInterestLocked($character, $db)
    {
        $invested = (int) ($character->invested_gold ?? 0);
        if ($invested <= 0) {
            return $character;
        }

        $last = ! empty($character->last_interest_at) ? strtotime($character->last_interest_at) : null;

        if (! $last) {
            // Первое включение вклада: фиксируем точку отсчёта, проценты не начисляем.
            $db->table('characters')->where('id', $character->id)->update([
                'last_interest_at' => date('Y-m-d H:i:s'),
            ]);
            return (new CharacterModel())->find($character->id);
        }

        $days = intdiv(max(0, time() - $last), self::INTEREST_PERIOD_SECONDS);
        if ($days <= 0) {
            return $character;
        }

        $interest = (int) floor($invested * self::INVESTMENT_RATE) * $days;
        if ($interest <= 0) {
            return $character;
        }

        $newInvested = $invested + $interest;
        $overflow    = 0;
        if ($newInvested > self::MAX_INVESTMENT) {
            $overflow    = $newInvested - self::MAX_INVESTMENT;
            $newInvested = self::MAX_INVESTMENT;
        }

        $newBank = (int) ($character->bank_balance ?? 0) + $overflow;
        $newLast = date('Y-m-d H:i:s', $last + $days * self::INTEREST_PERIOD_SECONDS);

        $db->table('characters')->where('id', $character->id)->update([
            'invested_gold'    => $newInvested,
            'bank_balance'     => $newBank,
            'last_interest_at' => $newLast,
        ]);

        // Начисление попадает и в общую историю операций, и в точки графика.
        $db->table('bank_transactions')->insert([
            'character_id'     => $character->id,
            'type'             => 'interest',
            'amount'           => $interest,
            'transaction_hash' => hash('sha256', $character->id . '|interest|' . $interest . '|' . microtime(true) . '|' . bin2hex(random_bytes(16))),
            'created_at'       => date('Y-m-d H:i:s'),
        ]);
        $this->logBankInvestment($character->id, $newInvested, 'interest', $db);

        return (new CharacterModel())->find($character->id);
    }

    /** Точка истории для графика «Золото / Время». */
    protected function logBankInvestment(int $characterId, int $balanceAfter, string $eventType, $db = null): void
    {
        ($db ?: db_connect())->table('bank_investment_history')->insert([
            'character_id'  => $characterId,
            'balance_after' => $balanceAfter,
            'event_type'    => $eventType,
            'recorded_at'   => date('Y-m-d H:i:s'),
        ]);
    }

    // ---------- Приватные помощники ----------

    protected function characterState($character): array
    {
        $character = (new CharacterModel())->find($character->id);
        $character = $this->regenEnergy($character);
        $character = $this->regenHp($character);

        $effective = $this->effectiveStats($character);

        return [
            'level'          => (int) $character->level,
            'xp'             => (int) $character->xp,
            'xp_needed'      => $this->xpNeeded($character->level),
            'gold'           => (int) $character->gold,
            'bank'           => (int) ($character->bank_balance ?? 0),
            'hp'             => (int) $character->hp,
            'max_hp'         => (int) $character->max_hp,
            'energy'         => (int) $character->energy,
            'max_energy'     => (int) $character->max_energy,
            // Итоговые статы (база + очки + бонусы + снаряжение) — как на вкладке «Итого».
            'attack'         => $effective['attack'],
            'defense'        => $effective['defense'],
            'allocated_attack'  => (int) ($character->allocated_attack ?? 0),
            'allocated_defense' => (int) ($character->allocated_defense ?? 0),
            'bonus_attack'   => (int) ($character->bonus_attack ?? 0),
            'bonus_defense'  => (int) ($character->bonus_defense ?? 0),
            'stat_points'    => (int) ($character->stat_points ?? 0),
            'mining_level'   => (int) ($character->mining_level ?? 1),
            'mining_xp'      => (int) ($character->mining_xp ?? 0),
            'mining_level'   => (int) ($character->mining_level ?? 1),
            'mining_xp'      => (int) ($character->mining_xp ?? 0),
            'bronze_keys'    => (int) ($character->bronze_keys ?? 0),
            'silver_keys'    => (int) ($character->silver_keys ?? 0),
            'gold_keys'      => (int) ($character->gold_keys ?? 0),
            'diamonds'       => (int) ($character->diamonds ?? 0),
            'next_energy_in' => $this->secondsUntilNextEnergy($character),
            'hp_next_in'     => $this->secondsUntilNextHp($character),
            'walks'          => (int) ($character->steps_total ?? 0),
            'npc_kills'      => (int) ($character->npc_kills ?? 0),
            'boss_kills'     => (int) ($character->boss_kills ?? 0),
            'quests_done'    => (int) ($character->quests_done ?? 0),
            'player_kills'   => (int) ($character->player_kills ?? 0),
            'chests_opened'  => (int) ($character->chests_opened ?? 0),
            'user_id'        => (int) ($character->user_id ?? 0),
            // Косметика профиля (карточка в сайдбаре обновляется без перезагрузки)
            'profile_bg'     => \App\Libraries\Cosmetics::backgroundPath($character->profile_bg ?? null),
            'profile_avatar' => \App\Libraries\Cosmetics::avatarPath($character->profile_avatar ?? null),
            'username_style' => \App\Libraries\UsernameColour::activeStyle((int) $character->id)['style'],
            'username_class' => \App\Libraries\UsernameColour::activeStyle((int) $character->id)['class'],
        ];
    }

    private function secondsUntilNextEnergy($character): int
    {
        if ($character->energy >= $character->max_energy || ! $character->last_energy_at) {
            return 0;
        }

        $elapsed = time() - strtotime($character->last_energy_at);

        return max(0, self::ENERGY_REGEN_SECONDS - ($elapsed % self::ENERGY_REGEN_SECONDS));
    }

    protected function regenEnergy($character)
    {
        if (! $character->last_energy_at || $character->energy >= $character->max_energy) {
            return $character;
        }

        $elapsed = time() - strtotime($character->last_energy_at);
        $gained  = intdiv($elapsed, self::ENERGY_REGEN_SECONDS);

        if ($gained > 0) {
            $newEnergy = min($character->max_energy, $character->energy + $gained);
            $newLast   = date('Y-m-d H:i:s', strtotime($character->last_energy_at) + $gained * self::ENERGY_REGEN_SECONDS);

            (new CharacterModel())->update($character->id, [
                'energy'         => $newEnergy,
                'last_energy_at' => $newLast,
            ]);

            $character->energy         = $newEnergy;
            $character->last_energy_at = $newLast;
        }

        return $character;
    }

    private function secondsUntilNextHp($character): int
    {
        if ($character->hp >= $character->max_hp || ! $character->last_hp_at) {
            return 0;
        }

        $elapsed = time() - strtotime($character->last_hp_at);

        return max(0, self::HP_REGEN_SECONDS - ($elapsed % self::HP_REGEN_SECONDS));
    }

    protected function regenHp($character)
    {
        if ($character->hp >= $character->max_hp) {
            if ($character->last_hp_at !== null) {
                (new CharacterModel())->update($character->id, ['last_hp_at' => null]);
                $character->last_hp_at = null;
            }

            return $character;
        }

        if ($character->last_hp_at === null) {
            $now = date('Y-m-d H:i:s');
            (new CharacterModel())->update($character->id, ['last_hp_at' => $now]);
            $character->last_hp_at = $now;

            return $character;
        }

        $elapsed = time() - strtotime($character->last_hp_at);
        $ticks   = intdiv($elapsed, self::HP_REGEN_SECONDS);

        if ($ticks >= 1) {
            $newHp   = min($character->max_hp, $character->hp + $ticks);
            $newLast = date('Y-m-d H:i:s', strtotime($character->last_hp_at) + $ticks * self::HP_REGEN_SECONDS);

            (new CharacterModel())->update($character->id, [
                'hp'         => $newHp,
                'last_hp_at' => $newLast,
            ]);

            $character->hp         = $newHp;
            $character->last_hp_at = $newLast;

            if ($newHp >= $character->max_hp) {
                (new CharacterModel())->update($character->id, ['last_hp_at' => null]);
                $character->last_hp_at = null;
            }
        }

        return $character;
    }

    protected function spawnMonster($playerLevel)
    {
        $monsters = (new MonsterModel())
            ->where('min_level <=', $playerLevel)
            ->findAll();

        if (empty($monsters)) {
            $monsters = (new MonsterModel())->findAll();
        }

        $monster = $monsters[array_rand($monsters)];

        // Динамические статы, зависящие от уровня
        $level              = max(1, (int) $playerLevel + random_int(-1, 1));
        $monster->level     = $level;
        $monster->hp        = 15 + $level * 5;
        $monster->attack    = 2 + (int) round($level * 1.5);
        $monster->defense   = 1 + $level;
        $monster->xp_reward = 5 + $level * 5;
        $monster->gold_min  = 1 + $level;
        $monster->gold_max  = 3 + $level * 2;

        return $monster;
    }

    protected function calcDamage($attack, $defense): int
    {
        return max(1, (int) $attack - (int) $defense + random_int(0, 5));
    }

    protected function effectiveStats($character): array
    {
        // Итоговые статы = база + вложенные игроком очки + бонусы + снаряжение.
        $equipped = self::equippedStatTotals((int) $character->id);

        return [
            'attack'  => (int) $character->attack
                + (int) ($character->allocated_attack ?? 0)
                + (int) ($character->bonus_attack ?? 0)
                + $equipped['attack'],
            'defense' => (int) $character->defense
                + (int) ($character->allocated_defense ?? 0)
                + (int) ($character->bonus_defense ?? 0)
                + $equipped['defense'],
        ];
    }

    /**
     * Цена продажи NPC для экипировки по схеме SimpleMMO:
     * max(10, $level * $priceMult) с коэффициентом редкости.
     * Для материалов/расходников — базовая цена.
     */
    protected function sellPrice(object $item, object $inv): int
    {
        $base = max(0, (int) $item->price);

        if (! ItemLevels::isInstanceType((string) $item->type)) {
            return $base;
        }

        $level = (int) ($inv->item_level ?? 0);
        if ($level > 0) {
            return ItemLevels::calculateSellPrice((string) ($item->rarity ?? 'common'), $level);
        }

        return $base;
    }

    /**
     * Требуемый уровень для надевания: уровень экземпляра (item_level),
     * либо required_level предмета (0 — без ограничения).
     */
    protected function equipRequiredLevel(object $inv, object $item): int
    {
        $level = (int) ($inv->item_level ?? 0);
        if ($level > 0) {
            return $level;
        }

        return ItemModel::requiredLevelOf($item);
    }

    /**
     * Снимает всё, что надето в тот же слот, что и тип нового предмета
     * (старые типы gloves/chestplate маппятся на gauntlet/armor).
     */
    private function unequipType($characterId, $type, InventoryModel $inventory): void
    {
        $slot = ItemLevels::slotFor((string) $type) ?? (string) $type;

        $equipped = $inventory
            ->select('inventory.id, inventory.character_id, inventory.item_id, inventory.quantity,
                      inventory.equipped, inventory.item_level, inventory.rolled_value, items.type')
            ->join('items', 'items.id = inventory.item_id')
            ->where('inventory.character_id', $characterId)
            ->where('inventory.equipped', 1)
            ->findAll();

        foreach ($equipped as $eq) {
            $eqSlot = ItemLevels::slotFor((string) $eq->type) ?? (string) $eq->type;
            if ($eqSlot === $slot) {
                $inventory->returnToBag($eq);
            }
        }
    }

    private function xpNeeded($level): int
    {
        return 50 + ((int) $level - 1) * 25;
    }

    protected function grantRewards($character, $xp, $gold): int
    {
        $charModel = new CharacterModel();
        $level     = (int) $character->level;

        $data      = [
            'xp'   => (int) $character->xp + (int) $xp,
            'gold' => (int) $character->gold + (int) $gold,
        ];
        $levelsGained = 0;

        while ($data['xp'] >= $this->xpNeeded($level)) {
            $data['xp'] -= $this->xpNeeded($level);
            $level++;
            $levelsGained++;
            $data['level']      = $level;
            $data['max_hp']     = 50 + ($level - 1) * 10;
            $data['hp']         = $data['max_hp'];
            $data['last_hp_at'] = null;
            // attack/defense больше не растут автоматически: их прирост даёт только
            // свободные очки (stat_points), которые игрок распределяет вручную.
        }

        // За каждый новый уровень — 4 свободных очка характеристик.
        if ($levelsGained > 0) {
            $data['stat_points'] = (int) ($character->stat_points ?? 0) + $levelsGained * self::STAT_POINTS_PER_LEVEL;
        }

        $charModel->update($character->id, $data);

        return $level;
    }

    protected function applyDeath($character): int
    {
        $goldLost = (int) floor($character->gold * 0.2);
        (new CharacterModel())->update($character->id, [
            'hp'         => $character->max_hp,
            'gold'       => max(0, $character->gold - $goldLost),
            'last_hp_at' => null,
        ]);
        return $goldLost;
    }

    protected function logBattle($characterId, $monsterId, $result, $xp, $gold): void
    {
        (new BattleLogModel())->insert([
            'character_id' => $characterId,
            'monster_id'   => $monsterId,
            'result'       => $result,
            'xp_gained'    => $xp,
            'gold_gained'  => $gold,
        ]);
    }

    protected function incrementCounter($characterId, string $field, int $amount = 1): void
    {
        if ($amount === 0) {
            return;
        }
        $char = (new CharacterModel())->find($characterId);
        if (! $char) {
            return;
        }
        (new CharacterModel())->update($characterId, [$field => (int) ($char->$field ?? 0) + $amount]);
    }

    /**
     * Выдаёт предмет в инвентарь.
     *
     * Материалы и расходники стакуются по item_id; экипировка/инструменты
     * стакуются только при совпадении item_id + item_level + rolled_value.
     * Для выпавших предметов уровень и стат роллятся по редкости
     * (не выше уровня персонажа, см. ItemLevels::rollStats).
     *
     * @return array{item_level:int, rolled_value:int}|null
     */
    protected function giveItem($characterId, $itemId, ?int $characterLevel = null): ?array
    {
        $inventory = new InventoryModel();
        $item      = (new ItemModel())->find($itemId);
        if (! $item) {
            return null;
        }

        // Лимит вместимости инвентаря
        $used = (int) (($inventory
            ->selectSum('quantity')
            ->where('character_id', $characterId)
            ->first()->quantity ?? 0));
        if ($used >= self::INVENTORY_CAPACITY) {
            return null;
        }

        [$itemLevel, $rolledValue] = $this->itemInstance($item, $characterId, $characterLevel);

        $builder = $inventory
            ->where('character_id', $characterId)
            ->where('item_id', $itemId);

        if (ItemLevels::isInstanceType((string) $item->type)) {
            // Экипировка: стак только при полном совпадении экземпляра.
            $builder->where('item_level', $itemLevel)
                ->where('rolled_value', $rolledValue);
        }

        $existing = $builder->first();

        if ($existing) {
            $inventory->update($existing->id, ['quantity' => (int) $existing->quantity + 1]);
        } else {
            $inventory->insert([
                'character_id' => $characterId,
                'item_id'      => $itemId,
                'quantity'     => 1,
                'equipped'     => 0,
                'item_level'   => $itemLevel,
                'rolled_value' => $rolledValue,
            ]);
        }

        $this->unlockCollectionItem((int) $characterId, (int) $itemId);

        return ['item_level' => $itemLevel, 'rolled_value' => $rolledValue];
    }

    /** Разблокировка предмета в Коллекциях (ленивая инициализация сервиса). */
    protected function unlockCollectionItem(int $characterId, int $itemId): void
    {
        try {
            (new \App\Libraries\CollectionService())->unlockItem($characterId, $itemId);
        } catch (\Throwable $e) {
            log_message('error', 'Collection unlock failed: {message}', ['message' => $e->getMessage()]);
        }
    }

    /**
     * Уровень и фактический стат экземпляра.
     * Если уровень персонажа не передан — берём текущий уровень из БД.
     *
     * @return array{0:int,1:int} [item_level, rolled_value]
     */
    protected function itemInstance(object $item, int $characterId, ?int $characterLevel = null): array
    {
        if (ItemLevels::isEquipType((string) $item->type)) {
            if ($characterLevel === null) {
                $characterLevel = (int) ((new CharacterModel())->find($characterId)->level ?? 1);
            }
            $rolled = ItemLevels::rollStats($item, $characterLevel);

            return [(int) $rolled['item_level'], (int) $rolled['rolled_value']];
        }

        $level  = ItemModel::requiredLevelOf($item);
        $rolled = (int) $item->value;

        return [$level, $rolled];
    }

    private const TASK_LIMITS = ['daily' => 5, 'weekly' => 5, 'monthly' => 5];
    private const TASK_PERIODS = ['daily', 'weekly', 'monthly'];

    private function periodKey(string $period): string
    {
        return match ($period) {
            'weekly'  => date('Y-m-d', strtotime('monday this week')),
            'monthly' => date('Y-m-01'),
            default   => date('Y-m-d'),
        };
    }

    private function periodEndsIn(string $period): int
    {
        return match ($period) {
            'weekly'  => max(0, strtotime('monday next week') - time()),
            'monthly' => max(0, strtotime(date('Y-m-01', strtotime('+1 month'))) - time()),
            default   => max(0, strtotime('tomorrow') - time()),
        };
    }

    private function taskMilestones(string $period = 'daily'): array
    {
        $base = [
            ['percent' => 25,  'type' => 'gold',      'amount' => 100,  'item' => null, 'label' => ''],
            ['percent' => 50,  'type' => 'diamonds',  'amount' => 5,    'item' => null, 'label' => ''],
            ['percent' => 75,  'type' => 'gold_item', 'amount' => 200,  'item' => 3,    'label' => ''],
            ['percent' => 100, 'type' => 'diamonds',  'amount' => 15,   'item' => null, 'label' => ''],
        ];

        $mult = ['weekly' => 3, 'monthly' => 8][$period] ?? 1;

        // PNG-иконки в подписях вех: золото/изумруды рендерятся через <img>, а не сырые эмодзи
        $emeraldIcon = '<img src="' . base_url('img/misc/emerald.png') . '" class="w-4 h-4 inline-block align-text-bottom" alt="Изумруды">';
        $coinIcon    = '<img src="' . base_url('img/misc/coin.png') . '" class="w-4 h-4 inline-block align-text-bottom" alt="Золото">';

        foreach ($base as &$m) {
            $m['amount'] = (int) ($m['amount'] * $mult);
            $m['label']  = match ($m['type']) {
                'gold'      => $coinIcon . ' ' . $m['amount'] . ' золота',
                'diamonds'  => $emeraldIcon . ' ' . $m['amount'] . ' изумрудов',
                'gold_item' => $coinIcon . ' ' . $m['amount'] . ' золота + предмет',
                default     => "{$m['amount']}",
            };
        }
        unset($m);

        return $base;
    }

    private function milestoneReward($percent, $character, string $period = 'daily'): string
    {
        // PNG-иконки в тексте награды (модалки /game/tasks показывают его через html:)
        $emeraldIcon = '<img src="' . base_url('img/misc/emerald.png') . '" class="w-4 h-4 inline-block align-text-bottom" alt="Изумруды">';
        $coinIcon    = '<img src="' . base_url('img/misc/coin.png') . '" class="w-4 h-4 inline-block align-text-bottom" alt="Золото">';

        foreach ($this->taskMilestones($period) as $m) {
            if ($m['percent'] !== $percent) {
                continue;
            }

            if ($m['type'] === 'gold') {
                $autoInvested = $this->autoInvestGold($character, (int) $m['amount']);
                (new CharacterModel())->update($character->id, ['gold' => (int) $character->gold + $m['amount'] - $autoInvested]);
                return '+' . $m['amount'] . ' золота ' . $coinIcon . $this->autoInvestNote($autoInvested);
            }

            if ($m['type'] === 'diamonds') {
                (new CharacterModel())->update($character->id, ['diamonds' => ((int) ($character->diamonds ?? 0)) + $m['amount']]);
                return '+' . $m['amount'] . ' изумрудов ' . $emeraldIcon;
            }

            if ($m['type'] === 'gold_item') {
                $autoInvested = $this->autoInvestGold($character, (int) $m['amount']);
                (new CharacterModel())->update($character->id, ['gold' => (int) $character->gold + $m['amount'] - $autoInvested]);
                $note = $this->autoInvestNote($autoInvested);
                // Предмет из награды выбирается из общего доступного пула по
                // таблице шансов серебряного сундука, а не по фиксированному ID.
                $item = $this->randomItemBySilverChest();
                if ($item) {
                    $instance = $this->giveItem($character->id, $item->id, (int) $character->level);
                    $lvl = (int) ($instance['item_level'] ?? 0);
                    $lvlLabel = $lvl > 0 ? ' (Ур. ' . $lvl . ')' : '';
                    return '+' . $m['amount'] . ' золота ' . $coinIcon . $note . ' + ' . $this->iconPrefix($item->emoji) . $item->name . $lvlLabel;
                }
                return '+' . $m['amount'] . ' золота ' . $coinIcon . $note;
            }
        }

        return '';
    }

    /** Короткая пометка автопилота в тексте награды: « (вклад: +12 золота)». */
    private function autoInvestNote(int $amount): string
    {
        if ($amount <= 0) {
            return '';
        }

        $coinIcon = '<img src="' . base_url('img/misc/coin.png') . '" class="w-4 h-4 inline-block align-text-bottom" alt="Золото">';

        return ' (вклад: +' . $amount . ' ' . $coinIcon . ')';
    }

    protected function progressTask($characterId, $type, int $amount = 1, ?int $monsterId = null)
    {
        $character = (new CharacterModel())->find($characterId);
        if (! $character) {
            return;
        }

        $this->assignTasks($character);

        $charTaskModel = new CharacterTaskModel();
        $amount        = max(1, $amount);

        foreach (self::TASK_PERIODS as $period) {
            $rows = $charTaskModel
                ->select('character_tasks.*')
                ->join('daily_tasks', 'daily_tasks.id = character_tasks.task_id')
                ->where('character_tasks.character_id', $characterId)
                ->where('character_tasks.period', $period)
                ->where('character_tasks.task_date', $this->periodKey($period))
                ->where('daily_tasks.type', $type)
                ->findAll();

            foreach ($rows as $row) {
                if ($row->claimed) {
                    continue;
                }
                // kill_monster: засчитываем только задания на конкретного монстра
                if ($type === 'kill_monster' && $monsterId === null) {
                    continue;
                }
                if ($type === 'kill_monster' && (int) ($row->target_monster_id ?? 0) !== $monsterId) {
                    continue;
                }
                $charTaskModel->update($row->id, ['progress' => (int) $row->progress + $amount]);
            }
        }
    }

    private function assignTasks($character): void
    {
        foreach (self::TASK_PERIODS as $period) {
            $this->assignPeriodTasks($character, $period);
        }
    }

    private function assignPeriodTasks($character, string $period): void
    {
        $key = $this->periodKey($period);
        $charTaskModel = new CharacterTaskModel();

        $has = $charTaskModel
            ->where('character_id', $character->id)
            ->where('period', $period)
            ->where('task_date', $key)
            ->countAllResults();

        if ($has > 0) {
            return;
        }

        $pool = (new DailyTaskModel())
            ->where('min_level <=', (int) $character->level)
            ->where('period', $period)
            ->findAll();

        if (empty($pool)) {
            return;
        }

        shuffle($pool);

        $limit   = self::TASK_LIMITS[$period] ?? 5;
        $chosen  = [];
        $usedSig = [];
        foreach ($pool as $task) {
            if (count($chosen) >= $limit) {
                break;
            }
            // Сигнатура: для kill_monster — type:target_monster_id, иначе — type.
            // В одном периоде не может быть двух заданий с одинаковой сигнатурой
            // (два win, два walk, два mine или охота на одного и того же монстра).
            $monsterId = $task->target_monster_id ?? null;
            $signature = $task->type . ':' . ($monsterId !== null ? (int) $monsterId : 0);
            if (isset($usedSig[$signature])) {
                continue;
            }
            $usedSig[$signature] = true;
            $chosen[] = $task;
        }

        foreach ($chosen as $task) {
            $charTaskModel->insert([
                'character_id'      => $character->id,
                'task_id'           => $task->id,
                'target_monster_id' => $task->target_monster_id ?? null,
                'progress'          => 0,
                'claimed'           => 0,
                'task_date'         => $key,
                'period'            => $period,
                'target'            => $this->scaleTaskTarget((int) $task->target, (int) $character->level),
                'reward_gold'       => $this->scaleTaskReward((int) $task->reward_gold, (int) $character->level),
                'reward_xp'         => $this->scaleTaskXp((int) $task->reward_xp, (int) $character->level),
            ]);
        }
    }

    private function scaleTaskTarget($base, $level): int
    {
        return (int) $base + (int) floor(((int) $level - 1) / 5);
    }

    // Подставляет фактический target вместо числа в названии/описании задания
    private function taskDisplayText(string $text, int $target): string
    {
        return preg_replace('/\d+/', (string) $target, $text, 1);
    }

    private function scaleTaskReward($base, $level): int
    {
        return (int) $base + ($level - 1) * 5;
    }

    private function scaleTaskXp($base, $level): int
    {
        return (int) $base + ($level - 1) * 3;
    }

    private function keyFieldFor($keyType): string
    {
        return $keyType . '_keys';
    }

    protected function logEvent($characterId, $type, $message, $rarity = null, $emoji = null): void
    {
        (new EventLogModel())->insert([
            'character_id' => $characterId,
            'type'         => $type,
            'message'      => mb_substr($message, 0, 255),
            'rarity'       => $rarity,
            'emoji'        => $emoji,
        ]);
    }

    /**
     * Префикс иконки для текстовых сообщений (toast/лента).
     * Путь к картинке в текст не подставляется — иконка рендерится отдельно.
     */
    protected function iconPrefix($emoji): string
    {
        $emoji = (string) $emoji;

        if ($emoji === '' || str_starts_with($emoji, '/')) {
            return '';
        }

        return $emoji . ' ';
    }

    private function consumeStep($character): void
    {
        (new CharacterModel())->update($character->id, [
            'energy'         => $character->energy - 1,
            'last_energy_at' => date('Y-m-d H:i:s'),
            'last_step_at'   => date('Y-m-d H:i:s'),
        ]);
    }

    private function randomFlavorText(): string
    {
        $row = (new FlavorTextModel())->orderBy('RAND()', '', false)->first();

        return $row ? $row->text : 'Ты прогулялся по округе, но ничего не нашёл.';
    }

    private function battleResponse($character, $monster): array
    {
        $location = $this->currentLocation($character);

        // Сбрасываем предыдущие активные бои персонажа, чтобы оставался один.
        db_connect()->table('battle_sessions')
            ->where('character_id', $character->id)
            ->where('status', 'active')
            ->update(['status' => 'fled']);

        $battleHash = hash('sha256', $character->id . '|' . $monster->id . '|' . microtime(true) . '|' . random_bytes(16));

        $sessionId = (new BattleSessionModel())->insert([
            'battle_hash'    => $battleHash,
            'character_id'   => (int) $character->id,
            'location_id'    => (int) ($location->id ?? 1),
            'monster_id'     => (int) $monster->id,
            'monster_name'   => $monster->name,
            'monster_emoji'  => $monster->emoji,
            'monster_level'  => (int) $monster->level,
            'monster_hp'     => (int) $monster->hp,
            'monster_max_hp' => (int) $monster->hp,
            'monster_attack' => (int) $monster->attack,
            'monster_defense'=> (int) $monster->defense,
            'status'         => 'active',
            'created_at'     => date('Y-m-d H:i:s'),
        ]);

        return [
            'success'    => true,
            'type'       => 'monster',
            'message'    => "Ты наткнулся на {$monster->name}!",
            'battle_url'  => site_url('battle/' . $battleHash),
            'battle_hash' => $battleHash,
            'battle'     => [
                'monster_id' => (int) $monster->id,
                'name'       => $monster->name,
                'emoji'      => $monster->emoji,
                'level'      => (int) $monster->level,
                'hp'         => (int) $monster->hp,
                'monster_hp' => (int) $monster->hp,
            ],
            'state'      => $this->characterState($character),
        ];
    }

    private function walkEvent($character): array
    {
        $location = $this->currentLocation($character);
        $chanceText     = (int) ($location->chance_text ?? 80);
        $chanceItem     = (int) ($location->chance_item ?? 10);
        $chanceMonster  = (int) ($location->chance_monster ?? 10);
        $chanceMaterial = (int) ($location->chance_material ?? 0);

        // Итоговые баффы Путешествия (снаряжение + Приют): применяются реально
        // при ролле редкости находки и внутри событий (золото/опыт боя).
        $bonuses = $this->travelBonuses($character);

        // Нормализуем веса на случай расхождения в сумме
        $totalWeight = max(1, $chanceText + $chanceItem + $chanceMonster + $chanceMaterial);
        $roll        = random_int(1, $totalWeight);

        if ($roll <= $chanceText) {
            $text = $this->randomFlavorText();
            $this->logEvent($character->id, 'walk', $text);
            return ['success' => true, 'type' => 'text', 'message' => $text, 'state' => $this->characterState($character)];
        }

        // Предмет. Редчайшие предметы имеют отдельный шанс внутри дропа,
        // шанс редкости из баффов расширяет порог мифического/древнего дропа.
        if ($roll <= $chanceText + $chanceItem) {
            $items = (new ItemModel())->whereNotIn('type', ['pet', 'pickaxe', 'material', 'ore'])->findAll();
            $rarityBonus = max(0, (int) ($bonuses['rarity'] ?? 0));
            $mythicEdge  = 4 + (int) round(4 * $rarityBonus / 15);
            $ancientEdge = 1 + (int) round(1 * $rarityBonus / 15);
            $rareRoll = random_int(1, 10000);
            $rareRarity = $rareRoll <= $ancientEdge ? 'ancient' : ($rareRoll <= $mythicEdge ? 'mythic' : null);
            if ($rareRarity !== null) {
                $rareItems = array_values(array_filter($items, static fn ($candidate) => $candidate->rarity === $rareRarity));
            }
            $item = ! empty($rareItems ?? [])
                ? $rareItems[array_rand($rareItems)]
                : $items[array_rand($items)];
            $instance = $this->giveItem($character->id, $item->id, (int) $character->level);
            $this->progressTask($character->id, 'item');
            $this->logEvent($character->id, 'item', $item->name, $item->rarity, $item->emoji);

            return [
                'success' => true,
                'type'    => 'item',
                'message' => "Ты нашёл предмет: {$item->name}!",
                'rarity'  => $item->rarity,
                'emoji'   => $item->emoji,
                'item_level'   => $instance['item_level'] ?? 0,
                'rolled_value' => $instance['rolled_value'] ?? (int) $item->value,
                'state'   => $this->characterState($character),
            ];
        }

        // Монстр, затем руда (последний интервал розыгрыша).
        if ($roll <= $chanceText + $chanceItem + $chanceMonster) {
            return $this->battleResponse($character, $this->spawnMonster($character->level));
        }
        if ($chanceMaterial > 0) {
            // Двухэтапный ролл руды: внешний шанс + взвешенная редкость (7 тиров).
            $findChance = (int) round($chanceMaterial / max(1, $totalWeight) * 100);
            $ore        = LootGenerator::rollWalkOreDrop((int) $character->level, $findChance);
            if ($ore !== null && $ore['item_id'] > 0) {
                $this->giveItem($character->id, $ore['item_id'], (int) $character->level);
                $this->progressTask($character->id, 'item');
                $this->logEvent($character->id, 'item', $ore['name'], $ore['rarity'], $ore['emoji']);

                return [
                    'success' => true,
                    'type'    => 'ore',
                    'message' => "Ты нашёл руду: {$ore['name']}!",
                    'rarity'  => $ore['rarity'],
                    'emoji'   => $ore['emoji'],
                    'ore_name'   => $ore['name'],
                    'ore_image'  => $ore['emoji'],
                    'ore_rarity' => $ore['rarity'],
                    'ore_level'  => $ore['item_level'],
                    'state'   => $this->characterState($character),
                ];
            }

            return $this->materialEvent($character);
        }

        // Текст (оставшаяся вероятность)
        $text = $this->randomFlavorText();
        $this->logEvent($character->id, 'walk', $text);

        return [
            'success' => true,
            'type'    => 'text',
            'message' => $text,
            'state'   => $this->characterState($character),
        ];
    }

    private function rollRarity($chest): string
    {
        $rates = [
            'common'    => (float) $chest->common_rate,
            'uncommon'  => (float) $chest->uncommon_rate,
            'rare'      => (float) $chest->rare_rate,
            'elite'     => (float) $chest->elite_rate,
            'epic'      => (float) $chest->epic_rate,
            'legendary' => (float) $chest->legendary_rate,
            'celestial' => (float) $chest->celestial_rate,
            'exotic'    => (float) $chest->exotic_rate,
            'mythic'    => (float) $chest->mythic_rate,
            'ancient'   => (float) $chest->ancient_rate,
        ];

        $roll = mt_rand(0, 9999) / 100;
        $cum  = 0.0;

        foreach ($rates as $rarity => $rate) {
            $cum += $rate;
            if ($roll < $cum) {
                return $rarity;
            }
        }

        return 'common';
    }

    private function randomItemByRarity($rarity)
    {
        $items = (new ItemModel())
            ->where('rarity', $rarity)
            ->where('type !=', 'pet')
            ->whereNotIn('type', ['material', 'ore', 'pickaxe', 'tool'])
            ->findAll();

        if (empty($items)) {
            $items = (new ItemModel())
                ->where('rarity', 'common')
                ->where('type !=', 'pet')
                ->whereNotIn('type', ['material', 'ore', 'pickaxe', 'tool'])
                ->findAll();
        }

        return $items ? $items[array_rand($items)] : null;
    }

    /**
     * Выбирает предмет с теми же весами редкостей, что и серебряный сундук.
     * Питомцы намеренно исключены: они не выпадают из прогулок и сундуков.
     */
    private function randomItemBySilverChest()
    {
        $rates = [
            'common' => 0, 'uncommon' => 40, 'rare' => 32, 'elite' => 16,
            'epic' => 8, 'legendary' => 3, 'celestial' => 0.8, 'exotic' => 0.2,
        ];
        $roll = mt_rand(0, 9999) / 100;
        $cum = 0.0;

        foreach ($rates as $rarity => $rate) {
            $cum += $rate;
            if ($roll < $cum) {
                return $this->randomItemByRarity($rarity);
            }
        }

        return $this->randomItemByRarity('uncommon');
    }
}
