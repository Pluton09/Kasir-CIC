<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Tenant;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class TenantController extends Controller
{
    public function index(): View
    {
        $tenants = Tenant::query()
            ->withCount(['categories', 'menus'])
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        return view('tenants.index', [
            'tenants' => $tenants,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', 'unique:tenants,name'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'margin_percent' => ['nullable', 'integer', 'min:0', 'max:100'],
        ], $this->messages());

        DB::transaction(function () use ($data) {
            $tenant = Tenant::create([
                'name' => $data['name'],
                'sort_order' => $data['sort_order'] ?? ((int) Tenant::max('sort_order') + 1),
                'margin_percent' => $data['margin_percent'] ?? 25,
                'is_active' => true,
            ]);

            AuditLogger::log(
                AuditLog::ACTION_TENANT_CREATE,
                'Tenant "'.$tenant->name.'" ditambahkan.',
                $tenant,
            );
        });

        return back()->with('success', 'Tenant "'.$data['name'].'" ditambahkan.');
    }

    public function update(Request $request, Tenant $tenant): RedirectResponse
    {
        $data = $request->validate([
            'name' => [
                'required',
                'string',
                'max:100',
                Rule::unique('tenants', 'name')->ignore($tenant->id),
            ],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'margin_percent' => ['nullable', 'integer', 'min:0', 'max:100'],
        ], $this->messages());

        $newSortOrder = $data['sort_order'] ?? $tenant->sort_order;
        $newMargin = $data['margin_percent'] ?? $tenant->margin_percent;

        $changes = [];

        if ($tenant->name !== $data['name']) {
            $changes['name'] = ['old' => $tenant->name, 'new' => $data['name']];
        }

        if ($tenant->sort_order !== $newSortOrder) {
            $changes['sort_order'] = ['old' => $tenant->sort_order, 'new' => $newSortOrder];
        }

        if ($tenant->margin_percent !== $newMargin) {
            $changes['margin_percent'] = ['old' => $tenant->margin_percent, 'new' => $newMargin];
        }

        DB::transaction(function () use ($tenant, $data, $newSortOrder, $newMargin, $changes) {
            $tenant->update([
                'name' => $data['name'],
                'sort_order' => $newSortOrder,
                'margin_percent' => $newMargin,
            ]);

            if ($changes !== []) {
                AuditLogger::log(
                    AuditLog::ACTION_TENANT_UPDATE,
                    'Tenant "'.$tenant->name.'" diperbarui.',
                    $tenant,
                    $changes,
                );
            }
        });

        return back()->with('success', 'Tenant "'.$data['name'].'" disimpan.');
    }

    public function toggle(Tenant $tenant): RedirectResponse
    {
        $wasActive = $tenant->is_active;

        DB::transaction(function () use ($tenant, $wasActive) {
            $tenant->update(['is_active' => ! $wasActive]);

            $status = $tenant->is_active ? 'diaktifkan' : 'dinonaktifkan';

            AuditLogger::log(
                AuditLog::ACTION_TENANT_STATUS,
                'Tenant "'.$tenant->name.'" '.$status.'.',
                $tenant,
                ['is_active' => ['old' => $wasActive, 'new' => $tenant->is_active]],
            );
        });

        $status = $tenant->is_active ? 'diaktifkan' : 'dinonaktifkan';

        return back()->with('success', 'Tenant "'.$tenant->name.'" '.$status.'.');
    }

    /**
     * @return array<string, string>
     */
    private function messages(): array
    {
        return [
            'name.required' => 'Nama tenant wajib diisi.',
            'name.string' => 'Nama tenant harus berupa teks.',
            'name.max' => 'Nama tenant maksimal 100 karakter.',
            'name.unique' => 'Nama tenant sudah dipakai.',
            'sort_order.integer' => 'Urutan tenant harus berupa angka bulat.',
            'sort_order.min' => 'Urutan tenant minimal 0.',
            'sort_order.max' => 'Urutan tenant maksimal 9999.',
            'margin_percent.integer' => 'Margin tenant harus berupa angka bulat.',
            'margin_percent.min' => 'Margin tenant minimal 0%.',
            'margin_percent.max' => 'Margin tenant maksimal 100%.',
        ];
    }
}
