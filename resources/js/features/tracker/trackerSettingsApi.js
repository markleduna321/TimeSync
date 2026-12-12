import { createApi } from '@reduxjs/toolkit/query/react';
import { baseQueryWithCsrf } from '@/features/csrfBaseQuery';

export const trackerSettingsApi = createApi({
    reducerPath: 'trackerSettingsApi',
    baseQuery: baseQueryWithCsrf('/api'),
    tagTypes: ['TrackerSetting'],
    endpoints: (builder) => ({
        // { company, overrides[] }
        getTrackerSettings: builder.query({
            query: () => '/admin/tracker-settings',
            providesTags: ['TrackerSetting'],
        }),
        // Company defaults ({ scope_type: 'company', ... }) or one team/user override.
        upsertTrackerSetting: builder.mutation({
            query: (body) => ({ url: '/admin/tracker-settings', method: 'PUT', body }),
            invalidatesTags: ['TrackerSetting'],
        }),
        deleteTrackerSettingOverride: builder.mutation({
            query: (id) => ({ url: `/admin/tracker-settings/${id}`, method: 'DELETE' }),
            invalidatesTags: ['TrackerSetting'],
        }),
    }),
});

export const {
    useGetTrackerSettingsQuery,
    useUpsertTrackerSettingMutation,
    useDeleteTrackerSettingOverrideMutation,
} = trackerSettingsApi;
