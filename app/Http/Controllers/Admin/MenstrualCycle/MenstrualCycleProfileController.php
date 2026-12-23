<?php

namespace App\Http\Controllers\Admin\MenstrualCycle;

use App\Http\Controllers\Controller;
use App\Models\MenstrualCycleProfile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class MenstrualCycleProfileController extends Controller
{
    public function index(Request $request): Response
    {
        $profiles = MenstrualCycleProfile::query()
            ->with('user:id,name,email')
            ->visibleTo($request->user())
            ->when($request->filled('search'), function ($query) use ($request) {
                $search = $request->string('search')->toString();

                $query->whereHas('user', function ($userQuery) use ($search) {
                    $userQuery->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%");
                });
            })
            ->latest()
            ->paginate(15)
            ->withQueryString();

        $profiles->getCollection()->transform(fn ($profile) => [
            'id'                => $profile->id,
            'user_id'           => $profile->user_id,
            'name'              => $profile->user?->name ?? 'Unknown user',
            'email'             => $profile->user?->email,
            'last_period_start' => $profile->last_period_start?->format('Y-m-d'),
            'cycle_length'      => $profile->cycle_length,
            'period_length'     => $profile->period_length,
            'is_active'         => $profile->is_active,
            'created_at'        => $profile->created_at?->format('Y-m-d'),
        ]);

        return Inertia::render('Admin/MenstrualCycle/Profiles/Index', [
            'profiles' => $profiles,
            'filters'  => $request->only('search'),
        ]);
    }

    public function edit(Request $request, MenstrualCycleProfile $profile): Response
    {
        $this->ensureVisible($request, $profile);
        $profile->load('user:id,name,email');

        return Inertia::render('Admin/MenstrualCycle/Profiles/Edit', [
            'profile' => [
                'id'                => $profile->id,
                'name'              => $profile->user?->name ?? 'Unknown user',
                'email'             => $profile->user?->email,
                'last_period_start' => $profile->last_period_start?->format('Y-m-d'),
                'cycle_length'      => $profile->cycle_length,
                'period_length'     => $profile->period_length,
                'is_active'         => $profile->is_active,
            ],
        ]);
    }

    public function update(Request $request, MenstrualCycleProfile $profile): RedirectResponse
    {
        $this->ensureVisible($request, $profile);

        $validated = $request->validate([
            'last_period_start' => [
                'nullable',
                'date_format:Y-m-d',
                'before_or_equal:today',
            ],
            'cycle_length'  => ['required', 'integer', 'between:21,45'],
            'period_length' => ['required', 'integer', 'between:1,10'],
            'is_active'     => ['required', 'boolean'],
        ]);

        $profile->update($validated);

        return redirect()
            ->route('admin.menstrual-cycle.profiles.index')
            ->with('success', 'Menstrual cycle profile updated successfully.');
    }

    private function ensureVisible(Request $request, MenstrualCycleProfile $profile): void
    {
        abort_unless(MenstrualCycleProfile::query()->whereKey($profile->id)->visibleTo($request->user())->exists(), 404);
    }

    public function destroy(Request $request, MenstrualCycleProfile $profile): RedirectResponse
    {
        $this->ensureVisible($request, $profile);
        $profile->delete();

        return redirect()
            ->route('admin.menstrual-cycle.profiles.index')
            ->with('success', 'Menstrual cycle profile deleted successfully.');
    }
}
