<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CrmRecord;
use App\Models\CrmActivity;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class DashboardController extends Controller
{
    /**
     * Validate selected industry.
     */
    private function validateIndustry(string $industry): string
    {
        $industry = strtolower($industry);

        abort_unless(
            in_array($industry, ['all', 'it', 'auto', 'mfg'], true),
            422,
            'Invalid industry.'
        );

        return $industry;
    }

    /**
     * Get records for selected industry.
     * Industry-specific dashboard includes common "all" records.
     */
    private function getRecords(string $industry)
    {
        return CrmRecord::query()
            ->when(
                $industry !== 'all',
                fn ($query) => $query->whereIn('industry', [
                    $industry,
                    'all',
                ])
            )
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
     * Convert currency string to numeric value.
     */
    private function numericAmount($value): float
    {
        if (is_numeric($value)) {
            return (float) $value;
        }

        return (float) str_replace(
            [',', '₹', ' '],
            '',
            (string) ($value ?? 0)
        );
    }

    /**
     * Sum a particular field from a module.
     */
    private function sum(
        $records,
        string $module,
        string $field = 'value'
    ): float {
        return (float) $records
            ->where('module_key', $module)
            ->sum(fn ($record) => $this->numericAmount(
                data_get($record->data, $field, 0)
            ));
    }

    /**
     * Format currency.
     */
    private function money(float $value): string
    {
        if ($value >= 10000000) {
            return '₹' . number_format($value / 10000000, 2) . 'Cr';
        }

        if ($value >= 100000) {
            return '₹' . number_format($value / 100000, 2) . 'L';
        }

        return '₹' . number_format($value);
    }

    /**
     * Calculate percentage growth.
     */
    private function growth(float $current, float $previous): float
    {
        if ($previous == 0) {
            return 0;
        }

        return round(
            (($current - $previous) / $previous) * 100,
            1
        );
    }

    /**
     * Get current or previous month records.
     */
    private function monthlyRecords(string $industry, Carbon $date)
    {
        return CrmRecord::query()
            ->when(
                $industry !== 'all',
                fn ($query) => $query->whereIn('industry', [
                    $industry,
                    'all',
                ])
            )
            ->whereBetween('created_at', [
                $date->copy()->startOfMonth(),
                $date->copy()->endOfMonth(),
            ])
            ->get();
    }

    /**
     * Calculate total invoice revenue.
     * Includes all invoice payment statuses.
     */
    private function totalInvoiceRevenue($records): float
    {
        return (float) $records
            ->where('module_key', 'invoices')
            ->sum(function ($record) {

                $amount =
                    data_get($record->data, 'total_amount')
                    ?? data_get($record->data, 'grand_total')
                    ?? data_get($record->data, 'invoice_amount')
                    ?? data_get($record->data, 'amount')
                    ?? data_get($record->data, 'total')
                    ?? data_get($record->data, 'value')
                    ?? 0;

                return $this->numericAmount($amount);
            });
    }

    /**
     * KPI response structure.
     */
    private function kpi(
        string $label,
        string $value,
        string $tone,
        string $icon,
        array $spark,
        float $delta = 0,
        bool $invert = false,
        bool $isNew = false
    ): array {
        return [
            'label' => $label,
            'value' => $value,
            'tone' => $tone,
            'icon' => $icon,
            'spark' => $spark,
            'delta' => $delta,
            'invert' => $invert,
            'isNew' => $isNew,
        ];
    }

    /**
     * Dashboard API.
     */
    public function index(Request $request)
    {
        $user = $request->user();

        abort_unless($user, 401, 'Unauthenticated.');

        // Selected industry.
        $industry = $this->validateIndustry(
            (string) $request->query('industry', 'all')
        );

        // All selected-industry records.
        $records = $this->getRecords($industry);

        // Current and previous month.
        $now = now();

        $currentMonth = $this->monthlyRecords(
            $industry,
            $now
        );

        $previousMonth = $this->monthlyRecords(
            $industry,
            $now->copy()->subMonth()
        );

        // Current totals.
        $leads = $this->count($records, 'leads');
        $contacts = $this->count($records, 'contacts');
        $accounts = $this->count($records, 'accounts');
        $opportunities = $this->count($records, 'opportunities');
        $orders = $this->count($records, 'orders');

        $customers = $contacts + $accounts;

        // Monthly totals.
        $currentLeads = $this->count($currentMonth, 'leads');
        $previousLeads = $this->count($previousMonth, 'leads');

        $currentOrders = $this->count($currentMonth, 'orders');
        $previousOrders = $this->count($previousMonth, 'orders');

        $currentCustomers =
            $this->count($currentMonth, 'contacts')
            + $this->count($currentMonth, 'accounts');

        $previousCustomers =
            $this->count($previousMonth, 'contacts')
            + $this->count($previousMonth, 'accounts');

        // Revenue.
        $revenue = $this->totalInvoiceRevenue($records);

        $currentRevenue = $this->totalInvoiceRevenue(
            $currentMonth
        );

        $previousRevenue = $this->totalInvoiceRevenue(
            $previousMonth
        );

        // Growth.
        $customerGrowth = $this->growth(
            $currentCustomers,
            $previousCustomers
        );

        $revenueGrowth = $this->growth(
            $currentRevenue,
            $previousRevenue
        );

        $orderGrowth = $this->growth(
            $currentOrders,
            $previousOrders
        );

        $leadGrowth = $this->growth(
            $currentLeads,
            $previousLeads
        );

        // KPI cards.
        $kpis = [
            $this->kpi(
                'Total Customers',
                number_format($customers),
                'blue',
                'users',
                [$previousCustomers, $currentCustomers],
                $customerGrowth,
                false,
                $previousCustomers == 0 && $currentCustomers > 0
            ),

            $this->kpi(
                'Total Revenue',
                $this->money($revenue),
                'green',
                'rupee',
                [$previousRevenue, $currentRevenue],
                $revenueGrowth,
                false,
                $previousRevenue == 0 && $currentRevenue > 0
            ),

            $this->kpi(
                'Total Orders',
                number_format($orders),
                'purple',
                'cart',
                [$previousOrders, $currentOrders],
                $orderGrowth,
                false,
                $previousOrders == 0 && $currentOrders > 0
            ),

            $this->kpi(
                'Total Leads',
                number_format($leads),
                'orange',
                'box',
                [$previousLeads, $currentLeads],
                $leadGrowth,
                false,
                $previousLeads == 0 && $currentLeads > 0
            ),
        ];

        // Recent activities with industry filtering.
        $recentActivities = CrmActivity::with(['user', 'record'])
            ->whereHas('record', function ($query) use ($industry) {

                if ($industry !== 'all') {
                    $query->whereIn('industry', [
                        $industry,
                        'all',
                    ]);
                }

            })
           ->orderByRaw('COALESCE(activity_at, created_at) DESC')
            ->take(5)
            ->get()
            ->map(function ($activity) {

                return [
                    'kind' => 'activity',

                    'title' =>
                        ucfirst($activity->type ?? 'Activity')
                        . ' - '
                        . ($activity->module_key ?? 'CRM'),

                    'sub' => $activity->description ?? '',

                    'user' => $activity->user?->name ?? 'System',

                    'time' =>
                        $activity->activity_at?->diffForHumans()
                        ?? $activity->created_at?->diffForHumans()
                        ?? '',
                ];

            })
            ->values()
            ->all();

        // Recent products.
        $recentProducts = $records
            ->where('module_key', 'products')
            ->take(5)
            ->map(function ($record) {

                return [
                    'name' =>
                        data_get($record->data, 'name')
                        ?? data_get($record->data, 'product_name')
                        ?? 'Product',

                    'sales' => $this->numericAmount(
                        data_get($record->data, 'sales')
                        ?? data_get($record->data, 'quantity')
                        ?? 0
                    ),
                ];

            })
            ->values()
            ->all();

        // Industry-wise order distribution.
        // Common "all" industry records are included in each industry.
        $industryItems = [
            [
                'label' => 'IT Services',
                'value' => $this->count(
                    $this->getRecords('it'),
                    'orders'
                ),
                'color' => 'ind-it',
            ],

            [
                'label' => 'Automobile',
                'value' => $this->count(
                    $this->getRecords('auto'),
                    'orders'
                ),
                'color' => 'ind-auto',
            ],

            [
                'label' => 'Manufacturing',
                'value' => $this->count(
                    $this->getRecords('mfg'),
                    'orders'
                ),
                'color' => 'ind-mfg',
            ],
        ];

        // Dashboard widgets.
        $widgets = [
            [
                'type' => 'perf',
                'span' => 6,
                'title' => 'Business Performance Overview',

                'labels' => [
                    'Previous Month',
                    'Current Month',
                ],

                'data' => [
                    'This Year' => [
                        'rev' => [
                            $previousRevenue,
                            $currentRevenue,
                        ],

                        'ord' => [
                            $previousOrders,
                            $currentOrders,
                        ],

                        'cus' => [
                            $previousCustomers,
                            $currentCustomers,
                        ],
                    ],

                    'Last Year' => [
                        'rev' => [0, 0],
                        'ord' => [0, 0],
                        'cus' => [0, 0],
                    ],
                ],
            ],

            [
                'type' => 'donut',
                'span' => 3,
                'title' => 'Industry Distribution',

                'center' => [
                    'value' => number_format($orders),
                    'label' => 'Total Orders',
                ],

                'items' => $industryItems,
            ],

            [
                'type' => 'activity',
                'span' => 3,
                'title' => 'Recent Activities',
                'items' => $recentActivities,
            ],

            [
                'type' => 'products',
                'span' => 5,
                'title' => 'Top Products',
                'items' => $recentProducts,
            ],

            [
                'type' => 'tasks',
                'span' => 4,
                'title' => 'Pending Tasks',
                'items' => [],
            ],

            [
                'type' => 'pie',
                'span' => 3,
                'title' => 'Sales by Industry',
                'items' => $industryItems,
            ],

            [
                'type' => 'hbar',
                'span' => 4,
                'title' => 'Sales Funnel',

                'items' => [
                    [
                        'label' => 'Leads',
                        'value' => $leads,
                    ],

                    [
                        'label' => 'Contacts',
                        'value' => $contacts,
                    ],

                    [
                        'label' => 'Opportunities',
                        'value' => $opportunities,
                    ],

                    [
                        'label' => 'Orders',
                        'value' => $orders,
                    ],
                ],
            ],

            [
                'type' => 'hbar',
                'span' => 4,
                'title' => 'CRM Overview',

                'items' => [
                    [
                        'label' => 'Accounts',
                        'value' => $accounts,
                    ],

                    [
                        'label' => 'Projects',
                        'value' => $this->count($records, 'projects'),
                    ],

                    [
                        'label' => 'Products',
                        'value' => $this->count($records, 'products'),
                    ],

                    [
                        'label' => 'Invoices',
                        'value' => $this->count($records, 'invoices'),
                    ],
                ],
            ],
        ];

        // API response.
        return response()->json([
            'data' => [
                'kpis' => $kpis,

                'widgets' => $widgets,

                'stats' => [
                    'totalLeads' => $leads,
                    'totalContacts' => $contacts,
                    'totalAccounts' => $accounts,
                    'totalOpportunities' => $opportunities,
                    'totalOrders' => $orders,
                    'totalCustomers' => $customers,

                    'totalUsers' => $user->hasRole('admin')
                        ? User::count()
                        : null,
                ],

                'sales' => [
                    'quotationValue' => $this->sum(
                        $records,
                        'quotations'
                    ),

                    'orderValue' => $this->sum(
                        $records,
                        'orders'
                    ),

                    'invoiceValue' => $revenue,

                    'pipelineValue' => $this->sum(
                        $records,
                        'opportunities'
                    ),
                ],
            ],
        ]);
    }
}
