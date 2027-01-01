<?php

namespace App\Models;

use App\Concerns\BelongsToRestaurant;
use Database\Factories\PromotionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $code
 * @property string $kind
 * @property Carbon|null $starts_at
 * @property Carbon|null $ends_at
 * @property int|null $max_uses
 * @property int $uses
 */
class Promotion extends Model
{
    use BelongsToRestaurant;

    /** @use HasFactory<PromotionFactory> */
    use HasFactory;

    protected $fillable = [
        'restaurant_id',
        'code',
        'kind',
        'value',
        'starts_at',
        'ends_at',
        'max_uses',
        'uses',
    ];

    protected function casts(): array
    {
        return [
            'value' => 'decimal:2',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'max_uses' => 'integer',
            'uses' => 'integer',
        ];
    }

    /**
     * Whether a guest can use it now, by PromotionValidator's own rules.
     *
     * @return 'active'|'scheduled'|'ended'|'used_up'
     */
    public function state(): string
    {
        return match (true) {
            $this->ends_at?->isPast() === true => 'ended',
            $this->max_uses !== null && $this->uses >= $this->max_uses => 'used_up',
            $this->starts_at?->isFuture() === true => 'scheduled',
            default => 'active',
        };
    }

    /**
     * @return BelongsTo<Restaurant, $this>
     */
    public function restaurant(): BelongsTo
    {
        return $this->belongsTo(Restaurant::class);
    }
}
