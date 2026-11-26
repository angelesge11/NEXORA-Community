<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveEventRequest;
use App\Http\Resources\AdminEventResource;
use App\Models\AuditLog;
use App\Models\Event;
use App\Services\EventRegistrationService;
use App\Support\RegistrationRules;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Organizer tools for events. Reached only through the `admin` middleware (backend-enforced). */
class EventController extends Controller
{
    public function __construct(private EventRegistrationService $registrations) {}

    public function index(Request $request)
    {
        $events = Event::query()->withCount(Event::countSpec())->orderByDesc('starts_at')->paginate(25);

        return AdminEventResource::collection($events);
    }

    public function show(Event $event): AdminEventResource
    {
        return new AdminEventResource($event->loadCount(Event::countSpec()));
    }

    public function store(SaveEventRequest $request)
    {
        $data = $this->normalise($request->validated());
        $admin = $request->user();

        $event = DB::transaction(function () use ($data, $admin) {
            $event = new Event($data);
            $event->slug = Event::makeSlug($data['title']);
            $event->status = 'draft';
            $event->created_by = $admin->id;
            $event->save();

            AuditLog::record($admin, 'event.created', 'event', $event->id, ['title' => $event->title, 'game' => $event->game]);

            return $event;
        });

        return (new AdminEventResource($event->loadCount(Event::countSpec())))->response()->setStatusCode(201);
    }

    public function update(SaveEventRequest $request, Event $event): AdminEventResource
    {
        abort_unless(in_array($event->status, ['draft', 'published'], true), 422, 'Finished or cancelled events cannot be edited.');

        $data = $this->normalise($request->validated());
        $admin = $request->user();

        DB::transaction(function () use ($event, $data, $admin) {
            $locked = $this->registrations->lockEvent($event);
            $before = $locked->only(array_keys($data));

            $locked->fill($data)->save();

            // A higher capacity may let waitlisted players in straight away.
            $promoted = $this->registrations->promoteWaitlist($locked);

            AuditLog::record($admin, 'event.updated', 'event', $locked->id, array_filter([
                'changed' => array_keys(array_filter($data, fn ($v, $k) => ($before[$k] ?? null) != $v, ARRAY_FILTER_USE_BOTH)),
                'auto_promoted_user_ids' => $promoted ?: null,
            ]));
        });

        return new AdminEventResource($event->fresh()->loadCount(Event::countSpec()));
    }

    public function status(Request $request, Event $event): AdminEventResource
    {
        $to = $request->validate(['status' => ['required', 'in:published,cancelled,completed']])['status'];

        abort_unless(
            RegistrationRules::canChangeEventStatus($event->status, $to),
            422,
            "An event that is {$event->status} cannot become {$to}."
        );

        $from = $event->status;
        $event->status = $to;
        $event->save();

        AuditLog::record($request->user(), 'event.status_changed', 'event', $event->id, ['from' => $from, 'to' => $to]);

        return new AdminEventResource($event->loadCount(Event::countSpec()));
    }

    public function destroy(Request $request, Event $event)
    {
        abort_unless($event->status === 'draft', 422, 'Only draft events can be deleted. Cancel the event instead.');

        AuditLog::record($request->user(), 'event.deleted', 'event', $event->id, ['title' => $event->title]);
        $event->delete();

        return response()->noContent();
    }

    /** Dates become UTC; booleans become real booleans. Keeps SQLite and PostgreSQL storing the same thing. */
    private function normalise(array $data): array
    {
        foreach (['starts_at', 'registration_opens_at', 'registration_closes_at'] as $key) {
            if (isset($data[$key])) {
                $data[$key] = Carbon::parse($data[$key])->utc();
            }
        }
        if (array_key_exists('requires_approval', $data)) {
            $data['requires_approval'] = filter_var($data['requires_approval'], FILTER_VALIDATE_BOOLEAN);
        }

        return $data;
    }
}
