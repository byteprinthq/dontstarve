<?php

declare(strict_types=1);

namespace DontStarve;

use Illuminate\Support\Facades\Cache;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;

/** Makes jobs, one at a time for a server, and lets them run. */
final class Jobs
{
    /**
     * With the server off a small change happens at once, in this request. Whatever moves worlds goes to the queue, and with the
     * server on players are warned and it is stopped first.
     *
     * @param array<string, mixed> $data do, rights, off, about, and for a running server: minutes, message
     */
    public static function begin(Server $server, ?User $user, string $kind, array $data): Job
    {
        $job = self::locked($server, function () use ($server, $user, $kind, $data): Job {
            throw_if(Job::running($server) !== null, Refused::class, 'working');
            $state = (new Console($server))->state();
            // What is sent to a server that is coming up or going down is lost.
            throw_if(in_array($state, ['starting', 'stopping'], true), Refused::class, 'moving');
            // An empty restart of a server that is off is a start, which the panel does itself.
            throw_if($state === 'offline' && ($data['do'] ?? []) === [], Refused::class, 'offline');

            return Job::query()->create([
                'server_id' => $server->id, 'user_id' => $user?->id, 'kind' => $kind, 'status' => 'running', 'step' => $state === 'offline' ? 'act' : 'warn',
                'data' => $data + ['start' => $state !== 'offline' && ($data['off'] ?? true), 'minutes' => [], 'message' => ''],
            ]);
        });
        // Outside the lock: whoever comes meanwhile hears at once that something is being done.
        self::go($job);

        return $job->refresh();
    }

    public static function go(Job $job): void
    {
        $many = array_diff(array_column($job->data['do'] ?? [], 'type'), Tasks::SMALL) !== [];
        if ($many || $job->step !== 'act' || ($job->data['off'] ?? true) === false) {
            Work::next($job, 0);

            return;
        }
        // Nothing to wait for: here and now.
        $lock = Cache::lock('dontstarve:work:'.$job->id, 60);
        if (! $lock->get()) {
            return;
        }
        $wait = 0;
        try {
            for ($turn = 0; $turn < 5 && $job->status === 'running' && $wait === 0; $turn++) {
                $wait = app(Steps::class)->run($job);
            }
            $job->tick++;
            $job->save();
        } finally {
            $lock->release();
        }
        if ($job->status === 'running') {
            Work::next($job, $wait);
        }
    }

    public static function cancel(Server $server, Job $job): void
    {
        // A worker may be saying a warning just now: that takes seconds, so it is waited for. What the job is after that counts.
        self::locked($server, fn () => Refused::locked('dontstarve:work:'.$job->id, 60, 12, function () use ($server, $job): void {
            $job->refresh();
            throw_unless($job->cancellable(), Refused::class, 'late');
            $warned = ($job->data['warned'] ?? []) !== [];
            $job->status = 'cancelled';
            $job->tick++;
            $job->save();
            if ($warned) {
                rescue(fn () => Say::loud(new Game($server, new Console($server)), Say::words('called_off', $job->user())));
            }
        }));
    }

    private static function locked(Server $server, \Closure $do): mixed
    {
        return Refused::locked('dontstarve:job:'.$server->id, 60, 5, $do);
    }

    /** Asked before anything runs: did a piece of work lose its worker? */
    public static function waits(): bool
    {
        return (bool) rescue(fn (): bool => Job::query()->where('status', 'running')->where('updated_at', '<', now()->subMinutes(3))->exists(), false, false);
    }

    /** Carries on a job whose step got lost when the worker was restarted. */
    public static function tick(): void
    {
        foreach (Job::query()->where('status', 'running')->where('updated_at', '<', now()->subMinutes(3))->get() as $job) {
            $job->tick++;
            $job->updated_at = now();
            $job->save();
            Work::next($job, 0);
        }
    }
}
