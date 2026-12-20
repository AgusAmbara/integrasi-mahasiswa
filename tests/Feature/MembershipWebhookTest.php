<?php

namespace Tests\Feature;

use App\Models\Mahasiswa;
use App\Models\Membership;
use App\Models\MembershipPlan;
use Database\Seeders\MembershipPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MembershipWebhookTest extends TestCase
{
    use RefreshDatabase;

    private string $serverKey = 'SB-Mid-server-test-key-123';

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.midtrans.server_key' => $this->serverKey,
            'services.midtrans.is_production' => false,
        ]);
        $this->seed(MembershipPlanSeeder::class);
    }

    public function test_rest_endpoints_create_pending_membership_with_snap_and_ignore_client_price(): void
    {
        $mahasiswa = Mahasiswa::create([
            'nim' => '230002',
            'nama' => 'Agus Ambara',
            'angkatan' => 2023,
            'jurusan' => 'Teknologi Informasi',
        ]);
        $premium = MembershipPlan::where('nama', 'Premium')->firstOrFail();

        Http::fake([
            'https://app.sandbox.midtrans.com/snap/v1/transactions' => Http::response([
                'token' => 'snap-token-abc',
                'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v2/vtweb/snap-token-abc',
            ], 201),
        ]);

        $this->getJson('/api/mahasiswa')
            ->assertOk()
            ->assertJsonFragment(['nim' => '230002']);

        $this->getJson('/api/membership-plans')
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $response = $this->postJson('/api/memberships', [
            'mahasiswa_id' => $mahasiswa->id,
            'membership_plan_id' => $premium->id,
            'gross_amount' => 1, // Harus diabaikan oleh backend
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('snap_token', 'snap-token-abc');

        Http::assertSent(function ($request) {
            return $request->url() === 'https://app.sandbox.midtrans.com/snap/v1/transactions'
                && $request['transaction_details']['gross_amount'] === 20000
                && $request['customer_details']['first_name'] === 'Agus Ambara';
        });

        $membershipId = $response->json('data.id');
        $this->getJson("/api/memberships/{$membershipId}")
            ->assertOk()
            ->assertJsonPath('data.status', 'pending');
    }

    public function test_webhook_rejects_invalid_signature_without_changing_data(): void
    {
        $mahasiswa = Mahasiswa::create([
            'nim' => '230002',
            'nama' => 'Agus Ambara',
            'angkatan' => 2023,
            'jurusan' => 'Teknologi Informasi',
        ]);
        $plan = MembershipPlan::where('nama', 'Basic')->firstOrFail();
        $membership = Membership::create([
            'mahasiswa_id' => $mahasiswa->id,
            'membership_plan_id' => $plan->id,
            'status' => 'pending',
            'order_id' => 'MEM-1-1700000000',
        ]);

        $this->postJson('/api/webhooks/midtrans', [
            'order_id' => $membership->order_id,
            'status_code' => '200',
            'gross_amount' => '10000.00',
            'transaction_status' => 'settlement',
            'signature_key' => 'invalid-signature',
        ])->assertStatus(403);

        $membership->refresh();
        $this->assertSame('pending', $membership->status);
        $this->assertNull($membership->start_date);
        $this->assertNull($membership->end_date);
    }

    public function test_webhook_activates_membership_and_is_idempotent_on_replay(): void
    {
        $mahasiswa = Mahasiswa::create([
            'nim' => '230002',
            'nama' => 'Agus Ambara',
            'angkatan' => 2023,
            'jurusan' => 'Teknologi Informasi',
        ]);
        $plan = MembershipPlan::where('nama', 'Premium')->firstOrFail();
        $membership = Membership::create([
            'mahasiswa_id' => $mahasiswa->id,
            'membership_plan_id' => $plan->id,
            'status' => 'pending',
            'order_id' => 'MEM-2-1700000001',
        ]);

        $signature = hash('sha512', $membership->order_id . '200' . '20000.00' . $this->serverKey);
        $payload = [
            'order_id' => $membership->order_id,
            'status_code' => '200',
            'gross_amount' => '20000.00',
            'transaction_status' => 'settlement',
            'fraud_status' => 'accept',
            'signature_key' => $signature,
        ];

        $this->postJson('/api/webhooks/midtrans', $payload)
            ->assertOk()
            ->assertJsonPath('data.status', 'active');

        $membership->refresh();
        $expectedStart = now()->toDateString();
        $expectedEnd = now()->addDays(30)->toDateString();
        $this->assertSame('active', $membership->status);
        $this->assertSame($expectedStart, $membership->start_date->toDateString());
        $this->assertSame($expectedEnd, $membership->end_date->toDateString());

        // Replay 5 hari kemudian tidak boleh memperpanjang atau menimpa start_date/end_date
        $this->travel(5)->days();
        $this->postJson('/api/webhooks/midtrans', $payload)
            ->assertOk()
            ->assertJsonPath('message', 'Notification already processed (idempotent).');

        $membership->refresh();
        $this->assertSame($expectedStart, $membership->start_date->toDateString());
        $this->assertSame($expectedEnd, $membership->end_date->toDateString());
    }

    public function test_webhook_returns_404_when_order_id_not_found(): void
    {
        $mahasiswa = Mahasiswa::create([
            'nim' => '230002',
            'nama' => 'Agus Ambara',
            'angkatan' => 2023,
            'jurusan' => 'Teknologi Informasi',
        ]);
        $plan = MembershipPlan::where('nama', 'Basic')->firstOrFail();
        $existing = Membership::create([
            'mahasiswa_id' => $mahasiswa->id,
            'membership_plan_id' => $plan->id,
            'status' => 'pending',
            'order_id' => 'MEM-3-VALID',
        ]);

        $missingOrderId = 'MEM-999-NOT-FOUND';
        $signature = hash('sha512', $missingOrderId . '200' . '10000.00' . $this->serverKey);

        $this->postJson('/api/webhooks/midtrans', [
            'order_id' => $missingOrderId,
            'status_code' => '200',
            'gross_amount' => '10000.00',
            'transaction_status' => 'settlement',
            'signature_key' => $signature,
        ])->assertStatus(404);

        $this->assertSame('pending', $existing->fresh()->status);
    }

    public function test_graphql_schema_serves_mahasiswa_and_membership_queries(): void
    {
        $mahasiswa = Mahasiswa::create([
            'nim' => '230002',
            'nama' => 'Agus Ambara',
            'angkatan' => 2023,
            'jurusan' => 'Teknologi Informasi',
        ]);
        $plan = MembershipPlan::where('nama', 'Basic')->firstOrFail();
        Membership::create([
            'mahasiswa_id' => $mahasiswa->id,
            'membership_plan_id' => $plan->id,
            'status' => 'pending',
            'order_id' => 'MEM-GQL-1',
        ]);

        $this->postJson('/graphql', [
            'query' => '{
                membershipPlans { nama harga durasi_hari }
                memberships(first: 5) {
                    data {
                        status
                        order_id
                        mahasiswa { nim nama }
                        plan { nama harga }
                    }
                }
            }',
        ])->assertOk()
            ->assertJsonPath('data.memberships.data.0.order_id', 'MEM-GQL-1')
            ->assertJsonPath('data.memberships.data.0.mahasiswa.nim', '230002')
            ->assertJsonPath('data.memberships.data.0.plan.nama', 'Basic');
    }

    public function test_bab1_rest_idempotency_and_validation_still_work(): void
    {
        $payload = [
            'nim' => '230010',
            'nama' => 'Uji Regresi',
            'angkatan' => 2023,
            'jurusan' => 'Teknologi Informasi',
        ];

        $this->postJson('/api/v1/mahasiswa', $payload)->assertStatus(400);

        $this->withHeader('Idempotency-Key', 'reg-1')
            ->postJson('/api/v1/mahasiswa', $payload)
            ->assertCreated()
            ->assertHeader('Idempotency-Replayed', 'false');

        $this->withHeader('Idempotency-Key', 'reg-1')
            ->postJson('/api/v1/mahasiswa', $payload)
            ->assertCreated()
            ->assertHeader('Idempotency-Replayed', 'true');

        $this->withHeader('Idempotency-Key', 'reg-1')
            ->postJson('/api/v1/mahasiswa', [...$payload, 'nama' => 'Nama Beda'])
            ->assertStatus(409);

        $this->withHeader('Idempotency-Key', 'reg-2')
            ->postJson('/api/v1/mahasiswa', ['nim' => '', 'nama' => 'X', 'angkatan' => 1999, 'jurusan' => 'TI'])
            ->assertStatus(422);
    }
}
