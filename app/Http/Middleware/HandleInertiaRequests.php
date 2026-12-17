<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Enums\Locale;
use App\Http\Resources\UserResource;
use App\Models\Group;
use App\Models\LearningProgress;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * Translation domain files under `lang/{locale}/ui/`.
     *
     * @var list<string>
     */
    public const array UI_TRANSLATION_DOMAINS = [
        'common',
        'welcome',
        'auth',
        'settings',
        'dashboard',
        'learning',
        'quiz',
        'custom_quiz',
    ];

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
        $user = $request->user();

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $user instanceof User ? UserResource::make($user) : null,
            ],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }

    /**
     * Define the props that are shared once per session visit.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function shareOnce(Request $request): array
    {
        $locale = app()->getLocale();

        return [
            ...parent::shareOnce($request),
            'locale' => Inertia::once(fn (): string => $locale)->as("locale:{$locale}"),
            'supportedLocales' => Inertia::once(fn (): array => Locale::values()),
            'defaultLocale' => Inertia::once(fn (): string => Locale::default()->value),
            'translations' => Inertia::once(fn (): array => $this->loadUiTranslations())
                ->as("translations:{$locale}"),
            'vocabularyPerGroup' => fn (): int => Group::VOCABULARY_PER_GROUP,
            'srsRules' => fn (): array => LearningProgress::srsRules(),
        ];
    }

    /**
     * Load all UI translation domains for the current locale.
     *
     * @return array<string, mixed>
     */
    private function loadUiTranslations(): array
    {
        $translations = [];

        foreach (self::UI_TRANSLATION_DOMAINS as $domain) {
            $translations[$domain] = trans("ui/{$domain}");
        }

        return $translations;
    }
}
