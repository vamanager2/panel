import React from 'react';
import PixelIcon, { PixelIconName } from '@/components/elements/PixelIcon';

/** Sub-navigation tab content: pixel icon + label. */
export default ({ icon, name }: { icon?: PixelIconName; name: string }) => (
    <span className={'inline-flex items-center gap-1.5'}>
        {icon && <PixelIcon name={icon} />}
        {name}
    </span>
);
