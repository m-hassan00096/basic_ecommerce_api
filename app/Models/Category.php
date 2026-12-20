<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class Category extends Model
{
    use HasFactory;

    protected $attributes = ['is_active' => true];

    protected $fillable = ['name', 'description'];

    protected $hidden = ['sibling_group', 'name_key'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'parent_id' => 'integer'];
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function subcategories(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function scopeRoots(Builder $query): void
    {
        $query->whereNull('parent_id');
    }

    public function scopeVisible(Builder $query): void
    {
        $query->where('is_active', true)->where(function (Builder $branch): void {
            $branch->whereNull('parent_id')->orWhereHas('parent', fn (Builder $parent) => $parent->where('is_active', true));
        });
    }

    public function scopeMatchingName(Builder $query, string $search): void
    {
        $pattern = strtr(mb_strtolower($search), ['!' => '!!', '%' => '!%', '_' => '!_']);
        $query->whereRaw("LOWER(name) LIKE ? ESCAPE '!'", ['%'.$pattern.'%']);
    }
}
