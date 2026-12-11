<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Duo;
use App\Models\DuoMember;
use App\Models\Event;
use App\Models\EventRegistration;
use App\Models\GameLobby;
use App\Models\LobbyParticipant;
use App\Models\Tournament;
use App\Models\TournamentRound;
use App\Models\User;
use App\Support\RuleViolation;
use App\Support\Tft\DuoPairing;
use App\Support\Tft\TftRules;
use App\Support\Tft\TftScoring;
use App\Support\Tft\TftSeeding;
use App\Support\Tft\TftStandings;
use Illuminate\Support\Facades\DB;

/**
 * Teamfight Tactics tournaments. The pure rules (scoring, seeding, standings, pairing) live in App\Support\Tft;
 * this class applies them to the database. Every method that writes runs in one transaction that first locks the
 * tournament row, so two organizers can never interleave changes.
 *
 * Note for PostgreSQL: never run an aggregate (count/max) on a relation that has an orderBy; query the model directly.
 */
class TournamentService
{
    // ------------------------------------------------------------------ setup

    public function create(Event $event, array $input, User $admin): Tournament
    {
        return DB::transaction(function () use ($event, $input, $admin) {
            $locked = Event::query()->whereKey($event->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->game !== 'tft') {
                throw new RuleViolation(422, 'Tournaments for this game are not available yet.');
            }
            if ($locked->status !== 'published') {
                throw new RuleViolation(422, 'Publish the event before setting up its tournament.');
            }
            if (Tournament::query()->where('event_id', $locked->id)->exists()) {
                throw new RuleViolation(409, 'This event already has a tournament.');
            }

            $format = TftRules::formatForMode($locked->mode);

            $tournament = new Tournament();
            $tournament->event_id = $locked->id;
            $tournament->format = $format;
            $tournament->status = 'setup';
            $tournament->rules = TftRules::normalize($format, $input);
            $tournament->save();

            AuditLog::record($admin, 'tournament.created', 'tournament', $tournament->id, [
                'event_id' => $locked->id, 'format' => $format, 'rules' => $tournament->rules,
            ]);

            return $tournament;
        });
    }

    public function updateRules(Tournament $tournament, array $input, User $admin): Tournament
    {
        return DB::transaction(function () use ($tournament, $input, $admin) {
            $t = $this->lock($tournament);
            $this->assertNoRounds($t, 'Rules are locked once the first round has been generated.');

            $merged = array_merge($t->rules, array_intersect_key($input, ['rounds' => 1, 'points' => 1]));
            $t->rules = TftRules::normalize($t->format, $merged);
            $t->save();

            AuditLog::record($admin, 'tournament.rules_updated', 'tournament', $t->id, ['rules' => $t->rules]);

            return $t;
        });
    }

    public function destroy(Tournament $tournament, User $admin): void
    {
        DB::transaction(function () use ($tournament, $admin) {
            $t = $this->lock($tournament);
            $this->assertNoRounds($t, 'A tournament with rounds cannot be deleted.');

            AuditLog::record($admin, 'tournament.deleted', 'tournament', $t->id, ['event_id' => $t->event_id]);
            $t->delete();
        });
    }

    // ------------------------------------------------------------------ duos (Double Up)

    /** @param list<int> $userIds */
    public function createDuo(Tournament $tournament, array $userIds, ?string $name, User $admin): Duo
    {
        return DB::transaction(function () use ($tournament, $userIds, $name, $admin) {
            $t = $this->lock($tournament);
            $this->assertDoubleUp($t);
            $this->assertNoRounds($t, 'Duos are locked once the first round has been generated.');

            $ids = array_values(array_unique(array_map('intval', $userIds)));
            if (count($ids) !== 2) {
                throw new RuleViolation(422, 'A duo is exactly two different players.');
            }
            $registered = EventRegistration::query()->where('event_id', $t->event_id)
                ->whereIn('user_id', $ids)->whereIn('status', ['registered', 'checked_in'])->count();
            if ($registered !== 2) {
                throw new RuleViolation(422, 'Both players must be registered for this event.');
            }
            if (DuoMember::query()->where('tournament_id', $t->id)->whereIn('user_id', $ids)->exists()) {
                throw new RuleViolation(422, 'One of these players is already in a duo.');
            }

            $duo = $this->makeDuo($t, $ids, $name);
            AuditLog::record($admin, 'duo.created', 'duo', $duo->id, ['tournament_id' => $t->id, 'user_ids' => $ids]);

            return $duo->load('members');
        });
    }

    /** Pairs every checked-in player who has no duo yet. With an odd number one player is left out (never a trio). */
    public function autoPairDuos(Tournament $tournament, User $admin, ?int $seed = null): array
    {
        return DB::transaction(function () use ($tournament, $admin, $seed) {
            $t = $this->lock($tournament);
            $this->assertDoubleUp($t);
            $this->assertNoRounds($t, 'Duos are locked once the first round has been generated.');

            $taken = DuoMember::query()->where('tournament_id', $t->id)->pluck('user_id')->all();
            $pool = EventRegistration::query()->where('event_id', $t->event_id)->where('status', 'checked_in')
                ->whereNotIn('user_id', $taken)->orderBy('user_id')->pluck('user_id')->map(fn ($id) => (int) $id)->all();

            $paired = DuoPairing::pair($pool, $seed ?? random_int(1, 2147483647));
            foreach ($paired['pairs'] as $pair) {
                $this->makeDuo($t, $pair, null);
            }

            AuditLog::record($admin, 'duo.auto_paired', 'tournament', $t->id, array_filter([
                'created' => count($paired['pairs']), 'left_over_user_id' => $paired['left_over'],
            ]));

            return ['created' => count($paired['pairs']), 'left_over_user_id' => $paired['left_over']];
        });
    }

    public function dissolveDuo(Tournament $tournament, Duo $duo, User $admin): void
    {
        DB::transaction(function () use ($tournament, $duo, $admin) {
            $t = $this->lock($tournament);
            $this->assertDoubleUp($t);
            $this->assertNoRounds($t, 'Duos are locked once the first round has been generated.');
            $this->assertOwns($duo->tournament_id === $t->id);

            AuditLog::record($admin, 'duo.dissolved', 'duo', $duo->id, ['tournament_id' => $t->id]);
            $duo->delete();
        });
    }

    // ------------------------------------------------------------------ rounds

    /** Round 1 is a random draw of the checked-in players (or the duos). Later rounds are seeded from the standings, snake order. */
    public function generateRound(Tournament $tournament, User $admin, ?int $seed = null): TournamentRound
    {
        return DB::transaction(function () use ($tournament, $admin, $seed) {
            $t = $this->lock($tournament);
            $rules = $t->rules;
            $max = $t->lobbyMax();

            $roundCount = TournamentRound::query()->where('tournament_id', $t->id)->count();
            if ($roundCount >= $rules['rounds']) {
                throw new RuleViolation(422, 'Every round for this tournament has already been generated.');
            }

            $last = $roundCount > 0 ? TournamentRound::query()->where('tournament_id', $t->id)->orderByDesc('number')->first() : null;
            if ($last && $last->status !== 'published') {
                throw new RuleViolation(422, 'Publish the current round before generating the next one.');
            }

            $entrants = $last ? $this->rankedEntrantsForNextRound($t, $last) : $this->firstRoundEntrants($t);
            if (count($entrants) < 2) {
                throw new RuleViolation(422, $t->isDoubleUp() ? 'At least two complete duos are needed.' : 'At least two checked-in players are needed.');
            }

            $lobbies = $last ? TftSeeding::snake($entrants, $max) : TftSeeding::random($entrants, $max, $seed ?? random_int(1, 2147483647));

            $round = new TournamentRound();
            $round->tournament_id = $t->id;
            $round->number = ($last?->number ?? 0) + 1;
            $round->status = 'draft';
            $round->save();

            $column = $t->entrantColumn();
            foreach ($lobbies as $i => $ids) {
                $lobby = new GameLobby();
                $lobby->round_id = $round->id;
                $lobby->number = $i + 1;
                $lobby->save();

                foreach ($ids as $id) {
                    $this->placeEntrant($lobby, $column, $id);
                }
            }

            if ($t->status === 'setup') {
                $t->status = 'running';
                $t->save();
            }

            AuditLog::record($admin, 'round.generated', 'tournament_round', $round->id, [
                'tournament_id' => $t->id, 'number' => $round->number, 'entrants' => count($entrants), 'lobbies' => count($lobbies),
            ]);

            return $round;
        });
    }

    /** Throw away a draft round that has no results yet (for example to re-draw round 1). */
    public function deleteDraftRound(Tournament $tournament, TournamentRound $round, User $admin): void
    {
        DB::transaction(function () use ($tournament, $round, $admin) {
            $t = $this->lock($tournament);
            $this->assertOwns($round->tournament_id === $t->id);

            $latest = (int) TournamentRound::query()->where('tournament_id', $t->id)->max('number');
            if ($round->number !== $latest) {
                throw new RuleViolation(422, 'Only the latest round can be deleted.');
            }
            if ($round->status !== 'draft') {
                throw new RuleViolation(422, 'A published round cannot be deleted. Reopen it first.');
            }
            if (LobbyParticipant::query()->where('round_id', $round->id)->where('outcome', '!=', 'pending')->exists()) {
                throw new RuleViolation(422, 'Clear the results entered for this round first.');
            }

            AuditLog::record($admin, 'round.deleted', 'tournament_round', $round->id, ['tournament_id' => $t->id, 'number' => $round->number]);
            $round->delete();

            if (! TournamentRound::query()->where('tournament_id', $t->id)->exists()) {
                $t->status = 'setup';
                $t->save();
            }
        });
    }

    public function publishRound(Tournament $tournament, TournamentRound $round, User $admin): TournamentRound
    {
        return DB::transaction(function () use ($tournament, $round, $admin) {
            $t = $this->lock($tournament);
            $this->assertOwns($round->tournament_id === $t->id);
            $round = TournamentRound::query()->findOrFail($round->id);

            if ($round->status === 'published') {
                throw new RuleViolation(409, 'This round is already published.');
            }
            $pending = LobbyParticipant::query()->where('round_id', $round->id)->where('outcome', 'pending')->count();
            if ($pending > 0) {
                throw new RuleViolation(422, "Enter a result for every player before publishing ({$pending} still missing).");
            }

            $round->status = 'published';
            $round->published_at = now();
            $round->save();

            if ($round->number >= $t->rules['rounds']) {
                $t->status = 'completed';
                $t->save();
            }

            AuditLog::record($admin, 'round.published', 'tournament_round', $round->id, ['tournament_id' => $t->id, 'number' => $round->number]);

            return $round;
        });
    }

    /** Take the LATEST round back to draft so a mistake can be corrected. Standings drop it until it is published again. */
    public function reopenRound(Tournament $tournament, TournamentRound $round, User $admin): TournamentRound
    {
        return DB::transaction(function () use ($tournament, $round, $admin) {
            $t = $this->lock($tournament);
            $this->assertOwns($round->tournament_id === $t->id);
            $round = TournamentRound::query()->findOrFail($round->id);

            if ($round->status !== 'published') {
                throw new RuleViolation(422, 'Only a published round can be reopened.');
            }
            if ($round->number !== (int) TournamentRound::query()->where('tournament_id', $t->id)->max('number')) {
                throw new RuleViolation(422, 'Only the latest round can be reopened.');
            }

            $round->status = 'draft';
            $round->published_at = null;
            $round->save();

            if ($t->status === 'completed') {
                $t->status = 'running';
                $t->save();
            }

            AuditLog::record($admin, 'round.reopened', 'tournament_round', $round->id, ['tournament_id' => $t->id, 'number' => $round->number]);

            return $round;
        });
    }

    // ------------------------------------------------------------------ results

    /**
     * Replace every result in one lobby. @param list<array{participant_id: int, outcome: string, placement?: ?int}> $submitted
     */
    public function saveResults(Tournament $tournament, GameLobby $lobby, array $submitted, User $admin): GameLobby
    {
        return DB::transaction(function () use ($tournament, $lobby, $submitted, $admin) {
            $t = $this->lock($tournament);
            $round = $this->draftRoundOf($t, $lobby);

            $participants = LobbyParticipant::query()->where('lobby_id', $lobby->id)->get();
            $resolved = TftScoring::resolve($participants->pluck('id')->map(fn ($id) => (int) $id)->all(), $submitted, $t->rules['points']);

            // Clear first: assigning placements one row at a time could briefly give two players the same placement.
            LobbyParticipant::query()->where('lobby_id', $lobby->id)->update(['outcome' => 'pending', 'placement' => null, 'points' => 0]);

            // Reload AFTER clearing. Eloquent only writes fields it sees as changed, so models loaded before the clear would
            // still hold the old values and silently skip the write for anyone whose result did not change.
            foreach (LobbyParticipant::query()->where('lobby_id', $lobby->id)->get() as $p) {
                $r = $resolved[$p->id];
                $p->outcome = $r['outcome'];
                $p->placement = $r['placement'];
                $p->points = $r['points'];
                $p->save();
            }

            AuditLog::record($admin, 'lobby.results_saved', 'game_lobby', $lobby->id, ['round' => $round->number, 'lobby' => $lobby->number]);

            return $lobby;
        });
    }

    public function clearResults(Tournament $tournament, GameLobby $lobby, User $admin): GameLobby
    {
        return DB::transaction(function () use ($tournament, $lobby, $admin) {
            $t = $this->lock($tournament);
            $round = $this->draftRoundOf($t, $lobby);

            LobbyParticipant::query()->where('lobby_id', $lobby->id)->update(['outcome' => 'pending', 'placement' => null, 'points' => 0]);
            AuditLog::record($admin, 'lobby.results_cleared', 'game_lobby', $lobby->id, ['round' => $round->number, 'lobby' => $lobby->number]);

            return $lobby;
        });
    }

    // ------------------------------------------------------------------ manual lobby changes (draft rounds, before results)

    /** @param array{user_id?: mixed, duo_id?: mixed} $input */
    public function addParticipant(Tournament $tournament, GameLobby $lobby, array $input, User $admin): LobbyParticipant
    {
        return DB::transaction(function () use ($tournament, $lobby, $input, $admin) {
            $t = $this->lock($tournament);
            $round = $this->editableLobbyRound($t, $lobby);

            if (LobbyParticipant::query()->where('lobby_id', $lobby->id)->count() >= $t->lobbyMax()) {
                throw new RuleViolation(422, 'This lobby is full.');
            }

            $column = $t->entrantColumn();
            $id = $input[$column] ?? null;
            if (! is_int($id)) {
                throw new RuleViolation(422, $t->isDoubleUp() ? 'Choose a duo to add.' : 'Choose a player to add.');
            }

            if ($t->isDoubleUp()) {
                $isComplete = Duo::query()->where('tournament_id', $t->id)->whereKey($id)->has('members', '=', 2)->exists();
                if (! $isComplete) {
                    throw new RuleViolation(422, 'That duo does not exist or is not complete.');
                }
            } else {
                $registered = EventRegistration::query()->where('event_id', $t->event_id)->where('user_id', $id)
                    ->whereIn('status', ['registered', 'checked_in'])->exists();
                if (! $registered) {
                    throw new RuleViolation(422, 'That player is not registered for this event.');
                }
            }

            if (LobbyParticipant::query()->where('round_id', $round->id)->where($column, $id)->exists()) {
                throw new RuleViolation(422, 'That entrant is already in a lobby this round.');
            }

            $participant = $this->placeEntrant($lobby, $column, $id);
            AuditLog::record($admin, 'lobby.participant_added', 'game_lobby', $lobby->id, ['round' => $round->number, $column => $id]);

            return $participant;
        });
    }

    public function moveParticipant(Tournament $tournament, LobbyParticipant $participant, GameLobby $target, User $admin): LobbyParticipant
    {
        return DB::transaction(function () use ($tournament, $participant, $target, $admin) {
            $t = $this->lock($tournament);
            $participant = LobbyParticipant::query()->findOrFail($participant->id);
            $source = GameLobby::query()->findOrFail($participant->lobby_id);

            $round = $this->editableLobbyRound($t, $source);
            $this->editableLobbyRound($t, $target);
            if ($target->round_id !== $source->round_id) {
                throw new RuleViolation(422, 'A player can only move between lobbies of the same round.');
            }
            if ($target->id === $source->id) {
                return $participant;
            }
            if (LobbyParticipant::query()->where('lobby_id', $target->id)->count() >= $t->lobbyMax()) {
                throw new RuleViolation(422, 'The destination lobby is full.');
            }

            $participant->lobby_id = $target->id;
            $participant->save();

            AuditLog::record($admin, 'lobby.participant_moved', 'lobby_participant', $participant->id, [
                'round' => $round->number, 'from_lobby' => $source->number, 'to_lobby' => $target->number,
            ]);

            return $participant;
        });
    }

    public function removeParticipant(Tournament $tournament, LobbyParticipant $participant, User $admin): void
    {
        DB::transaction(function () use ($tournament, $participant, $admin) {
            $t = $this->lock($tournament);
            $participant = LobbyParticipant::query()->findOrFail($participant->id);
            $lobby = GameLobby::query()->findOrFail($participant->lobby_id);
            $round = $this->editableLobbyRound($t, $lobby);

            AuditLog::record($admin, 'lobby.participant_removed', 'lobby_participant', $participant->id, [
                'round' => $round->number, 'lobby' => $lobby->number, $t->entrantColumn() => $participant->{$t->entrantColumn()},
            ]);
            $participant->delete();
        });
    }

    // ------------------------------------------------------------------ standings

    /**
     * Ranked standings from PUBLISHED rounds only.
     *
     * @return list<array{id: int, rank: int, points: int, firsts: int, seconds: int, latest_placement: ?int, results: array}>
     */
    public function standings(Tournament $t): array
    {
        $rounds = TournamentRound::query()->where('tournament_id', $t->id)->where('status', 'published')->get()->keyBy('id');
        if ($rounds->isEmpty()) {
            return [];
        }

        $column = $t->entrantColumn();
        $entrants = [];
        foreach (LobbyParticipant::query()->whereIn('round_id', $rounds->keys())->get() as $p) {
            $id = (int) $p->{$column};
            $entrants[$id]['id'] = $id;
            $entrants[$id]['results'][$rounds[$p->round_id]->number] = ['placement' => $p->placement, 'points' => $p->points, 'outcome' => $p->outcome];
        }

        return TftStandings::rank(array_values($entrants));
    }

    // ------------------------------------------------------------------ internals

    private function lock(Tournament $tournament): Tournament
    {
        return Tournament::query()->whereKey($tournament->getKey())->lockForUpdate()->firstOrFail();
    }

    private function assertOwns(bool $belongs): void
    {
        if (! $belongs) {
            throw new RuleViolation(404, 'Not found.');
        }
    }

    private function assertDoubleUp(Tournament $t): void
    {
        if (! $t->isDoubleUp()) {
            throw new RuleViolation(422, 'Duos are only used in Double Up events.');
        }
    }

    private function assertNoRounds(Tournament $t, string $message): void
    {
        if (TournamentRound::query()->where('tournament_id', $t->id)->exists()) {
            throw new RuleViolation(422, $message);
        }
    }

    /** The lobby's round, which must belong to this tournament and still be a draft. */
    private function draftRoundOf(Tournament $t, GameLobby $lobby): TournamentRound
    {
        $round = TournamentRound::query()->findOrFail($lobby->round_id);
        $this->assertOwns($round->tournament_id === $t->id);

        if ($round->status !== 'draft') {
            throw new RuleViolation(422, 'This round is published. Reopen it to change results.');
        }

        return $round;
    }

    /** As draftRoundOf, and the lobby must not have any results yet. */
    private function editableLobbyRound(Tournament $t, GameLobby $lobby): TournamentRound
    {
        $round = $this->draftRoundOf($t, $lobby);

        if (LobbyParticipant::query()->where('lobby_id', $lobby->id)->where('outcome', '!=', 'pending')->exists()) {
            throw new RuleViolation(422, 'This lobby already has results. Clear them before changing who is in it.');
        }

        return $round;
    }

    private function placeEntrant(GameLobby $lobby, string $column, int $id): LobbyParticipant
    {
        $p = new LobbyParticipant();
        $p->lobby_id = $lobby->id;
        $p->round_id = $lobby->round_id;
        $p->{$column} = $id;
        $p->outcome = 'pending';
        $p->points = 0;
        $p->save();

        return $p;
    }

    /** @param list<int> $userIds */
    private function makeDuo(Tournament $t, array $userIds, ?string $name): Duo
    {
        $duo = new Duo();
        $duo->tournament_id = $t->id;
        $duo->name = $name !== null && trim($name) !== '' ? trim($name) : null;
        $duo->save();

        foreach ($userIds as $userId) {
            $member = new DuoMember();
            $member->duo_id = $duo->id;
            $member->tournament_id = $t->id;
            $member->user_id = $userId;
            $member->save();
        }

        return $duo;
    }

    /** @return list<int> */
    private function firstRoundEntrants(Tournament $t): array
    {
        if ($t->isDoubleUp()) {
            return Duo::query()->where('tournament_id', $t->id)->has('members', '=', 2)->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();
        }

        return EventRegistration::query()->where('event_id', $t->event_id)->where('status', 'checked_in')
            ->orderBy('user_id')->pluck('user_id')->map(fn ($id) => (int) $id)->all();
    }

    /** Best first; anyone disqualified in the previous round is out. @return list<int> */
    private function rankedEntrantsForNextRound(Tournament $t, TournamentRound $last): array
    {
        $column = $t->entrantColumn();
        $disqualified = LobbyParticipant::query()->where('round_id', $last->id)->where('outcome', 'disqualified')
            ->pluck($column)->map(fn ($id) => (int) $id)->all();

        $ranked = array_column($this->standings($t), 'id');

        return array_values(array_filter($ranked, fn ($id) => ! in_array($id, $disqualified, true)));
    }
}
