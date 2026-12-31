<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Contact;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ContactImpersonationTest extends TestCase
{
    use RefreshDatabase;

    private function actingAdmin(Client $client): User
    {
        $user = User::factory()->create();
        $user->clients()->attach($client);
        Contact::factory()->create(['client_id' => $client->id, 'user_id' => $user->id]);

        return $user;
    }

    public function test_admin_is_redirected_to_the_contact_signed_login_url(): void
    {
        $client = Client::factory()->create();
        $user = $this->actingAdmin($client);
        $contact = Contact::factory()->create(['client_id' => $client->id]);

        $response = $this->actingAs($user)->post("/contacts/{$contact->id}/impersonate");

        $response->assertRedirect();
        $location = $response->headers->get('Location');
        $this->assertStringContainsString("/authenticate/{$contact->uuid}", $location);
        $this->assertStringContainsString($client->slug, $location);
    }

    public function test_admin_cannot_impersonate_a_contact_from_another_client(): void
    {
        $client = Client::factory()->create();
        $user = $this->actingAdmin($client);
        $foreign = Contact::factory()->create(['client_id' => Client::factory()->create()->id]);

        $this->actingAs($user)
            ->post("/contacts/{$foreign->id}/impersonate")
            ->assertNotFound();
    }

    public function test_guests_cannot_impersonate(): void
    {
        $client = Client::factory()->create();
        $contact = Contact::factory()->create(['client_id' => $client->id]);

        $this->post("/contacts/{$contact->id}/impersonate")->assertRedirect('/login');
    }

    /**
     * A GET has no CSRF token, and the browser sends the session cookie when a
     * person opens a link from another site. So a GET must not give a sign-in
     * link for a contact.
     */
    public function test_a_link_from_another_site_does_not_sign_a_user_in_as_a_contact(): void
    {
        $client = Client::factory()->create();
        $user = $this->actingAdmin($client);
        $contact = Contact::factory()->create(['client_id' => $client->id]);

        $response = $this->actingAs($user)
            ->withHeaders(['Referer' => 'https://other-site.example/', 'Sec-Fetch-Site' => 'cross-site'])
            ->get("/contacts/{$contact->id}/impersonate");

        $response->assertMethodNotAllowed();
        $this->assertNull($response->headers->get('Location'));
    }

    public function test_the_contact_page_sends_a_post_in_a_new_tab(): void
    {
        $client = Client::factory()->create();
        $user = $this->actingAdmin($client);
        $contact = Contact::factory()->create(['client_id' => $client->id]);

        $page = $this->actingAs($user)->get("/contacts/{$contact->id}")->assertOk()->getContent();

        $this->assertMatchesRegularExpression(
            '#<form method="POST" action="[^"]*/contacts/'.$contact->id.'/impersonate" target="_blank"[^>]*>\s*<input type="hidden" name="_token"#',
            $page,
        );
    }
}
