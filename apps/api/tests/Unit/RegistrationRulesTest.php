<?php

namespace Tests\Unit;

use App\Support\RegistrationRules as R;
use App\Support\RuleViolation;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

class RegistrationRulesTest extends TestCase
{
    private function t(string $s): DateTimeImmutable
    {
        return new DateTimeImmutable($s, new \DateTimeZone('UTC'));
    }

    /** Run $fn and return the RuleViolation it throws (fails the test if it does not throw). */
    private function violation(callable $fn): RuleViolation
    {
        try {
            $fn();
        } catch (RuleViolation $e) {
            return $e;
        }
        $this->fail('Expected a RuleViolation');
    }

    public function test_registration_state(): void
    {
        $opens = $this->t('2026-12-01 10:00');
        $closes = $this->t('2026-12-05 10:00');

        $this->assertSame('cancelled', R::registrationState('cancelled', $this->t('2026-12-02 00:00'), $opens, $closes));
        $this->assertSame('completed', R::registrationState('completed', $this->t('2026-12-02 00:00'), $opens, $closes));
        $this->assertSame('opens_later', R::registrationState('published', $this->t('2026-12-01 09:59'), $opens, $closes));
        $this->assertSame('open', R::registrationState('published', $this->t('2026-12-01 10:00'), $opens, $closes), 'opens exactly at the opening time');
        $this->assertSame('open', R::registrationState('published', $this->t('2026-12-05 10:00'), $opens, $closes), 'still open exactly at the closing time');
        $this->assertSame('closed', R::registrationState('published', $this->t('2026-12-05 10:01'), $opens, $closes));
    }

    public function test_initial_status(): void
    {
        $this->assertSame('registered', R::initialStatus(false, 0, 2));
        $this->assertSame('registered', R::initialStatus(false, 1, 2));
        $this->assertSame('waitlisted', R::initialStatus(false, 2, 2));
        $this->assertSame('waitlisted', R::initialStatus(false, 5, 2));
        $this->assertSame('pending', R::initialStatus(true, 0, 2), 'approval events always start pending');
        $this->assertSame('pending', R::initialStatus(true, 2, 2), 'pending does not depend on capacity');
    }

    public function test_register_blockers(): void
    {
        $now = $this->t('2026-12-02 12:00');
        $opens = $this->t('2026-12-01 10:00');
        $closes = $this->t('2026-12-05 10:00');
        $ok = fn (array $o = []) => R::assertCanRegister(
            $o['event'] ?? 'published', $o['now'] ?? $now, $opens, $closes, $o['acct'] ?? true, 'VALORANT', $o['existing'] ?? null
        );

        $ok(); // the happy path throws nothing
        $this->addToAssertionCount(1);

        $this->assertSame(404, $this->violation(fn () => $ok(['event' => 'draft']))->status);
        $this->assertSame(422, $this->violation(fn () => $ok(['event' => 'cancelled']))->status);
        $this->assertSame(422, $this->violation(fn () => $ok(['event' => 'completed']))->status);
        $this->assertSame(409, $this->violation(fn () => $ok(['existing' => 'registered']))->status);
        $this->assertSame(409, $this->violation(fn () => $ok(['existing' => 'waitlisted']))->status);
        $this->assertSame(409, $this->violation(fn () => $ok(['existing' => 'pending']))->status);
        $this->assertSame(403, $this->violation(fn () => $ok(['existing' => 'rejected']))->status);
        $ok(['existing' => 'cancelled']); // a cancelled player may come back
        $this->assertSame(422, $this->violation(fn () => $ok(['now' => $this->t('2026-12-01 09:00')]))->status);
        $this->assertSame(422, $this->violation(fn () => $ok(['now' => $this->t('2026-12-06 00:00')]))->status);

        $e = $this->violation(fn () => $ok(['acct' => false]));
        $this->assertSame(422, $e->status);
        $this->assertStringContainsString('VALORANT', $e->getMessage());
    }

    public function test_cancel_blockers(): void
    {
        $closes = $this->t('2026-12-05 10:00');
        $before = $this->t('2026-12-04 00:00');

        foreach (['pending', 'registered', 'waitlisted', 'checked_in'] as $status) {
            R::assertCanCancel('published', $status, $before, $closes);
        }
        $this->addToAssertionCount(4);

        $this->assertSame(404, $this->violation(fn () => R::assertCanCancel('published', null, $before, $closes))->status);
        $this->assertSame(404, $this->violation(fn () => R::assertCanCancel('published', 'cancelled', $before, $closes))->status);
        $this->assertSame(404, $this->violation(fn () => R::assertCanCancel('published', 'rejected', $before, $closes))->status);
        $this->assertSame(422, $this->violation(fn () => R::assertCanCancel('completed', 'registered', $before, $closes))->status);
        $this->assertSame(422, $this->violation(fn () => R::assertCanCancel('published', 'registered', $this->t('2026-12-05 10:01'), $closes))->status);
    }

    public function test_check_in_blockers_and_the_opening_boundary(): void
    {
        $starts = $this->t('2026-12-10 18:00');

        R::assertCanCheckIn('published', 'registered', $this->t('2026-12-10 17:30'), $starts, 30); // exactly when it opens
        $this->addToAssertionCount(1);

        $this->assertSame(422, $this->violation(fn () => R::assertCanCheckIn('published', 'registered', $this->t('2026-12-10 17:29'), $starts, 30))->status);
        $this->assertSame(409, $this->violation(fn () => R::assertCanCheckIn('published', 'checked_in', $this->t('2026-12-10 17:45'), $starts, 30))->status);
        $this->assertSame(422, $this->violation(fn () => R::assertCanCheckIn('published', 'waitlisted', $this->t('2026-12-10 17:45'), $starts, 30))->status);
        $this->assertSame(422, $this->violation(fn () => R::assertCanCheckIn('published', 'pending', $this->t('2026-12-10 17:45'), $starts, 30))->status);
        $this->assertSame(404, $this->violation(fn () => R::assertCanCheckIn('published', null, $this->t('2026-12-10 17:45'), $starts, 30))->status);
        $this->assertSame(422, $this->violation(fn () => R::assertCanCheckIn('cancelled', 'registered', $this->t('2026-12-10 17:45'), $starts, 30))->status);
        // zero minutes = check-in opens at the start time
        $this->assertSame(422, $this->violation(fn () => R::assertCanCheckIn('published', 'registered', $this->t('2026-12-10 17:59'), $starts, 0))->status);
    }

    public function test_admin_transitions(): void
    {
        // approve
        $this->assertSame(['status' => 'registered', 'requeue' => false], R::adminTransition('pending', 'approve', 1, 2));
        $this->assertSame(['status' => 'waitlisted', 'requeue' => false], R::adminTransition('pending', 'approve', 2, 2));
        $this->assertSame(['status' => 'registered', 'requeue' => true], R::adminTransition('rejected', 'approve', 0, 2), 'a restored player rejoins at the back of the line');
        $this->assertSame(422, $this->violation(fn () => R::adminTransition('registered', 'approve', 0, 2))->status);

        // reject
        foreach (['pending', 'waitlisted', 'registered', 'checked_in'] as $from) {
            $this->assertSame('rejected', R::adminTransition($from, 'reject', 0, 2)['status']);
        }
        $this->assertSame(422, $this->violation(fn () => R::adminTransition('cancelled', 'reject', 0, 2))->status);

        // promote
        $this->assertSame('registered', R::adminTransition('waitlisted', 'promote', 1, 2)['status']);
        $e = $this->violation(fn () => R::adminTransition('waitlisted', 'promote', 2, 2));
        $this->assertSame(422, $e->status);
        $this->assertStringContainsString('full', $e->getMessage());
        $this->assertSame(422, $this->violation(fn () => R::adminTransition('pending', 'promote', 0, 2))->status);

        // check in / undo / remove
        $this->assertSame('checked_in', R::adminTransition('registered', 'check_in', 0, 2)['status']);
        $this->assertSame(422, $this->violation(fn () => R::adminTransition('waitlisted', 'check_in', 0, 2))->status);
        $this->assertSame('registered', R::adminTransition('checked_in', 'undo_check_in', 0, 2)['status']);
        $this->assertSame(422, $this->violation(fn () => R::adminTransition('registered', 'undo_check_in', 0, 2))->status);
        $this->assertSame('cancelled', R::adminTransition('registered', 'remove', 0, 2)['status']);
        $this->assertSame(422, $this->violation(fn () => R::adminTransition('cancelled', 'remove', 0, 2))->status);

        // unknown action
        $this->assertSame(422, $this->violation(fn () => R::adminTransition('registered', 'explode', 0, 2))->status);
    }

    public function test_frees_slot(): void
    {
        $this->assertTrue(R::freesSlot('registered', 'cancelled'));
        $this->assertTrue(R::freesSlot('checked_in', 'rejected'));
        $this->assertFalse(R::freesSlot('registered', 'checked_in'), 'checking in keeps the slot');
        $this->assertFalse(R::freesSlot('checked_in', 'registered'));
        $this->assertFalse(R::freesSlot('waitlisted', 'cancelled'), 'a waitlisted player never held a slot');
        $this->assertFalse(R::freesSlot('pending', 'rejected'));
    }

    public function test_event_status_changes(): void
    {
        $this->assertTrue(R::canChangeEventStatus('draft', 'published'));
        $this->assertTrue(R::canChangeEventStatus('draft', 'cancelled'));
        $this->assertTrue(R::canChangeEventStatus('published', 'cancelled'));
        $this->assertTrue(R::canChangeEventStatus('published', 'completed'));
        $this->assertFalse(R::canChangeEventStatus('draft', 'completed'));
        $this->assertFalse(R::canChangeEventStatus('published', 'draft'));
        $this->assertFalse(R::canChangeEventStatus('cancelled', 'published'));
        $this->assertFalse(R::canChangeEventStatus('completed', 'published'));
        $this->assertFalse(R::canChangeEventStatus('published', 'published'));
    }
}
