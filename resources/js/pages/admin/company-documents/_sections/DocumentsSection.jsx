import React, { useState } from 'react';
import { App } from 'antd';
import CompanyDocumentList from '@/components/ui/CompanyDocumentList';
import CompanyDocumentDialog from '@/features/company-documents/CompanyDocumentDialog';

export default function DocumentsSection(props) {
    const [selected, setSelected] = useState(null);
    return (
        <App notification={{ placement: 'topRight' }} message={{ top: 24 }}>
            <CompanyDocumentList {...props} onCreate={() => setSelected('new')} onOpen={setSelected} />
            {selected && <CompanyDocumentDialog key={selected} uuid={selected === 'new' ? null : selected}
                onClose={() => setSelected(null)} onCreated={setSelected} />}
        </App>
    );
}
