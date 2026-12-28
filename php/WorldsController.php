<?php

declare(strict_types=1);

namespace DontStarve;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Pterodactyl\Models\Server;

final class WorldsController extends Controller
{
    use Guards, Hands;

    private const array FILES = [...self::WRITE, 'file.delete', 'file.archive'];

    public function index(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'worlds', ...self::READ);
        $worlds = new Worlds($place);
        $sheet = new Sheet($place);

        return new JsonResponse(['state' => (new Console($server))->state(), 'mode' => $place->mode, 'leads' => $sheet->leads(), 'joined' => self::joined($place, $sheet), 'most_back' => self::back_most($sheet), 'worlds' => $worlds->all(), 'here' => $place->shards(), 'copies' => $worlds->copies(), 'arrivals' => $worlds->arrivals(),
            'folder' => Worlds::ARRIVALS, 'most' => (int) Allowed::limit($server, 'copies', 0)]);
    }

    /** Whether another server runs the other worlds of this game. */
    private static function joined(Place $place, Sheet $sheet): bool
    {
        return $place->mode === 'one' && $sheet->on('/SHARD.shard_enabled');
    }

    private static function back_most(Sheet $sheet): int
    {
        return max(1, min(50, ($sheet->number('/MISC.max_snapshots') ?? 6)));
    }

    /** @return array{minutes: list<int>, message: string} */
    private static function warning(Request $request): array
    {
        $sent = $request->validate(['minutes' => ['nullable', 'array', 'list', 'max:6'], 'minutes.*' => ['integer', 'distinct', 'in:1,2,5,10,15,30,60'], 'message' => ['nullable', 'string', 'max:200']]);

        return ['minutes' => self::minutes($sent['minutes'] ?? []), 'message' => Say::clean((string) ($sent['message'] ?? ''))];
    }

    public function copy(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'worlds', ...self::FILES);
        $worlds = new Worlds($place);
        throw_if($worlds->saved() === [], new Refused('no_world'));
        $most = (int) Allowed::limit($server, 'copies', 0);
        throw_if($most > 0 && count(array_filter($worlds->copies(), fn (array $copy): bool => $copy['why'] === 'hand')) >= $most, new Refused('most_copies', 403, ['most' => $most]));
        $do = [['type' => 'copy', 'why' => 'hand']];
        $state = (new Console($server))->state();
        // The surest copy is one of a game that stands still.
        if ($state !== 'offline' && $request->input('later') !== true) {
            return $this->change($request, $server, 'worlds', 'copy', $do, [], self::FILES);
        }
        $job = Jobs::begin($server, $request->user(), 'copy', ['off' => false, 'quiet' => $state === 'offline', 'do' => $do, 'rights' => ['ext.dontstarve.worlds', ...self::FILES]]);

        return new JsonResponse(['job' => $job->shown()]);
    }

    public function back(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'worlds', ...self::FILES);
        $copy = (string) $request->validate(['copy' => ['required', 'string', 'max:40']])['copy'];
        $note = new Worlds($place)->note($copy) ?? throw new Refused('gone', 404);

        return $this->change($request, $server, 'worlds', 'back', [['type' => 'back', 'copy' => $copy]], ['name' => implode(', ', $note['of'])], self::FILES);
    }

    /** New maps from the first day. What was saved becomes a copy first. */
    public function fresh(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'worlds', ...self::FILES);
        $sheet = new Sheet($place);
        $console = (bool) ($request->validate(['console' => ['nullable', 'boolean']])['console'] ?? false);
        if (! $console) {
            // Only one half of a game would be new; the other one still belongs to the old.
            throw_if(self::joined($place, $sheet), new Refused('only_console'));
            throw_if(new Worlds($place)->saved() === [], new Refused('no_world'));

            return $this->change($request, $server, 'worlds', 'fresh', [['type' => 'fresh']], [], self::FILES);
        }
        $this->may($request, $server, 'worlds', 'control.console');
        throw_unless($sheet->leads(), new Refused('not_main'));
        $this->game($server);
        $job = Jobs::begin($server, $request->user(), 'fresh', ['off' => false, 'do' => [['type' => 'copy', 'why' => 'fresh'], ['type' => 'regenerate']], 'rights' => ['ext.dontstarve.worlds', 'control.console', ...self::FILES]] + self::warning($request));

        return new JsonResponse(['job' => $job->shown()]);
    }

    /** Back by some saves; the game saves once each morning. */
    public function rollback(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'worlds', 'control.console', ...self::READ);
        $sheet = new Sheet($place);
        $most = self::back_most($sheet);
        $data = $request->validate(['count' => ['required', 'integer', "between:1,$most"], 'copy' => ['required', 'boolean']]);
        throw_unless($sheet->leads(), new Refused('not_main'));
        $this->game($server);
        $data['copy'] && $this->may($request, $server, 'worlds', ...self::FILES);
        // Without a save before it: that would count as one of the steps back.
        $job = Jobs::begin($server, $request->user(), 'rollback', ['off' => false, 'quiet' => true, 'do' => [...($data['copy'] ? [['type' => 'copy', 'why' => 'rollback']] : []), ['type' => 'rollback', 'count' => (int) $data['count']]],
            'rights' => ['ext.dontstarve.worlds', 'control.console', ...($data['copy'] ? self::FILES : self::READ)], 'about' => ['name' => (string) $data['count']]] + self::warning($request));

        return new JsonResponse(['job' => $job->shown()]);
    }

    public function link(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'worlds', ...self::READ);
        $copy = (string) $request->validate(['copy' => ['required', 'string', 'max:40']])['copy'];
        $file = Worlds::COPIES."/$copy/".Worlds::PACKED;
        throw_unless((new Worlds($place)->note($copy)['packed'] ?? false) && $place->files->has($file), new Refused('gone', 404));

        return new JsonResponse(['url' => $this->download($request, $server, $file)]);
    }

    public function forget(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'worlds', ...self::FILES);
        $copy = (string) $request->validate(['copy' => ['required', 'string', 'regex:'.Keep::STAMP]])['copy'];
        $this->alone($server, function () use ($place, $copy): void {
            throw_unless($place->files->has(Worlds::COPIES."/$copy"), new Refused('gone', 404));
            $place->files->remove(Worlds::COPIES."/$copy");
        });
        $this->log($server, 'copy_dropped', ['name' => $copy]);

        return new JsonResponse(['ok' => true]);
    }

    public function upload(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'worlds', ...self::FILES);

        return new JsonResponse($this->uploading($request, $server));
    }

    /** Makes a copy out of an archive that has arrived. */
    public function take(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'worlds', ...self::FILES);
        $file = (string) $request->validate(['file' => ['required', 'string', 'max:220']])['file'];
        throw_unless(Worlds::archive($file) && $place->files->has(Worlds::ARRIVALS."/$file"), new Refused('gone', 404));
        $main = new Sheet($place)->master() ?? $place->shards()[0] ?? 'Master';
        $job = Jobs::begin($server, $request->user(), 'take', ['off' => false, 'quiet' => true, 'do' => [['type' => 'take', 'file' => $file, 'main' => $main]], 'rights' => ['ext.dontstarve.worlds', ...self::FILES], 'about' => ['name' => $file]]);

        return new JsonResponse(['job' => $job->shown()]);
    }

    public function gone(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'worlds', ...self::FILES);
        $file = (string) $request->validate(['file' => ['required', 'string', 'max:220']])['file'];
        $this->alone($server, function () use ($place, $file): void {
            throw_unless(Worlds::archive($file) && $place->files->has(Worlds::ARRIVALS."/$file"), new Refused('gone', 404));
            $place->files->remove(Worlds::ARRIVALS."/$file");
        });

        return new JsonResponse(['ok' => true]);
    }
}
