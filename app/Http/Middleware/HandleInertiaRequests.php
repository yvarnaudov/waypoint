<?php

namespace App\Http\Middleware;

use App\Support\CurrentOrganization;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $organization = $request->user() ? app(CurrentOrganization::class)->get() : null;

        return [
            ...parent::share($request),
            'auth' => [
                'user' => $request->user() ? [
                    'id' => $request->user()->id,
                    'name' => $request->user()->name,
                    // The role in the organization being worked in; null before joining one.
                    'role' => $request->user()->role?->value,
                ] : null,
            ],
            // Only multi-tenant sites mention organizations at all.
            'tenancy' => CurrentOrganization::isMultiTenant() && $request->user() ? [
                'current' => $organization ? ['id' => $organization->id, 'name' => $organization->name] : null,
                'organizations' => $request->user()->organizations->sortBy('name')
                    ->map(fn ($o) => ['id' => $o->id, 'name' => $o->name])->values(),
            ] : null,
            'locale' => app()->getLocale(),
            'locales' => config('app.supported_locales'),
            // UI strings use their English text as the key (lang/{locale}.json); English needs no file.
            'translations' => fn () => $this->translations(),
            'flash' => [
                'message' => fn () => $request->session()->get('message'),
            ],
        ];
    }

    /** @return array<string, string> */
    private function translations(): array
    {
        $path = lang_path(app()->getLocale().'.json');

        return is_file($path) ? json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR) : [];
    }
}
