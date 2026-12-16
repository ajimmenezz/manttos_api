<?php

namespace App\Services\Events;

use App\Models\Event;
use App\Models\EventAffectedDevice;
use App\Models\EventStatus;
use App\Models\EventStatusHistory;
use App\Models\EventType;
use App\Models\Site;
use App\Models\User;
use App\Support\EventFolio;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Fallas masivas: una sola incidencia para las fallas que comparten causa.
 *
 * Reglas que conviene no aflojar:
 *  - Todo lo agrupado es del MISMO sitio y sistema que la madre. Una causa no cruza sitios, y mezclarlos rompería
 *    el alcance por rol (quien ve la madre vería eventos de un sitio que no le toca).
 *  - Una falla masiva no se agrupa dentro de otra: un solo nivel. Así «cerrar la madre» siempre sabe qué cerrar.
 *  - Al cerrar la madre se cierran sus agrupados ABIERTOS con el mismo estado, sin pasar por el flujo de cada uno:
 *    la causa ya se documentó una vez, y exigir el formulario de 179 eventos es justo lo que se quiere evitar.
 *    Queda una nota en el historial de cada uno que dice por qué.
 */
class MassFaultService
{
    /** Tope de eventos que se agrupan en una sola operación. */
    public const MAX_GROUP = 500;

    /**
     * Crea la incidencia madre. `$origin` describe de dónde salió (clss o manual, panel, lazo, edificio, conteo).
     *
     * @param  array<string,mixed>  $origin
     * @param  array<int,array<string,mixed>>  $affected  dispositivos afectados (device_id?, label, panel, lazo…)
     */
    public function createMass(Site $site, int $systemId, EventType $type, string $description, ?User $actor,
                               array $origin, array $affected = [], ?string $sourceRef = null, ?\DateTimeInterface $occurredAt = null): Event
    {
        $status = EventStatus::where('key', 'pendiente_captura')->first()
            ?? EventStatus::where('is_initial', true)->orderBy('sort_order')->first();
        abort_if(! $status, 422, 'No hay estados configurados.');

        return DB::transaction(function () use ($site, $systemId, $type, $description, $actor, $origin, $affected, $sourceRef, $occurredAt, $status) {
            $event = Event::create([
                'folio'         => EventFolio::next($site->client),
                'source_ref'    => $sourceRef,
                'client_id'     => $site->client_id,
                'site_id'       => $site->id,
                'system_id'     => $systemId,
                'event_type_id' => $type->id,
                'status_id'     => $status->id,
                'priority'      => in_array($type->default_priority, Event::PRIORITIES, true) ? $type->default_priority : 'alta',
                'priority_auto' => false,
                'is_mass'       => true,
                'mass_origin'   => $origin,
                'description'   => $description,
                'created_by'    => $actor?->id,
                'occurred_at'   => $occurredAt ?? now(),
            ]);

            EventStatusHistory::create([
                'event_id' => $event->id, 'from_status_id' => null, 'to_status_id' => $status->id,
                'user_id' => $actor?->id, 'note' => 'Falla masiva creada', 'created_at' => now(),
            ]);

            $this->addAffected($event, $affected);

            return $event;
        });
    }

    /**
     * Agrupa `$children` dentro de `$parent`. Devuelve cuántos quedaron agrupados.
     *
     * @param  Collection<int,Event>  $children
     */
    public function group(Event $parent, Collection $children, ?User $actor): int
    {
        abort_if($parent->parent_event_id !== null, 422, 'Un evento agrupado no puede recibir otros eventos.');
        abort_if($children->count() > self::MAX_GROUP, 422, 'Se pueden agrupar hasta ' . self::MAX_GROUP . ' eventos a la vez.');

        foreach ($children as $c) {
            abort_if($c->id === $parent->id, 422, 'Un evento no puede agruparse en sí mismo.');
            abort_if($c->is_mass, 422, "El evento {$c->folio} ya es una falla masiva; no se puede agrupar dentro de otra.");
            abort_if($c->site_id !== $parent->site_id || (int) $c->system_id !== (int) $parent->system_id, 422,
                "El evento {$c->folio} es de otro sitio o sistema que la falla masiva {$parent->folio}.");
        }

        return DB::transaction(function () use ($parent, $children, $actor) {
            if (! $parent->is_mass) {
                $parent->update(['is_mass' => true, 'mass_origin' => $parent->mass_origin ?? ['source' => 'manual']]);
            }

            $n = 0;
            foreach ($children as $c) {
                if ($c->parent_event_id === $parent->id) {
                    continue;
                }
                $c->update(['parent_event_id' => $parent->id]);
                EventStatusHistory::create([
                    'event_id' => $c->id, 'from_status_id' => $c->status_id, 'to_status_id' => $c->status_id,
                    'user_id' => $actor?->id, 'note' => "Agrupado en la falla masiva {$parent->folio}", 'created_at' => now(),
                ]);
                $n++;
            }

            // Los dispositivos de los eventos agrupados cuentan como afectados (sin duplicar).
            $this->addAffected($parent, $children->filter(fn ($c) => $c->device_id)
                ->map(fn ($c) => ['device_id' => $c->device_id, 'occurred_at' => $c->occurred_at])->values()->all());

            if ($n > 0) {
                EventStatusHistory::create([
                    'event_id' => $parent->id, 'from_status_id' => $parent->status_id, 'to_status_id' => $parent->status_id,
                    'user_id' => $actor?->id, 'note' => $n === 1 ? 'Se agrupó 1 evento' : "Se agruparon {$n} eventos", 'created_at' => now(),
                ]);
            }

            return $n;
        });
    }

    /** Saca un evento de su falla masiva. */
    public function ungroup(Event $child, ?User $actor): void
    {
        $parent = $child->parent;
        abort_if(! $parent, 422, 'El evento no pertenece a ninguna falla masiva.');

        DB::transaction(function () use ($child, $parent, $actor) {
            $child->update(['parent_event_id' => null]);
            EventStatusHistory::create([
                'event_id' => $child->id, 'from_status_id' => $child->status_id, 'to_status_id' => $child->status_id,
                'user_id' => $actor?->id, 'note' => "Se quitó de la falla masiva {$parent->folio}", 'created_at' => now(),
            ]);
            EventStatusHistory::create([
                'event_id' => $parent->id, 'from_status_id' => $parent->status_id, 'to_status_id' => $parent->status_id,
                'user_id' => $actor?->id, 'note' => "Se quitó el evento {$child->folio}", 'created_at' => now(),
            ]);
        });
    }

    /**
     * Cierra en cascada los agrupados abiertos cuando la madre pasa a un estado terminal. Devuelve cuántos cerró.
     */
    /**
     * @param  callable|null  $scope  recibe el query de los hijos y lo recorta al alcance de quien cierra; un hijo
     *                                que esa persona no alcanza se queda abierto (se cierra por su cuenta).
     */
    public function cascadeClose(Event $parent, EventStatus $target, ?User $actor, ?callable $scope = null): int
    {
        if (! $parent->is_mass || ! $target->is_terminal) {
            return 0;
        }
        $terminal = EventStatus::where('is_terminal', true)->pluck('id');
        $query = $parent->children()->getQuery()->whereNotIn('events.status_id', $terminal)->whereNull('events.archived_at');
        $open = ($scope ? $scope($query) : $query)->get();
        if ($open->isEmpty()) {
            return 0;
        }

        DB::transaction(function () use ($open, $parent, $target, $actor) {
            foreach ($open as $c) {
                $from = $c->status_id;
                $c->update(['status_id' => $target->id]);
                EventStatusHistory::create([
                    'event_id' => $c->id, 'from_status_id' => $from, 'to_status_id' => $target->id,
                    'user_id' => $actor?->id, 'note' => "Cerrado con la falla masiva {$parent->folio}", 'created_at' => now(),
                ]);
            }
            // Los afectados sin restablecimiento registrado se dan por restablecidos al cerrar la causa.
            $parent->affectedDevices()->whereNull('restored_at')->update(['restored_at' => now()]);
        });

        return $open->count();
    }

    /** Agrega dispositivos afectados sin repetir los que ya están por `device_id`. */
    public function addAffected(Event $parent, array $rows): int
    {
        if ($rows === []) {
            return 0;
        }
        $existing = $parent->affectedDevices()->whereNotNull('device_id')->pluck('device_id')->flip();
        $n = 0;
        foreach ($rows as $r) {
            $deviceId = $r['device_id'] ?? null;
            if ($deviceId && $existing->has($deviceId)) {
                continue;
            }
            EventAffectedDevice::create([
                'event_id'    => $parent->id,
                'device_id'   => $deviceId,
                'label'       => isset($r['label']) ? mb_substr((string) $r['label'], 0, 190) : null,
                'panel'       => isset($r['panel']) ? mb_substr((string) $r['panel'], 0, 40) : null,
                'lazo'        => isset($r['lazo']) ? mb_substr((string) $r['lazo'], 0, 40) : null,
                'direccion'   => isset($r['direccion']) ? mb_substr((string) $r['direccion'], 0, 40) : null,
                'tipo'        => isset($r['tipo']) ? mb_substr((string) $r['tipo'], 0, 120) : null,
                'occurred_at' => $r['occurred_at'] ?? null,
                'restored_at' => $r['restored_at'] ?? null,
            ]);
            if ($deviceId) {
                $existing->put($deviceId, true);
            }
            $n++;
        }
        return $n;
    }
}
