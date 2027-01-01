<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Benefit;
use App\Models\Customer;
use App\Models\Order;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ReportController extends Controller
{
    /**
     * Reporte de ventas: totales, desglose por método de pago, por día y
     * productos más vendidos.
     */
    public function sales(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'payment_method' => ['nullable', Rule::in(Order::PAYMENT_METHODS)],
        ]);

        $from = $validated['from'] ?? null;
        $to = $validated['to'] ?? null;
        $paymentMethod = $validated['payment_method'] ?? null;

        $orders = fn () => Order::query()
            ->betweenDates($from, $to)
            ->paymentMethod($paymentMethod);

        $summary = $orders()
            ->selectRaw('COUNT(*) as orders_count')
            ->selectRaw('COALESCE(SUM(total), 0) as revenue')
            ->selectRaw('COALESCE(AVG(total), 0) as average_ticket')
            ->selectRaw('COALESCE(SUM(CASE WHEN customer_id IS NOT NULL THEN 1 ELSE 0 END), 0) as orders_with_customer')
            ->selectRaw('COALESCE(SUM(CASE WHEN customer_id IS NULL THEN 1 ELSE 0 END), 0) as orders_without_customer')
            ->selectRaw('COALESCE(SUM(CASE WHEN customer_id IS NOT NULL THEN total ELSE 0 END), 0) as revenue_with_customer')
            ->selectRaw('COALESCE(SUM(CASE WHEN customer_id IS NULL THEN total ELSE 0 END), 0) as revenue_without_customer')
            ->first();

        $ordersCount = (int) ($summary->orders_count ?? 0);
        $revenue = round((float) ($summary->revenue ?? 0), 2);

        $byPaymentMethod = $orders()
            ->select('payment_method')
            ->selectRaw('COUNT(*) as orders_count')
            ->selectRaw('COALESCE(SUM(total), 0) as revenue')
            ->groupBy('payment_method')
            ->orderBy('payment_method')
            ->get()
            ->map(fn ($row): array => [
                'payment_method' => $row->payment_method,
                'orders_count' => (int) $row->orders_count,
                'revenue' => round((float) $row->revenue, 2),
            ])
            ->all();

        $byDay = $orders()
            ->selectRaw('DATE(created_at) as date')
            ->selectRaw('COUNT(*) as orders_count')
            ->selectRaw('COALESCE(SUM(total), 0) as revenue')
            ->groupBy(DB::raw('DATE(created_at)'))
            ->orderBy('date')
            ->get()
            ->map(fn ($row): array => [
                'date' => $row->date,
                'orders_count' => (int) $row->orders_count,
                'revenue' => round((float) $row->revenue, 2),
            ])
            ->all();

        $topProducts = DB::table('order_items')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->when($from, fn ($query) => $query->whereDate('orders.created_at', '>=', $from))
            ->when($to, fn ($query) => $query->whereDate('orders.created_at', '<=', $to))
            ->when($paymentMethod, fn ($query) => $query->where('orders.payment_method', $paymentMethod))
            ->selectRaw('order_items.product_id as product_id')
            ->selectRaw('order_items.product_name as product_name')
            ->selectRaw('COALESCE(SUM(order_items.quantity), 0) as quantity')
            ->selectRaw('COALESCE(SUM(order_items.subtotal), 0) as revenue')
            ->groupBy('order_items.product_id', 'order_items.product_name')
            ->orderByDesc('revenue')
            ->limit(10)
            ->get()
            ->map(fn ($row): array => [
                'product_id' => $row->product_id !== null ? (int) $row->product_id : null,
                'product_name' => $row->product_name,
                'quantity' => round((float) $row->quantity, 2),
                'revenue' => round((float) $row->revenue, 2),
            ])
            ->all();

        $cashback = Benefit::query()
            ->where('type', Benefit::TYPE_CASHBACK)
            ->betweenDates($from, $to)
            ->selectRaw('COUNT(*) as movements_count')
            ->selectRaw('COALESCE(SUM(amount), 0) as total')
            ->first();

        return response()->json([
            'filters' => [
                'from' => $from,
                'to' => $to,
                'payment_method' => $paymentMethod,
            ],
            'summary' => [
                'orders_count' => $ordersCount,
                'revenue' => $revenue,
                'average_ticket' => $ordersCount > 0 ? round($revenue / $ordersCount, 2) : 0.0,
                'orders_with_customer' => (int) ($summary->orders_with_customer ?? 0),
                'orders_without_customer' => (int) ($summary->orders_without_customer ?? 0),
                'revenue_with_customer' => round((float) ($summary->revenue_with_customer ?? 0), 2),
                'revenue_without_customer' => round((float) ($summary->revenue_without_customer ?? 0), 2),
            ],
            'by_payment_method' => $byPaymentMethod,
            'by_day' => $byDay,
            'top_products' => $topProducts,
            'cashback' => [
                'movements_count' => (int) ($cashback->movements_count ?? 0),
                'total' => round((float) ($cashback->total ?? 0), 2),
            ],
        ]);
    }

    /**
     * Reporte de beneficios: cashback generado, canjes y saldo por cliente.
     */
    public function benefits(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'customer_id' => ['nullable', 'integer', 'exists:customers,id'],
        ]);

        $from = $validated['from'] ?? null;
        $to = $validated['to'] ?? null;
        $customerId = isset($validated['customer_id']) ? (int) $validated['customer_id'] : null;

        $movements = fn () => Benefit::query()
            ->betweenDates($from, $to)
            ->when($customerId, fn ($query) => $query->where('customer_id', $customerId));

        $summary = $movements()
            ->selectRaw('COUNT(*) as movements_count')
            ->selectRaw("COALESCE(SUM(CASE WHEN type = 'cashback' THEN amount ELSE 0 END), 0) as cashback_granted")
            ->selectRaw("COALESCE(SUM(CASE WHEN type = 'ajuste' THEN amount ELSE 0 END), 0) as adjustments")
            ->selectRaw("COALESCE(SUM(CASE WHEN type = 'canje' THEN amount ELSE 0 END), 0) as redeemed")
            ->first();

        $cashbackGranted = round((float) ($summary->cashback_granted ?? 0), 2);
        $adjustments = round((float) ($summary->adjustments ?? 0), 2);
        $redeemed = round((float) ($summary->redeemed ?? 0), 2);

        $byType = $movements()
            ->select('type')
            ->selectRaw('COUNT(*) as movements_count')
            ->selectRaw('COALESCE(SUM(amount), 0) as total')
            ->groupBy('type')
            ->orderBy('type')
            ->get()
            ->map(fn ($row): array => [
                'type' => $row->type,
                'movements_count' => (int) $row->movements_count,
                'total' => round((float) $row->total, 2),
            ])
            ->all();

        // El saldo disponible considera todos los movimientos del cliente, no
        // solo los del rango consultado.
        $customersQuery = Customer::query()
            ->when($customerId, fn ($query) => $query->whereKey($customerId))
            ->withCount('orders')
            ->withSum('orders as orders_total', 'total')
            ->withCount(['benefits as benefits_count'])
            ->withSum(['benefits as cashback_earned' => fn ($query) => $query->where('type', Benefit::TYPE_CASHBACK)], 'amount')
            ->withSum(['benefits as adjustments_total' => fn ($query) => $query->where('type', Benefit::TYPE_ADJUSTMENT)], 'amount')
            ->withSum(['benefits as redeemed_total' => fn ($query) => $query->where('type', Benefit::TYPE_REDEEM)], 'amount')
            ->has('benefits')
            ->orderByDesc('benefits_count');

        $customers = $customersQuery->get()->map(function (Customer $customer): array {
            $cashback = round((float) ($customer->cashback_earned ?? 0), 2);
            $adjustments = round((float) ($customer->adjustments_total ?? 0), 2);
            $redeemed = round((float) ($customer->redeemed_total ?? 0), 2);

            return [
                'customer_id' => $customer->id,
                'name' => $customer->name,
                'phone' => $customer->phone,
                'orders_count' => (int) $customer->orders_count,
                'orders_total' => round((float) ($customer->orders_total ?? 0), 2),
                'cashback_earned' => $cashback,
                'adjustments_total' => $adjustments,
                'redeemed_total' => $redeemed,
                'benefit_balance' => round($cashback + $adjustments - $redeemed, 2),
                'movements_count' => (int) $customer->benefits_count,
            ];
        })->all();

        return response()->json([
            'filters' => [
                'from' => $from,
                'to' => $to,
                'customer_id' => $customerId,
            ],
            'summary' => [
                'movements_count' => (int) ($summary->movements_count ?? 0),
                'cashback_granted' => $cashbackGranted,
                'adjustments' => $adjustments,
                'redeemed' => $redeemed,
                'net_benefits' => round($cashbackGranted + $adjustments - $redeemed, 2),
                'customers_with_benefits' => Customer::query()->has('benefits')->count(),
                'outstanding_balance' => $this->outstandingBalance($customerId),
            ],
            'by_type' => $byType,
            'customers' => $customers,
        ]);
    }

    /**
     * Saldo total pendiente de canjear por los clientes.
     */
    private function outstandingBalance(?int $customerId = null): float
    {
        $balances = Benefit::query()
            ->when($customerId, fn ($query) => $query->where('customer_id', $customerId))
            ->select('customer_id')
            ->selectRaw("COALESCE(SUM(CASE WHEN type = 'canje' THEN -amount ELSE amount END), 0) as balance")
            ->groupBy('customer_id')
            ->pluck('balance');

        return round((float) $balances->sum(fn ($balance): float => (float) $balance), 2);
    }
}
