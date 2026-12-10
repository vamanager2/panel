import http from '@/api/http';
import getFileContents from '@/api/server/files/getFileContents';
import saveFileContents from '@/api/server/files/saveFileContents';

export interface MinecraftPlayer {
    name: string;
    uuid: string | null;
}

export interface MinecraftPlayers {
    // False when the server did not answer (stopped, starting, or not Java Edition).
    reachable: boolean;
    version: string | null;
    motd: string | null;
    online: number;
    max: number;
    players: MinecraftPlayer[];
    // False when only a sample is known (the status ping lists at most 12 players).
    complete: boolean;
    source: 'ping' | 'rcon' | null;
    latencyMs: number | null;
    error: string | null;
}

export const getMinecraftPlayers = async (uuid: string): Promise<MinecraftPlayers> => {
    const { data } = await http.get(`/api/client/servers/${uuid}/minecraft/players`);

    return {
        reachable: data.reachable,
        version: data.version,
        motd: data.motd,
        online: data.online,
        max: data.max,
        players: data.players,
        complete: data.complete,
        source: data.source,
        latencyMs: data.latency_ms,
        error: data.error,
    };
};

export const lookupMinecraftProfile = async (
    uuid: string,
    name: string,
    offline: boolean
): Promise<{ name: string; uuid: string }> => {
    const { data } = await http.get(`/api/client/servers/${uuid}/minecraft/profile`, {
        params: { name, offline: offline ? 1 : 0 },
    });

    return data;
};

export const sendServerCommand = async (uuid: string, command: string): Promise<void> => {
    await http.post(`/api/client/servers/${uuid}/command`, { command });
};

export const sendPowerSignal = async (uuid: string, signal: 'start' | 'stop' | 'restart' | 'kill'): Promise<void> => {
    await http.post(`/api/client/servers/${uuid}/power`, { signal });
};

// Reads a file, or null when it does not exist yet.
export const readOptionalFile = async (uuid: string, file: string): Promise<string | null> => {
    try {
        return await getFileContents(uuid, file);
    } catch (error: any) {
        if (error?.response?.status === 404) return null;
        throw error;
    }
};

export { saveFileContents };
