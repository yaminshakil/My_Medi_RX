<?php

namespace App\Http\Middleware;

use App\Models\Announcement;
use App\Models\Menu;
use App\Services\Admin\AnnouncementDelivery;
use App\Services\Admin\Staff;
use App\Services\BanglaText;
use App\Services\TranslationService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Middleware;
use Tighten\Ziggy\Ziggy;
use Tymon\JWTAuth\Facades\JWTAuth;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that is loaded on the first page visit.
     *
     * @var string
     */
    protected $rootView = 'app';

    protected $menus = '';

    /**
     * Determine the current asset version.
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        [$message, $author] = str(Inspiring::quotes()->random())->explode('-');

        $user = $request->user();
        $jwtToken = null;

        if ($user) {
            // Generate a valid JWT token for the currently logged-in user session
            $jwtToken = JWTAuth::fromUser($user);
        }

        if (Auth::check()) {
            app(AnnouncementDelivery::class)->sendDueAfterResponse();
            $userRoles = auth()->user()->roles->pluck('id');

            $this->menus = Menu::whereHas('roles', function ($query) use ($userRoles) {
                $query->whereIn('roles.id', $userRoles);
            })->where('parent_id', '=', null)->orderBy('order_by', 'ASC')->get()->map(function ($format) {
                return [
                    'id'          => $format->id,
                    'title'       => $format->translated_name,
                    'href'        => $format->slug,
                    'order_by'    => $format->order_by,
                    'menu_method' => $format->menu_method,
                    'icon'        => $format->menu_icon,
                    'submenu'     => $format->getChildMenus(),
                    'roles'       => $format->roles,
                ];
            });

            $this->menus = $this->menus->concat(Staff::menus(auth()->user())
                ->reject(fn (Menu $menu): bool => $this->menus->contains('href', $menu->slug))
                ->map(fn (Menu $menu): array => [
                    'id'          => $menu->id,
                    'title'       => $menu->translated_name,
                    'href'        => $menu->slug,
                    'order_by'    => $menu->order_by,
                    'menu_method' => $menu->menu_method,
                    'icon'        => $menu->menu_icon,
                    'submenu'     => [],
                    'roles'       => [],
                ]))->values();
        }

        return [
            ...parent::share($request),
            'locale'       => app()->getLocale(),
            'translations' => app(
                TranslationService::class
            )->all(),
            'languages' => collect(config('languages.supported'))->map(fn ($name, $code) => [
                'code' => $code,
                'name' => $name,
            ])->values()->all(),
            'name'  => config('app.name'),
            'quote' => ['message' => trim($message), 'author' => trim($author)],
            'auth'  => [
                'user'        => $request->user(),
                'permissions' => fn () => $request->user()?->getAllPermissions()->pluck('name') ?? [],
                'jwt_token'   => $jwtToken,
            ],
            'ziggy' => fn (): array => [
                ...(new Ziggy)->toArray(),
                'location' => $request->url(),
            ],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
            'flash'       => [
                'message' => [
                    'success' => $request->session()->get('success'),
                    'error'   => $request->session()->get('error'),
                ],
            ],
            'menus'         => $this->menus,
            'banners'       => fn () => $request->user() ? Announcement::bannersFor($request->user()) : [],
            'notifications' => fn () => [
                'unread_count' => Auth::check()
                    ? Auth::user()->unreadNotifications()->count()
                    : 0,

                'items' => Auth::check()
                    ? Auth::user()
                        ->unreadNotifications()
                        ->latest()
                        ->take(10)
                        ->get()
                        ->map(fn ($notification) => [
                            'id'         => $notification->id,
                            'title'      => BanglaText::notification($notification->data['title'] ?? BanglaText::choose('Notification', 'নোটিফিকেশন')),
                            'message'    => BanglaText::notification($notification->data['message'] ?? ''),
                            'url'        => $notification->data['url'] ?? $notification->data['actionRoute'] ?? null,
                            'created_at' => $notification->created_at,
                        ])
                    : [],
            ],
        ];
    }
}
