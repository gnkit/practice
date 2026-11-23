<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\User;
use App\Models\UserInvitation;
use App\Support\Settings\Settings;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

class IssueInvitationCommand extends Command
{
    protected $signature = 'practice:invite
        {iin : 12-digit IIN}
        {--channel=staff_code : staff_code, whatsapp or telegram}
        {--destination= : Phone, Telegram username or recipient note}
        {--days= : Code lifetime in days (default from settings)}';

    protected $description = 'Issue a one-time activation code for a pending user';

    public function handle(): int
    {
        $iin = (string) $this->argument('iin');

        /** @var User|null $user */
        $user = User::query()->where('iin', $iin)->first();

        if ($user === null) {
            $this->error('User not found. Create the user first.');

            return self::FAILURE;
        }

        if ($user->status === 'active') {
            $this->error('User is already active.');

            return self::FAILURE;
        }

        $code = (string) random_int(100000, 999999);
        $configured = Settings::int('auth.activation_code_ttl_days', 14);
        $days = max(1, (int) ($this->option('days') ?: $configured));

        $invitation = UserInvitation::query()->create([
            'user_id' => $user->id,
            'channel' => (string) $this->option('channel'),
            'destination' => (string) $this->option('destination') ?: null,
            'token_hash' => hash('sha256', $code),
            'expires_at' => now()->addDays($days),
            'sent_at' => now(),
        ]);

        /** @var Carbon|null $expiresAt */
        $expiresAt = $invitation->expires_at;

        $this->info('Invitation created.');
        $this->line('IIN: '.$iin);
        $this->line('Code: '.$code);
        $this->line('Expires: '.($expiresAt?->format('Y-m-d H:i:s') ?? ''));
        $this->warn('The code is shown only once. Deliver it to the user, never to a student.');

        return self::SUCCESS;
    }
}
