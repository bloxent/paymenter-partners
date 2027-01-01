<?php

namespace Paymenter\Extensions\Others\BloxentPartners\Admin\Pages;

use App\Models\Currency;
use App\Models\Product;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Livewire\Attributes\Url;
use Paymenter\Extensions\Others\BloxentPartners\BloxentPartners;
use Paymenter\Extensions\Others\BloxentPartners\Book;
use Paymenter\Extensions\Others\BloxentPartners\Door;
use Paymenter\Extensions\Others\BloxentPartners\Models\Entry;
use Paymenter\Extensions\Others\BloxentPartners\Models\Payout;
use Paymenter\Extensions\Others\BloxentPartners\Models\Shop;
use Paymenter\Extensions\Others\BloxentPartners\PartnerMail;
use Paymenter\Extensions\Others\BloxentPartners\Partners as Keeper;
use Paymenter\Extensions\Others\BloxentPartners\Refused;

/** Who sells for you, how their shops are doing, and what they want to be paid. */
class Partners extends Page
{
    public const array TABS = ['shops' => 'Shops', 'payouts' => 'Payouts', 'book' => 'Book'];

    public const array STATES = [Shop::ASKED => ['Asks to join', 'is-wait'], Shop::ADDRESS => ['Waits for its address', 'is-wait'], Shop::ON => ['Open', 'is-on'], Shop::OFF => ['Closed by you', 'is-off']];

    public const array KINDS = ['earned' => 'Earned', 'refund' => 'Customer got money back', 'payout' => 'Paid out', 'returned' => 'Payout refused', 'by_hand' => 'By hand'];

    public const array WHY = ['host_wrong' => 'That is not an address, like shop.example.com.', 'host_taken' => 'This address is in use already.', 'host_not' => 'This address cannot be used for a partner.', 'host_away' => 'The address does not lead to this shop yet.', 'host_https' => 'The address leads here, but without a certificate.', 'host_none' => 'There is no address yet.', 'host_good' => 'The address works and the shop is open.', 'host_later' => 'Kept.'];

    protected string $view = 'bxpartners::admin';

    protected static string|\BackedEnum|null $navigationIcon = 'ri-store-2-line';

    protected static ?string $title = 'Partners';

    protected static ?string $slug = 'bloxent-partners';

    #[Url]
    public string $tab = '';

    #[Url]
    public string $search = '';

    public int $more = 1;

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->hasPermission('admin.bxpartners.view');
    }

    public static function getNavigationBadge(): ?string
    {
        return self::canAccess() && ($n = Shop::where('state', Shop::ASKED)->count() + Payout::where('state', 'asked')->count()) ? (string) $n : null;
    }

    private static function may(string $what = 'update'): bool
    {
        return (bool) auth()->user()?->hasPermission("admin.bxpartners.$what");
    }

    private static function one(array $arguments): Shop
    {
        return Shop::findOrFail($arguments['id'] ?? 0);
    }

    private static function say(string $title, ?string $why = null, bool $good = true): void
    {
        $note = Notification::make()->title($title)->body($why);
        $good ? $note->success()->send() : $note->danger()->send();
    }

    /** @return array<int, \Filament\Schemas\Components\Component> */
    private static function fields(): array
    {
        $per = fn (string $name, string $label): TextInput => TextInput::make($name)->label($label)->numeric()->minValue(0)->suffix('%');

        return [
            TextInput::make('name')->label('Name of the shop')->required()->maxLength(60),
            TextInput::make('host')->label('Address')->maxLength(190)->placeholder('shop.example.com')->helperText('The partner can also enter it. The shop opens by itself as soon as the address leads here.'),
            $per('uplift', 'What is added to your prices')->required()->maxValue(900)->helperText('Counts for new orders. What is sold keeps its price.'),
            $per('most', 'Most the partner may add')->maxValue(900)->placeholder((string) BloxentPartners::$set['uplift'])->helperText('Empty: as in the settings.'),
            $per('share', 'Share of your own price')->required()->maxValue(90),
            Select::make('only')->label('May sell only')->multiple()->searchable()->preload()->options(fn (): array => Product::orderBy('name')->pluck('name', 'id')->all())->helperText('Empty: everything you sell.'),
        ];
    }

    private static function values(Shop $one): array
    {
        return ['only' => $one->only ?? []] + $one->only(['name', 'host', 'uplift', 'most', 'share']);
    }

    private static function keep(Shop $one, array $data): ?string
    {
        $host = trim((string) ($data['host'] ?? ''));
        $one->fill(['name' => $data['name'], 'uplift' => (float) $data['uplift'], 'most' => is_numeric($data['most'] ?? null) ? (float) $data['most'] : null, 'share' => (float) $data['share'], 'only' => ($data['only'] ?? []) ? array_map(intval(...), array_values($data['only'])) : null])->save();
        if ($host === '') {
            $one->host && $one->update(['host' => null, 'state' => $one->state === Shop::ON ? Shop::ADDRESS : $one->state]);

            return null;
        }
        try {
            return $host === $one->host ? null : Keeper::host($one, $host);
        } catch (Refused $e) {
            self::say('The address was not kept', self::WHY[$e->getMessage()] ?? $e->getMessage(), false);

            return null;
        }
    }

    public function newAction(): Action
    {
        return Action::make('new')->label('New partner')->authorize(fn (): bool => self::may())->modalSubmitActionLabel('Make the shop')
            ->schema(fn (): array => [Select::make('user_id')->label('Customer')->required()->searchable()->getSearchResultsUsing(fn (string $search): array => User::where('email', 'like', "%$search%")->limit(20)->pluck('email', 'id')->all())->getOptionLabelUsing(fn ($value): ?string => User::find($value)?->email)->rules(['exists:users,id', 'unique:ext_bxpartners_shops,user_id'])->validationMessages(['unique' => 'This customer has a shop already.']), ...self::fields()])
            ->fillForm(fn (): array => ['uplift' => min(10, BloxentPartners::$set['uplift']), 'share' => BloxentPartners::$set['share']])
            ->action(function (array $data): void {
                $one = Shop::create(['user_id' => $data['user_id'], 'name' => $data['name'], 'state' => Shop::ADDRESS, 'uplift' => 0]);
                self::keep($one, $data);
                PartnerMail::tell($one->refresh(), 'yes');
                self::say("$one->name is made", 'The partner got a mail and finds the shop in the account.');
            });
    }

    public function changeAction(): Action
    {
        return Action::make('change')->label('Change')->size('sm')->color('gray')->authorize(fn (): bool => self::may())->modalSubmitActionLabel('Save')->modalHeading(fn (array $arguments): string => $arguments ? self::one($arguments)->name : 'Change')
            ->schema(fn (): array => self::fields())->fillForm(fn (array $arguments): array => self::values(self::one($arguments)))
            ->action(function (array $arguments, array $data): void {
                $is = self::keep(self::one($arguments), $data);
                self::say('Kept', $is ? self::WHY[$is] ?? null : null);
            });
    }

    public function acceptAction(): Action
    {
        return Action::make('accept')->label('Accept')->size('sm')->authorize(fn (): bool => self::may())->action(function (array $arguments): void {
            $one = self::one($arguments);
            abort_unless($one->state === Shop::ASKED, 409);
            self::say("$one->name is a partner now", self::WHY[Keeper::accept($one)] ?? null);
        });
    }

    public function refuseAction(): Action
    {
        return Action::make('refuse')->label('Refuse')->size('sm')->color('gray')->authorize(fn (): bool => self::may())->requiresConfirmation()->modalDescription('The request is taken out and the customer gets a mail. They may ask again.')
            ->schema([Textarea::make('why')->label('A word to the customer')->maxLength(500)])
            ->action(function (array $arguments, array $data): void {
                $one = self::one($arguments);
                abort_unless($one->state === Shop::ASKED, 409);
                PartnerMail::tell($one, 'no', ['why' => (string) ($data['why'] ?? '')]);
                $one->delete();
                self::say('Refused');
            });
    }

    public function closeAction(): Action
    {
        return Action::make('close')->label(fn (array $arguments): string => ($arguments['off'] ?? false) ? 'Open again' : 'Close')->size('sm')->color('gray')->authorize(fn (): bool => self::may())->requiresConfirmation()
            ->modalDescription(fn (array $arguments): string => ($arguments['off'] ?? false) ? 'The shop opens as soon as its address answers.' : 'Nobody can open the address any longer. What was sold goes on: customers find it with the same account in your own shop, for the same price, and the partner goes on earning from it.')
            ->action(function (array $arguments): void {
                $one = self::one($arguments);
                if ($one->state === Shop::OFF) {
                    $one->update(['state' => Shop::ADDRESS]);
                    $is = Door::look($one);
                    self::say($one->state === Shop::ON ? "$one->name is open" : "$one->name waits for its address", self::WHY[$is] ?? null);
                } else {
                    $one->update(['state' => Shop::OFF]);
                    self::say("$one->name is closed");
                }
            });
    }

    public function lookAction(): Action
    {
        return Action::make('look')->label('Check')->size('sm')->color('gray')->authorize(fn (): bool => self::may())->action(function (array $arguments): void {
            $is = Door::look(self::one($arguments));
            self::say($is === 'host_good' ? 'It works' : 'Not yet', self::WHY[$is] ?? null, $is === 'host_good');
        });
    }

    public function paidAction(): Action
    {
        return Action::make('paid')->label('Paid')->size('sm')->authorize(fn (): bool => self::may('pay'))->modalHeading('You have sent the money?')->modalSubmitActionLabel('Yes, it is sent')->schema([TextInput::make('note')->label('Note for the partner')->maxLength(200)->placeholder('Number of the transfer')])
            ->action(function (array $arguments, array $data): void {
                $one = Payout::findOrFail($arguments['id'] ?? 0);
                if (Book::done($one, $data['note'] ?? null)) {
                    PartnerMail::tell($one->shop, 'paid', ['sum' => \Paymenter\Extensions\Others\BloxentPartners\Livewire\Mine::sum($one->amount, $one->currency_code)]);
                    self::say('Marked as paid');
                }
            });
    }

    public function backAction(): Action
    {
        return Action::make('back')->label('Refuse')->size('sm')->color('gray')->authorize(fn (): bool => self::may('pay'))->modalHeading('Refuse this payout')->modalDescription('The sum goes back into the book of the partner.')->schema([TextInput::make('note')->label('Why')->required()->maxLength(200)])
            ->action(fn (array $arguments, array $data) => Book::refuse(Payout::findOrFail($arguments['id'] ?? 0), $data['note']) && self::say('Refused'));
    }

    public function writeAction(): Action
    {
        return Action::make('write')->label('Write into a book')->color('gray')->authorize(fn (): bool => self::may('pay'))->modalSubmitActionLabel('Write')->schema(fn (): array => [
            Select::make('shop')->label('Shop')->required()->searchable()->options(fn (): array => Shop::where('state', '!=', Shop::ASKED)->orderBy('name')->pluck('name', 'id')->all()),
            TextInput::make('amount')->label('Sum')->required()->numeric()->helperText('With a minus in front it is taken off.')->rules(['not_in:0']),
            Select::make('currency')->label('Currency')->required()->options(fn (): array => Currency::pluck('code', 'code')->all())->default(config('settings.default_currency')),
            TextInput::make('note')->label('What for')->required()->maxLength(200)->helperText('The partner reads this.'),
        ])->action(function (array $data): void {
            Book::hand(Shop::findOrFail($data['shop']), $data['currency'], (float) $data['amount'], $data['note']);
            self::say('Written');
        });
    }

    protected function getHeaderActions(): array
    {
        return [$this->newAction(), $this->writeAction()];
    }

    protected function getViewData(): array
    {
        $tab = isset(self::TABS[$this->tab]) ? $this->tab : 'shops';
        $n = 25 * max(1, min(40, $this->more));
        $like = '%'.addcslashes(trim($this->search), '%_\\').'%';
        $list = match ($tab) {
            'payouts' => Payout::with('shop.user')->orderByRaw("state = 'asked' desc")->latest('id')->limit($n + 1)->get(),
            'book' => Entry::with('shop', 'service.product')->when(trim($this->search) !== '', fn ($q) => $q->whereHas('shop', fn ($s) => $s->where('name', 'like', $like)))->latest()->latest('id')->limit($n + 1)->get(),
            default => Shop::with('user')->withCount(['people', 'sold as running' => fn ($q) => $q->whereHas('service', fn ($s) => $s->where('status', 'active'))])->when(trim($this->search) !== '', fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('host', 'like', $like)->orWhereHas('user', fn ($u) => $u->where('email', 'like', $like))))->orderByRaw("state = 'asked' desc")->latest('id')->limit($n + 1)->get(),
        };

        return ['on' => $tab, 'list' => $list->take($n), 'rest' => $list->count() > $n, 'may' => self::may(), 'pays' => self::may('pay'), 'asked' => Payout::where('state', 'asked')->count(), 'balances' => $tab === 'shops' ? $list->mapWithKeys(fn (Shop $one): array => [$one->id => Book::balance($one->id)]) : collect()];
    }
}
