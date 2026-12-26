<?php

namespace Modules\Ruby\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Ruby\App\Models\CredentialType;
use Modules\Ruby\App\Models\CredentialTypeLocale;

class CredentialTypeSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * Seeds the four fixed system credential types with their EN/AR names.
     * Idempotent by design (firstOrCreate on the stable key, updateOrCreate
     * per locale) so existing tenants can pick the types up safely on
     * re-seed - the PermissionSeeder discipline, not the create-only
     * DegreeSeeder shape.
     */
    public function run(): void
    {
        $types = [
            ['key' => 'visa', 'en' => 'Visa', 'ar' => 'تأشيرة'],
            ['key' => 'civil-id', 'en' => 'Civil ID', 'ar' => 'الهوية المدنية'],
            ['key' => 'driving-license', 'en' => 'Driving License', 'ar' => 'رخصة القيادة'],
            ['key' => 'educational-certificate', 'en' => 'Educational Certificate', 'ar' => 'الشهادة الدراسية'],
        ];

        foreach ($types as $type) {
            $credentialType = CredentialType::firstOrCreate(['key' => $type['key']]);

            foreach (['en', 'ar'] as $locale) {
                CredentialTypeLocale::updateOrCreate(
                    ['credential_type_id' => $credentialType->id, 'locale' => $locale],
                    ['name' => $type[$locale]]
                );
            }
        }
    }
}
