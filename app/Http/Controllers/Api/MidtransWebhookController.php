<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Membership;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MidtransWebhookController extends Controller
{
    public function handle(Request $request): JsonResponse
    {
        $serverKey = (string) config('services.midtrans.server_key');
        if ($serverKey === '') {
            return response()->json([
                'success' => false,
                'message' => 'MIDTRANS_SERVER_KEY belum dikonfigurasi.',
            ], 500);
        }

        $orderId = (string) $request->input('order_id');
        $statusCode = (string) $request->input('status_code');
        $grossAmount = (string) $request->input('gross_amount');
        $signatureKey = (string) $request->input('signature_key');

        $expectedSignature = hash(
            'sha512',
            $orderId . $statusCode . $grossAmount . $serverKey
        );

        if (! hash_equals($expectedSignature, $signatureKey)) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid signature',
            ], 403);
        }

        $membership = Membership::with(['mahasiswa', 'plan'])
            ->where('order_id', $orderId)
            ->first();

        if (! $membership) {
            return response()->json([
                'success' => false,
                'message' => 'Order ID tidak ditemukan.',
            ], 404);
        }

        // Idempotency: jangan mengaktifkan atau memperpanjang end_date dua kali jika sudah active.
        if ($membership->status === 'active') {
            return response()->json([
                'success' => true,
                'message' => 'Notification already processed (idempotent).',
                'data' => $membership,
            ]);
        }

        $transactionStatus = (string) $request->input('transaction_status');
        $fraudStatus = (string) $request->input('fraud_status', '');

        $isPaid = $transactionStatus === 'settlement'
            || ($transactionStatus === 'capture' && ($fraudStatus === '' || $fraudStatus === 'accept'));

        if ($isPaid) {
            $days = $membership->plan->durasi_hari;

            $membership->update([
                'status' => 'active',
                'start_date' => now()->toDateString(),
                'end_date' => now()->addDays($days)->toDateString(),
            ]);
        } elseif (in_array($transactionStatus, ['deny', 'cancel', 'expire'], true)
            || ($transactionStatus === 'capture' && $fraudStatus === 'deny')) {
            $membership->update([
                'status' => 'expired',
            ]);
        }

        return response()->json([
            'success' => true,
            'message' => 'Notification processed.',
            'data' => $membership->fresh(['mahasiswa', 'plan']),
        ]);
    }
}
