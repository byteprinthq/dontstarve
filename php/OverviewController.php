<?php

declare(strict_types=1);

namespace DontStarve;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Pterodactyl\Facades\Daemon;
use Pterodactyl\Models\Server;

final class OverviewController extends Controller
{
    use Guards;

    public function here(Request $request, Server $server): JsonResponse
    {
        return new JsonResponse(['fits' => Place::fits($server)]);
    }

    public function overview(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'view');
        $user = $request->user();
        $details = (array) json_decode((string) json_encode(Daemon::server($server)->details()), true);
        $state = (string) ($details['state'] ?? 'offline');
        $use = (array) ($details['utilization'] ?? []);
        $up = (int) (((int) ($use['uptime'] ?? 0)) / 1000);
        $reads = $user->can('file.read', $server) && $user->can('file.read-content', $server);
        $console = new Console($server);
        // One question a minute at most, for whoever may see the page: the console itself stays closed to them.
        $look = $state === 'running' ? rescue(fn (): ?array => $place->heard() === null ? null : new Game($server, $console)->look(), report: false) : null;
        $data = ['state' => $state, 'reads' => $reads, 'memory' => ['now' => (int) round(((int) ($use['memory_bytes'] ?? 0)) / 1_048_576), 'limit' => (int) $server->memory], 'up' => $up, 'job' => self::job($server), 'next' => Plan::of($server)->next_at,
            'address' => $server->allocation === null ? null : ($server->allocation->ip_alias ?: $server->allocation->ip).':'.$server->allocation->port, 'count' => isset($look['players']) ? count($look['players']) : null,
            'names' => $user->can('ext.dontstarve.players', $server) ? array_column($look['players'] ?? [], 'name') : [], 'day' => $look['day'] ?? null, 'season' => $look['season'] ?? null, 'left' => $look['left'] ?? null, 'phase' => $look['phase'] ?? null,
            'raw' => $user->can('control.console', $server) ? $look['raw'] ?? [] : [], 'mode' => $place->mode, 'leads' => true, 'name' => null, 'most' => null, 'worlds' => [], 'others' => $look['others'] ?? null, 'problems' => []];
        if ($reads) {
            $sheet = new Sheet($place);
            $told = Checks::told($server->id, $state, $up, rescue(fn (): array => $console->shown(), [], false));
            $data['name'] = $sheet->raw('/NETWORK.cluster_name') ?: null;
            $data['leads'] = $sheet->leads();
            $data['most'] = $sheet->number('/GAMEPLAY.max_players');
            $data['worlds'] = self::worlds($place, $sheet, $state, $look, $told['worlds']);
            $data['problems'] = Checks::find($place, $sheet, $state, $up, $look, $told);
        }

        return new JsonResponse($data);
    }

    /**
     * Each world and how it is: "runs", "off", "joined" to the main world, "alone" (runs, but the main world does not see it), "elsewhere" (not started by
     * this server), or "unsure" where nobody can say.
     *
     * @param  array<string, mixed>|null  $look
     * @param  array<string, bool>  $told
     * @return list<array{name: string, main: bool, caves: bool, state: string}>
     */
    private static function worlds(Place $place, Sheet $sheet, string $state, ?array $look, array $told): array
    {
        $here = $place->shards();
        $all = [];
        foreach (array_unique([...$here, ...$place->folders()]) as $shard) {
            $others = $look['others'] ?? null;
            $all[] = ['name' => $shard, 'main' => $shard === $sheet->master(), 'caves' => in_array($shard, $place->folders(), true) ? new World($place, $shard, true)->kind() === 'c' : stripos($shard, 'cave') !== false, 'state' => match (true) {
                ! in_array($shard, $here, true) => 'elsewhere',
                $state === 'offline' => 'off',
                $state !== 'running' => $state === 'starting' ? 'starting' : 'stopping',
                $shard === $place->heard() => 'runs',
                $sheet->leads() && $others !== null && $others >= count($here) - 1 => 'joined',
                $sheet->leads() && $others === 0 => 'alone',
                isset($told[$shard]) => $told[$shard] ? 'joined' : 'alone',
                default => 'unsure',
            }];
        }

        return $all;
    }

    /** @return array<string, mixed>|null */
    public static function job(Server $server): ?array
    {
        // The one at work, or the last one of the last hour, so that nobody misses how it ended.
        return (Job::running($server) ?? Job::query()->where('server_id', $server->id)->whereIn('status', ['done', 'failed', 'cancelled'])->where('updated_at', '>', now()->subHour())->latest('updated_at')->latest('id')->first())?->shown();
    }

    /** Asked every few seconds while something happens: only our own table. */
    public function now(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'view');

        return new JsonResponse(['job' => self::job($server)]);
    }

    public function say(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'players', 'control.console');
        $text = Say::clean((string) $request->validate(['text' => ['required', 'string', 'max:200']])['text']);
        throw_if($text === '', new Refused('value', 422));
        self::leading($place);
        $this->game($server)->say($text);
        $this->log($server, 'say', ['text' => $text]);

        return new JsonResponse(['ok' => true]);
    }

    public function save(Request $request, Server $server): JsonResponse
    {
        self::leading($this->may($request, $server, 'restart', 'control.console'));
        $this->game($server)->save();
        $this->log($server, 'save');

        return new JsonResponse(['ok' => true]);
    }

    public function restart(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'restart', ...self::POWER);
        $copy = (bool) ($request->validate(['copy' => ['nullable', 'boolean']])['copy'] ?? false);
        // A copy is a copy, also when it comes with a restart.
        $files = $copy ? ['ext.dontstarve.worlds', ...self::WRITE, 'file.archive'] : [];

        return $this->change($request, $server, 'restart', 'restart', $copy ? [['type' => 'copy', 'why' => 'plan']] : [], [], $files);
    }

    public function cancel(Request $request, Server $server, int $job): JsonResponse
    {
        $this->may($request, $server, 'view');
        $job = Job::query()->where('server_id', $server->id)->findOrFail($job);
        // Whoever may start such a thing may call it off: the first right a job needs is the one of ours.
        abort_unless($request->user()->can($job->data['rights'][0] ?? 'ext.dontstarve.restart', $server), 403);
        Jobs::cancel($server, $job);
        $this->log($server, 'called_off');

        return new JsonResponse(['ok' => true]);
    }
}
