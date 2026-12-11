<?php

namespace Tests\Feature;

use App\Models\Duo;
use App\Models\DuoMember;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\MakesPlayers;
use Tests\Concerns\MakesTournaments;
use Tests\TestCase;

class TftDoubleUpTest extends TestCase
{
    use MakesPlayers, MakesTournaments, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-01 12:00:00', 'UTC'));
        Sanctum::actingAs($this->makeAdmin('boss'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function open(string $mode = 'double_up', array $rules = []): array
    {
        $event = $this->tftEvent($mode);
        $this->postJson($this->base($event), $rules)->assertCreated();

        return [$event, $this->base($event)];
    }

    private function data(string $base): array
    {
        return $this->getJson($base)->json('data');
    }

    private function roundOf(array $data, int $number): array
    {
        return collect($data['rounds'])->firstWhere('number', $number);
    }

    private function finish(string $base, array $data, int $number): array
    {
        $round = $this->roundOf($data, $number);
        foreach ($round['lobbies'] as $lobby) {
            $results = [];
            foreach (array_column($lobby['participants'], 'id') as $i => $id) {
                $results[] = ['participant_id' => $id, 'outcome' => 'placed', 'placement' => $i + 1];
            }
            $this->putJson("$base/rounds/{$round['id']}/lobbies/{$lobby['id']}/results", ['results' => $results])->assertOk();
        }

        return $this->postJson("$base/rounds/{$round['id']}/publish")->assertOk()->json('data');
    }

    // ------------------------------------------------------------ forming duos

    public function test_organizers_form_a_duo_by_hand(): void
    {
        [$event, $base] = $this->open();
        [$a, $b, $c, $d] = $this->crowd($event, 4);

        $res = $this->postJson("$base/duos", ['user_ids' => [$a->id, $b->id], 'name' => 'Team Alpha'])->assertCreated();

        $duos = $res->json('data.duos');
        $this->assertCount(1, $duos);
        $this->assertSame('Team Alpha', $duos[0]['name']);
        $this->assertCount(2, $duos[0]['members']);
        $this->assertEqualsCanonicalizing(['pl3', 'pl4'], array_column($res->json('data.unpaired'), 'username'));
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'duo.created']);
        $this->assertNotNull($c);
        $this->assertNotNull($d);
    }

    public function test_bad_duos_are_refused(): void
    {
        [$event, $base] = $this->open();
        [$a, $b, $c] = $this->crowd($event, 3);
        $stranger = $this->makePlayer('stranger', 'tft');
        $this->postJson("$base/duos", ['user_ids' => [$a->id, $b->id]])->assertCreated();

        $this->postJson("$base/duos", ['user_ids' => [$c->id, $c->id]])->assertUnprocessable();           // the same player twice
        $this->postJson("$base/duos", ['user_ids' => [$c->id, $stranger->id]])->assertUnprocessable();    // not registered
        $this->postJson("$base/duos", ['user_ids' => [$a->id, $c->id]])->assertUnprocessable();           // already in a duo
        $this->postJson("$base/duos", ['user_ids' => [$c->id]])->assertUnprocessable();                   // one player is not a duo
        $this->postJson("$base/duos", ['user_ids' => [$a->id, $b->id, $c->id]])->assertUnprocessable();   // never a trio
        $this->assertSame(1, Duo::count());
    }

    public function test_duos_do_not_exist_in_solo_events(): void
    {
        [$event, $base] = $this->open('solo');
        [$a, $b] = $this->crowd($event, 2);

        $this->postJson("$base/duos", ['user_ids' => [$a->id, $b->id]])->assertUnprocessable()
            ->assertJsonPath('message', 'Duos are only used in Double Up events.');
        $this->postJson("$base/duos/auto")->assertUnprocessable();
    }

    public function test_registered_but_not_checked_in_players_can_be_paired_by_hand(): void
    {
        [$event, $base] = $this->open();
        [$a, $b] = $this->crowd($event, 2, 'reg', 'registered');

        $this->postJson("$base/duos", ['user_ids' => [$a->id, $b->id]])->assertCreated();
    }

    public function test_auto_pairing_leaves_one_player_out_when_the_number_is_odd(): void
    {
        [$event, $base] = $this->open();
        $this->crowd($event, 7);

        $res = $this->postJson("$base/duos/auto", ['seed' => 5])->assertOk();

        $this->assertSame(3, $res->json('meta.created'));
        $this->assertNotNull($res->json('meta.left_over_user_id'));
        $this->assertCount(3, $res->json('data.duos'));
        $this->assertCount(1, $res->json('data.unpaired'));

        // the leftover is paired with the next player who checks in
        $this->crowd($event, 1, 'late');
        $this->postJson("$base/duos/auto")->assertOk()->assertJsonPath('meta.created', 1)->assertJsonPath('meta.left_over_user_id', null);
        $this->assertSame(4, Duo::count());
        $this->assertSame(8, DuoMember::count());
    }

    public function test_auto_pairing_only_uses_checked_in_players(): void
    {
        [$event, $base] = $this->open();
        $this->crowd($event, 4);
        $this->crowd($event, 2, 'reg', 'registered');

        $this->postJson("$base/duos/auto")->assertOk()->assertJsonPath('meta.created', 2);
        $this->assertSame(4, DuoMember::count());
    }

    public function test_a_duo_can_be_dissolved_before_round_one(): void
    {
        [$event, $base] = $this->open();
        $this->crowd($event, 4);
        $this->postJson("$base/duos/auto", ['seed' => 1])->assertOk();
        $duoId = Duo::query()->first()->id;

        $res = $this->deleteJson("$base/duos/$duoId")->assertOk();

        $this->assertCount(1, $res->json('data.duos'));
        $this->assertCount(2, $res->json('data.unpaired'));
        $this->assertSame(2, DuoMember::count());
    }

    public function test_duos_are_locked_once_round_one_exists(): void
    {
        [$event, $base] = $this->open();
        [$a, $b] = $this->crowd($event, 8);
        $this->postJson("$base/duos/auto", ['seed' => 1])->assertOk();
        $this->postJson("$base/rounds", ['seed' => 1])->assertCreated();
        $duoId = Duo::query()->first()->id;

        $this->postJson("$base/duos", ['user_ids' => [$a->id, $b->id]])->assertUnprocessable();
        $this->postJson("$base/duos/auto")->assertUnprocessable();
        $this->deleteJson("$base/duos/$duoId")->assertUnprocessable();
    }

    // ------------------------------------------------------------ rounds

    public function test_round_one_deals_duos_into_lobbies_of_four(): void
    {
        [$event, $base] = $this->open();
        $this->crowd($event, 16);
        $this->postJson("$base/duos/auto", ['seed' => 2])->assertOk();

        $data = $this->postJson("$base/rounds", ['seed' => 9])->assertCreated()->json('data');

        $round = $this->roundOf($data, 1);
        $this->assertSame([4, 4], array_map(fn ($l) => count($l['participants']), $round['lobbies']));
        $entrant = $round['lobbies'][0]['participants'][0]['entrant'];
        $this->assertSame('duo', $entrant['type']);
        $this->assertCount(2, $entrant['members']);
        $this->assertSame([false, false], array_column($round['lobbies'], 'undersized'));
    }

    public function test_small_double_up_lobbies_are_flagged(): void
    {
        [$event, $base] = $this->open();
        $this->crowd($event, 10); // 5 duos -> lobbies of 3 and 2
        $this->postJson("$base/duos/auto", ['seed' => 2])->assertOk();

        $round = $this->roundOf($this->postJson("$base/rounds", ['seed' => 1])->assertCreated()->json('data'), 1);

        $this->assertSame([3, 2], array_map(fn ($l) => count($l['participants']), $round['lobbies']));
        $this->assertSame([false, true], array_column($round['lobbies'], 'undersized'));
    }

    public function test_a_round_needs_at_least_two_complete_duos(): void
    {
        [$event, $base] = $this->open();
        $this->crowd($event, 2);
        $this->postJson("$base/duos/auto")->assertOk();

        $this->postJson("$base/rounds")->assertUnprocessable()->assertJsonPath('message', 'At least two complete duos are needed.');
    }

    // ------------------------------------------------------------ scoring and standings

    public function test_double_up_scores_four_placements_and_publishes_standings(): void
    {
        [$event, $base] = $this->open();
        $this->crowd($event, 8);
        $this->postJson("$base/duos/auto", ['seed' => 1])->assertOk();
        $data = $this->postJson("$base/rounds", ['seed' => 1])->assertCreated()->json('data');
        $round = $this->roundOf($data, 1);
        $lobby = $round['lobbies'][0];
        $ids = array_column($lobby['participants'], 'id');

        $tooHigh = array_map(fn ($id, $i) => ['participant_id' => $id, 'outcome' => 'placed', 'placement' => $i + 1], $ids, array_keys($ids));
        $tooHigh[3]['placement'] = 5;
        $this->putJson("$base/rounds/{$round['id']}/lobbies/{$lobby['id']}/results", ['results' => $tooHigh])->assertUnprocessable();

        $published = $this->finish($base, $data, 1);
        $this->assertSame([4, 3, 2, 1], array_column($this->roundOf($published, 1)['lobbies'][0]['participants'], 'points'));

        $std = $this->getJson("/api/events/{$event->slug}/standings")->assertOk()->json('data');
        $this->assertSame('tft_double_up', $std['format']);
        $this->assertCount(4, $std['entries']);
        $this->assertSame([4, 3, 2, 1], array_column($std['entries'], 'points'));
        $first = $std['entries'][0]['entrant'];
        $this->assertSame('duo', $first['type']);
        $this->assertCount(2, $first['members']);
        $this->assertArrayHasKey('display_name', $first['members'][0]);
    }

    public function test_public_double_up_data_has_no_private_fields(): void
    {
        [$event, $base] = $this->open();
        $this->crowd($event, 8);
        $this->postJson("$base/duos/auto", ['seed' => 1])->assertOk();
        $this->finish($base, $this->postJson("$base/rounds", ['seed' => 1])->assertCreated()->json('data'), 1);

        foreach (["/api/events/{$event->slug}/tournament", "/api/events/{$event->slug}/standings"] as $url) {
            $body = $this->getJson($url)->assertOk()->getContent();
            foreach (['user_id', 'duo_id', 'discord', '_d"', 'game_account', 'Pl1#0001'] as $leak) {
                $this->assertStringNotContainsString($leak, $body, "$url leaks $leak");
            }
        }
    }

    public function test_round_two_seeds_duos_from_the_standings_in_snake_order(): void
    {
        [$event, $base] = $this->open('double_up', ['rounds' => 3]);
        $this->crowd($event, 16);
        $this->postJson("$base/duos/auto", ['seed' => 4])->assertOk();
        $this->finish($base, $this->postJson("$base/rounds", ['seed' => 4])->assertCreated()->json('data'), 1);

        $ranked = array_column(array_column($this->getJson("/api/events/{$event->slug}/standings")->json('data.entries'), 'entrant'), 'key');
        $round2 = $this->roundOf($this->postJson("$base/rounds")->assertCreated()->json('data'), 2);
        $lobbies = array_map(fn ($l) => collect(array_column(array_column($l['participants'], 'entrant'), 'key'))->sort()->values()->all(), $round2['lobbies']);
        $pick = fn (array $i) => collect($i)->map(fn ($n) => $ranked[$n])->sort()->values()->all();

        $this->assertCount(8, $ranked);
        $this->assertSame($pick([0, 3, 4, 7]), $lobbies[0]);
        $this->assertSame($pick([1, 2, 5, 6]), $lobbies[1]);
    }

    // ------------------------------------------------------------ manual changes

    public function test_a_duo_can_be_moved_between_lobbies_and_a_player_id_is_refused(): void
    {
        [$event, $base] = $this->open();
        $this->crowd($event, 12); // 6 duos -> lobbies of 3 and 3
        $this->postJson("$base/duos/auto", ['seed' => 1])->assertOk();
        $data = $this->postJson("$base/rounds", ['seed' => 1])->assertCreated()->json('data');
        $round = $this->roundOf($data, 1);
        [$a, $b] = $round['lobbies'];
        $moving = $a['participants'][0];

        // take the duo out of lobby A, put it into lobby B
        $this->deleteJson("$base/participants/{$moving['id']}")->assertOk();
        $this->postJson("$base/rounds/{$round['id']}/lobbies/{$b['id']}/participants", ['duo_id' => $moving['entrant']['duo_id']])->assertCreated();

        $now = $this->roundOf($this->data($base), 1);
        $this->assertSame([2, 4], array_map(fn ($l) => count($l['participants']), $now['lobbies']));

        $this->postJson("$base/rounds/{$round['id']}/lobbies/{$a['id']}/participants", ['user_id' => 1])->assertUnprocessable()
            ->assertJsonPath('message', 'Choose a duo to add.');
        // the lobby is now full (4): another duo cannot be added to it
        $this->postJson("$base/rounds/{$round['id']}/lobbies/{$b['id']}/participants", ['duo_id' => $moving['entrant']['duo_id']])->assertUnprocessable();
    }
}
