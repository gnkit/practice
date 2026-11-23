<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Setting;
use App\Support\Settings\Settings;
use Illuminate\Database\Seeder;

class SettingsSeeder extends Seeder
{
    public function run(): void
    {
        foreach (Settings::definitions() as $key => $definition) {
            // Do not overwrite a value an administrator already changed.
            Setting::query()->firstOrCreate(
                ['key' => $key],
                ['value' => $this->stringify($definition['default'])],
            );
        }

        Settings::flush();
    }

    private function stringify(mixed $value): string
    {
        return match (true) {
            is_bool($value) => $value ? '1' : '0',
            is_array($value) => (string) json_encode($value, JSON_UNESCAPED_UNICODE),
            $value === null => '',
            default => (string) $value,
        };
    }
}
