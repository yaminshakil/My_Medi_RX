<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Announcement;
use App\Services\Admin\AnnouncementDelivery;
use App\Services\Admin\AuditTrail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Banners on the site and notifications to a group of users, now or at a set time.
 */
class AnnouncementController extends Controller
{
    public function __construct(private readonly AnnouncementDelivery $delivery) {}

    public function index(): Response
    {
        return Inertia::render('Admin/Announcements/Index', [
            'announcements' => Announcement::query()->with('author:id,name')->latest('id')->paginate(15)
                ->through(fn (Announcement $announcement): array => [
                    ...$announcement->only(['id', 'title', 'title_bn', 'body', 'body_bn', 'level', 'audience', 'link', 'show_banner', 'send_notification', 'is_draft', 'notified_count']),
                    'status'      => $announcement->status(),
                    'starts_at'   => $announcement->starts_at?->toIso8601String(),
                    'ends_at'     => $announcement->ends_at?->toIso8601String(),
                    'notified_at' => $announcement->notified_at?->toIso8601String(),
                    'author'      => $announcement->author?->name,
                ]),
            'recipients' => fn (): array => collect(Announcement::AUDIENCES)->map(fn (?string $role, string $audience): int => $this->delivery->recipients($audience)->count())->all(),
            'levels'     => Announcement::LEVELS,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $announcement = Announcement::query()->create([...$this->validated($request), 'created_by' => $request->user()->id]);

        return $this->published($announcement);
    }

    public function update(Request $request, Announcement $announcement): RedirectResponse
    {
        $data = $this->validated($request);

        // People have already received it, so only the banner can still change.
        if ($announcement->notified_at !== null && ($data['is_draft'] || $data['audience'] !== $announcement->audience)) {
            return back()->withErrors(['audience' => 'This notification was already sent, so the group cannot change and it cannot be a draft again.']);
        }

        $announcement->update($data);

        return $this->published($announcement);
    }

    public function destroy(Announcement $announcement): RedirectResponse
    {
        AuditTrail::describe("Announcement deleted: {$announcement->title}", $announcement);
        $announcement->delete();

        return back()->with('success', 'Announcement deleted.');
    }

    private function published(Announcement $announcement): RedirectResponse
    {
        AuditTrail::describe("Announcement saved: {$announcement->title} ({$announcement->status()}, {$announcement->audience})", $announcement);
        defer(fn () => rescue(fn () => $this->delivery->sendDue()));

        return back()->with('success', match ($announcement->status()) {
            'draft'     => 'Saved as a draft. Nobody sees it yet.',
            'scheduled' => 'Scheduled. It goes out at the chosen time.',
            default     => 'Published.',
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'title'    => ['required', 'string', 'max:150'],
            'title_bn' => ['nullable', 'string', 'max:150'],
            'body'     => ['required', 'string', 'max:2000'],
            'body_bn'  => ['nullable', 'string', 'max:2000'],
            'level'    => ['required', Rule::in(Announcement::LEVELS)],
            'audience' => ['required', Rule::in(array_keys(Announcement::AUDIENCES))],
            // Pages of this site only, so a notice can never send people somewhere else.
            'link'              => ['nullable', 'string', 'max:255', 'regex:#^/(?![/\\\\])#'],
            'show_banner'       => ['required', 'boolean'],
            'send_notification' => ['required', 'boolean', Rule::when(! $request->boolean('show_banner'), 'accepted')],
            'is_draft'          => ['required', 'boolean'],
            'starts_at'         => ['nullable', 'date'],
            'ends_at'           => ['nullable', 'date', 'after:now', Rule::when($request->filled('starts_at'), 'after:starts_at')],
        ], [
            'send_notification.accepted' => 'Choose a banner, a notification, or both.',
            'link.regex'                 => 'Start with "/", for example /patient/vaccinations.',
            'ends_at.after'              => 'The end must be later than now and later than the start.',
        ]);

        $data['starts_at'] ??= now();

        return $data;
    }
}
