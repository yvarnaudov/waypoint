<?php

use App\Http\Controllers\Administration\CompetitionController as AdminCompetitionController;
use App\Http\Controllers\Administration\CompetitorController;
use App\Http\Controllers\Administration\GuestJoinController as AdminGuestJoinController;
use App\Http\Controllers\Administration\LoginCardController;
use App\Http\Controllers\Administration\OrganizationController as OrganizationSettingsController;
use App\Http\Controllers\Administration\QrSheetController;
use App\Http\Controllers\Administration\RaceControlController;
use App\Http\Controllers\Administration\RunCorrectionController;
use App\Http\Controllers\Administration\UserController;
use App\Http\Controllers\Administration\UserSearchController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\ConfirmablePasswordController;
use App\Http\Controllers\Auth\EmailVerificationNotificationController;
use App\Http\Controllers\Auth\EmailVerificationPromptController;
use App\Http\Controllers\Auth\GuestJoinController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\PasskeyLoginController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\Auth\QrLoginController;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\Auth\TwoFactorChallengeController;
use App\Http\Controllers\Auth\VerifyEmailController;
use App\Http\Controllers\Auth\WelcomeController;
use App\Http\Controllers\Competitions\CompetitionController;
use App\Http\Controllers\Competitions\ProgressController;
use App\Http\Controllers\Competitions\RankingController;
use App\Http\Controllers\Competitions\RegistrationController;
use App\Http\Controllers\Competitions\RunController;
use App\Http\Controllers\Competitions\RunnerController;
use App\Http\Controllers\Competitions\ScanController;
use App\Http\Controllers\Competitions\StatusController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\Profile\OrganizationController;
use App\Http\Controllers\Profile\PasskeyController;
use App\Http\Controllers\Profile\SecurityController;
use App\Http\Controllers\Profile\TwoFactorController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\Users\LoginTokenController;
use App\Http\Middleware\SetLocale;
use Illuminate\Support\Facades\Route;

// `/` opens the site in Bulgarian whatever the browser's language; English is one click away in the language switcher.
Route::get('/', fn () => redirect()->route('home', ['locale' => config('app.locale')]));

Route::prefix('{locale}')
    ->where(['locale' => implode('|', config('app.supported_locales'))])
    ->middleware([SetLocale::class, 'throttle:web'])
    ->group(function () {
        Route::get('/', HomeController::class)->name('home');

        // Passwordless QR login. The URL only shows a confirm page; POST signs in. Guessing is limited inside the
        // controller (failed attempts only), because a whole room of kids signs in from one IP at once.
        Route::get('qr-login/{token}', [QrLoginController::class, 'show'])->name('qr-login.show');
        Route::post('qr-login/{token}', [QrLoginController::class, 'store'])->name('qr-login.store');

        // Guest join: the link or QR an organizer shows at an event. Open to signed-in users too (they just register).
        Route::middleware('throttle:guest-join')->group(function () {
            Route::get('join/{token}', [GuestJoinController::class, 'show'])->name('guest-join.show');
            Route::post('join/{token}', [GuestJoinController::class, 'store'])->name('guest-join.store');
        });

        // First-password page from the emailed welcome link.
        Route::middleware(['signed', 'throttle:6,1'])->group(function () {
            Route::get('welcome/{user}', [WelcomeController::class, 'show'])->whereUuid('user')->name('welcome');
            Route::post('welcome/{user}', [WelcomeController::class, 'store'])->whereUuid('user')->name('welcome.store');
        });

        Route::middleware('guest')->group(function () {
            Route::get('register', [RegisteredUserController::class, 'create'])->name('register');
            Route::post('register', [RegisteredUserController::class, 'store'])->middleware('throttle:10,1');

            Route::get('login', [AuthenticatedSessionController::class, 'create'])->name('login');
            Route::post('login', [AuthenticatedSessionController::class, 'store']);

            // Second step after a correct password: the authenticator code. The session says who is waiting.
            Route::get('two-factor-challenge', [TwoFactorChallengeController::class, 'show'])->name('two-factor.challenge');
            Route::post('two-factor-challenge', [TwoFactorChallengeController::class, 'store'])->middleware('throttle:20,1');

            Route::get('passkeys/options', [PasskeyLoginController::class, 'options'])->middleware('throttle:20,1')->name('passkeys.login-options');
            Route::post('passkeys/login', [PasskeyLoginController::class, 'store'])->middleware('throttle:20,1')->name('passkeys.login');

            Route::get('forgot-password', [PasswordResetLinkController::class, 'create'])->name('password.request');
            Route::post('forgot-password', [PasswordResetLinkController::class, 'store'])
                ->middleware('throttle:6,1')
                ->name('password.email');

            Route::get('reset-password/{token}', [NewPasswordController::class, 'create'])->name('password.reset');
            Route::post('reset-password', [NewPasswordController::class, 'store'])
                ->middleware('throttle:6,1')
                ->name('password.store');
        });

        Route::middleware('auth')->group(function () {
            Route::post('logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');

            // Outside `verified` on purpose: someone who mistyped their new email must still be able to fix it.
            Route::put('profile', [ProfileController::class, 'update'])->middleware('throttle:6,1')->name('profile.update');

            Route::get('verify-email', EmailVerificationPromptController::class)->name('verification.notice');
            Route::get('verify-email/{id}/{hash}', VerifyEmailController::class)
                ->middleware(['signed', 'throttle:6,1'])
                ->name('verification.verify');
            Route::post('email/verification-notification', [EmailVerificationNotificationController::class, 'store'])
                ->middleware('throttle:6,1')
                ->name('verification.send');

            Route::get('confirm-password', [ConfirmablePasswordController::class, 'show'])->name('password.confirm');
            Route::post('confirm-password', [ConfirmablePasswordController::class, 'store'])->middleware('throttle:6,1');
        });

        // The race itself.
        Route::middleware(['auth', 'verified'])->group(function () {
            Route::get('competitions', [CompetitionController::class, 'index'])->name('competitions.index');
            Route::prefix('competitions/{competition}')->whereUuid('competition')->group(function () {
                Route::get('/', [CompetitionController::class, 'show'])->name('competitions.show');
                Route::post('register', [RegistrationController::class, 'store'])->name('competitions.register');
                Route::post('start', [RunController::class, 'store'])->name('competitions.start');
                Route::get('progress', ProgressController::class)->name('competitions.progress');
                Route::get('ranking', RankingController::class)->name('competitions.ranking');
            });

            Route::get('profile', [ProfileController::class, 'show'])->name('profile');
            Route::post('organizations/{organization}/switch', [OrganizationController::class, 'switch'])
                ->whereUuid('organization')
                ->name('organizations.switch');
            Route::get('run', [RunnerController::class, 'show'])->name('runner');
            Route::get('scan/{token}', [RunnerController::class, 'scan'])->name('scan.landing');

            Route::get('scans/{token}', [ScanController::class, 'preview'])->middleware('throttle:scan')->name('scans.preview');
            Route::post('scans', [ScanController::class, 'store'])->middleware('throttle:scan')->name('scans.store');
            Route::post('checkpoints/{checkpoint}/reveal-location', [ScanController::class, 'reveal'])
                ->whereUuid('checkpoint')
                ->name('checkpoints.reveal-location');
            Route::post('checkpoints/{checkpoint}/reveal-hint', [ScanController::class, 'revealHint'])
                ->whereUuid('checkpoint')
                ->name('checkpoints.reveal-hint');
        });

        // Two-factor and passkeys. Changing how an account is protected needs a fresh password confirmation, so a
        // borrowed session can not quietly switch it off or add the thief's own passkey.
        Route::middleware(['auth', 'verified', 'password.confirm'])->prefix('profile/security')->group(function () {
            Route::get('/', [SecurityController::class, 'show'])->name('security');

            Route::post('two-factor', [TwoFactorController::class, 'store'])->name('two-factor.store');
            Route::post('two-factor/confirm', [TwoFactorController::class, 'confirm'])->middleware('throttle:10,1')->name('two-factor.confirm');
            Route::post('two-factor/recovery-codes', [TwoFactorController::class, 'regenerateRecoveryCodes'])->name('two-factor.recovery-codes');
            Route::delete('two-factor', [TwoFactorController::class, 'destroy'])->name('two-factor.destroy');

            Route::post('passkeys/options', [PasskeyController::class, 'options'])->middleware('throttle:20,1')->name('passkeys.options');
            Route::post('passkeys', [PasskeyController::class, 'store'])->middleware('throttle:20,1')->name('passkeys.store');
            Route::put('passkeys/{passkey}', [PasskeyController::class, 'update'])->whereNumber('passkey')->name('passkeys.update');
            Route::delete('passkeys/{passkey}', [PasskeyController::class, 'destroy'])->whereNumber('passkey')->name('passkeys.destroy');
        });

        // Organizer tools. Password re-confirmation is required for everything administrative.
        Route::middleware(['auth', 'verified', 'organizer', 'password.confirm'])->group(function () {
            Route::put('competitions/{competition}/status', [StatusController::class, 'update'])
                ->whereUuid('competition')
                ->name('competitions.status');

            Route::prefix('administration')->name('administration.')->group(function () {
                Route::get('competitions', [AdminCompetitionController::class, 'index'])->name('competitions.index');
                Route::get('competitions/create', [AdminCompetitionController::class, 'create'])->name('competitions.create');
                Route::post('competitions', [AdminCompetitionController::class, 'store'])->name('competitions.store');

                Route::prefix('competitions/{competition}')->whereUuid('competition')->group(function () {
                    Route::get('edit', [AdminCompetitionController::class, 'edit'])->name('competitions.edit');
                    Route::put('/', [AdminCompetitionController::class, 'update'])->name('competitions.update');
                    Route::post('copy', [AdminCompetitionController::class, 'copy'])->name('competitions.copy');
                    Route::delete('/', [AdminCompetitionController::class, 'destroy'])->name('competitions.destroy');
                    Route::put('guest-join', [AdminGuestJoinController::class, 'update'])->name('competitions.guest-join');
                    Route::get('qr-sheet', [QrSheetController::class, 'show'])->name('competitions.qr-sheet');
                    Route::get('race-control', [RaceControlController::class, 'show'])->name('competitions.race-control');
                    Route::post('competitors', [CompetitorController::class, 'store'])->name('competitors.store');
                    Route::delete('competitors/{user}', [CompetitorController::class, 'destroy'])->whereUuid('user')->name('competitors.destroy');
                });

                // Race control: corrections to a single runner's run (each needs a reason and is audited).
                Route::prefix('runs/{run}')->whereUuid('run')->name('runs.')->group(function () {
                    Route::post('scans', [RunCorrectionController::class, 'addScan'])->name('scans.store');
                    Route::delete('scans/{scan}', [RunCorrectionController::class, 'removeScan'])->whereUuid('scan')->scopeBindings()->name('scans.destroy');
                    Route::post('finish', [RunCorrectionController::class, 'finish'])->name('finish');
                    Route::post('disqualify', [RunCorrectionController::class, 'disqualify'])->name('disqualify');
                    Route::delete('disqualify', [RunCorrectionController::class, 'reinstate'])->name('reinstate');
                    Route::post('reset-device', [RunCorrectionController::class, 'resetDevice'])->name('reset-device');
                });

                // The organization's own settings: its administrators only (the request also needs a multi-tenant site).
                Route::middleware('administrator')->group(function () {
                    Route::get('organization', [OrganizationSettingsController::class, 'edit'])->name('organization.edit');
                    Route::put('organization', [OrganizationSettingsController::class, 'update'])->name('organization.update');
                });

                Route::get('users/search', UserSearchController::class)->name('users.search');
                Route::post('login-cards', [LoginCardController::class, 'store'])->name('login-cards.store');
                Route::get('users', [UserController::class, 'index'])->name('users.index');
                Route::get('users/create', [UserController::class, 'create'])->name('users.create');
                Route::post('users', [UserController::class, 'store'])->name('users.store');
                Route::get('users/{user}/edit', [UserController::class, 'edit'])->whereUuid('user')->name('users.edit');
                Route::put('users/{user}', [UserController::class, 'update'])->whereUuid('user')->name('users.update');
                Route::delete('users/{user}', [UserController::class, 'destroy'])->whereUuid('user')->name('users.destroy');
                Route::delete('users/{user}/membership', [UserController::class, 'removeMembership'])->whereUuid('user')->name('users.membership.destroy');
            });

            Route::post('users/{user}/login-tokens', [LoginTokenController::class, 'store'])
                ->whereUuid('user')
                ->name('users.login-tokens.store');
            Route::delete('users/{user}/login-tokens', [LoginTokenController::class, 'destroy'])
                ->whereUuid('user')
                ->name('users.login-tokens.destroy');
        });
    });

// The service worker and manifest are built into /build, but must be served from the site root: a worker can only
// control pages at or below its own URL, and the app lives under /bg and /en.
Route::get('/sw.js', fn () => response()->file(public_path('build/sw.js'), [
    'Content-Type' => 'application/javascript',
    'Service-Worker-Allowed' => '/',
    'Cache-Control' => 'no-cache, max-age=0', // the browser must always check for a new worker
]))->name('service-worker');

Route::get('/manifest.webmanifest', fn () => response()->file(public_path('build/manifest.webmanifest'), [
    'Content-Type' => 'application/manifest+json',
    'Cache-Control' => 'no-cache',
]))->name('manifest');

Route::fallback(fn () => redirect()->route('home', ['locale' => config('app.locale')]));
