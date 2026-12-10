import { createFileRoute, Link, notFound } from "@tanstack/react-router";
import { Bike, ChevronLeft, ChevronRight, MapPin, Star, TriangleAlert } from "lucide-react";
import icon from "@/assets/icon.png";
import { ROUTE_PENDING, DishListPendingSkeleton } from "@/components/route-pending";
import { PageShell } from "@/components/site-shell";
import { fetchApiAllMenuItems } from "@/data/api-restaurants";
import {
  commonIngredientNames,
  dishesVisibleToCustomers,
  getMenuItemsByName,
  getRestaurant,
} from "@/data/helpers";
import { hasRealBackend } from "@/lib/api-client";
import { formatKz } from "@/lib/format";
import { distanceFromDeviceKm } from "@/lib/geo";
import { useLocation } from "@/lib/location";
import { usePreferences } from "@/lib/preferences";
import { computeDishConflicts } from "@/lib/use-dish-conflicts";
import { rankDishOfferings, type DishOffering } from "@/lib/rank-dish-offerings";
import { useTranslation } from "@/i18n";
import { hasFreshFullMenuCatalog, liveMenuItems, useLiveCatalogVersion } from "@/data/live-catalog";

/** Idade máxima do cardápio em memória para abrir esta página sem pedir à
 * API (o mesmo que a listagem pública fica em cache no backend). */
const FULL_MENU_MAX_AGE_MS = 5 * 60_000;

export const Route = createFileRoute("/pratos/$dishName")({
  // Assíncrono, mesmo padrão de `/prato/$dishId` — `getMenuItemsByName` só
  // olha o catálogo mock, nunca encontrava pratos reais (backend real).
  //
  // Com o cardápio completo carregado há pouco (home, /cardapio), usa-o
  // logo — ir buscá-lo de novo são 1 + N pedidos (um por restaurante), a
  // parte mais lenta de abrir esta página.
  loader: async ({ params }) => {
    const all = hasRealBackend
      ? hasFreshFullMenuCatalog(FULL_MENU_MAX_AGE_MS)
        ? liveMenuItems()
        : await fetchApiAllMenuItems()
      : null;
    // Sem restaurantes inativos — se só esses o servem, a página é 404.
    const items = dishesVisibleToCustomers(
      all ? all.filter((m) => m.name === params.dishName) : getMenuItemsByName(params.dishName),
    );
    if (items.length === 0) throw notFound();
    return { items };
  },
  head: ({ loaderData, params }) => {
    if (!loaderData) {
      return {
        meta: [{ title: "Prato indisponível — Luku.com" }, { name: "robots", content: "noindex" }],
      };
    }
    return {
      meta: [
        { title: `${params.dishName} — Luku.com` },
        {
          name: "description",
          content: `Veja onde pedir ${params.dishName} — preços e restaurantes que o oferecem.`,
        },
        { property: "og:title", content: `${params.dishName} — Luku.com` },
        { property: "og:image", content: icon },
      ],
    };
  },
  component: DishOverview,
  pendingComponent: DishListPendingSkeleton,
  ...ROUTE_PENDING,
});

function DishOverview() {
  const { items } = Route.useLoaderData();
  // getRestaurant() lê o catálogo real (live-catalog), que chega da API
  // depois do 1º render — sem isto a lista de restaurantes ficava vazia.
  useLiveCatalogVersion();
  const { t } = useTranslation();
  const { excludedIngredients, dietaryRestrictions, cuisinePreferences } = usePreferences();
  const { deviceCoords } = useLocation();
  const distanceKmOf = (o: DishOffering) => distanceFromDeviceKm(deviceCoords, o.restaurant);
  const ownListReason = t("home.dishConflictOwnListReason");

  const dishName = items[0]!.name;
  const commonIngredients = commonIngredientNames(items);
  const prices = items.map((i) => i.price).filter((p): p is number => p != null);
  const minPrice = prices.length ? Math.min(...prices) : null;
  const maxPrice = prices.length ? Math.max(...prices) : null;

  const offerings: DishOffering[] = items
    .map((item) => {
      const restaurant = getRestaurant(item.restaurantId);
      if (!restaurant) return null;
      const conflicts = computeDishConflicts(
        item.ingredients,
        excludedIngredients,
        dietaryRestrictions,
        ownListReason,
      );
      return { item, restaurant, conflicts };
    })
    .filter((o): o is DishOffering => o !== null);

  const ranked = rankDishOfferings(offerings, cuisinePreferences, distanceKmOf);
  const heroImage = ranked[0]?.item.image ?? items[0]!.image;
  const heroDescription = ranked[0]?.item.description ?? items[0]!.description;

  return (
    <PageShell>
      <div className="mx-auto max-w-4xl px-4 pt-6 md:px-6">
        <Link
          to="/cardapio"
          className="inline-flex items-center gap-1 text-sm font-semibold text-muted-foreground hover:text-primary"
        >
          <ChevronLeft className="h-4 w-4" /> Voltar ao cardápio
        </Link>

        <div className="mt-6 grid gap-8 md:grid-cols-2">
          <div className="grid place-items-center rounded-[2rem] bg-surface p-8">
            <img
              src={heroImage}
              alt={dishName}
              width={768}
              height={768}
              className="mx-auto block h-64 w-full max-w-sm object-contain sm:h-80"
            />
          </div>

          <div>
            <h1 className="text-3xl font-extrabold text-primary sm:text-4xl">{dishName}</h1>
            <p className="mt-2 text-lg font-bold text-primary">
              {minPrice == null
                ? t("dishCard.buffetIncluded")
                : minPrice === maxPrice
                  ? formatKz(minPrice)
                  : `${formatKz(minPrice)} – ${formatKz(maxPrice ?? 0)}`}
            </p>
            <p className="mt-3 text-sm leading-relaxed text-muted-foreground">{heroDescription}</p>

            {commonIngredients.length > 0 && (
              <div className="mt-6">
                <p className="text-xs font-bold uppercase tracking-wide text-muted-foreground">
                  Ingredientes comuns entre restaurantes
                </p>
                <div className="mt-2 flex flex-wrap gap-1.5">
                  {commonIngredients.map((name) => (
                    <span
                      key={name}
                      className="rounded-full bg-surface px-3 py-1 text-xs text-foreground"
                    >
                      {name}
                    </span>
                  ))}
                </div>
              </div>
            )}
          </div>
        </div>

        <h2 className="mt-14 text-2xl font-extrabold text-primary">
          Escolha o restaurante ({ranked.length})
        </h2>
        <p className="text-sm text-muted-foreground">
          Ordenado pelas suas preferências, localização e preço.
        </p>

        <div className="mt-5 space-y-3">
          {ranked.map(({ item, restaurant, conflicts }) => (
            <Link
              key={item.id}
              to="/prato/$dishId"
              params={{ dishId: item.id }}
              className="card-soft flex items-center gap-4 p-4 transition-colors hover:border-brand"
            >
              <img
                src={restaurant.coverImage}
                alt=""
                className="h-16 w-16 shrink-0 rounded-xl object-cover"
              />
              <div className="min-w-0 flex-1">
                <div className="flex items-center gap-2">
                  <p className="truncate font-display text-sm font-bold text-foreground">
                    {restaurant.name}
                  </p>
                  {conflicts.length > 0 && (
                    <span
                      aria-label={t("home.dishConflictLabel")}
                      className="grid h-5 w-5 shrink-0 place-items-center rounded-full bg-destructive text-destructive-foreground"
                    >
                      <TriangleAlert className="h-3 w-3" />
                    </span>
                  )}
                </div>
                <p className="truncate text-xs text-muted-foreground">
                  {restaurant.cuisine} · {restaurant.neighborhood}
                </p>
                <div className="mt-1.5 flex flex-wrap items-center gap-3 text-xs text-muted-foreground">
                  {restaurant.reviewCount > 0 && (
                    <span className="flex items-center gap-1 font-semibold text-foreground">
                      <Star className="h-3.5 w-3.5 fill-star text-star" />
                      {restaurant.rating}
                    </span>
                  )}
                  {distanceFromDeviceKm(deviceCoords, restaurant) != null && (
                    <span className="flex items-center gap-1">
                      <MapPin className="h-3.5 w-3.5" />
                      {distanceFromDeviceKm(deviceCoords, restaurant)} km
                    </span>
                  )}
                  {restaurant.isDeliveryAvailable && (
                    <span className="flex items-center gap-1">
                      <Bike className="h-3.5 w-3.5" />
                      {restaurant.estimatedDeliveryMinutes} min
                    </span>
                  )}
                </div>
              </div>
              <div className="flex shrink-0 flex-col items-end gap-1">
                <span className="text-sm font-bold text-primary">
                  {item.isBuffetOnly ? t("dishCard.buffetIncluded") : formatKz(item.price ?? 0)}
                </span>
                <ChevronRight className="h-4 w-4 text-muted-foreground" />
              </div>
            </Link>
          ))}
        </div>
      </div>
    </PageShell>
  );
}
