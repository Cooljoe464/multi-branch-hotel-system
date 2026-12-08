<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Guests stop being one platform-wide identity and become tenant-owned.
 *
 * A guest row referenced by several tenants is split: the lowest tenant keeps
 * the original row (with its identity documents, preferences, consents and
 * loyalty account, whose capturing tenant cannot be recovered), every other
 * tenant gets a copy and its reservations, threads, DSARs, DNR entries and spa
 * appointments are repointed to that copy. Email uniqueness becomes per
 * tenant, triggers keep ownership consistent, and row-level security covers
 * the guest tables.
 */
return new class extends Migration
{
    /**
     * Tenant-owned tables whose rows point at a guest.
     *
     * @var list<string>
     */
    private const GUEST_REFERENCES = ['reservations', 'concierge_threads', 'dsar_requests', 'do_not_rent', 'spa_appointments'];

    /**
     * Tables that inherit tenant ownership from a parent row, parents first.
     *
     * @var array<string, array{parent: string, column: string}>
     */
    private const DESCENDANTS = [
        'guest_identity_documents' => ['parent' => 'guests', 'column' => 'guest_id'],
        'guest_preferences' => ['parent' => 'guests', 'column' => 'guest_id'],
        'consents' => ['parent' => 'guests', 'column' => 'guest_id'],
        'loyalty_accounts' => ['parent' => 'guests', 'column' => 'guest_id'],
        'guest_merge_links' => ['parent' => 'guests', 'column' => 'surviving_guest_id'],
        'loyalty_ledger' => ['parent' => 'loyalty_accounts', 'column' => 'loyalty_account_id'],
        'payment_methods' => ['parent' => 'reservations', 'column' => 'owner_id'],
    ];

    private const RESERVATION_MORPH = 'App\\Models\\Reservation';

    public function up(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            throw new RuntimeException('Guest tenant isolation requires PostgreSQL.');
        }

        $this->assertMigratorSeesEveryTenant();

        // The global email index must go before the split: each tenant's copy
        // keeps the shared email.
        Schema::table('guests', function (Blueprint $table): void {
            $table->foreignId('tenant_id')->nullable()->after('id')->constrained()->restrictOnDelete();
            $table->dropUnique('guests_email_unique');
        });

        $this->splitSharedGuests();

        Schema::table('guests', function (Blueprint $table): void {
            $table->unique(['tenant_id', 'email']);
        });

        foreach (array_keys(self::DESCENDANTS) as $tableName) {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->foreignId('tenant_id')->nullable()->constrained()->restrictOnDelete();
                $table->index('tenant_id');
            });

            $this->backfillFromParent($tableName);
        }

        $this->createTriggers();

        foreach (['guests', ...array_keys(self::DESCENDANTS)] as $tableName) {
            $this->enableRowLevelSecurity($tableName);
        }
    }

    /**
     * Rolling back keeps split guests split: the global email unique index can
     * only return once duplicate emails across tenants are resolved by hand.
     */
    public function down(): void
    {
        foreach (['guests', ...array_keys(self::DESCENDANTS)] as $tableName) {
            DB::statement("DROP POLICY IF EXISTS hms_tenant_isolation ON {$tableName}");
            DB::statement("ALTER TABLE {$tableName} NO FORCE ROW LEVEL SECURITY");
            DB::statement("ALTER TABLE {$tableName} DISABLE ROW LEVEL SECURITY");
        }

        foreach (self::GUEST_REFERENCES as $tableName) {
            DB::statement("DROP TRIGGER IF EXISTS zz_guest_tenant_guard ON {$tableName}");
        }

        foreach (array_keys(self::DESCENDANTS) as $tableName) {
            DB::statement("DROP TRIGGER IF EXISTS tenant_from_guest_parent_trigger ON {$tableName}");

            Schema::table($tableName, function (Blueprint $table): void {
                $table->dropConstrainedForeignId('tenant_id');
            });
        }

        DB::statement('DROP TRIGGER IF EXISTS guest_tenant_trigger ON guests');
        DB::statement('DROP FUNCTION IF EXISTS hospitality_guest_tenant()');
        DB::statement('DROP FUNCTION IF EXISTS hospitality_tenant_from_guest_parent()');
        DB::statement('DROP FUNCTION IF EXISTS hospitality_guest_reference_guard()');

        Schema::table('guests', function (Blueprint $table): void {
            $table->dropUnique(['tenant_id', 'email']);
            $table->unique('email');
            $table->dropConstrainedForeignId('tenant_id');
        });
    }

    /**
     * The backfill must read every tenant's rows. Tables already FORCE row
     * level security, so a migrator without BYPASSRLS would silently see none.
     */
    private function assertMigratorSeesEveryTenant(): void
    {
        $role = DB::selectOne('SELECT rolsuper OR rolbypassrls AS bypasses FROM pg_roles WHERE rolname = current_user');

        if (! is_object($role) || ! in_array($role->bypasses ?? false, [true, 't', 1, '1'], true)) {
            throw new RuntimeException('Run this migration with a role that bypasses row-level security (the migration owner).');
        }
    }

    private function splitSharedGuests(): void
    {
        $evidence = DB::select(<<<'SQL'
            SELECT guest_id, tenant_id FROM (
                SELECT guest_id, tenant_id FROM reservations WHERE guest_id IS NOT NULL AND tenant_id IS NOT NULL
                UNION SELECT guest_id, tenant_id FROM concierge_threads WHERE guest_id IS NOT NULL AND tenant_id IS NOT NULL
                UNION SELECT guest_id, tenant_id FROM dsar_requests WHERE guest_id IS NOT NULL AND tenant_id IS NOT NULL
                UNION SELECT guest_id, tenant_id FROM do_not_rent WHERE guest_id IS NOT NULL AND tenant_id IS NOT NULL
                UNION SELECT spa.guest_id, property.tenant_id FROM spa_appointments AS spa
                    JOIN branches AS property ON property.id = spa.branch_id
                    WHERE spa.guest_id IS NOT NULL AND property.tenant_id IS NOT NULL
            ) AS evidence
            ORDER BY guest_id, tenant_id
            SQL);

        /** @var array<int, list<int>> $tenantsByGuest */
        $tenantsByGuest = [];
        foreach ($evidence as $row) {
            $guestId = is_object($row) ? $this->integerOrNull($row->guest_id ?? null) : null;
            $tenantId = is_object($row) ? $this->integerOrNull($row->tenant_id ?? null) : null;

            if ($guestId !== null && $tenantId !== null) {
                $tenantsByGuest[$guestId][] = $tenantId;
            }
        }

        /** @var array<int, array<int, int>> $copies guest id => tenant id => copy id */
        $copies = [];

        foreach ($tenantsByGuest as $guestId => $tenantIds) {
            $ownerTenantId = array_shift($tenantIds);
            DB::table('guests')->where('id', $guestId)->update(['tenant_id' => $ownerTenantId]);

            foreach ($tenantIds as $tenantId) {
                $copies[$guestId][$tenantId] = $this->copyGuestIntoTenant($guestId, $tenantId);
            }
        }

        $this->relinkCopiedMasters($copies);
    }

    private function copyGuestIntoTenant(int $guestId, int $tenantId): int
    {
        $attributes = [];
        foreach ((array) DB::table('guests')->where('id', $guestId)->first() as $column => $value) {
            if (is_string($column) && $column !== 'id') {
                $attributes[$column] = $value;
            }
        }
        $attributes['tenant_id'] = $tenantId;
        $attributes['master_guest_id'] = null;

        $copyId = DB::table('guests')->insertGetId($attributes);

        foreach (self::GUEST_REFERENCES as $tableName) {
            $references = DB::table($tableName)->where('guest_id', $guestId);

            if ($tableName === 'spa_appointments') {
                $references->whereIn('branch_id', DB::table('branches')->where('tenant_id', $tenantId)->select('id'));
            } else {
                $references->where('tenant_id', $tenantId);
            }

            $references->update(['guest_id' => $copyId]);
        }

        return $copyId;
    }

    /**
     * A retired profile copied into another tenant points at that tenant's
     * copy of its survivor, or stands alone when the survivor never reached it.
     *
     * @param  array<int, array<int, int>>  $copies
     */
    private function relinkCopiedMasters(array $copies): void
    {
        foreach ($copies as $guestId => $copiesByTenant) {
            $masterId = $this->integerOrNull(DB::table('guests')->where('id', $guestId)->value('master_guest_id'));

            if ($masterId === null) {
                continue;
            }

            $masterTenantId = $this->integerOrNull(DB::table('guests')->where('id', $masterId)->value('tenant_id'));

            foreach ($copiesByTenant as $tenantId => $copyId) {
                $copiedMasterId = $masterTenantId === $tenantId
                    ? $masterId
                    : ($copies[$masterId][$tenantId] ?? null);
                DB::table('guests')->where('id', $copyId)->update(['master_guest_id' => $copiedMasterId]);
            }
        }
    }

    private function integerOrNull(mixed $value): ?int
    {
        return is_numeric($value) ? (int) $value : null;
    }

    private function backfillFromParent(string $tableName): void
    {
        ['parent' => $parent, 'column' => $column] = self::DESCENDANTS[$tableName];
        $morphFilter = $tableName === 'payment_methods'
            ? 'AND child.owner_type = '.DB::connection()->getPdo()->quote(self::RESERVATION_MORPH)
            : '';

        DB::statement(
            "UPDATE {$tableName} AS child SET tenant_id = parent.tenant_id FROM {$parent} AS parent "
            ."WHERE parent.id = child.{$column} AND parent.tenant_id IS NOT NULL {$morphFilter}"
        );
    }

    /**
     * Trigger functions run as their owner (SECURITY DEFINER) so a caller
     * confined by row-level security cannot hide a foreign guest from the
     * ownership checks by making it invisible.
     */
    private function createTriggers(): void
    {
        $contextTenant = "NULLIF(current_setting('app.tenant_id', true), '')::bigint";

        DB::statement(<<<SQL
            CREATE OR REPLACE FUNCTION hospitality_guest_tenant() RETURNS trigger
            LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS \$\$
            DECLARE master_tenant_id bigint;
            BEGIN
                IF TG_OP = 'INSERT' AND NEW.tenant_id IS NULL THEN
                    NEW.tenant_id := {$contextTenant};
                END IF;

                IF TG_OP = 'UPDATE' AND OLD.tenant_id IS NOT NULL AND NEW.tenant_id IS DISTINCT FROM OLD.tenant_id THEN
                    RAISE EXCEPTION 'Guest % belongs to tenant % and cannot change owner', OLD.id, OLD.tenant_id
                        USING ERRCODE = '23514';
                END IF;

                IF NEW.master_guest_id IS NOT NULL THEN
                    SELECT tenant_id INTO master_tenant_id FROM guests WHERE id = NEW.master_guest_id;
                    IF master_tenant_id IS DISTINCT FROM NEW.tenant_id THEN
                        RAISE EXCEPTION 'Guest % cannot merge into a guest of another tenant', NEW.id
                            USING ERRCODE = '23514';
                    END IF;
                END IF;

                RETURN NEW;
            END;
            \$\$
            SQL);

        DB::statement('CREATE TRIGGER guest_tenant_trigger BEFORE INSERT OR UPDATE OF tenant_id, master_guest_id ON guests FOR EACH ROW EXECUTE FUNCTION hospitality_guest_tenant()');

        // TG_ARGV: parent table, parent key column on the child row, and an
        // optional morph type the child's owner_type must match.
        DB::statement(<<<SQL
            CREATE OR REPLACE FUNCTION hospitality_tenant_from_guest_parent() RETURNS trigger
            LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS \$\$
            DECLARE
                payload jsonb := to_jsonb(NEW);
                parent_id bigint := NULLIF(payload ->> TG_ARGV[1], '')::bigint;
                parent_tenant_id bigint;
            BEGIN
                IF parent_id IS NOT NULL AND (TG_NARGS < 3 OR payload ->> 'owner_type' = TG_ARGV[2]) THEN
                    EXECUTE format('SELECT tenant_id FROM %I WHERE id = \$1', TG_ARGV[0]) INTO parent_tenant_id USING parent_id;

                    IF parent_tenant_id IS NOT NULL THEN
                        IF NEW.tenant_id IS NOT NULL AND NEW.tenant_id <> parent_tenant_id THEN
                            RAISE EXCEPTION 'Tenant % does not own % %', NEW.tenant_id, TG_ARGV[0], parent_id
                                USING ERRCODE = '23514';
                        END IF;

                        NEW.tenant_id := parent_tenant_id;
                    END IF;
                END IF;

                IF NEW.tenant_id IS NULL THEN
                    NEW.tenant_id := {$contextTenant};
                END IF;

                RETURN NEW;
            END;
            \$\$
            SQL);

        $pdo = DB::connection()->getPdo();

        foreach (self::DESCENDANTS as $tableName => ['parent' => $parent, 'column' => $column]) {
            $arguments = [$pdo->quote($parent), $pdo->quote($column)];
            $watched = ['tenant_id', $column];

            if ($tableName === 'payment_methods') {
                $arguments[] = $pdo->quote(self::RESERVATION_MORPH);
                $watched[] = 'owner_type';
            }

            DB::statement(
                'CREATE TRIGGER tenant_from_guest_parent_trigger BEFORE INSERT OR UPDATE OF '.implode(', ', $watched)
                ." ON {$tableName} FOR EACH ROW EXECUTE FUNCTION hospitality_tenant_from_guest_parent(".implode(', ', $arguments).')'
            );
        }

        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION hospitality_guest_reference_guard() RETURNS trigger
            LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
            DECLARE
                payload jsonb := to_jsonb(NEW);
                guest_tenant_id bigint;
                row_tenant_id bigint := NULLIF(payload ->> 'tenant_id', '')::bigint;
            BEGIN
                IF payload ->> 'guest_id' IS NULL THEN
                    RETURN NEW;
                END IF;

                SELECT tenant_id INTO guest_tenant_id FROM guests WHERE id = (payload ->> 'guest_id')::bigint;

                IF row_tenant_id IS NULL AND payload ->> 'branch_id' IS NOT NULL THEN
                    SELECT tenant_id INTO row_tenant_id FROM branches WHERE id = (payload ->> 'branch_id')::bigint;
                END IF;

                IF guest_tenant_id IS NOT NULL AND row_tenant_id IS NOT NULL AND guest_tenant_id <> row_tenant_id THEN
                    RAISE EXCEPTION 'Guest % belongs to another tenant', payload ->> 'guest_id'
                        USING ERRCODE = '23514';
                END IF;

                RETURN NEW;
            END;
            $$
            SQL);

        // Named to sort after the tenant-assignment triggers, which fire first.
        foreach (self::GUEST_REFERENCES as $tableName) {
            DB::statement("CREATE TRIGGER zz_guest_tenant_guard BEFORE INSERT OR UPDATE ON {$tableName} FOR EACH ROW EXECUTE FUNCTION hospitality_guest_reference_guard()");
        }
    }

    private function enableRowLevelSecurity(string $tableName): void
    {
        $tenant = "NULLIF(current_setting('app.tenant_id', true), '')::bigint";
        $globalAdmin = "current_setting('app.is_global_admin', true) = 'true'";
        $expression = "tenant_id = {$tenant} OR (tenant_id IS NULL AND {$globalAdmin})";

        DB::statement("ALTER TABLE {$tableName} ENABLE ROW LEVEL SECURITY");
        DB::statement("ALTER TABLE {$tableName} FORCE ROW LEVEL SECURITY");
        DB::statement("DROP POLICY IF EXISTS hms_tenant_isolation ON {$tableName}");
        DB::statement("CREATE POLICY hms_tenant_isolation ON {$tableName} FOR ALL USING ({$expression}) WITH CHECK ({$expression})");
    }
};
