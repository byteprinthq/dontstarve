<?php

declare(strict_types=1);

namespace DontStarve;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Pterodactyl\Models\Server;

/** The settings, the token, how each world is, and the way back for every file this page changed. */
final class SettingsController extends Controller
{
    use Guards;

    /** Who may change such a file may bring it back. The lists of people hold administrators too. */
    private const array AREAS = ['settings' => ['settings'], 'token' => ['token'], 'world' => ['worlds'], 'people' => ['players', 'admins'], 'mods' => ['mods']];

    public function index(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'settings', ...self::READ);
        $sheet = new Sheet($place);
        $token = null;
        if ($request->user()->can('ext.dontstarve.token', $server)) {
            // Only whether there is one. What it says never leaves the server.
            $held = trim($place->files->text($place->home().'/cluster_token.txt', 5000) ?? '');
            $token = ['set' => $held !== '', 'odd' => $held !== '' && preg_match(Checks::TOKEN, $held) !== 1, 'before' => Keep::all($place->files, 'token')];
        }

        return new JsonResponse(['state' => (new Console($server))->state(), 'rows' => $sheet->rows($request->user()), 'shards' => $sheet->shards(), 'trouble' => $sheet->trouble, 'mark' => $sheet->mark, 'token' => $token, 'before' => Keep::all($place->files, 'settings'), 'folder' => $place->home()]);
    }

    public function save(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'settings', ...self::WRITE);
        $sheet = new Sheet($place);
        $sent = self::values($request);
        // The page was read before somebody else changed the file: what they did is looked at first.
        throw_unless($request->input('mark') === $sheet->mark, new Refused('changed'));
        $raws = [];
        foreach ($sent as $id => $value) {
            $raws[(string) $id] = $sheet->turn((string) $id, $value);
        }
        // Everything is tried before anybody is warned or anything is stopped.
        $sheet->plan($raws, $request->user());

        return $this->put($request, $server, 'settings', 'settings', $sheet->task($raws), ['name' => implode(', ', array_map(Sheet::key(...), array_slice(array_keys($raws), 0, 8))), 'count' => count($raws)]);
    }

    /** @return array<string, mixed> */
    private static function values(Request $request): array
    {
        $sent = self::sent($request, 'values');
        throw_unless(is_array($sent) && $sent !== [] && count($sent) <= 400, new Refused('value', 422));

        return $sent;
    }

    /** The key a server shows Klei. It goes straight into its file: not into a job, not into the log, and into no answer. */
    public function token(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'token', ...self::WRITE);
        $token = trim((string) $request->validate(['token' => ['required', 'string', 'max:600']])['token']);
        throw_unless(preg_match(Checks::TOKEN, $token) === 1, new Refused('token', 422));
        $this->alone($server, function () use ($server, $token): void {
            $place = Place::of($server);
            Keep::change($place->files, 'token', [$place->home().'/cluster_token.txt' => $token]);
        });
        $this->log($server, 'token');

        return new JsonResponse(['ok' => true, 'job' => null]);
    }

    public function world(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'worlds', ...self::READ);
        $sheet = new Sheet($place);
        $worlds = [];
        foreach ($place->folders() as $shard) {
            $world = new World($place, $shard, self::main($sheet, $shard));
            $worlds[] = ['shard' => $shard, 'caves' => $world->kind() === 'c', 'main' => self::main($sheet, $shard), 'file' => $world->file, 'trouble' => $world->trouble, 'mark' => $world->mark, 'rows' => $world->rows()];
        }

        return new JsonResponse(['state' => (new Console($server))->state(), 'worlds' => $worlds, 'folder' => $place->home(), 'before' => Keep::all($place->files, 'world')]);
    }

    private static function main(Sheet $sheet, string $shard): bool
    {
        return ($sheet->master() ?? '') === $shard || count($sheet->shards()) < 2 && ! $sheet->on("/SHARD.shard_enabled") && $sheet->leads();
    }

    public function put_world(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'worlds', ...self::WRITE);
        $shard = (string) $request->validate(['shard' => ['required', 'string', 'max:60']])['shard'];
        throw_unless(in_array($shard, $place->folders(), true), new Refused('gone', 404));
        $main = self::main(new Sheet($place), $shard);
        $world = new World($place, $shard, $main);
        $values = self::values($request);
        throw_unless($request->input('mark') === $world->mark, new Refused('changed'));
        $world->plan($values);

        return $this->put($request, $server, 'worlds', 'world', ['type' => 'world', 'shard' => $shard, 'main' => $main, 'values' => $values, 'was' => $world->was($values)], ['name' => $shard, 'count' => count($values)]);
    }

    /** Files as they were before one of the last changes made here. */
    public function past(Request $request, Server $server): JsonResponse
    {
        $data = $request->validate(['area' => ['required', 'string', 'in:'.implode(',', array_keys(self::AREAS))], 'id' => ['required', 'string', 'regex:'.Keep::STAMP], 'look' => ['nullable', 'boolean']]);
        $area = $data['area'];
        foreach (self::AREAS[$area] as $ours) {
            $place = $this->may($request, $server, $ours, ...(($data['look'] ?? false) ? self::READ : self::WRITE));
        }
        $changes = Keep::compare($place, $area, $data['id']);
        if ($data['look'] ?? false) {
            return new JsonResponse(['changes' => $changes]);
        }
        throw_if($changes === [], new Refused('nothing'));
        $was = [];
        foreach (array_keys(Keep::state($place, $area, $data['id'])) as $path) {
            // Of the token not even a print goes into the database.
            $was[$path] = $area === 'token' ? null : Tasks::print(Keep::read($place->files, (string) $path));
        }
        if ($area === 'token') {
            $this->alone($server, function () use ($server, $data): void {
                $place = Place::of($server);
                Keep::change($place->files, 'token', Keep::state($place, 'token', $data['id']));
            });
            $this->log($server, 'token');

            return new JsonResponse(['job' => null]);
        }

        return $this->put($request, $server, self::AREAS[$area][0], 'past', ['type' => 'past', 'area' => $area, 'id' => $data['id'], 'was' => $was], ['name' => $area], $area !== 'people');
    }
}
