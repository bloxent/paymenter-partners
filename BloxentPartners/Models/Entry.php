<?php

namespace Paymenter\Extensions\Others\BloxentPartners\Models;

use App\Models\Invoice;
use App\Models\Service;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One line in the book of a partner. Plus: earned, or given back. Minus: refunded, paid out. Lines are never changed, only added. */
class Entry extends Model
{
    public const array KINDS = ['earned', 'refund', 'payout', 'returned', 'by_hand'];

    protected $table = 'ext_bxpartners_entries';

    protected $guarded = [];

    protected $casts = ['amount' => 'float', 'due_at' => 'datetime'];

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }
}
