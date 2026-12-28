<?php

declare(strict_types=1);

namespace DontStarve;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Pterodactyl\Models\Server;

final class ModsController extends Controller
{
    use Guards;

    public function index(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'mods', ...self::READ);
        $mods = new Mods($place);

        return new JsonResponse(['state' => (new Console($server))->state(), 'open' => $this->allowed($server), 'mods' => $mods->all(), 'collections' => $mods->collections(), 'trouble' => $mods->trouble, 'mark' => $mods->mark, 'worlds' => count($place->folders()), 'before' => Keep::all($place->files, 'mods')]);
    }

    private function allowed(Server $server): bool
    {
        return Allowed::limit($server, 'mods', true) !== false;
    }

    public function options(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'mods', ...self::READ);
        $name = (string) $request->validate(['name' => ['required', 'string', 'max:100']])['name'];

        return new JsonResponse(new Mods($place)->options($name));
    }

    /** What stands behind a number or an address: one mod, or the mods of a collection. */
    public function find(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'mods', ...self::READ);
        $id = Workshop::id((string) $request->validate(['typed' => ['required', 'string', 'max:500']])['typed']) ?? throw new Refused('mod_number', 422);
        $ids = Workshop::collection($id) ?: [$id];
        $about = Workshop::about($ids);
        throw_if($about === [], new Refused('steam', 503));
        $mods = [];
        foreach ($ids as $one) {
            isset($about[$one]) && $mods[] = ['id' => $one, 'name' => $about[$one]['name'], 'fits' => $about[$one]['fits'], 'side' => $about[$one]['side']];
        }
        throw_if($mods === [], new Refused('mod_unknown', 404));

        return new JsonResponse(['mods' => $mods]);
    }

    public function save(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'mods', ...self::WRITE);
        $data = $request->validate(['add' => ['nullable', 'array', 'list', 'max:100'], 'add.*' => ['string', 'distinct', 'max:15'], 'drop' => ['nullable', 'array', 'list', 'max:100'], 'drop.*' => ['string', 'distinct', 'max:100'], 'on' => ['nullable', 'array', 'max:400'], 'on.*' => ['boolean:strict']]);
        $set = self::sent($request, 'set') ?? [];
        throw_unless(is_array($set) && count($set) <= 20 && array_all($set, fn (mixed $one): bool => is_array($one) && count($one) <= 300 && array_all($one, fn (mixed $one): bool => is_scalar($one))), new Refused('value', 422));
        $want = array_filter(['add' => $data['add'] ?? [], 'drop' => $data['drop'] ?? [], 'on' => $data['on'] ?? [], 'set' => $set]);
        throw_if($want === [], new Refused('value', 422));
        // Without more mods allowed, only fewer of them.
        throw_if((isset($want['add']) || in_array(true, $want['on'] ?? [], true)) && ! $this->allowed($server), new Refused('plan', 403));
        $mods = new Mods($place);
        throw_unless($request->input('mark') === $mods->mark, new Refused('changed'));
        $names = [];
        $about = Workshop::about($want['add'] ?? []);
        foreach ($want['add'] ?? [] as $id) {
            throw_unless(Workshop::number($id), new Refused('mod_number', 422));
            throw_unless(array_key_exists($id, $about), new Refused('steam', 503));
            throw_if($about[$id] === null, new Refused('mod_unknown', 404));
            throw_unless($about[$id]['fits'], new Refused('mod_other', 422, ['name' => $about[$id]['name']]));
            // One that only changes what a player sees does nothing on a server.
            throw_if($about[$id]['side'] === 'player', new Refused('mod_player', 422, ['name' => $about[$id]['name']]));
            $names[] = $about[$id]['name'];
        }
        throw_if($mods->plan($want) === [], new Refused('nothing'));
        foreach (array_unique(array_map(strval(...), [...($want['drop'] ?? []), ...array_keys($want['on'] ?? []), ...array_keys($want['set'] ?? [])])) as $name) {
            $id = Mods::number($name);
            $names[] = $id === null ? $name : Workshop::about([$id])[$id]['name'] ?? $name;
        }

        return $this->put($request, $server, 'mods', 'mods', ['type' => 'mods', 'want' => $want, 'mark' => $mods->mark], ['name' => implode(', ', array_slice($names, 0, 5)), 'count' => count($names)]);
    }
}
