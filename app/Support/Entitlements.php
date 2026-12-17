<?php

namespace App\Support;

use App\Models\AccessGrant;
use App\Models\AccessRequest;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\Subscription;

/**
 * The one place that answers "may this organisation do X?". Modules, routes and menus ask here;
 * nothing else in the code mentions a plan name. Prices and limits are data, so changing them needs no deploy.
 */
class Entitlements
{
    private static array $cache = [];

    public static function flush(): void
    {
        static::$cache = [];
    }

    public static function subscription(string $organizationId): ?Subscription
    {
        if (! array_key_exists('sub', static::$cache[$organizationId] ?? [])) {
            static::$cache[$organizationId]['sub'] = Subscription::with('plan')->where('organization_id', $organizationId)->first();
        }

        return static::$cache[$organizationId]['sub'];
    }

    private static function values(string $organizationId): array
    {
        return static::$cache[$organizationId]['values'] ??= static::subscription($organizationId)?->plan->entitlements() ?? [];
    }

    /** locked when there is no subscription at all: a missing row must never mean free access. */
    public static function access(string $organizationId): string
    {
        return static::subscription($organizationId)?->access() ?? 'locked';
    }

    public static function can(string $organizationId, string $key): bool
    {
        return filter_var(static::values($organizationId)[$key] ?? 'false', FILTER_VALIDATE_BOOLEAN);
    }

    /** null = unlimited. A missing key is 0, so an unknown limit never grants room. */
    public static function limit(string $organizationId, string $key): ?int
    {
        $v = static::values($organizationId)[$key] ?? '0';

        return $v === 'unlimited' ? null : (int) $v;
    }

    public static function used(string $organizationId, string $key): ?int
    {
        return match ($key) {
            'max_users'     => Membership::where('organization_id', $organizationId)->where('status', 'active')->count(),
            'max_companies' => Organization::findOrFail($organizationId)->companies()->count(),
            'firm.max_clients' => AccessGrant::where('firm_org_id', $organizationId)->whereNull('revoked_at')
                ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))->count()
                + AccessRequest::where('firm_org_id', $organizationId)->where('status', 'pending')->count(), // waiting requests hold a place
            'ai.max_messages' => \Illuminate\Support\Facades\DB::table('ai_usage')->where('organization_id', $organizationId)->where('created_at', '>=', now()->startOfMonth())->count(),
            default         => null, // storage and client counts have nothing to count yet
        };
    }

    /** Is there room to add $adding more of a limited thing? */
    public static function hasRoom(string $organizationId, string $key, int $adding = 1): bool
    {
        $limit = static::limit($organizationId, $key);

        return $limit === null || (static::used($organizationId, $key) ?? 0) + $adding <= $limit;
    }

    public static function limitMessage(string $organizationId, string $key): string
    {
        return 'Your plan allows '.static::limit($organizationId, $key).' ('.config("erp.entitlements.{$key}.0").'). Ask us to move you to a bigger plan.';
    }
}
