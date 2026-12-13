<?php

$industries = [
    'technology' => ['Technology', ['company', 'headquarters', 'department'], ['IT', 'Finance', 'People & Culture'], ['it', 'finance', 'hr']],
    'mining' => ['Mining', ['company', 'headquarters', 'branch', 'warehouse', 'department'], ['Operations', 'Safety & Environment', 'Finance', 'People & Culture'], ['operations', 'safety', 'finance', 'hr', 'inventory']],
    'healthcare' => ['Hospital & Healthcare', ['company', 'headquarters', 'branch', 'department'], ['Clinical Services', 'Nursing', 'Pharmacy', 'Finance', 'People & Culture'], ['clinical', 'pharmacy', 'finance', 'hr']],
    'retail' => ['Retail', ['company', 'headquarters', 'branch', 'retail_store', 'warehouse', 'department'], ['Retail Operations', 'Merchandising', 'Finance', 'People & Culture'], ['sales', 'inventory', 'merchandising', 'finance', 'hr']],
    'distribution' => ['Distribution & Supplier', ['company', 'headquarters', 'branch', 'warehouse', 'department'], ['Distribution', 'Procurement', 'Warehouse', 'Finance', 'People & Culture'], ['procurement', 'inventory', 'warehouse', 'finance', 'hr']],
    'manufacturing' => ['Manufacturing & Production', ['company', 'headquarters', 'branch', 'warehouse', 'department'], ['Production', 'Quality Assurance', 'Procurement', 'Finance', 'People & Culture'], ['production', 'inventory', 'procurement', 'finance', 'hr']],
    'media' => ['Media', ['company', 'headquarters', 'branch', 'department'], ['Editorial', 'Production', 'Sales', 'Finance', 'People & Culture'], ['media', 'sales', 'finance', 'hr']],
    'law' => ['Law', ['company', 'headquarters', 'branch', 'department'], ['Legal Practice', 'Client Services', 'Finance', 'People & Culture'], ['legal', 'finance', 'hr']],
    'government' => ['Government & Statutory', ['company', 'headquarters', 'branch', 'department'], ['Administration', 'Policy & Compliance', 'Finance', 'People & Culture', 'Audit'], ['administration', 'compliance', 'finance', 'audit', 'hr']],
    'blank_canvas' => ['Blank Canvas', ['company', 'headquarters'], [], []],
];

$sizes = [
    'small' => ['label' => 'Small', 'min' => 1, 'max' => 14],
    'medium' => ['label' => 'Medium', 'min' => 15, 'max' => 150],
    'large' => ['label' => 'Large', 'min' => 151, 'max' => null],
];
$catalogue = [];

foreach ($industries as $industry => [$label, $nodeTypes, $departments, $modules]) {
    foreach ($sizes as $size => $sizeDefinition) {\n        $sizeLabel = $sizeDefinition['label'];
        $code = strtoupper($industry . '_' . $size);
        $nodes = [
            ['id' => 'company', 'type' => 'company', 'label' => 'Company', 'data' => []],
            ['id' => 'hq', 'type' => 'headquarters', 'label' => 'Headquarters', 'data' => ['code' => 'HQ']],
        ];
        $edges = [
            ['id' => 'company-hq', 'source' => 'company', 'target' => 'hq', 'type' => 'CONTAINS'],
        ];

        foreach ($departments as $index => $department) {
            $id = 'department-' . ($index + 1);
            $nodes[] = ['id' => $id, 'type' => 'department', 'label' => $department, 'data' => ['name' => $department]];
            $edges[] = ['id' => 'hq-' . $id, 'source' => 'hq', 'target' => $id, 'type' => 'CONTAINS'];
        }

        if ($size === 'medium' || $size === 'large') {
            $nodes[] = ['id' => 'branch-1', 'type' => 'branch', 'label' => 'Branch 1', 'data' => ['code' => 'BR001']];
            $edges[] = ['id' => 'company-branch-1', 'source' => 'company', 'target' => 'branch-1', 'type' => 'CONTAINS'];
        }
        if ($size === 'large') {
            $nodes[] = ['id' => 'warehouse-1', 'type' => 'warehouse', 'label' => 'Main Warehouse', 'data' => ['code' => 'WH001']];
            $edges[] = ['id' => 'company-warehouse-1', 'source' => 'company', 'target' => 'warehouse-1', 'type' => 'CONTAINS'];
        }

        $catalogue[] = [
            'schema_version' => '1.0',
            'blueprint_code' => $code,
            'name' => $label . ' — ' . $sizeLabel,
            'industry' => $industry,
            'company_size' => $size,
            'country' => 'PG',
            'defaults' => ['currency' => 'PGK', 'timezone' => 'Pacific/Port_Moresby'],
            'modules' => $modules,
            'organization' => ['nodes' => $nodes, 'edges' => $edges],
            'statutory_profile' => [
                'profile_code' => 'PNG_DEFAULT',
                'version' => 1,
                'payroll' => ['frequency' => 'fortnightly', 'tax_table_version' => null],
                'gst' => ['rate' => 10, 'threshold' => null, 'exemptions' => [], 'requires_review' => true],
                'superannuation' => ['employer_rate' => 8.4, 'employee_rate' => 6, 'eligibility_rule_version' => null, 'requires_review' => true],
            ],
        ];
    }
}

return ['catalogue' => $catalogue];
