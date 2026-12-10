<?php

namespace App\Console\Commands;

use App\Models\MenuItem;
use App\Models\RestaurantImport;
use App\Support\RestaurantIndexCache;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Põe "em montra" os restaurantes importados do menus.ao que ainda não têm
 * dono: ficam públicos (cardápio, fotos, horário, mapa), mas SEM pedidos nem
 * reservas (`fulfillment_modes = []`, `accepts_reservations = false`), sem
 * conta de dono, sem subscrição e sem emails — ninguém do lado do
 * restaurante os receberia. Continuam "por ativar" em /sistema/importados:
 * quando o dono aderir, a ativação normal cria a conta e ele liga os pedidos
 * no painel. Restaurantes já ativados ou descartados nunca são tocados.
 *
 *   php artisan menus-ao:showcase --dry-run
 *   php artisan menus-ao:showcase                 (só os que têm fotos de pratos)
 *   php artisan menus-ao:showcase --min-photos=0  (todos)
 *   php artisan menus-ao:showcase --undo          (volta a escondê-los)
 */
class MenusAoShowcase extends Command
{
    protected $signature = 'menus-ao:showcase
        {--min-photos=1 : Só os que têm pelo menos este número de pratos com foto}
        {--undo : Tira da montra (volta a esconder) os que ainda não foram ativados}
        {--dry-run : Só lista, sem gravar}';

    protected $description = 'Publica como montra (sem pedidos nem reservas) os restaurantes importados do menus.ao';

    public function handle(): int
    {
        $undo = (bool) $this->option('undo');
        $dryRun = (bool) $this->option('dry-run');
        $minPhotos = max(0, (int) $this->option('min-photos'));

        $imports = RestaurantImport::query()
            ->with('restaurant')
            ->where('source', RestaurantImport::SOURCE_MENUS_AO)
            ->whereNull('activated_at')
            ->whereNull('discarded_at')
            ->get()
            ->filter(fn (RestaurantImport $i) => $i->restaurant && ! $i->restaurant->trashed());

        $photos = MenuItem::query()
            ->whereIn('restaurant_id', $imports->pluck('restaurant_id'))
            ->whereNotNull('image_url')
            ->where('image_url', '!=', '')
            ->groupBy('restaurant_id')
            ->selectRaw('restaurant_id, count(*) as total')
            ->pluck('total', 'restaurant_id');

        $rows = [];
        $changed = 0;
        $skipped = 0;
        foreach ($imports->sortBy(fn (RestaurantImport $i) => $i->restaurant->name) as $import) {
            $restaurant = $import->restaurant;
            $count = (int) ($photos[$restaurant->id] ?? 0);

            if ($undo) {
                if (! $restaurant->is_published) {
                    continue;
                }
            } elseif ($restaurant->is_published) {
                continue;
            } elseif ($count < $minPhotos) {
                $skipped++;

                continue;
            }

            $rows[] = [$restaurant->name, $restaurant->city, $count];
            $changed++;
            if ($dryRun) {
                continue;
            }

            DB::transaction(function () use ($restaurant, $undo) {
                $restaurant->forceFill($undo
                    // Volta ao estado da importação: escondido e com os
                    // valores por omissão, como antes da montra.
                    ? ['is_published' => false, 'fulfillment_modes' => null, 'accepts_reservations' => true]
                    : ['is_published' => true, 'fulfillment_modes' => [], 'accepts_reservations' => false, 'is_delivery_available' => false]
                )->save();
            });
        }

        if ($rows !== []) {
            $this->table(['Restaurante', 'Cidade', 'Pratos com foto'], $rows);
        }
        if ($changed > 0 && ! $dryRun) {
            RestaurantIndexCache::forget();
        }

        $verb = $undo ? 'escondidos de novo' : 'em montra';
        $this->info(($dryRun ? '[ensaio] ' : '')."{$changed} {$verb}".(! $undo ? "; {$skipped} sem fotos suficientes (ficam escondidos)" : '').'.');

        return self::SUCCESS;
    }
}
