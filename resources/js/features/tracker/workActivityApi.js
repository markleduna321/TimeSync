import { createApi } from '@reduxjs/toolkit/query/react';
import { baseQueryWithCsrf } from '@/features/csrfBaseQuery';

export const workActivityApi = createApi({
    reducerPath: 'workActivityApi',
    baseQuery: baseQueryWithCsrf('/api'),
    tagTypes: ['WorkActivity'],
    // Screenshot URLs expire after 15 minutes, so never serve a stale cache for long.
    keepUnusedDataFor: 60,
    endpoints: (builder) => ({
        getWorkActivity: builder.query({
            query: (timeLogId) => `/time-logs/${timeLogId}/work-activity`,
            providesTags: (_r, _e, timeLogId) => [{ type: 'WorkActivity', id: timeLogId }],
        }),
    }),
});

export const { useGetWorkActivityQuery } = workActivityApi;
