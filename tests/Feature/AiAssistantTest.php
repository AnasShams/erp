<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\Partner;
use App\Models\Plan;
use App\Models\SalesOrder;
use App\Models\Subscription;
use App\Models\User;
use App\Support\Entitlements;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** The assistant: plan limits, tools that run as the person, and confirm-before-change. The AI provider is always faked. */
class AiAssistantTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        config(['erp.ai.api_key' => 'test-key']);
    }

    private function as(string $role): User
    {
        $user = User::where('email', "$role@erp.test")->first();
        $this->actingAs($user);

        return $user;
    }

    private function say(string $text): array
    {
        return ['choices' => [['message' => ['role' => 'assistant', 'content' => $text]]]];
    }

    private function callTool(string $name, array $args): array
    {
        return ['choices' => [['message' => ['role' => 'assistant', 'content' => null, 'tool_calls' => [['id' => 'c1', 'type' => 'function', 'function' => ['name' => $name, 'arguments' => json_encode($args)]]]]]]];
    }

    public function test_a_reply_is_counted_and_only_tools_the_person_may_use_are_offered(): void
    {
        Http::fake(['*' => Http::response($this->say('Hello'))]);
        $this->as('sales');

        $this->postJson('/ai/chat', ['message' => 'hi'])->assertOk()->assertJson(['reply' => 'Hello']);

        $this->assertSame(1, DB::table('ai_usage')->count());
        Http::assertSent(function (HttpRequest $r) {
            $tools = collect($r['tools'])->pluck('function.name')->all();

            return in_array('search_products', $tools) && in_array('create_draft_sales_order', $tools)
                && ! in_array('account_balances', $tools) && ! in_array('create_partner', $tools); // sales cannot see the books or manage partners
        });
    }

    public function test_a_tool_runs_as_the_person_and_its_result_goes_back_to_the_model(): void
    {
        Http::fake(['*' => Http::sequence()->push($this->callTool('search_products', ['query' => 'laptop']))->push($this->say('Fifteen... or so.'))]);
        $this->as('sales');

        $this->postJson('/ai/chat', ['message' => 'laptop stock?'])->assertOk()->assertJson(['reply' => 'Fifteen... or so.']);

        Http::assertSent(fn (HttpRequest $r) => collect($r['messages'])->contains(fn ($m) => ($m['role'] ?? '') === 'tool' && str_contains($m['content'], 'LAP-001')));
    }

    public function test_a_tool_the_person_may_not_use_is_refused_even_if_the_model_asks_for_it(): void
    {
        Http::fake(['*' => Http::sequence()->push($this->callTool('create_partner', ['name' => 'Sneaky', 'type' => 'customer']))->push($this->say('Sorry.'))]);
        $this->as('sales');

        $this->postJson('/ai/chat', ['message' => 'add a partner'])->assertOk()->assertJson(['proposals' => []]);

        $this->assertNull(Partner::where('name', 'Sneaky')->first());
    }

    public function test_a_change_is_only_proposed_and_happens_once_when_confirmed(): void
    {
        Http::fake(['*' => Http::sequence()->push($this->callTool('create_partner', ['name' => 'Riyadh Mart', 'type' => 'customer']))->push($this->say('Please confirm.'))]);
        $admin = $this->as('admin');

        $reply = $this->postJson('/ai/chat', ['message' => 'add customer Riyadh Mart'])->assertOk()->json();
        $this->assertNull(Partner::where('name', 'Riyadh Mart')->first(), 'proposed only');
        $id = $reply['proposals'][0]['id'];

        $this->postJson("/ai/confirm/$id")->assertOk()->assertJson(['ok' => true]);
        $this->assertTrue(Partner::where('name', 'Riyadh Mart')->first()->is_active);
        $this->postJson("/ai/confirm/$id")->assertNotFound(); // a proposal can be used once
        $this->assertSame(1, Partner::where('name', 'Riyadh Mart')->count());
        $this->assertSame($admin->id, \App\Models\AuditLog::latest('id')->first()->user_id); // recorded as the person, not "the AI"
    }

    public function test_a_draft_sales_order_is_resolved_by_name_and_stays_a_draft(): void
    {
        Http::fake(['*' => Http::sequence()->push($this->callTool('create_draft_sales_order', ['customer' => 'acme', 'lines' => [['product' => 'KEY-001', 'quantity' => 2]]]))->push($this->say('Ok.'))]);
        $this->as('sales');

        $id = $this->postJson('/ai/chat', ['message' => 'order 2 keyboards for Acme'])->json('proposals.0.id');
        $this->assertSame(0, SalesOrder::count());
        $this->postJson("/ai/confirm/$id")->assertJson(['ok' => true]);

        $order = SalesOrder::first();
        $this->assertSame(['draft', '158.00'], [$order->status, (string) $order->total]); // priced from the product's sale price
    }

    public function test_an_unclear_name_is_sent_back_to_the_model_not_guessed(): void
    {
        Http::fake(['*' => Http::sequence()->push($this->callTool('create_draft_sales_order', ['customer' => 'nobody-here', 'lines' => [['product' => 'KEY-001', 'quantity' => 1]]]))->push($this->say('Who?'))]);
        $this->as('sales');

        $this->postJson('/ai/chat', ['message' => 'order'])->assertJson(['proposals' => []]);
        Http::assertSent(fn (HttpRequest $r) => collect($r['messages'])->contains(fn ($m) => ($m['role'] ?? '') === 'tool' && str_contains($m['content'], 'No customer found')));
    }

    public function test_someone_elses_proposal_cannot_be_confirmed(): void
    {
        Http::fake(['*' => Http::sequence()->push($this->callTool('create_partner', ['name' => 'X Co', 'type' => 'customer']))->push($this->say('ok'))]);
        $this->as('admin');
        $id = $this->postJson('/ai/chat', ['message' => 'add'])->json('proposals.0.id');

        $this->flushSession();
        $this->as('accountant');
        $this->postJson("/ai/confirm/$id")->assertNotFound();
    }

    public function test_the_plan_decides_whether_and_how_much(): void
    {
        Http::fake(['*' => Http::response($this->say('Hello'))]);
        $admin = $this->as('admin');
        $org = $admin->currentOrganizationId();

        DB::table('plan_entitlements')->where('key', 'ai.max_messages')->update(['value' => '1']);
        Entitlements::flush();
        $this->postJson('/ai/chat', ['message' => 'one'])->assertOk()->assertJson(['reply' => 'Hello']);
        $this->postJson('/ai/chat', ['message' => 'two'])->assertOk()->assertJsonPath('reply', fn ($r) => str_contains($r, 'Your plan allows 1'));
        Http::assertSentCount(1); // the second never reached the provider

        Subscription::where('organization_id', $org)->update(['plan_id' => Plan::where('key', 'starter')->value('id')]);
        Entitlements::flush();
        $this->postJson('/ai/chat', ['message' => 'three'])->assertForbidden();
    }

    public function test_without_a_key_the_assistant_is_off_and_the_panel_is_not_drawn(): void
    {
        config(['erp.ai.api_key' => null]);
        $this->as('admin');

        $this->postJson('/ai/chat', ['message' => 'hi'])->assertStatus(503);
        $this->get('/')->assertDontSee('ai-panel');

        config(['erp.ai.api_key' => 'k']);
        $this->get('/')->assertSee('ai-panel');
    }

    public function test_a_provider_failure_gives_a_plain_message_and_costs_nothing(): void
    {
        Http::fake(['*' => Http::response('boom', 500)]);
        $this->as('admin');

        $this->postJson('/ai/chat', ['message' => 'hi'])->assertOk()->assertJsonPath('reply', fn ($r) => str_contains($r, 'not available'));
        $this->assertSame(0, DB::table('ai_usage')->count());
    }

    public function test_the_prompt_carries_the_help_sheet_and_a_who_may_table_that_matches_the_config(): void
    {
        Http::fake(['*' => Http::response($this->say('ok'))]);
        $this->as('sales');
        $this->postJson('/ai/chat', ['message' => 'how do I deliver?'])->assertOk();

        Http::assertSent(function (HttpRequest $r) {
            $system = $r['messages'][0]['content'];

            return str_contains($system, 'Sales order (customer sale)')
                && str_contains($system, '[sales.deliver] Deliver goods: warehouse')   // generated from config, not typed
                && str_contains($system, '[invoice.void] Void invoices and bills: accountant');
        });
    }

    public function test_every_permission_named_in_the_help_sheet_exists_and_every_button_it_names_is_real(): void
    {
        $sheet = file_get_contents(resource_path('ai/help.md'));

        preg_match_all('/\[([a-z_]+\.[a-z_]+)\]/', $sheet, $m);
        $this->assertNotEmpty($m[1]);
        foreach (array_unique($m[1]) as $permission) {
            $this->assertArrayHasKey($permission, config('erp.permission_labels'), "help.md names unknown permission $permission");
        }

        // Quoted button texts must appear somewhere in the real screens.
        $views = collect(File::allFiles(resource_path('views')))->map(fn ($f) => file_get_contents($f->getPathname()))->implode("\n");
        preg_match_all('/"([^"]+)"/', $sheet, $q);
        foreach (['Save as draft', 'Confirm', 'Deliver goods', 'Create invoice', 'Record payment', 'Reverse delivery', 'Void invoice', 'Cancel order', 'Receive goods', 'Create vendor bill', 'Reverse receipt', 'Issue credit note', 'Adjust stock', 'Send invitation', 'Auto-match'] as $button) {
            $this->assertContains($button, $q[1], "$button is not in the sheet");
            $this->assertTrue(str_contains($views, $button) || str_contains($views, str_replace('Void invoice', 'Void', $button)) || str_contains($views, ucfirst(strtolower($button))), "$button is not on any screen");
        }
    }
}
