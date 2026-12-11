<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Duo;
use App\Models\Event;
use App\Services\TournamentPresenter;
use App\Services\TournamentService;
use Illuminate\Http\Request;

class DuoController extends Controller
{
    use Concerns;

    public function __construct(private TournamentService $service, private TournamentPresenter $presenter) {}

    public function store(Request $request, Event $event)
    {
        $data = $request->validate([
            'user_ids' => ['required', 'array', 'size:2'],
            'user_ids.*' => ['integer'],
            'name' => ['nullable', 'string', 'max:60'],
        ]);

        $tournament = $this->tournamentOf($event);
        $this->service->createDuo($tournament, $data['user_ids'], $data['name'] ?? null, $request->user());

        return $this->respond($tournament, $this->presenter, 201);
    }

    public function auto(Request $request, Event $event)
    {
        $data = $request->validate(['seed' => ['sometimes', 'integer', 'min:1']]);

        $tournament = $this->tournamentOf($event);
        $result = $this->service->autoPairDuos($tournament, $request->user(), isset($data['seed']) ? (int) $data['seed'] : null);

        return response()->json(['data' => $this->presenter->admin($tournament->fresh()), 'meta' => $result]);
    }

    public function destroy(Request $request, Event $event, Duo $duo)
    {
        $tournament = $this->tournamentOf($event);
        $this->service->dissolveDuo($tournament, $duo, $request->user());

        return $this->respond($tournament, $this->presenter);
    }
}
