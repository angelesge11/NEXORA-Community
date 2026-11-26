<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Event;
use App\Models\EventRegistration;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\MakesPlayers;
use Tests\TestCase;

class AdminEventTest extends TestCase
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

    private function payload(array $override = []): array
    {
        return $override + [
            'title' => 'Friday Night Cup',
            'description' => 'Bring snacks.',
            'game' => 'val',
            'mode' => '5v5',
            'starts_at' => now()->addDays(7)->toIso8601String(),
            'registration_opens_at' => now()->addDay()->toIso8601String(),
            'registration_closes_at' => now()->addDays(6)->toIso8601String(),
            'check_in_minutes' => 30,
            'capacity' => 8,
            'requires_approval' => false,
        ];
    }

    private function reg(Event $event, $user, string $status, int $queuedMinutes = 0): EventRegistration
    {
        return EventRegistration::factory()->create([
            'event_id' => $event->id, 'user_id' => $user->id, 'status' => $status, 'queued_at' => now()->addMinutes($queuedMinutes),
        ]);
    }

    private function statusOf(Event $event, $user): string
    {
        return EventRegistration::where('event_id', $event->id)->where('user_id', $user->id)->value('status');
    }

    // ---------------------------------------------------------------- authorization

    public function test_every_admin_endpoint_refuses_players_and_visitors(): void
    {
        $event = Event::factory()->create();
        $reg = $this->reg($event, $this->makePlayer('victim'), 'registered');
        $calls = [
            ['GET', '/api/admin/events'],
            ['POST', '/api/admin/events'],
            ['GET', "/api/admin/events/{$event->id}"],
            ['PATCH', "/api/admin/events/{$event->id}"],
            ['PATCH', "/api/admin/events/{$event->id}/status"],
            ['DELETE', "/api/admin/events/{$event->id}"],
            ['GET', "/api/admin/events/{$event->id}/registrations"],
            ['PATCH', "/api/admin/events/{$event->id}/registrations/{$reg->id}"],
            ['GET', '/api/admin/audit-logs'],
        ];

        foreach ($calls as [$method, $uri]) {
            $this->json($method, $uri)->assertUnauthorized();
        }

        Sanctum::actingAs($this->makePlayer('mallory'));
        foreach ($calls as [$method, $uri]) {
            $this->json($method, $uri, ['action' => 'remove', 'status' => 'cancelled'])->assertForbidden()->assertJsonPath('message', 'Forbidden.');
        }

        $this->assertSame('registered', $reg->fresh()->status, 'nothing changed');
        $this->assertSame('published', $event->fresh()->status);
    }

    // ---------------------------------------------------------------- create

    public function test_an_admin_creates_a_draft_event_and_it_is_audited(): void
    {
        $admin = $this->makeAdmin();
        Sanctum::actingAs($admin);

        $res = $this->postJson('/api/admin/events', $this->payload())->assertCreated()
            ->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('data.title', 'Friday Night Cup');

        $this->assertStringStartsWith('friday-night-cup-', $res->json('data.slug'));
        $event = Event::findOrFail($res->json('data.id'));
        $this->assertSame($admin->id, $event->created_by);
        $this->assertDatabaseHas('admin_audit_logs', ['admin_id' => $admin->id, 'action' => 'event.created', 'subject_type' => 'event', 'subject_id' => $event->id]);
    }

    public function test_protected_fields_cannot_be_set_when_creating(): void
    {
        Sanctum::actingAs($admin = $this->makeAdmin());

        $res = $this->postJson('/api/admin/events', $this->payload(['status' => 'published', 'slug' => 'hacked', 'created_by' => 999, 'id' => 999]))->assertCreated();

        $event = Event::findOrFail($res->json('data.id'));
        $this->assertSame('draft', $event->status);
        $this->assertNotSame('hacked', $event->slug);
        $this->assertSame($admin->id, $event->created_by);
        $this->assertNotSame(999, $event->id);
    }

    public function test_event_validation(): void
    {
        Sanctum::actingAs($this->makeAdmin());
        $cases = [
            'start in the past' => [['starts_at' => now()->subDay()->toIso8601String(), 'registration_opens_at' => now()->subDays(5)->toIso8601String(), 'registration_closes_at' => now()->subDays(2)->toIso8601String()], 'starts_at'],
            'closes after start' => [['registration_closes_at' => now()->addDays(8)->toIso8601String()], 'registration_closes_at'],
            'opens after it closes' => [['registration_opens_at' => now()->addDays(6)->toIso8601String(), 'registration_closes_at' => now()->addDays(2)->toIso8601String()], 'registration_closes_at'],
            'mode of another game' => [['game' => 'val', 'mode' => 'aram'], 'mode'],
            'unknown game' => [['game' => 'fortnite'], 'game'],
            'zero capacity' => [['capacity' => 0], 'capacity'],
            'huge capacity' => [['capacity' => 5000], 'capacity'],
            'short title' => [['title' => 'ab'], 'title'],
            'bad check-in minutes' => [['check_in_minutes' => 99999], 'check_in_minutes'],
            'game as an array' => [['game' => ['x']], 'game'],
        ];

        foreach ($cases as $name => [$override, $field]) {
            $this->postJson('/api/admin/events', $this->payload($override))->assertUnprocessable()->assertJsonValidationErrors($field);
        }
        $this->assertSame(0, Event::count(), 'nothing was created by the invalid requests');
    }

    public function test_game_and_mode_pairs_are_checked(): void
    {
        Sanctum::actingAs($this->makeAdmin());

        $this->postJson('/api/admin/events', $this->payload(['game' => 'lol', 'mode' => 'summoners_rift']))->assertCreated();
        $this->postJson('/api/admin/events', $this->payload(['game' => 'tft', 'mode' => 'double_up']))->assertCreated();
        $this->postJson('/api/admin/events', $this->payload(['game' => 'tft', 'mode' => '5v5']))->assertUnprocessable();
    }

    // ---------------------------------------------------------------- update

    public function test_update_changes_fields_and_is_audited(): void
    {
        $admin = $this->makeAdmin();
        $event = Event::factory()->create(['status' => 'draft', 'title' => 'Old title']);
        Sanctum::actingAs($admin);

        $this->patchJson("/api/admin/events/{$event->id}", ['title' => 'New title'])->assertOk()->assertJsonPath('data.title', 'New title');

        $this->assertSame('New title', $event->fresh()->title);
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'event.updated', 'subject_id' => $event->id]);
    }

    public function test_capacity_cannot_drop_below_the_players_already_registered(): void
    {
        $event = Event::factory()->create(['capacity' => 3]);
        foreach (['a', 'b', 'c'] as $n) {
            $this->reg($event, $this->makePlayer($n), 'registered');
        }
        Sanctum::actingAs($this->makeAdmin());

        $this->patchJson("/api/admin/events/{$event->id}", ['capacity' => 2])->assertUnprocessable()->assertJsonValidationErrors('capacity');
        $this->patchJson("/api/admin/events/{$event->id}", ['capacity' => 3])->assertOk();
    }

    public function test_game_cannot_change_once_players_have_registered(): void
    {
        $event = Event::factory()->create();
        $this->reg($event, $this->makePlayer('a'), 'registered');
        Sanctum::actingAs($this->makeAdmin());

        $this->patchJson("/api/admin/events/{$event->id}", ['game' => 'cs2'])->assertUnprocessable()->assertJsonValidationErrors('game');
    }

    public function test_raising_capacity_promotes_the_waitlist(): void
    {
        $event = Event::factory()->create(['capacity' => 1]);
        [$a, $b, $c] = [$this->makePlayer('a'), $this->makePlayer('b'), $this->makePlayer('c')];
        $this->reg($event, $a, 'registered', 0);
        $this->reg($event, $b, 'waitlisted', 1);
        $this->reg($event, $c, 'waitlisted', 2);
        Sanctum::actingAs($this->makeAdmin());

        $this->patchJson("/api/admin/events/{$event->id}", ['capacity' => 2])->assertOk();

        $this->assertSame('registered', $this->statusOf($event, $b));
        $this->assertSame('waitlisted', $this->statusOf($event, $c));
    }

    public function test_finished_and_cancelled_events_cannot_be_edited(): void
    {
        Sanctum::actingAs($this->makeAdmin());
        foreach (['cancelled', 'completed'] as $status) {
            $event = Event::factory()->create(['status' => $status]);
            $this->patchJson("/api/admin/events/{$event->id}", ['title' => 'Changed'])->assertUnprocessable();
        }
    }

    // ---------------------------------------------------------------- status, delete, list

    public function test_status_transitions(): void
    {
        $admin = $this->makeAdmin();
        Sanctum::actingAs($admin);
        $event = Event::factory()->create(['status' => 'draft']);
        $set = fn ($s) => $this->patchJson("/api/admin/events/{$event->id}/status", ['status' => $s]);

        $set('completed')->assertUnprocessable();             // draft -> completed is not allowed
        $set('draft')->assertUnprocessable();                 // nothing goes back to draft
        $set('published')->assertOk()->assertJsonPath('data.status', 'published');
        $set('completed')->assertOk()->assertJsonPath('data.status', 'completed');
        $set('published')->assertUnprocessable();             // finished events stay finished

        $this->assertDatabaseHas('admin_audit_logs', ['admin_id' => $admin->id, 'action' => 'event.status_changed', 'subject_id' => $event->id]);
    }

    public function test_only_drafts_can_be_deleted(): void
    {
        Sanctum::actingAs($this->makeAdmin());
        $draft = Event::factory()->create(['status' => 'draft']);
        $live = Event::factory()->create();

        $this->deleteJson("/api/admin/events/{$live->id}")->assertUnprocessable();
        $this->deleteJson("/api/admin/events/{$draft->id}")->assertNoContent();

        $this->assertModelMissing($draft);
        $this->assertModelExists($live);
    }

    public function test_the_admin_list_includes_drafts_and_pending_counts(): void
    {
        $draft = Event::factory()->create(['status' => 'draft']);
        $live = Event::factory()->create(['requires_approval' => true]);
        $this->reg($live, $this->makePlayer('a'), 'pending');
        Sanctum::actingAs($this->makeAdmin());

        $res = $this->getJson('/api/admin/events')->assertOk()->assertJsonCount(2, 'data');

        $liveRow = collect($res->json('data'))->firstWhere('id', $live->id);
        $this->assertSame(1, $liveRow['pending_count']);
        $this->assertContains($draft->id, collect($res->json('data'))->pluck('id')->all());
    }

    // ---------------------------------------------------------------- registrations

    public function test_the_registration_list_shows_organizers_what_they_need(): void
    {
        $event = Event::factory()->create();
        $a = $this->makePlayer('alpha');
        $this->reg($event, $a, 'registered');
        $this->reg($event, $this->makePlayer('beta'), 'pending');
        Sanctum::actingAs($this->makeAdmin());

        $res = $this->getJson("/api/admin/events/{$event->id}/registrations")->assertOk()->assertJsonCount(2, 'data');
        $row = collect($res->json('data'))->firstWhere('player.username', 'alpha');
        $this->assertSame('alpha_d', $row['player']['discord_username']);
        $this->assertSame('Alpha#0001', $row['player']['game_account']);

        $this->getJson("/api/admin/events/{$event->id}/registrations?status=pending")->assertJsonCount(1, 'data');
        $this->getJson("/api/admin/events/{$event->id}/registrations?status=bogus")->assertUnprocessable();
    }

    public function test_approving_gives_a_slot_or_a_waitlist_place(): void
    {
        $event = Event::factory()->create(['capacity' => 1, 'requires_approval' => true]);
        [$a, $b] = [$this->makePlayer('a'), $this->makePlayer('b')];
        $ra = $this->reg($event, $a, 'pending', 0);
        $rb = $this->reg($event, $b, 'pending', 1);
        Sanctum::actingAs($this->makeAdmin());
        $act = fn ($r, $action) => $this->patchJson("/api/admin/events/{$event->id}/registrations/{$r->id}", ['action' => $action]);

        $act($ra, 'approve')->assertOk()->assertJsonPath('data.status', 'registered');
        $act($rb, 'approve')->assertOk()->assertJsonPath('data.status', 'waitlisted')->assertJsonPath('data.waitlist_position', 1);
    }

    public function test_rejecting_a_registered_player_promotes_the_next_in_line_and_is_audited(): void
    {
        $event = Event::factory()->create(['capacity' => 1]);
        [$a, $b, $c] = [$this->makePlayer('a'), $this->makePlayer('b'), $this->makePlayer('c')];
        $ra = $this->reg($event, $a, 'registered', 0);
        $this->reg($event, $b, 'waitlisted', 1);
        $this->reg($event, $c, 'waitlisted', 2);
        $admin = $this->makeAdmin();
        Sanctum::actingAs($admin);

        $this->patchJson("/api/admin/events/{$event->id}/registrations/{$ra->id}", ['action' => 'reject'])->assertOk()->assertJsonPath('data.status', 'rejected');

        $this->assertSame('registered', $this->statusOf($event, $b));
        $this->assertSame('waitlisted', $this->statusOf($event, $c));
        $log = AuditLog::where('action', 'registration.reject')->firstOrFail();
        $this->assertSame($admin->id, $log->admin_id);
        $this->assertSame([$b->id], $log->metadata['auto_promoted_user_ids']);
        $this->assertSame($admin->id, $ra->fresh()->decided_by);
    }

    public function test_removing_a_player_frees_the_slot(): void
    {
        $event = Event::factory()->create(['capacity' => 1]);
        [$a, $b] = [$this->makePlayer('a'), $this->makePlayer('b')];
        $ra = $this->reg($event, $a, 'checked_in', 0);
        $this->reg($event, $b, 'waitlisted', 1);
        Sanctum::actingAs($this->makeAdmin());

        $this->patchJson("/api/admin/events/{$event->id}/registrations/{$ra->id}", ['action' => 'remove'])->assertOk()->assertJsonPath('data.status', 'cancelled');

        $this->assertSame('registered', $this->statusOf($event, $b));
    }

    public function test_promote_needs_a_free_slot(): void
    {
        $event = Event::factory()->create(['capacity' => 1]);
        $this->reg($event, $this->makePlayer('a'), 'registered', 0);
        $rb = $this->reg($event, $this->makePlayer('b'), 'waitlisted', 1);
        Sanctum::actingAs($this->makeAdmin());

        $this->patchJson("/api/admin/events/{$event->id}/registrations/{$rb->id}", ['action' => 'promote'])
            ->assertUnprocessable()->assertJsonPath('message', 'The event is full. Raise the capacity or free a slot first.');
        $this->assertSame('waitlisted', $rb->fresh()->status);
    }

    public function test_admins_can_check_players_in_and_undo_it(): void
    {
        $event = Event::factory()->create();
        $r = $this->reg($event, $this->makePlayer('a'), 'registered');
        Sanctum::actingAs($this->makeAdmin());
        $uri = "/api/admin/events/{$event->id}/registrations/{$r->id}";

        $this->patchJson($uri, ['action' => 'check_in'])->assertOk()->assertJsonPath('data.status', 'checked_in');
        $this->assertNotNull($r->fresh()->checked_in_at);
        $this->patchJson($uri, ['action' => 'undo_check_in'])->assertOk()->assertJsonPath('data.status', 'registered');
        $this->assertNull($r->fresh()->checked_in_at);
    }

    public function test_bad_actions_and_foreign_registrations_are_refused(): void
    {
        $event = Event::factory()->create();
        $other = Event::factory()->create();
        $mine = $this->reg($event, $this->makePlayer('a'), 'registered');
        $theirs = $this->reg($other, $this->makePlayer('b'), 'registered');
        Sanctum::actingAs($this->makeAdmin());

        $this->patchJson("/api/admin/events/{$event->id}/registrations/{$mine->id}", ['action' => 'explode'])->assertUnprocessable();
        $this->patchJson("/api/admin/events/{$event->id}/registrations/{$mine->id}", [])->assertUnprocessable();
        $this->patchJson("/api/admin/events/{$event->id}/registrations/{$mine->id}", ['action' => 'approve'])->assertUnprocessable(); // already registered
        // a registration that belongs to another event cannot be reached through this one
        $this->patchJson("/api/admin/events/{$event->id}/registrations/{$theirs->id}", ['action' => 'remove'])->assertNotFound();
        $this->assertSame('registered', $theirs->fresh()->status);
    }

    // ---------------------------------------------------------------- audit log

    public function test_the_audit_log_lists_changes_newest_first_with_who_did_them(): void
    {
        $admin = $this->makeAdmin('boss');
        Sanctum::actingAs($admin);
        $created = $this->postJson('/api/admin/events', $this->payload())->assertCreated()->json('data.id');
        $this->patchJson("/api/admin/events/{$created}/status", ['status' => 'published'])->assertOk();

        $res = $this->getJson('/api/admin/audit-logs')->assertOk();

        $this->assertSame(['event.status_changed', 'event.created'], collect($res->json('data'))->pluck('action')->all());
        $this->assertSame('Boss', $res->json('data.0.admin.display_name'));
    }
}

