<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Exceptions\MailUnavailableException;
use App\Models\User;
use App\Services\Auth\AccountInvitationService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

class IssueInvitationCommand extends Command
{
    protected $signature = 'practice:invite
        {iin : 12-digit IIN}
        {--days=14 : Link lifetime in days}';

    protected $description = 'Send a one-time password link to a user with an email';

    public function handle(AccountInvitationService $service): int
    {
        $iin = (string) $this->argument('iin');

        /** @var User|null $user */
        $user = User::query()->where('iin', $iin)->first();

        if ($user === null) {
            $this->error('User not found. Create the user first.');

            return self::FAILURE;
        }

        try {
            $result = $service->issue(
                $user,
                null,
                max(1, (int) $this->option('days')),
                'invitation.issued',
            );
        } catch (MailUnavailableException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        /** @var Carbon|null $expiresAt */
        $expiresAt = $result['invitation']->expires_at;

        $this->info('Invitation created.');
        $this->line('IIN: '.$iin);
        $this->line('Expires: '.($expiresAt?->format('Y-m-d H:i:s') ?? ''));
        $this->info('A password link was sent to '.$user->email.'.');

        return self::SUCCESS;
    }
}
