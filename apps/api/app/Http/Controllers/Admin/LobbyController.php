<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\GameLobby;
use App\Models\LobbyParticipant;
use App\Models\TournamentRound;
use App\Services\TournamentPresenter;
use App\Services\TournamentService;
use Illuminate\Http\Request;

class LobbyController extends Controller
{
    use Concerns;

    public function __construct(private TournamentService $service, private TournamentPresenter $presenter) {}

    public function results(Request $request, Event $event, TournamentRound $round, GameLobby $lobby)
    {
        $data = $request->validate([
            'results' => ['required', 'array', 'min:1', 'max:16'],
            'results.*.participant_id' => ['required', 'integer'],
            'results.*.outcome' => ['required', 'string'],
            'results.*.placement' => ['nullable', 'integer'],
        ]);

        $submitted = array_map(fn (array $row) => [
            'participant_id' => (int) $row['participant_id'],
            'outcome' => $row['outcome'],
            'placement' => isset($row['placement']) ? (int) $row['placement'] : null,
        ], array_values($data['results']));

        $tournament = $this->tournamentOf($event);
        $this->inRound($lobby, $round);
        $this->service->saveResults($tournament, $lobby, $submitted, $request->user());

        return $this->respond($tournament, $this->presenter);
    }

    public function clearResults(Request $request, Event $event, TournamentRound $round, GameLobby $lobby)
    {
        $tournament = $this->tournamentOf($event);
        $this->inRound($lobby, $round);
        $this->service->clearResults($tournament, $lobby, $request->user());

        return $this->respond($tournament, $this->presenter);
    }

    public function add(Request $request, Event $event, TournamentRound $round, GameLobby $lobby)
    {
        $data = $request->validate(['user_id' => ['sometimes', 'integer'], 'duo_id' => ['sometimes', 'integer']]);

        $tournament = $this->tournamentOf($event);
        $this->inRound($lobby, $round);
        $this->service->addParticipant($tournament, $lobby, array_map('intval', $data), $request->user());

        return $this->respond($tournament, $this->presenter, 201);
    }

    public function move(Request $request, Event $event, LobbyParticipant $participant)
    {
        $data = $request->validate(['lobby_id' => ['required', 'integer']]);

        $tournament = $this->tournamentOf($event);
        $target = GameLobby::query()->findOrFail((int) $data['lobby_id']);
        $this->service->moveParticipant($tournament, $participant, $target, $request->user());

        return $this->respond($tournament, $this->presenter);
    }

    public function remove(Request $request, Event $event, LobbyParticipant $participant)
    {
        $tournament = $this->tournamentOf($event);
        $this->service->removeParticipant($tournament, $participant, $request->user());

        return $this->respond($tournament, $this->presenter);
    }

    /** The URL names a round and a lobby; they must agree, or the request is for something that does not exist. */
    private function inRound(GameLobby $lobby, TournamentRound $round): void
    {
        abort_unless($lobby->round_id === $round->id, 404);
    }
}
