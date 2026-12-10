<?php

declare(strict_types=1);

namespace App\Services\Ops;

use App\Enums\OpsStatus;

final readonly class CheckResult
{
    public function __construct(
        public string $name,
        public OpsStatus $status,
        public string $message,
        public ?float $value = null,
    ) {}

    /**
     * @return array{name: string, status: string, message: string, value?: float}
     */
    public function toArray(): array
    {
        $result = [
            'name' => $this->name,
            'status' => $this->status->value,
            'message' => $this->message,
        ];

        if ($this->value !== null) {
            $result['value'] = $this->value;
        }

        return $result;
    }
}
