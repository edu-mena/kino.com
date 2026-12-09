<?php

use App\Models\Notification;
use App\Models\Restaurant;
use App\Models\User;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response as GuzzleResponse;
use Illuminate\Support\Facades\Config;

/**
 * Hostinger: tempo real pelo Pusher (BROADCAST_CONNECTION=pusher) em vez do
 * Reverb. Sem chaves reais: autenticar um canal privado é assinatura local
 * (HMAC), e o envio dos eventos fica num handler Guzzle simulado, sem rede.
 * O driver é o `pusher` verdadeiro de config/broadcasting.php.
 */
beforeEach(function () {
    $history = new ArrayObject;
    $stack = HandlerStack::create(new MockHandler(array_fill(0, 10, new GuzzleResponse(200, [], '{}'))));
    $stack->push(Middleware::history($history));
    $this->pusherRequests = $history;

    Config::set('broadcasting.default', 'pusher');
    Config::set('broadcasting.connections.pusher', array_replace_recursive(config('broadcasting.connections.pusher'), [
        'key' => 'chave-teste',
        'secret' => 'segredo-teste',
        'app_id' => '123',
        'options' => ['cluster' => 'eu', 'host' => 'api-eu.pusher.com'],
        'client_options' => ['handler' => $stack],
    ]));
    // Os canais foram registados no boot contra o driver `null` do
    // phpunit.xml — recarregar regista-os no driver `pusher` (ver
    // BroadcastingAuthTest).
    require base_path('routes/channels.php');
});

function pusherSignature(string $channel): string
{
    return 'chave-teste:'.hash_hmac('sha256', "1234.5678:{$channel}", 'segredo-teste');
}

test('Pusher: /broadcasting/auth (Sanctum) assina o canal do próprio restaurante e recusa o alheio', function () {
    $restaurant = Restaurant::factory()->create();
    $other = Restaurant::factory()->create();
    $channel = "private-App.Models.Restaurant.{$restaurant->uuid}";

    $this->actingAs(ownerOf($restaurant), 'sanctum')
        ->postJson('/api/v1/broadcasting/auth', ['channel_name' => $channel, 'socket_id' => '1234.5678'])
        ->assertOk()
        ->assertExactJson(['auth' => pusherSignature($channel)]);

    $this->actingAs(ownerOf($other), 'sanctum')
        ->postJson('/api/v1/broadcasting/auth', ['channel_name' => $channel, 'socket_id' => '1234.5678'])
        ->assertForbidden();
});

test('Pusher: cliente autentica só o próprio canal de utilizador', function () {
    $user = User::factory()->create();
    $stranger = User::factory()->create();
    $channel = "private-App.Models.User.{$user->uuid}";

    $this->actingAs($user, 'sanctum')
        ->postJson('/api/v1/broadcasting/auth', ['channel_name' => $channel, 'socket_id' => '1234.5678'])
        ->assertOk()
        ->assertExactJson(['auth' => pusherSignature($channel)]);

    $this->actingAs($stranger, 'sanctum')
        ->postJson('/api/v1/broadcasting/auth', ['channel_name' => $channel, 'socket_id' => '1234.5678'])
        ->assertForbidden();
});

test('Pusher: NotificationCreated sai para o cluster eu, no canal privado de cada destinatário', function () {
    $restaurant = Restaurant::factory()->create();
    $user = User::factory()->create();

    $restaurant->orders()->create([
        'user_id' => $user->id, 'fulfillment_type' => 'takeaway', 'customer_name' => $user->name,
        'customer_phone' => '900', 'pickup_asap' => true, 'status' => 'pending',
        'subtotal' => 1000, 'total' => 1000,
    ]);

    $sent = collect($this->pusherRequests)->map(function (array $entry) {
        $body = json_decode((string) $entry['request']->getBody(), true);

        return [
            'url' => $entry['request']->getUri()->getHost().$entry['request']->getUri()->getPath(),
            'name' => $body['name'],
            'channels' => $body['channels'] ?? [$body['channel']],
            'id' => json_decode($body['data'], true)['id'],
        ];
    });

    $forUser = Notification::where('user_id', $user->id)->firstOrFail();
    $forRestaurant = Notification::where('restaurant_id', $restaurant->id)->firstOrFail();

    expect($sent)->toHaveCount(2)
        ->and($sent->pluck('url')->unique()->all())->toBe(['api-eu.pusher.com/apps/123/events'])
        ->and($sent->pluck('name')->unique()->all())->toBe(['notification.created'])
        ->and($sent->firstWhere('id', $forUser->uuid)['channels'])->toBe(["private-App.Models.User.{$user->uuid}"])
        ->and($sent->firstWhere('id', $forRestaurant->uuid)['channels'])->toBe(["private-App.Models.Restaurant.{$restaurant->uuid}"]);
});
