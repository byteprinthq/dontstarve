<?php

declare(strict_types=1);

namespace DontStarve;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Pterodactyl\Models\Server;

final class PlayersController extends Controller
{
    use Guards;

    /** What each act needs of our own rights, and which list it changes. */
    private const array ACTS = ['kick' => ['players', null], 'ban' => ['players', 'block'], 'unban' => ['players', 'block'], 'keep' => ['players', 'white'], 'unkeep' => ['players', 'white'], 'admin' => ['admins', 'admin'], 'unadmin' => ['admins', 'admin']];

    private const array LENGTHS = ['hour' => 3600, 'day' => 86_400, 'week' => 604_800, 'month' => 2_592_000, 'ever' => null];

    public function index(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'players');
        $user = $request->user();
        $state = (new Console($server))->state();
        $speaks = $user->can('control.console', $server);
        // The console is asked only when somebody looks: every question is a line in it.
        $look = $state === 'running' && $speaks && $place->heard() !== null ? new Game($server, new Console($server))->look() : null;
        $reads = $user->can('file.read', $server) && $user->can('file.read-content', $server);
        $sheet = new Sheet($place);
        $data = ['state' => $state, 'leads' => $sheet->leads(), 'speaks' => $speaks, 'players' => $look['players'] ?? null, 'raw' => $look['raw'] ?? [], 'reads' => $reads, 'admin' => [], 'white' => [], 'block' => [], 'names' => (object) Game::names($server), 'slots' => null, 'before' => []];
        if ($reads) {
            foreach (array_keys(People::FILES) as $list) {
                $data[$list] = People::all($place, $list);
            }
            $data['slots'] = $sheet->number('/NETWORK.whitelist_slots');
            $data['before'] = Keep::all($place->files, 'people');
        }

        return new JsonResponse($data);
    }

    public function act(Request $request, Server $server): JsonResponse
    {
        $act = (string) $request->input('act');
        abort_unless(isset(self::ACTS[$act]), 422);
        [$ours, $list] = self::ACTS[$act];
        $place = $this->may($request, $server, $ours);
        $data = $request->validate(['id' => ['required', 'string', 'max:60'], 'name' => ['nullable', 'string', 'max:100'], 'length' => ['required_if:act,ban', 'in:'.implode(',', array_keys(self::LENGTHS))]]);
        $id = trim($data['id']);
        throw_unless(preg_match(People::ID, $id) === 1, new Refused('no_account', 422));
        $name = Say::clean((string) ($data['name'] ?? '')) ?: Game::names($server)[$id] ?? $id;
        $state = (new Console($server))->state();
        if ($act === 'kick' || ($act === 'ban' && $state === 'running' && new Sheet($place)->leads())) {
            $this->may($request, $server, $ours, 'control.console');
            self::leading($place);
            $game = $this->game($server);
            // The game knows only who is there. Others are banned through the list, which needs the game to be off.
            $there = in_array($id, array_column($game->look(true)['players'] ?? [], 'id'), true);
            throw_if($act === 'kick' && ! $there, new Refused('not_there'));
            if ($there) {
                $answer = $act === 'kick' ? $game->kick($id) : $game->ban($id, self::LENGTHS[$data['length']]);
                $this->log($server, $act, ['name' => $name, 'id' => $id, 'what' => $data['length'] ?? '']);

                return new JsonResponse(['ok' => true, 'job' => null, 'answer' => $answer, 'doubt' => Game::doubt($answer)]);
            }
        }
        throw_if($act === 'ban' && $data['length'] !== 'ever', new Refused('only_ever', 422));

        // The game writes the list of bans itself and would write over ours; the other two it only reads when it starts.
        return $this->put($request, $server, $ours, 'people', ['type' => 'people', 'list' => $list, 'id' => $id, 'there' => ! str_starts_with($act, 'un')], ['name' => $name, 'id' => $id, 'act' => $act], $list !== 'block');
    }
}
