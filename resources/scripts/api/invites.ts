import useSWR, { ConfigInterface } from 'swr';
import { AxiosError } from 'axios';
import http from '@/api/http';
import { useUserSWRKey } from '@/plugins/useSWRKey';

export type InviteType = 'panel' | 'server';
export type InviteStatus = 'active' | 'expired' | 'used' | 'revoked';
export type InvitePreset = 'viewer' | 'operator' | 'coowner';
export type InviteRole = 'user' | 'admin';

export const presetNames: Record<InvitePreset, string> = {
    viewer: 'Viewer',
    operator: 'Operator',
    coowner: 'Co-owner',
};

export const presetDescriptions: Record<InvitePreset, string> = {
    viewer: 'Sees the console, files, backups and settings; cannot change anything.',
    operator:
        'Starts, stops and restarts the server, uses the console, edits files (also over SFTP) and makes backups.',
    coowner: 'Everything a subuser can do, including inviting and managing other users.',
};

export interface Invite {
    uuid: string;
    type: InviteType;
    status: InviteStatus;
    server: { identifier: string; name: string } | null;
    email: string | null;
    role: InviteRole | null;
    preset: InvitePreset | null;
    maxUses: number | null;
    uses: number;
    createdBy: string | null;
    expiresAt: Date | null;
    revokedAt: Date | null;
    lastUsedAt: Date | null;
    createdAt: Date;
}

export interface InviteList {
    invites: Invite[];
    canInviteToPanel: boolean;
    servers: { identifier: string; name: string }[];
}

const date = (v: string | null): Date | null => (v ? new Date(v) : null);

// eslint-disable-next-line @typescript-eslint/no-explicit-any
export const toInvite = (a: any): Invite => ({
    uuid: a.uuid,
    type: a.type,
    status: a.status,
    server: a.server,
    email: a.email,
    role: a.role,
    preset: a.preset,
    maxUses: a.max_uses,
    uses: a.uses,
    createdBy: a.created_by,
    expiresAt: date(a.expires_at),
    revokedAt: date(a.revoked_at),
    lastUsedAt: date(a.last_used_at),
    createdAt: new Date(a.created_at),
});

export const useInvites = (config?: ConfigInterface<InviteList, AxiosError>) => {
    const key = useUserSWRKey(['invites']);

    return useSWR<InviteList, AxiosError>(
        key,
        async () => {
            const { data } = await http.get('/api/client/invites');

            return {
                // eslint-disable-next-line @typescript-eslint/no-explicit-any
                invites: data.data.map((d: any) => toInvite(d.attributes)),
                canInviteToPanel: Boolean(data.meta?.can_invite_to_panel),
                servers: data.meta?.servers || [],
            };
        },
        config
    );
};

export interface NewInvite {
    type: InviteType;
    server?: string;
    preset?: InvitePreset;
    role?: InviteRole;
    email?: string;
    maxUses?: number | null;
    expiresInHours?: number | null;
}

/** Creates an invite; the returned url is only available now. */
export const createInvite = async (values: NewInvite): Promise<{ invite: Invite; url: string }> => {
    const { data } = await http.post('/api/client/invites', {
        type: values.type,
        server: values.type === 'server' ? values.server : undefined,
        preset: values.type === 'server' ? values.preset : undefined,
        role: values.type === 'panel' ? values.role : undefined,
        email: values.email || undefined,
        max_uses: values.maxUses || undefined,
        expires_in_hours: values.expiresInHours || undefined,
    });

    return { invite: toInvite(data.attributes), url: data.meta.url };
};

export const revokeInvite = async (uuid: string): Promise<void> => {
    await http.delete(`/api/client/invites/${uuid}`);
};

/** The signed-in user accepts a server invite; returns the server identifier. */
export const redeemInvite = async (token: string): Promise<string> => {
    const { data } = await http.post('/api/client/invites/redeem', { token });

    return data.attributes.server;
};

export interface InvitePreview {
    type: InviteType;
    status: InviteStatus;
    server: string | null;
    preset: InvitePreset | null;
    role: InviteRole | null;
    email: string | null;
    invitedBy: string | null;
    expiresAt: Date | null;
    appName: string;
}

export const getInvitePreview = async (token: string): Promise<InvitePreview> => {
    const { data } = await http.get(`/auth/invites/${encodeURIComponent(token)}`);

    return {
        type: data.type,
        status: data.status,
        server: data.server,
        preset: data.preset,
        role: data.role,
        email: data.email,
        invitedBy: data.invited_by,
        expiresAt: date(data.expires_at),
        appName: data.app_name,
    };
};

export interface Registration {
    username: string;
    email: string;
    nameFirst: string;
    nameLast: string;
    password: string;
    passwordConfirmation: string;
}

/** Signs up through an invite (and signs in); returns where to go next. */
export const registerWithInvite = async (token: string, values: Registration): Promise<string> => {
    const { data } = await http.post(`/auth/invites/${encodeURIComponent(token)}/register`, {
        username: values.username,
        email: values.email,
        name_first: values.nameFirst,
        name_last: values.nameLast,
        password: values.password,
        password_confirmation: values.passwordConfirmation,
    });

    return data.intended || '/';
};
