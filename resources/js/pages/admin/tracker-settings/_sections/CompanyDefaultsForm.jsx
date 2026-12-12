import React, { useEffect, useMemo, useState } from 'react';
import { Skeleton, Spin, message } from 'antd';
import { Building2 } from 'lucide-react';
import { useUpsertTrackerSettingMutation } from '@/features/tracker/trackerSettingsApi';
import SettingInputs from './SettingInputs';
import { SETTING_FIELDS, pickSettings } from './settingFields';

export default function CompanyDefaultsForm({ company, isLoading }) {
    const [form, setForm]     = useState(() => pickSettings(company));
    const [errors, setErrors] = useState({});
    const [upsert, { isLoading: saving }] = useUpsertTrackerSettingMutation();

    useEffect(() => {
        if (company) setForm(pickSettings(company));
    }, [company]);

    const isDirty = useMemo(
        () => !!company && SETTING_FIELDS.some((f) => form[f] !== company[f]),
        [form, company],
    );

    function set(field, value) {
        setForm((f) => ({ ...f, [field]: value }));
        setErrors((e) => ({ ...e, [field]: undefined }));
    }

    async function handleSubmit(e) {
        e.preventDefault();
        setErrors({});
        try {
            await upsert({ scope_type: 'company', ...form }).unwrap();
            message.success('Company defaults saved.');
        } catch (err) {
            if (err?.status === 422) setErrors(err.data?.errors ?? {});
            else message.error(err?.data?.message ?? 'Could not save the company defaults. Please try again.');
        }
    }

    return (
        <section aria-labelledby="company-defaults-heading" className="rounded-2xl border border-slate-100 bg-white p-5 shadow-sm sm:p-6">
            <div className="mb-5 flex items-start gap-3">
                <div className="rounded-xl bg-indigo-50 p-2 text-indigo-600">
                    <Building2 size={18} />
                </div>
                <div>
                    <h2 id="company-defaults-heading" className="text-base font-bold text-slate-800">Company Defaults</h2>
                    <p className="text-sm text-slate-500">Apply to every employee unless a team or employee override below says otherwise.</p>
                </div>
            </div>

            {isLoading || !company ? (
                <Skeleton active paragraph={{ rows: 6 }} />
            ) : (
                <form onSubmit={handleSubmit} className="space-y-6">
                    <SettingInputs idPrefix="company" values={form} onChange={set} errors={errors} disabled={saving} />

                    <div className="flex flex-col-reverse gap-2 border-t border-slate-100 pt-4 sm:flex-row sm:justify-end">
                        <button
                            type="button"
                            onClick={() => { setForm(pickSettings(company)); setErrors({}); }}
                            disabled={!isDirty || saving}
                            className="rounded-lg border border-slate-200 px-4 py-2 text-sm font-medium text-slate-600 hover:bg-slate-50 focus:outline-none focus:ring-2 focus:ring-indigo-500 disabled:opacity-50 transition-colors"
                        >
                            Reset
                        </button>
                        <button
                            type="submit"
                            disabled={!isDirty || saving}
                            className="inline-flex items-center justify-center gap-2 rounded-lg bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 disabled:opacity-60 transition-colors"
                        >
                            {saving && <Spin size="small" />}
                            Save Defaults
                        </button>
                    </div>
                </form>
            )}
        </section>
    );
}
