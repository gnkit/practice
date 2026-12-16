<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\PracticeType;
use Illuminate\Database\Seeder;

class PracticeTypeSeeder extends Seeder
{
    public function run(): void
    {
        $types = [
            ['code' => 'study', 'name_ru' => 'Учебная', 'name_kk' => 'Оқу', 'name_en' => 'Study'],
            [
                'code' => 'study_psych_ped',
                'name_ru' => 'Учебная (психолого-педагогическая)',
                'name_kk' => 'Оқу (психологиялық-педагогикалық)',
                'name_en' => 'Study (psychological and pedagogical)',
            ],
            [
                'code' => 'production',
                'name_ru' => 'Производственная',
                'name_kk' => 'Өндірістік',
                'name_en' => 'Production',
            ],
            [
                'code' => 'pedagogical',
                'name_ru' => 'Педагогическая',
                'name_kk' => 'Педагогикалық',
                'name_en' => 'Pedagogical',
            ],
            [
                'code' => 'diploma',
                'name_ru' => 'Дипломная (преддипломная)',
                'name_kk' => 'Дипломалды',
                'name_en' => 'Diploma (pre-diploma)',
            ],
        ];

        foreach ($types as $type) {
            PracticeType::query()->firstOrCreate(
                ['code' => $type['code']],
                [
                    'name_ru' => $type['name_ru'],
                    'name_kk' => $type['name_kk'],
                    'name_en' => $type['name_en'],
                ],
            );
        }
    }
}
