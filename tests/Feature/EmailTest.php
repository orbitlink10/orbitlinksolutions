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

    public function test_default_signature_has_html_and_plain_text_versions_and_escapes_body(): void
    {
        $email = (new \Symfony\Component\Mime\Email)->text('Hello');
        app(Webmail::class)->sign($email, '<script>alert(1)</script>');
        $this->assertStringContainsString('Networking, CCTV & Fibre Solutions', $email->getTextBody());
        $this->assertStringContainsString('+254743720551', $email->getTextBody());
        $this->assertStringContainsString('Explore our products', $email->getHtmlBody());
        $this->assertStringContainsString('&lt;script&gt;', $email->getHtmlBody());
        $this->assertStringNotContainsString('<script>', $email->getHtmlBody());
        $this->assertSame(1, substr_count($email->getHtmlBody(), 'Explore our products'));
        $dom = new \DOMDocument();
        @$dom->loadHTML($email->getHtmlBody());
        $xpath = new \DOMXPath($dom);
        $this->assertSame(1, $xpath->query('//*[@id="email-message-card"]//*[@id="email-message"]')->length);
        $footer = $xpath->query('//*[@id="email-footer"]')->item(0);
        $this->assertStringContainsString('+254743720551', $footer->textContent);
        $this->assertStringContainsString('https://orbitlinksolutions.co.ke', $footer->textContent);
        $this->assertStringContainsString('Lyric House', $footer->textContent);
        $this->assertSame(0, $xpath->query('//*[@id="email-message-card"]//*[@id="email-footer"]')->length);
    }

    public function test_signature_can_be_disabled(): void
    {
        Option::create(['option_key' => 'webmail_signature_enabled', 'option_value' => '0']);
        $email = (new \Symfony\Component\Mime\Email)->text('Hello');
        app(Webmail::class)->sign($email, 'Hello');
        $this->assertSame('Hello', $email->getTextBody());
        $this->assertNull($email->getHtmlBody());
    }

    public function test_incoming_email_resolves_embedded_images_and_allows_remote_images(): void
    {
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII=');
        $message = \Mockery::mock();
        $message->shouldReceive('getHTMLBody')->andReturn('<img src="cid:logo%40sender"><img src="https://sender.example/banner.png"><img src="cid:bad">');
        $message->shouldReceive('getAttachments')->andReturn(collect([
            (object) ['id' => '<logo@sender>', 'content' => $png],
            (object) ['id' => 'bad', 'content' => '<script>alert(1)</script>'],
        ]));
        $html = app(Webmail::class)->incomingHtml($message);
        $this->assertStringContainsString('src="data:image/png;base64,'.base64_encode($png).'"', $html);
        $this->assertStringContainsString('src="https://sender.example/banner.png"', $html);
        $this->assertStringContainsString("img-src data: https: http:", $html);
        $this->assertStringContainsString("default-src 'none'", $html);
        $this->assertStringContainsString('src="cid:bad"', $html);
        $this->assertStringNotContainsString('data:text/html', $html);
    }

    public function test_newest_received_message_is_first_even_when_imap_returns_ascending_results(): void
    {
        $makeMessage = function ($uid, $subject) {
            $message = \Mockery::mock();
            $message->shouldReceive('getUid')->andReturn($uid);
            $message->shouldReceive('getSubject')->andReturn($subject);
            $message->shouldReceive('hasFlag')->andReturn(false);
            $message->shouldReceive('getFrom')->andReturn('Customer');
            $message->shouldReceive('getAttachments')->andReturn(collect());
            $message->shouldReceive('getDate')->andReturn(collect([\Carbon\Carbon::parse('2026-11-30 12:00:00', 'Africa/Nairobi')]));
            return $message;
        };
        $older = $makeMessage(1, 'Older received email');
        $newer = $makeMessage(2, 'Newer received email');
        $paginator = new \Illuminate\Pagination\LengthAwarePaginator(collect([$older, $newer]), 52, 50, 2);
        $query = \Mockery::mock();
        $query->shouldReceive('all', 'leaveUnread')->andReturnSelf();
        $query->shouldReceive('setFetchOrder')->once()->with('desc')->andReturnSelf();
        $query->shouldReceive('paginate')->once()->with(50, 2, 'page')->andReturn($paginator);
        $client = \Mockery::mock();
        $client->shouldReceive('getFolders')->with(false)->andReturn(collect());
        $client->shouldReceive('getFolderByPath->messages')->andReturn($query);
        $client->shouldReceive('disconnect')->once();
        $service = \Mockery::mock(Webmail::class)->makePartial();
        $service->shouldReceive('client')->once()->andReturn($client);
        $this->app->instance(Webmail::class, $service);
        $this->actingAs($this->admin())->get('/admin/emails?page=2')->assertOk()
            ->assertSeeInOrder(['Newer received email', 'Older received email'])
            ->assertViewHas('messages', fn ($messages) => $messages->currentPage() === 2 && $messages->total() === 52);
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
