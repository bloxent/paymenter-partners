@use('Paymenter\Extensions\Others\BloxentPartners\Livewire\Mine')
@use('Paymenter\Extensions\Others\BloxentPartners\Models\Shop')
@php
    $t = fn (string $key, array $with = []): string => __("bxpartners::t.$key", $with);
    $sum = fn ($is, string $code): string => Mine::sum((float) $is, $code);
    $per = fn (float $is): string => rtrim(rtrim(number_format($is, 2, '.', ''), '0'), '.')."\u{a0}%";
@endphp
<div class="bx bx-page">
    @include('bxpartners::kit')
    <div class="bx-row is-apart">
        <h1 class="bx-title">{{ $one?->name ?? $t('menu') }}</h1>
        @if ($one?->state === Shop::ON)<a href="{{ $one->url() }}" target="_blank" rel="noopener"><x-button.primary type="button" tabindex="-1">{{ $t('visit') }}</x-button.primary></a>@endif
    </div>
    @if (! $one)
        <div class="bx-two">
            <form wire:submit="ask" class="bx-box bx-stack" wire:key="ask">
                <h2 class="bx-head">{{ $t('ask_head') }}</h2><p>{{ $t('ask_help') }}</p>
                <x-form.input name="name" :label="$t('name')" wire:model="name" maxlength="60" required />
                <div class="bx-stack is-close"><x-form.input name="host" :label="$t('address')" wire:model="host" maxlength="190" dir="ltr" /><p class="bx-quiet">{{ $t('ask_address') }}</p></div>
                <x-form.textarea name="why" :label="$t('why')" wire:model="why" rows="4" maxlength="900" required />
                <div class="bx-fit"><x-button.primary type="submit" wire:loading.attr="disabled">{{ $t('ask') }}</x-button.primary></div>
            </form>
            <section class="bx-box bx-stack"><h2 class="bx-head">{{ $t('how') }}</h2><ol class="bx-list">@foreach (['how_1', 'how_2', 'how_3', 'how_4'] as $step)<li>{{ $t($step) }}</li>@endforeach</ol></section>
        </div>
    @elseif ($one->state === Shop::ASKED)
        <section class="bx-box bx-stack is-close" wire:poll.30s.visible><p class="bx-state is-wait">{{ $t('is_asked') }}</p><p>{{ $t('is_asked_help') }}</p></section>
    @else
        @if (! $on)<section class="bx-box bx-stack is-close"><p class="bx-state">{{ $t('is_off') }}</p><p>{{ $t('is_off_help') }}</p></section>
        @else
            <div class="bx-row" role="tablist">@foreach (Mine::TABS as $is)<div wire:key="tab-{{ $is }}-{{ (int) ($tab === $is) }}">@if ($tab === $is)<x-button.primary type="button" role="tab" aria-selected="true">{{ $t("tab_$is") }}</x-button.primary>@else<x-button.secondary type="button" role="tab" aria-selected="false" wire:click="$set('tab', '{{ $is }}')">{{ $t("tab_$is") }}</x-button.secondary>@endif</div>@endforeach</div>
        @endif
        @if ($on && $one->state === Shop::ADDRESS && $tab !== 'address')
            <section class="bx-box bx-row is-apart" wire:key="wait"><div class="bx-stack is-close"><p class="bx-state is-wait">{{ $t('is_address') }}</p><p>{{ $t($one->host ? 'is_address_help' : 'host_none') }}</p></div><button type="button" class="bx-link" wire:click="$set('tab', 'address')">{{ $t('tab_address') }}</button></section>
        @endif

        @if ($on && $tab === 'home')
        <div class="bx-stack" wire:key="home">
            <section class="bx-box"><dl class="bx-facts">
                <div><dt>{{ $t('month') }}</dt><dd>@forelse ($month as $code => $is)<div>{{ $sum($is, $code) }}</div>@empty 0 @endforelse</dd></div>
                <div><dt>{{ $t('ready') }}</dt><dd>@forelse ($balance as $code => $is)<div>{{ $sum($is['ready'], $code) }}</div>@empty 0 @endforelse</dd></div>
                <div><dt>{{ $t('running') }}</dt><dd>{{ $running }}</dd></div>
                <div><dt>{{ $t('people') }}</dt><dd>{{ $people }}</dd></div>
            </dl></section>
            <section class="bx-box bx-stack"><h2 class="bx-head">{{ $t('sold') }}</h2>
                @if ($rows->isEmpty())<p class="bx-quiet">{{ $t('sold_none') }}</p>
                @else<ul class="bx-list">@foreach ($rows->take(10 * $more) as $row)@php($s = $row->service)<li class="bx-row is-apart" wire:key="sold-{{ $row->id }}">
                    <div class="bx-stack" style="gap: .25rem"><strong>{{ $s?->product?->name ?? $t('gone') }}</strong><span class="bx-quiet">{{ $row->created_at->isoFormat('LL') }}</span></div>
                    @if ($s)<div class="bx-stack" style="gap: .25rem; text-align: end"><strong>{{ $sum($s->price * $s->quantity, $s->currency_code) }}</strong><span class="bx-state {{ ['active' => 'is-good', 'pending' => 'is-wait', 'suspended' => 'is-bad'][$s->status] ?? '' }}">{{ __("services.statuses.$s->status") }}</span></div>@endif</li>@endforeach</ul>
                    @if ($rows->count() > 10 * $more)<button type="button" class="bx-link bx-fit" wire:click="$set('more', {{ $more + 1 }})">{{ $t('more') }}</button>@endif
                @endif
            </section>
        </div>

        @elseif ($on && $tab === 'look')
        <form wire:submit="keep" class="bx-stack" wire:key="look">
            <div class="bx-two">
                <section class="bx-box bx-stack">
                    <x-form.input name="name" :label="$t('name')" wire:model="name" maxlength="60" required />
                    <x-form.textarea name="about" :label="$t('about')" wire:model="about" rows="4" maxlength="1000" />
                    <div class="bx-stack is-close"><x-form.input name="mail" type="email" :label="$t('mail')" wire:model="mail" maxlength="190" dir="ltr" /><p class="bx-quiet">{{ $t('mail_help') }}</p></div>
                </section>
                <section class="bx-box bx-stack">
                    @foreach (['logo', 'icon'] as $what)
                        <div class="bx-stack is-close" wire:key="up-{{ $what }}"><strong>{{ $t($what) }}</strong>
                            @if ($one->$what)<div class="bx-row"><img src="{{ Storage::disk('public')->url($one->$what) }}" alt="" style="max-height: 3rem; max-width: 12rem"><button type="button" class="bx-link" wire:click="bare('{{ $what }}')">{{ $t('take_out') }}</button></div>@endif
                            <div class="bx-row bxp-file"><input id="bxp-{{ $what }}" type="file" wire:model="{{ $what }}" accept="image/png,image/jpeg,image/webp,image/gif"><label class="bx-link" for="bxp-{{ $what }}">{{ $t('choose') }}</label>@if ($this->$what)<span class="bx-quiet" style="overflow-wrap: anywhere">{{ $this->$what->getClientOriginalName() }}</span>@endif</div>
                            <p class="bx-quiet">{{ $t($what.'_help') }}</p>@error($what)<p class="bx-state is-bad" role="alert">{{ $message }}</p>@enderror</div>
                    @endforeach
                    <div class="bx-stack is-close" x-data="{ c: $wire.entangle('colour') }"><label for="bxp-colour"><strong>{{ $t('colour') }}</strong></label><div class="bx-row"><input id="bxp-colour" type="color" :value="c || '{{ $ink }}'" x-on:input="c = $event.target.value" style="inline-size: 4rem; block-size: 2.5rem; border-radius: var(--bx-small); background: none"><button type="button" class="bx-link" x-show="c" x-on:click="c = ''">{{ $t('colour_own') }}</button></div>@error('colour')<p class="bx-state is-bad" role="alert">{{ $message }}</p>@enderror</div>
                </section>
            </div>
            <style>.bxp-file input { position: absolute; opacity: 0; inline-size: 1px; block-size: 1px } .bxp-file label { cursor: pointer } .bxp-file input:focus-visible + label { outline: 2px solid currentColor; outline-offset: 2px } #bxp-colour::-webkit-color-swatch { border: 0; border-radius: var(--bx-small) } #bxp-colour::-webkit-color-swatch-wrapper { padding: 0 } #bxp-colour::-moz-color-swatch { border: 0; border-radius: var(--bx-small) }</style>
            @if ($designs)
            <section class="bx-box bx-stack"><h2 class="bx-head">{{ $t('design') }}</h2>
                <div class="bx-grid" style="--bx-min: 8rem" role="radiogroup" aria-label="{{ $t('design') }}">
                    @foreach ([['id' => '', 'name' => $t('design_own'), 'settings' => []], ...$designs] as $each)@php($c = $each['settings'])
                        <label class="bx-in bx-stack is-close bxp-design" wire:key="design-{{ $each['id'] }}"><input type="radio" name="design" wire:model="design" value="{{ $each['id'] }}">
                            @if ($c)<span class="bxp-look" style="background: {{ $c['darkBackground'] ?? '#1c1c2f' }}"><i style="background: {{ $c['darkSurface'] ?? '#292940' }}"></i><i style="background: {{ $c['darkPrimary'] ?? '#f1a967' }}"></i><i style="background: {{ $c['darkFrame'] ?? '#69e0c4' }}"></i></span>@endif
                            <span>{{ $each['name'] }}</span></label>
                    @endforeach
                </div>
            </section>
            <style>.bxp-design { cursor: pointer; border: 2px solid transparent; justify-content: end } .bxp-design input { position: absolute; opacity: 0; pointer-events: none } .bxp-design:has(:checked) { border-color: var(--bx-go, var(--color-primary)) } .bxp-design:has(:focus-visible) { outline: 2px solid var(--bx-go, var(--color-primary)); outline-offset: 2px } .bxp-look { display: flex; gap: .35rem; padding: .6rem; border-radius: .5rem } .bxp-look i { flex: 1; block-size: 1.6rem; border-radius: .35rem }</style>
            @endif
            <div class="bx-fit"><x-button.primary type="submit" wire:loading.attr="disabled">{{ $t('save') }}</x-button.primary></div>
        </form>

        @elseif ($on && $tab === 'range')
        <form wire:submit="price" class="bx-stack" wire:key="range">
            <section class="bx-box bx-stack"><h2 class="bx-head">{{ $t('uplift') }}</h2>
                <div class="bx-row"><div style="inline-size: 9rem"><x-form.input name="uplift" type="number" step="0.01" min="0" :max="$most" wire:model.live.debounce.400ms="uplift" :aria-label="$t('uplift')" /></div><strong>%</strong></div>
                <p class="bx-quiet">{{ $t('uplift_help', ['most' => $per($most)]) }}@if ($one->share > 0) {{ $t('share_help', ['share' => $per($one->share)]) }}@endif {{ $t('uplift_new') }}</p></section>
            <section class="bx-box bx-stack"><h2 class="bx-head">{{ $t('range') }}</h2>@error('sells')<p class="bx-state is-bad" role="alert">{{ $message }}</p>@enderror
                <ul class="bx-list">@forelse ($products as $each)<li class="bx-row is-apart" wire:key="p-{{ $each['id'] }}">
                    <label class="bx-row" style="flex: 1 1 14rem; cursor: pointer"><input type="checkbox" wire:model="sells" value="{{ $each['id'] }}"><span class="bx-stack" style="gap: .15rem"><strong>{{ $each['name'] }}</strong><span class="bx-quiet">{{ $each['group'] }}</span></span></label>
                    @if ($each['here'])<dl class="bx-row" style="gap: .25rem 1.5rem; text-align: end"><div><dt class="bx-quiet">{{ $t('price_there') }}</dt><dd>{{ $each['there'] }}</dd></div><div><dt class="bx-quiet">{{ $t('price_here') }}</dt><dd><strong>{{ $each['here'] }}</strong></dd></div><div><dt class="bx-quiet">{{ $t('price_mine') }}</dt><dd><strong>{{ $each['mine'] }}</strong></dd></div></dl>@endif</li>
                @empty<li class="bx-quiet">{{ $t('range_none') }}</li>@endforelse</ul>
                <p class="bx-quiet">{{ $t('price_note') }}</p></section>
            <div class="bx-fit"><x-button.primary type="submit" wire:loading.attr="disabled">{{ $t('save') }}</x-button.primary></div>
        </form>

        @elseif ($on && $tab === 'address')
        <div class="bx-two" wire:key="address">
            <form wire:submit="place" class="bx-box bx-stack">
                <p class="bx-state {{ $one->state === Shop::ON ? ($one->failed_at ? 'is-bad' : 'is-good') : 'is-wait' }}" role="status">{{ $t($one->state === Shop::ON ? ($one->failed_at ? 'host_lost' : 'host_good') : ($one->host ? 'is_address' : 'host_none')) }}</p>
                <x-form.input name="host" :label="$t('address')" wire:model="host" maxlength="190" dir="ltr" required />
                @if ($base)<p class="bx-quiet">{{ $t('host_base', ['base' => $base]) }}</p>@endif
                <div class="bx-fit"><x-button.primary type="submit" wire:loading.attr="disabled">{{ $t('host_look') }}</x-button.primary></div>
            </form>
            @if ($own)<section class="bx-box bx-stack"><h2 class="bx-head">{{ $t('host_own') }}</h2><p>{{ $t('host_own_help') }}</p>
                <dl class="bx-list"><div class="bx-row is-apart"><dt class="bx-quiet">{{ $t('record') }}</dt><dd><strong>CNAME</strong></dd></div><div class="bx-row is-apart"><dt class="bx-quiet">{{ $t('name') }}</dt><dd style="overflow-wrap: anywhere"><strong><bdi dir="ltr">{{ $one->host ?: 'shop.example.com' }}</bdi></strong></dd></div><div class="bx-row is-apart"><dt class="bx-quiet">{{ $t('target') }}</dt><dd style="overflow-wrap: anywhere"><strong><bdi dir="ltr">{{ $target }}</bdi></strong></dd></div></dl>
                <p class="bx-quiet">{{ $t('host_bare') }}</p></section>@endif
        </div>

        @else
        <div class="bx-two" wire:key="money">
            <section class="bx-box bx-stack"><h2 class="bx-head">{{ $t('book') }}</h2>
                @if ($lines->isEmpty())<p class="bx-quiet">{{ $t('book_none', ['days' => $wait]) }}</p>
                @else<ul class="bx-list">@foreach ($lines->take(15 * $more) as $line)<li class="bx-row is-apart" style="flex-wrap: nowrap" wire:key="line-{{ $line->id }}">
                    <div class="bx-stack" style="gap: .25rem"><span>{{ $t("kind_$line->kind") }}@if ($line->note || $line->service?->product): {{ $line->note ?: $line->service->product->name }}@endif</span><span class="bx-quiet">{{ $line->created_at->isoFormat('LL') }}@if ($line->due_at->isFuture()) · {{ $t('ready_on', ['day' => $line->due_at->isoFormat('LL')]) }}@endif</span></div><strong><bdi dir="ltr">{{ $sum($line->amount, $line->currency_code) }}</bdi></strong></li>@endforeach</ul>
                    @if ($lines->count() > 15 * $more)<button type="button" class="bx-link bx-fit" wire:click="$set('more', {{ $more + 1 }})">{{ $t('more') }}</button>@endif
                @endif
            </section>
            <div class="bx-stack">
                <section class="bx-box bx-stack"><h2 class="bx-head">{{ $t('ready') }}</h2>
                    @php($ready = array_filter($balance, fn (array $is): bool => $is['ready'] > 0))
                    @forelse ($balance as $code => $is)<div class="bx-stack" style="gap: .25rem" wire:key="bal-{{ $code }}"><strong style="font-size: 1.4rem"><bdi dir="ltr">{{ $sum($is['ready'], $code) }}</bdi></strong>@if ($is['later'] > 0)<span class="bx-quiet">{{ $t('later', ['sum' => $sum($is['later'], $code)]) }}</span>@endif</div>@empty<p class="bx-quiet">{{ $t('nothing') }}</p>@endforelse
                    @if ($ready)
                        @if (count($ready) > 1)<x-form.select name="currency" :label="$t('currency')" wire:model.live="currency">@foreach ($ready as $code => $is)<option value="{{ $code }}">{{ $code }}</option>@endforeach</x-form.select>@endif
                        <div class="bx-fit"><x-button.secondary type="button" wire:click="credit" wire:confirm="{{ $t('to_credit_ask') }}" wire:loading.attr="disabled">{{ $t('to_credit') }}</x-button.secondary></div>
                        @if ($least > 0)
                            @if (($ready[$currency]['ready'] ?? 0) >= $least)<form wire:submit="money" class="bx-stack"><x-form.textarea name="way" :label="$t('way')" wire:model="way" rows="3" maxlength="500" required /><div class="bx-fit"><x-button.primary type="submit" wire:loading.attr="disabled">{{ $t('money') }}</x-button.primary></div></form>
                            @elseif ($currency)<p class="bx-quiet">{{ $t('least', ['sum' => $sum($least, $currency)]) }}</p>@endif
                        @endif
                    @endif
                </section>
                @if ($payouts->isNotEmpty())<section class="bx-box bx-stack"><h2 class="bx-head">{{ $t('payouts') }}</h2><ul class="bx-list">@foreach ($payouts as $each)<li class="bx-row is-apart" wire:key="pay-{{ $each->id }}"><div class="bx-stack" style="gap: .25rem"><span class="bx-state {{ ['paid' => 'is-good', 'credit' => 'is-good', 'asked' => 'is-wait'][$each->state] ?? 'is-bad' }}">{{ $t("payout_$each->state") }}</span><span class="bx-quiet">{{ $each->created_at->isoFormat('LL') }}@if ($each->note) · {{ $each->note }}@endif</span></div><strong><bdi dir="ltr">{{ $sum($each->amount, $each->currency_code) }}</bdi></strong></li>@endforeach</ul></section>@endif
            </div>
        </div>
        @endif
    @endif
</div>
