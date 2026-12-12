import React, { useEffect, useMemo, useState } from 'react';
import { Alert, Modal, Radio, Select, Spin, message } from 'antd';
import { SlidersHorizontal } from 'lucide-react';
import { useUpsertTrackerSettingMutation } from '@/features/tracker/trackerSettingsApi';
import { useGetTeamsQuery } from '@/features/teams/teamsApi';
import { useGetUsersQuery } from '@/features/users/usersApi';
import SettingInputs from './SettingInputs';
import { pickSettings } from './settingFields';

const SCOPE_OPTIONS = [
    { value: 'team', label: 'Team' },
    { value: 'user', label: 'Employee' },
];

export default function OverrideModal({ open, onClose, editing, company, overrides = [] }) {
    const [scopeType, setScopeType] = useState('team');
    const [scopeId, setScopeId]     = useState(null);
    const [form, setForm]           = useState(pickSettings(null));
    const [errors, setErrors]       = useState({});
    const [searchInput, setSearchInput] = useState('');
    const [search, setSearch]           = useState('');

    const [upsert, { isLoading: saving }] = useUpsertTrackerSettingMutation();

    const { data: teamData, isFetching: loadingTeams } = useGetTeamsQuery(undefined, {
        skip: !open || scopeType !== 'team' || !!editing,
    });
    const { data: userData, isFetching: loadingUsers } = useGetUsersQuery(
        { search: search || undefined, per_page: 50 },
        { skip: !open || scopeType !== 'user' || !!editing },
    );

    useEffect(() => {
        if (!open) return;
        setScopeType(editing?.scope_type ?? 'team');
        setScopeId(editing?.scope_id ?? null);
        setForm(pickSettings(editing));
        setErrors({});
        setSearchInput('');
        setSearch('');
    }, [open, editing]);

    useEffect(() => {
        const t = setTimeout(() => setSearch(searchInput.trim()), 300);
        return () => clearTimeout(t);
    }, [searchInput]);

    // Targets that already have an override are edited from the table, not added twice.
    const taken = useMemo(
        () => new Set(overrides.filter((o) => o.scope_type === scopeType).map((o) => o.scope_id)),
        [overrides, scopeType],
    );

    const targetOptions = useMemo(() => {
        if (editing) return [{ value: editing.scope_id, label: editing.target_name }];
        const rows = scopeType === 'team' ? teamData?.data ?? [] : userData?.data ?? [];
        return rows.map((r) => ({
            value:    r.id,
            label:    scopeType === 'team' ? r.name : `${r.name}${r.email ? ` (${r.email})` : ''}`,
            disabled: taken.has(r.id),
            title:    taken.has(r.id) ? 'Already has an override' : undefined,
        }));
    }, [editing, scopeType, teamData, userData, taken]);

    function changeScope(next) {
        setScopeType(next);
        setScopeId(null);
        setErrors((e) => ({ ...e, scope_id: undefined }));
    }

    function set(field, value) {
        setForm((f) => ({ ...f, [field]: value }));
        setErrors((e) => ({ ...e, [field]: undefined, settings: undefined }));
    }

    async function handleSubmit(e) {
        e.preventDefault();
        setErrors({});
        if (!scopeId) {
            setErrors({ scope_id: [`Select the ${scopeType === 'team' ? 'team' : 'employee'} to override.`] });
            return;
        }
        // Blank fields are sent as null so they inherit.
        try {
            await upsert({ scope_type: scopeType, scope_id: scopeId, ...form }).unwrap();
            message.success(editing ? 'Override updated.' : 'Override added.');
            onClose();
        } catch (err) {
            if (err?.status === 422) setErrors(err.data?.errors ?? {});
            else message.error(err?.data?.message ?? 'Could not save the override. Please try again.');
        }
    }

    const loadingTargets = scopeType === 'team' ? loadingTeams : loadingUsers;

    return (
        <Modal
            open={open}
            onCancel={onClose}
            footer={null}
            width={760}
            title={
                <div className="flex items-center gap-2 text-slate-800">
                    <SlidersHorizontal size={17} className="text-indigo-500" />
                    {editing ? `Edit Override — ${editing.target_name}` : 'Add Override'}
                </div>
            }
            destroyOnHidden
        >
            <form onSubmit={handleSubmit} className="mt-4 space-y-5">
                <div className="grid grid-cols-1 gap-4 md:grid-cols-3">
                    <div>
                        <span id="override-scope-label" className="block text-sm font-medium text-slate-700">Applies to</span>
                        <Radio.Group
                            aria-labelledby="override-scope-label"
                            className="mt-1"
                            optionType="button"
                            value={scopeType}
                            onChange={(e) => changeScope(e.target.value)}
                            options={SCOPE_OPTIONS}
                            disabled={!!editing || saving}
                        />
                    </div>
                    <div className="md:col-span-2">
                        <label htmlFor="override-target" className="block text-sm font-medium text-slate-700">
                            {scopeType === 'team' ? 'Team' : 'Employee'} <span className="text-rose-500">*</span>
                        </label>
                        <Select
                            id="override-target"
                            className="mt-1 w-full"
                            placeholder={scopeType === 'team' ? 'Select a team' : 'Search employees by name or email'}
                            value={scopeId ?? undefined}
                            onChange={(v) => { setScopeId(v ?? null); setErrors((e) => ({ ...e, scope_id: undefined })); }}
                            options={targetOptions}
                            showSearch
                            filterOption={scopeType === 'team' ? (input, option) => option.label.toLowerCase().includes(input.toLowerCase()) : false}
                            onSearch={scopeType === 'user' ? setSearchInput : undefined}
                            loading={loadingTargets}
                            notFoundContent={loadingTargets ? <Spin size="small" /> : 'No matches'}
                            disabled={!!editing || saving}
                            status={errors.scope_id ? 'error' : undefined}
                            allowClear={!editing}
                        />
                        {errors.scope_id && <p className="mt-1 text-xs text-rose-600">{errors.scope_id[0]}</p>}
                    </div>
                </div>

                <p className="text-sm text-slate-500">
                    Set only the settings you want to change. Anything left on “Inherit” uses the company default.
                    Employee overrides take priority over team overrides.
                </p>

                {errors.settings && <Alert type="error" showIcon title={errors.settings[0]} />}

                <SettingInputs
                    idPrefix="override"
                    values={form}
                    onChange={set}
                    errors={errors}
                    disabled={saving}
                    inherited={company}
                />

                <div className="flex justify-end gap-2 border-t border-slate-100 pt-4">
                    <button
                        type="button"
                        onClick={onClose}
                        disabled={saving}
                        className="rounded-lg border border-slate-200 px-4 py-2 text-sm font-medium text-slate-600 hover:bg-slate-50 focus:outline-none focus:ring-2 focus:ring-indigo-500 transition-colors"
                    >
                        Cancel
                    </button>
                    <button
                        type="submit"
                        disabled={saving}
                        className="inline-flex items-center gap-2 rounded-lg bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 disabled:opacity-60 transition-colors"
                    >
                        {saving && <Spin size="small" />}
                        {editing ? 'Save Changes' : 'Add Override'}
                    </button>
                </div>
            </form>
        </Modal>
    );
}
