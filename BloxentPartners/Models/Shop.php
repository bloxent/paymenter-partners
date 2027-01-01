<?php

namespace Paymenter\Extensions\Others\BloxentPartners\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Paymenter\Extensions\Others\BloxentPartners\Door;
use Paymenter\Extensions\Others\BloxentPartners\Frame;

/** A shop under the name of a partner. asked: waits for the owner. address: may open as soon as its address works. on. off: closed by the owner. */
class Shop extends Model
{
    public const string ASKED = 'asked';

    public const string ADDRESS = 'address';

    public const string ON = 'on';

    public const string OFF = 'off';

    protected $table = 'ext_bxpartners_shops';

    protected $guarded = [];

    protected $casts = ['uplift' => 'float', 'share' => 'float', 'most' => 'float', 'only' => 'array', 'sells' => 'array', 'look' => 'array', 'is_https' => 'boolean', 'checked_at' => 'datetime', 'failed_at' => 'datetime'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function entries(): HasMany
    {
        return $this->hasMany(Entry::class);
    }

    public function sold(): HasMany
    {
        return $this->hasMany(Sold::class);
    }

    public function people(): HasMany
    {
        return $this->hasMany(Person::class);
    }

    /** The name goes into letters and pages of others: nothing in it may become a link or a part of the page. */
    public function setNameAttribute(?string $name): void
    {
        $this->attributes['name'] = trim((string) preg_replace('~[<>"`\[\]{}|\\\\\p{C}]+|://~u', '', (string) $name)) ?: 'Shop';
    }

    /** Under the domain of the owner: nobody else decides where it leads. */
    public function lent(): bool
    {
        $base = (string) (Door::$set['base'] ?? '');

        return $base !== '' && str_ends_with((string) $this->host, ".$base");
    }

    public function url(): string
    {
        // A shop that runs on a port of its own has this port at every address.
        $port = parse_url(Frame::main(), PHP_URL_PORT);

        return ($this->is_https ? 'https' : 'http').'://'.$this->host.($port ? ":$port" : '');
    }

    /** @return ?list<int> the products of this shop: what the owner lets it sell, less what the partner left out. Null: all. */
    public function range(): ?array
    {
        return match (true) {
            $this->only === null => $this->sells,
            $this->sells === null => $this->only,
            default => array_values(array_intersect($this->sells, $this->only)),
        };
    }
}
