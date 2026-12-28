<?php

declare(strict_types=1);

namespace DontStarve;

/**
 * What can be chosen for a world: the names and values of the game, written down from its own scripts (map/customize.lua). "gen" counts only when a new
 * map is made, "set" from the next start on. Which of them have words in every language is decided by the words; the others show the game's own name.
 */
final class Options
{
    /** Values behind each kind. Every value has words. */
    public const array KINDS = [
        'often' => ['never', 'rare', 'default', 'often', 'always'], 'much' => ['never', 'rare', 'uncommon', 'default', 'often', 'mostly', 'always', 'insane'],
        'sea' => ['ocean_never', 'ocean_rare', 'ocean_uncommon', 'ocean_default', 'ocean_often', 'ocean_mostly', 'ocean_always', 'ocean_insane'], 'yes' => ['never', 'default'], 'switch' => ['none', 'always'],
        'speed' => ['never', 'veryslow', 'slow', 'default', 'fast', 'veryfast'], 'pace' => ['veryslow', 'slow', 'default', 'fast', 'veryfast'], 'season' => ['noseason', 'veryshortseason', 'shortseason', 'default', 'longseason', 'verylongseason', 'random'],
        'start' => ['default', 'winter', 'spring', 'summer', 'autumn|spring', 'winter|summer', 'autumn|winter|spring|summer'], 'day' => ['default', 'longday', 'longdusk', 'longnight', 'noday', 'nodusk', 'nonight', 'onlyday', 'onlydusk', 'onlynight'],
        'size' => ['small', 'medium', 'default', 'huge'], 'branch' => ['never', 'least', 'default', 'most', 'random'], 'loop' => ['never', 'default', 'always'], 'swaps' => ['classic', 'default', 'highly random'], 'place' => ['default', 'plus', 'darkness'],
        'stone' => ['none', 'few', 'default', 'many', 'max'], 'rifts' => ['never', 'default', 'always'], 'items' => ['0', '5', 'default', '15', '20', 'none'], 'drop' => ['default', 'always'], 'damage' => ['always', 'none', 'more'], 'deadly' => ['nonlethal', 'default'],
        'event' => ['default', 'enabled'], 'special' => ['none', 'default'], 'spawn' => ['fixed', 'scatter'], 'reset' => ['none', 'slow', 'default', 'fast', 'always'],
    ];

    /** group => the usual kind, then name[:kind][=usual value][/f surface, c caves][! only the main world decides]. */
    private const array ALL = [
        'set.global' => ['', 'autumn:season/fc! winter:season/fc! spring:season/fc! summer:season/fc! day:day/fc! spawnmode:spawn=fixed/fc! ghostenabled:switch=always/fc! portalresurection:switch=none/fc! ghostsanitydrain:switch=always/fc! resettime:reset/fc! beefaloheat:often/fc! krampus:often/fc!'],
        'set.survivors' => ['', 'extrastartingitems:items/fc! seasonalstartingitems:yes/fc! spawnprotection:loop/fc! dropeverythingondespawn:drop/fc! healthpenalty:switch=always/fc! lessdamagetaken:damage=none/fc! temperaturedamage:deadly/fc! hunger:deadly/fc! darkness:deadly/fc! shadowcreatures:often/fc! brightmarecreatures:often/fc!'],
        'set.misc' => ['', 'weather:often/fc hounds:often winterhounds:yes summerhounds:yes lightning:often frograin:often wildfires:often petrification:stone meteorshowers:often hunt:often alternatehunt:often wanderingtrader_enabled:switch=always wormattacks:often/c wormattacks_boss:often/c earthquakes:often/c atriumgate:pace/c rifts_enabled:rifts rifts_frequency:often rifts_enabled_cave:rifts/c rifts_frequency_cave:often/c lunarhail_frequency:often lunarthrall_plants:often acidrain_enabled:switch=always/c ink_blights:often/c'],
        'set.giants' => ['often', 'deerclops bearger goosemoose dragonfly antliontribute klaus beequeen malbatross crabking eyeofterror toadstool/c daywalker/c daywalker2 sharkboi spiderqueen/fc liefs/fc deciduousmonster fruitfly/fc'],
        'set.monsters' => ['often', 'spiders_setting/fc spider_warriors:yes/fc hound_mounds merms/fc frogs mosquitos wasps bats_setting/fc walrus_setting ghosts/fc tallbirds_setting/fc lureplants sharks squid cookiecutters pirateraids nightmarecreatures/c spider_hider/c spider_spitter/c spider_dropper/c molebats/c bat_boss/c rocky_boss/c itemmimics/c chest_mimics/c cave_vent_mite/c shadowthrall_parasites/c gelblobs/c'],
        'set.animals' => ['often', 'rabbits_setting/fc pigs_setting/fc bunnymen_setting/fc bees_setting birds butterfly moles_setting/fc catcoons perd penguins buzzard_setting lightninggoat_setting grassgekkos/fc fishschools wobsters gnarwail otters_setting slurtles_setting/c snurtles/c rocky_setting/c monkey_setting/c dustmoths/c lightfliers/c mushgnome/c shadowthrall_centipede:yes/c'],
        'set.resources' => ['speed', 'regrowth/fc basicresource_regrowth:switch=none/fc! evergreen_regrowth/fc deciduoustree_regrowth twiggytrees_regrowth/fc moon_tree_regrowth flowers_regrowth carrots_regrowth reeds_regrowth/fc cactus_regrowth saltstack_regrowth palmconetree_regrowth flower_cave_regrowth/c lightflier_flower_regrowth/c mushtree_regrowth/c mushtree_moon_regrowth/c tree_rock_regrowth/c'],
        'set.events' => ['event', 'specialevent:special/fc! crow_carnival/fc! hallowed_nights/fc! winters_feast/fc! year_of_the_gobbler/fc! year_of_the_varg/fc! year_of_the_pig/fc! year_of_the_carrat/fc! year_of_the_beefalo/fc! year_of_the_catcoon/fc! year_of_the_bunnyman/fc! year_of_the_dragonfly/fc! year_of_the_snake/fc! year_of_the_knight/fc!'],
        'set.moon' => ['yes', 'mutated_hounds penguins_moon moon_spider:often/fc mutated_birds/fc mutated_merm/fc mutated_spiderqueen/fc mutated_bird_gestalt mutated_buzzard_gestalt mutated_deerclops mutated_bearger mutated_warg portal_spawnrate:often bananabush_portalrate:often lightcrab_portalrate:often monkeytail_portalrate:often palmcone_seed_portalrate:often powder_monkey_portalrate:often'],
        'gen.map' => ['', 'season_start:start/fc! world_size:size/fc branching:branch/fc loop:loop/fc start_location:place roads:yes touchstone:much/fc boons:much/fc cavelight:speed/c prefabswaps_start:swaps/fc moon_fissure:much terrariumchest:yes stageplays:yes junkyard:yes balatro:yes'],
        'gen.resources' => ['much', 'grass/fc sapling/fc trees/fc flint/fc rock/fc rock_ice berrybush/fc carrot reeds/fc flowers mushroom/fc cactus tumbleweed marshbush/fc ponds cave_ponds/c meteorspawner mushtree/c fern/c flower_cave/c wormlights/c tree_rock/c banana/c lichen/c moon_tree moon_sapling moon_berrybush moon_rock moon_hotspring moon_starfish moon_bullkelp ocean_bullkelp ocean_seastack:sea=ocean_default palmconetree'],
        'gen.animals' => ['much', 'rabbits beefalo pigs bees moles catcoon buzzard lightninggoat bunnymen/c slurtles/c slurper/c rocky/c monkey/c moon_carrot moon_fruitdragon ocean_shoal ocean_wobsterden ocean_otterdens'],
        'gen.monsters' => ['much', 'spiders/fc houndmound merm tentacles/fc chess/fc walrus tallbirds angrybees bats/c cave_spiders/c worms/c fissure/c moon_spiders ocean_waterplant:sea=ocean_default'],
    ];

    /** Which sets of values a world can begin with. */
    public const array PRESETS = [
        'f' => ['settings_preset' => ['SURVIVAL_TOGETHER', 'RELAXED', 'ENDLESS', 'WILDERNESS', 'LIGHTS_OUT', 'TERRARIA'], 'worldgen_preset' => ['SURVIVAL_TOGETHER', 'SURVIVAL_TOGETHER_CLASSIC', 'SURVIVAL_DEFAULT_PLUS', 'COMPLETE_DARKNESS', 'TERRARIA']],
        'c' => ['settings_preset' => ['DST_CAVE', 'DST_CAVE_PLUS', 'TERRARIA_CAVE'], 'worldgen_preset' => ['DST_CAVE', 'DST_CAVE_PLUS', 'TERRARIA_CAVE']],
    ];

    /** @return array<string, array{group: string, kind: string, usual: string, worlds: string, main: bool}> */
    public static function all(): array
    {
        static $all = null;
        if ($all === null) {
            $all = [];
            foreach (self::ALL as $group => [$usual, $names]) {
                foreach (explode(' ', $names) as $one) {
                    preg_match('~^(\w+)(?::(\w+))?(?:=(\w+))?(?:/(\w+))?(!?)$~', $one, $part);
                    $all[$part[1]] = ['group' => $group, 'kind' => $part[2] ?: $usual, 'usual' => $part[3] ?: 'default', 'worlds' => $part[4] ?: 'f', 'main' => $part[5] === '!'];
                }
            }
        }

        return $all;
    }
}
