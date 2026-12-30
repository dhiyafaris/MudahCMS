<?php

namespace Tests\Feature;

use App\Models\FormSubmission;
use App\Models\User;
use App\Support\AddonManager;
use App\Support\Cms;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Forms strangers can send: what is refused, and what is kept to fill the form in again. */
class GuestFormLimitsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Cms::setSetting('setup_completed', '1', 'technical');
        AddonManager::applyDefaultStates();
        Cms::flushMemoryCache();
    }

    private function slug(): string
    {
        return (string) collect(AddonManager::all())->first(fn (array $addon) => $addon['is_enabled'] && ! empty($addon['form_schema']['fields']))['slug'];
    }

    public function test_sign_in_forms_refuse_large_input_and_lists(): void
    {
        foreach ([route('login.attempt'), route('2fa.verify'), route('2fa.resend'), route('password.email'), route('password.update')] as $url) {
            $this->post($url, ['email' => 'x', 'junk' => str_repeat('a', 20_000)])->assertStatus(413);
            $this->post($url, ['email' => 'x', str_repeat('a', 20_000) => ''], ['CONTENT_LENGTH' => ''])->assertStatus(413);
            $this->post($url, ['email' => ['x']])->assertStatus(400);
            $this->post($url.'?email[]=x')->assertStatus(400);
            $this->assertNull(session('_old_input'));
        }
        $this->get(route('login'))->assertOk();
        $this->from(route('login'))->post(route('login.attempt'), ['email' => 'wrong', 'password' => 'secret-guess'])->assertSessionHasErrors('email');
        $this->assertSame('wrong', session('_old_input')['email']);
        $this->assertArrayNotHasKey('password', session('_old_input'));
    }

    public function test_sign_in_forms_are_limited_per_minute(): void
    {
        for ($i = 0; $i < 30; $i++) {
            $this->post(route('login.attempt'), ['email' => 'x']);
        }
        $this->post(route('login.attempt'), ['email' => 'x'])->assertStatus(429);
        // Its own count: the second step still works.
        $this->post(route('2fa.verify'), ['code' => '1'])->assertRedirect(route('login'));
    }

    public function test_a_right_password_does_not_use_up_the_limit(): void
    {
        $user = User::factory()->create(['email' => 'team@example.com', 'is_active' => true]);
        for ($i = 0; $i < 20; $i++) {
            $this->post(route('login.attempt'), ['email' => $user->email, 'password' => 'password'])->assertRedirect(route('admin.dashboard'));
            $this->post(route('logout'));
        }
        $user->forceFill(['is_active' => false])->save();
        for ($i = 0; $i < 6; $i++) {
            $this->post(route('login.attempt'), ['email' => $user->email, 'password' => 'password'])->assertSessionHasErrors(['email' => __('cms.auth.account_inactive')]);
        }
    }

    public function test_visitor_forms_keep_only_their_own_fields(): void
    {
        $slug = $this->slug();
        $fields = array_keys(AddonManager::resolveFormFields(AddonManager::find($slug)));
        $url = route('cms.forms.submit', $slug);

        $this->post($url, [$fields[0] => 'Aina', $fields[1] => ['x'], 'junk' => 'y'])->assertRedirect()->assertSessionHasErrors([], null, 'addon_form_'.$slug);
        $this->assertSame([$fields[0] => 'Aina'], session('_old_input'));
        $this->get('/')->assertOk();

        $this->post($url, [$fields[0] => str_repeat('a', 140_000)])->assertStatus(413);
        $this->post($url, ['_hp_website' => ['x']])->assertRedirect()->assertSessionHas('addon_form_success_'.$slug);
        $this->assertSame(0, FormSubmission::query()->count());
    }

    public function test_checkout_refuses_large_input_but_takes_a_full_cart(): void
    {
        $url = route('cms.shop.checkout');
        $this->post($url, ['notes' => str_repeat('a', 70_000)])->assertStatus(413);
        $this->assertNull(session('_old_input'));

        $cart = array_fill(0, 50, ['product_id' => 123456789, 'qty' => 99]);
        $long = str_repeat('新', 1000);
        $this->postJson($url, ['customer_name' => 'Aina', 'customer_address' => $long, 'notes' => $long, 'items' => $cart])->assertStatus(422);
    }
}
