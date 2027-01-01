@use('Paymenter\Extensions\Others\BloxentPartners\Admin\Pages\Partners')
@use('Paymenter\Extensions\Others\BloxentPartners\Livewire\Mine')
@use('Paymenter\Extensions\Others\BloxentPartners\Models\Shop')
@php($per = fn (float $is): string => rtrim(rtrim(number_format($is, 2, '.', ''), '0'), '.')."\u{a0}%")
<x-filament-panels::page>
@include('bxpartners::look')
<style>.bxp-list td { vertical-align: top; overflow-wrap: break-word; }
@media (max-width: 60rem) { .bxp-list table { min-width: 0; } .bxp-list thead { display: none; } .bxp-list :is(table, tbody) { display: block; } .bxp-list tr { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 12rem), 1fr)); gap: .5rem 1rem; padding-block: .9rem; border-top: 1px solid var(--line); } .bxp-list tr:first-child { border: 0; } .bxp-list tr td { padding: 0; border: 0; overflow-wrap: anywhere; } .bxp-list td.is-sum { text-align: start; } }
@media (max-width: 60rem) { .bxp-list.is-book tr { grid-template-columns: 1fr 1fr; gap: .25rem 1rem; } .bxp-list.is-book td:empty { display: none; } .bxp-list.is-book td.is-sum { text-align: end; } .bxp-list.is-book td:nth-child(2) { text-align: end; } }</style>
<div class="bxy">
    <div class="bxy-row" wire:key="tabs"><div class="bxy-set" role="tablist">@foreach (Partners::TABS as $key => $name)<button type="button" role="tab" class="bxy-key {{ $on === $key ? 'is-on' : '' }}" aria-selected="{{ $on === $key ? 'true' : 'false' }}" wire:click="$set('tab', '{{ $key }}')">{{ $name }}{{ $key === 'payouts' && $asked ? " ($asked)" : '' }}</button>@endforeach</div></div>
    @if ($on !== 'payouts')<div class="bxy-fields" wire:key="find"><label style="flex: 1 1 16rem">Search<input type="search" wire:model.live.debounce.400ms="search" placeholder="{{ $on === 'shops' ? 'Name, address or mail address' : 'Name of the shop' }}" maxlength="120"></label></div>@endif

    <section class="bxy-box" wire:key="list-{{ $on }}">
    @if ($list->isEmpty())<p class="bxy-soft">{{ $search !== '' && $on !== 'payouts' ? 'Nothing fits.' : ['shops' => 'No partner yet. Make one with New partner, or wait until a customer asks under Your own shop in the account.', 'payouts' => 'Nobody asked for a payout yet.', 'book' => 'Nothing earned yet.'][$on] }}</p>
    @elseif ($on === 'shops')
        <div class="bxy-wide bxp-list"><table><thead><tr><th>Shop</th><th>State</th><th>Prices</th><th>Sold</th><th>Ready</th><th></th></tr></thead><tbody>
        @foreach ($list as $one)<tr wire:key="shop-{{ $one->id }}">
            <td><b>{{ $one->name }}</b>@if ($one->host)<br>@if ($one->state === Shop::ON)<a href="{{ $one->url() }}" target="_blank" rel="noopener" style="text-decoration: underline">{{ $one->host }}</a>@else<span class="bxy-soft">{{ $one->host }}</span>@endif @endif<br><span class="bxy-soft" style="overflow-wrap: anywhere">{{ $one->user?->email ?? 'Account deleted' }}</span>@if ($one->state === Shop::ASKED && ! empty($one->look['why']))<br>{{ $one->look['why'] }}@endif</td>
            <td style="min-width: 8.5rem"><span class="bxy-state {{ Partners::STATES[$one->state][1] }}">{{ Partners::STATES[$one->state][0] }}</span>@if ($one->failed_at && in_array($one->state, [Shop::ON, Shop::ADDRESS], true))<br><span class="bxy-soft">{{ $one->state === Shop::ON ? 'Its address stopped answering on '.$one->failed_at->format('j M') : 'The address does not lead here yet' }}</span>@endif</td>
            <td style="white-space: nowrap">Adds {{ $per($one->uplift) }}@if ($one->share > 0)<br><span class="bxy-soft">Gets {{ $per($one->share) }} of yours</span>@endif</td>
            <td style="white-space: nowrap">{{ $one->running }} {{ $one->running === 1 ? 'service' : 'services' }}<br><span class="bxy-soft">{{ $one->people_count }} {{ $one->people_count === 1 ? 'customer' : 'customers' }}</span></td>
            <td>@forelse ($balances[$one->id] as $code => $is)<span style="white-space: nowrap">{{ Mine::sum($is['ready'], $code) }}</span>@if (! $loop->last)<br>@endif @empty<span class="bxy-soft">Nothing</span>@endforelse</td>
            <td class="is-sum">@if ($may)<div class="bxy-set" style="justify-content: inherit">@if ($one->state === Shop::ASKED){{ ($this->acceptAction)(['id' => $one->id]) }} {{ ($this->refuseAction)(['id' => $one->id]) }}@else{{ ($this->changeAction)(['id' => $one->id]) }}@if ($one->state === Shop::ADDRESS && $one->host) {{ ($this->lookAction)(['id' => $one->id]) }}@endif {{ ($this->closeAction)(['id' => $one->id, 'off' => $one->state === Shop::OFF]) }}@endif</div>@endif</td></tr>@endforeach
        </tbody></table></div>
    @elseif ($on === 'payouts')
        <div class="bxy-wide bxp-list"><table><thead><tr><th>Shop</th><th>Sum</th><th>Where to</th><th>State</th><th></th></tr></thead><tbody>
        @foreach ($list as $one)<tr wire:key="out-{{ $one->id }}"><td><b>{{ $one->shop->name }}</b><br><span class="bxy-soft">{{ $one->shop->user?->email }}</span></td><td><b style="white-space: nowrap">{{ Mine::sum($one->amount, $one->currency_code) }}</b><br><span class="bxy-soft">{{ $one->created_at->format('j M Y') }}</span></td><td style="white-space: pre-line">{{ $pays ? $one->way : '' }}</td>
            <td><span class="bxy-state {{ ['asked' => 'is-wait', 'paid' => 'is-on', 'credit' => 'is-on'][$one->state] ?? 'is-off' }}">{{ ['asked' => 'Asked', 'paid' => 'Paid', 'credit' => 'Became credit', 'refused' => 'Refused'][$one->state] }}</span>@if ($one->note)<br><span class="bxy-soft">{{ $one->note }}</span>@endif</td>
            <td class="is-sum">@if ($pays && $one->state === 'asked')<div class="bxy-set" style="justify-content: inherit">{{ ($this->paidAction)(['id' => $one->id]) }} {{ ($this->backAction)(['id' => $one->id]) }}</div>@endif</td></tr>@endforeach
        </tbody></table></div>
    @else
        <div class="bxy-wide bxp-list is-book"><table><thead><tr><th>Day</th><th>Shop</th><th>What</th><th>Bill</th><th class="is-sum">Sum</th></tr></thead><tbody>
        @foreach ($list as $one)<tr wire:key="line-{{ $one->id }}"><td>{{ $one->created_at->format('j M Y') }}@if ($one->due_at->isFuture())<br><span class="bxy-soft">Ready on {{ $one->due_at->format('j M') }}</span>@endif</td><td><b>{{ $one->shop->name }}</b></td><td>{{ Partners::KINDS[$one->kind] }}@if ($one->note || $one->service?->product)<br><span class="bxy-soft">{{ $one->note ?: $one->service->product->name }}</span>@endif</td><td>{{ $one->invoice_id ? "#$one->invoice_id" : '' }}</td><td class="is-sum"><b style="white-space: nowrap">{{ Mine::sum($one->amount, $one->currency_code) }}</b></td></tr>@endforeach
        </tbody></table></div>
    @endif
    @if ($rest)<div><button type="button" class="bxy-key" wire:click="$set('more', {{ $more + 1 }})">Show more</button></div>@endif
    </section>
    <p class="bxy-soft" wire:key="by">Bloxent by <a href="https://zrzur.com" target="_blank" rel="noopener" style="text-decoration: underline">zrzur.com</a></p>
</div>
</x-filament-panels::page>
