<?php

declare(strict_types=1);

namespace DontStarve;

use Illuminate\Support\Facades\Validator;
use Pterodactyl\Contracts\Servers\UpdatesServerVariable;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Models\EggVariable;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\ServerVariable;
use Pterodactyl\Models\User;

/**
 * Where a setting really lives. The usual egg gives some values to the program in the start command and writes others into cluster.ini and server.ini at
 * every start; then a change in the file alone does nothing. This finds the variable of the egg behind a setting and changes that.
 */
final readonly class Bound
{
    /** Options of the program that are stronger than the file. */
    private const array OPTIONS = ['players' => 'GAMEPLAY.max_players', 'tick' => 'NETWORK.tick_rate'];

    private const array EACH = ['port' => 'NETWORK.server_port', 'steam_master_server_port' => 'STEAM.master_server_port', 'steam_authentication_port' => 'STEAM.authentication_port'];

    /**
     * @param  array<string, string>  $values  name of a variable => value
     * @param  array<string, EggVariable>  $variables
     * @param  list<array{options: array<string, string>, behind: bool, in: string}>  $commands
     * @param  array<string, array<string, string>>  $written  file, as the egg names it => setting => what it writes
     */
    private function __construct(private Server $server, private array $values, private array $variables, public array $commands, private array $written) {}

    public static function of(Server $server): self
    {
        $values = ['SERVER_PORT' => (string) $server->allocation?->port, 'SERVER_IP' => (string) $server->allocation?->ip, 'SERVER_MEMORY' => (string) $server->memory];
        $variables = [];
        foreach ($server->resolvedVariables() as $variable) {
            $values[$variable->env_variable] = (string) ($variable->server_value ?? $variable->default_value);
            $variables[$variable->env_variable] = $variable;
        }

        return new self($server, $values, $variables, Place::commands((string) $server->startup), self::written((string) $server->egg->inherit_config_files));
    }

    /** @return array<string, array<string, string>> */
    public static function written(string $rules): array
    {
        $all = json_decode($rules, true);
        $found = [];
        foreach (is_array($all) ? $all : [] as $file => $about) {
            foreach (is_array($about['find'] ?? null) && ($about['parser'] ?? '') === 'ini' ? $about['find'] : [] as $key => $value) {
                if (is_scalar($value)) {
                    $value = is_bool($value) ? ($value ? 'true' : 'false') : (string) $value;
                    $value = preg_replace('/\{\{\s*(?:server\.build\.)?(?:env|environment)\.(\w+)\s*\}\}/', '{{$1}}', $value);
                    $found[Place::inside((string) $file) ?? ''][Facts::named((string) $key)] = (string) preg_replace('/\{\{\s*server\.(?:build\.)?(?:default\.|allocations\.default\.)?port\s*\}\}/', '{{SERVER_PORT}}', (string) $value);
                }
            }
        }

        return $found;
    }

    public function fill(string $template): string
    {
        return (string) preg_replace_callback('/\{\{\s*(\w+)\s*\}\}|\$\{(\w+)\}|\$(\w+)/', fn (array $part): string => $this->values[$part[1] ?: (($part[2] ?? '') ?: ($part[3] ?? ''))] ?? ($part[0] === '$HOME' || $part[0] === '${HOME}' ? '/home/container' : ''), $template);
    }

    /** What decides a setting besides the file. $file is seen from the root of the server; $shard is null for cluster.ini. */
    private function template(string $file, ?string $shard, string $id): ?string
    {
        foreach ($this->commands as $command) {
            $mine = $shard === null || ($this->fill($command['options']['shard'] ?? '') ?: 'Master') === $shard;
            foreach ($mine ? ($shard === null ? self::OPTIONS : self::EACH) : [] as $option => $setting) {
                if ($setting === $id && ($command['options'][$option] ?? '') !== '') {
                    return $command['options'][$option];
                }
            }
            if ($shard === null && $id === 'NETWORK.lan_only_cluster' && isset($command['options']['lan'])) {
                return 'true';
            }
        }

        return $this->written[$file][$id] ?? null;
    }

    public function has(string $file, ?string $shard, string $id): bool
    {
        return $this->template($file, $shard, $id) !== null;
    }

    public function value(string $file, ?string $shard, string $id): ?string
    {
        $template = $this->template($file, $shard, $id);

        return $template === null ? null : $this->fill($template);
    }

    /** The one variable that decides this value; null when the egg writes a fixed value or puts several together. */
    private function variable(string $file, ?string $shard, string $id): ?EggVariable
    {
        return preg_match('/^(?:\{\{\s*(\w+)\s*\}\}|\$\{(\w+)\}|\$(\w+))$/D', $this->template($file, $shard, $id) ?? '', $part) === 1 ? $this->variables[end($part)] ?? null : null;
    }

    /** May this person change it? A value the owner of the panel keeps for themselves stays theirs. */
    public function open(string $file, ?string $shard, string $id, ?User $user): bool
    {
        if (! $this->has($file, $shard, $id)) {
            return true;
        }
        $variable = $this->variable($file, $shard, $id);

        return $variable !== null && $user !== null && $user->can('startup.update', $this->server) && ($user->root_admin || $variable->user_editable);
    }

    /** What the egg accepts for this value, tried before anything is changed. */
    public function fit(string $file, ?string $shard, string $id, string $plain, ?User $user): string
    {
        throw_unless($this->open($file, $shard, $id, $user), new Refused('fixed', 403, ['name' => Sheet::key($id)]));
        $variable = $this->variable($file, $shard, $id);
        $ways = match (true) {
            strcasecmp($plain, 'true') === 0 => ['true', '1', 'True'],
            strcasecmp($plain, 'false') === 0 => ['false', '0', 'False'],
            default => [$plain],
        };
        foreach ($ways as $way) {
            if (! Validator::make(['value' => $way], ['value' => $variable->rules])->fails()) {
                return $way;
            }
        }
        throw new Refused('variable', 422, ['name' => $variable->name]);
    }

    public function put(string $file, ?string $shard, string $id, string $value): void
    {
        $variable = $this->variable($file, $shard, $id);
        if (! Facts::secret($id)) {
            app(UpdatesServerVariable::class)->update($this->server, $variable->id, $value);

            return;
        }
        // The panel writes the old and the new value into the activity log, which more people may read than may see a password.
        ServerVariable::query()->updateOrCreate(['server_id' => $this->server->id, 'variable_id' => $variable->id], ['variable_value' => $value]);
        Activity::event('server:startup.edit')->subject($this->server, $variable)->property(['variable' => $variable->env_variable, 'old' => '***', 'new' => '***'])->log();
    }
}
