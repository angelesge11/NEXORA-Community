<?php

namespace App\Http\Controllers;

use App\Http\Resources\EventResource;
use App\Http\Resources\ParticipantResource;
use App\Models\Event;
use App\Models\EventRegistration;
use App\Support\RegistrationRules;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Public, read-only event browsing. Drafts are invisible here. */
class EventController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate([
            'game' => ['nullable', Rule::in(array_keys(config('nexora.games')))],
            'when' => ['nullable', Rule::in(['upcoming', 'ongoing', 'past', 'all'])],
        ]);

        $query = Event::query()->whereIn('status', Event::PUBLIC_STATUSES)->withCount(Event::countSpec());

        if (! empty($filters['game'])) {
            $query->where('game', $filters['game']);
        }

        match ($filters['when'] ?? 'upcoming') {
            'upcoming' => $query->where('status', 'published')->where('starts_at', '>', now())->orderBy('starts_at'),
            'ongoing' => $query->where('status', 'published')->where('starts_at', '<=', now())->orderByDesc('starts_at'),
            'past' => $query->whereIn('status', ['completed', 'cancelled'])->orderByDesc('starts_at'),
            'all' => $query->orderByDesc('starts_at'),
        };

        return EventResource::collection($query->paginate(12)->withQueryString());
    }

    public function show(Event $event): EventResource
    {
        abort_unless($event->isPublic(), 404);

        return new EventResource($event->loadCount(Event::countSpec()));
    }

    public function participants(Event $event)
    {
        abort_unless($event->isPublic(), 404);

        $registrations = EventRegistration::query()
            ->where('event_id', $event->id)
            ->whereIn('status', RegistrationRules::OCCUPYING)
            ->whereHas('user.playerProfile')
            ->with('user.playerProfile')
            ->orderBy('queued_at')->orderBy('id')
            ->paginate(50);

        return ParticipantResource::collection($registrations);
    }
}
