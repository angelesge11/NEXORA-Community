<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\EventRegistration;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesPlayers;
use Tests\TestCase;

class EventPublicTest extends TestCase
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

    public function test_drafts_are_never_listed_or_shown(): void
    {
        $published = Event::factory()->create();
        $draft = Event::factory()->create(['status' => 'draft']);

        $this->getJson('/api/events')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.slug', $published->slug);
        $this->getJson("/api/events/{$draft->slug}")->assertNotFound();
        $this->getJson("/api/events/{$draft->slug}/participants")->assertNotFound();
        $this->getJson("/api/events/{$published->slug}")->assertOk();
    }

    public function test_listing_filters(): void
    {
        $upcoming = Event::factory()->startingAt(now()->addDays(3))->create();
        $ongoing = Event::factory()->startingAt(now()->subHour())->create();
        $done = Event::factory()->startingAt(now()->subDays(3))->create(['status' => 'completed']);
        $cancelled = Event::factory()->startingAt(now()->addDays(2))->create(['status' => 'cancelled']);
        $cs2 = Event::factory()->startingAt(now()->addDays(4))->create(['game' => 'cs2']);

        $slugs = fn ($res) => collect($res->json('data'))->pluck('slug')->all();

        $this->assertEqualsCanonicalizing([$upcoming->slug, $cs2->slug], $slugs($this->getJson('/api/events')));
        $this->assertSame([$ongoing->slug], $slugs($this->getJson('/api/events?when=ongoing')));
        $this->assertEqualsCanonicalizing([$done->slug, $cancelled->slug], $slugs($this->getJson('/api/events?when=past')));
        $this->assertSame([$cs2->slug], $slugs($this->getJson('/api/events?game=cs2')));
        $this->assertCount(5, $slugs($this->getJson('/api/events?when=all')));

        $this->getJson('/api/events?when=banana')->assertUnprocessable();
        $this->getJson('/api/events?game=fortnite')->assertUnprocessable();
    }

    public function test_event_detail_shows_counts_but_only_the_public_fields(): void
    {
        $event = Event::factory()->create(['capacity' => 3]);
        EventRegistration::factory()->count(2)->create(['event_id' => $event->id, 'status' => 'registered']);
        EventRegistration::factory()->create(['event_id' => $event->id, 'status' => 'checked_in']);
        EventRegistration::factory()->create(['event_id' => $event->id, 'status' => 'waitlisted']);
        EventRegistration::factory()->create(['event_id' => $event->id, 'status' => 'pending']);
        EventRegistration::factory()->create(['event_id' => $event->id, 'status' => 'rejected']);

        $res = $this->getJson("/api/events/{$event->slug}")->assertOk()
            ->assertJsonPath('data.registered_count', 3)
            ->assertJsonPath('data.waitlist_count', 1)
            ->assertJsonPath('data.spots_left', 0)
            ->assertJsonPath('data.registration_state', 'open');

        $this->assertEqualsCanonicalizing([
            'slug', 'title', 'description', 'game', 'game_label', 'mode', 'mode_label', 'status', 'starts_at',
            'registration_opens_at', 'registration_closes_at', 'check_in_opens_at', 'check_in_minutes', 'capacity',
            'requires_approval', 'registered_count', 'waitlist_count', 'spots_left', 'registration_state',
        ], array_keys($res->json('data')));
    }

    public function test_registration_state_reflects_the_window_and_status(): void
    {
        $later = Event::factory()->create(['registration_opens_at' => now()->addDay()]);
        $closed = Event::factory()->create(['registration_closes_at' => now()->subMinute()]);
        $cancelled = Event::factory()->create(['status' => 'cancelled']);

        $this->getJson("/api/events/{$later->slug}")->assertJsonPath('data.registration_state', 'opens_later');
        $this->getJson("/api/events/{$closed->slug}")->assertJsonPath('data.registration_state', 'closed');
        $this->getJson("/api/events/{$cancelled->slug}")->assertJsonPath('data.registration_state', 'cancelled');
    }

    public function test_participants_list_only_registered_and_checked_in_players_with_public_fields(): void
    {
        $event = Event::factory()->create(['capacity' => 10]);
        $reg = $this->makePlayer('regular');
        $checked = $this->makePlayer('checked');
        $waiting = $this->makePlayer('waiting');
        $pending = $this->makePlayer('pending');
        $rejected = $this->makePlayer('rejected');
        $left = $this->makePlayer('left');

        foreach ([[$reg, 'registered'], [$checked, 'checked_in'], [$waiting, 'waitlisted'], [$pending, 'pending'], [$rejected, 'rejected'], [$left, 'cancelled']] as [$user, $status]) {
            EventRegistration::factory()->create(['event_id' => $event->id, 'user_id' => $user->id, 'status' => $status]);
        }

        $res = $this->getJson("/api/events/{$event->slug}/participants")->assertOk()->assertJsonCount(2, 'data');

        $this->assertEqualsCanonicalizing(['regular', 'checked'], collect($res->json('data'))->pluck('username')->all());
        $this->assertEqualsCanonicalizing(['username', 'display_name', 'avatar_url', 'checked_in'], array_keys($res->json('data.0')));

        $body = $res->getContent();
        foreach (['waiting', 'pending', 'rejected', 'left', 'discord', $reg->discord_id] as $leak) {
            $this->assertStringNotContainsString($leak, $body);
        }
    }
}
