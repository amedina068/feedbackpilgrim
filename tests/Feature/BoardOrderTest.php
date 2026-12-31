<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Post;
use App\Models\Stage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class BoardOrderTest extends TestCase
{
    use RefreshDatabase;

    private Client $client;

    private User $user;

    private Stage $open;

    private Stage $planned;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();

        $this->client = Client::factory()->create();
        $this->user = User::factory()->create();
        $this->user->clients()->attach($this->client);
        $this->user->adminContactFor($this->client);
        $this->open = $this->client->stages()->ofType(Stage::TYPE_OPEN)->orderBy('position')->first();
        $this->planned = $this->client->stages()->ofType(Stage::TYPE_PLANNED)->first();
    }

    private function postIn(string $title, Stage $stage, ?int $position = null): Post
    {
        return Post::factory()->create([
            'client_id' => $this->client->id,
            'title' => $title,
            'stage_id' => $stage->id,
            'stage_position' => $position,
            'archived_at' => null,
        ]);
    }

    /**
     * @return array<int, string>
     */
    private function move(Post $post, Stage $stage, int $position): array
    {
        $column = $this->actingAs($this->user)
            ->patchJson("/posts/{$post->id}/stage", ['stage_id' => $stage->id, 'position' => $position])
            ->assertOk()
            ->collect('data')
            ->firstWhere('id', $stage->id);

        return $this->titles($column['posts']);
    }

    /**
     * The titles of a column after a new load of the board.
     *
     * @return array<int, string>
     */
    private function column(Stage $stage): array
    {
        $stages = $this->actingAs($this->user)->get('/board')->assertOk()->viewData('stages');

        return $this->titles($stages->firstWhere('id', $stage->id)->posts);
    }

    /**
     * @param  iterable<int, mixed>  $posts
     * @return array<int, string>
     */
    private function titles(iterable $posts): array
    {
        return collect($posts)->pluck('title')->all();
    }

    /**
     * @return array<string, array{int, array<int, string>}>
     */
    public static function drops(): array
    {
        return [
            'at the start' => [0, ['X', 'A', 'B', 'C']],
            'in the middle' => [2, ['A', 'B', 'X', 'C']],
            'at the end' => [3, ['A', 'B', 'C', 'X']],
            'after the end' => [9, ['A', 'B', 'C', 'X']],
        ];
    }

    /**
     * @param  array<int, string>  $expected
     */
    #[DataProvider('drops')]
    public function test_a_drop_keeps_its_place_between_posts_with_no_order(int $position, array $expected): void
    {
        array_map(fn (string $title) => $this->postIn($title, $this->planned), ['A', 'B', 'C']);
        $post = $this->postIn('X', $this->open);

        $this->assertSame($expected, $this->move($post, $this->planned, $position));
        $this->assertSame($expected, $this->column($this->planned));
        $this->assertSame(
            [0, 1, 2, 3],
            $this->planned->posts()->orderBy('stage_position')->pluck('stage_position')->all(),
        );
    }

    public function test_a_post_moves_up_and_down_in_its_own_column(): void
    {
        [$a, , $c] = array_map(fn (string $title) => $this->postIn($title, $this->planned), ['A', 'B', 'C']);

        $this->assertSame(['C', 'A', 'B'], $this->move($c, $this->planned, 0));
        $this->assertSame(['C', 'B', 'A'], $this->move($a, $this->planned, 2));
        $this->assertSame(['C', 'B', 'A'], $this->column($this->planned));

        Notification::assertNothingSent();
    }

    public function test_the_board_hides_archived_posts_and_a_drop_does_not_count_them(): void
    {
        $this->postIn('A', $this->planned, 0);
        $archived = $this->postIn('Archived', $this->planned, 1);
        $this->postIn('B', $this->planned, 2);
        $archived->update(['archived_at' => now()]);
        $post = $this->postIn('X', $this->open);

        $this->assertSame(['A', 'B'], $this->column($this->planned));
        $this->assertSame(['A', 'X', 'B'], $this->move($post, $this->planned, 1));
        $this->assertSame(['A', 'X', 'B'], $this->column($this->planned));
    }

    public function test_the_new_order_does_not_change_the_date_of_the_other_posts(): void
    {
        $this->travelTo(now()->subDay()->startOfSecond());
        $other = $this->postIn('A', $this->planned);
        $this->travelBack();

        $this->move($this->postIn('X', $this->open), $this->planned, 0);

        $this->assertEquals($other->updated_at, $other->fresh()->updated_at);
        $this->assertSame(1, $other->fresh()->stage_position);
    }

    public function test_the_board_says_who_gets_an_email(): void
    {
        $this->actingAs($this->user)
            ->get('/board')
            ->assertSee('When a post moves to another status, its author and the contacts who voted for it get an email.');
    }
}
