<?php

declare(strict_types=1);

namespace DontStarve;

use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\Cache;
use Pterodactyl\Models\Server;
use Throwable;

/** For a server with a restart at hand: is it time? */
final class Look implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable;

    public int $tries = 1;

    public int $timeout = 50;

    public string $queue = 'standard';

    /** One per server in the queue: a queue that is behind does not fill up with the same question. */
    public int $uniqueFor = 120;

    public function __construct(private readonly int $server) {}

    public function uniqueId(): string
    {
        return (string) $this->server;
    }

    public function handle(): void
    {
        $lock = Cache::lock('dontstarve:minute:'.$this->server, 55);
        if (! $lock->get()) {
            return;
        }
        try {
            $plan = Plan::query()->find($this->server);
            $server = Server::query()->find($this->server);
            if ($plan === null || $server === null) {
                $plan?->delete();

                return;
            }
            if (! Place::fits($server) || ! Allowed::open($server) || $server->isSuspended() || $server->status !== null || $server->transfer !== null) {
                // What came due meanwhile is not made up for later.
                $plan->ahead();

                return;
            }
            if (! Round::leftOut($server->node_id)) {
                self::one($plan, $server);
            }
        } catch (Throwable $problem) {
            if (isset($server) && Round::noAnswer($problem)) {
                Round::leaveOut($server->node_id);
            }
            // A node that is away is not a fault of this extension.
            logger()->info('dontstarve: a server could not be looked at', ['server' => $this->server, 'problem' => $problem->getMessage()]);
        } finally {
            $lock->release();
        }
    }

    public static function one(Plan $plan, Server $server): void
    {
        $want = $plan->restart;
        $lead = max([0, ...($want['minutes'] ?? [])]);
        if (! ($want['on'] ?? false) || $plan->next_at === null || time() < $plan->next_at - $lead * 60 - 30) {
            return;
        }
        if ((new Console($server))->state() !== 'running') {
            $plan->ahead();

            return;
        }
        $at = $plan->next_at;
        $plan->ahead($at);
        if (time() > $at + 900) {
            return;
        }
        $files = $want['copy'] ? ['ext.dontstarve.worlds', 'file.read', 'file.read-content', 'file.create', 'file.update', 'file.archive'] : [];
        try {
            Jobs::begin($server, $plan->user(), 'planned', ['do' => $want['copy'] ? [['type' => 'copy', 'why' => 'plan']] : [], 'rights' => ['ext.dontstarve.restart', 'control.start', 'control.stop', ...$files], 'minutes' => $want['minutes'], 'message' => $want['message'],
                'from' => $at - $lead * 60, 'about' => ['name' => '']]);
            $plan->note = null;
            $lead > 0 && Say::event('restart_coming', $server, ['minutes' => $lead]);
        } catch (Refused $problem) {
            $plan->note = $problem->getMessage();
        }
        $plan->save();
    }
}
