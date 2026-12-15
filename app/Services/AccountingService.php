<?php

namespace App\Services;

use App\Models\Account;
use App\Models\JournalEntry;
use App\Models\PeriodClosing;
use App\Support\Money;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Double-entry bookkeeping. Every business event becomes a journal entry
 * whose debits equal its credits, otherwise it is rejected.
 *
 * Line format: ['account' => '1100', 'debit' => 100, 'credit' => 0, 'description' => '...']
 */
class AccountingService
{
    public function post(string $memo, array $lines, ?Model $source = null, ?string $date = null): JournalEntry
    {
        $lines = collect($lines)
            ->map(fn ($l) => [
                'account'     => (string) $l['account'],
                'debit'       => Money::round($l['debit'] ?? 0),
                'credit'      => Money::round($l['credit'] ?? 0),
                'description' => $l['description'] ?? null,
            ])
            ->filter(fn ($l) => Money::cmp($l['debit'], 0) > 0 || Money::cmp($l['credit'], 0) > 0)
            ->values();

        $debit  = $lines->reduce(fn ($t, $l) => Money::add($t, $l['debit']), '0.00');
        $credit = $lines->reduce(fn ($t, $l) => Money::add($t, $l['credit']), '0.00');

        if ($lines->count() < 2 || Money::cmp($debit, 0) <= 0 || Money::cmp($debit, $credit) !== 0) {
            throw new DomainException("Journal entry is not balanced (debit {$debit} vs credit {$credit}).");
        }

        $this->assertOpen($date ?? now()->toDateString());

        return DB::transaction(function () use ($memo, $lines, $source, $date) {
            $entry = JournalEntry::create([
                'number'      => Numbering::next('JE'),
                'date'        => $date ?? now()->toDateString(),
                'memo'        => $memo,
                'source_type' => $source?->getMorphClass(),
                'source_id'   => $source?->getKey(),
                'user_id'     => auth()->id(),
            ]);

            foreach ($lines as $line) {
                $account = Account::where('code', $line['account'])->first();
                if (! $account) {
                    throw new DomainException("Unknown account code {$line['account']}.");
                }

                $entry->lines()->create([
                    'account_id'  => $account->id,
                    'debit'       => $line['debit'],
                    'credit'      => $line['credit'],
                    'description' => $line['description'],
                ]);
            }

            return $entry;
        });
    }

    /**
     * Cancel an entry by posting an opposite one (debits and credits swapped).
     * History is never edited or deleted: the original stays, the reversal is a new entry.
     */
    public function reverse(JournalEntry $entry, string $memo): JournalEntry
    {
        return DB::transaction(function () use ($entry, $memo) {
            $entry = JournalEntry::whereKey($entry->id)->lockForUpdate()->firstOrFail();

            if ($entry->reversal_of_id) {
                throw new DomainException("{$entry->number} is itself a reversal and cannot be reversed again.");
            }
            if ($entry->reversal()->exists()) {
                throw new DomainException("{$entry->number} has already been reversed.");
            }

            $reversal = JournalEntry::create([
                'number'         => Numbering::next('JE'),
                'date'           => now()->toDateString(),
                'memo'           => $memo,
                'source_type'    => $entry->source_type,
                'source_id'      => $entry->source_id,
                'user_id'        => auth()->id(),
                'reversal_of_id' => $entry->id,
            ]);

            foreach ($entry->lines as $line) {
                $reversal->lines()->create([
                    'account_id'  => $line->account_id,
                    'debit'       => $line->credit,
                    'credit'      => $line->debit,
                    'description' => $line->description,
                ]);
            }

            return $reversal;
        });
    }

    /** No entry may be dated on or before the date the books are closed through. */
    public function assertOpen(string $date): void
    {
        $closed = PeriodClosing::closedThrough();
        if ($closed && substr($date, 0, 10) <= $closed) {
            throw new DomainException("The books are closed through {$closed}; nothing can be posted on or before that date.");
        }
    }

    /** Entries a document created that are still in force (not reversed, not reversals themselves). */
    public function activeEntriesFor(Model $source): Collection
    {
        return JournalEntry::where('source_type', $source->getMorphClass())
            ->where('source_id', $source->getKey())
            ->whereNull('reversal_of_id')
            ->whereDoesntHave('reversal')
            ->get();
    }

    /** Debits and credits per account for entries dated within [from, to] (either end optional). */
    public function balances(?string $from = null, ?string $to = null): Collection
    {
        return Account::query()
            ->leftJoin('journal_lines', 'journal_lines.account_id', '=', 'accounts.id')
            ->leftJoin('journal_entries', function ($j) use ($from, $to) {
                $j->on('journal_entries.id', '=', 'journal_lines.journal_entry_id');
            })
            ->when($from, fn ($q) => $q->where(fn ($w) => $w->whereNull('journal_entries.id')->orWhereDate('journal_entries.date', '>=', $from)))
            ->when($to, fn ($q) => $q->where(fn ($w) => $w->whereNull('journal_entries.id')->orWhereDate('journal_entries.date', '<=', $to)))
            ->select('accounts.code', 'accounts.name', 'accounts.type',
                DB::raw('COALESCE(SUM(journal_lines.debit), 0) as debit'), DB::raw('COALESCE(SUM(journal_lines.credit), 0) as credit'))
            ->groupBy('accounts.id', 'accounts.code', 'accounts.name', 'accounts.type')
            ->orderBy('accounts.code')
            ->get();
    }

    /** Total debits and credits per account. In a healthy ledger both columns add up equal. */
    public function trialBalance(): Collection
    {
        return Account::query()
            ->leftJoin('journal_lines', 'journal_lines.account_id', '=', 'accounts.id')
            ->select(
                'accounts.id',
                'accounts.code',
                'accounts.name',
                'accounts.type',
                DB::raw('COALESCE(SUM(journal_lines.debit), 0) as debit'),
                DB::raw('COALESCE(SUM(journal_lines.credit), 0) as credit')
            )
            ->groupBy('accounts.id', 'accounts.code', 'accounts.name', 'accounts.type')
            ->orderBy('accounts.code')
            ->get();
    }
}
