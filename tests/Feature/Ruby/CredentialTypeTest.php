<?php

namespace Tests\Feature\Ruby;

use Illuminate\Support\Facades\Route;
use Modules\Ruby\App\Models\CredentialType;
use Modules\Ruby\App\Models\CredentialTypeLocale;
use Modules\Ruby\Database\Seeders\CredentialTypeSeeder;

class CredentialTypeTest extends StaffTestCase
{
    public function test_the_seeder_creates_the_four_fixed_types_with_bilingual_names(): void
    {
        $this->seed(CredentialTypeSeeder::class);

        $types = CredentialType::orderBy('id')->get();

        $this->assertSame(['visa', 'civil-id', 'driving-license', 'educational-certificate'], $types->pluck('key')->all());
        $this->assertSame(
            ['Visa', 'Civil ID', 'Driving License', 'Educational Certificate'],
            $types->map(fn ($type) => $type->translate('en')->name)->all()
        );
        $this->assertSame(
            ['تأشيرة', 'الهوية المدنية', 'رخصة القيادة', 'الشهادة الدراسية'],
            $types->map(fn ($type) => $type->translate('ar')->name)->all()
        );
        $this->assertSame(8, CredentialTypeLocale::count());
    }

    public function test_the_seeder_is_idempotent(): void
    {
        // Existing tenants re-seed to pick the types up (the rollout
        // guarantee) - no duplicates may appear.
        $this->seed(CredentialTypeSeeder::class);
        $this->seed(CredentialTypeSeeder::class);

        $this->assertSame(4, CredentialType::count());
        $this->assertSame(8, CredentialTypeLocale::count());

        // Re-running also repairs missing or stale locale rows.
        CredentialTypeLocale::where('locale', 'ar')->delete();
        $this->seed(CredentialTypeSeeder::class);

        $this->assertSame(8, CredentialTypeLocale::count());
    }

    public function test_no_route_mutates_credential_types(): void
    {
        // FR-005's protection is structural: this feature ships no surface
        // that creates, edits or deletes types - the future management page
        // must respect the keyed fixed set.
        $mutating = collect(Route::getRoutes())->filter(function ($route) {
            $uri = $route->uri();
            $name = $route->getName() ?? '';

            return str_contains($uri, 'credential-types') || str_contains($uri, 'credential_types')
                || str_contains($name, 'credential-types') || str_contains($name, 'credential_types');
        });

        $this->assertCount(0, $mutating, 'no credential-type mutation route exists');
    }
}
