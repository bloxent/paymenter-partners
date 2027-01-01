<?php

namespace Paymenter\Extensions\Others\BloxentPartners\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Who made their account in the shop of a partner. Their letters come from there. */
class Person extends Model
{
    protected $table = 'ext_bxpartners_people';

    protected $guarded = [];

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
