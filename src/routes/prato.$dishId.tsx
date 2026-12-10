import { createFileRoute, Link, notFound } from "@tanstack/react-router";
import { ChevronLeft, Minus, Plus, Salad, Star, TriangleAlert } from "lucide-react";
import { useEffect, useState } from "react";
import icon from "@/assets/icon.png";
import { DishCard } from "@/components/dish-card";
import { LazyImage } from "@/components/lazy-image";
import { ROUTE_PENDING, DishPendingSkeleton } from "@/components/route-pending";
import { PageShell } from "@/components/site-shell";
import { fetchApiMenuItem } from "@/data/api-restaurants";
import { getMenuItem, getRestaurant, getRestaurantsOfferingDish } from "@/data/helpers";
import { recordDishSignal } from "@/lib/taste-signals";
import type { SelectedIngredient } from "@/data/types";
import { useMenuItems } from "@/data/use-menu-items";
import { hasRealBackend } from "@/lib/api-client";
import { useAddToBill } from "@/lib/bill";
import { formatKz } from "@/lib/format";
import { useMenuAdmin } from "@/lib/menu-admin";
import { usePreferences } from "@/lib/preferences";
import { useRestaurantStatus } from "@/lib/restaurant-status";
import { formatDishConflicts, useDishConflicts } from "@/lib/use-dish-conflicts";
import { useTranslation } from "@/i18n";
import { liveMenuItem, useLiveCatalogVersion } from "@/data/live-catalog";

export const Route = createFileRoute("/prato/$dishId")({
  // Assíncrono (TanStack Router já trata isto nativamente, mesmo padrão de
  // `/restaurantes/$id`) — sem isto, `getMenuItem` (só o catálogo mock)
  // nunca encontrava um prato criado a sério com o backend real, e a
  // página dava 404 SEMPRE que se clicava num prato de verdade.
  //
  // Prato já em memória (a lista de onde se tocou acabou de o trazer, com
  // os mesmos campos do detalhe) → abre logo, sem esperar pela API — em
  // rede móvel essa espera era 1–2s de página parada após o toque.
  loader: async ({ params }) => {
    const cached = hasRealBackend ? liveMenuItem(params.dishId) : undefined;
    const item =
      cached ??
      (hasRealBackend ? await fetchApiMenuItem(params.dishId) : getMenuItem(params.dishId));
    if (!item) throw notFound();
    return { item };
  },
  head: ({ loaderData }) => {
    if (!loaderData) {
      return {
        meta: [{ title: "Prato indisponível — Luku.com" }, { name: "robots", content: "noindex" }],
      };
    }
    const { item } = loaderData;
    const restaurantName = getRestaurant(item.restaurantId)?.name ?? "Luku.com";
    return {
      meta: [
        { title: `${item.name} — ${restaurantName} | Luku.com` },
        { name: "description", content: item.description },
        { property: "og:title", content: `${item.name} — ${restaurantName}` },
        { property: "og:description", content: item.description },
        { property: "og:image", content: item.image },
      ],
    };
  },
  component: DishDetail,
  pendingComponent: DishPendingSkeleton,
  ...ROUTE_PENDING,
});

function DishDetail() {
  const { item } = Route.useLoaderData();
  // Restaurante deste prato e "outros restaurantes com este prato" vêm do
  // catálogo real (live-catalog) — redesenha quando ele chega.
  useLiveCatalogVersion();
  const restaurant = getRestaurant(item.restaurantId);
  const addToBill = useAddToBill();
  const { t } = useTranslation();
  const { isAvailable } = useMenuAdmin();
  const restaurantStatus = useRestaurantStatus(item.restaurantId);
  const { excludedIngredients, dietaryRestrictions } = usePreferences();
  const [qty, setQty] = useState(1);

  // "Algoritmo Luku": abrir um prato é sinal de interesse (só neste
  // aparelho — ver @/lib/taste-signals). Uma vez por prato aberto.
  useEffect(() => {
    recordDishSignal("view", item, getRestaurant(item.restaurantId)?.cuisine);
    // eslint-disable-next-line react-hooks/exhaustive-deps -- um registo por prato, não a cada re-render
  }, [item.id]);

  const restaurantPaused = !restaurantStatus.available;
  const available = item.isAvailable && isAvailable(item.id) && restaurantStatus.available;

  const conflicts = useDishConflicts(item);
  const hasAnyRestriction = excludedIngredients.length > 0 || dietaryRestrictions.length > 0;

  const removableFree = item.ingredients.filter((i) => i.removable && !i.extraPrice);
  const extras = item.ingredients.filter((i) => i.extraPrice);

  const [selected, setSelected] = useState<SelectedIngredient[]>(() => [
    ...removableFree.map((i) => ({ id: i.id, name: i.name, included: true })),
    ...extras.map((i) => ({ id: i.id, name: i.name, included: false })),
  ]);

  const toggle = (id: string) =>
    setSelected((prev) => prev.map((s) => (s.id === id ? { ...s, included: !s.included } : s)));

  const extraTotal = extras.reduce((sum, i) => {
    const isOn = selected.find((s) => s.id === i.id)?.included;
    return isOn ? sum + (i.extraPrice ?? 0) : sum;
  }, 0);
  const unit = (item.price ?? 0) + extraTotal;

  const otherRestaurants = getRestaurantsOfferingDish(item.name, item.restaurantId);
  const { items: menuItems } = useMenuItems();
  const related = menuItems.filter((m) => m.id !== item.id).slice(0, 4);

  return (
    <PageShell>
      <div className="mx-auto max-w-6xl px-4 pt-6 md:px-6">
        <Link
          to="/cardapio"
          className="inline-flex items-center gap-1 text-sm font-semibold text-muted-foreground hover:text-primary"
        >
          <ChevronLeft className="h-4 w-4" /> Voltar ao cardápio
        </Link>

        <div className="mt-6 grid gap-8 md:grid-cols-2">
          <div className="relative mx-auto h-72 w-full max-w-sm overflow-hidden rounded-[2rem] bg-surface sm:h-96 md:max-w-none">
            <LazyImage
              src={item.image}
              alt={item.name}
              width={768}
              height={768}
              widths={[400, 640, 900]}
              sizes="(min-width: 768px) 45vw, 100vw"
              priority
              className="h-full w-full object-cover"
            />
          </div>

          <div>
            <p className="text-sm font-semibold text-brand">{restaurant?.name}</p>
            <h1 className="mt-1 text-3xl font-extrabold text-primary sm:text-4xl">{item.name}</h1>
            {/* Sem avaliações ou sem tempo de preparo (pratos importados,
                restaurantes novos), não mostra "★ 0" nem "0 min". */}
            <div className="mt-3 flex items-center gap-3 text-sm text-muted-foreground">
              {(restaurant?.reviewCount ?? 0) > 0 && (
                <span className="flex items-center gap-1 font-semibold text-foreground">
                  <Star className="h-4 w-4 fill-star text-star" />
                  {restaurant?.rating}
                </span>
              )}
              {item.prepTimeMinutes > 0 && <span>{item.prepTimeMinutes} min de preparo</span>}
              {item.portionInfo && <span>{item.portionInfo}</span>}
            </div>
            <p className="mt-4 text-sm leading-relaxed text-muted-foreground">{item.description}</p>

            {conflicts.length > 0 ? (
              <div className="mt-4 flex items-start gap-2 rounded-xl border border-destructive/30 bg-destructive/5 p-3 text-sm text-foreground">
                <TriangleAlert className="mt-0.5 h-4 w-4 shrink-0 text-destructive" />
                <span>{formatDishConflicts(conflicts, t)}</span>
              </div>
            ) : (
              !hasAnyRestriction && (
                <Link
                  to="/preferencias"
                  className="mt-4 flex items-center gap-2 rounded-xl border border-dashed border-border p-3 text-xs font-semibold text-muted-foreground transition-colors hover:border-brand hover:text-brand"
                >
                  <Salad className="h-4 w-4 shrink-0" />
                  {t("search.dietaryCta")}
                </Link>
              )
            )}

            {removableFree.length > 0 && (
              <div className="mt-7">
                <h2 className="font-display text-lg font-bold text-primary">
                  {t("dishDetail.ingredientsTitle")}
                </h2>
                <p className="text-xs text-muted-foreground">{t("dishDetail.ingredientsHint")}</p>
                <div className="mt-3 flex flex-wrap gap-2">
                  {removableFree.map((ing) => {
                    const on = selected.find((s) => s.id === ing.id)?.included ?? true;
                    return (
                      <button
                        key={ing.id}
                        type="button"
                        onClick={() => toggle(ing.id)}
                        className={`rounded-full border px-3 py-1.5 text-xs font-semibold transition-colors ${
                          on
                            ? "border-brand bg-brand/5 text-foreground"
                            : "border-border bg-card text-muted-foreground line-through"
                        }`}
                      >
                        {ing.name}
                      </button>
                    );
                  })}
                </div>
              </div>
            )}

            {extras.length > 0 && (
              <div className="mt-7">
                <h2 className="font-display text-lg font-bold text-primary">
                  {t("dishDetail.extrasTitle")}
                </h2>
                <div className="mt-3 space-y-2">
                  {extras.map((extra) => {
                    const on = selected.find((s) => s.id === extra.id)?.included ?? false;
                    return (
                      <button
                        key={extra.id}
                        type="button"
                        onClick={() => toggle(extra.id)}
                        className={`grid w-full grid-cols-[auto_minmax(0,1fr)_auto] items-center gap-3 rounded-xl border p-3 text-left transition-colors ${
                          on ? "border-brand bg-brand/5" : "border-border bg-card"
                        }`}
                      >
                        <span
                          className={`grid h-5 w-5 shrink-0 place-items-center rounded-md border ${
                            on ? "border-brand bg-brand text-brand-foreground" : "border-border"
                          }`}
                        >
                          {on && <Plus className="h-3 w-3 rotate-45" />}
                        </span>
                        <span className="min-w-0 truncate text-sm font-medium">{extra.name}</span>
                        <span className="shrink-0 text-sm font-semibold text-primary">
                          +{formatKz(extra.extraPrice ?? 0)}
                        </span>
                      </button>
                    );
                  })}
                </div>
              </div>
            )}

            {item.isBuffetOnly ? (
              <div className="mt-8 rounded-xl border border-dashed border-border bg-surface p-4 text-sm font-semibold text-foreground">
                {t("dishCard.buffetIncluded")}
              </div>
            ) : (
              <div className="mt-8 grid grid-cols-[auto_minmax(0,1fr)] items-center gap-4">
                <div className="flex shrink-0 items-center gap-3 rounded-xl border border-border bg-card p-2">
                  <button
                    type="button"
                    aria-label="Diminuir quantidade"
                    onClick={() => setQty((q) => Math.max(1, q - 1))}
                    className="grid h-8 w-8 place-items-center rounded-lg bg-surface"
                  >
                    <Minus className="h-4 w-4" />
                  </button>
                  <span className="w-6 text-center font-bold">{qty}</span>
                  <button
                    type="button"
                    aria-label="Aumentar quantidade"
                    onClick={() => setQty((q) => q + 1)}
                    className="grid h-8 w-8 place-items-center rounded-lg bg-primary text-primary-foreground"
                  >
                    <Plus className="h-4 w-4" />
                  </button>
                </div>
                <button
                  type="button"
                  disabled={!available}
                  onClick={() => {
                    for (let i = 0; i < qty; i++)
                      addToBill(item.restaurantId, item.id, item.name, selected);
                  }}
                  className="min-w-0 truncate rounded-xl bg-brand px-5 py-3.5 text-sm font-bold text-brand-foreground transition-opacity hover:opacity-90 disabled:pointer-events-none disabled:opacity-40"
                >
                  {restaurantPaused
                    ? t("dishDetail.restaurantPaused")
                    : available
                      ? `${t("dishDetail.addToOrder")} · ${formatKz(unit * qty)}`
                      : t("dishDetail.unavailable")}
                </button>
              </div>
            )}

            {otherRestaurants.length > 0 && (
              <div className="mt-8 rounded-xl border border-border bg-surface p-4">
                <p className="text-xs font-semibold text-muted-foreground">
                  {t("dishDetail.alsoAvailableAt")}
                </p>
                <div className="mt-2 space-y-2">
                  {otherRestaurants.map((r) => (
                    <Link
                      key={r.id}
                      to="/cardapio"
                      search={{ restaurante: r.id }}
                      className="flex items-center gap-2 text-sm font-semibold text-brand hover:underline"
                    >
                      {r.name}{" "}
                      <span className="text-muted-foreground">{t("dishDetail.viewHere")}</span>
                    </Link>
                  ))}
                </div>
              </div>
            )}
          </div>
        </div>

        <h2 className="mt-16 text-2xl font-extrabold text-primary">
          {t("dishDetail.alsoLikeTitle")}
        </h2>
        <div className="mt-5 grid grid-cols-2 gap-4 lg:grid-cols-4">
          {related.map((m) => (
            <DishCard key={m.id} item={m} />
          ))}
        </div>
      </div>
    </PageShell>
  );
}
