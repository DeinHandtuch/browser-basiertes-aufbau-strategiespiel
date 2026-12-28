<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MessageTest extends TestCase
{
    use RefreshDatabase;

    private User $anna;

    private User $bert;

    protected function setUp(): void
    {
        parent::setUp();
        $this->anna = User::factory()->create(['name' => 'Anna']);
        $this->bert = User::factory()->create(['name' => 'Bert']);
    }

    /** @param array<string, string> $data */
    private function write(array $data = [])
    {
        return $this->actingAs($this->anna)->post('/spiel/nachrichten', ['to' => 'bert', 'subject' => 'Bündnis', 'body' => '<img src=x onerror=alert(1)>', ...$data]);
    }

    public function test_conversation_round_trip(): void
    {
        $this->write()->assertSessionHasNoErrors();
        $url = '/spiel/nachrichten/'.Conversation::sole()->id;
        $this->assertSame([0, 1], [$this->anna->unreadMessages(), $this->bert->unreadMessages()]);

        $this->actingAs($this->bert)->get('/spiel/nachrichten')->assertOk()->assertSee('Bündnis')->assertSee('mit Anna');
        $this->get($url)->assertOk()->assertDontSee('<img src=x', false)->assertSee('&lt;img src=x', false);
        $this->assertSame(0, $this->bert->unreadMessages());

        $this->post($url, ['body' => 'Einverstanden'])->assertSessionHasNoErrors();
        $this->assertSame(1, $this->anna->unreadMessages());
        $this->actingAs($this->anna)->get($url)->assertSee('Einverstanden');
    }

    public function test_only_participants_have_access(): void
    {
        $this->write();
        $url = '/spiel/nachrichten/'.Conversation::sole()->id;

        $this->actingAs(User::factory()->create());
        $this->get($url)->assertNotFound();
        $this->post($url, ['body' => 'x'])->assertNotFound();
        $this->post("{$url}/loeschen")->assertNotFound();
        $this->get('/spiel/nachrichten')->assertDontSee('Bündnis');
    }

    public function test_recipients_are_checked(): void
    {
        foreach (['Niemand', 'Anna', ' , ', 'Bert, Niemand', implode(',', range(1, 11))] as $to) {
            $this->write(['to' => $to])->assertSessionHasErrors('to');
        }
        $this->write(['body' => str_repeat('a', 5001)])->assertSessionHasErrors('body');
        $this->assertDatabaseCount('conversations', 0);

        User::factory()->create(['name' => 'Cora']);
        $this->write(['to' => 'Bert, CORA, bert'])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('conversation_participants', 3);
    }

    public function test_deleting_hides_only_for_oneself_until_a_new_reply(): void
    {
        $this->write(['body' => 'Alter Text']);
        $url = '/spiel/nachrichten/'.Conversation::sole()->id;
        $this->actingAs($this->bert)->get($url);
        $this->post("{$url}/loeschen")->assertRedirect('/spiel/nachrichten');
        $this->get('/spiel/nachrichten')->assertDontSee('Bündnis');
        $this->actingAs($this->anna)->get($url)->assertSee('Alter Text');

        $this->post($url, ['body' => 'Neuer Text']);
        $this->assertSame(1, $this->bert->unreadMessages());
        $this->actingAs($this->bert)->get($url)->assertSee('Neuer Text')->assertDontSee('Alter Text');
    }

    public function test_writing_is_throttled(): void
    {
        config(['game.security.limits.writes_per_minute' => 2]);
        $this->write();
        $this->write();
        $this->write()->assertTooManyRequests();
        $this->assertDatabaseCount('conversations', 2);
    }
}
