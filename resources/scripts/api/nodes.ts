import useSWR, { ConfigInterface } from 'swr';
import { AxiosError } from 'axios';
import http from '@/api/http';
import { useUserSWRKey } from '@/plugins/useSWRKey';
import { RelayProvider } from '@/api/relay';

export type NodeStatus = 'online' | 'offline' | 'revoked' | 'direct';

export interface PairedNode {
    uuid: string;
    name: string;
    status: NodeStatus;
    connectionMode: 'tunnel' | 'direct';
    os: string | null;
    edition: string | null;
    version: string | null;
    hostname: string | null;
    relayProvider: RelayProvider;
    memory: number;
    disk: number;
    servers: number;
    owner: string | null;
    lastSeenAt: Date | null;
    createdAt: Date;
}

export interface NodeList {
    nodes: PairedNode[];
    canPair: boolean;
}

// eslint-disable-next-line @typescript-eslint/no-explicit-any
export const toPairedNode = (a: any): PairedNode => ({
    uuid: a.uuid,
    name: a.name,
    status: a.status,
    connectionMode: a.connection_mode,
    os: a.os,
    edition: a.edition,
    version: a.version,
    hostname: a.hostname,
    relayProvider: a.relay_provider,
    memory: a.memory,
    disk: a.disk,
    servers: a.servers,
    owner: a.owner,
    lastSeenAt: a.last_seen_at ? new Date(a.last_seen_at) : null,
    createdAt: new Date(a.created_at),
});

export const useNodes = (config?: ConfigInterface<NodeList, AxiosError>) => {
    const key = useUserSWRKey(['nodes']);

    return useSWR<NodeList, AxiosError>(
        key,
        async () => {
            const { data } = await http.get('/api/client/nodes');

            return {
                // eslint-disable-next-line @typescript-eslint/no-explicit-any
                nodes: data.data.map((d: any) => toPairedNode(d.attributes)),
                canPair: Boolean(data.meta?.can_pair),
            };
        },
        config
    );
};

export const pairNode = async (code: string, name: string): Promise<PairedNode> => {
    const { data } = await http.post('/api/client/nodes', { code, name });

    return toPairedNode(data.attributes);
};

export const revokeNode = async (uuid: string): Promise<void> => {
    await http.delete(`/api/client/nodes/${uuid}`);
};
