# Don't Starve Together

Everything a Don't Starve Together server needs, on one page: the surface and the caves, every setting as a form, the Klei token, how the world is, players
and bans, Workshop mods, copies of the world, going back in time, and planned restarts.

Made by [Zrzur](https://zrzur.com), part of [Bloxent](https://github.com/bloxent): extensions and a new look for Pterodactyl v2.

![The overview of a Don't Starve Together server: players, day and season, the surface and the caves, and what needs attention](art/page.webp)

This is not an official tool. It has nothing to do with Klei Entertainment, the makers of the game.

## What you get

A page "Don't Starve Together" on every server that runs the game:

- **Overview.** Running or not, who is on, day, season and time of day, the surface and the caves and whether they are connected, and in sentences what
  deserves a look: no server token, a port that is taken, caves that did not connect, a server nobody finds in the list, a mod that failed.
- **Settings.** `cluster.ini` and the `server.ini` of each world as a form, in groups, with a search, limits and plain explanations. You see every change
  before it is written, and the files before it can come back. The server token from Klei can be set and is never shown again.
- **World options.** Seasons, days, monsters, animals, resources and more for each world, from `worldgenoverride.lua` or `leveldataoverride.lua`. The page
  reads these files and never runs them. What it does not understand in them stays letter for letter.
  Files the game wrote itself and files of the old kind, with a table for each group, are read as well.
- **Saves and copies.** Copy all worlds together, download, put back, bring a world from elsewhere, go back in time by some saves, or begin a new world.
  What goes away becomes a copy first.
- **Players.** Who is on and as whom. Message, kick, ban with or without an end, administrators, reserved places.
- **Mods.** From the Steam Workshop, with their names. Added, switched, set and removed in the lists of all worlds alike. The page says which ones the
  players need too, and refuses those that do nothing on a server.
- **Restarts.** Now or at fixed times, with warnings in the game and a copy if you like.

A setting that comes with a new version of the game appears by itself, under its own name: the list is read from your own files.

In English, Arabic, German, French, Spanish, Russian and Chinese.

## One server or two

The game runs one program for each world: one for the surface, one for the caves. The page reads from the start command how yours is set up.

- **Both in one server**, as the usual egg does it. Everything on this page works for both worlds together. The console of the panel speaks to the main world,
  which passes on what concerns all of them.
- **One world in each server.** The page looks after the world of the server you are on. On the server with the main world, messages, players, saving, going
  back and new maps work, and the game passes the last two on to the connected worlds. On the server with the caves all of these are refused, because the caves do
  not decide them. A copy holds only the part of one server, so make one on each; and a new world is only begun by the running game, never by moving half of it away.
- **A start script of your own.** The page then reads the worlds from the folders, and says so.
- **Every world in the background.** Then no world hears the console: files can still be changed, but players and commands are not possible. The page says so.

## Every feature in pictures

The server, the people and the mods in the pictures are made up.

### See how the server is doing

Who is on, the day and the season, and both worlds with their connection. Below, in sentences, what deserves a look, with a button that leads there.

![Overview with players, day and season, both worlds and quick actions](art/page.webp)

### Change the settings

Every line of `cluster.ini` and of the `server.ini` of each world, in groups and with a search. You see the limits, the usual value and, where the name does
not say it all, an explanation.

![Settings as a form, with limits, usual values and explanations](art/settings.webp)

### See every change before it is written

What was and what will be, side by side. Then choose: restart now with a warning, or let it count from the next start.

![Dialog listing each changed setting with its new and its old value](art/changes.webp)

### Say how the world is

For the surface and for the caves: how long the seasons are, how often the hounds come, how fast things grow again. What counts only for a new map says so.

![Options of a world in plain words, with a choice for each](art/world.webp)

### Copy the world, go back, begin a new one

The saved worlds with their size, copies you can put back or take home, and the way back by some saves.

![Saved worlds, going back in time, and copies](art/worlds.webp)

### Look after the players

Who is on and as whom. Send a message, kick or ban; below are administrators, reserved places and bans.

![Players online with their actions, and the list of administrators](art/players.webp)

### Add and switch mods

By number or address from the Steam Workshop, also whole collections. The page shows the name before anything is added, and the options of a mod as far as it
names them in plain values.

![Mods with switches, and which of them players need too](art/mods.webp)

### Restart at fixed times

With a warning in the game and a copy of the world before it.

![Planned restarts with times, days and warnings](art/restarts.webp)

### In Arabic and on a phone

<img src="art/arabic.webp" width="66%" alt="The overview in Arabic, laid out from right to left"> <img src="art/phone.webp" width="26%" alt="The overview on a phone">

## Install

    blx install https://github.com/bloxent/dontstarve

You need Pterodactyl v2 and [blx](https://github.com/bloxent/bloxent). Without blx: take the `.blx` file from the newest release, rename it to
`.pteroext` and upload it under Admin, Extensions. The queue worker and the scheduler of the panel have to run, as the panel itself needs them.

Seven languages: English, Arabic, German, French, Spanish, Russian, Chinese. The panel takes the word in its menu from the package, so that one stays
English unless the extension [Languages](https://github.com/bloxent/languages) is installed.

The page shows itself where the start command names the program of the game, where the egg is named after the game, or where the egg carries the number of the
server program at Steam (343050). If yours is none of these, name your eggs in the settings of the extension.

## How the page talks to the game

Through the console of the panel, as you would by hand: it sends one of the known commands and reads what the game writes. The console of this game takes
Lua. So whatever a person types is written into the command as a text in which every sign that could end it stands as a number; nothing can break out of it.
Ids of players are only taken in the shape Klei gives them.

Each question is a few lines in the console. The overview asks at most once in 45 seconds however many people look, and only while somebody looks. Where the
page does not understand an answer it shows you what the game wrote.

Settings, world options, mods, administrators and reserved places can be written at any time and count from the next start. The list of bans is written by the
game itself, so it is only changed by the game or while the server is off. A new file is written beside the old one, read again and only then moved into
place: a full disk leaves the old one whole. If somebody else changed the file meanwhile, nothing is written and you are told.

Some eggs write values into `cluster.ini` at every start, or give them in the start command. The page changes the variable of the egg there, if you may, and
says so where the egg leaves no choice.

## Outside calls

To Steam (`api.steampowered.com`), for the names of Workshop mods: the public questions that need no key. The panel sends only the numbers of the mods, and
remembers the answer for six hours. If Steam does not answer, the page shows the numbers instead. The server itself fetches the mods, as the game does it.

## Settings

Admin, Extensions, Don't Starve Together:

| Setting | At the start | |
| --- | --- | --- |
| Eggs of the game | empty | Empty: recognised by themselves |
| Safety copies kept | 10 | Copies made before restarts. Those made by hand and before new worlds are never cleared away |

## Rights

| Right | |
| --- | --- |
| `ext.dontstarve.view` | See the page, the overview and the plans |
| `ext.dontstarve.settings` | See and change the settings |
| `ext.dontstarve.token` | Set the server token. Nobody can read it here |
| `ext.dontstarve.players` | See players, write to them, kick, ban, reserve places |
| `ext.dontstarve.admins` | Name administrators of the game and take their rights away |
| `ext.dontstarve.worlds` | World options, copies, download, put back, go back in time, begin new worlds |
| `ext.dontstarve.mods` | Add, switch, set and remove mods. They can do anything the server can do |
| `ext.dontstarve.restart` | Restart, save, planned restarts |

All are off for helpers until you give them. On top of these a person needs the rights of the panel for what is touched: files, console, power, and startup
where the start command decides a setting. A planned restart checks all of them again before it does anything.

## With Plans and Zrzur Bot

`plans.json`: limits for the number of copies made by hand, and whether mods may be added. Without Plans, no limits.

With the extension Zrzur Bot, people can hear when a restart is coming or did not happen.

## What this page does not do

- **Run Lua.** A file with more than plain values in it, for example `local` at the top, is shown as such and left alone. Options a mod works out while it
  runs cannot be offered.
- **Look after two servers at once.** Where the caves run on another server, open the page there as well.
- **Copy the settings or the token with the world.** A copy holds the saves. If you bring an archive, only the folders `save` are taken from it.
- **Ban somebody with an end who is not in the game.** The game knows no command for that; for good is possible.
- **Stop a server that will not stop.** After ten minutes it gives up and says so. It never kills the game, so that the world stays whole.

## Limits, said openly

**This version was not tried with the real game.** It was tried on a real panel and a real node with a pretended game (`tests/game.py`), started like the usual
egg starts it, with two programs in one container. It prints what the game's own scripts print.

### Where the facts come from

- The start command, the folders and the files at the start: the [egg of the Pterodactyl community](https://github.com/ptero-eggs/game-eggs/tree/main/dont_starve).
- The console commands, the shape of their answers, the options of a world with their values, and how the lists of mods are read: the game's own Lua scripts,
  as they come with it, read in a public copy.
- How Steam answers for Workshop mods: tried with the real address, for a mod, a number that does not exist and a collection.
- The commands for messages, saving and going back: also the [wiki of the game](https://dontstarve.wiki.gg/wiki/Console/Don%27t_Starve_Together_Commands).

What we could not confirm at such a source, so it may differ:

- Klei's own guide to `cluster.ini` and `server.ini` could not be read by us (their forum refuses programs). Limits and usual values of the settings come from
  the egg and from guides of others.
- The words the game prints for a token that is missing, wrong or expired, and for a port that is taken, are known to us only from reports of others.
- The shape of the token. The page refuses only what is clearly none.
- The files in the folder `save`. The times you can go back to are read from the names in `save/session`; the game itself decides what it loads.
- That the whole world is on the disk a moment after `c_save()`. A copy is only kept if no file changed while it was made.

Also not tried: real players, a server entered in the list of the game, very large worlds, worlds on two machines, the Windows program, and mods from the
real Workshop on a real server.

## Remove it

    blx remove dontstarve

Removing it clears its tables in the panel's database: planned restarts and the list of past work. If you switched it off first, they stay, for the next time
you install it.

The game, its settings and mods stay as they are. The folder `.dontstarve` in the server's files stays too, with copies and earlier states of the files, among
them earlier tokens and passwords. Delete it when you no longer need them.

## Tests

    bash tests/run.sh <panel>        page, units, then every route on a real panel and node with a pretended game

## Made by Zrzur

This is part of [Bloxent](https://github.com/bloxent), a volunteer project by [Zrzur](https://zrzur.com/), the open-source group chat for friends and communities.
Questions and wishes: the issues here, or the [Zrzur server](https://zrzur.cc/zrzur).

## Licence

[PolyForm Perimeter 1.0.0](LICENSE). Copyright (c) 2026 [Zrzur](https://zrzur.com). In plain words (the licence itself is what counts):

- You may use it for free, also on a panel you earn money with.
- You may read the code, change it for yourself, and send changes back.
- You may not sell it, sell a changed version, or offer something in its place, not even for free.
- The notice with our name stays in every copy.
- Parts that came from others keep their own licence. They are named in the file.

The source is open to read; it is not "open source" in the sense of the Open Source Initiative, because of the third point.

The line "Bloxent by Zrzur" has to stay visible. Where it is removed or hidden, the extensions of Bloxent stop until it is back. The panel, its servers and its files are not touched, and nothing is sent to us. Other changes to the code are allowed as the license says.
