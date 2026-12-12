import { createApi } from '@reduxjs/toolkit/query/react';
import { baseQueryWithCsrf } from '@/features/csrfBaseQuery';

export const clockInMethodApi = createApi({
    reducerPath: 'clockInMethodApi',
    baseQuery: baseQueryWithCsrf('/api'),
    tagTypes: ['ClockInMethod'],
    endpoints: (builder) => ({
        // { allow_web, allow_biometric, allow_desktop } for the signed-in user
        getMyClockInMethods: builder.query({
            query: () => '/clock-in-methods/me',
            providesTags: [{ type: 'ClockInMethod', id: 'ME' }],
        }),
        getUserClockInMethods: builder.query({
            query: (userId) => `/users/${userId}/clock-in-methods`,
            providesTags: (_r, _e, userId) => [{ type: 'ClockInMethod', id: userId }],
        }),
        updateUserClockInMethods: builder.mutation({
            query: ({ userId, ...body }) => ({ url: `/users/${userId}/clock-in-methods`, method: 'PUT', body }),
            invalidatesTags: (_r, _e, { userId }) => [
                { type: 'ClockInMethod', id: userId },
                { type: 'ClockInMethod', id: 'ME' },
            ],
        }),
    }),
});

export const {
    useGetMyClockInMethodsQuery,
    useGetUserClockInMethodsQuery,
    useUpdateUserClockInMethodsMutation,
} = clockInMethodApi;
