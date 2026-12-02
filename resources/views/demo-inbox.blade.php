@extends('layouts.app')

@section('content')
    @include('partials.navbar')
    @include('partials.werta-ui')

    <div class="wt-page">
        <a href="{{ route('demo.index') }}" class="wt-back"><i class="bi bi-arrow-left"></i> {{ __('Back to demo accounts') }}</a>

        <div class="wt-header">
            <div>
                <p class="wt-eyebrow">{{ __('Demo mailbox') }}</p>
                <h1 class="wt-title">{{ __('Sent emails') }}</h1>
                <p class="wt-subtitle">{{ __('Emails Werta would send, such as review invitations. Nothing is really mailed. The Accept and Decline buttons work like the ones in the real email.') }}</p>
            </div>
            <span class="wt-demo-tag"><i class="bi bi-info-circle"></i> {{ __('DEMO — local only') }}</span>
        </div>

        @include('partials.flash')

        @if($emails->isEmpty())
            <div class="wt-card wt-empty"><i class="bi bi-envelope"></i>{{ __('No emails yet. Submit a paper to invite a review panel.') }}</div>
        @else
            <div class="inbox">
                <div class="wt-card wt-card--flat inbox-list">
                    @foreach($emails as $m)
                        @php $r = $m->invite_token ? \Submissions\Models\SubmissionReview::where('invite_token', $m->invite_token)->first() : null; @endphp
                        <a href="{{ route('demo.inbox', ['open' => $m->id]) }}" class="inbox-item {{ $open && $open->id === $m->id ? 'is-open' : '' }} {{ $m->read_at ? '' : 'is-unread' }}">
                            <div class="d-flex justify-content-between gap-2">
                                <strong class="text-truncate">{{ $m->to_name }}</strong>
                                <span class="wt-small wt-muted text-nowrap">{{ $m->created_at->translatedFormat('d M H:i') }}</span>
                            </div>
                            <div class="wt-small text-truncate">{{ $m->subject }}</div>
                            @if($r)
                                <span class="wt-badge mt-1 {{ ['invited' => 'wt-badge--yellow', 'declined' => 'wt-badge--grey'][$r->status] ?? 'wt-badge--green' }}">{{ $r->status === 'invited' ? __('Waiting for reply') : ($r->status === 'declined' ? __('Declined') : __('Accepted')) }}</span>
                            @endif
                        </a>
                    @endforeach
                </div>

                @if($open)
                    <article class="wt-card mail">
                        <div class="mail-head">
                            <div class="wt-small wt-muted">{{ __('From') }}: Werta Editorial Office &lt;editor@werta.example&gt;</div>
                            <div class="wt-small wt-muted">{{ __('To') }}: {{ $open->to_name }} &lt;{{ $open->to_email }}&gt;</div>
                            <h2 class="mail-subject">{{ $open->subject }}</h2>
                        </div>
                        <div class="mail-body">{!! nl2br(e($open->body)) !!}</div>

                        @if($invite)
                            <div class="mail-actions">
                                @if($invite->status === 'invited')
                                    <form method="POST" action="{{ route('demo.inbox.respond', $open) }}" class="d-flex flex-wrap gap-2">
                                        @csrf
                                        <button name="answer" value="accept" class="wt-btn wt-btn--gold"><i class="bi bi-check-lg"></i> {{ __('Accept') }}</button>
                                        <button name="answer" value="decline" class="wt-btn wt-btn--outline"><i class="bi bi-x-lg"></i> {{ __('Decline') }}</button>
                                    </form>
                                @else
                                    <span class="wt-badge {{ $invite->status === 'declined' ? 'wt-badge--grey' : 'wt-badge--green' }}">
                                        {{ $invite->status === 'declined' ? __('You declined this invitation.') : __('You accepted this invitation. The paper is in your review queue.') }}
                                    </span>
                                @endif
                            </div>
                        @endif
                    </article>
                @endif
            </div>
        @endif
    </div>

    @include('partials.footer')

    <style>
        .inbox { display: grid; gap: 1.25rem; grid-template-columns: 1fr; }
        @media (min-width: 992px) { .inbox { grid-template-columns: minmax(260px, 1fr) minmax(0, 2fr); align-items: start; } }
        .inbox-list { padding: .5rem; }
        .inbox-item { display: block; padding: .8rem .9rem; border-radius: var(--radius-md); color: var(--dark); text-decoration: none; min-width: 0; }
        .inbox-item:hover { background: var(--cream-light); color: var(--dark); }
        .inbox-item.is-open { background: rgba(196,168,64,.12); }
        .inbox-item.is-unread strong::before { content: ''; display: inline-block; width: 8px; height: 8px; border-radius: 50%; background: var(--gold); margin-right: .4rem; vertical-align: middle; }
        .mail { padding: 2rem; min-width: 0; }
        .mail-head { border-bottom: 1px solid rgba(123,107,53,.15); padding-bottom: 1rem; margin-bottom: 1.25rem; }
        .mail-subject { font-family: 'IM Fell English', serif; font-size: var(--text-xl); margin: .6rem 0 0; }
        .mail-body { line-height: 1.7; color: var(--dark); overflow-wrap: anywhere; }
        .mail-actions { margin-top: 1.5rem; padding-top: 1.25rem; border-top: 1px dashed rgba(123,107,53,.3); }
    </style>
@endsection
