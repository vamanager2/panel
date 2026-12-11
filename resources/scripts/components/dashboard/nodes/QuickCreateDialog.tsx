import React, { useEffect, useState } from 'react';
import { useHistory } from 'react-router-dom';
import tw from 'twin.macro';
import { Dialog } from '@/components/elements/dialog';
import { Button } from '@/components/elements/button/index';
import Input from '@/components/elements/Input';
import Select from '@/components/elements/Select';
import Label from '@/components/elements/Label';
import Spinner from '@/components/elements/Spinner';
import { Alert } from '@/components/elements/alert';
import { httpErrorToHuman } from '@/api/http';
import { getQuickCreate, PairedNode, QuickCreateOptions, quickCreateServer } from '@/api/nodes';

interface Props {
    node: PairedNode;
    open: boolean;
    onClose: () => void;
}

const STEPS = ['Type', 'Version', 'Memory'];

const gb = (mb: number) => `${(mb / 1024).toFixed(mb % 1024 === 0 ? 0 : 1)} GB`;

const memoryHint = (edition?: string, type?: string) => {
    if (edition === 'bedrock') return 'Bedrock servers run well with 1 to 2 GB.';
    if (edition === 'proxy') return 'A proxy needs little memory: 512 MB to 1 GB.';
    if (type === 'forge' || type === 'neoforge' || type === 'fabric')
        return 'Modded servers want 4 to 8 GB, more for big modpacks.';

    return 'A few friends play well with 2 to 4 GB.';
};

export default ({ node, open, onClose }: Props) => {
    const history = useHistory();
    const [options, setOptions] = useState<QuickCreateOptions | null>(null);
    const [error, setError] = useState<string | null>(null);
    const [step, setStep] = useState(0);
    const [type, setType] = useState('');
    const [version, setVersion] = useState('latest');
    const [name, setName] = useState('');
    const [memory, setMemory] = useState(2048);
    const [busy, setBusy] = useState(false);

    useEffect(() => {
        if (!open) return;
        setOptions(null);
        setError(null);
        setStep(0);
        setType('');
        getQuickCreate(node.uuid)
            .then((o) => {
                setOptions(o);
                setMemory(o.memory.default);
            })
            .catch((e) => setError(httpErrorToHuman(e)));
    }, [open, node.uuid]);

    const selected = options?.types.find((t) => t.key === type);
    const noRoom = options !== null && options.memory.max < options.memory.min;
    const nameValid = /^[\w .'-]{1,100}$/.test(name.trim());

    const choose = (key: string) => {
        const t = options?.types.find((x) => x.key === key);
        setType(key);
        setVersion('latest');
        setName(`${t?.name ?? 'Minecraft'} server`);
        setStep(1);
    };

    const create = () => {
        setBusy(true);
        setError(null);
        quickCreateServer(node.uuid, { type, version, memory, name: name.trim() })
            .then((identifier) => history.push(`/server/${identifier}`))
            .catch((e) => {
                setError(httpErrorToHuman(e));
                setBusy(false);
            });
    };

    return (
        <Dialog
            open={open}
            onClose={() => !busy && onClose()}
            title={`Quick create on ${node.name}`}
            description={STEPS.map((s, i) => (i === step ? `[${s}]` : s)).join('  ›  ')}
            preventExternalClose={busy}
        >
            {error && (
                <Alert type={'danger'} className={'mt-4'}>
                    {error}
                </Alert>
            )}
            {!options && !error && (
                <div css={tw`flex justify-center py-8`}>
                    <Spinner size={'large'} />
                </div>
            )}
            {noRoom && (
                <Alert type={'warning'} className={'mt-4'}>
                    This node has no memory left for another server. Remove a server or give the node more memory.
                </Alert>
            )}

            {options && !noRoom && step === 0 && (
                <div css={tw`grid grid-cols-1 sm:grid-cols-2 gap-2 mt-4`}>
                    {options.types.map((t) => (
                        <button
                            key={t.key}
                            type={'button'}
                            onClick={() => choose(t.key)}
                            css={tw`text-left p-3 rounded border border-neutral-600 bg-neutral-700 hover:border-primary-400 hover:bg-neutral-600 transition-colors duration-150`}
                        >
                            <p css={tw`font-header text-base`}>
                                {t.name}
                                {t.edition === 'bedrock' && (
                                    <span css={tw`ml-2 text-xs text-primary-300`}>Bedrock</span>
                                )}
                                {t.edition === 'proxy' && <span css={tw`ml-2 text-xs text-neutral-300`}>Proxy</span>}
                            </p>
                            <p css={tw`text-xs text-neutral-300 mt-1`}>{t.description}</p>
                        </button>
                    ))}
                </div>
            )}

            {options && selected && step === 1 && (
                <div css={tw`mt-4 space-y-4`}>
                    <div>
                        <Label htmlFor={'qc-version'}>{selected.name} version</Label>
                        <Select id={'qc-version'} value={version} onChange={(e) => setVersion(e.currentTarget.value)}>
                            {selected.versions.map((v) => (
                                <option key={v} value={v}>
                                    {v === 'latest' ? 'Latest (updates when you reinstall)' : `Minecraft ${v}`}
                                </option>
                            ))}
                        </Select>
                        {selected.key === 'neoforge' && (
                            <p css={tw`text-xs text-neutral-400 mt-1`}>NeoForge supports Minecraft 1.20.2 and later.</p>
                        )}
                    </div>
                    <div>
                        <Label htmlFor={'qc-name'}>Server name</Label>
                        <Input id={'qc-name'} value={name} onChange={(e) => setName(e.currentTarget.value)} />
                        {!nameValid && (
                            <p css={tw`text-xs text-red-400 mt-1`}>
                                Letters, numbers, spaces, dots, dashes and apostrophes only.
                            </p>
                        )}
                    </div>
                </div>
            )}

            {options && selected && step === 2 && (
                <div css={tw`mt-4`}>
                    <Label htmlFor={'qc-memory'}>Memory</Label>
                    <p css={tw`font-pixel text-3xl text-center my-3`}>{gb(memory)}</p>
                    <input
                        id={'qc-memory'}
                        type={'range'}
                        min={options.memory.min}
                        max={options.memory.max}
                        step={256}
                        value={memory}
                        onChange={(e) => setMemory(Number(e.currentTarget.value))}
                        css={tw`w-full`}
                    />
                    <div css={tw`flex justify-between text-xs text-neutral-400 mt-1`}>
                        <span>{gb(options.memory.min)}</span>
                        <span>{gb(options.memory.max)} free on this node</span>
                    </div>
                    <p css={tw`text-xs text-neutral-300 mt-3`}>{memoryHint(selected.edition, selected.key)}</p>
                    <p css={tw`text-xs text-neutral-400 mt-1`}>
                        It gets {gb(options.disk)} of disk and a public address, and starts as soon as it is installed.
                    </p>
                </div>
            )}

            <Dialog.Footer>
                {step > 0 && (
                    <Button.Text disabled={busy} onClick={() => setStep(step - 1)}>
                        Back
                    </Button.Text>
                )}
                <Button.Text disabled={busy} onClick={onClose}>
                    Cancel
                </Button.Text>
                {step === 1 && (
                    <Button disabled={!nameValid} onClick={() => setStep(2)}>
                        Next
                    </Button>
                )}
                {step === 2 && (
                    <Button disabled={busy} onClick={create}>
                        {busy ? 'Creating…' : 'Create server'}
                    </Button>
                )}
            </Dialog.Footer>
        </Dialog>
    );
};
