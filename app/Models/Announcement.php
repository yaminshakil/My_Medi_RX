<?php

namespace App\Models;

use Database\Factories\AnnouncementFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/** A notice from the administrators: a banner on the site, a notification, or both. */
class Announcement extends Model
{
    /** @use HasFactory<AnnouncementFactory> */
    use HasFactory;

    use SoftDeletes;

    public const LEVELS = ['info', 'success', 'warning', 'critical'];

    /** Audience => the role that belongs to it. */
    public const AUDIENCES = ['all' => null, 'patients' => 'Patient', 'doctors' => 'Doctor', 'hospitals' => 'Hospital', 'pharmacies' => 'Pharmacy'];

    protected $fillable = [
        'title', 'title_bn', 'body', 'body_bn', 'level', 'audience', 'link',
        'show_banner', 'send_notification', 'is_draft', 'starts_at', 'ends_at', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'show_banner'       => 'boolean',
            'send_notification' => 'boolean',
            'is_draft'          => 'boolean',
            'starts_at'         => 'datetime',
            'ends_at'           => 'datetime',
            'notified_at'       => 'datetime',
        ];
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    /** Published, started and not yet over. */
    public function scopeCurrent(Builder $query): void
    {
        $query->where('is_draft', false)
            ->where('starts_at', '<=', now())
            ->where(fn (Builder $query) => $query->whereNull('ends_at')->orWhere('ends_at', '>', now()));
    }

    public function scopeFor(Builder $query, User $user): void
    {
        $roles = $user->roles->pluck('name');
        $audiences = collect(self::AUDIENCES)->filter(fn (?string $role): bool => $role === null || $roles->contains($role))->keys();

        // Administrators see every banner, so they can check what they published.
        $query->when(! $roles->contains('Admin'), fn (Builder $query) => $query->whereIn('audience', $audiences));
    }

    public function status(): string
    {
        return match (true) {
            $this->is_draft               => 'draft',
            $this->starts_at?->isFuture() => 'scheduled',
            $this->ends_at?->isPast()     => 'ended',
            default                       => 'published',
        };
    }

    /**
     * @return array<string, mixed>
     */
    public function inLanguage(string $locale): array
    {
        return [
            'id'        => $this->id,
            'title'     => $locale === 'bn' && filled($this->title_bn) ? $this->title_bn : $this->title,
            'body'      => $locale === 'bn' && filled($this->body_bn) ? $this->body_bn : $this->body,
            'level'     => $this->level,
            'link'      => $this->link,
            'starts_at' => $this->starts_at?->toIso8601String(),
            'ends_at'   => $this->ends_at?->toIso8601String(),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function bannersFor(User $user): array
    {
        return self::query()->current()->for($user)->where('show_banner', true)
            ->latest('starts_at')->limit(3)->get()
            ->map(fn (self $announcement): array => $announcement->inLanguage(app()->getLocale()))
            ->all();
    }
}
