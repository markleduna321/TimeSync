import React, { useMemo, useState } from 'react';
import { usePage } from '@inertiajs/react';
import { Alert, Button } from 'antd';
import MainLayout from '@/Layouts/MainLayout';
import { useGetIdleReportsQuery } from '@/features/tracker/idleReportsApi';
import IdleFilters from './_sections/IdleFilters';
import IdleKpiCards from './_sections/IdleKpiCards';
import IdleReportTable from './_sections/IdleReportTable';
import IdleExportButton from './_sections/IdleExportButton';
import { currentMonthRange } from './_sections/idleFormat';

const MANAGER_ROLES = ['super_admin', 'admin', 'manager', 'team_lead'];

const emptyFilters = () => ({
    ...currentMonthRange(),
    department_id: '',
    team_id: '',
    user_id: '',
    resolution: '',
});

export default function IdleReportsPage() {
    const { props } = usePage();
    const roles = props.auth?.user?.roles ?? [];
    const canFilterOthers = roles.some((r) => MANAGER_ROLES.includes(r));

    const [filters, setFilters] = useState(emptyFilters);
    const [page, setPage] = useState(1);

    // Only send filters that are set; the server ignores other-people filters for employees anyway.
    const params = useMemo(
        () => Object.fromEntries(Object.entries(filters).filter(([, v]) => v !== '' && v !== null)),
        [filters],
    );
    const rangeReady = !!(filters.date_from && filters.date_to);

    const { currentData, isFetching, isError, error, refetch } = useGetIdleReportsQuery(
        { ...params, page },
        { skip: !rangeReady },
    );

    const validationErrors = error?.status === 422 ? error.data?.errors : null;
    const rows = currentData?.data ?? [];
    const meta = currentData?.meta;
    const isLoading = isFetching && !currentData;

    function changeFilter(name, value) {
        setFilters((f) => ({ ...f, [name]: value }));
        setPage(1);
    }

    function resetFilters() {
        setFilters(emptyFilters());
        setPage(1);
    }

    return (
        <div className="space-y-6">
            <div className="flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
                <div>
                    <h1 className="text-xl font-bold text-slate-800">Idle Reports</h1>
                    <p className="mt-0.5 max-w-3xl text-sm text-slate-500">
                        Idle time recorded by the AsuraTrack desktop app{canFilterOthers ? ' for the people you can view' : ''}.
                        For visibility only — idle time is never deducted from time logs or payroll.
                    </p>
                </div>
                <IdleExportButton params={params} disabled={!rangeReady || !!validationErrors || rows.length === 0} />
            </div>

            <IdleFilters
                filters={filters}
                onChange={changeFilter}
                onReset={resetFilters}
                canFilterOthers={canFilterOthers}
                errors={validationErrors}
            />

            {isError && !validationErrors ? (
                <Alert
                    type="error"
                    showIcon
                    title={error?.data?.message ?? 'Could not load idle reports.'}
                    action={<Button size="small" onClick={refetch}>Retry</Button>}
                />
            ) : (
                <>
                    <IdleKpiCards kpis={meta?.kpis} isLoading={isLoading} />
                    <IdleReportTable
                        rows={validationErrors ? [] : rows}
                        meta={meta}
                        isLoading={isLoading}
                        isFetching={isFetching && !!currentData}
                        onPageChange={setPage}
                        onReset={resetFilters}
                        showEmployee={canFilterOthers}
                    />
                </>
            )}
        </div>
    );
}

IdleReportsPage.layout = (page) => <MainLayout>{page}</MainLayout>;
