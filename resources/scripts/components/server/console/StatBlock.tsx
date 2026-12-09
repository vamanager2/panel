import React from 'react';
import Icon from '@/components/elements/Icon';
import { IconDefinition } from '@fortawesome/free-solid-svg-icons';
import classNames from 'classnames';
import styles from './style.module.css';
import useFitText from 'use-fit-text';
import CopyOnClick from '@/components/elements/CopyOnClick';
import XpBar from '@/components/elements/XpBar';

interface StatBlockProps {
    title: string;
    copyOnClick?: string;
    /** @deprecated alarm level is shown by the XP bar; kept for upstream compatibility. */
    color?: string | undefined;
    icon: IconDefinition;
    /** Optional resource bar under the value (value/max in the same unit, max <= 0 means unlimited). */
    bar?: { value: number; max: number };
    /** Optional element shown before the title, e.g. a status light. */
    adornment?: React.ReactNode;
    children: React.ReactNode;
    className?: string;
}

export default ({ title, copyOnClick, icon, bar, adornment, className, children }: StatBlockProps) => {
    const { fontSize, ref } = useFitText({ minFontSize: 8, maxFontSize: 500 });

    return (
        <CopyOnClick text={copyOnClick}>
            <div className={classNames(styles.stat_block, className)}>
                <div className={styles.icon}>
                    <Icon icon={icon} className={'text-neutral-200'} />
                </div>
                <div className={'flex flex-col justify-center overflow-hidden w-full'}>
                    <p
                        className={
                            'font-header leading-tight text-xs md:text-sm text-neutral-300 flex items-center gap-2'
                        }
                    >
                        {adornment}
                        {title}
                    </p>
                    <div
                        ref={ref}
                        className={'h-[1.75rem] w-full font-semibold text-neutral-100 truncate'}
                        style={{ fontSize }}
                    >
                        {children}
                    </div>
                    {bar && <XpBar label={title} value={bar.value} max={bar.max} segments={16} className={'mt-1'} />}
                </div>
            </div>
        </CopyOnClick>
    );
};
