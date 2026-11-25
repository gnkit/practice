<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Auth\AccountInvitationService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

class IssueInvitationCommand extends Command
{
    protected $signature = 'practice:invite
        {iin : 12-digit IIN}
        {--days=14 : Code lifetime in days}
        {--code : Force a six-digit staff code even when an email exists}';

    protected $description = 'Issue a one-time activation code or email link for a pending user';

    public function handle(AccountInvitationService $service): int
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

        $result = $service->issue(
            $user,
            null,
            max(1, (int) $this->option('days')),
            'invitation.issued',
            (bool) $this->option('code'),
        );

        /** @var Carbon|null $expiresAt */
        $expiresAt = $result['invitation']->expires_at;

        $this->info('Invitation created.');
        $this->line('IIN: '.$iin);
        $this->line('Expires: '.($expiresAt?->format('Y-m-d H:i:s') ?? ''));

        if ($result['code'] !== null) {
            $this->line('Code: '.$result['code']);
            $this->warn('The code is shown only once. Deliver it to the user, never to a student.');
        } else {
            $this->info('A password link was sent to '.$user->email.'.');
        }

        return self::SUCCESS;
    }
}
