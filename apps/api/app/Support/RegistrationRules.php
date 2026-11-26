<?php

namespace App\Support;

use DateTimeImmutable;
use DateTimeInterface;

/**
 * Every event-registration business rule as pure functions (no database, no framework), so they can be
 * unit tested exhaustively. The service layer supplies the facts (counts, times, statuses) and applies the result.
 *
 * Registration statuses:
 *   pending     asked to join, waiting for an admin (events that require approval); does not use a slot
 *   registered  has a slot
 *   waitlisted  approved/eligible but the event is full; promoted first-come-first-served
 *   checked_in  has a slot and has checked in
 *   cancelled   left (or was removed); may register again
 *   rejected    declined by an admin; cannot self-register again
 */
final class RegistrationRules
{
    public const ACTIVE = ['pending', 'registered', 'waitlisted', 'checked_in'];
    public const OCCUPYING = ['registered', 'checked_in']; // statuses that use one of the event's slots
    public const STATUSES = ['pending', 'registered', 'waitlisted', 'checked_in', 'cancelled', 'rejected'];
    public const ADMIN_ACTIONS = ['approve', 'reject', 'promote', 'check_in', 'undo_check_in', 'remove'];

    /** Display state of an event's registration: open | opens_later | closed | cancelled | completed. */
    public static function registrationState(string $eventStatus, DateTimeInterface $now, DateTimeInterface $opens, DateTimeInterface $closes): string
    {
        if ($eventStatus === 'cancelled') {
            return 'cancelled';
        }
        if ($eventStatus === 'completed') {
            return 'completed';
        }
        if ($now < $opens) {
            return 'opens_later';
        }
        if ($now > $closes) {
            return 'closed';
        }

        return 'open';
    }

    /** @throws RuleViolation */
    public static function assertCanRegister(
        string $eventStatus,
        DateTimeInterface $now,
        DateTimeInterface $opens,
        DateTimeInterface $closes,
        bool $hasGameAccount,
        string $gameLabel,
        ?string $existingStatus,
    ): void {
        if (! in_array($eventStatus, ['published', 'cancelled', 'completed'], true)) {
            throw new RuleViolation(404, 'Not found.');
        }
        if ($eventStatus === 'cancelled') {
            throw new RuleViolation(422, 'This event was cancelled.');
        }
        if ($eventStatus === 'completed') {
            throw new RuleViolation(422, 'This event has finished.');
        }
        if ($existingStatus !== null && in_array($existingStatus, self::ACTIVE, true)) {
            throw new RuleViolation(409, 'You are already registered for this event.');
        }
        if ($existingStatus === 'rejected') {
            throw new RuleViolation(403, 'Your registration for this event was declined.');
        }
        if ($now < $opens) {
            throw new RuleViolation(422, 'Registration has not opened yet.');
        }
        if ($now > $closes) {
            throw new RuleViolation(422, 'Registration is closed.');
        }
        if (! $hasGameAccount) {
            throw new RuleViolation(422, "Link your {$gameLabel} account on your profile before registering.");
        }
    }

    /** Status a brand-new registration starts in. */
    public static function initialStatus(bool $requiresApproval, int $occupied, int $capacity): string
    {
        if ($requiresApproval) {
            return 'pending';
        }

        return $occupied < $capacity ? 'registered' : 'waitlisted';
    }

    /** @throws RuleViolation */
    public static function assertCanCancel(string $eventStatus, ?string $status, DateTimeInterface $now, DateTimeInterface $closes): void
    {
        if ($status === null || ! in_array($status, self::ACTIVE, true)) {
            throw new RuleViolation(404, 'You are not registered for this event.');
        }
        if (in_array($eventStatus, ['cancelled', 'completed'], true)) {
            throw new RuleViolation(422, 'This event is no longer open for changes.');
        }
        if ($now > $closes) {
            throw new RuleViolation(422, 'Registration is closed. Contact an organizer if you need to be removed.');
        }
    }

    /** @throws RuleViolation */
    public static function assertCanCheckIn(string $eventStatus, ?string $status, DateTimeInterface $now, DateTimeInterface $startsAt, int $checkInMinutes): void
    {
        if ($status === null || ! in_array($status, self::ACTIVE, true)) {
            throw new RuleViolation(404, 'You are not registered for this event.');
        }
        if ($status === 'checked_in') {
            throw new RuleViolation(409, 'You are already checked in.');
        }
        if ($status !== 'registered') {
            throw new RuleViolation(422, 'Only registered players can check in.');
        }
        if ($eventStatus !== 'published') {
            throw new RuleViolation(422, 'Check-in is not available for this event.');
        }

        $opensAt = DateTimeImmutable::createFromInterface($startsAt)->modify("-{$checkInMinutes} minutes");
        if ($now < $opensAt) {
            throw new RuleViolation(422, 'Check-in has not opened yet.');
        }
    }

    /**
     * Result of an admin action on a registration.
     *
     * @return array{status: string, requeue: bool} new status, and whether the queue position restarts
     *
     * @throws RuleViolation
     */
    public static function adminTransition(string $current, string $action, int $occupied, int $capacity): array
    {
        $hasSlot = $occupied < $capacity;

        switch ($action) {
            case 'approve':
                if (! in_array($current, ['pending', 'rejected'], true)) {
                    throw new RuleViolation(422, 'Only pending or declined registrations can be approved.');
                }

                return ['status' => $hasSlot ? 'registered' : 'waitlisted', 'requeue' => $current === 'rejected'];

            case 'reject':
                if (! in_array($current, self::ACTIVE, true)) {
                    throw new RuleViolation(422, 'This registration cannot be declined.');
                }

                return ['status' => 'rejected', 'requeue' => false];

            case 'promote':
                if ($current !== 'waitlisted') {
                    throw new RuleViolation(422, 'Only waitlisted players can be promoted.');
                }
                if (! $hasSlot) {
                    throw new RuleViolation(422, 'The event is full. Raise the capacity or free a slot first.');
                }

                return ['status' => 'registered', 'requeue' => false];

            case 'check_in':
                if ($current !== 'registered') {
                    throw new RuleViolation(422, 'Only registered players can be checked in.');
                }

                return ['status' => 'checked_in', 'requeue' => false];

            case 'undo_check_in':
                if ($current !== 'checked_in') {
                    throw new RuleViolation(422, 'Only checked-in players can be un-checked.');
                }

                return ['status' => 'registered', 'requeue' => false];

            case 'remove':
                if (! in_array($current, self::ACTIVE, true)) {
                    throw new RuleViolation(422, 'This registration is already inactive.');
                }

                return ['status' => 'cancelled', 'requeue' => false];
        }

        throw new RuleViolation(422, 'Unknown action.');
    }

    /** Does moving from $from to $to release one of the event's slots? */
    public static function freesSlot(string $from, string $to): bool
    {
        return in_array($from, self::OCCUPYING, true) && ! in_array($to, self::OCCUPYING, true);
    }

    /** Allowed event status changes (admin). */
    public static function canChangeEventStatus(string $from, string $to): bool
    {
        return in_array($to, ['published', 'cancelled', 'completed'], true) && match ($from) {
            'draft' => in_array($to, ['published', 'cancelled'], true),
            'published' => in_array($to, ['cancelled', 'completed'], true),
            default => false,
        };
    }
}
