<?php

namespace App\Services;

use Illuminate\Support\Facades\Crypt;
use Webklex\PHPIMAP\ClientManager;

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
