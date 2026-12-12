<?php

namespace App\Models;

use Database\Factories\OrganizationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/** A club or school running its own races. Single-tenant sites have exactly one: the default. */
#[Fillable(['name', 'slug', 'contact_email', 'contact_phone'])]
class Organization extends Model
{
    /** @use HasFactory<OrganizationFactory> */
    use HasFactory, HasUuids;

    public const DEFAULT_SLUG = 'default';

    /** The organization of a single-tenant site, created the first time it is needed (e.g. on a fresh test database). */
    public static function default(): self
    {
        return static::firstOrCreate(['slug' => self::DEFAULT_SLUG], ['name' => config('tenancy.default_organization')]);
    }

    /** Two clubs may share a name; the slug stays unique by taking a short random suffix when needed. */
    public static function createNamed(string $name): self
    {
        $slug = Str::slug($name) ?: 'organization';

        while (static::where('slug', $slug)->exists()) {
            $slug = (Str::slug($name) ?: 'organization').'-'.Str::lower(Str::random(4));
        }

        return static::create(['name' => $name, 'slug' => $slug]);
    }

    /** @return array{email: ?string, phone: ?string}|null Null when the organization gave no way to reach it. */
    public function contact(): ?array
    {
        return $this->contact_email === null && $this->contact_phone === null
            ? null
            : ['email' => $this->contact_email, 'phone' => $this->contact_phone];
    }

    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->using(Membership::class)->withPivot('role')->withTimestamps();
    }

    public function competitions(): HasMany
    {
        return $this->hasMany(Competition::class);
    }
}
