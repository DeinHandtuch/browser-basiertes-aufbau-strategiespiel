<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Game\Garrison;
use App\Game\VillageFounder;
use App\Models\ContentReport;
use App\Models\ProfileImage;
use App\Models\User;
use App\Models\Village;
use App\Models\World;
use App\Models\WorldPlayer;
use App\Support\ImageCleaner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/** Profile je Welt, Dörferübersicht und Wechsel zwischen Dörfern. */
class ProfileTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create(['name' => 'Gustav']);
        app(VillageFounder::class)->ensureVillage($this->user);
        $this->actingAs($this->user);
    }

    private function chunk(string $type, string $data): string
    {
        return pack('N', strlen($data)).$type.$data.pack('N', crc32($type.$data));
    }

    private function png(int $side = 64, string $extra = ''): string
    {
        $rows = str_repeat("\0".str_repeat("\x40\x80\x20", $side), $side);

        return "\x89PNG\r\n\x1a\n".$this->chunk('IHDR', pack('NNCCCCC', $side, $side, 8, 2, 0, 0, 0)).$extra
            .$this->chunk('IDAT', gzcompress($rows)).$this->chunk('IEND', '');
    }

    /** Aufbau wie ein echtes JPEG, die Bilddaten sind Platzhalter. */
    private function jpeg(string $extra = ''): string
    {
        $segment = fn (int $marker, string $data): string => "\xFF".chr($marker).pack('n', strlen($data) + 2).$data;

        return "\xFF\xD8".$segment(0xE0, "JFIF\0\1\1\0\0\1\0\1\0\0").$extra
            .$segment(0xC0, "\x08".pack('nn', 64, 64)."\x01\x01\x11\x00")
            .$segment(0xDA, "\x01\x01\x00\x00\x3F\x00")."abc\xFF\x00def\xFF\xD1ghi\xFF\xD9";
    }

    private function upload(string $bytes, string $name = 'bild.png'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $bytes);
    }

    public function test_profile_belongs_to_one_world(): void
    {
        $this->get('/spiel/profil')->assertOk()->assertSee('Dein Profil in Welt 1');
        $this->post('/spiel/profil', ['description' => "Hallo <script>\nZeile 2", 'image' => $this->upload($this->png())])
            ->assertSessionHasNoErrors()->assertRedirect("/spiel/spieler/{$this->user->id}");

        $image = ProfileImage::sole();
        $this->get("/spiel/spieler/{$this->user->id}")->assertOk()->assertSee('Hallo <script>')->assertSee($image->url())->assertSee('Profil bearbeiten');
        $this->get("/profilbild/{$image->id}")->assertOk()->assertHeader('Content-Type', 'image/png')->assertHeader('X-Content-Type-Options', 'nosniff')->assertContent($this->png());

        // In der anderen Welt ist das Profil noch leer.
        $other = World::forceCreate(['name' => 'Andere', 'speed' => 1, 'abandoned_speed' => 1, 'is_open' => true]);
        $this->post("/welten/{$other->id}");
        $this->get("/spiel/spieler/{$this->user->id}")->assertOk()->assertDontSee('Hallo')->assertDontSee('/profilbild/');
        $this->post('/spiel/profil', ['description' => 'Anders'])->assertSessionHasNoErrors();
        $this->assertSame(["Hallo <script>\nZeile 2", 'Anders'], WorldPlayer::oldest('id')->pluck('description')->all());

        $this->app['auth']->logout();
        $this->get("/profilbild/{$image->id}")->assertRedirect('/anmelden');
    }

    public function test_image_can_be_replaced_and_removed(): void
    {
        $this->post('/spiel/profil', ['image' => $this->upload($this->png(64))]);
        $old = ProfileImage::sole()->url();
        $this->post('/spiel/profil', ['image' => $this->upload($this->png(80))])->assertSessionHasNoErrors();
        $this->assertNotSame($old, ProfileImage::sole()->url());

        $this->post('/spiel/profil', ['description' => 'Nur Text']);
        $this->assertDatabaseCount('profile_images', 1);
        $this->post('/spiel/profil', ['remove_image' => '1']);
        $this->assertDatabaseCount('profile_images', 0);
        $this->assertNull(WorldPlayer::sole()->description);
    }

    public function test_bad_uploads_are_refused(): void
    {
        $files = [
            'HTML' => '<html><script>alert(1)</script></html>',
            'SVG' => '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"/>',
            'nur Anfang' => "\x89PNG\r\n\x1a\n<script>alert(1)</script>",
            'abgeschnitten' => substr($this->png(), 0, -20),
            'zu klein' => $this->png(16),
            'riesige Fläche' => $this->png(1025),
            'zu viele Bytes' => $this->png().str_repeat('x', 310_000),
            'leer' => '',
        ];
        foreach ($files as $name => $bytes) {
            $this->post('/spiel/profil', ['image' => $this->upload($bytes)])->assertSessionHasErrors('image');
            $this->assertDatabaseCount('profile_images', 0);
            $this->travel(1)->minutes(); // Anfragelimit
        }
        $this->post('/spiel/profil', ['image' => 'kein Bild'])->assertSessionHasErrors('image');
        $this->post('/spiel/profil', ['description' => str_repeat('a', 1001)])->assertSessionHasErrors('description');
    }

    public function test_hidden_data_is_stripped_from_images(): void
    {
        $dirty = $this->png(64, $this->chunk('eXIf', 'GEHEIM').$this->chunk('tEXt', "Ort\0GEHEIM")).'<?php GEHEIM';
        $this->assertSame(['mime' => 'image/png', 'data' => $this->png()], ImageCleaner::clean($dirty, 32, 1024));

        $exif = "\xFF\xE1".pack('n', 14)."Exif\0\0GEHEIM";
        $comment = "\xFF\xFE".pack('n', 8).'GEHEIM';
        $clean = ImageCleaner::clean($this->jpeg($exif.$comment).'GEHEIM', 32, 1024);
        $this->assertSame('image/jpeg', $clean['mime']);
        $this->assertStringNotContainsString('GEHEIM', $clean['data']);
        $this->assertStringEndsWith("abc\xFF\x00def\xFF\xD1ghi\xFF\xD9", $clean['data']);
        $this->assertNull(ImageCleaner::clean(substr($this->jpeg(), 0, -2), 32, 1024));
        $this->assertNull(ImageCleaner::clean("\xFF\xD8\xFF", 32, 1024));
    }

    public function test_moderation_sees_and_clears_profiles(): void
    {
        $this->post('/spiel/profil', ['description' => 'Böser Text', 'image' => $this->upload($this->png())]);

        $reporter = User::factory()->create();
        $this->actingAs($reporter)->post("/spiel/melden/spieler/{$this->user->id}", ['reason' => 'Beleidigung'])->assertSessionHasNoErrors();
        $this->assertSame('Böser Text', ContentReport::sole()->content);
        $url = "/verwaltung/spieler/{$this->user->id}/profil/".World::sole()->id.'/leeren';
        $this->post($url)->assertNotFound();
        $this->get("/spiel/spieler/{$this->user->id}")->assertOk()->assertDontSee('Bild löschen');

        $this->actingAs(User::factory()->create(['role' => UserRole::Moderator]))->withSession(['auth.password_confirmed_at' => time()]);
        $this->get("/verwaltung/spieler/{$this->user->id}")->assertOk()->assertSee('Böser Text')->assertSee('/profilbild/');
        // Bild und Beschreibung einzeln, auch von der öffentlichen Seite aus
        $page = "/spiel/spieler/{$this->user->id}";
        $this->get($page)->assertOk()->assertSee('Bild löschen')->assertSee('Beschreibung löschen');
        $this->post($url, ['part' => 'quatsch'])->assertSessionHasErrors('part');
        $this->from($page)->post($url, ['part' => 'image'])->assertRedirect($page)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('profile_images', 0);
        $this->get($page)->assertSee('Böser Text')->assertDontSee('Bild löschen');
        $this->from($page)->post($url, ['part' => 'text'])->assertRedirect($page);
        $this->get($page)->assertDontSee('Böser Text')->assertDontSee('Profil bereinigen');
        $this->user->forceFill(['role' => UserRole::Admin])->save();
        $this->post($url)->assertSessionHasErrors('game');
        $this->user->forceFill(['role' => UserRole::Player])->save();
        $this->assertDatabaseHas('admin_actions', ['action' => 'profile', 'target_id' => $this->user->id]);
        $this->get("/verwaltung/spieler/{$this->user->id}")->assertDontSee('Böser Text</p>', false)->assertSee('Profil geleert');
    }

    public function test_overview_and_arrows_walk_through_all_own_villages(): void
    {
        $first = $this->user->villages()->sole();
        $first->forceFill(['name' => 'Bdorf', 'points' => 1200])->save();
        $this->get('/spiel')->assertOk()->assertSee('12 / 240')->assertSee('/img/compass.svg', false)->assertSee('<strong>1.200 Punkte</strong>', false)->assertDontSee('1.200 Punkte ·')->assertSee('<small>1.200<', false)->assertDontSee('Nächstes Dorf')->assertSee('Alle Dörfer (1)');

        $a = Village::factory()->withBuildings(['farm' => 30])->create(['user_id' => $this->user->id, 'name' => 'Adorf']);
        $c = Village::factory()->withBuildings()->create(['user_id' => $this->user->id, 'name' => 'Cdorf']);
        Village::factory()->withBuildings()->create(['name' => 'Fremddorf']);
        app(Garrison::class)->add($a->id, $a->id, ['rider' => 10]);
        app(Garrison::class)->add($c->id, $a->id, ['spearman' => 5]);

        $this->get("/spiel/dorf/{$a->id}")->assertSee('57 / 24.000')
            ->assertSee('Voriges Dorf: Cdorf')->assertSee('Nächstes Dorf: Bdorf');
        // Die Pfeile bleiben auf derselben Seite.
        $this->get("/spiel/dorf/{$c->id}/truppen")->assertSee("/spiel/dorf/{$a->id}/truppen\" title=\"Adorf\"", false);
        $this->get("/spiel/dorf/{$c->id}/markt")->assertSee("/spiel/dorf/{$first->id}/markt\" title=\"Bdorf\"", false);
        $this->get("/spiel/dorf/{$c->id}/gebaeude/farm")->assertSee("/spiel/dorf/{$a->id}/gebaeude/farm\" title=\"Adorf\"", false);

        $this->get('/spiel/doerfer')->assertOk()->assertSeeInOrder(['Adorf', 'Bdorf', 'Cdorf'])->assertSee('57 / 24.000')
            ->assertSee('12 / 240')->assertDontSee('Fremddorf');
    }

    public function test_villages_are_sorted_by_number_and_alphabet(): void
    {
        $this->user->allVillages()->delete();
        $names = ['1 Burg', '2 Burg', '10 Burg', 'Adorf', 'Ärmelheim', 'berg 2', 'Berg 10', 'Zell'];
        foreach ([5, 2, 7, 0, 3, 6, 1, 4] as $i) {
            Village::factory()->withBuildings()->create(['user_id' => $this->user->id, 'name' => $names[$i], 'points' => 100 + $i * 7 % 5]);
        }

        $this->get('/spiel/doerfer')->assertOk()->assertViewHas('rows', fn ($rows): bool => $rows->pluck('village.name')->all() === $names);
        $this->get("/spiel/spieler/{$this->user->id}")->assertOk()->assertViewHas('villages', fn ($villages): bool => $villages->pluck('name')->all() === $names);
    }

    public function test_overview_needs_the_same_queries_for_many_villages(): void
    {
        $count = function (): int {
            $this->app['db']->flushQueryLog();
            $this->app['db']->enableQueryLog();
            $this->get('/spiel/doerfer')->assertOk();

            return count($this->app['db']->getQueryLog());
        };
        $one = $count();
        Village::factory(8)->withBuildings()->create(['user_id' => $this->user->id]);
        $this->assertSame($one, $count());
    }
}
