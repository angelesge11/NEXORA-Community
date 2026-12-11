<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\TournamentRound;
use App\Services\TournamentPresenter;
use App\Services\TournamentService;
use Illuminate\Http\Request;

class RoundController extends Controller
{
    use Concerns;

    public function __construct(private TournamentService $service, private TournamentPresenter $presenter) {}

    /** Generate the next round. An optional `seed` repeats a random draw exactly (useful to reproduce a result). */
    public function store(Request $request, Event $event)
    {
        $data = $request->validate(['seed' => ['sometimes', 'integer', 'min:1']]);

        $tournament = $this->tournamentOf($event);
        $this->service->generateRound($tournament, $request->user(), isset($data['seed']) ? (int) $data['seed'] : null);

        return $this->respond($tournament, $this->presenter, 201);
    }

    public function destroy(Request $request, Event $event, TournamentRound $round)
    {
        $tournament = $this->tournamentOf($event);
        $this->service->deleteDraftRound($tournament, $round, $request->user());

        return $this->respond($tournament, $this->presenter);
    }

    public function publish(Request $request, Event $event, TournamentRound $round)
    {
        $tournament = $this->tournamentOf($event);
        $this->service->publishRound($tournament, $round, $request->user());

        return $this->respond($tournament, $this->presenter);
    }

    public function reopen(Request $request, Event $event, TournamentRound $round)
    {
        $tournament = $this->tournamentOf($event);
        $this->service->reopenRound($tournament, $round, $request->user());

        return $this->respond($tournament, $this->presenter);
    }
}
