<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CrmRecord;
use App\Models\CrmActivity;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ResourceController extends Controller
{
    /**
     * Get authenticated user's role.
     */
    private function userRole(Request $request): string
    {
        return strtolower(
            $request->user()->getRoleNames()->first() ?? ''
        );
    }

    /**
     * Get and validate assigned industry.
     */
    private function userIndustry(Request $request): string
    {
        $industry = strtolower(
            $request->user()->industry ?? ''
        );

        if (!in_array($industry, ['it', 'auto', 'mfg'], true)) {
            abort(
                403,
                'Your account does not have a valid assigned industry.'
            );
        }

        return $industry;
    }

    /**
     * Check module access according to role and industry.
     */
    private function authorizeModule(
        Request $request,
        string $module
    ): void {
        $user = $request->user();

        if (!$user) {
            abort(401, 'Unauthenticated.');
        }

        $groups = config('crm.modules', []);

        if (!isset($groups[$module])) {
            abort(404, 'CRM module not found.');
        }

        // Admin can access every configured module.
        if ($user->hasRole('admin')) {
            return;
        }

        $role = $this->userRole($request);

        // Sales: Sales-related modules only.
        if ($role === 'sales') {
            $allowed = config('crm.roles.sales', []);

            if (!in_array($groups[$module], $allowed, true)) {
                abort(
                    403,
                    'Sales role cannot access this module.'
                );
            }

            $this->userIndustry($request);

            return;
        }

        // Ops: Industry-specific operational modules only.
        if ($role === 'ops') {
            $industry = $this->userIndustry($request);

            $allowedModules = config(
                "crm.industry_modules.{$industry}",
                []
            );

            if (!in_array($module, $allowedModules, true)) {
                abort(
                    403,
                    'Ops role cannot access this module for your industry.'
                );
            }

            return;
        }

        abort(403, 'You do not have permission to access this module.');
    }

    /**
     * Save activity history.
     */
    private function logActivity(
        Request $request,
        string $module,
        int $recordId,
        string $type,
        string $description
    ): void {
        CrmActivity::create([
            'module_key' => $module,
            'record_id' => $recordId,
            'user_id' => $request->user()->id,
            'type' => $type,
            'description' => $description,
            'activity_at' => now(),
        ]);
    }

    /**
     * Apply industry filter.
     */
    private function applyIndustryScope(
        Request $request,
        $query,
        bool $includeShared = true
    ) {
        // Admin can filter any industry.
        if ($request->user()->hasRole('admin')) {
            if ($request->filled('industry')) {
                $industry = strtolower($request->industry);

                if (!in_array(
                    $industry,
                    ['all', 'it', 'auto', 'mfg'],
                    true
                )) {
                    throw ValidationException::withMessages([
                        'industry' => ['Invalid industry.'],
                    ]);
                }

                if ($industry === 'all') {
                    return $query;
                }

                return $query->whereIn('industry', [
                    $industry,
                    'all',
                ]);
            }

            return $query;
        }

        // Non-admin always uses assigned industry.
        // Request query parameters cannot override it.
        $industry = $this->userIndustry($request);

        $industries = $includeShared
            ? [$industry, 'all']
            : [$industry];

        return $query->whereIn('industry', $industries);
    }

    /**
     * Get all module records.
     */
    public function index(Request $request, string $module)
    {
        $this->authorizeModule($request, $module);

        $query = CrmRecord::where('module_key', $module);

        $query = $this->applyIndustryScope(
            $request,
            $query,
            true
        );

        $records = $query->latest()->get()->map(function ($record) {
            return array_merge(
                $record->data ?? [],
                [
                    'id' => $record->id,
                    'industry' => $record->industry,
                ]
            );
        });

        return response()->json([
            'data' => $records,
        ]);
    }

    /**
     * Create a new module record.
     */
    public function store(Request $request, string $module)
    {
        $this->authorizeModule($request, $module);

        $payload = $request->except([
            'id',
            'created_at',
            'updated_at',
        ]);

        if ($request->user()->hasRole('admin')) {
            $industry = strtolower(
                $payload['industry'] ?? 'all'
            );

            if (!in_array(
                $industry,
                ['all', 'it', 'auto', 'mfg'],
                true
            )) {
                throw ValidationException::withMessages([
                    'industry' => ['Invalid industry.'],
                ]);
            }
        } else {
            // Non-admin cannot create records for another industry.
            $industry = $this->userIndustry($request);
        }

        $payload['industry'] = $industry;

        $record = DB::transaction(function () use (
            $request,
            $module,
            $industry,
            $payload
        ) {
            $record = CrmRecord::create([
                'module_key' => $module,
                'industry' => $industry,
                'data' => $payload,
                'created_by' => $request->user()->id,
            ]);

            $this->logActivity(
                $request,
                $module,
                $record->id,
                'created',
                ucfirst(str_replace('-', ' ', $module))
                    . ' created successfully.'
            );

            return $record;
        });

        return response()->json([
            'data' => array_merge(
                $record->data ?? [],
                [
                    'id' => $record->id,
                    'industry' => $record->industry,
                ]
            ),
        ], 201);
    }

    /**
     * Show a single module record.
     */
    public function show(
        Request $request,
        string $module,
        string $id
    ) {
        $this->authorizeModule($request, $module);

        $record = $this->findRecord(
            $request,
            $module,
            $id,
            true
        );

        return response()->json([
            'data' => array_merge(
                $record->data ?? [],
                [
                    'id' => $record->id,
                    'industry' => $record->industry,
                ]
            ),
        ]);
    }

    /**
     * Update an existing module record.
     */
    public function update(
        Request $request,
        string $module,
        string $id
    ) {
        $this->authorizeModule($request, $module);

        // Non-admin can edit only their assigned industry's records.
        // Shared "all" records are read-only for non-admin users.
        $record = $this->findRecord(
            $request,
            $module,
            $id,
            false
        );

        $payload = array_merge(
            $record->data ?? [],
            $request->except([
                'id',
                'created_at',
                'updated_at',
                'industry',
            ])
        );

        // Preserve original industry.
        $industry = $record->industry;

        $payload['industry'] = $industry;

        DB::transaction(function () use (
            $request,
            $record,
            $module,
            $payload,
            $industry
        ) {
            $record->update([
                'data' => $payload,
                'industry' => $industry,
            ]);

            $this->logActivity(
                $request,
                $module,
                $record->id,
                'updated',
                ucfirst(str_replace('-', ' ', $module))
                    . ' updated successfully.'
            );
        });

        $record->refresh();

        return response()->json([
            'data' => array_merge(
                $record->data ?? [],
                [
                    'id' => $record->id,
                    'industry' => $record->industry,
                ]
            ),
        ]);
    }

    /**
     * Delete a module record.
     * Only Admin can delete.
     */
    public function destroy(
        Request $request,
        string $module,
        string $id
    ) {
        $this->authorizeModule($request, $module);

        if (!$request->user()->hasRole('admin')) {
            abort(403, 'Only Admin can delete records.');
        }

        $record = $this->findRecord(
            $request,
            $module,
            $id,
            false
        );

        DB::transaction(function () use (
            $request,
            $record,
            $module
        ) {
            $this->logActivity(
                $request,
                $module,
                $record->id,
                'deleted',
                ucfirst(str_replace('-', ' ', $module))
                    . ' deleted successfully.'
            );

            $record->delete();
        });

        return response()->json([
            'message' => 'Record deleted successfully.',
        ]);
    }

    /**
     * Find record with role-based industry restriction.
     */
    private function findRecord(
        Request $request,
        string $module,
        string $id,
        bool $includeShared = false
    ): CrmRecord {
        $query = CrmRecord::where('module_key', $module);

        $query = $this->applyIndustryScope(
            $request,
            $query,
            $includeShared
        );

        return $query->findOrFail($id);
    }
}
