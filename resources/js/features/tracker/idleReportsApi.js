import { createApi } from '@reduxjs/toolkit/query/react';
import { baseQueryWithCsrf } from '@/features/csrfBaseQuery';

export const idleReportsApi = createApi({
    reducerPath: 'idleReportsApi',
    baseQuery: baseQueryWithCsrf('/api'),
    tagTypes: ['IdleReport'],
    endpoints: (builder) => ({
        // params: { date_from, date_to, department_id?, team_id?, user_id?, resolution?, page? }
        // → { data: rows[], links, meta: { ...pagination, kpis } }
        getIdleReports: builder.query({
            query: (params) => ({ url: '/idle-reports', params }),
            providesTags: ['IdleReport'],
        }),
        // Every filtered row with its blocks, for client-side .xlsx export.
        getIdleReportExport: builder.query({
            query: (params) => ({ url: '/idle-reports/export', params }),
            providesTags: ['IdleReport'],
            keepUnusedDataFor: 0,
        }),
    }),
});

export const {
    useGetIdleReportsQuery,
    useLazyGetIdleReportExportQuery,
} = idleReportsApi;
