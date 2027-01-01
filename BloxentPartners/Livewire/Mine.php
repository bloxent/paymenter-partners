<?php

namespace Paymenter\Extensions\Others\BloxentPartners\Livewire;

use App\Classes\Price;
use App\Livewire\Component;
use App\Models\Currency;
use App\Models\Product;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Url;
use Livewire\WithFileUploads;
use Paymenter\Extensions\Others\BloxentPartners\BloxentPartners;
use Paymenter\Extensions\Others\BloxentPartners\Book;
use Paymenter\Extensions\Others\BloxentPartners\Door;
use Paymenter\Extensions\Others\BloxentPartners\Frame;
use Paymenter\Extensions\Others\BloxentPartners\Look;
use Paymenter\Extensions\Others\BloxentPartners\Models\Entry;
use Paymenter\Extensions\Others\BloxentPartners\Models\Payout;
use Paymenter\Extensions\Others\BloxentPartners\Models\Shop;
use Paymenter\Extensions\Others\BloxentPartners\Models\Sold;
use Paymenter\Extensions\Others\BloxentPartners\Partners;
use Paymenter\Extensions\Others\BloxentPartners\Rate;
use Paymenter\Extensions\Others\BloxentPartners\Refused;

/** Where partners look after their shop: what came in, how it looks, what it sells, its address and their money. */
class Mine extends Component
{
    use WithFileUploads;

    public const array TABS = ['home', 'look', 'range', 'address', 'money'];

    #[Url]
    public string $tab = 'home';

    public string $name = '';

    public string $about = '';

    public string $mail = '';

    public string $host = '';

    public string $why = '';

    public string $design = '';

    public string $colour = '';

    public string $uplift = '';

    /** @var list<string> what this shop sells */
    public array $sells = [];

    public $logo = null;

    public $icon = null;

    public string $currency = '';

    public string $way = '';

    public int $more = 1;

    public function mount(): void
    {
        $one = $this->mine();
        abort_if(! $one && (Frame::$shop || ! BloxentPartners::$set['open']), 404);
        abort_if(Frame::$shop && $one?->id !== Frame::$shop->id, 404);
        $one && $this->take($one);
    }

    private function mine(): ?Shop
    {
        return Shop::where('user_id', auth()->id())->first();
    }

    private function open(): Shop
    {
        $one = $this->mine() ?? abort(404);
        abort_if(in_array($one->state, [Shop::ASKED, Shop::OFF], true), 403);

        return $one;
    }

    private function take(Shop $one): void
    {
        $this->name = $one->name;
        $this->about = (string) $one->about;
        $this->mail = (string) $one->mail;
        $this->host = (string) ($one->host ? idn_to_utf8($one->host, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46) ?: $one->host : '');
        $this->design = (string) ($one->look['design'] ?? '');
        $this->colour = (string) ($one->look['colour'] ?? '');
        $this->uplift = rtrim(rtrim(number_format($one->uplift, 2, '.', ''), '0'), '.');
        $this->sells = Partners::products($one)->pluck('id')->filter(fn (int $id): bool => $one->sells === null || in_array($id, $one->sells, true))->map(strval(...))->values()->all();
    }

    private function slow(string $what, int $times = 20): bool
    {
        if (RateLimiter::attempt("bxpartners:$what:".auth()->id(), $times, fn (): bool => true, 600)) {
            return false;
        }
        $this->notify(__('bxpartners::t.slow'), 'error');

        return true;
    }

    public function ask(): void
    {
        $this->validate(['name' => 'required|string|min:2|max:60', 'host' => 'nullable|string|max:190', 'why' => 'required|string|min:10|max:900'], attributes: $this->words());
        if ($this->slow('ask', 5)) {
            return;
        }
        try {
            Partners::ask(auth()->user(), trim($this->name), trim($this->host), trim($this->why));
            $this->notify(__('bxpartners::t.asked'));
        } catch (Refused $e) {
            $e->getMessage() === 'not_open' ? abort(404) : $this->addError('host', __('bxpartners::t.'.$e->getMessage()));
        }
    }

    public function keep(): void
    {
        $one = $this->open();
        $this->validate(['name' => 'required|string|min:2|max:60', 'about' => 'nullable|string|max:1000', 'mail' => 'nullable|email|max:190', 'design' => ['nullable', 'string', 'in:'.implode(',', array_column(Look::all(), 'id'))], 'colour' => ['nullable', 'regex:/^#[0-9a-f]{6}$/i'], 'logo' => 'nullable|image|mimes:png,jpg,webp,gif|max:1024', 'icon' => 'nullable|image|mimes:png,jpg,webp,gif|max:512'], attributes: $this->words());
        if ($this->slow('keep', 40)) {
            return;
        }
        $new = ['name' => trim($this->name), 'about' => trim($this->about) ?: null, 'mail' => trim($this->mail) ?: null, 'look' => ['design' => $this->design ?: null, 'colour' => $this->colour ? strtolower($this->colour) : null] + (array) $one->look];
        foreach (['logo', 'icon'] as $what) {
            if ($this->$what) {
                $new[$what] = $this->$what->store('bxpartners', 'public');
                $one->$what && Storage::disk('public')->delete($one->$what);
            }
        }
        $one->update($new);
        $this->reset('logo', 'icon');
        $this->notify(__('bxpartners::t.kept'));
    }

    public function bare(string $what): void
    {
        $one = $this->open();
        abort_unless(in_array($what, ['logo', 'icon'], true), 404);
        $one->$what && Storage::disk('public')->delete($one->$what);
        $one->update([$what => null]);
    }

    public function price(): void
    {
        $one = $this->open();
        $this->validate(['uplift' => 'required|numeric|min:0|max:'.Partners::most($one), 'sells' => 'array|max:300', 'sells.*' => 'integer'], attributes: $this->words());
        $all = Partners::products($one)->pluck('id')->all();
        $mine = array_values(array_intersect($all, array_map(intval(...), $this->sells)));
        if ($mine === []) {
            $this->addError('sells', __('bxpartners::t.one_least'));

            return;
        }
        // Everything stays everything: what the owner adds later is there as well.
        $one->update(['uplift' => round((float) $this->uplift, 2), 'sells' => count($mine) === count($all) ? null : $mine]);
        $this->notify(__('bxpartners::t.kept'));
    }

    public function place(): void
    {
        $one = $this->open();
        $this->validate(['host' => 'required|string|max:190'], attributes: $this->words());
        if ($this->slow('place', 20)) {
            return;
        }
        try {
            $is = Partners::host($one, $this->host);
            $this->take($one->refresh());
            $this->notify(__("bxpartners::t.$is"), $is === 'host_good' ? 'success' : 'info');
        } catch (Refused $e) {
            $this->addError('host', __('bxpartners::t.'.$e->getMessage()));
        }
    }

    public function credit(): void
    {
        $this->pay(fn (Shop $one): array => ['to_credit_done', Book::credit($one, $this->currency)]);
    }

    public function money(): void
    {
        $this->validate(['way' => 'required|string|min:5|max:500'], attributes: $this->words());
        $this->pay(fn (Shop $one): array => ['money_asked', Book::ask($one, $this->currency, trim($this->way))->amount]);
        $this->reset('way');
    }

    private function pay(\Closure $do): void
    {
        $one = $this->mine() ?? abort(404);
        if ($this->slow('pay', 10)) {
            return;
        }
        try {
            [$word, $sum] = $do($one);
            $this->notify(__("bxpartners::t.$word", ['sum' => self::sum($sum, $this->currency)]));
        } catch (Refused $e) {
            $this->notify(__('bxpartners::t.'.$e->getMessage()), 'error');
        }
    }

    public static function sum(float $is, string $currency): string
    {
        return ($is < 0 ? '-' : '').new Price(['price' => abs($is), 'currency' => Currency::find($currency)]);
    }

    /** @return array<string, string> */
    private function words(): array
    {
        return array_map(fn (string $key): string => __("bxpartners::t.$key"), ['name' => 'name', 'about' => 'about', 'mail' => 'mail', 'host' => 'address', 'why' => 'why', 'colour' => 'colour', 'logo' => 'logo', 'icon' => 'icon', 'uplift' => 'uplift', 'sells' => 'range', 'way' => 'way', 'design' => 'design']);
    }

    public function render(): View
    {
        $one = $this->mine();
        $this->tab = in_array($this->tab, self::TABS, true) ? $this->tab : 'home';
        $with = ['one' => $one, 'on' => $one && in_array($one->state, [Shop::ADDRESS, Shop::ON], true)];
        if ($one && $one->state !== Shop::ASKED) {
            $with += match ($with['on'] ? $this->tab : 'money') {
                'home' => ['people' => $one->people()->count(), 'running' => $one->sold()->whereHas('service', fn ($q) => $q->where('status', 'active'))->count(), 'balance' => Book::balance($one->id), 'month' => $one->entries()->whereIn('kind', ['earned', 'refund'])->where('created_at', '>=', now()->startOfMonth())->selectRaw('currency_code, sum(amount) as amount')->groupBy('currency_code')->pluck('amount', 'currency_code'), 'rows' => $one->sold()->with('service.product', 'service.plan')->latest('id')->limit(10 * max(1, min(20, $this->more)) + 1)->get()],
                'look' => ['designs' => Look::all(), 'ink' => (string) (collect(Look::all())->firstWhere('id', $one->look['design'] ?? '')['settings']['darkPrimary'] ?? '#f2ab62')],
                'range' => ['products' => $this->examples($one), 'most' => Partners::most($one)],
                'address' => ['target' => (string) parse_url(Frame::main(), PHP_URL_HOST), 'base' => Door::$set['base'], 'own' => Door::$set['own']],
                'money' => ['balance' => Book::balance($one->id), 'least' => Book::$set['least'], 'wait' => Book::$set['wait'], 'lines' => $one->entries()->with('service.product')->latest()->latest('id')->limit(15 * max(1, min(20, $this->more)) + 1)->get(), 'payouts' => Payout::where('shop_id', $one->id)->latest('id')->limit(10)->get()],
            };
            if (isset($with['balance']) && ! isset($with['balance'][$this->currency])) {
                $this->currency = (string) (array_key_first(array_filter($with['balance'], fn (array $is): bool => $is['ready'] > 0)) ?? '');
            }
        }

        return view('bxpartners::mine', $with)->layoutData(['title' => __('bxpartners::t.menu'), 'sidebar' => true]);
    }

    /** What something costs with the owner, here, and what of it stays with the partner. */
    private function examples(Shop $one): array
    {
        $up = max(0, min(Partners::most($one), (float) $this->uplift));
        $part = (new Sold(['uplift' => $up, 'share' => $one->share]))->part();

        return Partners::products($one)->map(function (Product $each) use ($up, $part): array {
            $is = Rate::with(0, fn () => $each->price());
            $here = round((float) $is->price * (1 + $up / 100), 2);
            $code = (string) ($is->currency->code ?? '');
            $good = $is->available && $code !== '';

            return ['id' => $each->id, 'name' => $each->name, 'group' => $each->category?->name, 'there' => $good ? self::sum((float) $is->price, $code) : null, 'here' => $good ? self::sum($here, $code) : null, 'mine' => $good ? self::sum(round($here * $part, 2), $code) : null];
        })->all();
    }
}
