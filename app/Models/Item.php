<?php

namespace App\Models;

use App\Services\Market;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class Item extends Model
{
    use HasFactory, LogsActivity;

    public $guarded = [];

    public $timestamps = false;

    public function scopeForMarket(Builder $query, ?int $world = null): Builder
    {
        return $query->where('items.world', $world ?? Market::world());
    }

    public function resolveRouteBindingQuery($query, $value, $field = null)
    {
        return parent::resolveRouteBindingQuery($query, $value, $field)->forMarket();
    }

    public static function listingFilter(bool $offer): Closure
    {
        return fn ($query) => $query->where('is_listable', true)
            ->when($offer, fn ($q) => $q->orWhere('game_id', 995));
    }

    public static function listableIdRule(bool $offer = false): Exists
    {
        return Rule::exists('items', 'id')
            ->where('world', Market::world())
            ->where('is_active', true)
            ->where(self::listingFilter($offer));
    }

    /**
     * Scope to filter only active items.
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query
            ->where('is_active', true);
    }

    public function scopeListable(Builder $query): Builder
    {
        return $query
            ->where('is_listable', true);
    }

    public function listings(): HasMany
    {
        return $this->hasMany(Listing::class);
    }

    public function setComponents(): HasMany
    {
        return $this->hasMany(ItemSetComponent::class, 'set_item_id');
    }

    public function favoritedBy(): BelongsToMany
    {
        return $this->belongsToMany(User::class)
            ->withTimestamps();
    }

    public function banners(): BelongsToMany
    {
        return $this->belongsToMany(Banner::class)
            ->withTimestamps();
    }

    protected function casts(): array
    {
        return [
            'search_aliases' => 'array',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['id', 'name', 'cost', 'slug', 'is_active', 'search_aliases'])
            ->logOnlyDirty();
    }
}
