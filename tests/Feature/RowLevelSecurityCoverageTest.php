<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

/**
 * Tables that hold property data but are not yet isolated by row-level
 * security. Created after the tenant propagation migration, they never got a
 * tenant_id or a policy. This list may only shrink: a new table must ship
 * with its policy, and a fixed table must be removed from here.
 *
 * @var list<string>
 */
const UNISOLATED_PROPERTY_TABLES = [
    'fuel_logs',
    'generators',
    'laundry_batches',
    'linen_discards',
    'linen_items',
    'operational_checklists',
    'spa_appointments',
    'spa_services',
    'spa_therapists',
    'spa_treatment_rooms',
    'utility_meters',
];

/**
 * @return list<string>
 */
function propertyTablesWithoutForcedRls(): array
{
    $rows = DB::select(<<<'SQL'
        SELECT DISTINCT property_table.relname AS table_name
        FROM pg_class AS property_table
        JOIN pg_namespace AS table_schema ON table_schema.oid = property_table.relnamespace
        JOIN pg_attribute AS ownership_column
            ON ownership_column.attrelid = property_table.oid
            AND ownership_column.attnum > 0
            AND NOT ownership_column.attisdropped
            AND ownership_column.attname IN ('tenant_id', 'branch_id')
        WHERE table_schema.nspname = 'public'
            AND property_table.relkind = 'r'
            AND NOT (
                property_table.relrowsecurity
                AND property_table.relforcerowsecurity
                AND EXISTS (SELECT 1 FROM pg_policy WHERE pg_policy.polrelid = property_table.oid)
            )
        ORDER BY property_table.relname
        SQL);

    return array_map(fn (object $row): string => $row->table_name, $rows);
}

it('isolates every table holding tenant or property data with forced row-level security', function () {
    $uncovered = array_values(array_diff(propertyTablesWithoutForcedRls(), UNISOLATED_PROPERTY_TABLES));

    expect($uncovered)->toBe([], 'These tables hold tenant or property data without a forced RLS policy: '.implode(', ', $uncovered));
});

it('keeps the list of unisolated tables honest', function () {
    $nowIsolated = array_values(array_diff(UNISOLATED_PROPERTY_TABLES, propertyTablesWithoutForcedRls()));

    expect($nowIsolated)->toBe([], 'Remove these now-isolated tables from UNISOLATED_PROPERTY_TABLES: '.implode(', ', $nowIsolated));
});
