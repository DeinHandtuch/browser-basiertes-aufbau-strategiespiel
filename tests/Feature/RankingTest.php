<?php

namespace Tests\Feature;

use App\Enums\TribeRole;
use App\Game\Worlds;
use App\Models\Tribe;
use App\Models\TribeMember;
use App\Models\User;
use App\Models\Village;
use App\Social\Ranking;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RankingTest extends TestCase
{
    use RefreshDatabase;

    private function player(string $name, int ...$points): User
    {
        $user = User::factory()->create(['name' => $name]);
        foreach ($points as $value) {
            Village::factory()->create(['user_id' => $user->id, 'points' => $value]);
        }

        return $user;
    }

    public function test_players_are_ranked_by_all_their_villages(): void
    {
        $this->player('Anna', 50, 60);
        $this->player('Bert', 100);
        $this->player('Cora', 100);
        $this->player('Dora', 10);
        Village::factory()->create(['user_id' => null, 'points' => 9999]);

        $rows = app(Ranking::class)->players()->get();
        $this->assertSame(['Anna' => 1, 'Bert' => 2, 'Cora' => 2, 'Dora' => 4], $rows->pluck('place', 'name')->all());
        $this->assertSame([110, 2], [(int) $rows[0]->points, (int) $rows[0]->villages]);
    }

    public function test_tribes_sum_their_members_once_each(): void
    {
        foreach (['Klein' => [$this->player('A', 30)], 'Groß' => [$this->player('B', 20, 20), $this->player('C', 5), $this->player('D')]] as $name => $users) {
            $tribe = Tribe::forceCreate(['world_id' => app(Worlds::class)->id(), 'name' => $name, 'tag' => mb_substr($name, 0, 2)]);
            foreach ($users as $user) {
                TribeMember::forceCreate(['world_id' => app(Worlds::class)->id(), 'tribe_id' => $tribe->id, 'user_id' => $user->id, 'role' => TribeRole::Member, 'joined_at' => now()]);
            }
        }

        $first = app(Ranking::class)->tribes()->first();
        $this->assertSame(['Groß', 45, 3, 3], [$first->name, (int) $first->points, (int) $first->members, (int) $first->villages]);
        $this->actingAs(User::firstWhere('name', 'B'))->get('/spiel/rangliste/staemme')->assertOk()->assertSee('Platz 1');
    }

    public function test_page_opens_at_the_own_place_and_can_be_searched(): void
    {
        config(['game.social.per_page' => 2]);
        foreach (['Erste' => 50, 'Zweite' => 40, 'Dritte' => 30, 'Ich' => 20, 'Letzte' => 10] as $name => $points) {
            $this->player($name, $points);
        }
        $this->actingAs(User::firstWhere('name', 'Ich'));

        $this->get('/spiel/rangliste')->assertOk()->assertSee('Dritte')->assertSee('Platz 4')->assertDontSee('Erste');
        $this->get('/spiel/rangliste?page=1')->assertSee('Erste');
        $this->get('/spiel/rangliste?name=zwei')->assertSee('Zweite')->assertDontSee('Dritte');
        $this->get('/spiel/rangliste?name=%25')->assertOk()->assertSee('Kein Spieler gefunden');
        $this->get('/spiel/rangliste?name[]=x')->assertOk();
    }

    public function test_player_page_reveals_only_public_data(): void
    {
        $player = $this->player('Anna', 50);
        $this->actingAs($this->player('Bert', 1))->get("/spiel/spieler/{$player->id}")->assertOk()
            ->assertSee('Anna')->assertSee('Testdorf')->assertDontSee($player->email);
        $this->get('/spiel/spieler/99999')->assertNotFound();
    }
}
