@extends('layouts.appbar')
@section('content')
@include('admin.emails.style')
<div class="content-wrapper"><div class="mail-app">
    <header class="mail-top"><div class="mail-brand"><i class="fas fa-envelope"></i>Emails</div><form class="mail-search" method="GET"><button aria-label="Search mail"><i class="fas fa-search"></i></button><input type="hidden" name="folder" value="{{ $folder }}"><input name="q" placeholder="Search mail" aria-label="Search mail" value="{{ request('q') }}"></form><a class="mail-settings" href="{{ route('admin.emails.settings') }}" aria-label="Email settings"><i class="fas fa-cog"></i></a></header>
    @include('admin.emails.notices')
    @if($error)<div class="alert alert-info">{{ $error }} <a href="{{ route('admin.emails.settings') }}">Open Email Settings</a></div>@endif
    <div class="mail-layout">
        <aside><button class="mail-compose" onclick="document.getElementById('composeMail').showModal()"><i class="fas fa-pen"></i>Compose</button>
            <nav class="mail-folders" aria-label="Mail folders">
                @foreach(['INBOX' => ['Inbox', 'inbox'], $settings['sent_folder'] => ['Sent', 'paper-plane'], $settings['drafts_folder'] => ['Drafts', 'file'], $settings['trash_folder'] => ['Trash', 'trash']] as $path => [$label, $icon])
                <a href="{{ route('admin.emails.index', ['folder' => $path]) }}" class="{{ $folder === $path ? 'active' : '' }}"><i class="fas fa-{{ $icon }}"></i>{{ $label }}</a>
                @endforeach
                @foreach($folders as $serverFolder)
                    @if(!in_array($serverFolder->path, ['INBOX', $settings['sent_folder'], $settings['drafts_folder'], $settings['trash_folder']]))
                    <a href="{{ route('admin.emails.index', ['folder' => $serverFolder->path]) }}" class="{{ $folder === $serverFolder->path ? 'active' : '' }}"><i class="far fa-folder"></i>{{ $serverFolder->name }}</a>
                    @endif
                @endforeach
            </nav><div class="mail-account">{{ $settings['username'] }}<br>Secure SSL/TLS</div>
        </aside>
        <main class="mail-panel"><div class="mail-toolbar"><a class="mail-icon" href="{{ request()->fullUrl() }}" aria-label="Refresh mailbox"><i class="fas fa-redo"></i></a><span>{{ $folder === 'INBOX' ? 'Inbox' : $folder }}</span><span class="mail-range">{{ $messages instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator ? $messages->total().' messages' : '' }}</span></div>
            <div class="mail-tabs"><div class="mail-tab"><i class="fas fa-inbox"></i>{{ $folder === 'INBOX' ? 'Primary' : 'Messages' }}</div></div>
            @forelse($messages as $message)
            @php($messageUrl = route('admin.emails.show', ['uid' => $message->getUid(), 'folder' => $folder]))
            <div class="mail-row {{ !$message->hasFlag('Seen') ? 'unread' : '' }}">
                <form method="POST" action="{{ route('admin.emails.action', ['uid' => $message->getUid()]) }}">@csrf<input type="hidden" name="folder" value="{{ $folder }}"><button class="mail-star {{ $message->hasFlag('Flagged') ? 'starred' : '' }}" name="action" value="{{ $message->hasFlag('Flagged') ? 'unstar' : 'star' }}" aria-label="{{ $message->hasFlag('Flagged') ? 'Unstar message' : 'Star message' }}">{{ $message->hasFlag('Flagged') ? '★' : '☆' }}</button></form>
                <a href="{{ $messageUrl }}">{{ (string) ($folder === $settings['sent_folder'] ? $message->getTo() : $message->getFrom()) }}</a>
                <a class="mail-subject" href="{{ $messageUrl }}">{{ (string) $message->getSubject() ?: '(no subject)' }} @if($message->getAttachments()->count())<i class="fas fa-paperclip ml-2"></i>@endif</a>
                @php($messageDate = $message->getDate()->first()?->copy()->timezone('Africa/Nairobi'))
                <a class="mail-date" href="{{ $messageUrl }}" title="{{ $messageDate?->format('M j, Y H:i T') }}">{{ $messageDate?->format($messageDate->isToday() ? 'H:i' : 'M j') }}</a>
            </div>
            @empty
            <div class="mail-empty"><i class="far fa-envelope fa-3x mb-3"></i><h5>{{ $error ? 'Connect your mailbox' : 'No messages found' }}</h5><p>{{ $error ? 'Your emails will appear here once the account is connected.' : 'Try another folder or search.' }}</p></div>
            @endforelse
            @if($messages instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator)<div class="mail-pagination">{{ $messages->appends(request()->except('page'))->links('pagination::bootstrap-4') }}</div>@endif
        </main>
    </div>
    @include('admin.emails.compose')
</div></div>
@endsection
