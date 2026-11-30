@extends('layouts.appbar')
@section('content')
@include('admin.emails.style')
<div class="content-wrapper"><div class="mail-app">
    @include('admin.emails.notices')
    <main class="mail-panel">
        <div class="mail-toolbar"><a class="mail-icon" aria-label="Back to mailbox" href="{{ route('admin.emails.index', ['folder' => $folder]) }}"><i class="fas fa-arrow-left"></i></a>
            <form method="POST" action="{{ route('admin.emails.action', ['uid' => $message->getUid()]) }}">@csrf<input name="folder" type="hidden" value="{{ $folder }}"><button class="mail-icon" name="action" value="trash" aria-label="Move to trash"><i class="far fa-trash-alt"></i></button><button class="mail-icon" name="action" value="unread" aria-label="Mark unread"><i class="far fa-envelope"></i></button></form>
        </div>
        <article class="mail-reader"><h2>{{ (string) $message->getSubject() }}</h2><strong>{{ (string) $message->getFrom() }}</strong><div class="text-muted mb-4">To: {{ (string) $message->getTo() }} · {{ (string) $message->getDate() }}</div>
            @if($message->getHTMLBody())
            @php($safeDocument = '<meta http-equiv="Content-Security-Policy" content="default-src \'none\'; img-src data:; style-src \'unsafe-inline\'"><style>body{font:14px/1.6 Arial;overflow-wrap:anywhere}</style>'.$message->getHTMLBody())
            <iframe title="Email message" sandbox="" referrerpolicy="no-referrer" style="width:100%;height:55vh;border:0" srcdoc="{{ $safeDocument }}"></iframe>
            @else<pre>{{ $message->getTextBody() }}</pre>@endif
            <div class="my-4">@foreach($message->getAttachments()->values() as $part => $attachment)<a class="btn btn-light mr-2 mb-2" href="{{ route('admin.emails.attachment', ['uid' => $message->getUid(), 'part' => $part, 'folder' => $folder]) }}"><i class="fas fa-paperclip"></i> {{ $attachment->name }}</a>@endforeach</div>
            @php($isDraft = $folder === app(\App\Services\Webmail::class)->settings()['drafts_folder'])
            <button class="btn btn-outline-secondary" onclick="document.getElementById('composeMail').showModal()"><i class="fas fa-{{ $isDraft ? 'pen' : 'reply' }} mr-2"></i>{{ $isDraft ? 'Edit draft' : 'Reply' }}</button>
        </article>
    </main>
    @include('admin.emails.compose', ['replyTo' => ($isDraft ? $message->getTo() : $message->getFrom())->first()?->mail, 'replySubject' => ($isDraft ? '' : 'Re: ').(string) $message->getSubject(), 'draftBody' => $isDraft ? ($message->getTextBody() ?: strip_tags($message->getHTMLBody())) : ''])
</div></div>
@endsection
