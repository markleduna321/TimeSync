import React, { useState } from 'react';
import MainLayout from '@/Layouts/MainLayout';
import { Alert, Button, Modal, message } from 'antd';
import {
    useGetTrackerSettingsQuery,
    useDeleteTrackerSettingOverrideMutation,
} from '@/features/tracker/trackerSettingsApi';
import CompanyDefaultsForm from './_sections/CompanyDefaultsForm';
import OverridesTable from './_sections/OverridesTable';
import OverrideModal from './_sections/OverrideModal';

export default function TrackerSettingsPage() {
    const { data, isLoading, isError, error, refetch } = useGetTrackerSettingsQuery();
    const [deleteOverride] = useDeleteTrackerSettingOverrideMutation();
    const [modalOpen, setModalOpen] = useState(false);
    const [editing, setEditing]     = useState(null);

    const company   = data?.data?.company ?? null;
    const overrides = data?.data?.overrides ?? [];

    function openAdd() {
        setEditing(null);
        setModalOpen(true);
    }

    function openEdit(row) {
        setEditing(row);
        setModalOpen(true);
    }

    function confirmDelete(row) {
        Modal.confirm({
            title: 'Delete Override',
            content: `${row.target_name} will go back to using ${row.scope_type === 'team' ? 'the company defaults' : 'their team or company settings'}.`,
            okText: 'Delete',
            okButtonProps: { danger: true },
            cancelText: 'Cancel',
            onOk: async () => {
                try {
                    await deleteOverride(row.id).unwrap();
                    message.success('Override deleted.');
                } catch (err) {
                    message.error(err?.data?.message ?? 'Could not delete the override.');
                }
            },
        });
    }

    return (
        <div className="space-y-6">
            <div>
                <h1 className="text-xl font-bold text-slate-800">Desktop Tracker Settings</h1>
                <p className="mt-0.5 max-w-3xl text-sm text-slate-500">
                    Monitoring settings for the AsuraTrack desktop app. While an employee is clocked in and working, it records
                    keyboard and mouse activity counts (never what is typed), the active app and window title, idle time, and
                    periodic screenshots. Monitoring stops during lunch, breaks and after clock-out.
                </p>
            </div>

            {isError ? (
                <Alert
                    type="error"
                    showIcon
                    title={error?.data?.message ?? 'Could not load tracker settings.'}
                    action={<Button size="small" onClick={refetch}>Retry</Button>}
                />
            ) : (
                <>
                    <CompanyDefaultsForm company={company} isLoading={isLoading} />

                    <OverridesTable
                        overrides={overrides}
                        isLoading={isLoading}
                        onAdd={openAdd}
                        onEdit={openEdit}
                        onDelete={confirmDelete}
                    />
                </>
            )}

            <OverrideModal
                open={modalOpen}
                onClose={() => setModalOpen(false)}
                editing={editing}
                company={company}
                overrides={overrides}
            />
        </div>
    );
}

TrackerSettingsPage.layout = (page) => <MainLayout>{page}</MainLayout>;
