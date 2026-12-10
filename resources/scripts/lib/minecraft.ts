// Helpers for Minecraft: Java Edition server files: server.properties, whitelist.json
// and ops.json. Edits keep the file's comments, order and untouched lines as they were.

export const PLAYER_NAME = /^[A-Za-z0-9_]{1,16}$/;

// ---------------------------------------------------------------------------------------
// server.properties (Java .properties format)
// ---------------------------------------------------------------------------------------

interface PropertyLine {
    raw: string;
    key?: string;
    value?: string;
}

export interface PropertiesFile {
    lines: PropertyLine[];
}

const unescape = (s: string): string =>
    s.replace(/\\(u[0-9a-fA-F]{4}|.)/g, (_, c: string) => {
        if (c.length === 5) return String.fromCharCode(parseInt(c.slice(1), 16));
        return ({ t: '\t', n: '\n', r: '\r', f: '\f' } as Record<string, string>)[c] ?? c;
    });

const escapeKey = (s: string): string => s.replace(/([\\:=#! ])/g, '\\$1');

export const escapeValue = (s: string): string =>
    s
        .replace(/\\/g, '\\\\')
        .replace(/\n/g, '\\n')
        .replace(/\r/g, '\\r')
        .replace(/\t/g, '\\t')
        .replace(/([:=#!])/g, '\\$1')
        .replace(/^ /, '\\ ')
        .replace(/[^\x20-\x7e]/g, (c) => '\\u' + c.charCodeAt(0).toString(16).padStart(4, '0'));

export const parseProperties = (text: string): PropertiesFile => {
    const lines: PropertyLine[] = [];
    // Continuation lines (ending in an odd number of backslashes) are joined first.
    const physical = text.replace(/\r\n?/g, '\n').split('\n');
    if (physical.length && physical[physical.length - 1] === '') physical.pop();
    for (let i = 0; i < physical.length; i++) {
        let raw = physical[i];
        let logical = raw.replace(/^\s+/, '');
        if (logical === '' || logical[0] === '#' || logical[0] === '!') {
            lines.push({ raw });
            continue;
        }
        while (/(^|[^\\])(\\\\)*\\$/.test(logical) && i + 1 < physical.length) {
            i++;
            raw += '\n' + physical[i];
            logical = logical.slice(0, -1) + physical[i].replace(/^\s+/, '');
        }
        const m = /^((?:\\.|[^\\:=\s])*)\s*[:=]?\s*(.*)$/s.exec(logical);
        if (!m) {
            lines.push({ raw });
            continue;
        }
        lines.push({ raw, key: unescape(m[1]), value: unescape(m[2]) });
    }
    return { lines };
};

export const propertiesToObject = (file: PropertiesFile): Record<string, string> => {
    const out: Record<string, string> = {};
    file.lines.forEach((l) => {
        if (l.key !== undefined) out[l.key] = l.value ?? '';
    });
    return out;
};

// Returns the file with the given values set. Changed keys are rewritten in place, new
// keys are appended, and every other line is kept byte for byte.
export const setProperties = (file: PropertiesFile, values: Record<string, string>): string => {
    const pending = { ...values };
    const out = file.lines.map((l) => {
        if (l.key === undefined || !(l.key in pending)) return l.raw;
        const v = pending[l.key];
        delete pending[l.key];
        if (v === l.value) return l.raw;
        return `${escapeKey(l.key)}=${escapeValue(v)}`;
    });
    Object.keys(pending).forEach((k) => out.push(`${escapeKey(k)}=${escapeValue(pending[k])}`));
    return out.join('\n') + '\n';
};

export type PropertyKind = 'text' | 'number' | 'boolean' | 'select' | 'password';

export interface PropertyField {
    key: string;
    label: string;
    kind: PropertyKind;
    description?: string;
    options?: string[];
    min?: number;
    max?: number;
}

export interface PropertySection {
    title: string;
    fields: PropertyField[];
}

// The settings most people change. Every other key is shown under "Other settings".
export const propertySections: PropertySection[] = [
    {
        title: 'General',
        fields: [
            { key: 'motd', label: 'Message of the day', kind: 'text', description: 'Shown in the server list.' },
            { key: 'max-players', label: 'Max players', kind: 'number', min: 1, max: 10000 },
            {
                key: 'online-mode',
                label: 'Online mode',
                kind: 'boolean',
                description: 'Check players against Mojang accounts. Turn off only behind a proxy such as Velocity.',
            },
            { key: 'pvp', label: 'PvP', kind: 'boolean' },
            {
                key: 'allow-flight',
                label: 'Allow flight',
                kind: 'boolean',
                description: 'Stops kicks for flying with mods.',
            },
        ],
    },
    {
        title: 'Gameplay',
        fields: [
            {
                key: 'gamemode',
                label: 'Game mode',
                kind: 'select',
                options: ['survival', 'creative', 'adventure', 'spectator'],
            },
            { key: 'force-gamemode', label: 'Force game mode on join', kind: 'boolean' },
            { key: 'difficulty', label: 'Difficulty', kind: 'select', options: ['peaceful', 'easy', 'normal', 'hard'] },
            { key: 'hardcore', label: 'Hardcore', kind: 'boolean' },
            { key: 'spawn-monsters', label: 'Spawn monsters', kind: 'boolean' },
            { key: 'allow-nether', label: 'Allow the Nether', kind: 'boolean' },
            { key: 'enable-command-block', label: 'Command blocks', kind: 'boolean' },
            { key: 'spawn-protection', label: 'Spawn protection radius', kind: 'number', min: 0, max: 1000 },
        ],
    },
    {
        title: 'World',
        fields: [
            { key: 'level-name', label: 'World folder', kind: 'text', description: 'A new name creates a new world.' },
            { key: 'level-seed', label: 'Seed', kind: 'text', description: 'Only used when a world is created.' },
            { key: 'view-distance', label: 'View distance', kind: 'number', min: 3, max: 32 },
            { key: 'simulation-distance', label: 'Simulation distance', kind: 'number', min: 3, max: 32 },
        ],
    },
    {
        title: 'Access',
        fields: [
            { key: 'white-list', label: 'Whitelist', kind: 'boolean', description: 'Only listed players can join.' },
            {
                key: 'enforce-whitelist',
                label: 'Enforce whitelist',
                kind: 'boolean',
                description: 'Kick online players who are not listed when the whitelist is reloaded.',
            },
            {
                key: 'enable-rcon',
                label: 'RCON',
                kind: 'boolean',
                description: 'Lets the Panel list every online player, not only the first 12.',
            },
            { key: 'rcon.password', label: 'RCON password', kind: 'password' },
            { key: 'rcon.port', label: 'RCON port', kind: 'number', min: 1, max: 65535 },
        ],
    },
];

// Set by the Panel from the server's allocation on every start, so not editable here.
export const managedProperties = ['server-port', 'server-ip', 'query.port'];

export const knownPropertyKeys = new Set(propertySections.flatMap((s) => s.fields.map((f) => f.key)));

// ---------------------------------------------------------------------------------------
// whitelist.json and ops.json
// ---------------------------------------------------------------------------------------

export interface WhitelistEntry {
    uuid: string;
    name: string;
}

export interface OpEntry extends WhitelistEntry {
    level: number;
    bypassesPlayerLimit: boolean;
}

export type AccessList = 'whitelist' | 'ops';

export const accessListFile: Record<AccessList, string> = {
    whitelist: 'whitelist.json',
    ops: 'ops.json',
};

export const parseAccessList = <T extends WhitelistEntry>(text: string): T[] => {
    if (!text.trim()) return [];
    const data = JSON.parse(text);
    if (!Array.isArray(data)) throw new Error('The file is not a JSON list.');
    return data.filter((e) => e && typeof e.name === 'string') as T[];
};

export const addToAccessList = (
    list: AccessList,
    entries: WhitelistEntry[],
    player: WhitelistEntry
): (WhitelistEntry | OpEntry)[] => {
    const rest = entries.filter((e) => e.name.toLowerCase() !== player.name.toLowerCase() && e.uuid !== player.uuid);
    const entry = list === 'ops' ? { ...player, level: 4, bypassesPlayerLimit: false } : { ...player };
    return [...rest, entry];
};

export const removeFromAccessList = <T extends WhitelistEntry>(entries: T[], name: string): T[] =>
    entries.filter((e) => e.name.toLowerCase() !== name.toLowerCase());

export const accessListToFile = (entries: unknown[]): string => JSON.stringify(entries, null, 2) + '\n';

// Console commands that make the same change on a running server, which then writes the
// file itself.
export const accessListCommand = (list: AccessList, action: 'add' | 'remove', name: string): string => {
    if (list === 'whitelist') return `whitelist ${action} ${name}`;
    return action === 'add' ? `op ${name}` : `deop ${name}`;
};
