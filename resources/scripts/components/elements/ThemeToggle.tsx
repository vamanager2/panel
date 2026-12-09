import React, { useEffect, useState } from 'react';
import { activeScheme, onSchemeChange, Scheme, toggleScheme } from '@/lib/colorScheme';

// 8x8 pixel sun and moon, drawn with crisp rects so they stay sharp at 16px.
const Sun = () => (
    <svg viewBox={'0 0 8 8'} className={'w-4 h-4 pixelated'} shapeRendering={'crispEdges'} aria-hidden>
        <path
            fill={'currentColor'}
            d={'M3 0h2v1H3zM3 7h2v1H3zM0 3h1v2H0zM7 3h1v2H7zM1 1h1v1H1zM6 1h1v1H6zM1 6h1v1H1zM6 6h1v1H6zM2 2h4v4H2z'}
        />
    </svg>
);

const Moon = () => (
    <svg viewBox={'0 0 8 8'} className={'w-4 h-4 pixelated'} shapeRendering={'crispEdges'} aria-hidden>
        <path
            fill={'currentColor'}
            d={'M3 0h3v1H3zM2 1h2v1H2zM1 2h2v4H1zM2 6h2v1H2zM3 7h3v1H3zM6 6h1v1H6zM4 6h2v1H4z'}
        />
    </svg>
);

export default ({ className }: { className?: string }) => {
    const [scheme, setLocalScheme] = useState<Scheme>(activeScheme());

    useEffect(() => onSchemeChange(setLocalScheme), []);

    const next = scheme === 'dark' ? 'light' : 'dark';

    return (
        <button
            type={'button'}
            className={className}
            onClick={() => setLocalScheme(toggleScheme())}
            aria-label={`Switch to ${next} mode`}
            title={`Switch to ${next} mode`}
        >
            {scheme === 'dark' ? <Sun /> : <Moon />}
        </button>
    );
};
