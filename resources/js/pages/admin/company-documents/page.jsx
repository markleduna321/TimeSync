import React, { useState } from 'react';
import MainLayout from '@/Layouts/MainLayout';
import { useGetCompanyDocumentsQuery } from '@/features/company-documents/companyDocumentsApi';
import DocumentsSection from './_sections/DocumentsSection';

export default function CompanyDocumentsPage() {
    const [filters, setFilters] = useState({ page: 1 });
    const result = useGetCompanyDocumentsQuery(filters);
    return <DocumentsSection result={result} filters={filters} onFilter={(changes) => setFilters((current) => ({ ...current, ...changes }))} />;
}

CompanyDocumentsPage.layout = (page) => <MainLayout>{page}</MainLayout>;
