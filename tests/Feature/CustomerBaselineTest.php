<?php

namespace Tests\Feature;

use App\Actions\Auth\Logout;
use App\Livewire\Auth\Login;
use App\Livewire\Auth\Register;
use App\Livewire\Components\CurrencySwitch;
use App\Livewire\Components\LocaleSwitch;
use App\Models\Currency;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class CustomerBaselineTest extends TestCase
{
    public function test_switches_use_the_configured_currency_when_the_session_has_no_currency(): void
    {
        $default = config('settings.default_currency');
        $this->assertIsString($default);
        $this->assertNotNull(Currency::find($default));
        $this->withSession(['currency' => null]);

        Livewire::test(LocaleSwitch::class)->assertSet('currentCurrency', $default);
        Livewire::test(CurrencySwitch::class)->assertSet('currentCurrency', $default);

        config(['settings.default_currency' => null]);

        Livewire::test(LocaleSwitch::class)->assertSet('currentCurrency', null);
        Livewire::test(CurrencySwitch::class)->assertSet('currentCurrency', null);
    }

    public function test_customer_can_register_log_in_and_open_the_dashboard(): void
    {
        DB::beginTransaction();
        $this->beforeApplicationDestroyed(fn () => DB::rollBack());
        $this->withoutVite();
        $this->get(route('register'))->assertOk();

        $email = 'customer-' . Str::lower((string) Str::ulid()) . '@example.test';
        $password = 'Synthetic-test-42';
        Livewire::test(Register::class)
            ->set('first_name', 'Synthetic')
            ->set('last_name', 'Customer')
            ->set('email', $email)
            ->set('password', $password)
            ->set('password_confirmation', $password)
            ->call('submit')
            ->assertHasNoErrors()
            ->assertRedirect(route('dashboard'));
        $customer = User::where('email', $email)->sole();
        $this->assertAuthenticatedAs($customer);
        app(Logout::class)->execute();
        $this->assertGuest();
        $this->get(route('login'))->assertOk();

        Livewire::test(Login::class)
            ->set('email', $email)
            ->set('password', $password)
            ->call('submit')
            ->assertHasNoErrors()
            ->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($customer);
        $this->assertNotEmpty(session('user_session'));
        $this->withSession(['user_session' => session('user_session')])->get(route('dashboard'))->assertOk();
    }
}
