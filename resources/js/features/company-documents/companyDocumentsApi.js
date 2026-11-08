import { createApi } from '@reduxjs/toolkit/query/react';
import { baseQueryWithCsrf } from '@/features/csrfBaseQuery';

export const companyDocumentsApi = createApi({
    reducerPath: 'companyDocumentsApi',
    baseQuery: baseQueryWithCsrf('/api'),
    tagTypes: ['CompanyDocuments', 'DocumentTasks', 'DocumentAssignees', 'DocumentReleases'],
    endpoints: (builder) => ({
        releaseCompanyDocument: builder.mutation({
            query: ({ uuid, ...body }) => ({ url: `/company-documents/${uuid}/release`, method: 'POST', body }),
            invalidatesTags: ['CompanyDocuments', 'DocumentTasks', 'DocumentReleases'],
        }),
        getDocumentReleases: builder.query({
            query: ({ uuid, page }) => ({ url: `/company-documents/${uuid}/releases`, params: { page } }),
            providesTags: ['DocumentReleases'],
        }),
        getReleasedDocuments: builder.query({
            query: (params) => ({ url: '/company-document-releases', params }),
            providesTags: ['DocumentReleases'],
        }),
        getDocumentRelease: builder.query({
            query: (uuid) => `/company-document-releases/${uuid}`,
            providesTags: ['DocumentReleases'],
        }),
        getReleaseRecipients: builder.query({
            query: ({ uuid, ...params }) => ({ url: `/company-document-releases/${uuid}/recipients`, params }),
            providesTags: ['DocumentReleases'],
        }),
        signDocumentRelease: builder.mutation({
            query: ({ uuid, ...body }) => ({ url: `/company-document-releases/${uuid}/sign`, method: 'POST', body }),
            invalidatesTags: ['DocumentReleases'],
        }),
        getCompanyDocuments: builder.query({
            query: (params) => ({ url: '/company-documents', params }),
            providesTags: ['CompanyDocuments'],
        }),
        getDocumentTasks: builder.query({
            query: (params) => ({ url: '/company-documents/tasks', params }),
            providesTags: ['DocumentTasks'],
        }),
        getCompanyDocument: builder.query({
            query: (uuid) => `/company-documents/${uuid}`,
            providesTags: (result, error, uuid) => [{ type: 'CompanyDocuments', id: uuid }],
        }),
        getDocumentEvents: builder.query({
            query: ({ uuid, page }) => ({ url: `/company-documents/${uuid}/events`, params: { page } }),
            providesTags: (result, error, { uuid }) => [{ type: 'CompanyDocuments', id: uuid }],
        }),
        getDocumentAssignees: builder.query({
            query: (params) => ({ url: '/company-documents/assignees', params }),
            providesTags: ['DocumentAssignees'],
        }),
        createCompanyDocument: builder.mutation({
            query: (body) => ({ url: '/company-documents', method: 'POST', body }),
            invalidatesTags: ['CompanyDocuments', 'DocumentTasks'],
        }),
        updateCompanyDocument: builder.mutation({
            query: ({ uuid, ...body }) => ({ url: `/company-documents/${uuid}`, method: 'PUT', body }),
            invalidatesTags: ['CompanyDocuments', 'DocumentTasks'],
        }),
        assignCompanyDocument: builder.mutation({
            query: ({ uuid, ...body }) => ({ url: `/company-documents/${uuid}/assign`, method: 'POST', body }),
            invalidatesTags: ['CompanyDocuments', 'DocumentTasks'],
        }),
        transitionCompanyDocument: builder.mutation({
            query: ({ uuid, ...body }) => ({ url: `/company-documents/${uuid}/workflow`, method: 'POST', body }),
            invalidatesTags: ['CompanyDocuments', 'DocumentTasks'],
        }),
    }),
});

export const {
    useGetCompanyDocumentsQuery, useGetDocumentTasksQuery, useGetCompanyDocumentQuery,
    useGetDocumentEventsQuery, useGetDocumentAssigneesQuery,
    useCreateCompanyDocumentMutation, useUpdateCompanyDocumentMutation,
    useAssignCompanyDocumentMutation, useTransitionCompanyDocumentMutation,
    useReleaseCompanyDocumentMutation, useGetDocumentReleasesQuery, useGetReleasedDocumentsQuery,
    useGetDocumentReleaseQuery, useGetReleaseRecipientsQuery, useSignDocumentReleaseMutation,
} = companyDocumentsApi;
