<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Console\Command;

/** The only way to become an administrator: run on a machine you control. There is no HTTP route for it. */
class MakeAdmin extends Command
{
    protected $signature = 'nexora:make-admin {discord_username : Discord username of a user who has signed in once} {--revoke : Remove admin rights instead of granting them}';

    protected $description = 'Grant or revoke the administrator role';

    public function handle(): int
    {
        $name = (string) $this->argument('discord_username');
        $user = User::query()->whereRaw('lower(discord_username) = ?', [mb_strtolower($name)])->first();

        if (! $user) {
            $this->error("No NEXORA user has the Discord username '{$name}'. They must sign in to the site once first.");

            return self::FAILURE;
        }

        $revoke = (bool) $this->option('revoke');
        $user->forceFill(['role' => $revoke ? 'player' : 'admin'])->save();

        AuditLog::record(null, $revoke ? 'admin.revoked' : 'admin.granted', 'user', $user->id, ['discord_username' => $user->discord_username]);

        $this->info($revoke ? "{$user->discord_username} is no longer an administrator." : "{$user->discord_username} is now an administrator.");

        return self::SUCCESS;
    }
}
