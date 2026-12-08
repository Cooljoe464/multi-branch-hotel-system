<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class HealthControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_readyz_does_not_disclose_backup_object_keys(): void
    {
        Storage::fake('r2');
        Storage::disk('r2')->put('tenant-secret-backup.zip', 'zip');

        $response = $this->get('/readyz');

        $payload = $response->json();

        $this->assertArrayHasKey('ok', $payload['checks']['backups']);
        $this->assertArrayNotHasKey('newest_backup', $payload['checks']['backups']);
        $this->assertStringNotContainsString('tenant-secret-backup', (string) $response->getContent());
    }

    public function test_readyz_reports_a_fresh_backup_without_naming_it(): void
    {
        Storage::fake('r2');
        Storage::disk('r2')->put('backup.zip', 'zip');

        $response = $this->get('/readyz');

        $response->assertJsonPath('checks.backups.ok', true);
    }
}
