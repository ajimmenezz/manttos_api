<?php

namespace App\Console\Commands;

use App\Models\Device;
use App\Models\Event;
use App\Models\EventType;
use App\Models\Site;
use App\Models\User;
use App\Services\Events\MassFaultService;
use App\Services\Integrations\IntegrationManager;
use App\Services\Notifications\Notifier;
use App\Support\EventAudience;
use App\Support\ExecutionDate;
use App\Support\NotificationType;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Detecta fallas masivas en lo que reporta CLSS: muchas fallas del MISMO panel y lazo dentro de una ventana corta
 * (un lazo en corto, una fuente caída) y las registra como UNA incidencia de falla masiva con la lista de
 * dispositivos afectados.
 *
 * Idempotente: cada ráfaga lleva `source_ref = clss:<edificio>:<panel>:<lazo>:<inicio>`; si ya existe, no se
 * vuelve a crear. CLSS sincroniza cada 2 h, así que una ráfaga llega completa: no hace falta irla engordando.
 */
class ClssMassFaults extends Command
{
    protected $signature = 'clss:fallas-masivas {--dias=1 : Días hacia atrás que se revisan} {--dry-run : Solo informa, no crea nada}';

    protected $description = 'Agrupa en una incidencia de falla masiva las ráfagas de fallas de CLSS del mismo panel y lazo';

    /** Clases de CLSS que cuentan como falla (códigos crudos del tablero). */
    private const CLASES = ['Trouble', 'Non-Fire Trouble'];

    /** Páginas de 5000 que se leen como máximo en una corrida. */
    private const MAX_PAGINAS = 10;

    public function handle(IntegrationManager $integrations, MassFaultService $mass): int
    {
        $config = $integrations->resolveConfig('clss', null);
        if (! $config || ! filter_var($config->conf('mass_enabled'), FILTER_VALIDATE_BOOL)) {
            $this->info('La detección de fallas masivas está apagada en la integración CLSS.');
            return self::SUCCESS;
        }

        $threshold = max(2, (int) ($config->conf('mass_threshold') ?: 10));
        $window    = max(10, (int) ($config->conf('mass_window') ?: 120));
        $type      = EventType::find((int) $config->conf('mass_event_type_id'));
        $systemId  = (int) $config->conf('mass_system_id');
        if (! $type || $systemId <= 0) {
            $this->error('Falta configurar el tipo de evento y el sistema de las fallas masivas en la integración CLSS.');
            return self::FAILURE;
        }
        $actor = $this->actor((string) $config->conf('mass_user_email'));
        if (! $actor) {
            $this->error('No hay usuario a cuyo nombre registrar las fallas masivas.');
            return self::FAILURE;
        }

        $rows = $this->fetch($integrations, max(0, (int) $this->option('dias')));
        if ($rows === null) {
            $this->error('No se pudo leer el detalle de eventos del tablero CLSS.');
            return self::FAILURE;
        }

        $fields = [
            'panel'     => (string) $config->conf('mass_field_panel'),
            'lazo'      => (string) $config->conf('mass_field_lazo'),
            'direccion' => (string) $config->conf('mass_field_direccion'),
        ];

        $created = 0;
        $bursts  = 0;
        foreach ($this->bursts($rows, $threshold, $window) as $burst) {
            $bursts++;
            $first = $burst->first();
            $start = Carbon::parse($first['inicio']);
            $ref   = sprintf('clss:%s:%s:%s:%s', $first['edificio_id'], $first['panel'] ?: '-', $first['lazo'] ?? '-', $start->utc()->format('YmdHis'));
            if (Event::where('source_ref', $ref)->exists()) {
                continue;
            }
            $site = Site::with('client')->find((int) $first['site_id']);
            if (! $site || ! $site->client) {
                continue;
            }

            $end  = Carbon::parse($burst->last()['inicio']);
            $loop = $first['lazo'] !== null && $first['lazo'] !== '' ? ", lazo {$first['lazo']}" : '';
            $desc = sprintf('Falla masiva detectada por CLSS: %d fallas del panel %s%s%s entre las %s y las %s.',
                $burst->count(), $first['panel'] ?: 'sin nombre', $loop,
                $first['edificio'] ? " ({$first['edificio']})" : '',
                ExecutionDate::local($start)->format('H:i:s'), ExecutionDate::local($end)->format('H:i:s'));

            $this->line("{$site->name}: {$burst->count()} fallas · panel {$first['panel']}{$loop} · " . ExecutionDate::local($start)->format('Y-m-d H:i:s'));
            if ($this->option('dry-run')) {
                continue;
            }

            $index = $this->deviceIndex($site->id, $systemId, $fields);
            $affected = $burst->map(fn ($r) => [
                'device_id'   => $index[$this->key(
                    $fields['panel'] !== '' ? $r['panel'] : null,
                    $fields['lazo'] !== '' ? $r['lazo'] : null,
                    $r['direccion'],
                )] ?? null,
                'label'       => trim(($r['etiqueta'] ?? '') ?: ($r['tipo'] ?? '')),
                'panel'       => $r['panel'],
                'lazo'        => $r['lazo'],
                'direccion'   => $r['direccion'],
                'tipo'        => $r['tipo'],
                'occurred_at' => Carbon::parse($r['inicio']),
                'restored_at' => $r['restablecido'] ? Carbon::parse($r['restablecido']) : null,
            ])->values()->all();

            $event = $mass->createMass($site, $systemId, $type, $desc, $actor, [
                'source'    => 'clss',
                'edificio'  => $first['edificio'],
                'panel'     => $first['panel'],
                'lazo'      => $first['lazo'],
                'count'     => $burst->count(),
                'desde'     => $start->toIso8601String(),
                'hasta'     => $end->toIso8601String(),
            ], $affected, $ref, $start);
            $created++;

            app(Notifier::class)->send(
                EventAudience::interested($event),
                NotificationType::EVENT_CREATED,
                ['event_id' => $event->id, 'folio' => $event->folio, 'site' => $site->name, 'actor_id' => $actor->id, 'actor_name' => 'CLSS'],
                "Falla masiva {$event->folio}",
                Str::limit($desc, 120),
                null,
            );
        }

        $this->info("Ráfagas encontradas: {$bursts}. Fallas masivas nuevas: {$created}.");
        return self::SUCCESS;
    }

    /** Filas de fallas del periodo, de todas las páginas. Null si el tablero no responde. */
    private function fetch(IntegrationManager $integrations, int $dias): ?array
    {
        $hoy = ExecutionDate::local(now());
        $rows = [];
        for ($pagina = 1; $pagina <= self::MAX_PAGINAS; $pagina++) {
            $r = $integrations->query('clss', null, 'eventos/detalle', [
                'desde'      => $hoy->copy()->subDays($dias)->toDateString(),
                'hasta'      => $hoy->toDateString(),
                'clase'      => implode('|', self::CLASES),
                'pagina'     => $pagina,
                'por_pagina' => 5000,
            ]);
            if (! ($r['available'] ?? false)) {
                return $pagina === 1 ? null : $rows;
            }
            $filas = $r['data']['filas'] ?? [];
            array_push($rows, ...$filas);
            if (count($rows) >= (int) ($r['data']['total'] ?? 0) || $filas === []) {
                break;
            }
        }
        return $rows;
    }

    /**
     * Agrupa por sitio + edificio + panel + lazo y parte cada grupo en ráfagas: fallas cuyo inicio cae dentro de
     * `$window` segundos desde la primera. Devuelve solo las que alcanzan el umbral.
     *
     * @return Collection<int,Collection<int,array>>
     */
    private function bursts(array $rows, int $threshold, int $window): Collection
    {
        $out = collect();
        collect($rows)
            ->filter(fn ($r) => ! empty($r['site_id']) && ! empty($r['inicio']) && in_array($r['clase_id'] ?? null, self::CLASES, true))
            ->groupBy(fn ($r) => implode('|', [$r['site_id'], $r['edificio_id'] ?? '', $r['panel'] ?? '', $r['lazo'] ?? '']))
            ->each(function (Collection $group) use ($threshold, $window, $out) {
                $sorted = $group->sortBy('inicio')->values();
                $burst = collect();
                $start = null;
                foreach ($sorted as $r) {
                    $t = Carbon::parse($r['inicio']);
                    if ($start && $t->diffInSeconds($start, true) > $window) {
                        if ($burst->count() >= $threshold) {
                            $out->push($burst);
                        }
                        $burst = collect();
                        $start = null;
                    }
                    $start ??= $t;
                    $burst->push($r);
                }
                if ($burst->count() >= $threshold) {
                    $out->push($burst);
                }
            });
        return $out;
    }

    /** Índice panel|lazo|dirección → id de dispositivo del sitio y sistema, según los campos configurados. */
    private function deviceIndex(int $siteId, int $systemId, array $fields): array
    {
        if ($fields['direccion'] === '') {
            return [];
        }
        $index = [];
        Device::query()
            ->whereNull('archived_at')
            ->whereHas('directory', fn ($q) => $q->where('site_id', $siteId)->where('catalog_id', $systemId))
            ->get(['id', 'custom_fields'])
            ->each(function (Device $d) use (&$index, $fields) {
                $cf = is_array($d->custom_fields) ? $d->custom_fields : (json_decode((string) $d->custom_fields, true) ?: []);
                $key = $this->key(
                    $fields['panel'] !== '' ? ($cf[$fields['panel']] ?? null) : null,
                    $fields['lazo'] !== '' ? ($cf[$fields['lazo']] ?? null) : null,
                    $cf[$fields['direccion']] ?? null,
                );
                $index[$key] ??= $d->id;
            });
        return $index;
    }

    /** Llave normalizada: mayúsculas, sin espacios y sin ceros a la izquierda en los números («N01» = «N1»). */
    private function key($panel, $lazo, $direccion): string
    {
        $n = fn ($v) => preg_replace_callback('/\d+/', fn ($m) => (string) (int) $m[0],
            strtoupper(preg_replace('/\s+/', '', (string) ($v ?? ''))));
        return $n($panel) . '|' . $n($lazo) . '|' . $n($direccion);
    }

    private function actor(string $email): ?User
    {
        if ($email !== '') {
            return User::where('email', $email)->first();
        }
        return User::role('superadmin')->orderBy('id')->first();
    }
}
