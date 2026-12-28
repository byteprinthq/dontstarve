"""A pretended Don't Starve Together server: one program for each world, as the usual egg starts them, with the console lines the game's own scripts print.

It is not the game and holds nothing of it. In the root of the server: /clock ("cycles season left phase" or "silent"), /people (lines of
"id|name|figure|star"), /lonely (the caves do not come to the main world), /deaf (the game does not say that it goes back or begins anew) and /shout
(lines to print at the start) tell it what to pretend; /told.txt holds every line the console was given, /booted-<world>.txt what it started with.
"""
import configparser
import glob
import os
import re
import shutil
import sys
import time

ROOT = '/home/container'
begun = time.time()


def out(text):
    print(time.strftime('[%H:%M:%S]: ', time.gmtime(time.time() - begun)) + text, flush=True)


def read(path, other=''):
    try:
        with open(path, encoding='utf-8') as file:
            return file.read()
    except OSError:
        return other


def write(path, text):
    os.makedirs(os.path.dirname(path) or '.', exist_ok=True)
    with open(path, 'w', encoding='utf-8') as file:
        file.write(text)


given = dict(zip([one[1:] for one in sys.argv[2::2]], sys.argv[3::2]))
home = os.path.join(given['persistent_storage_root'], given['conf_dir'], given['cluster'])
shard = given['shard']
mine = os.path.join(home, shard)
mark = ROOT + '/up-'


def ini(path):
    page = configparser.ConfigParser(interpolation=None, strict=False)
    page.read_string(read(path))
    return page


cluster = ini(home + '/cluster.ini')
main = ini(mine + '/server.ini').get('SHARD', 'is_master', fallback='false') == 'true'


def sessions(folder):
    return sorted(glob.glob(folder + '/save/session/*'), key=os.path.getmtime)


def snapshot(folder):
    last = sessions(folder)
    where = last[-1] if last else folder + '/save/session/%016X' % (abs(hash((folder, time.time()))) % 16 ** 16)
    old = sorted(name for name in (os.listdir(where) if last else []) if name.isdigit())
    write('%s/%010d' % (where, int(old[-1]) + 1 if old else 2), 'a morning ' * 40)
    write(folder + '/save/shardindex', 'KLEI     1 pretended')


def fresh(folder):
    shutil.rmtree(folder + '/save', ignore_errors=True)
    snapshot(folder)


def running():
    return [folder for folder in [home + '/Master', home + '/Caves'] if os.path.exists(mark + os.path.basename(folder))]


write(mark + shard, 'x')
out('PersistRootStorage is now ' + home)
for line in read(ROOT + '/shout').splitlines():
    main and out(line)
if main:
    for id in re.findall(r'^\s*ServerModSetup\("(\d+)"\)', read(ROOT + '/mods/dedicated_server_mods_setup.lua'), re.M):
        os.path.exists('%s/mods/workshop-%s' % (ROOT, id)) or write('%s/mods/workshop-%s/modinfo.lua' % (ROOT, id), read(ROOT + '/modinfo.lua', 'name = "Mod"\n'))
if not sessions(mine):
    snapshot(mine)
mods = re.findall(r'\["([\w -]+)"\]\s*=\s*\{\s*enabled = true', read(mine + '/modoverrides.lua'))
write('%s/booted-%s.txt' % (ROOT, shard), 'players=%s port=%s mode=%s pvp=%s password=%s token=%s mods=%s' % (given['players'], given['port'], cluster.get('GAMEPLAY', 'game_mode', fallback='?'), cluster.get('GAMEPLAY', 'pvp', fallback='?'),
                                                                                  'yes' if cluster.get('NETWORK', 'cluster_password', fallback='') else 'no', len(read(home + '/cluster_token.txt')), ','.join(sorted(mods))))
if not main:
    out('[Shard] Slave world is starting')
    while 'c_shutdown()' not in (sys.stdin.readline() or 'c_shutdown()'):
        pass
    os.path.exists(mark + shard) and os.remove(mark + shard)
    out('Shutting down')
    sys.exit()

if not os.path.exists(ROOT + '/lonely'):
    for _ in range(40):
        if os.path.exists(mark + 'Caves'):
            out('World 1234(Caves) is now connected')
            break
        time.sleep(0.1)
out('Setting breakpad minidump AppID = 322330')


def people():
    return [one.split('|') for one in read(ROOT + '/people').split('\n') if one.count('|') == 3]


def plain(text):
    return re.sub(r'\\(\d{3})', lambda one: chr(int(one[1])), text)


for line in sys.stdin:
    line = line.rstrip('\n')
    if not line.strip():
        continue
    with open(ROOT + '/told.txt', 'a', encoding='utf-8') as file:
        file.write(line + '\n')
    out('RemoteCommandInput: "%s"' % line)
    deaf = os.path.exists(ROOT + '/deaf')
    one = re.fullmatch(r'(c_announce|TheNet:Kick|TheNet:Ban|TheNet:BanForTime)\("((?:[^"\\]|\\\d{3})*)"(?:,(\d+))?\)', line)
    if line.startswith('c_listplayers() local s'):
        for n, (id, name, figure, star) in enumerate(people()):
            out('%s[%d] (%s) %s <%s>' % ('*' if star else ' ', n + 1, id, name, figure))
        clock = read(ROOT + '/clock', '11 autumn 5 day').split()
        if clock != ['silent']:
            print('\t'.join(['[00:00:09]: byteprint', *clock, '1' if os.path.exists(mark + 'Caves') and not os.path.exists(ROOT + '/lonely') else '0']), flush=True)
    elif one and one[1] == 'c_announce':
        out('[Announcement] ' + plain(one[2]))
    elif one:
        left = [each for each in people() if each[0] != plain(one[2])]
        if len(left) < len(people()):
            out('[Leave Announcement] ' + plain(one[2]))
        write(ROOT + '/people', '\n'.join('|'.join(each) for each in left) + '\n')
    elif line == 'c_save()':
        for folder in running():
            snapshot(folder)
        out('Serializing world: session/pretended')
    elif re.fullmatch(r'c_rollback\(\d+\)', line):
        if not deaf:
            out('Received world rollback request: count=' + line[11:-1])
            for folder in running():
                where = sessions(folder)[-1]
                for name in sorted(os.listdir(where))[-int(line[11:-1]):]:
                    len(os.listdir(where)) > 1 and os.remove(where + '/' + name)
    elif line == 'c_regenerateworld()':
        if not deaf:
            out('Received world reset request')
            for folder in running():
                fresh(folder)
    elif line == 'c_shutdown()':
        break
    else:
        out('[string "%s"]:1: attempt to call a nil value' % line[:40])
snapshot(mine)
os.path.exists(mark + shard) and os.remove(mark + shard)
out('Shutting down')
