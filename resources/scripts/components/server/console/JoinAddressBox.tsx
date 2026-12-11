import React, { useState } from 'react';
import copy from 'copy-to-clipboard';
import { ServerContext } from '@/state/server';
import Can from '@/components/elements/Can';
import Input from '@/components/elements/Input';
import Button from '@/components/elements/Button';
import { Alert } from '@/components/elements/alert';
import { httpErrorToHuman } from '@/api/http';
import {
    JoinAddressEntry,
    providerName,
    relayHealthy,
    relayStateText,
    setJoinAddress,
    useJoinAddress,
} from '@/api/relay';

const CopyButton = ({ text }: { text: string }) => {
    const [copied, setCopied] = useState(false);

    return (
        <Button
            size={'xsmall'}
            isSecondary
            onClick={() => {
                copy(text);
                setCopied(true);
                setTimeout(() => setCopied(false), 1500);
            }}
        >
            {copied ? 'Copied!' : 'Copy'}
        </Button>
    );
};

const ManualStep = ({
    uuid,
    entry,
    bedrock,
    onSaved,
}: {
    uuid: string;
    entry: JoinAddressEntry;
    bedrock: boolean;
    onSaved: () => void;
}) => {
    const [value, setValue] = useState('');
    const [error, setError] = useState<string | null>(null);
    const [saving, setSaving] = useState(false);
    const i = entry.instructions!;

    const save = () => {
        setSaving(true);
        setError(null);
        setJoinAddress(uuid, entry.id, value)
            .then(onSaved)
            .catch((e) => setError(httpErrorToHuman(e)))
            .finally(() => setSaving(false));
    };

    return (
        <div className={'text-sm bg-neutral-800 p-3 mt-2'}>
            <p className={'mb-2'}>
                Add a tunnel on{' '}
                <a
                    href={'https://playit.gg/account/tunnels'}
                    target={'_blank'}
                    rel={'noopener noreferrer'}
                    className={'underline text-primary-300'}
                >
                    playit.gg
                </a>{' '}
                for port {entry.localPort}/{entry.protocol.toUpperCase()}:
            </p>
            <ul className={'text-xs text-neutral-300 space-y-1 mb-3'}>
                <li>
                    Tunnel type: <strong>{i.tunnelType}</strong>
                </li>
                <li>
                    Agent: <strong>{i.agent}</strong>
                </li>
                <li>
                    Local address: <strong>{i.localAddress}</strong>, local port: <strong>{i.localPort}</strong>
                </li>
            </ul>
            <Can action={'allocation.update'}>
                <p className={'text-xs mb-1'}>Then paste the address playit shows (with its port):</p>
                <div className={'flex gap-2'}>
                    <Input
                        value={value}
                        placeholder={'147.185.221.10:25565'}
                        onChange={(e) => setValue(e.currentTarget.value)}
                    />
                    <Button size={'small'} disabled={!value || saving} onClick={save}>
                        Save
                    </Button>
                </div>
                {error && <p className={'text-xs text-red-300 mt-1'}>{error}</p>}
                {bedrock && entry.primary && entry.protocol === 'udp' && (
                    <p className={'text-xs text-neutral-400 mt-1'}>
                        Restart the server after saving: Bedrock sends this address to players when they join.
                    </p>
                )}
            </Can>
        </div>
    );
};

/**
 * The address players type to join, with a Copy button. Warns instead of showing a dead
 * address when the node's relay is down.
 */
export default ({ className }: { className?: string }) => {
    const uuid = ServerContext.useStoreState((state) => state.server.data!.uuid);
    const { data, mutate } = useJoinAddress(uuid, { refreshInterval: 15000 });

    if (!data || data.addresses.length === 0) {
        return null;
    }

    const healthy = relayHealthy(data.relayState);
    // Bedrock players join over TCP; the UDP port of the same allocation carries the game
    // itself and its address is sent to them by the server, so it is not shown.
    const gameplay = (a: JoinAddressEntry) => data.bedrock && a.primary && a.protocol === 'udp';
    const primary = data.addresses.find((a) => a.primary && a.status === 'active' && !gameplay(a));
    let headline = primary?.address;
    if (primary && primary.protocol === 'tcp' && data.dnsName) {
        // Bedrock does not look up SRV records, so its players need the port.
        headline = data.bedrock ? `${data.dnsName}:${primary.address!.split(':').pop()}` : data.dnsName;
    }
    const others = data.addresses.filter((a) => a.status === 'active' && a !== primary && !gameplay(a));
    const manual = data.addresses.filter((a) => a.status === 'manual' && a.instructions);
    const errors = data.addresses.filter((a) => a.status === 'error' && a.error);

    return (
        <div className={`bg-neutral-700 p-4 ${className || ''}`}>
            <div className={'flex items-center justify-between mb-2'}>
                <h2 className={'font-header text-sm text-neutral-200'}>
                    Join address{data.bedrock ? ' (Bedrock)' : ''}
                </h2>
                <span className={'text-xs text-neutral-400'}>via {providerName(data.provider)}</span>
            </div>

            {!healthy && (
                <Alert type={'warning'} className={'mb-3'}>
                    Players can&apos;t join right now: {relayStateText(data.relayState, data.provider)}.
                    {data.relayError ? ` ${data.relayError}` : ''}
                </Alert>
            )}

            {headline && (
                <div className={`flex items-center gap-3 ${healthy ? '' : 'opacity-50'}`}>
                    <p className={'font-pixel text-xl sm:text-2xl text-primary-200 break-all flex-1'}>{headline}</p>
                    <CopyButton text={headline} />
                </div>
            )}
            {headline && primary && headline !== primary.address && (
                <p className={'text-xs text-neutral-400 mt-1'}>or {primary.address}</p>
            )}

            {others.length > 0 && (
                <ul className={'text-xs text-neutral-300 mt-3 space-y-1'}>
                    {others.map((a) => (
                        <li key={a.id} className={'flex items-center gap-2'}>
                            <span className={'text-neutral-400'}>
                                Port {a.localPort}/{a.protocol.toUpperCase()}:
                            </span>
                            <span className={'font-mono'}>{a.address}</span>
                            <CopyButton text={a.address!} />
                        </li>
                    ))}
                </ul>
            )}

            {manual.map((a) => (
                <ManualStep key={a.id} uuid={uuid} entry={a} bedrock={data.bedrock} onSaved={() => mutate()} />
            ))}

            {errors.map((a) => (
                <p key={a.id} className={'text-xs text-yellow-300 mt-2'}>
                    Port {a.localPort}/{a.protocol.toUpperCase()}: {a.error}
                </p>
            ))}
        </div>
    );
};
