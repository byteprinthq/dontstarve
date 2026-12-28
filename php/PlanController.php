<?php

declare(strict_types=1);

namespace DontStarve;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Pterodactyl\Models\Server;

/** Planned restarts. */
final class PlanController extends Controller
{
    use Guards;

    public function index(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'view');
        $plan = Plan::of($server);

        return new JsonResponse(['state' => (new Console($server))->state(), 'restart' => $plan->restart, 'next' => $plan->next_at, 'note' => $plan->note,
            'done' => Job::query()->where('server_id', $server->id)->whereIn('status', ['done', 'failed', 'cancelled'])->latest('id')->limit(12)->get()->map(fn (Job $job): array => $job->shown())->all()]);
    }

    public function restart(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'restart', ...self::POWER);
        $data = $request->validate([
            'on' => ['required', 'boolean'], 'times' => ['required_if:on,true', 'array', 'list', 'max:12'], 'times.*' => ['string', 'distinct', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/D'],
            'days' => ['required_if:on,true', 'array', 'list', 'max:7'], 'days.*' => ['integer', 'distinct', 'between:1,7'], 'zone' => ['required_if:on,true', 'string', 'timezone:all'],
            'minutes' => ['present', 'array', 'list', 'max:6'], 'minutes.*' => ['integer', 'distinct', 'in:1,2,5,10,15,30,60'], 'message' => ['nullable', 'string', 'max:200'], 'copy' => ['required', 'boolean'],
        ]);
        throw_if($data['on'] && (($data['times'] ?? []) === [] || ($data['days'] ?? []) === []), new Refused('no_time', 422));
        $data['copy'] && $this->may($request, $server, 'worlds', ...self::WRITE, ...['file.archive']);
        $plan = Plan::of($server);
        $want = ['on' => (bool) $data['on'], 'times' => $data['times'] ?? [], 'days' => array_map(intval(...), $data['days'] ?? []), 'zone' => $data['zone'] ?? 'UTC', 'minutes' => self::minutes($data['minutes']), 'message' => Say::clean((string) ($data['message'] ?? '')), 'copy' => (bool) $data['copy']];
        // Not at once, when the time comes so soon that nobody could be warned.
        $plan->fill(['user_id' => $request->user()->id, 'restart' => $want, 'note' => null, 'next_at' => $want['on'] ? Plan::next($want['times'], $want['days'], $want['zone'], time() + ($want['minutes'][0] ?? 0) * 60) : null])->save();
        $this->log($server, $want['on'] ? 'plan' : 'plan_off', ['times' => implode(', ', $want['times'])]);

        return new JsonResponse(['next' => $plan->next_at]);
    }
}
