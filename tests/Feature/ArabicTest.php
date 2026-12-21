<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Arabic, right to left: the switch, the page direction, and that no screen text is left without a translation. */
class ArabicTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_language_switch_sets_a_cookie_and_the_page_turns_right_to_left(): void
    {
        $this->get('/login')->assertOk()->assertSee('dir="ltr"', false)->assertSee('Sign in');

        $this->get(route('locale', 'ar'))->assertRedirect()->assertCookie('locale', 'ar', false);

        $this->withUnencryptedCookie('locale', 'ar')->get('/login')->assertOk()
            ->assertSee('lang="ar"', false)->assertSee('dir="rtl"', false)->assertSee('تسجيل الدخول')->assertSee('English');
    }

    public function test_an_unknown_language_is_refused_and_a_forged_cookie_changes_nothing(): void
    {
        $this->get(route('locale', 'xx'))->assertNotFound();

        $this->withUnencryptedCookie('locale', 'xx')->get('/login')->assertOk()->assertSee('dir="ltr"', false);
    }

    public function test_the_signed_in_screens_and_the_printed_invoice_are_in_arabic(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->actingAs(User::where('role', 'sales')->firstOrFail())->withUnencryptedCookie('locale', 'ar');

        $this->get('/')->assertOk()->assertSee('dir="rtl"', false)->assertSee('لوحة التحكم')->assertSee('أوامر البيع')->assertSee('المبيعات')->assertDontSee('Sales orders');
        $this->get('/sales')->assertOk()->assertSee('أمر بيع جديد');
    }

    public function test_every_text_the_screens_use_has_an_arabic_translation_with_the_same_placeholders(): void
    {
        $dictionary = json_decode(file_get_contents(lang_path('ar.json')), true);
        $missing = [];
        $files = array_merge(glob(resource_path('views/*.blade.php')), glob(resource_path('views/*/*.blade.php')), glob(app_path('Http/Controllers/*.php')));
        foreach ($files as $file) {
            if (str_contains($file, '/platform/') || str_contains($file, 'welcome')) {
                continue;
            }
            preg_match_all("/__\\('((?:[^'\\\\\\\\]|\\\\\\\\.)*)'/", file_get_contents($file), $m);
            foreach ($m[1] as $key) {
                $key = str_replace("\\'", "'", $key);
                if (! isset($dictionary[$key])) {
                    $missing[] = $key;
                } else {
                    preg_match_all('/:[a-z_0-9]+/', $key, $a);
                    preg_match_all('/:[a-z_0-9]+/', $dictionary[$key], $b);
                    $this->assertSame($a[0], $b[0], "Placeholders differ for: {$key}");
                }
            }
        }

        $this->assertSame([], array_values(array_unique($missing)), 'Add these to lang/ar.json');
    }
}
