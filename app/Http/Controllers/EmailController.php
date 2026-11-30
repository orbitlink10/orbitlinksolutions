<?php

namespace App\Http\Controllers;

use App\Models\Option;
use App\Services\Webmail;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\Address;

class EmailController extends Controller
{
    public function __construct(private Webmail $mailbox)
    {
        $this->middleware('auth');
        $this->middleware(function ($request, $next) {
            abort_unless($request->user()->is_admin(), 403);
            return $next($request);
        });
    }

    public function settings()
    {
        return view('admin.emails.settings', ['settings' => $this->mailbox->settings(), 'configured' => (bool) get_option('webmail_password', '')]);
    }

    public function saveSettings(Request $request)
    {
        $data = $request->validate([
            'username' => 'required|email|max:254', 'name' => 'required|string|max:100',
            'password' => 'nullable|string|max:1000',
            'imap_host' => ['required', 'regex:/^[a-zA-Z0-9.-]+$/', 'max:253'],
            'smtp_host' => ['required', 'regex:/^[a-zA-Z0-9.-]+$/', 'max:253'],
            'imap_port' => 'required|integer|between:1,65535', 'smtp_port' => 'required|integer|between:1,65535',
            'sent_folder' => 'required|string|max:200', 'drafts_folder' => 'required|string|max:200', 'trash_folder' => 'required|string|max:200',
            'signature_enabled' => 'sometimes|in:0,1',
            'signature_closing' => 'nullable|string|max:100', 'signature_tagline' => 'nullable|string|max:200',
            'signature_phone' => 'nullable|string|max:50', 'signature_address' => 'nullable|string|max:250',
            'signature_website' => 'nullable|url:http,https|max:500',
        ]);
        foreach ($data as $key => $value) {
            if ($key === 'password') {
                if (!$value) continue;
                $value = Crypt::encryptString($value);
            }
            Option::updateOrCreate(['option_key' => 'webmail_'.$key], ['option_value' => $value]);
        }
        return back()->with('success', 'Email settings saved.');
    }

    public function index(Request $request)
    {
        $request->validate(['folder' => 'nullable|string|max:200', 'q' => 'nullable|string|max:200', 'page' => 'nullable|integer|min:1']);
        $settings = $this->mailbox->settings();
        $folder = $request->input('folder', 'INBOX');
        $messages = collect(); $folders = collect(); $error = null; $client = null;
        try {
            $client = $this->mailbox->client();
            $folders = $client->getFolders(false);
            $query = $client->getFolderByPath($folder)->messages()->all()->leaveUnread()->setFetchOrder('desc');
            if ($request->filled('q')) $query->text($request->input('q'));
            $messages = $query->paginate(50, $request->integer('page', 1), 'page');
            // IMAP FETCH replies can arrive in ascending UID order even when
            // the query selected the newest page. Restore newest-received first.
            $messages->setCollection($messages->getCollection()
                ->sortByDesc(fn ($message) => (int) $message->getUid())->values());
        } catch (\Throwable $e) {
            $error = $this->connectionError();
        } finally { if ($client) $client->disconnect(); }
        return view('admin.emails.index', compact('settings', 'folder', 'messages', 'folders', 'error'));
    }

    private function connectionError(): string
    {
        return get_option('webmail_password', '')
            ? 'Could not connect to the mailbox. Check the account credentials, folder names and server settings.'
            : 'Enter the account password in Settings → Emails to connect your mailbox.';
    }

    public function show(Request $request, int $uid)
    {
        $client = null;
        try {
            $client = $this->mailbox->client();
            $folder = (string) $request->input('folder', 'INBOX');
            $message = $client->getFolderByPath($folder)->messages()->getMessageByUid($uid);
            $message->setFlag('Seen');
            return view('admin.emails.show', compact('message', 'folder'));
        } catch (\Throwable $e) {
            return redirect()->route('admin.emails.index')->with('error', $this->connectionError());
        } finally { if ($client) $client->disconnect(); }
    }

    public function attachment(Request $request, int $uid, int $part)
    {
        $client = $this->mailbox->client();
        try {
            $message = $client->getFolderByPath((string) $request->input('folder', 'INBOX'))->messages()->getMessageByUid($uid);
            $attachment = $message->getAttachments()->values()->get($part);
            abort_unless($attachment, 404);
            return response()->streamDownload(fn () => print($attachment->content), basename($attachment->name), ['Content-Type' => 'application/octet-stream', 'X-Content-Type-Options' => 'nosniff']);
        } finally { $client->disconnect(); }
    }

    public function action(Request $request, int $uid)
    {
        $data = $request->validate(['folder' => 'required|string|max:200', 'action' => 'required|in:star,unstar,unread,trash']);
        $client = null;
        try {
            $client = $this->mailbox->client();
            $message = $client->getFolderByPath($data['folder'])->messages()->getMessageByUid($uid);
            match ($data['action']) {
                'star' => $message->setFlag('Flagged'), 'unstar' => $message->unsetFlag('Flagged'),
                'unread' => $message->unsetFlag('Seen'), 'trash' => $message->move($this->mailbox->settings()['trash_folder']),
            };
            return redirect()->route('admin.emails.index', ['folder' => $data['folder']])->with('success', 'Message updated.');
        } catch (\Throwable $e) { return back()->with('error', 'Could not update the message. Check your connection and folder settings.'); }
        finally { if ($client) $client->disconnect(); }
    }

    public function send(Request $request)
    {
        $data = $request->validate([
            'to' => 'required|email|max:254', 'cc' => 'nullable|email|max:254', 'bcc' => 'nullable|email|max:254',
            'subject' => 'required|string|max:998', 'body' => 'required|string|max:200000',
            'attachments' => 'nullable|array|max:10', 'attachments.*' => 'file|max:10240',
            'intent' => 'required|in:send,draft',
        ]);
        $client = null;
        try {
            $s = $this->mailbox->settings();
            $email = (new Email)->from(new Address($s['username'], $s['name']))->to($data['to'])->subject($data['subject'])->text($data['body']);
            foreach (['cc', 'bcc'] as $field) if (!empty($data[$field])) $email->$field($data[$field]);
            foreach ($request->file('attachments', []) as $file) $email->attachFromPath($file->getRealPath(), $file->getClientOriginalName());
            $client = $this->mailbox->client();
            if ($data['intent'] === 'draft') {
                $client->getFolderByPath($s['drafts_folder'])->appendMessage($email->toString(), ['\\Draft']);
                return back()->with('success', 'Draft saved.');
            }
            // Resolve/create the Sent mailbox before delivering anything.
            // Draft bodies remain unsigned so editing a draft cannot duplicate the signature.
            $this->mailbox->sign($email, $data['body']);
            $sentFolder = $this->mailbox->sentFolder($client);
            $sentRaw = $this->mailbox->transmit($email);
        } catch (\Throwable $e) {
            return back()->withInput($request->except(['attachments', 'password']))->with('error', 'Message was not sent or saved. Check your email settings and connection.');
        } finally {
            // Keep this connection for APPEND after successful delivery.
            if (!isset($sentRaw) && $client) $client->disconnect();
        }
        try {
            // Store the actual transmitted MIME, including its Message-ID.
            $sentFolder->appendMessage($sentRaw, ['\\Seen']);
        } catch (\Throwable $e) {
            Log::warning('Webmail Sent-folder append failed after SMTP delivery.', ['folder' => $sentFolder->path, 'exception_type' => get_class($e)]);
            return redirect()->route('admin.emails.index')->with('warning', 'Email sent, but its Sent-folder copy could not be saved. Do not resend. Check the Sent folder permissions and mailbox storage quota.');
        } finally { if ($client) $client->disconnect(); }
        return redirect()->route('admin.emails.index', ['folder' => $sentFolder->path])->with('success', 'Email sent and saved in Sent.');
    }
}
