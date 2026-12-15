<?php

namespace Tests\Feature;

use App\Models\BankStatementLine;
use App\Models\Invoice;
use App\Models\JournalLine;
use App\Models\PeriodClosing;
use App\Models\User;
use App\Services\AccountingService;
use App\Services\InvoiceService;
use Database\Seeders\DatabaseSeeder;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/** Phase 8: closing periods, and reconciling the bank account with a statement. */
class PeriodsAndBankTest extends TestCase
{
    use RefreshDatabase;

    private User $accountant;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->accountant = User::where('role', 'accountant')->firstOrFail();
    }

    private function entry(string $date, string $amount = '100.00'): void
    {
        app(AccountingService::class)->post('Test', [['account' => '1010', 'debit' => $amount], ['account' => '4000', 'credit' => $amount]], null, $date);
    }

    private function csv(string $body, string $name = 'statement.csv'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $body);
    }

    public function test_closed_dates_refuse_new_entries_and_reopening_allows_them_again(): void
    {
        $this->entry('2026-01-10');
        $this->actingAs($this->accountant)->post('/accounting/periods', ['closed_through' => '2026-01-31', 'note' => 'January filed'])->assertSessionHasNoErrors();
        $this->assertSame('2026-01-31', PeriodClosing::closedThrough());

        $this->expectException(DomainException::class);
        try {
            $this->entry('2026-01-31');
        } finally {
            $this->entry('2026-02-01');                                                   // the day after is open
            $this->post('/accounting/journal', ['date' => '2026-01-15', 'memo' => 'late', 'lines' => [['account' => '1010', 'debit' => 5], ['account' => '4000', 'credit' => 5]]])
                ->assertSessionHas('error');                                                // the screen shows it instead of failing

            $this->post('/accounting/periods', ['closed_through' => '']);                  // reopen
            $this->assertNull(PeriodClosing::closedThrough());
            $this->entry('2026-01-15');
            $this->assertSame(2, PeriodClosing::count());                                   // both changes are kept
        }
    }

    public function test_payments_into_a_closed_period_are_refused_and_closing_today_or_later_is_not_allowed(): void
    {
        $this->actingAs($this->accountant)->post('/accounting/periods', ['closed_through' => now()->toDateString()])->assertSessionHasErrors('closed_through');

        $invoice = Invoice::create(['number' => 'INV-T1', 'type' => 'customer', 'partner_id' => \App\Models\Partner::first()->id, 'invoice_date' => now()->toDateString(),
            'subtotal' => 100, 'total' => 100, 'paid' => 0, 'status' => 'posted']);
        PeriodClosing::create(['closed_through' => now()->subDay()->toDateString()]);
        $this->expectException(DomainException::class);
        app(InvoiceService::class)->pay($invoice, '1.00', 'bank', null, now()->subDays(3)->toDateString());
    }

    public function test_only_roles_with_the_permission_can_close_or_reconcile(): void
    {
        foreach (['sales', 'warehouse', 'purchasing'] as $role) {
            $u = User::where('role', $role)->firstOrFail();
            $this->actingAs($u)->post('/accounting/periods', ['closed_through' => '2026-01-01'])->assertForbidden();
            $this->get('/accounting/bank')->assertForbidden();
            $this->app['auth']->forgetGuards();
        }
    }

    public function test_import_validates_rejects_repeats_and_auto_match_pairs_same_amounts_only(): void
    {
        $this->entry('2026-03-02', '250.00');
        $this->entry('2026-03-05', '80.00');
        $this->actingAs($this->accountant);

        $this->post('/accounting/bank/import', ['file' => $this->csv("date,description,amount\n2026-03-01,Transfer in,250.00\n2026-03-06,Cheque,80.00\n2026-03-07,Bank fee,-3.50\n")])->assertSessionHas('success');
        $this->assertSame(3, BankStatementLine::count());

        $this->post('/accounting/bank/import', ['file' => $this->csv("date,description,amount\n2026-03-01,Transfer in,250.00\n2026-03-06,Cheque,80.00\n2026-03-07,Bank fee,-3.50\n")])->assertSessionHas('error'); // same file
        $this->post('/accounting/bank/import', ['file' => $this->csv("2026-03-01,ok,10\nnot a date,bad,x\n", 'other.csv')])->assertSessionHas('error');
        $this->assertSame(3, BankStatementLine::count());                                // a bad file imports nothing

        $this->post('/accounting/bank/auto-match')->assertSessionHas('success');
        $this->assertSame(2, BankStatementLine::whereNotNull('journal_line_id')->count());
        $unmatched = BankStatementLine::whereNull('journal_line_id')->firstOrFail();
        $this->assertSame('-3.50', (string) $unmatched->amount);                         // the fee has no posting yet
        $this->get('/accounting/bank')->assertOk()->assertSee('Bank fee')->assertSee('No posting with this amount');
    }

    public function test_manual_match_needs_the_same_amount_a_posting_is_used_once_and_undo_works(): void
    {
        $this->entry('2026-04-01', '40.00');
        $this->actingAs($this->accountant)->post('/accounting/bank/import', ['file' => $this->csv("2026-04-01,A,40.00\n2026-04-02,B,40.00\n2026-04-03,C,41.00\n")]);
        $post = JournalLine::where('debit', '40.00')->whereHas('account', fn ($q) => $q->where('code', '1010'))->firstOrFail();
        [$a, $b, $c] = BankStatementLine::orderBy('line_date')->get()->all();

        $this->post("/accounting/bank/{$c->id}/match", ['journal_line_id' => $post->id])->assertSessionHas('error');   // 41 vs 40
        $this->post("/accounting/bank/{$a->id}/match", ['journal_line_id' => $post->id])->assertSessionHas('success');
        $this->post("/accounting/bank/{$b->id}/match", ['journal_line_id' => $post->id])->assertSessionHas('error');   // already used
        $this->post("/accounting/bank/{$a->id}/unmatch")->assertSessionHas('success');
        $this->post("/accounting/bank/{$b->id}/match", ['journal_line_id' => $post->id])->assertSessionHas('success');
    }
}
