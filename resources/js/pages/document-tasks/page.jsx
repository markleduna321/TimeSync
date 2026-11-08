import React, { useState } from 'react';
import MainLayout from '@/Layouts/MainLayout';
import { useGetDocumentTasksQuery } from '@/features/company-documents/companyDocumentsApi';
import DocumentTasksSection from './_sections/DocumentTasksSection';

export default function DocumentTasksPage() {
    const [filters, setFilters] = useState({ page: 1 });
    const result = useGetDocumentTasksQuery(filters);
    return <DocumentTasksSection result={result} filters={filters} onFilter={(changes) => setFilters((current) => ({ ...current, ...changes }))} />;
}

DocumentTasksPage.layout = (page) => <MainLayout>{page}</MainLayout>;
