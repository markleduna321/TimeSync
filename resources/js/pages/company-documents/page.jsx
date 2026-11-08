import React, { useState } from 'react';
import MainLayout from '@/Layouts/MainLayout';
import { useGetReleasedDocumentsQuery } from '@/features/company-documents/companyDocumentsApi';
import ReleasedDocumentsSection from './_sections/ReleasedDocumentsSection';

export default function ReleasedDocumentsPage() {
    const [filters, setFilters] = useState({ page: 1 });
    const result = useGetReleasedDocumentsQuery(filters);
    return <ReleasedDocumentsSection result={result} filters={filters} onFilter={(changes) => setFilters((current) => ({ ...current, ...changes }))} />;
}

ReleasedDocumentsPage.layout = (page) => <MainLayout>{page}</MainLayout>;
