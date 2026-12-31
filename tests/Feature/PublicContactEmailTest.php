<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Contact;
use App\Models\Post;
use App\Models\ReleaseNote;
use App\Models\Testimonial;
use App\Models\User;
use App\Notifications\PostCommented;
use App\Support\PublicName;
use App\Support\WidgetContactToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * No public page, embed or email to a customer shows the email of a contact.
 * A contact can have no name, and a host app can send the email as the name.
 */
class PublicContactEmailTest extends TestCase
{
    use RefreshDatabase;

    private const EMAIL = 'private.person@example.com';

    private Client $client;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = Client::factory()->create();
    }

    /** @return array<string, array{string|null}> */
    public static function namesThatHideNothing(): array
    {
        return [
            'no name' => [null],
            'an empty name' => [''],
            'the email as the name' => [self::EMAIL],
            'the email in the name' => ['Jane <'.self::EMAIL.'>'],
        ];
    }

    private function contact(?string $name): Contact
    {
        return Contact::factory()->create(['client_id' => $this->client->id, 'name' => $name, 'email' => self::EMAIL]);
    }

    #[DataProvider('namesThatHideNothing')]
    public function test_no_public_page_shows_the_email(?string $name): void
    {
        $contact = $this->contact($name);
        $author = ['client_id' => $this->client->id, 'contact_id' => $contact->id];
        $post = Post::factory()->create([...$author, 'published_at' => now()]);
        $note = ReleaseNote::factory()->create([
            'client_id' => $this->client->id,
            'user_id' => User::factory()->create()->id,
            'published_at' => now(),
        ]);
        $testimonial = Testimonial::factory()->create([...$author, 'username' => self::EMAIL, 'approved_at' => now()]);
        $imported = Testimonial::factory()->create([...$author, 'contact_id' => null, 'username' => self::EMAIL, 'approved_at' => now()]);

        foreach ([$post, $note, $testimonial] as $model) {
            $model->comments()->create(['contact_id' => $contact->id, 'content' => 'A comment']);
            $model->votes()->create(['contact_id' => $contact->id]);
        }

        $paths = [
            '/', '/posts', "/posts/{$post->id}", '/roadmap', '/release-notes', "/release-notes/{$note->slug}",
            '/testimonials', "/testimonials/{$testimonial->id}", "/testimonials/{$imported->id}",
            '/iframe/release-notes', '/iframe/testimonials', '/iframe/roadmap', '/api/v1/release-notes',
        ];

        foreach ($paths as $path) {
            $content = $this->get($this->client->public_site.$path)->assertOk()->getContent();
            $this->assertStringNotContainsString(self::EMAIL, html_entity_decode($content), $path);
        }

        $this->get($this->client->public_site."/testimonials/{$testimonial->id}")->assertSee('Anonymous');
    }

    #[DataProvider('namesThatHideNothing')]
    public function test_a_new_testimonial_does_not_store_the_email_as_the_username(?string $name): void
    {
        $contact = $this->contact($name);

        $this->postJson($this->client->public_site.'/api/v1/testimonials', [
            'description' => 'From the widget',
            'contact_token' => WidgetContactToken::issue($contact),
        ])->assertCreated();
        $this->actingAs($contact, 'contact')
            ->post($this->client->public_site.'/testimonials', ['title' => 'T', 'description' => 'From the public site'])
            ->assertSessionHasNoErrors();

        $this->assertSame(['Anonymous', 'Anonymous'], Testimonial::query()->pluck('username')->all());
    }

    #[DataProvider('namesThatHideNothing')]
    public function test_the_email_about_a_comment_does_not_show_the_address_of_the_author(?string $name): void
    {
        $reader = Contact::factory()->create(['client_id' => $this->client->id]);
        $post = Post::factory()->create(['client_id' => $this->client->id, 'contact_id' => $reader->id]);
        $comment = $post->comments()->create(['contact_id' => $this->contact($name)->id, 'content' => 'Hi']);

        $mail = (new PostCommented($post, $comment))->toMail($reader);

        $this->assertStringContainsString('Anonymous commented your post', $mail->introLines[0]);
    }

    public function test_a_real_name_still_shows(): void
    {
        $contact = $this->contact('Jane Doe');
        $testimonial = Testimonial::factory()->create([
            'client_id' => $this->client->id, 'contact_id' => $contact->id, 'username' => 'jane', 'approved_at' => now(),
        ]);

        $this->get($this->client->public_site."/testimonials/{$testimonial->id}")->assertOk()->assertSee('Jane Doe');
    }

    public function test_a_testimonial_of_a_contact_with_no_name_shows_its_username(): void
    {
        $testimonial = Testimonial::factory()->create([
            'client_id' => $this->client->id, 'contact_id' => $this->contact(null)->id, 'username' => 'Jane, Acme', 'approved_at' => now(),
        ]);

        $this->get($this->client->public_site.'/testimonials')->assertOk()->assertSee('Jane, Acme');
        $this->assertSame('Jane, Acme', $testimonial->display_username);
    }

    public function test_the_public_search_does_not_compare_the_username(): void
    {
        Testimonial::factory()->create([
            'client_id' => $this->client->id, 'contact_id' => null, 'title' => 'Great', 'description' => 'Helpful tool',
            'username' => self::EMAIL, 'approved_at' => now(),
        ]);

        $this->get($this->client->public_site.'/testimonials?search=private.p')->assertOk()->assertDontSee('Helpful tool');
        $this->get($this->client->public_site.'/testimonials?search=Helpful')->assertOk()->assertSee('Helpful tool');
    }

    public function test_a_handle_in_a_name_is_not_an_email(): void
    {
        $this->assertSame('Ana (@ana)', PublicName::from('Ana (@ana)'));
        $this->assertSame('Jane @ Acme', PublicName::from('Jane @ Acme'));
        $this->assertSame('Anonymous', PublicName::from('Ana <ana@example.com>', "\xB1ana@example.com", "jose\u{301}@example.com"));
    }

    public function test_the_migration_replaces_the_email_in_old_usernames(): void
    {
        $nameless = $this->contact(null);
        $named = Contact::factory()->create(['client_id' => $this->client->id, 'name' => 'Jane Doe', 'email' => 'jane@example.com']);
        $accented = Contact::factory()->create(['client_id' => $this->client->id, 'name' => 'José', 'email' => 'josé@example.com']);
        $create = fn (?Contact $contact, string $username) => Testimonial::factory()->create([
            'client_id' => $this->client->id, 'contact_id' => $contact?->id, 'username' => $username,
        ]);
        $rows = [
            [$create($nameless, self::EMAIL), 'Anonymous'],
            [$create($named, 'old.address@example.com'), 'Jane Doe'],
            [$create($accented, 'JOSÉ@example.com'), 'José'],
            [$create($named, 'Jane @ Acme'), 'Jane @ Acme'],
            [$create(null, self::EMAIL), self::EMAIL],
        ];

        (require database_path('migrations/2026_12_31_000200_remove_emails_from_testimonial_usernames.php'))->up();

        foreach ($rows as [$testimonial, $username]) {
            $this->assertSame($username, $testimonial->fresh()->username);
        }
    }
}
