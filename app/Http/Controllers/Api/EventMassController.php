<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\ScopesEvents;
use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\EventType;
use App\Services\Events\MassFaultService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Agrupar y desagrupar eventos en una falla masiva. La regla de negocio vive en MassFaultService; aquí solo se
 * comprueba quién puede y que CADA evento esté en su alcance (no basta con que lo esté la madre).
 */
class EventMassController extends Controller
{
    use ScopesEvents;

    public function __construct(private MassFaultService $mass) {}

    /**
     * POST /events/mass-group
     * Agrupa `event_ids` en `parent_id` (una falla masiva existente) o en una nueva, que se crea con `description`.
     */
    public function group(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->can('events.mass-manage'), 403, 'No puedes agrupar eventos en una falla masiva.');

        $data = $request->validate([
            'event_ids'     => 'required|array|min:1|max:' . MassFaultService::MAX_GROUP,
            'event_ids.*'   => 'integer|distinct',
            'parent_id'     => 'nullable|integer',
            'description'   => 'required_without:parent_id|nullable|string|max:5000',
            'event_type_id' => 'nullable|integer|exists:event_types,id',
        ]);

        $ids = collect($data['event_ids'])->map(fn ($i) => (int) $i)->unique()->values();
        $children = $this->scopeEvents($request, Event::query()->whereIn('events.id', $ids))->get();
        abort_if($children->count() !== $ids->count(), 403, 'Alguno de los eventos no existe o no tienes acceso a él.');

        if (! empty($data['parent_id'])) {
            $parent = $this->scopeEvents($request, Event::query()->where('events.id', $data['parent_id']))->first();
            abort_unless($parent, 403, 'No tienes acceso a la falla masiva indicada.');
        } else {
            $first = $children->first();
            abort_if($children->contains(fn ($c) => $c->site_id !== $first->site_id || (int) $c->system_id !== (int) $first->system_id),
                422, 'Los eventos que se agrupan deben ser del mismo sitio y sistema.');
            $type = EventType::find($data['event_type_id'] ?? $first->event_type_id);
            $parent = $this->mass->createMass(
                $first->site, (int) $first->system_id, $type, trim($data['description']), $user,
                ['source' => 'manual', 'count' => $children->count()],
                [], null, $children->min('occurred_at'),
            );
        }

        $n = $this->mass->group($parent, $children, $user);

        return response()->json([
            'message' => $n === 1 ? 'Se agrupó 1 evento.' : "Se agruparon {$n} eventos.",
            'event'   => $parent->fresh(),
            'folio'   => $parent->folio,
            'grouped' => $n,
        ]);
    }

    /** DELETE /events/{event}/mass-group — saca el evento de su falla masiva. */
    public function ungroup(Request $request, Event $event): JsonResponse
    {
        abort_unless($request->user()->can('events.mass-manage'), 403, 'No puedes modificar una falla masiva.');
        $ok = $this->scopeEvents($request, Event::query()->where('events.id', $event->id))->exists();
        abort_unless($ok, 403, 'No tienes acceso a este evento.');

        $this->mass->ungroup($event, $request->user());

        return response()->json(['message' => 'El evento se quitó de la falla masiva.', 'event' => $event->fresh()]);
    }
}
