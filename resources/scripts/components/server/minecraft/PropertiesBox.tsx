import React, { useEffect, useMemo, useState } from 'react';
import tw from 'twin.macro';
import TitledGreyBox from '@/components/elements/TitledGreyBox';
import Button from '@/components/elements/Button';
import Input from '@/components/elements/Input';
import Label from '@/components/elements/Label';
import Select from '@/components/elements/Select';
import Switch from '@/components/elements/Switch';
import Spinner from '@/components/elements/Spinner';
import FlashMessageRender from '@/components/FlashMessageRender';
import { ServerContext } from '@/state/server';
import { usePermissions } from '@/plugins/usePermissions';
import useFlash from '@/plugins/useFlash';
import { readOptionalFile, saveFileContents, sendPowerSignal } from '@/api/server/minecraft';
import {
    knownPropertyKeys,
    managedProperties,
    parseProperties,
    PropertiesFile,
    PropertyField,
    propertiesToObject,
    propertySections,
    setProperties,
} from '@/lib/minecraft';

const FILE = 'server.properties';
const FLASH = 'minecraft:properties';

interface Props {
    onLoaded: (values: Record<string, string>) => void;
}

export default ({ onLoaded }: Props) => {
    const uuid = ServerContext.useStoreState((state) => state.server.data!.uuid);
    const status = ServerContext.useStoreState((state) => state.status.value);
    const [canUpdate, canRestart] = usePermissions(['file.update', 'control.restart']);
    const { addFlash, clearFlashes, clearAndAddHttpError } = useFlash();
    const [file, setFile] = useState<PropertiesFile | null | undefined>(undefined);
    const [values, setValues] = useState<Record<string, string>>({});
    // Switches are uncontrolled; a new version re-mounts them with the loaded values.
    const [version, setVersion] = useState(0);
    const [saving, setSaving] = useState(false);
    const [saved, setSaved] = useState(false);

    const original = useMemo(() => (file ? propertiesToObject(file) : {}), [file]);
    const changed = Object.keys(values).filter((k) => values[k] !== original[k]);
    const others = Object.keys(original)
        .filter((k) => !knownPropertyKeys.has(k) && !managedProperties.includes(k))
        .sort();

    const load = () =>
        readOptionalFile(uuid, FILE)
            .then((text) => {
                const parsed = text === null ? null : parseProperties(text);
                const obj = parsed ? propertiesToObject(parsed) : {};
                setFile(parsed);
                setValues(obj);
                setVersion((v) => v + 1);
                onLoaded(obj);
            })
            .catch((error) => {
                setFile(null);
                clearAndAddHttpError({ key: FLASH, error });
            });

    useEffect(() => {
        load();
    }, [uuid]);

    const save = () => {
        if (!file) return;
        clearFlashes(FLASH);
        setSaving(true);
        const update: Record<string, string> = {};
        changed.forEach((k) => (update[k] = values[k]));
        saveFileContents(uuid, FILE, setProperties(file, update))
            .then(() => load())
            .then(() => {
                setSaved(true);
                addFlash({
                    key: FLASH,
                    type: 'success',
                    message:
                        status === 'offline'
                            ? 'Saved. The changes apply when the server starts.'
                            : 'Saved. Restart the server to apply the changes.',
                });
            })
            .catch((error) => clearAndAddHttpError({ key: FLASH, error }))
            .then(() => setSaving(false));
    };

    const restart = () => {
        sendPowerSignal(uuid, 'restart')
            .then(() => {
                setSaved(false);
                clearFlashes(FLASH);
            })
            .catch((error) => clearAndAddHttpError({ key: FLASH, error }));
    };

    const set = (key: string, value: string) => {
        setSaved(false);
        setValues((v) => ({ ...v, [key]: value }));
    };

    const field = (f: PropertyField) => {
        const set_ = f.key in values;
        const value = values[f.key] ?? f.def ?? '';
        const id = `prop-${f.key}`;
        if (f.kind === 'boolean') {
            return (
                <div key={`${f.key}-${version}`} css={tw`mb-4`}>
                    <Switch
                        name={f.key}
                        label={f.label}
                        description={f.description}
                        defaultChecked={value === 'true'}
                        readOnly={!canUpdate}
                        onChange={(e) => set(f.key, e.currentTarget.checked ? 'true' : 'false')}
                    />
                </div>
            );
        }

        return (
            <div key={f.key} css={tw`mb-4`}>
                <Label htmlFor={id}>{f.label}</Label>
                {f.kind === 'select' ? (
                    <Select
                        id={id}
                        value={value}
                        disabled={!canUpdate}
                        onChange={(e) => set(f.key, e.currentTarget.value)}
                    >
                        {!f.options!.includes(value) && <option value={value}>{value || '(not set)'}</option>}
                        {f.options!.map((o) => (
                            <option key={o} value={o}>
                                {o[0].toUpperCase() + o.slice(1)}
                            </option>
                        ))}
                    </Select>
                ) : (
                    <Input
                        id={id}
                        type={f.kind === 'number' ? 'number' : f.kind === 'password' ? 'password' : 'text'}
                        min={f.min}
                        max={f.max}
                        value={set_ ? value : ''}
                        placeholder={set_ ? undefined : f.def}
                        readOnly={!canUpdate}
                        autoComplete={'off'}
                        onChange={(e) => set(f.key, e.currentTarget.value)}
                    />
                )}
                {f.description && <p css={tw`text-xs text-neutral-400 mt-1`}>{f.description}</p>}
            </div>
        );
    };

    return (
        <TitledGreyBox title={'Server properties'} css={tw`mb-6`}>
            <FlashMessageRender byKey={FLASH} css={tw`mb-3`} />
            {file === undefined ? (
                <Spinner size={'small'} centered />
            ) : file === null ? (
                <p css={tw`text-sm text-neutral-300`}>
                    There is no server.properties yet. Start the server once and it will be created.
                </p>
            ) : (
                <>
                    <div css={tw`grid gap-x-8 md:grid-cols-2 xl:grid-cols-4`}>
                        {propertySections.map((section) => (
                            <div key={section.title}>
                                <p css={tw`font-pixel text-sm text-neutral-200 mb-3`}>{section.title}</p>
                                {section.fields.map(field)}
                            </div>
                        ))}
                    </div>
                    {others.length > 0 && (
                        <details css={tw`mt-2`}>
                            <summary css={tw`cursor-pointer text-sm text-neutral-200`}>
                                Other settings ({others.length})
                            </summary>
                            <div css={tw`grid gap-x-8 md:grid-cols-2 xl:grid-cols-3 mt-4`}>
                                {others.map((k) => field({ key: k, label: k, kind: 'text' }))}
                            </div>
                        </details>
                    )}
                    <p css={tw`text-xs text-neutral-400 mt-4`}>
                        The port and address ({managedProperties.join(', ')}) come from the server&apos;s Network
                        settings and are set each time it starts.
                    </p>
                    {canUpdate && (
                        <div css={tw`flex justify-end gap-2 mt-4`}>
                            {saved && canRestart && status !== 'offline' && (
                                <Button type={'button'} color={'grey'} isSecondary onClick={restart}>
                                    Restart now
                                </Button>
                            )}
                            <Button
                                type={'button'}
                                onClick={save}
                                disabled={changed.length === 0 || saving}
                                isLoading={saving}
                            >
                                Save{changed.length > 0 && ` (${changed.length})`}
                            </Button>
                        </div>
                    )}
                </>
            )}
        </TitledGreyBox>
    );
};
