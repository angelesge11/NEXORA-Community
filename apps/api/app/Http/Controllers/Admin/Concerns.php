<?php

namespace App\Http\Controllers\Admin;

use App\Models\Event;
use App\Models\Tournament;
use App\Services\TournamentPresenter;

/** Shared by the organizer tournament controllers. */
trait Concerns
{
    protected function tournamentOf(Event $event): Tournament
    {
        return $event->tournament ?? abort(404);
    }

    /** Every organizer action answers with the whole tournament, so the screen can simply redraw from it. */
    protected function respond(Tournament $tournament, TournamentPresenter $presenter, int $status = 200)
    {
        return response()->json(['data' => $presenter->admin($tournament->fresh())], $status);
    }
}
