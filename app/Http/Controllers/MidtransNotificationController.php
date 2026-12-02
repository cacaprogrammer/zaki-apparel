<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Notifications\OrderPaymentNotification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class MidtransNotificationController extends Controller
{
    public function handle(Request $request)
    {
        \Midtrans\Config::$serverKey = config('midtrans.server_key');
        \Midtrans\Config::$isProduction = (bool) config('midtrans.is_production');

        try {
            $notification = new \Midtrans\Notification();
        } catch (\Throwable $e) {
            Log::warning('Midtrans notification tidak valid: ' . $e->getMessage());
            return response()->json(['message' => 'invalid notification'], 400);
        }

        $orderNumber = $notification->order_id;
        $transactionStatus = $notification->transaction_status;
        $fraudStatus = $notification->fraud_status ?? null;
        $paymentType = $notification->payment_type ?? null;

        $order = Order::where('order_number', $orderNumber)->first();

        if (!$order) {
            Log::warning("Midtrans notification: order {$orderNumber} tidak ditemukan.");
            return response()->json(['message' => 'order not found'], 404);
        }

        // Kalau order sudah final (paid/cancelled/expired), jangan diproses ulang.
        // Mencegah notifikasi yang terkirim dobel mengubah status yang sudah benar.
        if (in_array($order->payment_status, ['paid', 'failed', 'expired'])) {
            return response()->json(['message' => 'already processed']);
        }

        // Order bisa sudah dibatalkan lebih dulu oleh Checkout (payment_status masih "unpaid"),
        // lalu Midtrans mengirim "expire" belakangan. Catat dulu supaya kuota promo
        // tidak dikembalikan dua kali.
        $wasCancelled = $order->status === 'cancelled';

        if ($transactionStatus === 'capture') {
            if ($fraudStatus === 'accept') {
                $this->markAsPaid($order, $paymentType);
            } elseif ($fraudStatus === 'challenge') {
                // Ditahan sistem antifraud Midtrans, menunggu keputusan manual di dashboard.
                $order->update(['status' => 'pending', 'payment_status' => 'unpaid']);
            }
        } elseif ($transactionStatus === 'settlement') {
            $this->markAsPaid($order, $paymentType);
        } elseif (in_array($transactionStatus, ['cancel', 'deny'])) {
            $order->update(['status' => 'cancelled', 'payment_status' => 'failed', 'cancelled_at' => now()]);
            $this->releasePromoQuota($order, $wasCancelled);
            $this->notifyCustomer($order, 'failed');
        } elseif ($transactionStatus === 'expire') {
            $order->update(['status' => 'cancelled', 'payment_status' => 'expired', 'cancelled_at' => now()]);
            $this->releasePromoQuota($order, $wasCancelled);
            $this->notifyCustomer($order, 'expired');
        } elseif ($transactionStatus === 'pending') {
            $order->update(['status' => 'pending', 'payment_status' => 'unpaid']);
        }

        return response()->json(['message' => 'ok']);
    }

    private function markAsPaid(Order $order, ?string $paymentType): void
    {
        // Update status dan pengurangan stok dalam satu transaksi: kalau stok
        // gagal dikurangi, status paid ikut dibatalkan dan Midtrans akan
        // mencoba mengirim notifikasi lagi.
        DB::transaction(function () use ($order, $paymentType) {
            $order->update([
                'status' => 'processing',
                'payment_status' => 'paid',
                'payment_method' => $paymentType,
                'paid_at' => now(),
                'processing_at' => now(),
            ]);

            $order->deductStock();
        });

        $this->notifyCustomer($order, 'paid');
    }

    /**
     * Kembalikan kuota promo order yang gagal/kedaluwarsa, tapi hanya kalau
     * order itu belum dibatalkan sebelumnya (kuotanya sudah dikembalikan saat itu).
     */
    private function releasePromoQuota(Order $order, bool $alreadyCancelled): void
    {
        if (!$alreadyCancelled) {
            $order->releasePromoQuota();
        }
    }

    /**
     * Beri tahu pembeli hasil pembayaran. Kegagalan mengirim notifikasi tidak boleh
     * menggagalkan respons ke Midtrans, jadi cukup dicatat di log.
     */
    private function notifyCustomer(Order $order, string $result): void
    {
        try {
            $order->user?->notify(new OrderPaymentNotification($order, $result));
        } catch (\Throwable $e) {
            report($e);
        }
    }
}