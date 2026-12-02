<?php

namespace App\Livewire;

use App\Actions\Auth\Login as LoginAction;
use App\Livewire\Component;
use App\Models\User;
use App\Traits\Captchable;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Validate;

class CartAuth extends Component
{
    use Captchable;

    protected $authMode = 'unified';

    #[Validate('required|email')]
    public string $email = '';

    #[Validate('required')]
    public string $password = '';

    public bool $remember = false;

    public function submit(LoginAction $loginAction)
    {
        $this->captcha();
        $this->validate();

        if (RateLimiter::tooManyAttempts('login:' . $this->email, 5)) {
            $this->addError('email', 'Too many login attempts. Please try again in 60 seconds.');
            return;
        }

        RateLimiter::increment('login:' . $this->email);

        
        $user = User::where('email', $this->email)->first();

        if (!$user || !Hash::check($this->password, $user->password)) {
            $this->addError('email', 'These credentials do not match our records.');
            return;
        }

        if ($user->tfa_secret) {
            session()->put('2fa', [
                'user_id' => $user->id,
                'remember' => $this->remember,
                'expires' => now()->addMinutes(5),
            ]);

            return $this->redirect(route('2fa'), true);
        }

        RateLimiter::clear('login:' . $this->email);

        $loginAction->execute($user, $this->remember);

        $this->notify('Login successful! Welcome back.', 'success');

        return $this->redirect(request()->url(), navigate: true);
    }

    public function render()
    {
        return view('livewire.cart-auth');
    }
}