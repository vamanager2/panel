import React, { useEffect, useState } from 'react';
import tw from 'twin.macro';
import styled from 'styled-components/macro';
import { Field, Form, Formik, FormikHelpers } from 'formik';
import { object, string } from 'yup';
import { formatDistanceToNow } from 'date-fns';
import PageContentBlock from '@/components/elements/PageContentBlock';
import ContentBox from '@/components/elements/ContentBox';
import GreyRowBox from '@/components/elements/GreyRowBox';
import FlashMessageRender from '@/components/FlashMessageRender';
import FormikFieldWrapper from '@/components/elements/FormikFieldWrapper';
import SpinnerOverlay from '@/components/elements/SpinnerOverlay';
import Input from '@/components/elements/Input';
import Button from '@/components/elements/Button';
import StatusLight from '@/components/elements/StatusLight';
import { Dialog } from '@/components/elements/dialog';
import Code from '@/components/elements/Code';
import { useFlashKey } from '@/plugins/useFlash';
import { pairNode, PairedNode, revokeNode, useNodes } from '@/api/nodes';
import { bytesToString, mbToBytes } from '@/lib/formatters';
import { providerName } from '@/api/relay';
import NodeRelayPanel from '@/components/dashboard/nodes/NodeRelayPanel';
import QuickCreateDialog from '@/components/dashboard/nodes/QuickCreateDialog';
import NodeUpdateDialog from '@/components/dashboard/nodes/NodeUpdateDialog';

const osName = (os: string | null): string | null => {
    switch (os) {
        case 'windows':
            return 'Windows';
        case 'windows-wsl2':
            return 'Windows (WSL2)';
        case 'linux':
            return 'Linux';
        default:
            return null;
    }
};

const CODE_PATTERN = /^[ABCDEFGHJKMNPQRSTUVWXYZ23456789]{4}-?[ABCDEFGHJKMNPQRSTUVWXYZ23456789]{4}$/;

// Styled here rather than with a css prop on <Field>: a css prop turns Field into a
// styled component, whose `as` prop then replaces Field itself and unbinds the input.
const CodeInput = styled(Input)`
    ${tw`font-pixel text-xl tracking-widest uppercase`}
`;

interface Values {
    code: string;
    name: string;
}

const statusText = (node: PairedNode): string => {
    switch (node.status) {
        case 'online':
            return 'Connected';
        case 'offline':
            return node.lastSeenAt
                ? `Offline, last seen ${formatDistanceToNow(node.lastSeenAt, { addSuffix: true })}`
                : 'Waiting for the node to connect';
        case 'revoked':
            return 'Removed: the node is back to showing a pairing code';
        default:
            return 'Classic node (direct connection)';
    }
};

const AddNodeForm = ({ onPaired }: { onPaired: (node: PairedNode) => void }) => {
    const { clearAndAddHttpError } = useFlashKey('nodes');

    const submit = (values: Values, { setSubmitting, resetForm }: FormikHelpers<Values>) => {
        clearAndAddHttpError();
        pairNode(values.code, values.name)
            .then((node) => {
                resetForm();
                onPaired(node);
            })
            .catch((error) => clearAndAddHttpError(error))
            .then(() => setSubmitting(false));
    };

    return (
        <Formik
            onSubmit={submit}
            initialValues={{ code: '', name: '' }}
            validationSchema={object().shape({
                code: string()
                    .trim()
                    .uppercase()
                    .matches(CODE_PATTERN, 'Codes look like BXKS-7Q4M (no 0, O, 1, I or L).')
                    .required('Enter the code shown on the node.'),
                name: string()
                    .matches(/^[\w .-]{1,100}$/, 'Letters, numbers, spaces, dots and dashes only.')
                    .required('Give the node a name.'),
            })}
        >
            {({ isSubmitting }) => (
                <Form>
                    <SpinnerOverlay visible={isSubmitting} />
                    <ol css={tw`text-sm text-neutral-300 list-decimal pl-5 mb-6 space-y-1`}>
                        <li>
                            Install the node on the machine.
                            <div css={tw`mt-1`}>
                                Linux: <Code dark>curl -sSL {window.location.origin}/install-node.sh | sudo bash</Code>
                            </div>
                            <div css={tw`mt-1`}>
                                Windows 10/11:{' '}
                                <a href={'/download/node-windows'} css={tw`text-primary-300 underline`}>
                                    download the installer
                                </a>
                                . It runs servers natively, without WSL or Docker, and works on Windows Home.
                            </div>
                        </li>
                        <li>
                            The installer shows a pairing code. You also find it in the tray icon on Windows, with{' '}
                            <Code>vamanager2-node status</Code> on Linux, or on the node&apos;s setup page (port 8099).
                        </li>
                        <li>Enter the code here. It is valid for 15 minutes and works once.</li>
                    </ol>
                    <FormikFieldWrapper label={'Pairing code'} name={'code'} css={tw`mb-6`}>
                        <Field
                            name={'code'}
                            as={CodeInput}
                            placeholder={'XXXX-XXXX'}
                            autoComplete={'off'}
                            spellCheck={false}
                        />
                    </FormikFieldWrapper>
                    <FormikFieldWrapper label={'Node name'} name={'name'}>
                        <Field name={'name'} as={Input} placeholder={'Basement PC'} />
                    </FormikFieldWrapper>
                    <div css={tw`flex justify-end mt-6`}>
                        <Button type={'submit'}>Pair node</Button>
                    </div>
                </Form>
            )}
        </Formik>
    );
};

// Whether release a is newer than version b (see NodeReleaseRepository::newer).
const newer = (a: string, b: string | null): boolean => {
    const parse = (v: string) => {
        const m = /^v?(\d+)\.(\d+)\.(\d+)(?:-([0-9A-Za-z.]+))?$/.exec(v);
        return m ? { n: [Number(m[1]), Number(m[2]), Number(m[3])], pre: m[4] || '' } : null;
    };
    const x = parse(a);
    const y = b ? parse(b) : null;
    if (!x) return false;
    if (!y) return true;
    for (let i = 0; i < 3; i++) {
        if (x.n[i] !== y.n[i]) return x.n[i] > y.n[i];
    }
    if (x.pre === y.pre) return false;
    if (!x.pre || !y.pre) return !x.pre;
    return x.pre > y.pre;
};

interface RowProps {
    node: PairedNode;
    release: string | null;
    onRevoke: () => void;
    onChanged: () => void;
}

const NodeRow = ({ node, release, onRevoke, onChanged }: RowProps) => {
    const [confirm, setConfirm] = useState(false);
    const [updateOpen, setUpdateOpen] = useState(false);
    const canUpdate =
        release !== null &&
        node.connectionMode === 'tunnel' &&
        node.os === 'windows' &&
        node.status === 'online' &&
        newer(release, node.version);
    const [relayOpen, setRelayOpen] = useState(false);
    const [createOpen, setCreateOpen] = useState(false);
    const light = node.status === 'online' || node.status === 'direct' ? 'running' : 'offline';

    return (
        <GreyRowBox css={tw`block`}>
            <div css={tw`flex flex-wrap items-center gap-x-4 gap-y-3`}>
                <Dialog.Confirm
                    open={confirm}
                    title={'Remove node'}
                    confirm={'Remove'}
                    onConfirmed={() => {
                        setConfirm(false);
                        onRevoke();
                    }}
                    onClose={() => setConfirm(false)}
                >
                    <Code>{node.name}</Code> will be disconnected and go back to showing a pairing code. Its servers
                    stay in the Panel until an administrator deletes the node.
                </Dialog.Confirm>
                <StatusLight status={light} size={18} label={statusText(node)} />
                <div css={tw`flex-1 min-w-[12rem]`}>
                    <p css={tw`font-header text-base truncate`}>{node.name}</p>
                    <p css={tw`text-xs text-neutral-300 mt-1`}>{statusText(node)}</p>
                    <p css={tw`text-xs text-neutral-400 mt-1`}>
                        {[
                            node.hostname,
                            osName(node.os),
                            node.version && `v${node.version}`,
                            `${bytesToString(mbToBytes(node.memory))} RAM`,
                            `${node.servers} ${node.servers === 1 ? 'server' : 'servers'}`,
                            node.owner && `owner ${node.owner}`,
                        ]
                            .filter(Boolean)
                            .join(' · ')}
                    </p>
                </div>
                <div css={tw`flex flex-wrap items-center justify-end gap-2 ml-auto`}>
                    {(canUpdate || updateOpen) && release && (
                        <Button size={'xsmall'} color={'green'} isSecondary onClick={() => setUpdateOpen(true)}>
                            Update to {release}
                        </Button>
                    )}
                    {(node.status === 'online' || node.status === 'direct') && (
                        <Button size={'xsmall'} onClick={() => setCreateOpen(true)}>
                            Create server
                        </Button>
                    )}
                    {node.connectionMode === 'tunnel' && node.status !== 'revoked' && (
                        <>
                            <Button size={'xsmall'} color={'grey'} isSecondary onClick={() => setRelayOpen((o) => !o)}>
                                Public address: {providerName(node.relayProvider)}
                            </Button>
                            <Button size={'xsmall'} color={'red'} isSecondary onClick={() => setConfirm(true)}>
                                Remove
                            </Button>
                        </>
                    )}
                </div>
            </div>
            {relayOpen && <NodeRelayPanel uuid={node.uuid} onChanged={onChanged} />}
            <QuickCreateDialog node={node} open={createOpen} onClose={() => setCreateOpen(false)} />
            {release && (
                <NodeUpdateDialog
                    node={node}
                    release={release}
                    open={updateOpen}
                    onClose={() => setUpdateOpen(false)}
                    onUpdated={onChanged}
                />
            )}
        </GreyRowBox>
    );
};

export default () => {
    const { clearAndAddHttpError } = useFlashKey('nodes');
    const { data, error, mutate } = useNodes({ refreshInterval: 5000, revalidateOnFocus: true });

    useEffect(() => {
        if (error) clearAndAddHttpError(error);
    }, [error]);

    const revoke = (uuid: string) => {
        clearAndAddHttpError();
        revokeNode(uuid)
            .then(() => mutate())
            .catch((e) => clearAndAddHttpError(e));
    };

    return (
        <PageContentBlock title={'Nodes'}>
            <FlashMessageRender byKey={'nodes'} css={tw`mb-4`} />
            <div css={tw`md:flex flex-nowrap gap-8 my-10`}>
                {data?.canPair && (
                    <ContentBox title={'Add a node'} css={tw`flex-none w-full md:w-5/12 mb-8 md:mb-0`}>
                        <AddNodeForm onPaired={() => mutate()} />
                    </ContentBox>
                )}
                <ContentBox title={'Your nodes'} css={tw`flex-1 min-w-0`}>
                    <SpinnerOverlay visible={!data && !error} />
                    {data && data.nodes.length === 0 && (
                        <p css={tw`text-center text-sm text-neutral-300 py-6`}>
                            No nodes yet. {data.canPair ? 'Pair one with the form.' : ''}
                        </p>
                    )}
                    <div css={tw`space-y-2`}>
                        {data?.nodes.map((node) => (
                            <NodeRow
                                key={node.uuid}
                                node={node}
                                release={data.release}
                                onRevoke={() => revoke(node.uuid)}
                                onChanged={() => mutate()}
                            />
                        ))}
                    </div>
                </ContentBox>
            </div>
        </PageContentBlock>
    );
};
