<?php

namespace Paymenter\Extensions\Others\BloxentPartners;

use App\Attributes\ExtensionMeta;
use App\Classes\Extension\Extension;
use App\Events\Invoice\Paid;
use App\Events\InvoiceTransaction\Updated as TransactionUpdated;
use App\Events\User\Created as UserCreated;
use App\Helpers\ExtensionHelper;
use App\Models\EmailLog;
use App\Models\InvoiceItem;
use App\Models\Notification;
use App\Models\Price;
use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Queue\Events\JobExceptionOccurred;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Routing\Events\RouteMatched;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\View;
use Livewire\Livewire;
use Paymenter\Extensions\Others\BloxentPartners\Livewire\Mine;
use Paymenter\Extensions\Others\BloxentPartners\Models\Entry;
use Paymenter\Extensions\Others\BloxentPartners\Models\Payout;
use Paymenter\Extensions\Others\BloxentPartners\Models\Person;
use Paymenter\Extensions\Others\BloxentPartners\Models\Shop;
use Paymenter\Extensions\Others\BloxentPartners\Models\Sold;
use Symfony\Component\Mime\Address;

use function Livewire\on;

#[ExtensionMeta(
    name: 'Partners',
    description: 'Shops under the name of your partners: their own address, logo and design, their own prices on top of yours, and a book of what they earn.',
    version: '1.0.0',
    author: 'Bloxent by Zrzur',
    url: 'https://github.com/bloxent/paymenter-partners',
    icon: 'data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHdpZHRoPSIxMjgiIGhlaWdodD0iMTI4IiB2aWV3Qm94PSIwIDAgMTI4IDEyOCI+PHJlY3QgeD0iNDQiIHk9IjMwIiB3aWR0aD0iNzQiIGhlaWdodD0iODQiIHJ4PSIxMCIgZmlsbD0iIzU3NTE5OSIvPjxwYXRoIGQ9Ik00MCAyMGg4MnYxNGExMSAxMSAwIDAgMS0yMC41MDAgMCAxMSAxMSAwIDAgMS0yMC41MDAgMCAxMSAxMSAwIDAgMS0yMC41MDAgMCAxMSAxMSAwIDAgMS0yMC41MDAgMHoiIGZpbGw9IiM4RTg3RTAiLz48cmVjdCB4PSI5MiIgeT0iNjAiIHdpZHRoPSIxNiIgaGVpZ2h0PSIyMiIgcng9IjUiIGZpbGw9IiNGRkUzQzIiLz48cmVjdCB4PSIxNCIgeT0iNTYiIHdpZHRoPSI2OCIgaGVpZ2h0PSI1OCIgcng9IjEwIiBmaWxsPSIjRkZFM0MyIi8+PHBhdGggZD0iTTggNDZoODB2MTNhMTAgMTAgMCAwIDEtMjAgMCAxMCAxMCAwIDAgMS0yMCAwIDEwIDEwIDAgMCAxLTIwIDAgMTAgMTAgMCAwIDEtMjAgMHoiIGZpbGw9IiNGMkFCNjIiLz48cmVjdCB4PSIyNCIgeT0iODIiIHdpZHRoPSIyMiIgaGVpZ2h0PSIxNiIgcng9IjUiIGZpbGw9IiM4RTg3RTAiLz48cmVjdCB4PSI1NiIgeT0iODIiIHdpZHRoPSIxNiIgaGVpZ2h0PSIzMiIgcng9IjUiIGZpbGw9IiM1NzUxOTkiLz48L3N2Zz4=',
)]
class BloxentPartners extends Extension
{
    private const string PATH = 'extensions/Others/BloxentPartners/database/migrations';

    public const string CLOSED = 'blog, help, status, tools, try, reviews, report, ask, domains, deal, invite, by-the-hour, sitemap, ads, contact';

    /** @var array{open: bool, uplift: float, share: float, seller: bool} */
    public static array $set = ['open' => true, 'uplift' => 50.0, 'share' => 0.0, 'seller' => true];

    public function getConfig($values = []): array
    {
        return [
            ['name' => 'open', 'type' => 'checkbox', 'label' => 'Customers can ask to become a partner', 'default' => true, 'required' => false, 'description' => 'You decide about each one. Without it only you make partners, under Partners in the menu.'],
            ['name' => 'uplift', 'type' => 'number', 'label' => 'Most a partner may add to your prices, in percent', 'default' => 50, 'min_value' => 0, 'max_value' => 900, 'required' => false, 'description' => 'What they add belongs to them. Each partner can have a limit of their own.'],
            ['name' => 'share', 'type' => 'number', 'label' => 'Share of your own price, in percent', 'default' => 0, 'min_value' => 0, 'max_value' => 90, 'required' => false, 'description' => 'On top of what they add. Counts for new partners; you can change it for each one.'],
            ['name' => 'wait', 'type' => 'number', 'label' => 'Days until what was earned is ready', 'default' => 14, 'min_value' => 0, 'max_value' => 180, 'required' => false, 'description' => 'As long as you give money back. What a customer gets back is taken off again in any case.'],
            ['name' => 'least', 'type' => 'number', 'label' => 'Least sum for a payout', 'default' => 0, 'min_value' => 0, 'required' => false, 'description' => '0: partners use what they earn as credit in your shop. Otherwise they can also ask for money from this sum on. You pay it and press Paid.'],
            ['name' => 'base', 'type' => 'text', 'label' => 'Addresses under your own domain', 'required' => false, 'placeholder' => 'partners.example.com', 'validation' => ['nullable', 'regex:/^(?:[a-z0-9-]+\.)+[a-z0-9-]{2,}$/i'], 'description' => 'Optional. Then a partner gets name.partners.example.com. Set a record *.partners.example.com to this server and a certificate for it.'],
            ['name' => 'own', 'type' => 'checkbox', 'label' => 'Partners can bring a domain of their own', 'default' => true, 'required' => false, 'description' => 'Your web server has to answer for it with a certificate. The description on GitHub shows how this works by itself.'],
            ['name' => 'seller', 'type' => 'checkbox', 'label' => 'Say who sends the bill', 'default' => true, 'required' => false, 'description' => 'One line at the foot of each partner shop: bills come from you. In many countries a customer has to be told with whom they make a contract.'],
            ['name' => 'closed', 'type' => 'text', 'label' => 'Pages that only your own shop has', 'default' => self::CLOSED, 'required' => false, 'description' => 'The first part of their addresses, with commas. Your administration is never open there.'],
        ];
    }

    public function installed(): void
    {
        ExtensionHelper::runMigrations(self::PATH);
    }

    public function upgraded($old = null): void
    {
        ExtensionHelper::runMigrations(self::PATH);
    }

    public function uninstalled(): void
    {
        ExtensionHelper::rollbackMigrations(self::PATH);
    }

    public function boot(): void
    {
        View::addNamespace('bxpartners', __DIR__.'/resources/views');
        Lang::addNamespace('bxpartners', __DIR__.'/lang');
        Livewire::component('bxpartners.mine', Mine::class);
        Event::listen('permissions', fn (): array => ['admin.bxpartners.view' => 'See the partners, their shops and what they earned', 'admin.bxpartners.update' => 'Accept partners and change their shops', 'admin.bxpartners.pay' => 'Mark payouts to partners as paid or refused, and write into their book']);
        $number = fn (string $name, float $else): float => max(0, (float) (is_numeric($is = $this->config($name)) ? $is : $else));
        $yes = fn (string $name): bool => ($is = $this->config($name)) === null ? true : (bool) $is;
        self::$set = ['open' => $yes('open'), 'uplift' => min(900, $number('uplift', 50)), 'share' => min(90, $number('share', 0)), 'seller' => $yes('seller')];
        Book::$set = ['wait' => (int) $number('wait', 14), 'least' => $number('least', 0)];
        Door::$set = ['base' => strtolower(trim((string) $this->config('base'), '. ')), 'own' => $yes('own')];
        Frame::$closed = array_values(array_filter(array_map(fn (string $one): string => strtolower(trim($one, " /\t\n")), explode(',', (string) ($this->config('closed') ?? self::CLOSED)))));

        Route::middleware('throttle:60,1,bxpartners-here')->group(function (): void {
            Route::get('/bxpartners/here', Door::here(...))->name('bxpartners.here');
            Route::get('/bxpartners/known', Door::known(...))->name('bxpartners.known');
        });
        Route::middleware(['web', 'auth'])->get('/account/shop', Mine::class)->name('bxpartners.mine');

        $this->shop();
        $this->prices();
        $this->letters();

        Event::listen(Paid::class, fn (Paid $event) => Book::paid($event->invoice));
        Event::listen(TransactionUpdated::class, fn (TransactionUpdated $event) => Book::refunded($event->invoiceTransaction));
        if (app()->runningInConsole()) {
            Schedule::call(fn () => Door::sweep())->name('bxpartners')->everyFiveMinutes()->withoutOverlapping(10)->onOneServer();
        }
        Event::listen('navigation.account', fn (): ?array => self::shows() ? ['name' => __('bxpartners::t.menu'), 'url' => route('bxpartners.mine'), 'icon' => 'ri-store-2', 'params' => [], 'priority' => 46] : null);
        Event::listen('bxguard.data', fn (User $user): array => ['partner' => [
            'shop' => Shop::where('user_id', $user->id)->first(['name', 'host', 'state', 'about', 'mail', 'uplift', 'share', 'created_at'])?->toArray(), 'came_from' => Person::where('user_id', $user->id)->with('shop:id,name')->first()?->shop?->name,
            'book' => Entry::whereHas('shop', fn ($q) => $q->where('user_id', $user->id))->get(['kind', 'amount', 'currency_code', 'created_at'])->toArray(), 'payouts' => Payout::whereHas('shop', fn ($q) => $q->where('user_id', $user->id))->get(['amount', 'currency_code', 'way', 'state', 'created_at'])->toArray(),
        ]]);
        Event::listen('bxguard.forget', function (User $user): void {
            Person::where('user_id', $user->id)->delete();
            foreach (Shop::where('user_id', $user->id)->get() as $one) {
                Payout::where('shop_id', $one->id)->update(['way' => null]);
                $one->update(['user_id' => null, 'state' => Shop::OFF, 'host' => null, 'name' => 'Closed', 'about' => null, 'mail' => null, 'logo' => null, 'icon' => null]);
            }
        });
    }

    private static function shows(): bool
    {
        if (! auth()->check()) {
            return false;
        }
        $mine = Shop::where('user_id', auth()->id())->first(['id']);

        return Frame::$shop ? $mine?->id === Frame::$shop->id : ($mine || self::$set['open']);
    }

    /** The address decides which shop somebody sees. */
    private function shop(): void
    {
        if (app()->runningInConsole() && ! app()->runningUnitTests()) {
            return;
        }
        rescue(fn () => Frame::request(request()));
        Event::listen(RouteMatched::class, function (RouteMatched $event): void {
            $name = $event->route->getName();
            abort_if($name !== 'bxpartners.here' && (Frame::$shop || Frame::$closed === ['*']) && (Frame::shut($event->request->path(), $name) || Frame::shut($event->route->uri(), $name)), 404);
        });
        if (! Frame::$shop) {
            return;
        }
        app()->booted(fn () => Frame::menus());
        Event::listen(RequestHandled::class, function (RequestHandled $event): void {
            if (str_starts_with((string) $event->response->headers->get('Content-Type'), 'text/html') && is_string($html = $event->response->getContent())) {
                $event->response->setContent(Frame::bare($html));
            }
        });
        Event::listen('pages.home', fn (): ?array => Frame::$shop->about || Frame::$shop->mail ? ['view' => view('bxpartners::about', ['shop' => Frame::$shop])] : null);
        if (self::$set['seller']) {
            $foot = fn (): array => ['view' => view('bxpartners::foot', ['seller' => Frame::owner()])];
            Event::listen('roost.foot', function () use ($foot): array {
                request()->attributes->set('bxpartners.foot', true);

                return $foot();
            });
            Event::listen('footer', fn (): ?array => request()->attributes->has('bxpartners.foot') ? null : $foot());
        }
        Event::listen(UserCreated::class, fn (UserCreated $event) => auth()->check() && auth()->user()->role_id ? null : Person::firstOrCreate(['user_id' => $event->user->id], ['shop_id' => Frame::$shop->id]));
    }

    private function prices(): void
    {
        Event::listen('eloquent.retrieved: '.Price::class, fn (Price $one) => Rate::raise($one));
        Event::listen('eloquent.created: '.Service::class, function (Service $one): void {
            if (Frame::$shop) {
                Sold::firstOrCreate(['service_id' => $one->id], ['shop_id' => Frame::$shop->id, 'uplift' => Frame::$shop->uplift, 'share' => Frame::$shop->share]);
            }
        });
        Event::listen('eloquent.updating: '.Service::class, function (Service $one): void {
            Rate::service($one);
        });
        Event::listen('eloquent.updating: '.InvoiceItem::class, function (InvoiceItem $one): void {
            Rate::item($one);
        });
        // A page about one service counts with what was agreed for this service, whichever shop it is opened in.
        $enter = function (object $component, mixed $given = null): void {
            abort_if(Frame::$shop && (str_starts_with($component::class, 'App\\Admin\\') || str_contains($component::class, '\\Admin\\')), 404);
            $service = $given ?? (property_exists($component, 'service') ? rescue(fn () => $component->service, null, report: false) : null);
            $id = match (true) {
                $service instanceof Service => $service->id,
                is_numeric($service) => (int) $service,
                default => null,
            };
            Rate::enter($id ? Rate::of($id) : Rate::$shop);
        };
        on('mount', function ($component, $params) use ($enter): void {
            $enter($component, $params['service'] ?? null);
        });
        on('hydrate', function ($component) use ($enter): void {
            $enter($component);
        });
        on('dehydrate', function (): void {
            Rate::leave();
        });
    }

    /** What the shop writes to the customer of a partner comes from that shop. */
    private function letters(): void
    {
        View::creator('components.mail.base', function ($view): void {
            Frame::put(Frame::reader((array) $view->getData()));
        });
        Event::listen('eloquent.creating: '.EmailLog::class, function (EmailLog $one): void {
            Frame::back();
            $shop = Frame::home((int) $one->user_id);
            $reader = User::find((int) $one->user_id);
            $one->subject = Frame::translate($shop, (string) $one->subject, reader: $reader);
            $one->body && $one->body = Frame::translate($shop, (string) $one->body, true, $reader);
        });
        Event::listen('eloquent.creating: '.Notification::class, function (Notification $one): void {
            if ($one->url) {
                $one->url = Frame::translate(Frame::home((int) $one->user_id), (string) $one->url, reader: User::find((int) $one->user_id));
            }
        });
        Event::listen(MessageSending::class, function (MessageSending $event): void {
            Frame::back();
            $mail = $event->message;
            $to = $mail->getTo();
            $reader = count($to) === 1 ? User::where('email', $to[0]->getAddress())->first() : null;
            $shop = Frame::home($reader?->id);
            $mail->subject(Frame::translate($shop, (string) $mail->getSubject(), reader: $reader));
            is_string($html = $mail->getHtmlBody()) && $mail->html(Frame::translate($shop, $html, true, $reader));
            is_string($text = $mail->getTextBody()) && $mail->text(Frame::translate($shop, $text, reader: $reader));
            if (! $shop && ! Frame::$shop) {
                return;
            }
            if ($from = $mail->getFrom()[0] ?? null) {
                $mail->from(new Address($from->getAddress(), $shop?->name ?? Frame::sender()));
            }
        });
        // A worker lives long. Nothing of one letter stays for the next.
        foreach ([JobProcessing::class, JobProcessed::class, JobExceptionOccurred::class] as $event) {
            Event::listen($event, fn () => Frame::clear());
        }
    }
}
