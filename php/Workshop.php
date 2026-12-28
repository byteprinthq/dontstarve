<?php

declare(strict_types=1);

namespace DontStarve;

use Illuminate\Support\Facades\Cache;
use Throwable;

/** What Steam says about mods, asked without a key and for the numbers only. An answer is remembered for a while, a failure for a moment. */
final class Workshop
{
    /** The number of the game at Steam, not of its server program. */
    private const int GAME = 322330;

    private const string DETAILS = 'https://api.steampowered.com/ISteamRemoteStorage/GetPublishedFileDetails/v1/';

    private const string COLLECTION = 'https://api.steampowered.com/ISteamRemoteStorage/GetCollectionDetails/v1/';

    /**
     * @param  list<string>  $ids
     * @return array<string, array{name: string, fits: bool, side: string|null, updated: int|null}|null> null: Steam does not know it, missing: Steam did not answer
     */
    public static function about(array $ids): array
    {
        $all = $ask = [];
        foreach (array_unique($ids) as $id) {
            $known = Cache::get("dontstarve:mod:$id");
            is_array($known) ? $all[$id] = $known['about'] : $ask[] = (string) $id;
        }
        foreach (array_chunk($ask, 50) as $some) {
            if (Cache::has('dontstarve:steam:away')) {
                break;
            }
            try {
                $form = ['itemcount' => count($some)];
                foreach ($some as $n => $id) {
                    $form["publishedfileids[$n]"] = $id;
                }
                $found = Outside::to(self::DETAILS, 8)->asForm()->post(self::DETAILS, $form)->throw()->json('response.publishedfiledetails');
                foreach (is_array($found) ? $found : [] as $one) {
                    if (is_array($one) && in_array($id = (string) ($one['publishedfileid'] ?? ''), $some, true)) {
                        $all[$id] = self::read($one);
                        Cache::put("dontstarve:mod:$id", ['about' => $all[$id]], $all[$id] === null ? 600 : 21_600);
                    }
                }
            } catch (Throwable $problem) {
                logger()->info('dontstarve: Steam did not answer', ['problem' => $problem->getMessage()]);
                Cache::put('dontstarve:steam:away', true, 60);
            }
        }

        return $all;
    }

    /** @param array<string, mixed> $one @return array{name: string, fits: bool, side: string|null, updated: int|null}|null */
    public static function read(array $one): ?array
    {
        if ((int) ($one['result'] ?? 0) !== 1 || ! is_string($one['title'] ?? null)) {
            return null;
        }
        $tags = array_map(fn (mixed $tag): string => is_array($tag) ? strtolower((string) ($tag['tag'] ?? '')) : '', is_array($one['tags'] ?? null) ? $one['tags'] : []);

        return ['name' => mb_substr(Say::clean($one['title']), 0, 120), 'fits' => (int) ($one['consumer_app_id'] ?? 0) === self::GAME, 'side' => in_array('client_only_mod', $tags, true) ? 'player' : (in_array('all_clients_require_mod', $tags, true) ? 'both' : 'server'),
            'updated' => is_int($one['time_updated'] ?? null) ? $one['time_updated'] : null];
    }

    /** The mods of a collection; an empty list when it is a single mod. @return list<string> */
    public static function collection(string $id): array
    {
        try {
            $found = Outside::to(self::COLLECTION, 8)->asForm()->post(self::COLLECTION, ['collectioncount' => 1, 'publishedfileids[0]' => $id])->throw()->json('response.collectiondetails.0');
        } catch (Throwable) {
            throw new Refused('steam', 503);
        }
        $all = is_array($found) && (int) ($found['result'] ?? 0) === 1 && is_array($found['children'] ?? null) ? $found['children'] : [];

        return array_slice(array_values(array_filter(array_map(fn (mixed $one): string => is_array($one) && (int) ($one['filetype'] ?? 0) === 0 ? (string) ($one['publishedfileid'] ?? '') : '', $all), self::number(...))), 0, 100);
    }

    /** "378160973" or an address at Steam with "?id=378160973". */
    public static function id(string $typed): ?string
    {
        $typed = trim($typed);
        if (self::number($typed)) {
            return $typed;
        }

        return preg_match('~^https?://steamcommunity\.com/(?:sharedfiles|workshop)/filedetails/?\?(?:[^#]*&)?id=(\d{1,15})(?:[&#].*)?$~Di', $typed, $part) === 1 || preg_match('/^workshop-(\d{1,15})$/D', $typed, $part) === 1 ? $part[1] : null;
    }

    public static function number(string $id): bool
    {
        return preg_match('/^[1-9]\d{0,14}$/D', $id) === 1;
    }
}
