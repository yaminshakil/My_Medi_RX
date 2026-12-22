<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Admin\AuditTrail;
use App\Services\Admin\SiteMaintenance;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class MaintenanceController extends Controller
{
    public function __construct(private readonly SiteMaintenance $maintenance) {}

    public function show(): Response
    {
        return Inertia::render('Admin/Maintenance', ['status' => $this->maintenance->status()]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'on'         => ['required', 'boolean'],
            'message'    => ['nullable', 'string', 'max:500'],
            'message_bn' => ['nullable', 'string', 'max:500'],
            'until'      => ['nullable', 'date', 'after:now'],
        ], ['until.after' => 'Choose a time that is still to come.']);

        $this->maintenance->save($data);

        $text = $data['on'] ? 'Maintenance mode turned on' : 'Maintenance mode turned off';
        AuditTrail::describe($text);
        AuditTrail::record('server', 'Maintenance mode', $text, $request->user(), level: $data['on'] ? 'warning' : 'info');

        return back()->with('success', $data['on'] ? 'The site is closed to everyone except staff.' : 'The site is open again.');
    }
}
