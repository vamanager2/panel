import useSWR, { ConfigInterface } from 'swr';
import { AxiosError } from 'axios';
import http from '@/api/http';

export type RelayProvider = 'playit' | 'pangolin' | 'direct';

/** ok | starting | down | not_linked | not_configured | missing_agent | offline */
export type RelayState = string;

export interface NodeRelay {
    provider: RelayProvider;
    publicHost: string | null;
    available: Record<RelayProvider, boolean>;
    state: RelayState;
    error: string | null;
    playit: {
        linked: boolean;
        claim: 'waiting' | 'linked' | 'failed' | null;
        claimUrl: string | null;
        claimError: string | null;
    } | null;
    mappings: Record<string, number>;
}

// eslint-disable-next-line @typescript-eslint/no-explicit-any
const toNodeRelay = (a: any): NodeRelay => ({
    provider: a.provider,
    publicHost: a.public_host,
    available: a.available,
    state: a.state,
    error: a.error,
    playit: a.playit
        ? {
              linked: a.playit.linked,
              claim: a.playit.claim,
              claimUrl: a.playit.claim_url,
              claimError: a.playit.claim_error,
          }
        : null,
    mappings: a.mappings || {},
});

export const useNodeRelay = (uuid: string | null, config?: ConfigInterface<NodeRelay, AxiosError>) =>
    useSWR<NodeRelay, AxiosError>(
        uuid ? ['node-relay', uuid] : null,
        async () => toNodeRelay((await http.get(`/api/client/nodes/${uuid}/relay`)).data.attributes),
        config
    );

export const updateNodeRelay = async (uuid: string, provider: RelayProvider, publicHost?: string | null) =>
    toNodeRelay(
        (await http.put(`/api/client/nodes/${uuid}/relay`, { provider, public_host: publicHost || null })).data
            .attributes
    );

export const linkPlayit = async (uuid: string): Promise<string> =>
    (await http.post(`/api/client/nodes/${uuid}/relay/playit/link`)).data.claim_url;

export const unlinkPlayit = async (uuid: string): Promise<void> => {
    await http.delete(`/api/client/nodes/${uuid}/relay/playit`);
};

export interface JoinAddressEntry {
    id: number;
    primary: boolean;
    protocol: 'tcp' | 'udp';
    localPort: number;
    status: 'active' | 'pending' | 'manual' | 'error';
    address: string | null;
    error: string | null;
    instructions: { tunnelType: string; localAddress: string; localPort: number; agent: string } | null;
}

export interface JoinAddress {
    provider: RelayProvider;
    relayState: RelayState;
    relayError: string | null;
    dnsName: string | null;
    bedrock: boolean;
    addresses: JoinAddressEntry[];
}

// eslint-disable-next-line @typescript-eslint/no-explicit-any
const toJoinAddress = (a: any): JoinAddress => ({
    provider: a.provider,
    relayState: a.relay_state,
    relayError: a.relay_error,
    dnsName: a.dns_name,
    bedrock: a.bedrock,
    // eslint-disable-next-line @typescript-eslint/no-explicit-any
    addresses: a.addresses.map((e: any) => ({
        id: e.id,
        primary: e.primary,
        protocol: e.protocol,
        localPort: e.local_port,
        status: e.status,
        address: e.address,
        error: e.error,
        instructions: e.instructions
            ? {
                  tunnelType: e.instructions.tunnel_type,
                  localAddress: e.instructions.local_address,
                  localPort: e.instructions.local_port,
                  agent: e.instructions.agent,
              }
            : null,
    })),
});

export const useJoinAddress = (uuid: string, config?: ConfigInterface<JoinAddress, AxiosError>) =>
    useSWR<JoinAddress, AxiosError>(
        ['join-address', uuid],
        async () => toJoinAddress((await http.get(`/api/client/servers/${uuid}/network/join`)).data.attributes),
        config
    );

export const setJoinAddress = async (uuid: string, mapping: number, address: string | null) =>
    toJoinAddress((await http.put(`/api/client/servers/${uuid}/network/join/${mapping}`, { address })).data.attributes);

/** Whether the relay works well enough to show its addresses without a warning. */
export const relayHealthy = (state: RelayState) => state === 'ok' || state === 'starting';

export const relayStateText = (state: RelayState, provider: RelayProvider): string => {
    switch (state) {
        case 'ok':
            return provider === 'direct' ? 'Direct (port forwarding)' : 'Connected';
        case 'starting':
            return 'Connecting…';
        case 'down':
            return 'The relay agent keeps stopping';
        case 'not_linked':
            return 'playit account not linked';
        case 'not_configured':
            return 'Waiting for Pangolin setup';
        case 'missing_agent':
            return 'Relay agent not installed on the node';
        case 'offline':
            return 'Node offline';
        default:
            return state;
    }
};

export const providerName = (p: RelayProvider): string =>
    p === 'playit' ? 'playit.gg' : p === 'pangolin' ? 'Pangolin' : 'Direct';
