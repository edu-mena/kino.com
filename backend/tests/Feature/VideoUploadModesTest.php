<?php

use App\Jobs\ProcessUploadedVideoJob;
use App\Models\Offer;
use App\Models\Restaurant;
use App\Models\RestaurantStory;
use App\Models\User;
use App\Services\VideoTranscoder;
use App\Support\VideoUploads;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;

/*
 * Os dois modos de vídeo: com ffmpeg (Fly, VIDEO_TRANSCODE=true, por omissão)
 * e sem ffmpeg (Hostinger, VIDEO_TRANSCODE=false: só MP4 até 20 MB,
 * publicado tal como vem, sem capa). Nos testes a fila é `sync`, por isso o
 * ProcessUploadedVideoJob corre logo dentro do pedido.
 */

beforeEach(function () {
    Storage::fake('local');
    Storage::fake('r2', ['url' => 'https://cdn.luku.com']);
    Storage::fake('public', ['url' => config('filesystems.disks.public.url')]);
});

function noFfmpeg(): void
{
    config(['media.video_transcode' => false, 'filesystems.media_disk' => 'public']);
    $transcoder = Mockery::mock(VideoTranscoder::class);
    $transcoder->shouldNotReceive('transcode');
    $transcoder->shouldNotReceive('generateThumbnail');
    app()->instance(VideoTranscoder::class, $transcoder);
}

function publicDiskPath(string $url): string
{
    return ltrim(substr($url, strlen(rtrim(config('filesystems.disks.public.url'), '/'))), '/');
}

test('por omissão: disco de media r2 e vídeo recomprimido', function () {
    expect(config('filesystems.media_disk'))->toBe('r2')
        ->and(config('media.video_transcode'))->toBeTrue();
});

describe('sem ffmpeg', function () {
    beforeEach(fn () => noFfmpeg());

    test('story em MP4 é publicada tal como veio no disco de media e fica ready', function () {
        $restaurant = Restaurant::factory()->create();

        $id = $this->actingAs(ownerOf($restaurant), 'sanctum')
            ->postJson("/api/v1/restaurants/{$restaurant->uuid}/stories", [
                'media' => UploadedFile::fake()->createWithContent('story.mp4', 'bytes do mp4')->mimeType('video/mp4'),
            ])
            ->assertStatus(201)
            ->json('data.id');

        $story = RestaurantStory::where('uuid', $id)->firstOrFail();
        expect($story->processing_status)->toBe('ready')
            ->and($story->media_url)->toStartWith(config('filesystems.disks.public.url').'/stories/')
            ->and($story->media_url)->toEndWith('.mp4')
            ->and(Storage::disk('public')->get(publicDiskPath($story->media_url)))->toBe('bytes do mp4')
            ->and(Storage::disk('local')->allFiles())->toBe([])     // bruto apagado
            ->and(Storage::disk('r2')->allFiles())->toBe([]);
    });

    test('promoção em vídeo fica sem capa (thumbnail_url null) e apagá-la limpa o disco de media', function () {
        $restaurant = Restaurant::factory()->create();
        $owner = ownerOf($restaurant);

        $response = $this->actingAs($owner, 'sanctum')
            ->postJson("/api/v1/restaurants/{$restaurant->uuid}/offers", [
                'type' => 'delivery', 'title' => 'Promo em vídeo',
                'media' => UploadedFile::fake()->createWithContent('promo.mp4', 'bytes da promo')->mimeType('video/mp4'),
            ])
            ->assertStatus(201);

        $offer = Offer::where('uuid', $response->json('data.id'))->firstOrFail();
        expect($offer->processing_status)->toBe('ready')
            ->and($offer->media_type)->toBe('video')
            ->and($offer->thumbnail_url)->toBeNull()
            ->and($offer->image_url)->toStartWith(config('filesystems.disks.public.url').'/promo/');
        $path = publicDiskPath($offer->image_url);
        Storage::disk('public')->assertExists($path);

        $this->actingAs($owner, 'sanctum')->deleteJson("/api/v1/offers/{$offer->uuid}")->assertNoContent();
        Storage::disk('public')->assertMissing($path);
    });

    test('vídeo da página Luku: publicado sem capa, com o estado próprio a ready', function () {
        $operator = User::factory()->systemOperator()->create();

        $this->actingAs($operator, 'sanctum')
            ->postJson('/api/v1/site/settings', [
                'luku_video' => UploadedFile::fake()->createWithContent('luku.mp4', 'bytes do video')->mimeType('video/mp4'),
            ])
            ->assertOk()
            ->assertJsonPath('data.lukuVideoStatus', 'ready')
            ->assertJsonPath('data.lukuVideoPosterUrl', null)
            ->assertJsonPath('data.lukuVideoUrl', fn ($url) => str_starts_with($url, config('filesystems.disks.public.url').'/site/'));
    });

    test('vídeo que não é MP4 ou passa dos 20 MB é recusado com a mensagem em português', function (UploadedFile $file) {
        $restaurant = Restaurant::factory()->create();
        $owner = ownerOf($restaurant);
        $operator = User::factory()->systemOperator()->create();

        $this->actingAs($owner, 'sanctum')
            ->postJson("/api/v1/restaurants/{$restaurant->uuid}/stories", ['media' => $file])
            ->assertJsonValidationErrors(['media' => VideoUploads::MESSAGE]);
        $this->actingAs($owner, 'sanctum')
            ->postJson("/api/v1/restaurants/{$restaurant->uuid}/offers", [
                'type' => 'delivery', 'title' => 'Promo', 'media' => $file,
            ])
            ->assertJsonValidationErrors(['media' => VideoUploads::MESSAGE]);
        $this->actingAs($operator, 'sanctum')
            ->postJson('/api/v1/site/settings', ['hero_media' => $file, 'luku_video' => $file])
            ->assertJsonValidationErrors(['hero_media' => VideoUploads::MESSAGE, 'luku_video' => VideoUploads::MESSAGE]);

        expect(RestaurantStory::count())->toBe(0)
            ->and(Offer::count())->toBe(0)
            ->and(Storage::disk('local')->allFiles())->toBe([]);
    })->with([
        'MOV' => fn () => UploadedFile::fake()->create('video.mov', 5000, 'video/quicktime'),
        'WEBM' => fn () => UploadedFile::fake()->create('video.webm', 5000, 'video/webm'),
        'MP4 com mais de 20 MB' => fn () => UploadedFile::fake()->create('video.mp4', VideoUploads::MAX_KB + 1, 'video/mp4'),
    ]);

    test('MP4 de 20 MB exatos passa', function () {
        $restaurant = Restaurant::factory()->create();

        $this->actingAs(ownerOf($restaurant), 'sanctum')
            ->postJson("/api/v1/restaurants/{$restaurant->uuid}/stories", [
                'media' => UploadedFile::fake()->create('story.mp4', VideoUploads::MAX_KB, 'video/mp4'),
            ])
            ->assertStatus(201);
    });

    test('imagens continuam como antes', function () {
        $restaurant = Restaurant::factory()->create();

        $this->actingAs(ownerOf($restaurant), 'sanctum')
            ->postJson("/api/v1/restaurants/{$restaurant->uuid}/stories", [
                'media' => UploadedFile::fake()->image('story.jpg', 720, 1280),
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.processingStatus', 'ready')
            ->assertJsonPath('data.mediaUrl', fn ($url) => str_starts_with($url, config('filesystems.disks.public.url').'/story/'));
    });
});

describe('com ffmpeg', function () {
    test('MOV e WEBM grandes continuam aceites e vão para o ffmpeg', function (string $name, string $mime) {
        Bus::fake();
        $restaurant = Restaurant::factory()->create();

        $this->actingAs(ownerOf($restaurant), 'sanctum')
            ->postJson("/api/v1/restaurants/{$restaurant->uuid}/stories", [
                'media' => UploadedFile::fake()->create($name, 50 * 1024, $mime),
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.processingStatus', 'processing');

        Bus::assertDispatched(ProcessUploadedVideoJob::class);
    })->with([
        ['story.mov', 'video/quicktime'],
        ['story.webm', 'video/webm'],
    ]);

    test('o job recomprime, gera a capa e publica no disco de media configurado', function () {
        config(['filesystems.media_disk' => 'public']);
        $transcoder = Mockery::mock(VideoTranscoder::class);
        $transcoder->shouldReceive('transcode')->once()
            ->andReturnUsing(fn ($in, $out) => file_put_contents($out, 'recomprimido'));
        $transcoder->shouldReceive('generateThumbnail')->once()
            ->andReturnUsing(fn ($in, $out) => file_put_contents($out, UploadedFile::fake()->image('capa.jpg', 32, 18)->get()));
        $this->app->instance(VideoTranscoder::class, $transcoder);
        $restaurant = Restaurant::factory()->create();

        $id = $this->actingAs(ownerOf($restaurant), 'sanctum')
            ->postJson("/api/v1/restaurants/{$restaurant->uuid}/offers", [
                'type' => 'delivery', 'title' => 'Promo em vídeo',
                'media' => UploadedFile::fake()->create('promo.mov', 5000, 'video/quicktime'),
            ])
            ->assertStatus(201)
            ->json('data.id');

        $offer = Offer::where('uuid', $id)->firstOrFail();
        expect($offer->processing_status)->toBe('ready')
            ->and($offer->thumbnail_url)->toStartWith(config('filesystems.disks.public.url').'/promo/')
            ->and(Storage::disk('public')->get(publicDiskPath($offer->image_url)))->toBe('recomprimido')
            ->and(Storage::disk('r2')->allFiles())->toBe([]);
    });
});
