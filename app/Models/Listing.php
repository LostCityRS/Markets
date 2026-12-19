<?php

namespace App\Models;

use App\Events\ListingEvent;
use App\Services\Market;
use ConsoleTVs\Profanity\Facades\Profanity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class Listing extends Model
{
    use HasFactory, SoftDeletes, LogsActivity;

    public $guarded = [];

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    public function offers(): HasMany
    {
        return $this->hasMany(ListingOffer::class);
    }

    protected static function boot()
    {
        parent::boot();

        static::addGlobalScope('market', fn (Builder $query) => $query->where('listings.world', Market::world()));

        static::creating(function ($listing) {
            $listing->world = Market::world();
            $listing->ip = request()->ip();
            $listing->user_id = Auth::id();
            $listing->filterProfanity();

            // Prevent user from abusing the bump feature by deleting and recreating listings
            $deletedListing = Listing::withTrashed()
                ->where('user_id', $listing->user_id)
                ->where('item_id', $listing->item_id)
                ->where('type', $listing->type)
                ->whereNotNull('deleted_at')
                ->where('updated_at', '>=', now()->subMinutes(30))
                ->first();

            if ($deletedListing) {
                $listing->updated_at = $deletedListing->updated_at;
            }
        });

        static::created(function ($listing) {
            $listing->handleEvent();
        });

        static::updating(function ($listing) {
            $listing->filterProfanity();
        });

        static::updated(function ($listing) {
            $listing->handleEvent();
        });

        static::deleted(function ($listing) {
            $listing->handleEvent();
        });
    }

    /**
     * Scope to filter only recent and active listings.
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query
            ->whereNull('sold_at')
            ->whereNull('paused_at')
            ->where('updated_at', '>=', now()->subDays(1))
            ->orderBy('updated_at', 'desc');
    }

    public function scopeSalesHistory(Builder $query): Builder
    {
        $query->whereNotNull('sold_at');
        if (Market::world() === 2005) {
            $query->withoutGlobalScope('market')->where(function ($sales) {
                $sales->where('world', 2005)
                    ->orWhere(fn ($legacy) => $legacy->where('world', 2004)->where('sold_at', '<', Market::splitAt()));
            });
        }

        return $query->orderByDesc('sold_at')->orderByDesc('id');
    }

    public function scopeExpired(Builder $query): Builder
    {
        return $query
            ->whereNull('sold_at')
            ->whereBetween('updated_at', [now()->subDays(7), now()->subDay()])
            ->orderBy('updated_at', 'desc');
    }

    /**
     * Scope to filter listings that are paused.
     */
    public function scopePaused(Builder $query): Builder
    {
        return $query
            ->whereNotNull('paused_at')
            ->where('updated_at', '>=', now()->subDays(1))
            ->orderBy('updated_at', 'desc');
    }

    /**
     * Filter profanity from the listing's attributes.
     */
    public function filterProfanity()
    {
        $this->notes = Profanity::blocker($this->notes)->filter();
    }

    /**
     * Handle the event after something happens to a listing.
     */
    public function handleEvent()
    {
        event(new ListingEvent($this));

        Cache::tags(Market::key('home_listings', $this->world))->flush();

        if ($this->sold_at) {
            Cache::tags(Market::key("item_sales_{$this->item_id}", $this->world))->flush();
        }
    }

    protected $casts = [
        'sold_at' => 'datetime',
        'created_at' => 'datetime',
        'deleted_at' => 'datetime',
        'paused_at' => 'datetime',
    ];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['id', 'item_id', 'type', 'price', 'quantity', 'notes', 'username', 'updated_at', 'deleted_at', 'sold_at', 'paused_at'])
            ->logOnlyDirty();
    }
}
