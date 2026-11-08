import React, { useState } from 'react';
import { App } from 'antd';
import CompanyDocumentList from '@/components/ui/CompanyDocumentList';
import CompanyDocumentDialog from '@/features/company-documents/CompanyDocumentDialog';

export default function DocumentTasksSection(props) {
    const [selected, setSelected] = useState(null);
    return (
        <App notification={{ placement: 'topRight' }} message={{ top: 24 }}>
            <CompanyDocumentList {...props} tasks onOpen={setSelected} />
            {selected && <CompanyDocumentDialog key={selected} uuid={selected} onClose={() => setSelected(null)} />}
        </App>
    );
}
