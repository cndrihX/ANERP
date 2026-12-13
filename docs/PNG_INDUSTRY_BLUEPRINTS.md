# PNG Industry Blueprint Registry

ANERP is the authoritative registry and validator for PNG industry blueprints. The registry provides a packaged catalogue fallback and can serve versioned active records from the `industry_blueprints` table after migration and publication.

## Supported profiles

The initial catalogue covers technology, mining, healthcare, retail, distribution, manufacturing, media, law, government/statutory and blank canvas. Each profile has small, medium and large variants.

The employee bands are presentation defaults: small 1–14, medium 15–150, and large 150+. They are not a substitute for licensed seat capacity.

## Contract

Each blueprint uses schema version `1.0` and contains:

- `blueprint_code`, `name`, `industry`, `company_size`, `country`
- `defaults.currency = PGK` and `defaults.timezone = Pacific/Port_Moresby`
- `modules`, `organization.nodes`, and `organization.edges`
- A versioned `statutory_profile`

Node and edge identifiers are blueprint-local stable references. Tenant display labels may be customized. They must not be interpreted as permission codes or authorization roles.

## Statutory safety

The packaged profile records configurable PNG defaults only. Tax-table versions, GST thresholds/exemptions, and superannuation eligibility rules are deliberately not asserted as verified legal advice. The existing ANERP payroll and tax engines remain authoritative and statutory values require an effective-dated, reviewed configuration before production use.

## Validation

`IndustryBlueprintValidator` validates contract version, country, industry, size, unique node identifiers, supported graph types, graph references and exactly one company root. Tenant-specific database references and authorization checks remain the responsibility of `OrgGraphValidator` when a blueprint is applied to a company.

## Initial publication

After deploying the registry migration, publish the packaged version-1 catalogue with:

```bash
php artisan db:seed --class=Database\\Seeders\\IndustryBlueprintSeeder
```

The seeder is idempotent for each stable blueprint code and version. New versions should be published as new rows; do not overwrite an already-issued proposal's stored blueprint version.
