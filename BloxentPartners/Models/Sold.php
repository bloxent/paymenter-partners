<?php

namespace Paymenter\Extensions\Others\BloxentPartners\Models;

use App\Models\Service;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A service that was sold in the shop of a partner, with what was agreed on that day. Later changes of the shop do not touch it. */
class Sold extends Model
{
    protected $table = 'ext_bxpartners_sold';

    protected $guarded = [];

    protected $casts = ['uplift' => 'float', 'share' => 'float'];

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    /** What part of each euro before tax belongs to the partner: the uplift, and the share of the rest. */
    public function part(): float
    {
        return ($this->uplift + $this->share) / (100 + $this->uplift);
    }
}
