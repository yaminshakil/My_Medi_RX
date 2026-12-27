<?php

namespace App\Http\Controllers;

use App\Services\NotificationDetails;
use App\Services\NotificationInbox;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Inertia\Inertia;
use Inertia\Response;

/** A person's own notifications, whatever their role. */
class NotificationController extends Controller
{
    private const PER_PAGE = 20;

    public function __construct(private readonly NotificationInbox $inbox) {}

    public function index(Request $request, NotificationDetails $details): Response
    {
        $user = $request->user();
        $show = in_array($request->query('show'), ['unread', 'read'], true) ? $request->query('show') : 'all';

        $list = $this->inbox->for($user)
            ->when($show === 'unread', fn (Builder $query) => $query->whereNull('read_at'))
            ->when($show === 'read', fn (Builder $query) => $query->whereNotNull('read_at'))
            ->paginate(self::PER_PAGE)->withQueryString();
        $found = $details->for($user, $list->getCollection());

        return Inertia::render('Notifications/Index', [
            'show'  => $show,
            'total' => $this->inbox->for($user)->count(),
            'list'  => $list->through(fn (DatabaseNotification $notification): array => [
                ...$this->inbox->present($notification),
                'details' => $found[$notification->id] ?? [],
            ]),
        ]);
    }

    /** The open page asks for this now and then, so new ones appear without a refresh. */
    public function recent(Request $request): JsonResponse
    {
        return response()->json($this->inbox->summary($request->user()));
    }

    public function read(Request $request, string $notification): RedirectResponse
    {
        $request->user()->notifications()->findOrFail($notification)->markAsRead();

        return back();
    }

    public function unread(Request $request, string $notification): RedirectResponse
    {
        $request->user()->notifications()->findOrFail($notification)->markAsUnread();

        return back();
    }

    public function readAll(Request $request): RedirectResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return back();
    }
}
