import {
    accessListCommand,
    accessListToFile,
    addToAccessList,
    escapeValue,
    parseAccessList,
    parseProperties,
    propertiesToObject,
    removeFromAccessList,
    setProperties,
} from '@/lib/minecraft';

const sample = `#Minecraft server properties
#Mon Dec 09 12:00:00 UTC 2026
motd=A Minecraft Server
server-port=25565
level-seed=
rcon.password=p\\=w\\:x
key\\ with\\ spaces = spaced value
long=one \\
    two
`;

describe('server.properties', () => {
    it('reads keys, escapes and continuation lines', () => {
        expect(propertiesToObject(parseProperties(sample))).toEqual({
            motd: 'A Minecraft Server',
            'server-port': '25565',
            'level-seed': '',
            'rcon.password': 'p=w:x',
            'key with spaces': 'spaced value',
            long: 'one two',
        });
    });

    it('rewrites only changed keys and appends new ones', () => {
        const out = setProperties(parseProperties(sample), {
            motd: 'Hi: §aall',
            'server-port': '25565',
            'white-list': 'true',
        });
        const lines = out.split('\n');
        expect(lines[0]).toBe('#Minecraft server properties');
        expect(lines[2]).toBe('motd=Hi\\: \\u00a7aall');
        expect(lines[3]).toBe('server-port=25565');
        expect(out).toContain('rcon.password=p\\=w\\:x\n');
        expect(out).toContain('long=one \\\n    two\n');
        expect(out.endsWith('white-list=true\n')).toBe(true);
        expect(propertiesToObject(parseProperties(out)).motd).toBe('Hi: §aall');
    });

    it('round-trips an unchanged file', () => {
        expect(setProperties(parseProperties(sample), {})).toBe(sample);
        expect(setProperties(parseProperties('a=1\r\nb=2'), {})).toBe('a=1\nb=2\n');
    });

    it('escapes values so they read back the same', () => {
        for (const v of ['plain', ' leading', 'back\\slash', 'a=b:c#d!e', 'line\nbreak', 'ünï']) {
            expect(propertiesToObject(parseProperties(`k=${escapeValue(v)}\n`)).k).toBe(v);
        }
    });
});

describe('whitelist.json / ops.json', () => {
    const alice = { uuid: 'a', name: 'Alice' };

    it('parses, adds without duplicates and removes case-insensitively', () => {
        expect(parseAccessList('')).toEqual([]);
        expect(() => parseAccessList('{}')).toThrow();
        let list = addToAccessList('whitelist', parseAccessList('[{"uuid":"b","name":"bob"}]'), alice);
        list = addToAccessList('whitelist', list, { uuid: 'a', name: 'alice' });
        expect(list).toEqual([
            { uuid: 'b', name: 'bob' },
            { uuid: 'a', name: 'alice' },
        ]);
        expect(removeFromAccessList(list, 'BOB')).toEqual([{ uuid: 'a', name: 'alice' }]);
        expect(accessListToFile([alice])).toBe('[\n  {\n    "uuid": "a",\n    "name": "Alice"\n  }\n]\n');
    });

    it('gives ops the default level', () => {
        expect(addToAccessList('ops', [], alice)).toEqual([{ ...alice, level: 4, bypassesPlayerLimit: false }]);
    });

    it('builds the matching console commands', () => {
        expect(accessListCommand('whitelist', 'add', 'Alice')).toBe('whitelist add Alice');
        expect(accessListCommand('whitelist', 'remove', 'Alice')).toBe('whitelist remove Alice');
        expect(accessListCommand('ops', 'add', 'Alice')).toBe('op Alice');
        expect(accessListCommand('ops', 'remove', 'Alice')).toBe('deop Alice');
    });
});
