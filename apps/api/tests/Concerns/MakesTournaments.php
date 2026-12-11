<?php

namespace Tests\Concerns;

use App\Models\Duo;
use App\Models\Event;
use App\Models\EventRegistration;
use App\Models\GameLobby;
use App\Models\LobbyParticipant;
use App\Models\Tournament;
use App\Models\TournamentRound;
use App\Models\User;
use App\Services\TournamentService;

trait MakesTournaments
{
    protected function tftEvent(string $mode = 'solo', array $override = []): Event
    {
        return Event::factory()->create(['game' => 'tft', 'mode' => $mode, 'capacity' => 64] + $override);
    }

    /** @return list<User> players with a linked TFT account and a registration in the given status */
    protected function crowd(Event $event, int $count, string $prefix = 'pl', string $status = 'checked_in'): array
    {
        $users = [];
        for ($i = 1; $i <= $count; $i++) {
            $user = $this->makePlayer($prefix.$i, 'tft');
            EventRegistration::factory()->create(['event_id' => $event->id, 'user_id' => $user->id, 'status' => $status]);
            $users[] = $user;
        }

        return $users;
    }

    protected function base(Event $event): string
    {
        return "/api/admin/events/{$event->id}/tournament";
    }

    /** A tournament, its first round (seed 1) and the first lobby, created directly through the service (no HTTP, no login state). */
    protected function fixture(string $mode = 'solo', int $players = 8, string $tag = 'a'): array
    {
        $admin = $this->makeAdmin("adm{$tag}");   // $tag keeps usernames unique when a test builds two fixtures
        $event = $this->tftEvent($mode);
        $this->crowd($event, $players, "f{$tag}");
        $service = app(TournamentService::class);
        $tournament = $service->create($event, [], $admin);

        if ($mode === 'double_up') {
            $service->autoPairDuos($tournament, $admin, 1);
        }

        $round = $service->generateRound($tournament, $admin, 1);
        $lobby = GameLobby::query()->where('round_id', $round->id)->orderBy('number')->first();
        $participant = LobbyParticipant::query()->where('lobby_id', $lobby->id)->orderBy('id')->first();

        $duo = $mode === 'double_up' ? Duo::query()->where('tournament_id', $tournament->id)->orderBy('id')->first() : null;

        return compact('admin', 'event', 'tournament', 'round', 'lobby', 'participant', 'duo');
    }
}
