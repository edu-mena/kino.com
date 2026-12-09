<?php

use App\Models\Order;
use App\Models\Restaurant;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/*
 * Hostinger: DOCUMENTS_DISK=local (storage/app/private). Os comprovativos e
 * faturas são servidos pelo próprio Laravel, só com URL assinado, e nunca em
 * /storage, onde o .htaccess põe cache pública de um ano.
 */

beforeEach(function () {
    Storage::fake('r2', ['url' => 'https://cdn.luku.com']);

    // O disco `local` verdadeiro (com `serve`), numa pasta de teste: o
    // Storage::fake() trocaria os URLs assinados por URLs falsos.
    $root = storage_path('framework/testing/disks/local-documents');
    (new Filesystem)->deleteDirectory($root);
    config([
        'filesystems.documents_disk' => 'local',
        'filesystems.disks.local.root' => $root,
    ]);
    Storage::forgetDisk('local');
});

afterEach(function () {
    (new Filesystem)->deleteDirectory(storage_path('framework/testing/disks/local-documents'));
    Storage::forgetDisk('local');
});

function orderForLocalDocuments(): Order
{
    return Restaurant::factory()->create()->orders()->create([
        'fulfillment_type' => 'takeaway', 'customer_name' => 'X', 'customer_phone' => '900',
        'pickup_asap' => true, 'status' => 'accepted', 'subtotal' => 1000, 'total' => 1000,
        'guest_token' => (string) Str::uuid(),
    ]);
}

test('comprovativo no disco local: URL assinado fora de /storage que devolve o ficheiro', function () {
    $order = orderForLocalDocuments();

    $url = $this->withHeader('X-Guest-Token', $order->guest_token)
        ->postJson("/api/v1/orders/{$order->uuid}/payment-proof", [
            'proof' => UploadedFile::fake()->createWithContent('comprovativo.pdf', '%PDF-1.4 comprovativo'),
        ])
        ->assertOk()
        ->json('data.paymentProofUrl');

    $stored = $order->fresh()->payment_proof_url;
    expect($stored)->toStartWith('payment-proof/')
        ->and(Storage::disk('local')->path($stored))->toStartWith(storage_path('framework/testing/disks/local-documents'))
        ->and(parse_url($url, PHP_URL_PATH))->toBe("/private/{$stored}")
        ->and($url)->toContain('signature=');
    Storage::disk('local')->assertExists($stored);
    expect(Storage::disk('r2')->allFiles())->toBe([]);

    $response = $this->get($url)->assertOk();
    expect($response->streamedContent())->toBe('%PDF-1.4 comprovativo')
        ->and($response->headers->get('Cache-Control'))->toContain('no-store');
});

test('disco local: sem assinatura, ou com ela adulterada, o documento não abre', function () {
    $order = orderForLocalDocuments();
    $url = $this->withHeader('X-Guest-Token', $order->guest_token)
        ->postJson("/api/v1/orders/{$order->uuid}/payment-proof", [
            'proof' => UploadedFile::fake()->createWithContent('comprovativo.pdf', '%PDF-1.4 comprovativo'),
        ])
        ->json('data.paymentProofUrl');

    $this->get(strtok($url, '?'))->assertForbidden();
    $this->get(preg_replace('/signature=[0-9a-f]+/', 'signature=0000', $url))->assertForbidden();
});
