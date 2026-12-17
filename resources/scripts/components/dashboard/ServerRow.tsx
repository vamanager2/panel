import React, { useEffect, useRef, useState } from 'react';
import PixelIcon from '@/components/elements/PixelIcon';
import { Link } from 'react-router-dom';
import { Server } from '@/api/server/getServer';
import getServerResourceUsage, { ServerStats } from '@/api/server/getServerResourceUsage';
import { bytesToString, ip, mbToBytes } from '@/lib/formatters';
import tw from 'twin.macro';
import GreyRowBox from '@/components/elements/GreyRowBox';
import Spinner from '@/components/elements/Spinner';
import styled from 'styled-components/macro';
import StatusLight from '@/components/elements/StatusLight';
import XpBar from '@/components/elements/XpBar';

const StatusIndicatorBox = styled(GreyRowBox)`
    ${tw`gap-4 sm:gap-6`};
`;

/** Shown in place of the resource bars when there is nothing live to show. */
const Badge = ({ tone, children }: { tone: 'danger' | 'warning' | 'neutral'; children: React.ReactNode }) => (
    <span
        className={'px-2 py-1 text-xs font-pixel border-2 border-edge whitespace-nowrap'}
        style={
            tone === 'danger'
                ? { background: 'rgb(var(--vm-danger))', color: 'rgb(var(--vm-danger-fg))' }
                : tone === 'warning'
                ? { background: 'rgb(var(--vm-warning))', color: 'rgb(var(--vm-neutral-900))' }
                : { background: 'rgb(var(--vm-neutral-500))', color: 'rgb(var(--vm-neutral-900))' }
        }
    >
        {children}
    </span>
);

type Timer = ReturnType<typeof setInterval>;

export default ({ server, className }: { server: Server; className?: string }) => {
    const interval = useRef<Timer>(null) as React.MutableRefObject<Timer>;
    const [isSuspended, setIsSuspended] = useState(server.status === 'suspended');
    const [stats, setStats] = useState<ServerStats | null>(null);

    const getStats = () =>
        getServerResourceUsage(server.uuid)
            .then((data) => setStats(data))
            .catch((error) => console.error(error));

    useEffect(() => {
        setIsSuspended(stats?.isSuspended || server.status === 'suspended');
    }, [stats?.isSuspended, server.status]);

    useEffect(() => {
        // Don't waste a HTTP request if there is nothing important to show to the user because
        // the server is suspended.
        if (isSuspended || server.isNodeUnderMaintenance) return;

        getStats().then(() => {
            interval.current = setInterval(() => getStats(), 30000);
        });

        return () => {
            interval.current && clearInterval(interval.current);
        };
    }, [isSuspended, server.isNodeUnderMaintenance]);

    const diskLimit = server.limits.disk !== 0 ? bytesToString(mbToBytes(server.limits.disk)) : '\u221e';
    const memoryLimit = server.limits.memory !== 0 ? bytesToString(mbToBytes(server.limits.memory)) : '\u221e';
    const cpuLimit = server.limits.cpu !== 0 ? server.limits.cpu + '%' : '\u221e';

    const withLimit = (value: string, limit: number, limitText: string) =>
        limit !== 0 ? `${value} / ${limitText}` : value;

    const address = server.allocations
        .filter((alloc) => alloc.isDefault)
        .map((allocation) => `${allocation.alias || ip(allocation.ip)}:${allocation.port}`)
        .join(', ');

    let badge: React.ReactNode = null;
    if (isSuspended) {
        badge = <Badge tone={'danger'}>{server.status === 'suspended' ? 'Suspended' : 'Connection Error'}</Badge>;
    } else if (server.isNodeUnderMaintenance) {
        badge = <Badge tone={'warning'}>Under Maintenance</Badge>;
    } else if (!stats && (server.isTransferring || server.status)) {
        badge = (
            <Badge tone={'neutral'}>
                {server.isTransferring
                    ? 'Transferring'
                    : server.status === 'installing'
                    ? 'Installing'
                    : server.status === 'restoring_backup'
                    ? 'Restoring Backup'
                    : 'Unavailable'}
            </Badge>
        );
    }

    return (
        <StatusIndicatorBox as={Link} to={`/server/${server.id}`} className={className}>
            <div className={'icon hidden sm:flex self-stretch'}>
                <PixelIcon name={'server'} size={32} />
            </div>
            <div className={'flex-1 min-w-0'}>
                <p className={'text-lg leading-tight flex items-center gap-2 text-neutral-100'}>
                    <StatusLight status={isSuspended ? 'offline' : stats?.status} />
                    <span className={'truncate'}>{server.name}</span>
                </p>
                {!!server.description && (
                    <p className={'mt-0.5 text-sm text-neutral-400 truncate'} title={server.description}>
                        {server.description}
                    </p>
                )}
                {!!address && (
                    <p className={'mt-1.5 flex items-center gap-1.5 text-xs font-mono text-neutral-400 min-w-0'}>
                        <PixelIcon name={'network'} className={'text-neutral-500'} />
                        <span className={'truncate'}>{address}</span>
                    </p>
                )}
            </div>
            <div className={'hidden md:flex flex-none items-center justify-end w-[25rem] lg:w-[28rem]'}>
                {badge ? (
                    badge
                ) : !stats ? (
                    <Spinner size={'small'} />
                ) : (
                    <div className={'grid grid-cols-3 gap-4 w-full'}>
                        <XpBar
                            label={'CPU'}
                            value={stats.cpuUsagePercent}
                            max={server.limits.cpu}
                            segments={10}
                            valueText={withLimit(`${stats.cpuUsagePercent.toFixed(0)}%`, server.limits.cpu, cpuLimit)}
                        />
                        <XpBar
                            label={'RAM'}
                            value={stats.memoryUsageInBytes}
                            max={mbToBytes(server.limits.memory)}
                            segments={10}
                            valueText={withLimit(
                                bytesToString(stats.memoryUsageInBytes),
                                server.limits.memory,
                                memoryLimit
                            )}
                        />
                        <XpBar
                            label={'Disk'}
                            value={stats.diskUsageInBytes}
                            max={mbToBytes(server.limits.disk)}
                            segments={10}
                            valueText={withLimit(bytesToString(stats.diskUsageInBytes), server.limits.disk, diskLimit)}
                        />
                    </div>
                )}
            </div>
        </StatusIndicatorBox>
    );
};
