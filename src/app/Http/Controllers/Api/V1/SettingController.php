<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\UpdateSettingsRequest;
use App\Models\Setting;
use App\Services\AuditLogger;
use App\Support\Settings\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

class SettingController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $canView = $request->user()?->can('settings.view') ?? false;
        abort_unless($canView, Response::HTTP_FORBIDDEN);

        return response()->json(['data' => $this->payload()]);
    }

    public function update(
        UpdateSettingsRequest $request,
        AuditLogger $audit,
    ): JsonResponse {
        /** @var array<string, mixed> $input */
        $input = $request->input('settings', []);
        $values = array_intersect_key($input, Settings::definitions());

        if ($values === []) {
            throw ValidationException::withMessages([
                'settings' => 'Нет известных настроек для сохранения.',
            ]);
        }

        $before = [];

        foreach (array_keys($values) as $key) {
            $before[$key] = Settings::get($key);
        }

        foreach ($values as $key => $value) {
            Settings::set($key, $value);
        }

        $audit->record($request->user(), 'settings.updated', Setting::class, null, $before, $values);

        return response()->json(['data' => $this->payload()]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function payload(): array
    {
        /** @var array<string, array{label: string, settings: array<string, array<string, mixed>>}> $groups */
        $groups = config('settings.groups', []);
        $payload = [];

        foreach ($groups as $groupKey => $group) {
            $settings = [];

            foreach ($group['settings'] as $key => $definition) {
                $settings[] = [
                    'key' => (string) $key,
                    'label' => (string) $definition['label'],
                    'hint' => $definition['hint'] ?? null,
                    'type' => (string) $definition['type'],
                    'value' => Settings::get((string) $key),
                ];
            }

            $payload[] = [
                'key' => (string) $groupKey,
                'label' => (string) $group['label'],
                'settings' => $settings,
            ];
        }

        return $payload;
    }
}
