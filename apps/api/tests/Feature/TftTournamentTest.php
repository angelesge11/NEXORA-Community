<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Event;
use App\Models\EventRegistration;
use App\Models\Tournament;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\MakesPlayers;
use Tests\Concerns\MakesTournaments;
use Tests\TestCase;

class TftTournamentTest extends TestCase
{
    use MakesPlayers, MakesTournaments, RefreshDatabase;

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

    private function asAdmin(): void
    {
        Sanctum::actingAs($this->makeAdmin('boss'));
    }

    private function openTournament(Event $event, array $rules = []): array
    {
        return $this->postJson($this->base($event), $rules)->assertCreated()->json('data');
    }

    private function draw(Event $event, ?int $seed = null): array
    {
        return $this->postJson($this->base($event).'/rounds', $seed ? ['seed' => $seed] : [])->assertCreated()->json('data');
    }

    private function round(array $data, int $number): array
    {
        return collect($data['rounds'])->firstWhere('number', $number);
    }

    /** Enter results in every lobby of a round (best first, in the order given by $best or the listed order) and publish it. */
    private function finishRound(Event $event, array $data, int $number, ?callable $best = null): array
    {
        $round = $this->round($data, $number);
        foreach ($round['lobbies'] as $lobby) {
            $ordered = $best ? $best($lobby['participants']) : array_column($lobby['participants'], 'id');
            $results = [];
            foreach ($ordered as $i => $id) {
                $results[] = ['participant_id' => $id, 'outcome' => 'placed', 'placement' => $i + 1];
            }
            $this->putJson($this->base($event)."/rounds/{$round['id']}/lobbies/{$lobby['id']}/results", ['results' => $results])->assertOk();
        }

        return $this->postJson($this->base($event)."/rounds/{$round['id']}/publish")->assertOk()->json('data');
    }

    private function usernames(array $lobby): array
    {
        return array_column(array_column($lobby['participants'], 'entrant'), 'username');
    }

    // ------------------------------------------------------------ authorization

    private function everyEndpoint(array $f): array
    {
        $b = $this->base($f['event']);
        $r = $f['round']->id;
        $l = $f['lobby']->id;
        $p = $f['participant']->id;
        $d = $f['duo']->id; // a real duo, so a missing record can never turn the expected 403 into a 404

        return [
            ['GET', $b], ['POST', $b], ['PATCH', $b], ['DELETE', $b], ['GET', "$b/eligible"],
            ['POST', "$b/duos"], ['POST', "$b/duos/auto"], ['DELETE', "$b/duos/$d"],
            ['POST', "$b/rounds"], ['DELETE', "$b/rounds/$r"], ['POST', "$b/rounds/$r/publish"], ['POST', "$b/rounds/$r/reopen"],
            ['PUT', "$b/rounds/$r/lobbies/$l/results"], ['DELETE', "$b/rounds/$r/lobbies/$l/results"],
            ['POST', "$b/rounds/$r/lobbies/$l/participants"], ['PATCH', "$b/participants/$p"], ['DELETE', "$b/participants/$p"],
        ];
    }

    public function test_every_tournament_endpoint_refuses_visitors(): void
    {
        foreach ($this->everyEndpoint($this->fixture('double_up')) as [$method, $uri]) {
            $this->json($method, $uri)->assertUnauthorized();
        }
    }

    public function test_every_tournament_endpoint_refuses_players_and_changes_nothing(): void
    {
        $f = $this->fixture('double_up');
        $before = [Tournament::count(), \App\Models\TournamentRound::count(), \App\Models\LobbyParticipant::count()];
        Sanctum::actingAs($this->makePlayer('mallory', null));

        foreach ($this->everyEndpoint($f) as [$method, $uri]) {
            $this->json($method, $uri, ['rounds' => 1, 'results' => [], 'lobby_id' => 1])->assertForbidden();
        }

        $this->assertSame($before, [Tournament::count(), \App\Models\TournamentRound::count(), \App\Models\LobbyParticipant::count()]);
    }

    // ------------------------------------------------------------ setup

    public function test_an_event_without_a_tournament_reports_null(): void
    {
        $this->asAdmin();
        $event = $this->tftEvent();

        $this->getJson($this->base($event))->assertOk()->assertJsonPath('data', null);
    }

    public function test_creating_a_solo_tournament_uses_the_default_rules(): void
    {
        $this->asAdmin();
        $event = $this->tftEvent('solo');

        $data = $this->openTournament($event);

        $this->assertSame('tft_solo', $data['format']);
        $this->assertSame('setup', $data['status']);
        $this->assertSame(['rounds' => 4, 'points' => [8, 7, 6, 5, 4, 3, 2, 1]], $data['rules']);
        $this->assertSame(8, $data['lobby_max']);
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'tournament.created', 'subject_type' => 'tournament']);
    }

    public function test_a_double_up_event_gets_the_double_up_format_and_points(): void
    {
        $this->asAdmin();
        $data = $this->openTournament($this->tftEvent('double_up'));

        $this->assertSame('tft_double_up', $data['format']);
        $this->assertSame([4, 3, 2, 1], $data['rules']['points']);
        $this->assertSame(4, $data['lobby_max']);
    }

    public function test_custom_rules_are_stored_and_bad_rules_are_refused(): void
    {
        $this->asAdmin();
        $event = $this->tftEvent();

        $this->postJson($this->base($event), ['rounds' => 13])->assertUnprocessable();
        $this->postJson($this->base($event), ['points' => [8, 7, 6]])->assertUnprocessable();
        $this->postJson($this->base($event), ['points' => [1, 2, 3, 4, 5, 6, 7, 8]])->assertUnprocessable();
        $this->postJson($this->base($event), ['points' => 'lots'])->assertUnprocessable();
        $this->assertSame(0, Tournament::count());

        $data = $this->openTournament($event, ['rounds' => 3, 'points' => [10, 8, 6, 5, 4, 3, 2, 1]]);
        $this->assertSame(3, $data['rules']['rounds']);
        $this->assertSame(10, $data['rules']['points'][0]);
    }

    public function test_only_published_teamfight_tactics_events_can_have_a_tournament(): void
    {
        $this->asAdmin();
        $draft = $this->tftEvent('solo', ['status' => 'draft']);
        $val = Event::factory()->create(['game' => 'val', 'mode' => '5v5']);
        $event = $this->tftEvent();

        $this->postJson($this->base($draft))->assertUnprocessable();
        $this->postJson($this->base($val))->assertUnprocessable();
        $this->openTournament($event);
        $this->postJson($this->base($event))->assertStatus(409);
    }

    public function test_rules_can_change_only_before_the_first_round(): void
    {
        $this->asAdmin();
        $event = $this->tftEvent();
        $this->crowd($event, 8);
        $this->openTournament($event);

        $this->patchJson($this->base($event), ['rounds' => 2])->assertOk()->assertJsonPath('data.rules.rounds', 2);
        $this->draw($event, 1);
        $this->patchJson($this->base($event), ['rounds' => 3])->assertUnprocessable();
        $this->deleteJson($this->base($event))->assertUnprocessable();
    }

    public function test_a_tournament_without_rounds_can_be_deleted(): void
    {
        $this->asAdmin();
        $event = $this->tftEvent();
        $this->openTournament($event);

        $this->deleteJson($this->base($event))->assertNoContent();
        $this->getJson($this->base($event))->assertJsonPath('data', null);
    }

    // ------------------------------------------------------------ round 1

    public function test_round_one_draws_checked_in_players_only(): void
    {
        $this->asAdmin();
        $event = $this->tftEvent();
        $in = $this->crowd($event, 20, 'pl');
        $this->crowd($event, 3, 'late', 'registered');
        $this->openTournament($event);

        $data = $this->draw($event, 42);

        $round = $this->round($data, 1);
        $this->assertSame('draft', $round['status']);
        $this->assertSame([7, 7, 6], array_map(fn ($l) => count($l['participants']), $round['lobbies']));
        $drawn = collect($round['lobbies'])->flatMap(fn ($l) => array_column(array_column($l['participants'], 'entrant'), 'user_id'))->sort()->values()->all();
        $this->assertSame(collect($in)->pluck('id')->sort()->values()->all(), $drawn, 'exactly the checked-in players, each once');
        $this->assertSame('running', $data['status']);
        $this->assertSame([false, false, false], array_column($round['lobbies'], 'undersized'));
    }

    public function test_small_lobbies_are_flagged_for_the_organizer(): void
    {
        $this->asAdmin();
        $event = $this->tftEvent();
        $this->crowd($event, 9);
        $this->openTournament($event);

        $round = $this->round($this->draw($event, 1), 1);

        $this->assertSame([5, 4], array_map(fn ($l) => count($l['participants']), $round['lobbies']));
        $this->assertSame([true, true], array_column($round['lobbies'], 'undersized'));
    }

    public function test_the_same_seed_repeats_the_same_draw(): void
    {
        $this->asAdmin();
        $event = $this->tftEvent();
        $this->crowd($event, 24);
        $this->openTournament($event);
        $draw = function (int $seed) use ($event) {
            $data = $this->draw($event, $seed);
            $round = $this->round($data, 1);
            $lobbies = array_map(fn ($l) => $this->usernames($l), $round['lobbies']);
            $this->deleteJson($this->base($event)."/rounds/{$round['id']}")->assertOk();

            return $lobbies;
        };

        $this->assertSame($draw(7), $draw(7));
        $this->assertNotSame($draw(7), $draw(8));
    }

    public function test_generation_preconditions(): void
    {
        $this->asAdmin();
        $event = $this->tftEvent();
        $this->crowd($event, 1);
        $this->openTournament($event, ['rounds' => 1]);

        $this->postJson($this->base($event).'/rounds')->assertUnprocessable(); // one player is not a lobby

        $this->crowd($event, 8, 'more');
        $data = $this->draw($event, 1);
        $this->postJson($this->base($event).'/rounds')->assertUnprocessable()
            ->assertJsonPath('message', 'Publish the current round before generating the next one.');

        $this->finishRound($event, $data, 1);
        $this->postJson($this->base($event).'/rounds')->assertUnprocessable()
            ->assertJsonPath('message', 'Every round for this tournament has already been generated.');
    }

    // ------------------------------------------------------------ results

    public function test_results_are_scored_from_the_points_table(): void
    {
        $this->asAdmin();
        $event = $this->tftEvent();
        $this->crowd($event, 8);
        $this->openTournament($event);
        $data = $this->draw($event, 1);
        $round = $this->round($data, 1);
        $lobby = $round['lobbies'][0];
        $ids = array_column($lobby['participants'], 'id');
        $results = array_map(fn ($id, $i) => ['participant_id' => $id, 'outcome' => 'placed', 'placement' => $i + 1], $ids, array_keys($ids));

        $res = $this->putJson($this->base($event)."/rounds/{$round['id']}/lobbies/{$lobby['id']}/results", ['results' => $results])->assertOk();

        $points = array_column($this->round($res->json('data'), 1)['lobbies'][0]['participants'], 'points');
        $this->assertSame([8, 7, 6, 5, 4, 3, 2, 1], $points);
    }

    public function test_bad_results_are_refused_and_change_nothing(): void
    {
        $this->asAdmin();
        $event = $this->tftEvent();
        $this->crowd($event, 8);
        $this->openTournament($event);
        $round = $this->round($this->draw($event, 1), 1);
        $lobby = $round['lobbies'][0];
        $ids = array_column($lobby['participants'], 'id');
        $url = $this->base($event)."/rounds/{$round['id']}/lobbies/{$lobby['id']}/results";
        $placed = fn (array $list) => array_map(fn ($id, $i) => ['participant_id' => $id, 'outcome' => 'placed', 'placement' => $i + 1], $list, array_keys($list));

        $duplicate = $placed($ids);
        $duplicate[1]['placement'] = 1;
        $this->putJson($url, ['results' => $duplicate])->assertUnprocessable();

        $this->putJson($url, ['results' => array_slice($placed($ids), 0, 7)])->assertUnprocessable();            // someone missing
        $this->putJson($url, ['results' => [['participant_id' => 999999, 'outcome' => 'no_show'] + ['placement' => null]]])->assertUnprocessable();

        $tooHigh = $placed($ids);
        $tooHigh[0]['placement'] = 9;
        $this->putJson($url, ['results' => $tooHigh])->assertUnprocessable();

        $noPlacement = $placed($ids);
        unset($noPlacement[0]['placement']);
        $this->putJson($url, ['results' => $noPlacement])->assertUnprocessable();

        $this->putJson($url, [])->assertUnprocessable();

        $after = $this->getJson($this->base($event))->json('data');
        $this->assertSame(['pending'], array_unique(array_column($this->round($after, 1)['lobbies'][0]['participants'], 'outcome')));
    }

    public function test_a_published_round_rejects_result_changes(): void
    {
        $this->asAdmin();
        $event = $this->tftEvent();
        $this->crowd($event, 8);
        $this->openTournament($event);
        $data = $this->finishRound($event, $this->draw($event, 1), 1);
        $round = $this->round($data, 1);
        $lobby = $round['lobbies'][0];

        $this->putJson($this->base($event)."/rounds/{$round['id']}/lobbies/{$lobby['id']}/results", ['results' => [['participant_id' => $lobby['participants'][0]['id'], 'outcome' => 'no_show']]])
            ->assertUnprocessable();
    }

    public function test_results_can_be_corrected_including_swapping_two_placements(): void
    {
        $this->asAdmin();
        $event = $this->tftEvent();
        $this->crowd($event, 8);
        $this->openTournament($event);
        $round = $this->round($this->draw($event, 1), 1);
        $lobby = $round['lobbies'][0];
        $ids = array_column($lobby['participants'], 'id');
        $url = $this->base($event)."/rounds/{$round['id']}/lobbies/{$lobby['id']}/results";
        $order = fn (array $list) => array_map(fn ($id, $i) => ['participant_id' => $id, 'outcome' => 'placed', 'placement' => $i + 1], $list, array_keys($list));

        $this->putJson($url, ['results' => $order($ids)])->assertOk();
        $swapped = $ids;
        [$swapped[0], $swapped[1]] = [$swapped[1], $swapped[0]];
        $res = $this->putJson($url, ['results' => $order($swapped)])->assertOk();

        $byId = collect($this->round($res->json('data'), 1)['lobbies'][0]['participants'])->keyBy('id');
        $this->assertSame(1, $byId[$ids[1]]['placement']);
        $this->assertSame(2, $byId[$ids[0]]['placement']);
        // everyone else must keep the result they had: an unchanged result must not be lost by the re-save
        foreach (range(2, 7) as $i) {
            $this->assertSame($i + 1, $byId[$ids[$i]]['placement'], "player {$i} lost their placement");
            $this->assertSame('placed', $byId[$ids[$i]]['outcome']);
            $this->assertSame(8 - $i, $byId[$ids[$i]]['points']);
        }

        // and saving the very same results again changes nothing
        $again = $this->putJson($url, ['results' => $order($swapped)])->assertOk();
        $this->assertSame(
            array_column($this->round($res->json('data'), 1)['lobbies'][0]['participants'], 'points', 'id'),
            array_column($this->round($again->json('data'), 1)['lobbies'][0]['participants'], 'points', 'id')
        );
    }

    public function test_results_can_be_cleared(): void
    {
        $this->asAdmin();
        $event = $this->tftEvent();
        $this->crowd($event, 8);
        $this->openTournament($event);
        $data = $this->draw($event, 1);
        $round = $this->round($data, 1);
        $lobby = $round['lobbies'][0];
        $ids = array_column($lobby['participants'], 'id');
        $url = $this->base($event)."/rounds/{$round['id']}/lobbies/{$lobby['id']}/results";
        $this->putJson($url, ['results' => array_map(fn ($id, $i) => ['participant_id' => $id, 'outcome' => 'placed', 'placement' => $i + 1], $ids, array_keys($ids))])->assertOk();

        $res = $this->deleteJson($url)->assertOk();

        $this->assertSame(['pending'], array_unique(array_column($this->round($res->json('data'), 1)['lobbies'][0]['participants'], 'outcome')));
    }

    // ------------------------------------------------------------ publishing and the public view

    public function test_publishing_needs_every_result(): void
    {
        $this->asAdmin();
        $event = $this->tftEvent();
        $this->crowd($event, 16);
        $this->openTournament($event);
        $data = $this->draw($event, 1);
        $round = $this->round($data, 1);
        $first = $round['lobbies'][0];
        $ids = array_column($first['participants'], 'id');
        $this->putJson($this->base($event)."/rounds/{$round['id']}/lobbies/{$first['id']}/results", ['results' => array_map(fn ($id, $i) => ['participant_id' => $id, 'outcome' => 'placed', 'placement' => $i + 1], $ids, array_keys($ids))])->assertOk();

        $this->postJson($this->base($event)."/rounds/{$round['id']}/publish")->assertUnprocessable()
            ->assertJsonPath('message', 'Enter a result for every player before publishing (8 still missing).');

        $this->assertSame([], $this->getJson("/api/events/{$event->slug}/standings")->json('data.entries'), 'nothing is public until a round is published');
    }

    public function test_the_public_sees_assignments_at_once_but_results_only_after_publishing(): void
    {
        $this->asAdmin();
        $event = $this->tftEvent();
        $this->crowd($event, 8);
        $this->openTournament($event);
        $data = $this->draw($event, 1);
        $round = $this->round($data, 1);
        $lobby = $round['lobbies'][0];
        $ids = array_column($lobby['participants'], 'id');
        $this->putJson($this->base($event)."/rounds/{$round['id']}/lobbies/{$lobby['id']}/results", ['results' => array_map(fn ($id, $i) => ['participant_id' => $id, 'outcome' => 'placed', 'placement' => $i + 1], $ids, array_keys($ids))])->assertOk();

        $draft = $this->getJson("/api/events/{$event->slug}/tournament")->assertOk();
        $participants = $draft->json('data.rounds.0.lobbies.0.participants');
        $this->assertCount(8, $participants);
        $this->assertSame([null], array_unique(array_column($participants, 'placement')), 'draft results stay hidden');
        $this->assertSame([null], array_unique(array_column($participants, 'points')));

        $this->postJson($this->base($event)."/rounds/{$round['id']}/publish")->assertOk();

        $published = $this->getJson("/api/events/{$event->slug}/tournament")->json('data.rounds.0.lobbies.0.participants');
        $this->assertSame([1, 2, 3, 4, 5, 6, 7, 8], array_column($published, 'placement'));
    }

    public function test_public_tournament_data_contains_no_private_fields(): void
    {
        $this->asAdmin();
        $event = $this->tftEvent();
        $this->crowd($event, 8);
        $this->openTournament($event);
        $this->finishRound($event, $this->draw($event, 1), 1);

        foreach (["/api/events/{$event->slug}/tournament", "/api/events/{$event->slug}/standings"] as $url) {
            $body = $this->getJson($url)->assertOk()->getContent();
            foreach (['user_id', 'discord', '_d"', 'game_account', 'Pl1#0001', '"id"'] as $leak) {
                $this->assertStringNotContainsString($leak, $body, "$url leaks $leak");
            }
        }
    }

    public function test_events_without_a_tournament_and_drafts_are_handled_publicly(): void
    {
        $event = $this->tftEvent();
        $draft = $this->tftEvent('solo', ['status' => 'draft']);

        $this->getJson("/api/events/{$event->slug}/tournament")->assertOk()->assertJsonPath('data', null);
        $this->getJson("/api/events/{$event->slug}/standings")->assertOk()->assertJsonPath('data', null);
        $this->getJson("/api/events/{$draft->slug}/tournament")->assertNotFound();
    }

    public function test_standings_are_ranked_with_the_agreed_tie_breakers(): void
    {
        $this->asAdmin();
        $event = $this->tftEvent();
        $this->crowd($event, 8);
        $this->openTournament($event, ['rounds' => 2]);
        $this->finishRound($event, $this->draw($event, 1), 1);

        $std = $this->getJson("/api/events/{$event->slug}/standings")->assertOk()->json('data');

        $this->assertSame(1, $std['rounds_published']);
        $this->assertSame([1, 2, 3, 4, 5, 6, 7, 8], array_column($std['entries'], 'rank'));
        $this->assertSame([8, 7, 6, 5, 4, 3, 2, 1], array_column($std['entries'], 'points'));
        $this->assertSame([1, 2], [$std['entries'][0]['firsts'], $std['entries'][1]['seconds']]);
    }

    // ------------------------------------------------------------ later rounds

    public function test_round_two_is_seeded_from_the_standings_in_snake_order(): void
    {
        $this->asAdmin();
        $event = $this->tftEvent();
        $this->crowd($event, 16);
        $this->openTournament($event, ['rounds' => 3]);
        $data = $this->finishRound($event, $this->draw($event, 5), 1);

        $ranked = array_column(array_column($this->getJson("/api/events/{$event->slug}/standings")->json('data.entries'), 'entrant'), 'username');
        $round2 = $this->round($this->draw($event), 2);
        $lobbies = array_map(fn ($l) => $this->usernames($l), $round2['lobbies']);

        $this->assertCount(2, $lobbies);
        $pick = fn (array $positions) => collect($positions)->map(fn ($i) => $ranked[$i])->sort()->values()->all();
        $this->assertSame($pick([0, 3, 4, 7, 8, 11, 12, 15]), collect($lobbies[0])->sort()->values()->all(), 'lobby 1 holds ranks 1,4,5,8,9,12,13,16');
        $this->assertSame($pick([1, 2, 5, 6, 9, 10, 13, 14]), collect($lobbies[1])->sort()->values()->all(), 'lobby 2 holds ranks 2,3,6,7,10,11,14,15');
        $this->assertNotNull($data);
    }

    public function test_disqualified_players_drop_out_and_no_shows_stay_in(): void
    {
        $this->asAdmin();
        $event = $this->tftEvent();
        $this->crowd($event, 16);
        $this->openTournament($event, ['rounds' => 3]);
        $data = $this->draw($event, 3);
        $round = $this->round($data, 1);

        $dq = $noShow = null;
        foreach ($round['lobbies'] as $n => $lobby) {
            $ids = array_column($lobby['participants'], 'id');
            $results = [];
            foreach ($ids as $i => $id) {
                if ($n === 0 && $i === 6) { $results[] = ['participant_id' => $id, 'outcome' => 'disqualified', 'placement' => null]; $dq = $lobby['participants'][$i]['entrant']['username']; continue; }
                if ($n === 0 && $i === 7) { $results[] = ['participant_id' => $id, 'outcome' => 'no_show', 'placement' => null]; $noShow = $lobby['participants'][$i]['entrant']['username']; continue; }
                $results[] = ['participant_id' => $id, 'outcome' => 'placed', 'placement' => $i + 1];
            }
            $this->putJson($this->base($event)."/rounds/{$round['id']}/lobbies/{$lobby['id']}/results", ['results' => $results])->assertOk();
        }
        $this->postJson($this->base($event)."/rounds/{$round['id']}/publish")->assertOk();

        $round2 = $this->round($this->draw($event), 2);
        $names = collect($round2['lobbies'])->flatMap(fn ($l) => $this->usernames($l))->all();

        $this->assertCount(15, $names);
        $this->assertNotContains($dq, $names);
        $this->assertContains($noShow, $names);
    }

    public function test_the_last_published_round_completes_the_tournament_and_reopening_undoes_it(): void
    {
        $this->asAdmin();
        $event = $this->tftEvent();
        $this->crowd($event, 8);
        $this->openTournament($event, ['rounds' => 1]);

        $done = $this->finishRound($event, $this->draw($event, 1), 1);
        $this->assertSame('completed', $done['status']);

        $round = $this->round($done, 1);
        $reopened = $this->postJson($this->base($event)."/rounds/{$round['id']}/reopen")->assertOk()->json('data');
        $this->assertSame('running', $reopened['status']);
        $this->assertSame('draft', $this->round($reopened, 1)['status']);
        $this->assertSame([], $this->getJson("/api/events/{$event->slug}/standings")->json('data.entries'), 'a reopened round leaves the standings');
    }

    public function test_only_the_latest_round_can_be_reopened(): void
    {
        $this->asAdmin();
        $event = $this->tftEvent();
        $this->crowd($event, 8);
        $this->openTournament($event, ['rounds' => 3]);
        $data = $this->finishRound($event, $this->draw($event, 1), 1);
        $this->draw($event);

        $this->postJson($this->base($event)."/rounds/{$this->round($data, 1)['id']}/reopen")->assertUnprocessable()
            ->assertJsonPath('message', 'Only the latest round can be reopened.');
    }

    public function test_a_draft_round_can_be_discarded_only_when_it_has_no_results(): void
    {
        $this->asAdmin();
        $event = $this->tftEvent();
        $this->crowd($event, 8);
        $this->openTournament($event);
        $round = $this->round($this->draw($event, 1), 1);
        $lobby = $round['lobbies'][0];
        $ids = array_column($lobby['participants'], 'id');
        $url = $this->base($event)."/rounds/{$round['id']}/lobbies/{$lobby['id']}/results";
        $this->putJson($url, ['results' => array_map(fn ($id, $i) => ['participant_id' => $id, 'outcome' => 'placed', 'placement' => $i + 1], $ids, array_keys($ids))])->assertOk();

        $this->deleteJson($this->base($event)."/rounds/{$round['id']}")->assertUnprocessable();
        $this->deleteJson($url)->assertOk();
        $this->deleteJson($this->base($event)."/rounds/{$round['id']}")->assertOk()->assertJsonPath('data.status', 'setup');
    }

    public function test_a_published_round_cannot_be_discarded(): void
    {
        $this->asAdmin();
        $event = $this->tftEvent();
        $this->crowd($event, 8);
        $this->openTournament($event);
        $data = $this->finishRound($event, $this->draw($event, 1), 1);

        $this->deleteJson($this->base($event)."/rounds/{$this->round($data, 1)['id']}")->assertUnprocessable();
    }

    // ------------------------------------------------------------ manual lobby changes

    public function test_an_organizer_can_add_move_and_remove_players_before_results(): void
    {
        $this->asAdmin();
        $event = $this->tftEvent();
        $this->crowd($event, 12);
        $extra = $this->crowd($event, 1, 'extra', 'registered')[0];
        $stranger = $this->makePlayer('stranger', 'tft');
        $this->openTournament($event);
        $data = $this->draw($event, 1);
        $round = $this->round($data, 1);
        [$a, $b] = $round['lobbies'];
        $add = fn (int $lobbyId, int $userId) => $this->postJson($this->base($event)."/rounds/{$round['id']}/lobbies/{$lobbyId}/participants", ['user_id' => $userId]);

        $add($a['id'], $extra->id)->assertCreated();
        $add($a['id'], $stranger->id)->assertUnprocessable();       // not registered
        $add($b['id'], $extra->id)->assertUnprocessable();          // already in a lobby this round

        $moved = $a['participants'][0]['id'];
        $this->patchJson($this->base($event)."/participants/{$moved}", ['lobby_id' => $b['id']])->assertOk();
        $now = $this->round($this->getJson($this->base($event))->json('data'), 1);
        $this->assertSame([6, 7], array_map(fn ($l) => count($l['participants']), $now['lobbies']));

        $this->deleteJson($this->base($event)."/participants/{$moved}")->assertOk();
        $now = $this->round($this->getJson($this->base($event))->json('data'), 1);
        $this->assertSame([6, 6], array_map(fn ($l) => count($l['participants']), $now['lobbies']));
    }

    public function test_a_full_lobby_refuses_more_players(): void
    {
        $this->asAdmin();
        $event = $this->tftEvent();
        $this->crowd($event, 16);
        $extra = $this->crowd($event, 1, 'extra', 'registered')[0];
        $this->openTournament($event);
        $round = $this->round($this->draw($event, 1), 1);

        $this->postJson($this->base($event)."/rounds/{$round['id']}/lobbies/{$round['lobbies'][0]['id']}/participants", ['user_id' => $extra->id])
            ->assertUnprocessable()->assertJsonPath('message', 'This lobby is full.');
    }

    public function test_lobbies_cannot_be_changed_once_results_are_entered(): void
    {
        $this->asAdmin();
        $event = $this->tftEvent();
        $this->crowd($event, 12);
        $extra = $this->crowd($event, 1, 'extra', 'registered')[0];
        $this->openTournament($event);
        $round = $this->round($this->draw($event, 1), 1);
        $lobby = $round['lobbies'][0];
        $ids = array_column($lobby['participants'], 'id');
        $this->putJson($this->base($event)."/rounds/{$round['id']}/lobbies/{$lobby['id']}/results", ['results' => array_map(fn ($id, $i) => ['participant_id' => $id, 'outcome' => 'placed', 'placement' => $i + 1], $ids, array_keys($ids))])->assertOk();

        $this->postJson($this->base($event)."/rounds/{$round['id']}/lobbies/{$lobby['id']}/participants", ['user_id' => $extra->id])->assertUnprocessable();
        $this->deleteJson($this->base($event)."/participants/{$ids[0]}")->assertUnprocessable();
        $this->patchJson($this->base($event)."/participants/{$ids[0]}", ['lobby_id' => $round['lobbies'][1]['id']])->assertUnprocessable();
    }

    public function test_the_eligible_list_shows_registered_and_checked_in_players_with_their_in_game_names(): void
    {
        $this->asAdmin();
        $event = $this->tftEvent();
        $this->crowd($event, 2);
        $this->crowd($event, 1, 'reg', 'registered');
        $this->crowd($event, 1, 'gone', 'cancelled');
        $this->openTournament($event);

        $list = $this->getJson($this->base($event).'/eligible')->assertOk()->json('data');

        $this->assertCount(3, $list);
        $this->assertSame('Pl1#0001', collect($list)->firstWhere('username', 'pl1')['game_account']);
        $this->assertNotContains('gone1', array_column($list, 'username'));
    }

    // ------------------------------------------------------------ audit

    public function test_every_organizer_action_is_audited(): void
    {
        $this->asAdmin();
        $event = $this->tftEvent();
        $this->crowd($event, 8);
        $this->openTournament($event);
        $this->finishRound($event, $this->draw($event, 1), 1);

        $actions = AuditLog::query()->pluck('action')->all();
        foreach (['tournament.created', 'round.generated', 'lobby.results_saved', 'round.published'] as $expected) {
            $this->assertContains($expected, $actions);
        }
    }

    public function test_a_wrong_round_or_lobby_in_the_url_is_not_found(): void
    {
        $f = $this->fixture('solo', 8, 'a');
        $other = $this->fixture('solo', 8, 'b');
        Sanctum::actingAs($f['admin']);

        // a lobby from another tournament addressed through this event
        $this->putJson($this->base($f['event'])."/rounds/{$f['round']->id}/lobbies/{$other['lobby']->id}/results", ['results' => [['participant_id' => 1, 'outcome' => 'no_show']]])->assertNotFound();
        // a round from another tournament addressed through this event
        $this->postJson($this->base($f['event'])."/rounds/{$other['round']->id}/publish")->assertNotFound();
    }
}
