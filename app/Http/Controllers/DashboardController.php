<?php

namespace App\Http\Controllers;

use App\Models\Buy;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function index(): View
    {
        $today = now();
        $monthStart = $today->copy()->startOfMonth();
        $sixMonthsStart = $monthStart->copy()->subMonths(5);

        $ordersThisMonth = Order::whereBetween('created_at', [$monthStart, $today]);
        $salesThisMonth = (float) (clone $ordersThisMonth)
            ->where('status', '!=', 'cancelled')
            ->sum(DB::raw('total - written_off_amount'));
        $collectionsThisMonth = (float) OrderPayment::query()
            ->whereBetween('paid_at', [$monthStart, $today])
            ->sum('amount');

        $closedWithoutPaymentCount = 0;
        $writtenOffThisMonth = 0.0;

        if (auth()->user()->isAdmin()) {
            $closedWithoutPayment = Order::query()
                ->whereIn('status', ['courtesy', 'uncollectible'])
                ->whereBetween('closed_without_payment_at', [$monthStart, $today])
                ->selectRaw('COUNT(*) as count, COALESCE(SUM(written_off_amount), 0) as amount')
                ->first();
            $closedWithoutPaymentCount = (int) $closedWithoutPayment->count;
            $writtenOffThisMonth = (float) $closedWithoutPayment->amount;
        }

        $ordersToday = (clone $ordersThisMonth)
            ->whereDate('created_at', $today->toDateString())
            ->count();

        $salesByMonth = Order::whereBetween('created_at', [$sixMonthsStart, $today])
            ->where('status', '!=', 'cancelled')
            ->selectRaw('created_at, total - written_off_amount as net_sales')
            ->get()
            ->groupBy(fn (Order $order) => $order->created_at->format('Y-m'))
            ->map(fn ($orders) => (float) $orders->sum('net_sales'));

        $purchasesByMonth = Buy::whereBetween('date', [
            $sixMonthsStart->toDateString(),
            $today->toDateString(),
        ])
            ->get(['date', 'total'])
            ->groupBy(fn (Buy $buy) => $buy->date)
            ->map(fn ($buys) => (float) $buys->sum('total'));

        $monthNames = ['Ene', 'Feb', 'Mar', 'Abr', 'May', 'Jun', 'Jul', 'Ago', 'Sep', 'Oct', 'Nov', 'Dic'];
        $monthlyData = [];

        for ($offset = 0; $offset < 6; $offset++) {
            $month = $sixMonthsStart->copy()->addMonths($offset);
            $key = $month->format('Y-m');
            $purchaseTotal = (float) $purchasesByMonth
                ->filter(fn ($total, $date) => str_starts_with($date, $key))
                ->sum();

            $monthlyData[] = [
                'label' => $monthNames[(int) $month->format('n') - 1],
                'sales' => $salesByMonth->get($key, 0),
                'purchases' => $purchaseTotal,
            ];
        }

        $maxMonthlyTotal = max(
            1,
            collect($monthlyData)->max(fn (array $month) => max($month['sales'], $month['purchases']))
        );

        foreach ($monthlyData as &$month) {
            $month['sales_percent'] = $month['sales'] > 0
                ? max(8, (int) round($month['sales'] / $maxMonthlyTotal * 100))
                : 2;
            $month['purchases_percent'] = $month['purchases'] > 0
                ? max(8, (int) round($month['purchases'] / $maxMonthlyTotal * 100))
                : 2;
        }
        unset($month);

        $paymentMethodNames = [
            'cash' => 'Efectivo',
            'yape' => 'Yape',
            'plin' => 'Plin',
            'card' => 'Tarjeta',
            'transfer' => 'Transferencia',
        ];
        $paymentMethods = OrderPayment::query()
            ->whereBetween('paid_at', [$monthStart, $today])
            ->selectRaw('method, COUNT(*) as count, SUM(amount) as total')
            ->groupBy('method')
            ->orderByDesc('total')
            ->get()
            ->map(fn ($method) => [
                'name' => $paymentMethodNames[$method->method] ?? ucfirst($method->method),
                'count' => (int) $method->count,
                'total' => (float) $method->total,
            ]);
        $maxPaymentTotal = max(1, (float) $paymentMethods->max('total'));
        $paymentMethods = $paymentMethods->map(function (array $method) use ($maxPaymentTotal): array {
            $method['percent'] = (int) round($method['total'] / $maxPaymentTotal * 100);

            return $method;
        });

        $popularDishes = Order::query()
            ->selectRaw('nombre_plato, COUNT(*) as total')
            ->groupBy('nombre_plato')
            ->orderByDesc('total')
            ->limit(5)
            ->get()
            ->map(fn ($dish) => [
                'name' => $dish->nombre_plato,
                'total' => (int) $dish->total,
            ]);
        $maxDishTotal = max(1, (int) $popularDishes->max('total'));
        $popularDishes = $popularDishes->map(function (array $dish) use ($maxDishTotal): array {
            $dish['percent'] = (int) round($dish['total'] / $maxDishTotal * 100);

            return $dish;
        });

        $recentOrders = Order::with(['customer', 'table'])
            ->latest()
            ->limit(5)
            ->get();

        return view('dashboard', [
            'salesThisMonth' => $salesThisMonth,
            'collectionsThisMonth' => $collectionsThisMonth,
            'closedWithoutPaymentCount' => $closedWithoutPaymentCount,
            'writtenOffThisMonth' => $writtenOffThisMonth,
            'ordersToday' => $ordersToday,
            'customerCount' => Customer::count(),
            'availableTables' => Table::where('disponible', true)->count(),
            'tableCount' => Table::count(),
            'monthlyData' => $monthlyData,
            'paymentMethods' => $paymentMethods,
            'popularDishes' => $popularDishes,
            'recentOrders' => $recentOrders,
        ]);
    }
}
