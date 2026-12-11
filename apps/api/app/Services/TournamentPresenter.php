<?php

namespace App\Services;

use App\Models\Duo;
use App\Models\DuoMember;
use App\Models\EventRegistration;
use App\Models\GameLobby;
use App\Models\LobbyParticipant;
use App\Models\Tournament;
use App\Models\TournamentRound;
use App\Models\User;
use App\Support\Tft\TftRules;
use Illuminate\Support\Collection;

/**
 * Builds the JSON for tournaments. Two audiences:
 *  - organizer view: ids, Discord names, in-game names, results of draft rounds;
 *  - public view: public profile fields only, no ids, and a round's results only once it is PUBLISHED.
 */
class TournamentPresenter
{
    public function __construct(private TournamentService $service) {}

    public function admin(Tournament $t): array
    {
        [$users, $duos] = $this->context($t);

        $data = ['id' => $t->id, 'event_id' => $t->event_id] + $this->summary($t) + [
            'rounds' => $this->rounds($t, true, $users, $duos),
            'checked_in_count' => EventRegistration::query()->where('event_id', $t->event_id)->where('status', 'checked_in')->count(),
        ];

        if ($t->isDoubleUp()) {
            $data['duos'] = $duos->map(fn (Duo $d) => $this->entrant($t, $d->id, true, $users, $duos))->values()->all();

            $taken = DuoMember::query()->where('tournament_id', $t->id)->pluck('user_id');
            $loose = EventRegistration::query()->where('event_id', $t->event_id)->where('status', 'checked_in')
                ->whereNotIn('user_id', $taken)->pluck('user_id');
            $data['unpaired'] = User::query()->with(['playerProfile', 'gameAccounts'])->whereIn('id', $loose)->get()
                ->map(fn (User $u) => $this->player($u, true))->values()->all();
        }

        return $data;
    }

    public function publicView(Tournament $t): array
    {
        [$users, $duos] = $this->context($t);

        return $this->summary($t) + ['rounds' => $this->rounds($t, false, $users, $duos)];
    }

    public function standings(Tournament $t): array
    {
        [$users, $duos] = $this->context($t);

        $entries = array_map(function (array $row) use ($t, $users, $duos) {
            ksort($row['results']);
            $results = [];
            foreach ($row['results'] as $round => $r) {
                $results[] = ['round' => $round, 'placement' => $r['placement'], 'points' => $r['points'], 'outcome' => $r['outcome']];
            }

            return [
                'rank' => $row['rank'],
                'entrant' => $this->entrant($t, $row['id'], false, $users, $duos),
                'points' => $row['points'],
                'firsts' => $row['firsts'],
                'seconds' => $row['seconds'],
                'results' => $results,
            ];
        }, $this->service->standings($t));

        return $this->summary($t) + ['entries' => $entries];
    }

    /** Registered and checked-in players an organizer can add to a lobby or a duo. */
    public function eligible(Tournament $t): array
    {
        return EventRegistration::query()->where('event_id', $t->event_id)->whereIn('status', ['registered', 'checked_in'])
            ->with(['user.playerProfile', 'user.gameAccounts'])->orderBy('queued_at')->orderBy('id')->get()
            ->map(fn (EventRegistration $r) => $this->player($r->user, true) + ['status' => $r->status])->values()->all();
    }

    // ------------------------------------------------------------------

    private function summary(Tournament $t): array
    {
        return [
            'format' => $t->format,
            'status' => $t->status,
            'rules' => $t->rules,
            'lobby_max' => $t->lobbyMax(),
            'lobby_min' => TftRules::lobbyMin($t->format),
            'rounds_total' => $t->rules['rounds'],
            'rounds_published' => TournamentRound::query()->where('tournament_id', $t->id)->where('status', 'published')->count(),
        ];
    }

    /** @return array{0: Collection<int, User>, 1: Collection<int, Duo>} */
    private function context(Tournament $t): array
    {
        $roundIds = TournamentRound::query()->where('tournament_id', $t->id)->pluck('id');
        $userIds = LobbyParticipant::query()->whereIn('round_id', $roundIds)->whereNotNull('user_id')->pluck('user_id')
            ->merge(DuoMember::query()->where('tournament_id', $t->id)->pluck('user_id'))->unique()->values();

        return [
            User::query()->with(['playerProfile', 'gameAccounts'])->whereIn('id', $userIds)->get()->keyBy('id'),
            Duo::query()->where('tournament_id', $t->id)->with('members')->get()->keyBy('id'),
        ];
    }

    private function player(?User $user, bool $admin): array
    {
        $profile = $user?->playerProfile;
        $base = [
            'username' => $profile?->username,
            'display_name' => $profile?->display_name ?? 'Unknown player',
            'avatar_url' => $profile?->avatar_url,
        ];

        if (! $admin) {
            return $base;
        }

        return $base + [
            'user_id' => $user?->id,
            'discord_username' => $user?->discord_username,
            'game_account' => $user?->gameAccounts->firstWhere('game', 'tft')?->account_name,
        ];
    }

    private function entrant(Tournament $t, int $id, bool $admin, Collection $users, Collection $duos): array
    {
        if (! $t->isDoubleUp()) {
            $player = $this->player($users->get($id), $admin);

            return ['type' => 'player', 'key' => $player['username'] ?? "player-{$id}"] + $player;
        }

        $duo = $duos->get($id);
        $entrant = [
            'type' => 'duo',
            'key' => "duo-{$id}",
            'name' => $duo?->name,
            'members' => $duo ? $duo->members->map(fn (DuoMember $m) => $this->player($users->get($m->user_id), $admin))->values()->all() : [],
        ];

        return $admin ? $entrant + ['duo_id' => $id] : $entrant;
    }

    private function rounds(Tournament $t, bool $admin, Collection $users, Collection $duos): array
    {
        $rounds = TournamentRound::query()->where('tournament_id', $t->id)->orderBy('number')->get();
        $roundIds = $rounds->pluck('id');
        $lobbies = GameLobby::query()->whereIn('round_id', $roundIds)->orderBy('number')->get()->groupBy('round_id');
        $participants = LobbyParticipant::query()->whereIn('round_id', $roundIds)
            ->orderByRaw('placement IS NULL')->orderBy('placement')->orderBy('id')->get()->groupBy('lobby_id');
        $column = $t->entrantColumn();
        $min = TftRules::lobbyMin($t->format);

        return $rounds->map(function (TournamentRound $round) use ($admin, $lobbies, $participants, $column, $min, $t, $users, $duos) {
            $showResults = $admin || $round->isPublished();

            $lobbyList = ($lobbies->get($round->id) ?? collect())->map(function (GameLobby $lobby) use ($admin, $participants, $column, $min, $t, $users, $duos, $showResults) {
                $list = $participants->get($lobby->id) ?? collect();

                $rows = $list->map(function (LobbyParticipant $p) use ($admin, $column, $t, $users, $duos, $showResults) {
                    $row = ['entrant' => $this->entrant($t, (int) $p->{$column}, $admin, $users, $duos)];
                    if ($admin) {
                        $row['id'] = $p->id;
                    }

                    return $row + [
                        'outcome' => $showResults ? $p->outcome : null,
                        'placement' => $showResults ? $p->placement : null,
                        'points' => $showResults ? $p->points : null,
                    ];
                })->values()->all();

                $out = ['number' => $lobby->number, 'participants' => $rows];

                return $admin ? ['id' => $lobby->id, 'undersized' => $list->count() < $min] + $out : $out;
            })->values()->all();

            $out = ['number' => $round->number, 'status' => $round->status, 'published_at' => $round->published_at?->toIso8601String(), 'lobbies' => $lobbyList];

            return $admin ? ['id' => $round->id] + $out : $out;
        })->values()->all();
    }
}
