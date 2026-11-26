<?php

namespace App\Http\Controllers;

use App\Http\Resources\RegistrationResource;
use App\Models\Event;
use App\Models\EventRegistration;
use App\Services\EventRegistrationService;
use Illuminate\Http\Request;

/** A signed-in player's own registration for one event. Always scoped to $request->user(). */
class EventRegistrationController extends Controller
{
    public function __construct(private EventRegistrationService $registrations) {}

    public function show(Request $request, Event $event)
    {
        abort_unless($event->isPublic(), 404);

        $mine = EventRegistration::where('event_id', $event->id)->where('user_id', $request->user()->id)->first();

        return $mine ? new RegistrationResource($mine) : response()->json(['data' => null]);
    }

    public function store(Request $request, Event $event)
    {
        abort_unless($event->isPublic(), 404);

        return (new RegistrationResource($this->registrations->register($event, $request->user())))
            ->response()->setStatusCode(201);
    }

    public function destroy(Request $request, Event $event): RegistrationResource
    {
        abort_unless($event->isPublic(), 404);

        return new RegistrationResource($this->registrations->cancel($event, $request->user()));
    }

    public function checkIn(Request $request, Event $event): RegistrationResource
    {
        abort_unless($event->isPublic(), 404);

        return new RegistrationResource($this->registrations->checkIn($event, $request->user()));
    }
}
