<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Services\TournamentPresenter;

/** Public, read-only. Lobby assignments are visible as soon as a round exists; results only once the round is published. */
class TournamentController extends Controller
{
    public function __construct(private TournamentPresenter $presenter) {}

    public function show(Event $event)
    {
        abort_unless($event->isPublic(), 404);
        $tournament = $event->tournament;

        return response()->json(['data' => $tournament ? $this->presenter->publicView($tournament) : null]);
    }

    public function standings(Event $event)
    {
        abort_unless($event->isPublic(), 404);
        $tournament = $event->tournament;

        return response()->json(['data' => $tournament ? $this->presenter->standings($tournament) : null]);
    }
}
