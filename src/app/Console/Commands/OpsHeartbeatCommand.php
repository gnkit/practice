<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Ops\Heartbeat;
use Illuminate\Console\Command;

final class OpsHeartbeatCommand extends Command
{
    /** @var string */
    protected $signature = 'ops:heartbeat {name=scheduler : Heartbeat name}';

    /** @var string */
    protected $description = 'Write an operations heartbeat for the scheduler or a worker';

    public function handle(Heartbeat $heartbeat): int
    {
        $heartbeat->touch((string) $this->argument('name'));

        return self::SUCCESS;
    }
}
