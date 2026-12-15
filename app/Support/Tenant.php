<?php

namespace App\Support;

use App\Models\Company;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use RuntimeException;

/**
 * The one place that knows which company we are working in. Per-company database
 * connection switching would be added here.
 *
 * The id lives in Laravel's hidden Context, which is carried into queued jobs automatically.
 */
class Tenant
{
    public static function set(Company $company): void
    {
        Context::addHidden('company_id', $company->id);
        static::applyToDatabase();
    }

    public static function forget(): void
    {
        Context::forgetHidden('company_id');
        static::applyToDatabase();
    }

    public static function has(): bool
    {
        return Context::hasHidden('company_id');
    }

    /** Fails loudly instead of ever running a business query across companies. */
    public static function id(): string
    {
        return Context::getHidden('company_id')
            ?? throw new RuntimeException('No company selected.');
    }

    /** For seeders, console commands and tests. */
    public static function run(Company $company, callable $work): mixed
    {
        $previous = Context::getHidden('company_id');
        static::set($company);

        try {
            return $work();
        } finally {
            $previous ? static::set(Company::findOrFail($previous)) : static::forget();
        }
    }

    /** Tells PostgreSQL row-level security which rows are visible. */
    public static function applyToDatabase(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            // shortcut: session-level setting, breaks under a transaction-mode pooler (PgBouncer); set it per transaction if one is added.
            DB::select("select set_config('app.company_id', ?, false)", [Context::getHidden('company_id') ?? '']);
        }
    }

    /** Chart-of-accounts code used for a posting role; each company may override the default. */
    public static function account(string $role): string
    {
        return Company::findOrFail(static::id())->settings['accounts'][$role]
            ?? config("erp.accounts.{$role}");
    }

    /** The company's VAT rate in percent as a string, "0.00" when it does not charge VAT. */
    public static function vatRate(): string
    {
        return Money::round(Company::findOrFail(static::id())->settings['vat']['rate'] ?? 0);
    }

    /** VAT on a net amount at the company's rate. */
    public static function vat(string $net, ?string $rate = null): string
    {
        return Money::mul($net, Money::div($rate ?? static::vatRate(), 100, 6));
    }

    /**
     * VAT split of an order's lines: net that is zero-rated, net that is exempt, VAT on the rest at the company rate.
     * The standard-rated net is whatever remains of the order total, so rounding never leaves a gap.
     * @param iterable $lines order lines with a loaded product
     */
    public static function vatSplit(string $orderTotal, iterable $lines): array
    {
        $zero = $exempt = '0.00';
        foreach ($lines as $line) {
            match ($line->product->tax_category) {
                'zero'   => $zero = Money::add($zero, $line->line_total),
                'exempt' => $exempt = Money::add($exempt, $line->line_total),
                default  => null,
            };
        }

        return ['zero' => $zero, 'exempt' => $exempt, 'tax' => static::vat(Money::sub($orderTotal, Money::add($zero, $exempt)))];
    }

    /** Prefix for any per-company cache key or file path. */
    public static function path(string $suffix): string
    {
        return 'companies/'.static::id().'/'.$suffix;
    }

    /** Validation rules query the table directly, so they need the company filter spelled out. */
    public static function exists(string $table, string $column = 'id')
    {
        return Rule::exists($table, $column)->where('company_id', static::id());
    }

    public static function unique(string $table, string $column)
    {
        return Rule::unique($table, $column)->where('company_id', static::id());
    }
}
