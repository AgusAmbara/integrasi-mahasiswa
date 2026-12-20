<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Mahasiswa;
use App\Models\Membership;
use App\Models\MembershipPlan;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

class MembershipController extends Controller
{
    public function mahasiswaIndex(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Daftar mahasiswa berhasil diambil.',
            'data' => Mahasiswa::orderBy('id')->get(),
        ]);
    }

    public function plans(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Daftar paket membership berhasil diambil.',
            'data' => MembershipPlan::orderBy('id')->get(),
        ]);
    }

    public function show(Membership $membership): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Detail membership berhasil diambil.',
            'data' => $membership->load(['mahasiswa', 'plan']),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'mahasiswa_id' => ['required', 'exists:mahasiswas,id'],
            'membership_plan_id' => ['required', 'exists:membership_plans,id'],
        ]);

        $serverKey = (string) config('services.midtrans.server_key');
        if ($serverKey === '') {
            return response()->json([
                'success' => false,
                'message' => 'MIDTRANS_SERVER_KEY belum diisi pada file .env.',
            ], 500);
        }

        $mahasiswa = Mahasiswa::findOrFail($validated['mahasiswa_id']);
        $plan = MembershipPlan::findOrFail($validated['membership_plan_id']);

        $membership = Membership::create([
            'mahasiswa_id' => $mahasiswa->id,
            'membership_plan_id' => $plan->id,
            'status' => 'pending',
        ]);

        $orderId = 'MEM-' . $membership->id . '-' . now()->timestamp;
        $membership->update(['order_id' => $orderId]);

        $snapUrl = config('services.midtrans.is_production')
            ? 'https://app.midtrans.com/snap/v1/transactions'
            : 'https://app.sandbox.midtrans.com/snap/v1/transactions';

        $payload = [
            'transaction_details' => [
                'order_id' => $orderId,
                'gross_amount' => (int) $plan->harga,
            ],
            'customer_details' => [
                'first_name' => $mahasiswa->nama,
            ],
        ];

        try {
            $response = Http::withBasicAuth($serverKey, '')
                ->acceptJson()
                ->timeout(15)
                ->post($snapUrl, $payload);
        } catch (ConnectionException $e) {
            $membership->delete();

            return response()->json([
                'success' => false,
                'message' => 'Koneksi ke Midtrans gagal: ' . $e->getMessage(),
            ], 502);
        }

        if (! $response->successful()) {
            $membership->delete();

            return response()->json([
                'success' => false,
                'message' => 'Midtrans Snap menolak permintaan transaksi.',
                'midtrans_status' => $response->status(),
                'midtrans_error' => $response->json() ?? $response->body(),
            ], 502);
        }

        $membership->update([
            'snap_token' => $response->json('token'),
            'redirect_url' => $response->json('redirect_url'),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Membership pending berhasil dibuat dan transaksi Snap siap dibayar.',
            'data' => $membership->fresh(['mahasiswa', 'plan']),
            'snap_token' => $membership->snap_token,
            'redirect_url' => $membership->redirect_url,
        ], 201);
    }
}
