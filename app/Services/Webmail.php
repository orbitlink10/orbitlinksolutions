<?php

namespace App\Services;

use Illuminate\Support\Facades\Crypt;
use Webklex\PHPIMAP\ClientManager;
use App\Models\Option;
use Symfony\Component\Mailer\Transport;
use Symfony\Component\Mime\Email;

class Webmail
{
    public const DEFAULTS = [
        'username' => 'sales@orbitlinksolutions.co.ke',
        'name' => 'Orbitlink Solutions',
        'imap_host' => 'mail.orbitlinksolutions.co.ke',
        'imap_port' => 993,
        'smtp_host' => 'mail.orbitlinksolutions.co.ke',
        'smtp_port' => 465,
        'sent_folder' => 'INBOX.Sent',
        'drafts_folder' => 'INBOX.Drafts',
        'trash_folder' => 'INBOX.Trash',
        'signature_enabled' => '1',
        'signature_closing' => 'Kind regards,',
        'signature_tagline' => 'Networking, CCTV & Fibre Solutions',
        'signature_phone' => '+254743720551',
        'signature_address' => 'Lyric House, Kimathi Street, Nairobi',
        'signature_website' => 'https://orbitlinksolutions.co.ke',
    ];

    public function settings(): array
    {
        $values = [];
        foreach (self::DEFAULTS as $key => $default) {
            $values[$key] = get_option('webmail_'.$key, $default);
        }
        return $values;
    }

    public function password(): string
    {
        $encrypted = get_option('webmail_password', '');
        return $encrypted ? Crypt::decryptString($encrypted) : '';
    }

    public function incomingHtml($message): string
    {
        $html = (string) $message->getHTMLBody();
        if (stripos($html, 'cid:') !== false) {
            $images = [];
            foreach ($message->getAttachments() as $attachment) {
                $cid = trim((string) $attachment->id, '<>');
                if ($cid === '') continue;
                $content = (string) $attachment->content;
                // Validate the bytes instead of trusting the sender's MIME type.
                $info = @getimagesizefromstring($content);
                $mime = $info['mime'] ?? '';
                if (!in_array($mime, ['image/png', 'image/jpeg', 'image/gif', 'image/webp', 'image/bmp'], true)) continue;
                $images[$cid] = 'data:'.$mime.';base64,'.base64_encode($content);
            }
            $html = preg_replace_callback('~cid:([^\s"\'<>\)]+)~i', function ($match) use ($images) {
                $cid = rawurldecode(html_entity_decode($match[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                return $images[$cid] ?? $match[0];
            }, $html);
        }
        return '<meta http-equiv="Content-Security-Policy" content="default-src \'none\'; img-src data: https: http:; style-src \'unsafe-inline\'; base-uri \'none\'; form-action \'none\'">'
            .'<style>body{font:14px/1.6 Arial;overflow-wrap:anywhere}img{max-width:100%;height:auto}</style>'.$html;
    }

    public function sign(Email $email, string $body): void
    {
        $settings = $this->settings();
        if ($settings['signature_enabled'] !== '1') return;
        $text = implode("\n", array_filter([
            $settings['signature_closing'], $settings['name'], $settings['signature_tagline'],
            $settings['signature_phone'], $settings['username'], $settings['signature_address'], $settings['signature_website'],
        ]));
        $email->text($body."\n\n".$text)->html(view('admin.emails.outgoing', compact('body', 'settings'))->render());
    }

    public function sentFolder($client)
    {
        $configured = $this->settings()['sent_folder'];
        $folders = $client->getFolders(false);
        $folder = $folders->first(fn ($folder) => $folder->path === $configured && !$folder->no_select);
        if (!$folder) {
            // SPECIAL-USE flags also identify localized Sent folder names.
            $listed = $client->getConnection()->folders('', '*')->validatedData();
            $sentPath = null;
            foreach ($listed as $path => $details) {
                if (in_array('\\sent', array_map('strtolower', $details['flags'] ?? []), true)) {
                    $sentPath = $path;
                    break;
                }
            }
            $folder = $folders->first(fn ($folder) => !$folder->no_select && $folder->path === $sentPath);
            $folder ??= $folders->first(fn ($folder) => !$folder->no_select && in_array(strtolower($folder->name), ['sent', 'sent mail', 'sent messages', 'sent items'], true));
            $folder ??= $client->createFolder($configured);
            Option::updateOrCreate(['option_key' => 'webmail_sent_folder'], ['option_value' => $folder->path]);
        }
        return $folder;
    }

    public function transmit(Email $email): string
    {
        $s = $this->settings();
        $dsn = sprintf('smtps://%s:%s@%s:%d', rawurlencode($s['username']), rawurlencode($this->password()), $s['smtp_host'], $s['smtp_port']);
        $sent = Transport::fromDsn($dsn)->send($email);
        if (!$sent) throw new \RuntimeException('SMTP did not return a sent message.');
        return $sent->toString();
    }

    public function client()
    {
        if (!$this->password()) {
            throw new \RuntimeException('Add the email account password in Settings → Emails to connect.');
        }
        $s = $this->settings();
        $client = (new ClientManager)->make([
            'host' => $s['imap_host'], 'port' => (int) $s['imap_port'],
            'encryption' => 'ssl', 'validate_cert' => true,
            'username' => $s['username'], 'password' => $this->password(),
            'protocol' => 'imap', 'timeout' => 15,
        ]);
        $client->connect();
        return $client;
    }
}
