<?php

namespace Tests\Feature\Ruby;

use Modules\Common\App\Models\Contact;
use Modules\Ruby\App\Models\Credential;
use Modules\Ruby\App\Models\CredentialType;
use Modules\Ruby\App\Models\Department;
use Modules\Ruby\App\Models\DepartmentLocale;
use Modules\Ruby\App\Models\Subordinate;
use Modules\Ruby\Database\Seeders\CredentialTypeSeeder;
use Modules\Sapphire\App\Models\Role;
use Modules\Sapphire\App\Models\User;

class CredentialPageTest extends StaffTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // The bare harness actor (contactless hr-manager) gets the manage
        // permission so the classic list assertions below exercise the
        // organization-wide tier (FR-014); the dedicated tier tests switch
        // to scoped viewers.
        $this->hrRole()->givePermissionTo(
            \Spatie\Permission\Models\Permission::findOrCreate('manage-credentials')
        );

        $this->seed(CredentialTypeSeeder::class);
    }

    private function makeMember(string $name): Contact
    {
        $contact = Contact::factory()->create(['name' => $name]);
        $contact->applicant()->create([
            'country_id' => $this->makeCountry()->id,
            'degree_id' => $this->makeDegree()->id,
            'recruited_at' => '2026-01-05 00:00:00',
        ]);

        return $contact;
    }

    private function typeId(string $key): int
    {
        return (int) CredentialType::where('key', $key)->value('id');
    }

    /**
     * Builds a credential-backed document directly (the feed's row shape is
     * what the page tests assert; the write flows get their own class).
     */
    private function makeCredential(Contact $member, array $overrides = []): Credential
    {
        $document = $member->applicant->documents()->create([
            'title' => $overrides['title'] ?? 'Residency Permit',
            'filename' => $overrides['filename'] ?? 'example.txt',
        ]);
        unset($overrides['title'], $overrides['filename']);

        // Relative defaults keep the derived statuses drift-proof (a
        // fixed 2026 range would expire as the clock moves).
        return $document->credential()->create($overrides + [
            'credential_type_id' => $this->typeId('visa'),
            'starts_at' => now()->subDay()->toDateString(),
            'ends_at' => now()->addYear()->toDateString(),
        ]);
    }

    /**
     * Builds a minimal DataTables server-side payload for the credentials table.
     */
    private function credentialsPayload(array $overrides = []): array
    {
        $column = fn (string $name, bool $orderable = true, bool $searchable = true) => [
            'name' => $name,
            'data' => $name,
            'orderable' => $orderable,
            'searchable' => $searchable,
            'search' => ['value' => ''],
        ];

        return $overrides + [
            'draw' => 1,
            'start' => 0,
            'length' => 100,
            'columns' => [
                $column('document.applicant.contact.name'),
                $column('credential_type_id'),
                $column('document.title'),
                $column('r_credentials.starts_at', true, false),
                $column('r_credentials.ends_at', true, false),
                // The status is a derived attribute, never a stored column:
                // the column is non-orderable by design (data-model.md).
                $column('status', false, false),
                $column('actions', false, false),
            ],
            'order' => [['column' => 3, 'dir' => 'desc']],
        ];
    }

    private function credentialsRows(array $payloadOverrides = []): array
    {
        return $this->postAjax('r/credentials', $this->credentialsPayload($payloadOverrides))->assertOk()->json('data');
    }

    private function filterColumn(string $column, string $value): array
    {
        return $this->filterColumnOn($this->credentialsPayload(), $column, $value);
    }

    private function filterColumnOn(array $payload, string $column, string $value): array
    {
        $index = array_search($column, array_column($payload['columns'], 'name'));
        $payload['columns'][$index]['search']['value'] = $value;

        return $payload;
    }

    /**
     * Signs in a contact-linked module user (employee tier by default).
     */
    private function actingAsMember(string $name, string $roleName = 'employee'): Contact
    {
        $role = Role::findOrCreate($roleName);
        $role->givePermissionTo(\Spatie\Permission\Models\Permission::findOrCreate('ruby'));

        $user = User::create(['username' => strtolower(str_replace(' ', '-', $name)), 'password' => 'secret-password', 'active' => true]);
        $user->assignRole($role);

        $contact = Contact::create(['name' => $name, 'job' => 'Staff']);
        Contact::whereKey($contact->id)->update(['user_id' => $user->id]);
        $this->actingAs($user);

        return $contact;
    }

    private function makeDepartment(string $name): Department
    {
        $department = Department::create();
        DepartmentLocale::create(['department_id' => $department->id, 'locale' => 'en', 'name' => $name]);

        return $department;
    }

    public function test_the_page_renders_for_the_default_contactless_actor(): void
    {
        // The default harness actor has no linked contact - the navbar's
        // username fallback keeps the page alive and the re-labeled entry
        // renders (FR-001, the Credentials relabel).
        $response = $this->get('r/credentials')->assertOk();

        $this->assertStringContainsString('tester', $response->getContent(), 'the navbar falls back to the username');
        $this->assertStringContainsString('Credentials', $response->getContent(), 'the re-labeled navbar entry renders');
    }

    public function test_rows_render_newest_start_first(): void
    {
        $laterStart = now()->subDay()->toDateString();
        $earlierStart = now()->subDays(2)->toDateString();
        $later = $this->makeCredential($this->makeMember('Later Member'), ['starts_at' => $laterStart, 'ends_at' => now()->addYear()->toDateString()]);
        $earlier = $this->makeCredential($this->makeMember('Earlier Member'), ['starts_at' => $earlierStart, 'ends_at' => now()->addDays(5)->toDateString()]);

        $rows = $this->credentialsRows();

        $this->assertSame($later->id, $rows[0]['id']);
        $this->assertSame($earlier->id, $rows[1]['id']);
        $this->assertSame('Later Member', $rows[0]['document']['applicant']['contact']['name']);
        $this->assertSame($this->typeId('visa'), $rows[0]['credential_type_id']);
        $this->assertSame('Residency Permit', $rows[0]['document']['title']);
        $this->assertSame($laterStart, $rows[0]['starts_at']);
        $this->assertSame(now()->addYear()->toDateString(), $rows[0]['ends_at']);
        $this->assertSame('current', $rows[0]['status']);
        $this->assertFalse($rows[0]['expiring']);
        $this->assertStringContainsString('r/documents/download/', $rows[0]['document']['download_url'], 'the scoped feed carries the download URL (FR-010)');
    }

    public function test_type_filter_narrows_exactly(): void
    {
        $visa = $this->makeCredential($this->makeMember('Visa Member'), ['credential_type_id' => $this->typeId('visa')]);
        $this->makeCredential($this->makeMember('License Member'), ['credential_type_id' => $this->typeId('driving-license')]);

        $rows = $this->credentialsRows($this->filterColumn('credential_type_id', (string) $this->typeId('visa')));

        $this->assertCount(1, $rows);
        $this->assertSame($visa->id, $rows[0]['id']);
    }

    public function test_status_filter_narrows_exactly(): void
    {
        $upcoming = $this->makeCredential($this->makeMember('Upcoming Member'), [
            'starts_at' => now()->addDay()->toDateString(), 'ends_at' => now()->addYear()->toDateString(),
        ]);
        $current = $this->makeCredential($this->makeMember('Current Member'), [
            'starts_at' => now()->subDay()->toDateString(), 'ends_at' => now()->addDays(60)->toDateString(),
        ]);
        $expiring = $this->makeCredential($this->makeMember('Expiring Member'), [
            'starts_at' => now()->subDay()->toDateString(), 'ends_at' => now()->addDays(10)->toDateString(),
        ]);
        $expired = $this->makeCredential($this->makeMember('Expired Member'), [
            'starts_at' => now()->subDays(10)->toDateString(), 'ends_at' => now()->subDay()->toDateString(),
        ]);

        $this->assertSame($upcoming->id, $this->credentialsRows($this->filterColumn('status', 'upcoming'))[0]['id']);
        $this->assertSame($expired->id, $this->credentialsRows($this->filterColumn('status', 'expired'))[0]['id']);
        $this->assertSame($expiring->id, $this->credentialsRows($this->filterColumn('status', 'expiring'))[0]['id']);

        // "Current" covers today - including the expiring-soon row.
        $currentRows = $this->credentialsRows($this->filterColumn('status', 'current'));
        $this->assertSame([$current->id, $expiring->id], array_column($currentRows, 'id'));
    }

    public function test_a_never_expiring_credential_reads_current(): void
    {
        $this->makeCredential($this->makeMember('Certificate Member'), [
            'credential_type_id' => $this->typeId('educational-certificate'), 'ends_at' => null,
        ]);

        $rows = $this->credentialsRows();

        $this->assertSame('current', $rows[0]['status']);
        $this->assertNull($rows[0]['ends_at']);
        $this->assertFalse($rows[0]['expiring'], 'a never-expiring credential never flags as expiring');
    }

    public function test_member_name_filter_matches_all_members_including_deactivated(): void
    {
        $member = $this->makeMember('Deactivatable Member');
        $this->makeCredential($member);
        $this->makeCredential($this->makeMember('Other Member'));

        // Deactivated members' credentials stay reachable through the name filter (FR-003/FR-015).
        $member->delete();

        $rows = $this->credentialsRows($this->filterColumn('document.applicant.contact.name', 'Deactivatable'));

        $this->assertCount(1, $rows);
        $this->assertSame('Deactivatable Member', $rows[0]['document']['applicant']['contact']['name']);
    }

    public function test_date_range_filter_narrows_exactly(): void
    {
        $inRange = $this->makeCredential($this->makeMember('Ranged Member'), ['starts_at' => '2026-03-15', 'ends_at' => '2026-03-20']);
        $this->makeCredential($this->makeMember('Out Of Range Member'), ['starts_at' => '2026-01-15', 'ends_at' => '2026-01-20']);

        $rows = $this->credentialsRows($this->filterColumn('r_credentials.starts_at', '2026-03-01 to 2026-03-31'));

        $this->assertCount(1, $rows);
        $this->assertSame($inRange->id, $rows[0]['id']);
    }

    public function test_combined_filters_narrow_together(): void
    {
        $member = $this->makeMember('Combined Member');
        $this->makeCredential($member, ['credential_type_id' => $this->typeId('visa'), 'starts_at' => '2026-03-10', 'ends_at' => '2026-03-12']);
        $this->makeCredential($member, ['credential_type_id' => $this->typeId('civil-id'), 'starts_at' => '2026-02-10', 'ends_at' => '2026-02-12']);
        $this->makeCredential($this->makeMember('Different Member'), ['credential_type_id' => $this->typeId('visa'), 'starts_at' => '2026-03-11', 'ends_at' => '2026-03-13']);

        $payload = $this->filterColumn('credential_type_id', (string) $this->typeId('visa'));
        $payload = $this->filterColumnOn($payload, 'document.applicant.contact.name', 'Combined Member');
        $payload = $this->filterColumnOn($payload, 'r_credentials.starts_at', '2026-03-01 to 2026-03-31');

        $rows = $this->credentialsRows($payload);

        $this->assertCount(1, $rows);
        $this->assertSame($this->typeId('visa'), $rows[0]['credential_type_id']);
        $this->assertSame('Combined Member', $rows[0]['document']['applicant']['contact']['name']);
    }

    public function test_an_employee_sees_only_their_own_credentials(): void
    {
        $viewer = $this->actingAsMember('Plain Employee');
        $viewer->applicant()->create([
            'country_id' => $this->makeCountry()->id,
            'degree_id' => $this->makeDegree()->id,
            'recruited_at' => '2026-01-05 00:00:00',
        ]);
        $this->makeCredential($viewer, ['starts_at' => '2026-05-01', 'ends_at' => '2026-05-05']);
        $this->makeCredential($this->makeMember('Someone Else'));
        $this->makeCredential($this->makeMember('Another Stranger'));

        $rows = $this->credentialsRows();

        $this->assertCount(1, $rows);
        $this->assertSame('Plain Employee', $rows[0]['document']['applicant']['contact']['name']);
    }

    public function test_a_department_manager_without_the_permission_sees_only_their_own_credentials(): void
    {
        // The deliberate no-department-tier rule (user decision, 2026-12-15):
        // a member who manages a department but lacks the manage permission
        // sees exactly their own credentials - nothing of their members.
        $manager = $this->actingAsMember('Department Manager', 'team-lead');
        $manager->applicant()->create([
            'country_id' => $this->makeCountry()->id,
            'degree_id' => $this->makeDegree()->id,
            'recruited_at' => '2026-01-05 00:00:00',
        ]);
        $this->makeCredential($manager, ['starts_at' => '2026-05-01', 'ends_at' => '2026-05-05']);

        $department = $this->makeDepartment('Managed Department');
        Subordinate::create(['manager_id' => $manager->id, 'department_id' => $department->id]);

        $member = $this->makeMember('Managed Member');
        Subordinate::create(['manager_id' => $manager->id, 'contact_id' => $member->id, 'department_id' => $department->id]);
        $this->makeCredential($member);

        $rows = $this->credentialsRows();

        $this->assertCount(1, $rows);
        $this->assertSame('Department Manager', $rows[0]['document']['applicant']['contact']['name']);
    }

    public function test_a_manage_holder_sees_the_organization_wide_list(): void
    {
        $this->makeCredential($this->makeMember('First Member'));
        $this->makeCredential($this->makeMember('Second Member'));

        $rows = $this->credentialsRows();

        $this->assertCount(2, $rows);
    }

    public function test_a_contactless_viewer_without_the_permission_sees_nothing(): void
    {
        $this->makeCredential($this->makeMember('Someone Else'));

        $role = Role::findOrCreate('employee');
        $role->givePermissionTo(\Spatie\Permission\Models\Permission::findOrCreate('ruby'));
        $user = User::create(['username' => 'contactless', 'password' => 'secret-password', 'active' => true]);
        $user->assignRole($role);
        $this->actingAs($user);

        $rows = $this->credentialsRows();

        $this->assertSame([], $rows, 'an empty id set is the lowest tier, not no scope');
    }

    public function test_the_member_filter_never_leaks_out_of_scope(): void
    {
        $viewer = $this->actingAsMember('Scoped Employee');
        $viewer->applicant()->create([
            'country_id' => $this->makeCountry()->id,
            'degree_id' => $this->makeDegree()->id,
            'recruited_at' => '2026-01-05 00:00:00',
        ]);
        $this->makeCredential($viewer, ['starts_at' => '2026-05-01', 'ends_at' => '2026-05-05']);
        $this->makeCredential($this->makeMember('Hidden Member'));

        $rows = $this->credentialsRows($this->filterColumn('document.applicant.contact.name', 'Hidden Member'));

        $this->assertSame([], $rows, 'searching a colleague\'s name surfaces nothing outside the viewer\'s tier');
    }

    public function test_plain_documents_never_appear_in_the_feed(): void
    {
        // FR-007's negative boundary: a document without the credential
        // extension is invisible to this page.
        $member = $this->makeMember('Documented Member');
        $member->applicant->documents()->create(['title' => 'Plain CV', 'filename' => 'cv.txt']);
        $this->makeCredential($this->makeMember('Credentialed Member'));

        $rows = $this->credentialsRows();

        $this->assertCount(1, $rows);
        $this->assertSame('Credentialed Member', $rows[0]['document']['applicant']['contact']['name']);
    }

    public function test_manage_posts_are_refused_without_the_permission(): void
    {
        $this->actingAsMember('Forbidden Employee');
        $member = $this->makeMember('Target Member');

        $payload = [
            'contact_id' => $member->id,
            'credential_type_id' => $this->typeId('visa'),
            'title' => 'Visa',
            'starts_at' => '2026-03-01',
            'ends_at' => '2027-03-01',
            'file' => $this->sampleDocument(),
        ];

        $this->postAjax('r/credentials/create', $payload)->assertForbidden();
        $this->postAjax('r/credentials/update', $payload)->assertForbidden();
        $this->postAjax('r/credentials/delete', ['id' => 1])->assertForbidden();
        $this->assertDatabaseCount('r_documents', 0);
    }

    public function test_the_page_stays_open_to_every_module_user(): void
    {
        $this->actingAsMember('Reading Employee');

        $this->get('r/credentials')->assertOk();
        $this->postAjax('r/credentials', $this->credentialsPayload())->assertOk();
    }
}
