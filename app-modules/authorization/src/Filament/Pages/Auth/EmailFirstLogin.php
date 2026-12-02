<?php

/*
<COPYRIGHT>

    Copyright © 2016-2026, Canyon GBS Inc. All rights reserved.

    Aiding App® is licensed under the Elastic License 2.0. For more details,
    see <https://github.com/canyongbs/aidingapp/blob/main/LICENSE.>

    Notice:

    - You may not provide the software to third parties as a hosted or managed
      service, where the service provides users with access to any substantial set of
      the features or functionality of the software.
    - You may not move, change, disable, or circumvent the license key functionality
      in the software, and you may not remove or obscure any functionality in the
      software that is protected by the license key.
    - You may not alter, remove, or obscure any licensing, copyright, or other notices
      of the licensor in the software. Any use of the licensor’s trademarks is subject
      to applicable law.
    - Canyon GBS Inc. respects the intellectual property rights of others and expects the
      same in return. Canyon GBS® and Aiding App® are registered trademarks of
      Canyon GBS Inc., and we are committed to enforcing and protecting our trademarks
      vigorously.
    - The software solution, including services, infrastructure, and code, is offered as a
      Software as a Service (SaaS) by Canyon GBS Inc.
    - Use of this software implies agreement to the license terms and conditions as stated
      in the Elastic License 2.0.

    For more information or inquiries please visit our website at
    <https://www.canyongbs.com> or contact us via email at legal@canyongbs.com.

</COPYRIGHT>
*/

namespace AidingApp\Authorization\Filament\Pages\Auth;

use AidingApp\Authorization\Enums\SocialiteProvider;
use AidingApp\Authorization\Listeners\RememberLastLoginEmail;
use AidingApp\Authorization\Settings\AzureSsoSettings;
use AidingApp\Authorization\Settings\GoogleSsoSettings;
use AidingApp\Contact\Models\Contact;
use AidingApp\Portal\Actions\RequestKnowledgeManagementPortalAuthentication;
use AidingApp\Portal\Actions\SignOutPortalContact;
use AidingApp\Portal\Settings\PortalSettings;
use AidingApp\Portal\Support\PendingKnowledgeManagementPortalAuthentication;
use App\Actions\ResolveEducatableFromEmail;
use App\Models\User;
use CanyonGBS\Common\Support\ClientIp;
use DanHarrin\LivewireRateLimiting\Exceptions\TooManyRequestsException;
use Filament\Actions\Action;
use Filament\Auth\Http\Responses\Contracts\LoginResponse;
use Filament\Auth\Pages\Login;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Schema;
use Filament\Support\Enums\IconPosition;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use SensitiveParameter;

class EmailFirstLogin extends Login
{
    public const MOBILE_APP_USER_AGENT_TOKEN = 'AidingAppMobile';

    public const SWITCH_TENANT_URL = 'aidingappmobile://switch-tenant';

    public const GOOGLE_SSO_UNAVAILABLE_IN_MOBILE_APP_MESSAGE = "Google sign-in isn't available in the mobile app - please use another sign-in method.";

    /**
     * Failed password attempts allowed per email before signing in to that account is paused. This
     * applies across every IP address, so it is what stops a distributed guess against one account.
     */
    public const MAX_FAILED_ATTEMPTS_PER_EMAIL = 10;

    public const FAILED_ATTEMPTS_PER_EMAIL_DECAY_SECONDS = 15 * 60;

    protected string $view = 'authorization::email-first-login';

    protected static string $layout = 'authorization::components.layouts.auth';

    #[Locked]
    public string $step = 'email';

    #[Locked]
    public bool $googleSsoUnavailableInMobileApp = false;

    #[Locked]
    public ?string $ssoLoginHint = null;

    public function form(Schema $schema): Schema
    {
        // Two distinct email inputs (different keys) so that on the password step Livewire renders a
        // fresh, disabled input rather than morphing the editable one the user typed into (which it
        // keeps editable). The disabled input stays dehydrated so its value is still submitted.
        return $schema->components([
            $this->getEmailFormComponent()
                ->visible(fn (): bool => $this->step === 'email'),
            $this->getEmailFormComponent()
                ->key('emailConfirmed')
                ->disabled()
                ->dehydrated()
                ->visible(fn (): bool => in_array($this->step, ['password', 'sso'])),
            $this->getPasswordFormComponent()
                ->visible(fn (): bool => $this->step === 'password'),
            $this->getRememberFormComponent()
                ->visible(fn (): bool => $this->step === 'password'),
        ]);
    }

    /**
     * Adds a per-email limit on failed password attempts on top of Filament's per-IP limit.
     */
    public function authenticate(): ?LoginResponse
    {
        $failedAttemptsKey = $this->getFailedAttemptsPerEmailKey();

        if (RateLimiter::tooManyAttempts($failedAttemptsKey, self::MAX_FAILED_ATTEMPTS_PER_EMAIL)) {
            $this->getRateLimitedNotification(new TooManyRequestsException(
                component: static::class,
                method: 'authenticate',
                ip: ClientIp::resolve(request()),
                secondsUntilAvailable: RateLimiter::availableIn($failedAttemptsKey),
            ))?->send();

            return null;
        }

        try {
            $response = parent::authenticate();
        } catch (ValidationException $exception) {
            RateLimiter::hit($failedAttemptsKey, self::FAILED_ATTEMPTS_PER_EMAIL_DECAY_SECONDS);

            throw $exception;
        }

        if ($response) {
            RateLimiter::clear($failedAttemptsKey);
        }

        return $response;
    }

    /**
     * Resolve the entered email to its sign-in method: external users to single sign-on, contacts
     * without a user account to the portal's code sign-in, and everyone else (including unknown
     * emails) to the password step. A user always takes priority over a contact with the same email.
     */
    public function continue(): void
    {
        try {
            $this->rateLimit(5);
        } catch (TooManyRequestsException $exception) {
            $this->getRateLimitedNotification($exception)?->send();

            return;
        }

        $data = $this->form->getState();

        $this->googleSsoUnavailableInMobileApp = false;

        // `email` is citext, so this is case-insensitive and uses its unique index.
        $user = User::query()
            ->where('email', $data['email'])
            ->first();

        if ($user?->is_external) {
            $this->routeExternalUser($user);

            return;
        }

        if ((! $user) && $this->handOffContactToPortal($data['email'])) {
            return;
        }

        $this->step = 'password';

        // Let the view move focus to the freshly rendered password input so the user can start typing.
        $this->dispatch('login-password-step');
    }

    public function backToEmailStep(): void
    {
        $this->step = 'email';
        $this->data['password'] = null;
        $this->ssoLoginHint = null;
    }

    public function isMobileApp(): bool
    {
        return str((string) request()->userAgent())->contains(self::MOBILE_APP_USER_AGENT_TOKEN);
    }

    public function azureSsoAction(): Action
    {
        return Action::make('azureSso')
            ->label('Continue with Microsoft')
            ->icon('icon-microsoft')
            ->color('gray')
            ->url(fn (): string => $this->getSsoUrl(SocialiteProvider::Azure))
            ->visible(fn (): bool => $this->step === 'sso' && in_array(SocialiteProvider::Azure, $this->getAvailableSsoProviders()));
    }

    public function googleSsoAction(): Action
    {
        return Action::make('googleSso')
            ->label('Continue with Google')
            ->icon('icon-google')
            ->color('gray')
            ->url(fn (): string => $this->getSsoUrl(SocialiteProvider::Google))
            ->visible(fn (): bool => $this->step === 'sso' && in_array(SocialiteProvider::Google, $this->getAvailableSsoProviders()));
    }

    /**
     * Sends a contact without a user account a portal sign-in code and redirects to the portal,
     * which opens on its code step. A contact already signed in to the portal in this browser is
     * taken straight there; a different signed-in contact is signed out first.
     *
     * @return bool Whether the email belonged to a contact who was handed off to the portal.
     */
    protected function handOffContactToPortal(string $email): bool
    {
        if (! app(PortalSettings::class)->knowledge_management_portal_enabled) {
            return false;
        }

        $contact = app(ResolveEducatableFromEmail::class)($email);

        if (! $contact) {
            return false;
        }

        $signedInContact = auth('contact')->user();

        if ($signedInContact instanceof Contact && $signedInContact->is($contact)) {
            $this->redirect(route('portal.show'));

            return true;
        }

        try {
            $authenticationUrl = app(RequestKnowledgeManagementPortalAuthentication::class)($contact, $email);
        } catch (ValidationException $exception) {
            throw ValidationException::withMessages([
                'data.email' => $exception->validator->errors()->first('email'),
            ]);
        }

        // Only now that the new code is on its way, so a failed request leaves the current contact signed in.
        if ($signedInContact instanceof Contact) {
            app(SignOutPortalContact::class)($signedInContact);
        }

        PendingKnowledgeManagementPortalAuthentication::put($email, $authenticationUrl);

        $this->redirect(route('portal.show'));

        return true;
    }

    protected function routeExternalUser(User $user): void
    {
        $providers = $this->getAvailableSsoProviders();

        if ($providers === []) {
            if ($this->isMobileApp() && $this->isGoogleSsoEnabled()) {
                $this->googleSsoUnavailableInMobileApp = true;

                return;
            }

            Notification::make()
                ->title('Single sign-on is unavailable')
                ->body('Single sign-on is not currently configured. Please contact your administrator.')
                ->warning()
                ->send();

            return;
        }

        $this->ssoLoginHint = $user->email;

        if (count($providers) === 1) {
            $this->redirect($this->getSsoUrl($providers[0]));

            return;
        }

        $this->step = 'sso';
    }

    /**
     * @return array<int, SocialiteProvider>
     */
    protected function getAvailableSsoProviders(): array
    {
        $providers = [];

        if ($this->isAzureSsoEnabled()) {
            $providers[] = SocialiteProvider::Azure;
        }

        // Google OAuth can't complete inside the mobile app's embedded WebView.
        if ($this->isGoogleSsoEnabled() && ! $this->isMobileApp()) {
            $providers[] = SocialiteProvider::Google;
        }

        return $providers;
    }

    protected function getSsoUrl(SocialiteProvider $provider): string
    {
        return route('socialite.redirect', ['provider' => $provider, 'login_hint' => $this->ssoLoginHint]);
    }

    protected function isAzureSsoEnabled(): bool
    {
        $azureSsoSettings = app(AzureSsoSettings::class);

        return $azureSsoSettings->is_enabled && filled($azureSsoSettings->client_id);
    }

    protected function isGoogleSsoEnabled(): bool
    {
        $googleSsoSettings = app(GoogleSsoSettings::class);

        return $googleSsoSettings->is_enabled && filled($googleSsoSettings->client_id);
    }

    /**
     * Keys Livewire's per-IP limits on the visitor's real address; requests arrive through
     * Cloudflare, so the default `request()->ip()` would be a shared Cloudflare edge address.
     *
     * @param  string  $method Always resolved by the trait's callers before the key is built.
     * @param  string|null  $component
     */
    protected function getRateLimitKey($method, $component = null): string
    {
        $component ??= static::class;

        return 'livewire-rate-limiter:' . sha1($component . '|' . $method . '|' . ClientIp::resolve(request()));
    }

    protected function getFailedAttemptsPerEmailKey(): string
    {
        // Read before the form is validated, so a tampered request could send something other than a string.
        $email = $this->data['email'] ?? null;

        return 'login-failed-attempts:' . sha1(is_string($email) ? Str::lower($email) : '');
    }

    protected function throwFailureValidationException(): never
    {
        // The email input is disabled on the password step, so surface the generic failure on the password.
        throw ValidationException::withMessages([
            'data.password' => __('filament-panels::auth/pages/login.messages.failed'),
        ]);
    }

    protected function getEmailFormComponent(): Component
    {
        $component = parent::getEmailFormComponent();

        assert($component instanceof TextInput);

        $rememberedEmail = request()->cookie(RememberLastLoginEmail::COOKIE_NAME);

        if (is_string($rememberedEmail)) {
            $component->default($rememberedEmail);
        }

        return $component
            ->label('Email address')
            ->placeholder('you@yourorganization.com')
            ->prefixIcon(Heroicon::Envelope);
    }

    protected function getRememberFormComponent(): Component
    {
        return parent::getRememberFormComponent()->default(true);
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @return array<string, mixed>
     */
    protected function getCredentialsFromFormData(#[SensitiveParameter] array $data): array
    {
        return [
            ...parent::getCredentialsFromFormData($data),
            'is_external' => false,
        ];
    }

    /**
     * @return array<Action>
     */
    protected function getFormActions(): array
    {
        if ($this->step === 'sso') {
            return [];
        }

        if ($this->step === 'email') {
            return [
                $this->getContinueFormAction(),
            ];
        }

        return [
            $this->getAuthenticateFormAction(),
        ];
    }

    protected function getAuthenticateFormAction(): Action
    {
        return parent::getAuthenticateFormAction()
            ->label('Log in');
    }

    protected function getContinueFormAction(): Action
    {
        return Action::make('continue')
            ->label('Continue')
            ->icon(Heroicon::ArrowRight)
            ->iconPosition(IconPosition::After)
            ->submit('continue');
    }
}
