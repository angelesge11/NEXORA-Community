<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\AdminRegistrationResource;
use App\Models\Event;
use App\Models\EventRegistration;
use App\Services\EventRegistrationService;
use App\Support\RegistrationRules;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class RegistrationController extends Controller
{
    public function __construct(private EventRegistrationService $registrations) {}

    public function index(Request $request, Event $event)
    {
        $filters = $request->validate(['status' => ['nullable', Rule::in(RegistrationRules::STATUSES)]]);

        $registrations = EventRegistration::query()
            ->where('event_id', $event->id)
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->with(['event', 'user.playerProfile', 'user.gameAccounts'])
            ->orderBy('queued_at')->orderBy('id')
            ->paginate(100);

        return AdminRegistrationResource::collection($registrations);
    }

    public function update(Request $request, Event $event, EventRegistration $registration): AdminRegistrationResource
    {
        abort_unless($registration->event_id === $event->id, 404);

        $action = $request->validate(['action' => ['required', Rule::in(RegistrationRules::ADMIN_ACTIONS)]])['action'];

        $updated = $this->registrations->adminAction($event, $registration, $action, $request->user());

        return new AdminRegistrationResource($updated->load(['event', 'user.playerProfile', 'user.gameAccounts']));
    }
}
