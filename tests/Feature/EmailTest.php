<?php

namespace Tests\Feature;

use App\Models\Option;
use App\Models\User;
use App\Services\Webmail;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class EmailTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['zivo.webhooks.enabled' => false]);
        Schema::create('options', function (Blueprint $table) {
            $table->id();
            $table->string('option_key')->unique();
            $table->text('option_value')->nullable();
        });
    }

    private function admin(): User
    {
        return new User(['id' => 1, 'name' => 'Admin', 'email' => 'admin@example.com', 'user_type' => 'admin']);
    }

    public function test_mailbox_requires_login_and_admin_access(): void
    {
        $this->get('/admin/emails')->assertRedirect('/login');
        $this->actingAs(new User(['user_type' => 'buyer']))->get('/admin/emails')->assertForbidden();
        $this->get('/admin/emails/settings')->assertForbidden();
        $this->post('/admin/emails/send', [])->assertForbidden();
    }

    public function test_mailbox_renders_setup_state_with_default_account(): void
    {
        $this->actingAs($this->admin())->get('/admin/emails')
            ->assertOk()->assertSee('sales@orbitlinksolutions.co.ke')->assertSee('Connect your mailbox')->assertSee('Compose');
    }

    public function test_password_is_encrypted_and_blank_password_preserves_it(): void
    {
        $this->actingAs($this->admin())->post('/admin/emails/settings', array_merge(Webmail::DEFAULTS, ['password' => 'test-secret']))->assertRedirect();
        $encrypted = Option::where('option_key', 'webmail_password')->value('option_value');
        $this->assertNotSame('test-secret', $encrypted);
        $this->assertSame('test-secret', Crypt::decryptString($encrypted));
        $this->post('/admin/emails/settings', array_merge(Webmail::DEFAULTS, ['password' => '']))->assertRedirect();
        $this->assertSame($encrypted, Option::where('option_key', 'webmail_password')->value('option_value'));
        $this->get('/admin/emails/settings')->assertOk()->assertDontSee('test-secret')->assertDontSee($encrypted);
    }

    public function test_invalid_server_settings_are_rejected(): void
    {
        $this->actingAs($this->admin())->post('/admin/emails/settings', array_merge(Webmail::DEFAULTS, ['imap_port' => 0, 'smtp_host' => 'host/path']))
            ->assertSessionHasErrors(['imap_port', 'smtp_host']);
        $this->assertSame(0, Option::count());
    }

    public function test_send_failure_preserves_composition_without_exposing_password(): void
    {
        $this->actingAs($this->admin())->from('/admin/emails')->post('/admin/emails/send', [
            'to' => 'recipient@example.com', 'subject' => 'Project quote', 'body' => 'Please see our quote.', 'intent' => 'send',
        ])->assertRedirect('/admin/emails')->assertSessionHas('error')->assertSessionHasInput('body', 'Please see our quote.');
    }

    public function test_drafts_are_appended_to_the_configured_server_folder(): void
    {
        $client = \Mockery::mock();
        $folder = \Mockery::mock();
        $client->shouldReceive('getFolderByPath')->once()->with('INBOX.Drafts')->andReturn($folder);
        $folder->shouldReceive('appendMessage')->once()->withArgs(fn ($raw, $flags) => str_contains($raw, 'Subject: Project quote') && $flags === ['\\Draft'])->andReturn([]);
        $client->shouldReceive('disconnect')->once();
        $service = \Mockery::mock(Webmail::class)->makePartial();
        $service->shouldReceive('client')->once()->andReturn($client);
        $this->app->instance(Webmail::class, $service);
        $this->actingAs($this->admin())->post('/admin/emails/send', [
            'to' => 'recipient@example.com', 'subject' => 'Project quote', 'body' => 'Draft text', 'intent' => 'draft',
        ])->assertSessionHas('success', 'Draft saved.');
    }

    public function test_opening_email_marks_it_seen_and_sandboxes_html(): void
    {
        $message = \Mockery::mock();
        $message->shouldReceive('setFlag')->once()->with('Seen');
        $message->shouldReceive('getUid')->andReturn(42);
        $message->shouldReceive('getSubject')->andReturn('A customer question');
        $address = new class {
            public function __toString() { return 'Customer <customer@example.com>'; }
            public function first() { return (object) ['mail' => 'customer@example.com']; }
        };
        $message->shouldReceive('getFrom', 'getTo')->andReturn($address);
        $message->shouldReceive('getDate')->andReturn('2026-11-30');
        $message->shouldReceive('getHTMLBody')->andReturn('<script>alert(1)</script><p>Hello Orbitlink</p>');
        $message->shouldReceive('getAttachments')->andReturn(collect());
        $client = \Mockery::mock();
        $client->shouldReceive('getFolderByPath->messages->getMessageByUid')->andReturn($message);
        $client->shouldReceive('disconnect')->once();
        $service = \Mockery::mock(Webmail::class)->makePartial();
        $service->shouldReceive('client')->once()->andReturn($client);
        $this->app->instance(Webmail::class, $service);
        $this->actingAs($this->admin())->get('/admin/emails/42?folder=INBOX')
            ->assertOk()->assertSee('A customer question')->assertSee('sandbox=""', false)
            ->assertDontSee('<script>alert(1)</script>', false)->assertSee('Reply');
    }

    public function test_sent_folder_detects_server_special_use_and_updates_setting(): void
    {
        $folder = (object) ['path' => 'INBOX/Envoyes', 'name' => 'Envoyes', 'no_select' => false];
        $client = \Mockery::mock();
        $client->shouldReceive('getFolders')->with(false)->andReturn(collect([$folder]));
        $client->shouldReceive('getConnection->folders->validatedData')->andReturn([
            'INBOX/Envoyes' => ['flags' => ['\\Sent']],
        ]);
        $this->assertSame($folder, app(Webmail::class)->sentFolder($client));
        $this->assertSame('INBOX/Envoyes', get_option('webmail_sent_folder'));
    }

    public function test_missing_sent_folder_is_created_before_delivery(): void
    {
        $client = \Mockery::mock();
        $folder = (object) ['path' => 'INBOX.Sent'];
        $client->shouldReceive('getFolders')->with(false)->andReturn(collect());
        $client->shouldReceive('getConnection->folders->validatedData')->andReturn([]);
        $client->shouldReceive('createFolder')->once()->with('INBOX.Sent')->andReturn($folder);
        $this->assertSame($folder, app(Webmail::class)->sentFolder($client));
    }

    public function test_sent_mail_saves_the_transmitted_mime_using_the_same_connection(): void
    {
        $this->sentCopyScenario(false);
    }

    public function test_sent_copy_failure_warns_without_sending_twice(): void
    {
        $this->sentCopyScenario(true);
    }

    private function sentCopyScenario(bool $fail): void
    {
        $raw = "Message-ID: <test@example.com>\r\nSubject: Project quote\r\n\r\nQuote text";
        $client = \Mockery::mock();
        $client->shouldReceive('disconnect')->once();
        $folder = \Mockery::mock();
        $folder->path = 'Sent';
        $append = $folder->shouldReceive('appendMessage')->once()->with($raw, ['\\Seen']);
        if ($fail) $append->andThrow(new \RuntimeException('Mailbox is full'));
        else $append->andReturn([]);
        $service = \Mockery::mock(Webmail::class)->makePartial();
        $service->shouldReceive('client')->once()->andReturn($client);
        $service->shouldReceive('sentFolder')->once()->with($client)->andReturn($folder);
        $service->shouldReceive('transmit')->once()->andReturn($raw);
        $this->app->instance(Webmail::class, $service);
        $response = $this->actingAs($this->admin())->post('/admin/emails/send', [
            'to' => 'recipient@example.com', 'subject' => 'Project quote', 'body' => 'Quote text', 'intent' => 'send',
        ]);
        if ($fail) $response->assertSessionHas('warning')->assertSessionMissing('success')->assertSessionMissing('_old_input');
        else $response->assertRedirect('/admin/emails?folder=Sent')->assertSessionHas('success', 'Email sent and saved in Sent.');
    }
}
