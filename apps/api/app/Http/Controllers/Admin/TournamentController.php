<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Services\TournamentPresenter;
use App\Services\TournamentService;
use Illuminate\Http\Request;

class TournamentController extends Controller
{
    use Concerns;

    public function __construct(private TournamentService $service, private TournamentPresenter $presenter) {}

    public function show(Event $event)
    {
        $tournament = $event->tournament;

        return response()->json(['data' => $tournament ? $this->presenter->admin($tournament) : null]);
    }

    public function store(Request $request, Event $event)
    {
        return $this->respond($this->service->create($event, $this->rulesInput($request), $request->user()), $this->presenter, 201);
    }

    public function update(Request $request, Event $event)
    {
        return $this->respond($this->service->updateRules($this->tournamentOf($event), $this->rulesInput($request), $request->user()), $this->presenter);
    }

    public function destroy(Request $request, Event $event)
    {
        $this->service->destroy($this->tournamentOf($event), $request->user());

        return response()->noContent();
    }

    public function eligible(Event $event)
    {
        return response()->json(['data' => $this->presenter->eligible($this->tournamentOf($event))]);
    }

    private function rulesInput(Request $request): array
    {
        $data = $request->validate([
            'rounds' => ['sometimes', 'integer'],
            'points' => ['sometimes', 'array'],
            'points.*' => ['integer'],
        ]);

        if (isset($data['rounds'])) {
            $data['rounds'] = (int) $data['rounds'];
        }
        if (isset($data['points'])) {
            $data['points'] = array_map('intval', array_values($data['points']));
        }

        return $data;
    }
}
