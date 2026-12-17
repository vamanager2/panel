import axios, { AxiosInstance, AxiosRequestConfig } from 'axios';
import { store } from '@/state';
import { history } from '@/components/history';

declare module 'axios' {
    interface AxiosRequestConfig {
        /**
         * Show the loading bar at the top of the page for this request. When left out, it shows for
         * changes (POST, PUT, PATCH, DELETE) and for loads started by opening a page, and stays hidden
         * for background refreshes: polling, refetching when the tab regains focus, and so on.
         */
        progress?: boolean;
    }
}

const http: AxiosInstance = axios.create({
    withCredentials: true,
    timeout: 20000,
    headers: {
        'X-Requested-With': 'XMLHttpRequest',
        Accept: 'application/json',
        'Content-Type': 'application/json',
    },
});

// A GET this soon after opening a page is that page loading; anything later is a silent refresh.
const PAGE_LOAD_WINDOW_MS = 2000;
let lastNavigation = Date.now();
history.listen(() => {
    lastNavigation = Date.now();
});

const wantsProgress = (req: AxiosRequestConfig): boolean => {
    if (req.progress !== undefined) return req.progress;
    if (req.url?.endsWith('/resources')) return false;
    if ((req.method || 'get').toLowerCase() !== 'get') return true;

    return Date.now() - lastNavigation < PAGE_LOAD_WINDOW_MS;
};

const SHOWN = '__vmProgressShown';
let inFlight = 0;

const finished = (config?: AxiosRequestConfig) => {
    // eslint-disable-next-line @typescript-eslint/no-explicit-any
    if (!config || !(config as any)[SHOWN]) return;
    inFlight = Math.max(0, inFlight - 1);
    if (inFlight === 0) store.getActions().progress.setComplete();
};

http.interceptors.request.use((req) => {
    if (wantsProgress(req)) {
        // eslint-disable-next-line @typescript-eslint/no-explicit-any
        (req as any)[SHOWN] = true;
        inFlight++;
        store.getActions().progress.startContinuous();
    }

    return req;
});

http.interceptors.response.use(
    (resp) => {
        finished(resp.config);

        return resp;
    },
    (error) => {
        finished(error?.config);

        throw error;
    }
);

export default http;

/**
 * Converts an error into a human readable response. Mostly just a generic helper to
 * make sure we display the message from the server back to the user if we can.
 */
export function httpErrorToHuman(error: any): string {
    if (error.response && error.response.data) {
        let { data } = error.response;

        // Some non-JSON requests can still return the error as a JSON block. In those cases, attempt
        // to parse it into JSON so we can display an actual error.
        if (typeof data === 'string') {
            try {
                data = JSON.parse(data);
            } catch (e) {
                // do nothing, bad json
            }
        }

        if (data.errors && data.errors[0] && data.errors[0].detail) {
            return data.errors[0].detail;
        }

        // Errors from wings directory, mostly just for file uploads.
        if (data.error && typeof data.error === 'string') {
            return data.error;
        }
    }

    return error.message;
}

export interface FractalResponseData {
    object: string;
    attributes: {
        [k: string]: any;
        relationships?: Record<string, FractalResponseData | FractalResponseList | null | undefined>;
    };
}

export interface FractalResponseList {
    object: 'list';
    data: FractalResponseData[];
}

export interface FractalPaginatedResponse extends FractalResponseList {
    meta: {
        pagination: {
            total: number;
            count: number;
            /* eslint-disable camelcase */
            per_page: number;
            current_page: number;
            total_pages: number;
            /* eslint-enable camelcase */
        };
    };
}

export interface PaginatedResult<T> {
    items: T[];
    pagination: PaginationDataSet;
}

export interface PaginationDataSet {
    total: number;
    count: number;
    perPage: number;
    currentPage: number;
    totalPages: number;
}

export function getPaginationSet(data: any): PaginationDataSet {
    return {
        total: data.total,
        count: data.count,
        perPage: data.per_page,
        currentPage: data.current_page,
        totalPages: data.total_pages,
    };
}

type QueryBuilderFilterValue = string | number | boolean | null;

export interface QueryBuilderParams<FilterKeys extends string = string, SortKeys extends string = string> {
    page?: number;
    filters?: {
        [K in FilterKeys]?: QueryBuilderFilterValue | Readonly<QueryBuilderFilterValue[]>;
    };
    sorts?: {
        [K in SortKeys]?: -1 | 0 | 1 | 'asc' | 'desc' | null;
    };
}

/**
 * Helper function that parses a data object provided and builds query parameters
 * for the Laravel Query Builder package automatically. This will apply sorts and
 * filters deterministically based on the provided values.
 */
export const withQueryBuilderParams = (data?: QueryBuilderParams): Record<string, unknown> => {
    if (!data) return {};

    const filters = Object.keys(data.filters || {}).reduce((obj, key) => {
        const value = data.filters?.[key];

        return !value || value === '' ? obj : { ...obj, [`filter[${key}]`]: value };
    }, {} as NonNullable<QueryBuilderParams['filters']>);

    const sorts = Object.keys(data.sorts || {}).reduce((arr, key) => {
        const value = data.sorts?.[key];
        if (!value || !['asc', 'desc', 1, -1].includes(value)) {
            return arr;
        }

        return [...arr, (value === -1 || value === 'desc' ? '-' : '') + key];
    }, [] as string[]);

    return {
        ...filters,
        sort: !sorts.length ? undefined : sorts.join(','),
        page: data.page,
    };
};
