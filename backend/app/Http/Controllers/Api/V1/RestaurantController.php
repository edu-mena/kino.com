<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Restaurants\StoreGalleryImageRequest;
use App\Http\Requests\Api\V1\Restaurants\StoreRestaurantRequest;
use App\Http\Requests\Api\V1\Restaurants\UpdateRestaurantHoursRequest;
use App\Http\Requests\Api\V1\Restaurants\UpdateRestaurantPaymentDetailsRequest;
use App\Http\Requests\Api\V1\Restaurants\UpdateRestaurantRequest;
use App\Http\Resources\Api\V1\RestaurantResource;
use App\Models\Restaurant;
use App\Models\RestaurantGalleryImage;
use App\Models\RestaurantHour;
use App\Services\MediaUploadService;
use App\Support\Popularity;
use App\Support\RestaurantIndexCache;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\QueryBuilder;

class RestaurantController extends Controller
{
    /**
     * Listagem pública — cacheada 5min por combinação de filtros (ver
     * plano, secção Redis), invalidada no `update()` abaixo.
     */
    public function index(Request $request): JsonResponse
    {
        // Chave inclui uma "geração" em vez de usar Cache::tags() — o driver
        // Redis suportaria tags, mas assim a invalidação (forgetIndexCache)
        // funciona com qualquer driver de cache (importante para os testes,
        // que correm em `array`) sem lógica diferente por ambiente.
        $generation = Cache::get('restaurants:index:generation', 0);
        $cacheKey = "restaurants:index:{$generation}:".md5($request->getQueryString() ?? '');

        // Guarda o ARRAY já resolvido pelo Resource (`getData(true)`), nunca
        // o CursorPaginator/modelos Eloquent crus — descoberto em teste real
        // fora dos Pest (que correm com cache `array`, nunca serializa a
        // sério): serializar o paginator direto falha a desserializar num
        // processo PHP novo ("incomplete object... class não carregada
        // antes de unserialize()") com os drivers `file`/`redis`, que passam
        // por serialize()/unserialize() de verdade — um array plano nunca
        // tem esse problema, e continua válido em qualquer driver.
        $payload = Cache::remember($cacheKey, now()->addMinutes(5), function () use ($request) {
            // Demonstração (revisores das lojas) fora da listagem — exceto a
            // quem pesquisar o NOME EXATO dele (é assim que o revisor o
            // encontra, ver notas de revisão). A chave de cache já inclui a
            // query string, por isso isto nunca vaza para outras pesquisas.
            $exactSearch = mb_strtolower(trim((string) $request->input('filter.search', '')));
            $restaurants = QueryBuilder::for(Restaurant::class)
                ->with('subscription')
                // Popularidade (ordem das listagens de cliente): seguidores e
                // pedidos dos últimos 30 dias — ver App\Support\Popularity.
                ->withCount([
                    'followers',
                    'orders as recent_orders_count' => fn ($q) => Popularity::recentOrders($q),
                ])
                // Pré-cadastrados (por ativar) nunca aparecem, nem pelo nome.
                ->where('is_published', true)
                ->where(fn ($q) => $q->where('is_demo', false)->when(
                    $exactSearch !== '',
                    fn ($q) => $q->orWhereRaw('lower(name) = ?', [$exactSearch]),
                ))
                ->allowedFilters(
                    AllowedFilter::exact('city'),
                    AllowedFilter::exact('cuisine'),
                    AllowedFilter::exact('is_featured'),
                    AllowedFilter::callback('fulfillment', function ($query, $value) {
                        $query->whereJsonContains('fulfillment_modes', $value);
                    }),
                    AllowedFilter::callback('search', function ($query, $value) {
                        $query->whereLike('name', "%{$value}%", caseSensitive: false);
                    }),
                )
                ->allowedSorts('name', 'rating', 'created_at')
                ->defaultSort('-is_featured', '-rating')
                // Páginas numeradas, não cursor: a ordenação inclui `rating`,
                // nulo nos restaurantes ainda sem avaliações, e a paginação
                // por cursor sobre uma coluna com nulos rebentava (500) logo
                // na 2ª página. Máximo 100 por página.
                ->paginate(min(max($request->integer('per_page', 20), 1), 100))
                ->withQueryString();

            return RestaurantResource::collection($restaurants)->response()->getData(true);
        });

        return response()->json($payload);
    }

    public function show(Restaurant $restaurant): RestaurantResource
    {
        return new RestaurantResource(
            $restaurant->load(['galleryImages', 'hours.ranges', 'subscription'])
                ->loadCount('followers')
        );
    }

    public function store(StoreRestaurantRequest $request): JsonResponse
    {
        $restaurant = Restaurant::query()->create($request->validated());

        $this->forgetIndexCache();

        return (new RestaurantResource($restaurant))->response()->setStatusCode(201);
    }

    public function update(UpdateRestaurantRequest $request, Restaurant $restaurant): RestaurantResource
    {
        $restaurant->update($request->validated());

        $this->forgetIndexCache();

        return new RestaurantResource($restaurant);
    }

    /** Substitui o `WeeklyHours` inteiro (7 dias) numa transação. */
    public function updateHours(UpdateRestaurantHoursRequest $request, Restaurant $restaurant): RestaurantResource
    {
        DB::transaction(function () use ($request, $restaurant) {
            foreach ($request->validated()['days'] as $day) {
                $hour = RestaurantHour::query()->updateOrCreate(
                    ['restaurant_id' => $restaurant->id, 'weekday' => $day['weekday']],
                    ['is_open' => $day['is_open']],
                );

                $hour->ranges()->delete();
                foreach ($day['ranges'] ?? [] as $range) {
                    $hour->ranges()->create($range);
                }
            }
        });

        $this->forgetIndexCache();

        return new RestaurantResource($restaurant->load('hours.ranges'));
    }

    /** Staff (qualquer role) pode VER os detalhes já preenchidos — só a
     * escrita é owner-only (ver updatePaymentDetails abaixo). Sem isto, o
     * formulário de perfil não tinha como pré-preencher o que já foi
     * configurado. */
    public function showPaymentDetails(Request $request, Restaurant $restaurant): JsonResponse
    {
        abort_unless($request->user()->can('manageOperations', $restaurant), 403);

        return response()->json(['data' => $restaurant->paymentDetails()->get(['payment_method_code', 'details'])]);
    }

    /** Só owner — ver UpdateRestaurantPaymentDetailsRequest::authorize(). */
    public function updatePaymentDetails(UpdateRestaurantPaymentDetailsRequest $request, Restaurant $restaurant): JsonResponse
    {
        DB::transaction(function () use ($request, $restaurant) {
            foreach ($request->validated()['details'] as $detail) {
                $restaurant->paymentDetails()->updateOrCreate(
                    ['payment_method_code' => $detail['payment_method_code']],
                    ['details' => $detail['details']],
                );
            }
        });

        return response()->json(['data' => $restaurant->paymentDetails()->get(['payment_method_code', 'details'])]);
    }

    public function storeGalleryImage(StoreGalleryImageRequest $request, Restaurant $restaurant, MediaUploadService $uploads): JsonResponse
    {
        $url = $uploads->storeImage($request->file('image'), 'gallery', $restaurant->uuid);

        $image = $restaurant->galleryImages()->create([
            'url' => $url,
            'position' => $restaurant->galleryImages()->max('position') + 1,
        ]);

        return response()->json(['data' => ['id' => $image->id, 'url' => $image->url]], 201);
    }

    public function destroyGalleryImage(Restaurant $restaurant, RestaurantGalleryImage $galleryImage, MediaUploadService $uploads): JsonResponse
    {
        abort_unless($galleryImage->restaurant_id === $restaurant->id, 404);
        $this->authorize('update', $restaurant);

        $uploads->deleteByUrl($galleryImage->url);
        $galleryImage->delete();

        return response()->json(status: 204);
    }

    /** Invalida TODAS as combinações de filtros cacheadas de uma vez, sem
     * precisar de Cache::tags() (só redis/memcached suportam) — incrementar
     * a geração faz as chaves antigas nunca mais serem lidas (expiram
     * sozinhas pelo TTL, sem precisar apagar cada uma). Ver
     * `RestaurantIndexCache` — outros controllers também invalidam isto
     * (ex: `SubscriptionController`, cujas mudanças afetam `isSuspended`). */
    private function forgetIndexCache(): void
    {
        RestaurantIndexCache::forget();
    }
}
