import useSWR, { ConfigInterface } from 'swr';
import { AxiosError } from 'axios';
import http from '@/api/http';

/** idle | downloading | waiting | installing | failed | unsupported */
export type NodeUpdateState = string;

export interface NodeUpdateStatus {
    state: NodeUpdateState;
    version: string | null;
    error: string | null;
    downloaded: number;
    size: number;
    installAt: Date | null;
}

export interface NodeUpdate {
    current: string | null;
    latest: string | null;
    available: boolean;
    /** False for nodes too old to update from the Panel: they need the installer once. */
    supported: boolean;
    /** Null while the node is offline (it is while it restarts into the new version). */
    status: NodeUpdateStatus | null;
    servers: { name: string; players: number | null }[];
}

// eslint-disable-next-line @typescript-eslint/no-explicit-any
const toNodeUpdate = (a: any): NodeUpdate => ({
    current: a.current,
    latest: a.latest,
    available: Boolean(a.available),
    supported: a.supported !== false,
    status: a.status
        ? {
              state: a.status.state,
              version: a.status.version || null,
              error: a.status.error || null,
              downloaded: a.status.downloaded || 0,
              size: a.status.size || 0,
              installAt: a.status.install_at ? new Date(a.status.install_at) : null,
          }
        : null,
    servers: a.servers || [],
});

export const useNodeUpdate = (
    uuid: string | null,
    withServers: boolean,
    config?: ConfigInterface<NodeUpdate, AxiosError>
) =>
    useSWR<NodeUpdate, AxiosError>(
        uuid ? ['node-update', uuid, withServers] : null,
        async () =>
            toNodeUpdate(
                (await http.get(`/api/client/nodes/${uuid}/update`, { params: { servers: withServers ? 1 : 0 } })).data
                    .attributes
            ),
        config
    );

export const startNodeUpdate = async (uuid: string, version: string, warnSeconds: number): Promise<NodeUpdate> =>
    toNodeUpdate(
        (await http.post(`/api/client/nodes/${uuid}/update`, { version, warn_seconds: warnSeconds })).data.attributes
    );
