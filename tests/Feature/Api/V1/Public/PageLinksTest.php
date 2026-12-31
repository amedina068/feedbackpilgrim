<?php

namespace Tests\Feature\Api\V1\Public;

use App\Models\Client;
use App\Models\Contact;
use App\Models\Post;
use App\Models\ReleaseNote;
use App\Models\Tag;
use App\Models\Testimonial;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * A client that follows `next_page_url` gets each record of the filter one
 * time, and no other record. Each list of the public API is in `lists()`.
 */
class PageLinksTest extends TestCase
{
    use RefreshDatabase;

    private Client $client;

    protected function setUp(): void
    {
        parent::setUp();

        $user = User::factory()->create();
        $this->client = Client::factory()->create();
        $user->clients()->attach($this->client);

        $token = $user->createToken('test-token', ['*']);
        $token->accessToken->client_id = $this->client->id;
        $token->accessToken->save();

        $this->withToken($token->plainTextToken);
    }

    /**
     * The key is the list action. All the records have the same sort value.
     *
     * @return array<string, array{0: string, 1: class-string, 2: array<string, mixed>, 3: array<string, mixed>, 4: string}>
     */
    public static function lists(): array
    {
        return [
            'ListContacts' => ['contacts', Contact::class, ['name' => 'Spring'], ['name' => 'Winter'], 'search=Spring&sort_by=name'],
            'ListPosts' => ['posts', Post::class, ['title' => 'Spring'], ['title' => 'Winter'], 'search=Spring&sort_by=title'],
            'ListReleaseNotes' => ['release-notes', ReleaseNote::class, ['content' => 'Spring', 'published_at' => '2026-12-01 10:00:00'], ['content' => 'Winter'], 'search=Spring&sort_by=published_at'],
            'ListTags' => ['tags', Tag::class, ['title' => 'Spring'], ['title' => 'Winter'], 'search=Spring&sort_by=title'],
            'ListTestimonials' => ['testimonials', Testimonial::class, ['rating' => 5, 'approved_at' => '2026-12-01 10:00:00'], ['rating' => 3, 'approved_at' => '2026-12-01 10:00:00'], 'approved=1&rating=5&sort_by=rating'],
        ];
    }

    /**
     * @param  class-string  $model
     * @param  array<string, mixed>  $match
     * @param  array<string, mixed>  $other
     */
    #[DataProvider('lists')]
    public function test_the_next_page_url_keeps_the_filters_and_the_page_size(string $path, string $model, array $match, array $other, string $filter): void
    {
        /** @var Collection<int, Contact|Post|ReleaseNote|Tag|Testimonial> $records */
        $records = $model::factory()->count(3)->create(['client_id' => $this->client->id, ...$match]);
        $model::factory()->create(['client_id' => $this->client->id, ...$other]);

        $url = "/api/public/v1/{$path}?per_page=1&sort_direction=desc&{$filter}";
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        $found = [];

        while ($url !== null) {
            $response = $this->getJson($url)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('total', 3);
            $found[] = $response->json('data.0.id');
            $url = $response->json('next_page_url');

            if ($url !== null) {
                parse_str((string) parse_url($url, PHP_URL_QUERY), $next);
                unset($next['page']);
                $this->assertEquals($query, $next);
            }
        }

        $this->assertSame($records->modelKeys(), array_reverse($found));
    }

    public function test_each_list_of_the_public_api_is_in_this_test(): void
    {
        $actions = collect(File::allFiles(app_path('Actions')))
            ->filter(fn ($file): bool => str_contains($file->getContents(), 'aginate('))
            ->map(fn ($file): string => $file->getFilenameWithoutExtension())
            ->filter(fn (string $name): bool => str_starts_with($name, 'List'))
            ->values();

        $this->assertEqualsCanonicalizing(array_keys(self::lists()), $actions->all());
    }
}
