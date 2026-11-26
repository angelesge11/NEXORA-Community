<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Event;
use App\Models\EventRegistration;
use App\Models\User;
use App\Support\RegistrationRules;
use Illuminate\Support\Facades\DB;

/**
 * Applies the rules in RegistrationRules to the database. Every method that changes registrations runs in one
 * transaction that first locks the event row (FOR UPDATE on PostgreSQL), so two people cannot take the last slot
 * at the same time and the waitlist is always promoted consistently.
 */
class EventRegistrationService
{
    public function register(Event $event, User $user): EventRegistration
    {
        return DB::transaction(function () use ($event, $user) {
            $locked = $this->lockEvent($event);
            $existing = EventRegistration::query()
                ->where('event_id', $locked->id)->where('user_id', $user->id)->lockForUpdate()->first();

            RegistrationRules::assertCanRegister(
                $locked->status,
                now(),
                $locked->registration_opens_at,
                $locked->registration_closes_at,
                $user->gameAccounts()->where('game', $locked->game)->exists(),
                (string) config("nexora.games.{$locked->game}.label"),
                $existing?->status,
            );

            $registration = $existing ?? new EventRegistration();
            $registration->event_id = $locked->id;
            $registration->user_id = $user->id;
            $registration->status = RegistrationRules::initialStatus($locked->requires_approval, $this->occupied($locked), $locked->capacity);
            $registration->queued_at = now();      // joining (or re-joining) puts you at the back of the line
            $registration->checked_in_at = null;
            $registration->decided_by = null;
            $registration->save();

            return $registration;
        });
    }

    public function cancel(Event $event, User $user): EventRegistration
    {
        return DB::transaction(function () use ($event, $user) {
            $locked = $this->lockEvent($event);
            $registration = $this->lockRegistration($locked, $user);

            RegistrationRules::assertCanCancel($locked->status, $registration?->status, now(), $locked->registration_closes_at);

            $freed = RegistrationRules::freesSlot($registration->status, 'cancelled');
            $registration->status = 'cancelled';
            $registration->checked_in_at = null;
            $registration->save();

            if ($freed) {
                $this->promoteWaitlist($locked);
            }

            return $registration;
        });
    }

    public function checkIn(Event $event, User $user): EventRegistration
    {
        return DB::transaction(function () use ($event, $user) {
            $locked = $this->lockEvent($event);
            $registration = $this->lockRegistration($locked, $user);

            RegistrationRules::assertCanCheckIn($locked->status, $registration?->status, now(), $locked->starts_at, $locked->check_in_minutes);

            $registration->status = 'checked_in';
            $registration->checked_in_at = now();
            $registration->save();

            return $registration;
        });
    }

    /** An admin acts on someone's registration. Audited. */
    public function adminAction(Event $event, EventRegistration $registration, string $action, User $admin): EventRegistration
    {
        return DB::transaction(function () use ($event, $registration, $action, $admin) {
            $locked = $this->lockEvent($event);
            $current = EventRegistration::query()->where('event_id', $locked->id)->lockForUpdate()->findOrFail($registration->id);

            $from = $current->status;
            $change = RegistrationRules::adminTransition($from, $action, $this->occupied($locked), $locked->capacity);

            $current->status = $change['status'];
            if ($change['requeue']) {
                $current->queued_at = now();
            }
            $current->checked_in_at = $change['status'] === 'checked_in' ? now() : null;
            $current->decided_by = $admin->id;
            $current->save();

            $promoted = RegistrationRules::freesSlot($from, $change['status']) ? $this->promoteWaitlist($locked) : [];

            AuditLog::record($admin, "registration.{$action}", 'event_registration', $current->id, array_filter([
                'event_id' => $locked->id,
                'player_user_id' => $current->user_id,
                'from' => $from,
                'to' => $current->status,
                'auto_promoted_user_ids' => $promoted ?: null,
            ]));

            return $current;
        });
    }

    /** Fill every free slot from the waitlist, earliest first. Call inside a transaction holding the event lock. */
    public function promoteWaitlist(Event $locked): array
    {
        $free = $locked->capacity - $this->occupied($locked);
        if ($free <= 0) {
            return [];
        }

        $next = EventRegistration::query()
            ->where('event_id', $locked->id)->where('status', 'waitlisted')
            ->orderBy('queued_at')->orderBy('id')->limit($free)->lockForUpdate()->get();

        foreach ($next as $registration) {
            $registration->status = 'registered';
            $registration->save();
        }

        return $next->pluck('user_id')->all();
    }

    public function lockEvent(Event $event): Event
    {
        return Event::query()->whereKey($event->getKey())->lockForUpdate()->firstOrFail();
    }

    private function lockRegistration(Event $locked, User $user): ?EventRegistration
    {
        return EventRegistration::query()
            ->where('event_id', $locked->id)->where('user_id', $user->id)->lockForUpdate()->first();
    }

    private function occupied(Event $event): int
    {
        return EventRegistration::query()
            ->where('event_id', $event->id)->whereIn('status', RegistrationRules::OCCUPYING)->count();
    }
}
