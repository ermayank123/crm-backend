<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CrmRecord;
use Illuminate\Http\Request;

class ReportsController extends Controller
{
    /**
     * Check report access according to user role.
     */
    private function authorizeReport(Request $request, string $tab): void
    {
        $user = $request->user();

        abort_unless(
            $user,
            401,
            'Unauthenticated.'
        );

        // Admin can access every report.
        if ($user->hasRole('admin')) {
            return;
        }

        $role = strtolower(
            $user->getRoleNames()->first() ?? ''
        );

        // Read report permissions from config/crm.php
        $allowedReports = config(
            "crm.reports.{$role}",
            []
        );

        abort_unless(
            in_array($tab, $allowedReports, true),
            403,
            'You do not have permission to access this report.'
        );

        // Non-admin users must have a valid assigned industry.
        $industry = strtolower(
            $user->industry ?? ''
        );

        abort_unless(
            in_array($industry, ['it', 'auto', 'mfg'], true),
            403,
            'Your account does not have a valid assigned industry.'
        );
    }

    /**
     * Get records according to user's assigned industry.
     *
     * Admin can select any industry.
     * Non-admin users can only access their assigned industry
     * and common "all" records.
     */
    private function records(Request $request)
    {
        $user = $request->user();

        $query = CrmRecord::query();

        // Admin can access all industries.
        if ($user->hasRole('admin')) {

            $industry = strtolower(
                $request->query('industry', 'all')
            );

            if (!in_array(
                $industry,
                ['all', 'it', 'auto', 'mfg'],
                true
            )) {
                abort(422, 'Invalid industry filter.');
            }

            if ($industry !== 'all') {
                $query->whereIn('industry', [
                    $industry,
                    'all',
                ]);
            }

            return $query->latest()->get();
        }

        // Sales and Ops: assigned industry only.
        $industry = strtolower(
            $user->industry ?? ''
        );

        if (!in_array(
            $industry,
            ['it', 'auto', 'mfg'],
            true
        )) {
            abort(
                403,
                'Invalid assigned industry.'
            );
        }

        return $query
            ->whereIn('industry', [
                $industry,
                'all',
            ])
            ->latest()
            ->get();
    }

    /**
     * Count records by module.
     */
    private function count($records, string $module): int
    {
        return $records
            ->where('module_key', $module)
            ->count();
    }

    /**
     * Calculate total amount by module.
     */
    private function total(
        $records,
        string $module,
        string $field = 'value'
    ): float {
        return (float) $records
            ->where('module_key', $module)
            ->sum(
                fn ($record) => (float) data_get(
                    $record->data,
                    $field,
                    0
                )
            );
    }

    /**
     * Create chart response.
     */
    private function chart(
        string $title,
        array $labels,
        array $series,
        int $span = 6
    ): array {
        return [
            'type' => 'bar',
            'span' => $span,
            'title' => $title,
            'labels' => $labels,
            'series' => $series,
        ];
    }

    /**
     * Main report endpoint.
     */
    public function show(Request $request, string $tab)
    {
        abort_unless(
            in_array($tab, [
                'sales',
                'inventory',
                'production',
                'finance',
            ], true),
            404,
            'Report not found.'
        );

        // Check role permission.
        $this->authorizeReport($request, $tab);

        // Get industry-filtered records.
        $records = $this->records($request);

        $months = [
            'Jan',
            'Feb',
            'Mar',
            'Apr',
            'May',
            'Jun',
        ];

        $sales = [
            $this->total($records, 'quotations'),
            $this->total($records, 'orders'),
            $this->total($records, 'invoices'),
        ];

        $data = match ($tab) {

            /*
            |--------------------------------------------------------------------------
            | SALES REPORT
            |--------------------------------------------------------------------------
            */

            'sales' => [

                [
                    'type' => 'hbar',
                    'span' => 6,
                    'title' => 'Sales Overview',
                    'items' => [
                        [
                            'label' => 'Quotation Value',
                            'value' => $sales[0],
                        ],
                        [
                            'label' => 'Order Value',
                            'value' => $sales[1],
                        ],
                        [
                            'label' => 'Invoice Value',
                            'value' => $sales[2],
                        ],
                    ],
                ],

                [
                    'type' => 'donut',
                    'span' => 6,
                    'title' => 'Sales Pipeline',
                    'center' => [
                        'value' => number_format(
                            $this->count($records, 'opportunities')
                        ),
                        'label' => 'Opportunities',
                    ],
                    'items' => [
                        [
                            'label' => 'Leads',
                            'value' => $this->count($records, 'leads'),
                        ],
                        [
                            'label' => 'Opportunities',
                            'value' => $this->count($records, 'opportunities'),
                        ],
                        [
                            'label' => 'Orders',
                            'value' => $this->count($records, 'orders'),
                        ],
                    ],
                ],

                $this->chart(
                    'Monthly Sales',
                    $months,
                    [
                        [
                            'name' => 'Orders',
                            'color' => 'c1',
                            'values' => array_fill(
                                0,
                                6,
                                $this->count($records, 'orders')
                            ),
                        ],
                    ],
                    12
                ),
            ],

            /*
            |--------------------------------------------------------------------------
            | INVENTORY REPORT
            |--------------------------------------------------------------------------
            */

            'inventory' => [

                [
                    'type' => 'donut',
                    'span' => 6,
                    'title' => 'Inventory Overview',
                    'center' => [
                        'value' => number_format(
                            $this->count($records, 'stock')
                        ),
                        'label' => 'Stock Records',
                    ],
                    'items' => [
                        [
                            'label' => 'Products',
                            'value' => $this->count($records, 'products'),
                        ],
                        [
                            'label' => 'Stock',
                            'value' => $this->count($records, 'stock'),
                        ],
                        [
                            'label' => 'Suppliers',
                            'value' => $this->count($records, 'suppliers'),
                        ],
                    ],
                ],

                [
                    'type' => 'hbar',
                    'span' => 6,
                    'title' => 'Procurement Overview',
                    'items' => [
                        [
                            'label' => 'Suppliers',
                            'value' => $this->count($records, 'suppliers'),
                        ],
                        [
                            'label' => 'Purchase Orders',
                            'value' => $this->count($records, 'purchase-orders'),
                        ],
                        [
                            'label' => 'Products',
                            'value' => $this->count($records, 'products'),
                        ],
                    ],
                ],
            ],

            /*
            |--------------------------------------------------------------------------
            | PRODUCTION REPORT
            |--------------------------------------------------------------------------
            */

            'production' => [

                [
                    'type' => 'gauge',
                    'span' => 4,
                    'title' => 'Production Overview',
                    'value' => $this->count($records, 'work-orders') > 0
                        ? 50
                        : 0,
                    'label' => 'Work Orders',
                    'stats' => [
                        [
                            'label' => 'Work Orders',
                            'value' => $this->count($records, 'work-orders'),
                        ],
                        [
                            'label' => 'Inspections',
                            'value' => $this->count($records, 'inspections'),
                        ],
                        [
                            'label' => 'NCR',
                            'value' => $this->count($records, 'ncr'),
                        ],
                    ],
                ],

                $this->chart(
                    'Work Orders',
                    $months,
                    [
                        [
                            'name' => 'Work Orders',
                            'color' => 'c1',
                            'values' => array_fill(
                                0,
                                6,
                                $this->count($records, 'work-orders')
                            ),
                        ],
                    ],
                    8
                ),

                [
                    'type' => 'hbar',
                    'span' => 12,
                    'title' => 'Quality Overview',
                    'items' => [
                        [
                            'label' => 'Inspections',
                            'value' => $this->count($records, 'inspections'),
                        ],
                        [
                            'label' => 'Non Conformance',
                            'value' => $this->count($records, 'ncr'),
                        ],
                    ],
                ],
            ],

            /*
            |--------------------------------------------------------------------------
            | FINANCE REPORT
            |--------------------------------------------------------------------------
            */

            'finance' => [

                [
                    'type' => 'hbar',
                    'span' => 6,
                    'title' => 'Financial Summary',
                    'items' => [
                        [
                            'label' => 'Quotations',
                            'value' => $sales[0],
                        ],
                        [
                            'label' => 'Orders',
                            'value' => $sales[1],
                        ],
                        [
                            'label' => 'Invoices',
                            'value' => $sales[2],
                        ],
                    ],
                ],

                [
                    'type' => 'donut',
                    'span' => 6,
                    'title' => 'Finance Records',
                    'center' => [
                        'value' => number_format(
                            $this->count($records, 'invoices')
                        ),
                        'label' => 'Invoices',
                    ],
                    'items' => [
                        [
                            'label' => 'Invoices',
                            'value' => $this->count($records, 'invoices'),
                        ],
                        [
                            'label' => 'Orders',
                            'value' => $this->count($records, 'orders'),
                        ],
                        [
                            'label' => 'Quotations',
                            'value' => $this->count($records, 'quotations'),
                        ],
                    ],
                ],
            ],
        };

        return response()->json([
            'data' => $data,
        ]);
    }
}
