@extends('admindashboard::layout')

@section('content')
@php
    use Articles\Support\MockBilling as MB;
    use Articles\Support\MoneyFlow as MF;
    $card = 'bg-white rounded-2xl p-5 sm:p-6 card-ring';
    $by = $summary['by'];
    $type = fn ($kind) => MF::KINDS[$kind]['cash'] ? ['cash', __('Cash'), 'bg-green-50 text-green-700'] : (in_array($kind, ['author_share', 'reviewer_fee']) ? ['owed', __('Owed'), 'bg-yellow-50 text-yellow-700'] : ['tokens', __('Tokens'), 'bg-gold/15 text-primary-dark']);
    $rules = [
        'topup'        => __('Reader pays cash for a token pack.'),
        'gateway'      => __(':p% of every cash payment.', ['p' => MB::GATEWAY_RATE * 100]),
        'bonus'        => __('Free tokens from packs, promos and referrals. Costs Werta only when spent.'),
        'sale'         => __(':n tokens per paper, bought or gifted.', ['n' => MB::ARTICLE_TOKENS]),
        'subscription' => __(':n tokens a month. Authors earn nothing from these reads.', ['n' => MB::SUB_TOKENS]),
        'author_share' => __(':rm per copy bought or gifted.', ['rm' => MB::rm(MB::AUTHOR_PER_COPY)]),
        'publish_fee'  => __(':rm after a premium paper is accepted.', ['rm' => MB::rm(MB::PUBLISH_FEE)]),
        'reviewer_fee' => MB::REVIEWER_FEE_ON ? __('Proposed :rm per completed review.', ['rm' => MB::rm(MB::REVIEWER_FEE)]) : __('Switched off: reviewing is a staff duty.'),
        'withdrawal'   => __('Author cashes out earnings (min :rm).', ['rm' => MB::rm(MB::MIN_WITHDRAW)]),
    ];
@endphp
<div>
    <div class="mb-6 sm:mb-8 flex flex-wrap justify-between items-end gap-3">
        <div>
            <h1 class="font-display text-3xl sm:text-4xl text-dark">{{ __('Money flow') }}</h1>
            <p class="text-sm text-gray-500 mt-1">{{ __('Every ringgit and token, from the reader\'s top-up to the author\'s payout.') }}</p>
        </div>
        <span class="text-[10px] font-bold tracking-wider text-primary bg-cream-light border border-gold rounded-full px-3 py-1">{{ __('DEMO DATA — this session is recorded live, earlier history is estimated') }}</span>
    </div>

    {{-- Headline balances --}}
    <div class="grid grid-cols-2 lg:grid-cols-3 xl:grid-cols-6 gap-4 mb-8">
        @foreach([
            [__('Cash received'), $summary['cash_in'], 'bi-box-arrow-in-down', __('top-ups + publish fees')],
            [__('Werta earnings'), $summary['net'], 'bi-bank', __('after authors, reviewers and fees')],
            [__('Held for readers'), $summary['reader_tokens'], 'bi-wallet2', __('unused paid tokens')],
            [__('Owed to authors'), $summary['author_owed'], 'bi-pen', __('earned, not yet withdrawn')],
            [__('Reviewer honorarium'), $summary['reviewer_owed'], 'bi-patch-check', MB::REVIEWER_FEE_ON ? __('proposed') : __('switched off')],
            [__('Gateway fees'), $by['gateway'], 'bi-credit-card', __(':p% of cash in', ['p' => MB::GATEWAY_RATE * 100])],
        ] as [$label, $sen, $icon, $sub])
            <div class="{{ $card }}">
                <div class="flex items-center justify-between">
                    <p class="text-[11px] font-bold uppercase tracking-wider text-gray-400">{{ $label }}</p>
                    <i class="bi {{ $icon }} text-gold text-lg"></i>
                </div>
                <div class="text-2xl font-bold text-dark mt-1">{{ MB::rm($sen) }}</div>
                <div class="text-xs text-gray-400 mt-0.5">{{ $sub }}</div>
            </div>
        @endforeach
    </div>

    <div class="grid grid-cols-1 xl:grid-cols-5 gap-6 mb-8">
        {{-- How money moves --}}
        <div class="xl:col-span-3 {{ $card }}">
            <h2 class="font-display text-2xl text-dark">{{ __('How money moves') }}</h2>
            <p class="text-xs text-gray-400 mb-4">{{ __('Each rule, who pays whom, and the total so far.') }}</p>
            <div class="space-y-2">
                @foreach(MF::KINDS as $fk => $k)
                    @php [$t, $tLabel, $tClass] = $type($fk); @endphp
                    <a href="{{ url('/' . $role . '/money-flow?kind=' . $fk) }}#journal" class="flow-row grid grid-cols-12 items-center gap-2 p-3 rounded-xl hover:bg-cream/70 transition-colors {{ $kind === $fk ? 'bg-gold/10' : '' }}">
                        <div class="col-span-12 sm:col-span-4 flex items-center gap-2 text-sm font-semibold text-dark">
                            <i class="bi {{ MF::PARTIES[$k['from']]['icon'] }} text-primary"></i> {{ __(MF::PARTIES[$k['from']]['label']) }}
                            <i class="bi bi-arrow-right text-gold"></i>
                            <i class="bi {{ MF::PARTIES[$k['to']]['icon'] }} text-primary"></i> {{ __(MF::PARTIES[$k['to']]['label']) }}
                        </div>
                        <div class="col-span-8 sm:col-span-5 min-w-0">
                            <div class="text-sm text-dark">{{ __($k['label']) }} <span class="text-[10px] font-bold uppercase px-1.5 py-0.5 rounded {{ $tClass }}">{{ $tLabel }}</span></div>
                            <div class="text-xs text-gray-400">{{ $rules[$fk] }}</div>
                        </div>
                        <div class="col-span-4 sm:col-span-3 text-right font-bold text-dark">{{ MB::rm($by[$fk]) }}</div>
                    </a>
                @endforeach
            </div>
        </div>

        {{-- Reconciliation --}}
        <div class="xl:col-span-2 {{ $card }} self-start">
            <h2 class="font-display text-2xl text-dark">{{ __('Where the money sits') }}</h2>
            <p class="text-xs text-gray-400 mb-4">{{ __('Cash in the bank, less what Werta still owes, is Werta\'s own earnings.') }}</p>
            @php
                $lines = [
                    [__('Cash received'), $summary['cash_in'], ''],
                    [__('Gateway fees'), -$by['gateway'], ''],
                    [__('Paid out to authors'), -$by['withdrawal'], ''],
                    [__('Bank balance'), $summary['bank'], 'total'],
                    [__('Held for readers (unused tokens)'), -$summary['reader_tokens'], ''],
                    [__('Owed to authors'), -$summary['author_owed'], ''],
                    [__('Owed to reviewers'), -$summary['reviewer_owed'], ''],
                    [__('Werta earnings'), $summary['net'], 'grand'],
                ];
            @endphp
            <dl class="text-sm">
                @foreach($lines as [$label, $sen, $style])
                    <div class="flex justify-between py-2 {{ $style ? 'border-t-2 border-gold/40 font-bold text-dark' : 'border-b border-dashed border-gold/20 text-gray-600' }} {{ $style === 'grand' ? 'text-lg' : '' }}">
                        <dt>{{ $label }}</dt>
                        <dd class="{{ $sen < 0 ? 'text-red-700' : '' }}">{{ $sen < 0 ? '− ' . MB::rm(-$sen) : MB::rm($sen) }}</dd>
                    </div>
                @endforeach
            </dl>
            <div class="mt-4 p-3 rounded-xl bg-cream-light text-xs text-primary-dark leading-relaxed">
                <i class="bi bi-info-circle"></i>
                {{ __('Bonus tokens spent so far cost Werta :rm in papers given away. They bring in no cash, but the author still earns their share.', ['rm' => MB::rm($summary['bonus_used'])]) }}
            </div>
        </div>
    </div>

    {{-- Journal --}}
    <div class="{{ $card }}" id="journal">
        <div class="flex flex-wrap justify-between items-end gap-3 mb-4">
            <div>
                <h2 class="font-display text-2xl text-dark">{{ __('Journal') }}</h2>
                <p class="text-xs text-gray-400">{{ trans_choice(':count entry|:count entries', $journal->count(), ['count' => $journal->count()]) }}@if($kind) · {{ __(MF::KINDS[$kind]['label']) }}@endif</p>
            </div>
            <div class="flex flex-wrap gap-1.5">
                <a href="{{ url('/' . $role . '/money-flow') }}#journal" class="px-3 py-1.5 rounded-lg text-xs font-semibold {{ !$kind ? 'bg-gold/10 text-primary' : 'text-gray-500 hover:bg-gray-50' }}">{{ __('All') }}</a>
                @foreach(MF::KINDS as $key => $k)
                    <a href="{{ url('/' . $role . '/money-flow?kind=' . $key) }}#journal" class="px-3 py-1.5 rounded-lg text-xs font-semibold {{ $kind === $key ? 'bg-gold/10 text-primary' : 'text-gray-500 hover:bg-gray-50' }}">{{ __($k['label']) }}</a>
                @endforeach
            </div>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm text-left">
                <thead class="bg-cream text-primary font-bold border-b border-gold/20 uppercase text-xs tracking-wider">
                    <tr>
                        <th class="px-4 py-3 rounded-tl-lg">{{ __('Date') }}</th>
                        <th class="px-4 py-3">{{ __('What happened') }}</th>
                        <th class="px-4 py-3">{{ __('From → To') }}</th>
                        <th class="px-4 py-3">{{ __('Type') }}</th>
                        <th class="px-4 py-3 text-right rounded-tr-lg">{{ __('Amount') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($journal->take(150) as $e)
                        @php [$t, $tLabel, $tClass] = $type($e['kind']); $k = MF::KINDS[$e['kind']]; @endphp
                        <tr class="{{ $e['scope'] === 'session' ? 'bg-gold/5' : '' }}">
                            <td class="px-4 py-3 whitespace-nowrap text-gray-500">{{ \Illuminate\Support\Carbon::parse($e['at'])->translatedFormat('d M Y') }}@if($e['scope'] === 'session')<div class="text-[10px] font-bold uppercase text-primary">{{ __('This session') }}</div>@endif</td>
                            <td class="px-4 py-3 text-dark">{{ $e['desc'] }}@if($e['who'])<div class="text-xs text-gray-400">{{ $e['who'] }}</div>@endif
                                @if(in_array($e['kind'], ['sale', 'subscription']) && $e['paid'] < $e['amount'])<div class="text-xs text-primary">{{ __(':rm paid with bonus tokens', ['rm' => MB::rm($e['amount'] - $e['paid'])]) }}</div>@endif
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap text-gray-600">{{ __(MF::PARTIES[$k['from']]['label']) }} <i class="bi bi-arrow-right text-gold"></i> {{ __(MF::PARTIES[$k['to']]['label']) }}</td>
                            <td class="px-4 py-3"><span class="text-[10px] font-bold uppercase px-2 py-1 rounded-full {{ $tClass }}">{{ $tLabel }}</span></td>
                            <td class="px-4 py-3 text-right font-semibold text-dark whitespace-nowrap">{{ MB::rm($e['amount']) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-4 py-14 text-center text-gray-400"><i class="bi bi-journal text-4xl block mb-2"></i>{{ __('No entries yet.') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
