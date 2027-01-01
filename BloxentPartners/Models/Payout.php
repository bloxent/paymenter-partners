<?php

namespace Paymenter\Extensions\Others\BloxentPartners\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A partner asked for money. asked, paid, refused, credit. */
class Payout extends Model
{
    protected $table = 'ext_bxpartners_payouts';

    protected $guarded = [];

    protected $casts = ['amount' => 'float', 'way' => 'encrypted', 'done_at' => 'datetime'];

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }
}
