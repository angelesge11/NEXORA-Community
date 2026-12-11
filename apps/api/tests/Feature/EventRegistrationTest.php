<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\EventRegistration;
use App\Models\User;
use Illuminate\Testing\TestResponse;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\MakesPlayers;
use Tests\TestCase;

class EventRegistrationTest extends TestCase
{
    use MakesPlayers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-01 12:00:00', 'UTC'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function registrationUri(Event $event, string $suffix = ''): string
    {
        return "/api/events/{$event->slug}/registration{$suffix}";
    }

    private function joinEvent(Event $event, User $user): TestResponse
    {
        Sanctum::actingAs($user);

        return $this->postJson($this->registrationUri($event));
    }

    public function test_registering_requires_sign_in(): void
    {
        $event = Event::factory()->create();

        $this->postJson($this->registrationUri($event))->assertUnauthorized();
        $this->deleteJson($this->registrationUri($event))->assertUnauthorized();
        $this->postJson($this->registrationUri($event, '/check-in'))->assertUnauthorized();
        $this->getJson($this->registrationUri($event))->assertUnauthorized();
    }

    public function test_a_player_registers_and_takes_a_slot(): void
    {
        $event = Event::factory()->create(['capacity' => 2]);

        $this->joinEvent($event, $this->makePlayer('a'))->assertCreated()
            ->assertJsonPath('data.status', 'registered')
            ->assertJsonPath('data.waitlist_position', null);

        $this->getJson("/api/events/{$event->slug}")->assertJsonPath('data.registered_count', 1)->assertJsonPath('data.spots_left', 1);
    }

    public function test_a_linked_game_account_is_required(): void
    {
        $event = Event::factory()->create(['game' => 'val']);

        $this->joinEvent($event, $this->makePlayer('noaccount', null))->assertUnprocessable()
            ->assertJsonPath('message', 'Link your VALORANT account on your profile before registering.');

        // an account for a different game does not count
        $this->joinEvent($event, $this->makePlayer('wronggame', 'cs2'))->assertUnprocessable();
    }

    public function test_a_full_event_puts_players_on_the_waitlist_in_order(): void
    {
        $event = Event::factory()->create(['capacity' => 1]);

        $this->joinEvent($event, $this->makePlayer('a'))->assertJsonPath('data.status', 'registered');
        $this->joinEvent($event, $this->makePlayer('b'))->assertCreated()->assertJsonPath('data.status', 'waitlisted')->assertJsonPath('data.waitlist_position', 1);
        $this->joinEvent($event, $this->makePlayer('c'))->assertCreated()->assertJsonPath('data.status', 'waitlisted')->assertJsonPath('data.waitlist_position', 2);

        $this->getJson("/api/events/{$event->slug}")->assertJsonPath('data.registered_count', 1)->assertJsonPath('data.waitlist_count', 2)->assertJsonPath('data.spots_left', 0);
    }

    public function test_cancelling_promotes_the_waitlist_first_come_first_served(): void
    {
        $event = Event::factory()->create(['capacity' => 1]);
        $a = $this->makePlayer('a');
        $b = $this->makePlayer('b');
        $c = $this->makePlayer('c');
        $this->joinEvent($event, $a);
        $this->joinEvent($event, $b);
        $this->joinEvent($event, $c);

        Sanctum::actingAs($a);
        $this->deleteJson($this->registrationUri($event))->assertOk()->assertJsonPath('data.status', 'cancelled');

        $status = fn ($u) => EventRegistration::where('event_id', $event->id)->where('user_id', $u->id)->value('status');
        $this->assertSame('registered', $status($b), 'the earliest waitlisted player is promoted');
        $this->assertSame('waitlisted', $status($c), 'only as many as there are free slots');
    }

    public function test_a_waitlisted_player_leaving_does_not_promote_anyone(): void
    {
        $event = Event::factory()->create(['capacity' => 1]);
        $a = $this->makePlayer('a');
        $b = $this->makePlayer('b');
        $c = $this->makePlayer('c');
        $this->joinEvent($event, $a);
        $this->joinEvent($event, $b);
        $this->joinEvent($event, $c);

        Sanctum::actingAs($b);
        $this->deleteJson($this->registrationUri($event))->assertOk();

        $this->assertSame('registered', EventRegistration::where('user_id', $a->id)->value('status'));
        $this->assertSame('waitlisted', EventRegistration::where('user_id', $c->id)->value('status'));
    }

    public function test_events_that_need_approval_start_pending_and_do_not_use_a_slot(): void
    {
        $event = Event::factory()->create(['capacity' => 1, 'requires_approval' => true]);

        $this->joinEvent($event, $this->makePlayer('a'))->assertCreated()->assertJsonPath('data.status', 'pending');
        $this->joinEvent($event, $this->makePlayer('b'))->assertCreated()->assertJsonPath('data.status', 'pending');

        $this->getJson("/api/events/{$event->slug}")->assertJsonPath('data.registered_count', 0)->assertJsonPath('data.spots_left', 1);
    }

    public function test_registration_window_is_enforced(): void
    {
        $notYet = Event::factory()->create(['registration_opens_at' => now()->addDay()]);
        $closed = Event::factory()->create(['registration_closes_at' => now()->subMinute()]);
        $cancelled = Event::factory()->create(['status' => 'cancelled']);
        $finished = Event::factory()->startingAt(now()->subDay())->create(['status' => 'completed']);
        $player = $this->makePlayer('a');

        $this->joinEvent($notYet, $player)->assertUnprocessable()->assertJsonPath('message', 'Registration has not opened yet.');
        $this->joinEvent($closed, $player)->assertUnprocessable()->assertJsonPath('message', 'Registration is closed.');
        $this->joinEvent($cancelled, $player)->assertUnprocessable();
        $this->joinEvent($finished, $player)->assertUnprocessable();
    }

    public function test_draft_events_cannot_be_joined(): void
    {
        $draft = Event::factory()->create(['status' => 'draft']);

        $this->joinEvent($draft, $this->makePlayer('a'))->assertNotFound();
    }

    public function test_registering_twice_is_refused(): void
    {
        $event = Event::factory()->create();
        $a = $this->makePlayer('a');
        $this->joinEvent($event, $a)->assertCreated();

        $this->joinEvent($event, $a)->assertStatus(409);
        $this->assertSame(1, EventRegistration::where('event_id', $event->id)->count());
    }

    public function test_a_declined_player_cannot_register_again(): void
    {
        $event = Event::factory()->create();
        $a = $this->makePlayer('a');
        EventRegistration::factory()->create(['event_id' => $event->id, 'user_id' => $a->id, 'status' => 'rejected']);

        $this->joinEvent($event, $a)->assertForbidden();
    }

    public function test_a_cancelled_player_can_come_back_at_the_back_of_the_line(): void
    {
        $event = Event::factory()->create(['capacity' => 5]);
        $a = $this->makePlayer('a');
        $this->joinEvent($event, $a);
        $first = EventRegistration::where('user_id', $a->id)->first()->queued_at;

        $this->deleteJson($this->registrationUri($event))->assertOk();
        Carbon::setTestNow(now()->addMinutes(5));
        $this->joinEvent($event, $a)->assertCreated()->assertJsonPath('data.status', 'registered');

        $this->assertTrue(EventRegistration::where('user_id', $a->id)->first()->queued_at->gt($first));
        $this->assertSame(1, EventRegistration::where('event_id', $event->id)->count(), 'the same row is reused');
    }

    public function test_cancelling_is_only_possible_until_registration_closes(): void
    {
        $event = Event::factory()->startingAt(now()->addMinutes(30))->create(); // registration closed 30 minutes ago
        $a = $this->makePlayer('a');
        EventRegistration::factory()->create(['event_id' => $event->id, 'user_id' => $a->id, 'status' => 'registered']);

        Sanctum::actingAs($a);
        $this->deleteJson($this->registrationUri($event))->assertUnprocessable();
        $this->assertSame('registered', EventRegistration::where('user_id', $a->id)->value('status'));
    }

    public function test_cancelling_without_a_registration_is_not_found(): void
    {
        $event = Event::factory()->create();
        Sanctum::actingAs($this->makePlayer('a'));

        $this->deleteJson($this->registrationUri($event))->assertNotFound();
    }

    public function test_check_in_opens_before_the_start_and_only_once(): void
    {
        $soon = Event::factory()->startingAt(now()->addMinutes(20))->create(['check_in_minutes' => 30]);
        $later = Event::factory()->startingAt(now()->addHours(2))->create(['check_in_minutes' => 30]);
        $a = $this->makePlayer('a');
        foreach ([$soon, $later] as $e) {
            EventRegistration::factory()->create(['event_id' => $e->id, 'user_id' => $a->id, 'status' => 'registered']);
        }
        Sanctum::actingAs($a);

        $this->postJson($this->registrationUri($later, '/check-in'))->assertUnprocessable()->assertJsonPath('message', 'Check-in has not opened yet.');
        $this->postJson($this->registrationUri($soon, '/check-in'))->assertOk()->assertJsonPath('data.status', 'checked_in');
        $this->postJson($this->registrationUri($soon, '/check-in'))->assertStatus(409);

        // checking in keeps the slot
        $this->getJson("/api/events/{$soon->slug}")->assertJsonPath('data.registered_count', 1);
    }

    public function test_only_registered_players_can_check_in(): void
    {
        $event = Event::factory()->startingAt(now()->addMinutes(10))->create();
        $waiting = $this->makePlayer('w');
        $pending = $this->makePlayer('p');
        EventRegistration::factory()->create(['event_id' => $event->id, 'user_id' => $waiting->id, 'status' => 'waitlisted']);
        EventRegistration::factory()->create(['event_id' => $event->id, 'user_id' => $pending->id, 'status' => 'pending']);

        Sanctum::actingAs($waiting);
        $this->postJson($this->registrationUri($event, '/check-in'))->assertUnprocessable();
        Sanctum::actingAs($pending);
        $this->postJson($this->registrationUri($event, '/check-in'))->assertUnprocessable();
    }

    public function test_a_player_only_ever_sees_their_own_registration(): void
    {
        $event = Event::factory()->create();
        $a = $this->makePlayer('a');
        $b = $this->makePlayer('b');
        $this->joinEvent($event, $a);

        Sanctum::actingAs($b);
        $this->getJson($this->registrationUri($event))->assertOk()->assertJsonPath('data', null);
        Sanctum::actingAs($a);
        $this->getJson($this->registrationUri($event))->assertOk()->assertJsonPath('data.status', 'registered');
    }

    public function test_my_registrations_lists_active_ones_soonest_first(): void
    {
        $a = $this->makePlayer('a');
        $later = Event::factory()->startingAt(now()->addDays(9))->create();
        $sooner = Event::factory()->startingAt(now()->addDays(3))->create();
        $gone = Event::factory()->startingAt(now()->addDays(5))->create();
        EventRegistration::factory()->create(['event_id' => $later->id, 'user_id' => $a->id, 'status' => 'registered']);
        EventRegistration::factory()->create(['event_id' => $sooner->id, 'user_id' => $a->id, 'status' => 'waitlisted']);
        EventRegistration::factory()->create(['event_id' => $gone->id, 'user_id' => $a->id, 'status' => 'cancelled']);

        Sanctum::actingAs($a);
        $res = $this->getJson('/api/me/registrations')->assertOk()->assertJsonCount(2, 'data');

        $this->assertSame([$sooner->slug, $later->slug], collect($res->json('data'))->pluck('event.slug')->all());
    }

    public function test_registration_actions_are_rate_limited_per_user(): void
    {
        $event = Event::factory()->create(['capacity' => 5]);
        $a = $this->makePlayer('a');
        Sanctum::actingAs($a);

        for ($i = 0; $i < 10; $i++) {
            $this->getJson($this->registrationUri($event)); // reads are not part of the registration limiter
        }
        for ($i = 0; $i < 10; $i++) {
            $this->postJson($this->registrationUri($event)); // 1st creates, later ones are 409s: all still count
        }

        $this->postJson($this->registrationUri($event))->assertStatus(429)->assertJsonPath('code', 'rate_limited');
    }
}

