<?php

namespace App\Database\Seeds;

use App\Libraries\Cosmetics;
use CodeIgniter\Database\Seeder;

/**
 * Идемпотентный сид каталога косметики профиля (фоны и аватары).
 *
 * Общеколлекционные шаблоны (`character_id = NULL`) вставляются по паре
 * `type + code`; существующие строки только обновляют метаданные
 * (`name/rarity/image_path/value`) и сохраняют `id`, поэтому будущая страница
 * «Коллекции» и разблокировки персонажей не теряют ссылок.
 * Удаления записей, TRUNCATE и emptyTable здесь нет.
 */
class CharacterCosmeticSeeder extends Seeder
{
    public function run(): void
    {
        $model = new \App\Models\CharacterCosmeticModel();

        foreach (Cosmetics::CATALOG as $code => $row) {
            [$type, $name, $rarity, $path, $value, $isDefault] = Cosmetics::meta($code);

            $existing = $model
                ->where('character_id', null)
                ->where('type', $type)
                ->where('code', $code)
                ->first();

            $data = [
                'name'       => $name,
                'rarity'     => $rarity,
                'image_path' => $path,
                'value'      => (int) $value,
                'is_default' => (int) $isDefault,
            ];

            if ($existing) {
                $model->update($existing->id, $data);
                continue;
            }

            $model->insert($data + [
                'character_id' => null,
                'type'         => $type,
                'code'         => $code,
                'unlocked_at'  => date('Y-m-d H:i:s'),
                'created_at'   => date('Y-m-d H:i:s'),
            ]);
        }

        echo "CharacterCosmeticSeeder: каталог актуален (" . count(Cosmetics::CATALOG) . " записей).\n";
    }
}
