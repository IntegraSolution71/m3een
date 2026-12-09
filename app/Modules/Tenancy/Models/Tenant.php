<?php

namespace App\Modules\Tenancy\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Identity\Models\Membership;
use App\Modules\Tenancy\TenantContext;
use Database\Factories\TenantFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * An academy: an individual teacher's or an institution's.
 *
 * @property string $id
 * @property string $type
 * @property string $slug
 * @property string $name
 * @property string $status
 * @property string $default_locale
 * @property string $timezone
 * @property string|null $db_connection_key
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[UseFactory(TenantFactory::class)]
class Tenant extends Model
{
    /** @use HasFactory<TenantFactory> */
    use Auditable, HasFactory, HasUuids;

    public const string TYPE_INDIVIDUAL = 'individual';

    public const string TYPE_INSTITUTION = 'institution';

    /** Statuses in which the academy can still be used normally. */
    public const array USABLE_STATUSES = ['trial', 'active', 'past_due'];

    protected $fillable = ['type', 'slug', 'name', 'status', 'default_locale', 'timezone'];

    /** @return HasMany<TenantDomain, $this> */
    public function domains(): HasMany
    {
        return $this->hasMany(TenantDomain::class);
    }

    /** @return HasMany<Membership, $this> */
    public function memberships(): HasMany
    {
        return $this->hasMany(Membership::class);
    }

    public function isUsable(): bool
    {
        return in_array($this->status, self::USABLE_STATUSES, true);
    }

    public function isInstitution(): bool
    {
        return $this->type === self::TYPE_INSTITUTION;
    }

    public function primaryHost(): ?string
    {
        /** @var TenantDomain|null $domain */
        $domain = $this->domains()->whereNotNull('verified_at')->orderByDesc('is_primary')->first();

        return $domain?->host;
    }

    /**
     * The academy's address. Inside its own scope this is its primary
     * verified domain; elsewhere (app.m3een.io cannot read another academy's
     * domains) it is always <slug>.<root domain>, which never stops working.
     */
    public function url(string $path = '/'): string
    {
        $scheme = parse_url((string) config('app.url'), PHP_URL_SCHEME) ?: 'https';
        $inOwnScope = app(TenantContext::class)->id() === $this->id;
        $host = ($inOwnScope ? $this->primaryHost() : null) ?? $this->slug.'.'.config('m3een.root_domain');

        return $scheme.'://'.$host.$path;
    }
}
