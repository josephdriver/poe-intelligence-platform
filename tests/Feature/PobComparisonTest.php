<?php

namespace Tests\Feature;

use App\Economy\TelegramDesk;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class PobComparisonTest extends TestCase
{
    use RefreshDatabase;

    public function test_private_import_is_scoped_encrypted_and_survives_an_invalid_replacement(): void
    {
        $desk = app(TelegramDesk::class);
        $desk->command('/pob use poe1 | Standard | Pilot');
        $xml = file_get_contents(resource_path('pob/examples/poe1.xml'));
        $import = fn ($str) => $desk->command('/pob import '.base64_encode(gzcompress($str)));
        $this->assertStringContainsString('Saved the private poe1 build', $import($xml));
        $stored = DB::table('companion_pob_builds')->value('export');
        $this->assertStringNotContainsString('PathOfBuilding', $stored);
        $this->assertStringContainsString('supports tree', $import(str_replace('treeVersion="3_30"', 'treeVersion="999"', $xml)));
        $this->assertSame($stored, DB::table('companion_pob_builds')->value('export'));
        $desk->command('/pob use poe2 | Standard | Pilot');
        $this->assertStringContainsString('Could not verify', $import($xml));
        $this->assertStringContainsString('Send your private', $desk->command('/pob'));
        $this->assertStringContainsString('Saved the private poe2 build', $import(file_get_contents(resource_path('pob/examples/poe2.xml'))));
        $this->assertDatabaseCount('companion_pob_builds', 2);
    }
}
