<?php

namespace App\Http\Controllers;

use App\Services\NotificationInbox;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** A person's own notifications, whatever their role. */
class NotificationController extends Controller
{
    private const PER_PAGE = 20;

    public function __construct(private readonly NotificationInbox $inbox) {}

    public function index(Request $request): Response
    {
        return Inertia::render('Notifications/Index', [
            'list' => $this->inbox->for($request->user())->paginate(self::PER_PAGE)->through($this->inbox->present(...)),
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

    public function readAll(Request $request): RedirectResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return back();
    }
}
