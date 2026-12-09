import React, { useEffect, useState } from 'react';
import tw from 'twin.macro';
import Button from '@/components/elements/Button';
import Input from '@/components/elements/Input';
import StatusLight from '@/components/elements/StatusLight';
import SpinnerOverlay from '@/components/elements/SpinnerOverlay';
import { useFlashKey } from '@/plugins/useFlash';
import {
    linkPlayit,
    providerName,
    RelayProvider,
    relayStateText,
    unlinkPlayit,
    updateNodeRelay,
    useNodeRelay,
} from '@/api/relay';

const PROVIDERS: { id: RelayProvider; title: string; text: string }[] = [
    {
        id: 'playit',
        title: 'playit.gg',
        text: 'Free relay. Link your playit account once, then add a tunnel in playit for each server.',
    },
    {
        id: 'pangolin',
        title: 'Pangolin',
        text: "This Panel's own relay server. Addresses are created automatically.",
    },
    {
        id: 'direct',
        title: 'Direct',
        text: "Port forwarding on the node's router. Players connect to your public address.",
    },
];

const lightFor = (state: string) =>
    state === 'ok' ? 'running' : state === 'starting' || state === 'not_linked' ? 'starting' : 'offline';

/**
 * "Public address" settings of one node: provider, status light and playit linking.
 */
export default ({ uuid, onChanged }: { uuid: string; onChanged?: () => void }) => {
    const { clearFlashes, clearAndAddHttpError } = useFlashKey('nodes');
    const { data, error, mutate } = useNodeRelay(uuid, { refreshInterval: 5000 });
    const [provider, setProvider] = useState<RelayProvider | null>(null);
    const [publicHost, setPublicHost] = useState('');
    const [busy, setBusy] = useState(false);

    useEffect(() => {
        if (data && provider === null) {
            setProvider(data.provider);
            setPublicHost(data.publicHost || '');
        }
    }, [data]);

    useEffect(() => {
        if (error) clearAndAddHttpError(error);
    }, [error]);

    const run = (fn: () => Promise<unknown>) => {
        clearFlashes();
        setBusy(true);
        fn()
            .then(() => mutate())
            .catch((e) => clearAndAddHttpError(e))
            .finally(() => setBusy(false));
    };

    const save = () =>
        run(async () => {
            const result = await updateNodeRelay(uuid, provider!, provider === 'direct' ? publicHost : null);
            await mutate(result, false);
            onChanged?.();
        });

    // The node answers with a playit link; it shows up below once the node is waiting for
    // approval (opening it from here would be blocked as a pop-up).
    const link = () => run(() => linkPlayit(uuid));

    if (!data) {
        return (
            <div css={tw`relative h-16`}>
                <SpinnerOverlay visible={!error} />
            </div>
        );
    }

    const dirty = provider !== data.provider || (provider === 'direct' && publicHost !== (data.publicHost || ''));

    return (
        <div css={tw`relative mt-3 pt-3 border-t border-neutral-600`}>
            <SpinnerOverlay visible={busy} />
            <div css={tw`flex items-center gap-2 mb-3`}>
                <StatusLight
                    status={lightFor(data.state)}
                    size={14}
                    label={relayStateText(data.state, data.provider)}
                />
                <p css={tw`text-sm`}>
                    {providerName(data.provider)}: {relayStateText(data.state, data.provider)}
                </p>
            </div>
            {data.error && <p css={tw`text-xs text-yellow-300 mb-3`}>{data.error}</p>}

            <div css={tw`grid gap-2 sm:grid-cols-3`}>
                {PROVIDERS.map((p) => {
                    const available = data.available[p.id];
                    return (
                        <button
                            key={p.id}
                            type={'button'}
                            disabled={!available}
                            onClick={() => setProvider(p.id)}
                            css={[
                                tw`text-left p-3 border-2 bg-neutral-700`,
                                provider === p.id ? tw`border-primary-400` : tw`border-neutral-600`,
                                !available && tw`opacity-50 cursor-not-allowed`,
                            ]}
                        >
                            <p css={tw`font-header text-sm`}>{p.title}</p>
                            <p css={tw`text-xs text-neutral-300 mt-1`}>
                                {available ? p.text : 'Not set up on this Panel.'}
                            </p>
                        </button>
                    );
                })}
            </div>

            {provider === 'direct' && (
                <div css={tw`mt-3`}>
                    <label css={tw`text-xs text-neutral-300`} htmlFor={`public-host-${uuid}`}>
                        Public address of the node&apos;s network (IP or host name)
                    </label>
                    <Input
                        id={`public-host-${uuid}`}
                        value={publicHost}
                        placeholder={'203.0.113.7 or home.example.com'}
                        onChange={(e) => setPublicHost(e.currentTarget.value)}
                    />
                </div>
            )}

            <div css={tw`flex flex-wrap items-center justify-end gap-2 mt-3`}>
                {data.provider === 'playit' && data.playit && !dirty && (
                    <>
                        {data.playit.claim === 'waiting' && data.playit.claimUrl && (
                            <a
                                href={data.playit.claimUrl}
                                target={'_blank'}
                                rel={'noopener noreferrer'}
                                css={tw`text-sm text-primary-300 underline mr-auto`}
                            >
                                Open playit to approve this node ↗
                            </a>
                        )}
                        {data.playit.claim === 'failed' && (
                            <p css={tw`text-xs text-red-300 mr-auto`}>{data.playit.claimError}</p>
                        )}
                        {data.playit.linked ? (
                            <Button
                                size={'xsmall'}
                                isSecondary
                                color={'grey'}
                                onClick={() => run(() => unlinkPlayit(uuid))}
                            >
                                Unlink playit
                            </Button>
                        ) : (
                            <Button size={'xsmall'} onClick={link}>
                                Link playit account
                            </Button>
                        )}
                    </>
                )}
                <Button size={'xsmall'} disabled={!dirty || !provider} onClick={save}>
                    Save
                </Button>
            </div>
        </div>
    );
};
