<?php

namespace App\Http\Requests\Auth;

use App\Models\Scopes\CompanyScope;
use App\Models\User;
use App\Support\CurrentCompany;
use App\Support\LoginLock;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class LoginRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ];
    }

    /**
     * Signs in, or returns the user when the password is right but a code is
     * still to be asked (two-step sign-in): they are not signed in yet.
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    public function authenticate(): ?User
    {
        $lock = LoginLock::password($this->companyId(), $this->string('email')->toString());

        if (! $lock->attempt()) {
            event(new Lockout($this));

            throw ValidationException::withMessages(['email' => $lock->message()]);
        }

        $deactivated = false;
        $pending = null;

        // The callback runs only once the password is known to be right, so the
        // "deactivated" message is never shown to someone guessing passwords.
        $attempt = Auth::attemptWhen(
            $this->only('email', 'password'),
            function (User $user) use (&$deactivated, &$pending) {
                $deactivated = ! $user->isActive();
                $pending = ! $deactivated && $user->hasTwoFactor() ? $user : null;

                return ! $deactivated && $pending === null;
            },
            $this->boolean('remember'),
        );

        if (! $attempt && $pending === null) {
            $lock->failed();

            throw ValidationException::withMessages([
                'email' => $deactivated ? __('auth.deactivated') : __('auth.failed'),
            ]);
        }

        $lock->clear();

        return $pending;
    }

    /** Whose rules apply: the subdomain's company, or on one address the company of the e-mail typed. */
    private function companyId(): ?int
    {
        return app(CurrentCompany::class)->id()
            ?? User::query()->withoutGlobalScope(CompanyScope::class)->where('email', $this->string('email')->toString())->value('company_id');
    }
}
