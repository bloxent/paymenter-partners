<?php

namespace Paymenter\Extensions\Others\BloxentPartners;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Facades\Mail;
use Illuminate\View\Compilers\BladeCompiler;
use Paymenter\Extensions\Others\BloxentPartners\Models\Shop;

/** A mail to a partner, in the frame of the shop and in their language. What people wrote is escaped and never run as a template. */
class PartnerMail extends Mailable
{
    public function __construct(public string $title, public string $said, public string $link, public string $button) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->title);
    }

    public function content(): Content
    {
        $frame = fn (string $which): string => BladeCompiler::render((string) config("settings.mail_$which"));

        return new Content(htmlString: $frame('header').'<div dir="'.(in_array(app()->getLocale(), ['ar', 'fa', 'he', 'ur'], true) ? 'rtl' : 'ltr').'"><h1>'.e($this->title).'</h1><p>'.nl2br(e($this->said)).'</p><div class="action"><a class="button button-blue" href="'.e($this->link).'">'.e($this->button).'</a></div></div>'.$frame('footer'));
    }

    /** @param array<string, string> $with */
    public static function tell(Shop $shop, string $what, array $with = []): void
    {
        if (! $shop->user || config('settings.mail_disable')) {
            return;
        }
        $old = app()->getLocale();
        try {
            app()->setLocale((string) config("settings.app_language", "en"));
            $with += ['shop' => $shop->name];
            Mail::to($shop->user->email)->send(new self(__("bxpartners::t.mail_$what", $with), __("bxpartners::t.mail_{$what}_text", $with), route('bxpartners.mine'), __('bxpartners::t.mail_go')));
        } catch (\Throwable $e) {
            report($e);
        } finally {
            app()->setLocale($old);
        }
    }
}
