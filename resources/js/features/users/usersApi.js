import { createApi } from '@reduxjs/toolkit/query/react';
import { baseQueryWithCsrf } from '@/features/csrfBaseQuery';

export const usersApi = createApi({
    reducerPath: 'usersApi',
    baseQuery: baseQueryWithCsrf('/api'),
    tagTypes: ['User', 'SeatPlan', 'AddonPlan'],
    // Do not retain the cache after components unmount (e.g. on logout/login
    // the Redux store persists across Inertia SPA navigations, so stale
    // cross-session data would be served to the next logged-in user).
    keepUnusedDataFor: 0,
    endpoints: (builder) => ({
        getUsers: builder.query({
            query: (params = {}) => ({ url: '/admin/users', params }),
            providesTags: (result) =>
                result?.data
                    ? [
                        ...result.data.map(({ id }) => ({ type: 'User', id })),
                        { type: 'User', id: 'LIST' },
                    ]
                    : [{ type: 'User', id: 'LIST' }],
            // Refresh live "current_status" data every 90s. RTK Query
            // automatically pauses polling when the tab is hidden, so this
            // only runs while the user is actually looking at the page.
            pollingInterval: 90_000,
            refetchOnFocus: true,
            refetchOnReconnect: true,
        }),
        getUser: builder.query({
            query: (id) => `/admin/users/${id}`,
            providesTags: (_r, _e, id) => [{ type: 'User', id }],
        }),
        // Adding, removing or re-roling a user changes how many seats are in use.
        createUser: builder.mutation({
            query: (body) => ({ url: '/admin/users', method: 'POST', body }),
            invalidatesTags: [{ type: 'User', id: 'LIST' }, 'SeatPlan', 'AddonPlan'],
        }),
        updateUser: builder.mutation({
            query: ({ id, ...body }) => ({ url: `/admin/users/${id}`, method: 'PATCH', body }),
            invalidatesTags: (_r, _e, { id }) => [{ type: 'User', id }, { type: 'User', id: 'LIST' }, 'SeatPlan', 'AddonPlan'],
        }),
        deleteUser: builder.mutation({
            query: (id) => ({ url: `/admin/users/${id}`, method: 'DELETE' }),
            invalidatesTags: [{ type: 'User', id: 'LIST' }, 'SeatPlan', 'AddonPlan'],
        }),

        /* ── Seat plan: user limit, on/off switch and per-seat pricing ── */
        getSeatPlan: builder.query({
            query: () => '/seat-plan',
            providesTags: ['SeatPlan'],
        }),
        updateSeatPlan: builder.mutation({
            query: (body) => ({ url: '/seat-plan', method: 'PUT', body }),
            invalidatesTags: ['SeatPlan'],
        }),

        /* ── Add-ons: Biometric and AsuraTrack switches, seats and pricing ── */
        getAddonPlans: builder.query({
            query: () => '/addon-plans',
            providesTags: ['AddonPlan'],
        }),
        updateAddonPlan: builder.mutation({
            query: ({ code, ...body }) => ({ url: `/addon-plans/${code}`, method: 'PUT', body }),
            invalidatesTags: ['AddonPlan'],
        }),
    }),
});

export const {
    useGetUsersQuery,
    useGetUserQuery,
    useCreateUserMutation,
    useUpdateUserMutation,
    useDeleteUserMutation,
    useGetSeatPlanQuery,
    useUpdateSeatPlanMutation,
    useGetAddonPlansQuery,
    useUpdateAddonPlanMutation,
} = usersApi;
