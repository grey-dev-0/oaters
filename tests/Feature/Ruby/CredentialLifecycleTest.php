<?php

namespace Tests\Feature\Ruby;

use Illuminate\Support\Facades\Storage;
use Modules\Common\App\Models\Contact;
use Modules\Ruby\App\Models\Credential;
use Modules\Ruby\App\Models\CredentialType;
use Modules\Ruby\App\Models\Document;
use Modules\Ruby\Database\Seeders\CredentialTypeSeeder;

class CredentialLifecycleTest extends StaffTestCase
{
    private Contact $member;

    protected function setUp(): void
    {
        parent::setUp();

        // The bare harness actor (contactless hr-manager) is a manage holder,
        // so the write flows below run as the HR authority (FR-012).
        $this->hrRole()->givePermissionTo(
            \Spatie\Permission\Models\Permission::findOrCreate('manage-credentials')
        );

        $this->seed(CredentialTypeSeeder::class);

        $this->member = $this->makeMember('Jane Doe');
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

    private function recordPayload(array $overrides = []): array
    {
        $payload = $overrides + [
            'contact_id' => $this->member->id,
            'credential_type_id' => $this->typeId('visa'),
            'title' => 'Residency Permit',
            // Relative defaults keep the derived statuses drift-proof (a
            // fixed 2026 range would expire as the clock moves).
            'starts_at' => now()->subDay()->toDateString(),
            'ends_at' => now()->addYear()->toDateString(),
        ];

        // The upload (and its Storage::fake) is created lazily: building it
        // eagerly would re-fake the disk and wipe files stored by earlier
        // calls in the same test.
        if (! array_key_exists('file', $payload)) {
            $payload['file'] = $this->sampleDocument();
        }

        return $payload;
    }

    /**
     * Builds a credential-backed document directly, bypassing the write flow.
     */
    private function makeCredential(Contact $member, array $overrides = []): Credential
    {
        $document = $member->applicant->documents()->create([
            'title' => $overrides['title'] ?? 'Residency Permit',
            'filename' => $overrides['filename'] ?? 'example.txt',
        ]);
        unset($overrides['title'], $overrides['filename']);

        return $document->credential()->create($overrides + [
            'credential_type_id' => $this->typeId('visa'),
            'starts_at' => '2026-03-01',
            'ends_at' => '2027-03-01',
        ]);
    }

    public function test_recording_stores_the_document_the_file_and_the_credential_as_one_unit(): void
    {
        $payload = $this->recordPayload();
        $response = $this->postAjax('r/credentials/create', $payload);

        $response->assertOk()->assertJson(['success' => true, 'message' => trans('ruby::credentials.created')]);

        $document = Document::sole();
        $credential = Credential::sole();

        // The extension row takes the document's id (PK-is-FK, FR-007).
        $this->assertSame($document->id, $credential->id);
        $this->assertSame($this->member->id, $document->applicant_id);
        $this->assertSame('Residency Permit', $document->title);
        $this->assertSame($this->typeId('visa'), $credential->credential_type_id);
        $this->assertSame($payload['starts_at'], $credential->starts_at->toDateString());
        $this->assertSame($payload['ends_at'], $credential->ends_at->toDateString());
        Storage::disk('local')->assertExists('r_documents/'.$document->filename);
    }

    public function test_recording_without_an_end_date_stores_a_never_expiring_credential(): void
    {
        $this->postAjax('r/credentials/create', $this->recordPayload([
            'credential_type_id' => $this->typeId('educational-certificate'),
            'ends_at' => null,
        ]))->assertOk();

        $credential = Credential::sole();

        $this->assertNull($credential->ends_at);
        $this->assertSame('current', $credential->status);
        $this->assertFalse($credential->expiring);
    }

    public function test_an_inverted_range_is_refused(): void
    {
        $this->postAjax('r/credentials/create', $this->recordPayload([
            'starts_at' => now()->addYear()->toDateString(), 'ends_at' => now()->subDay()->toDateString(),
        ]))->assertStatus(422)->assertJsonValidationErrors(['ends_at']);

        $this->assertDatabaseCount('r_documents', 0);
        $this->assertDatabaseCount('r_credentials', 0);
    }

    public function test_missing_required_fields_are_refused(): void
    {
        $this->postAjax('r/credentials/create', $this->recordPayload(['contact_id' => null]))
            ->assertStatus(422)->assertJsonValidationErrors(['contact_id']);
        $this->postAjax('r/credentials/create', $this->recordPayload(['credential_type_id' => null]))
            ->assertStatus(422)->assertJsonValidationErrors(['credential_type_id']);
        $this->postAjax('r/credentials/create', $this->recordPayload(['title' => null]))
            ->assertStatus(422)->assertJsonValidationErrors(['title']);
        $this->postAjax('r/credentials/create', $this->recordPayload(['starts_at' => null]))
            ->assertStatus(422)->assertJsonValidationErrors(['starts_at']);
        $this->postAjax('r/credentials/create', $this->recordPayload(['file' => null]))
            ->assertStatus(422)->assertJsonValidationErrors(['file']);

        $this->assertDatabaseCount('r_documents', 0);
    }

    public function test_new_member_selections_require_an_active_member(): void
    {
        $deactivated = $this->makeMember('Deactivated Member');
        $deactivated->delete();

        $this->postAjax('r/credentials/create', $this->recordPayload(['contact_id' => $deactivated->id]))
            ->assertStatus(422)->assertJsonValidationErrors(['contact_id']);

        $this->assertDatabaseCount('r_documents', 0);
    }

    public function test_the_unchanged_member_stays_valid_on_edit_when_deactivated(): void
    {
        $credential = $this->makeCredential($this->member, ['filename' => 'example.txt']);
        $this->member->delete();

        $this->postAjax('r/credentials/update', $this->recordPayload(['id' => $credential->id, 'file' => null]) + ['contact_id' => $this->member->id])
            ->assertOk();

        $this->assertSame('Residency Permit', $credential->fresh()->document->title);
    }

    public function test_two_overlapping_same_type_credentials_are_both_recorded(): void
    {
        // The deliberate no-uniqueness decision (spec edge case): a renewal
        // may overlap its predecessor - both read as current.
        $this->postAjax('r/credentials/create', $this->recordPayload([
            'starts_at' => now()->subYear()->toDateString(), 'ends_at' => now()->addMonths(6)->toDateString(),
        ]))->assertOk();
        $this->postAjax('r/credentials/create', $this->recordPayload([
            'starts_at' => now()->subMonth()->toDateString(), 'ends_at' => now()->addYear()->toDateString(),
        ]))->assertOk();

        $this->assertSame(2, Credential::count());
        $this->assertSame(['current', 'current'], Credential::get()->pluck('status')->all());
    }

    public function test_a_same_day_credential_is_recorded(): void
    {
        $today = now()->toDateString();

        $this->postAjax('r/credentials/create', $this->recordPayload([
            'starts_at' => $today, 'ends_at' => $today,
        ]))->assertOk();

        $this->assertSame('current', Credential::sole()->status);
    }

    public function test_editing_rederives_the_status(): void
    {
        $credential = $this->makeCredential($this->member, ['filename' => 'example.txt']);
        $this->assertSame('current', $credential->status);

        $this->postAjax('r/credentials/update', $this->recordPayload([
            'id' => $credential->id, 'file' => null, 'ends_at' => now()->subDay()->toDateString(),
        ]))->assertOk();

        $this->assertSame('expired', $credential->fresh()->status);
    }

    public function test_editing_without_a_replacement_file_preserves_the_stored_file(): void
    {
        $file = $this->sampleDocument();
        $this->postAjax('r/credentials/create', $this->recordPayload(['file' => $file]))->assertOk();
        $filename = Document::sole()->filename;

        $this->postAjax('r/credentials/update', $this->recordPayload(['id' => Document::sole()->credential->id, 'file' => null, 'title' => 'Renamed Permit']))->assertOk();

        $this->assertSame('Renamed Permit', Document::sole()->title);
        $this->assertSame($filename, Document::sole()->filename);
        Storage::disk('local')->assertExists('r_documents/'.$filename);
    }

    public function test_editing_with_a_replacement_file_swaps_the_stored_file(): void
    {
        $this->postAjax('r/credentials/create', $this->recordPayload(['file' => $this->sampleDocument()]))->assertOk();
        $original = Document::sole()->filename;

        $this->postAjax('r/credentials/update', $this->recordPayload([
            'id' => Document::sole()->credential->id, 'file' => $this->sampleDocument(),
        ]))->assertOk();

        $this->assertNotSame($original, Document::sole()->filename);
        Storage::disk('local')->assertExists('r_documents/'.Document::sole()->filename);
        Storage::disk('local')->assertMissing('r_documents/'.$original);
    }

    public function test_editing_reassigns_the_credential_to_another_member(): void
    {
        // The file follows its document: a member reassignment moves the
        // whole unit (FR-008).
        $credential = $this->makeCredential($this->member, ['filename' => 'example.txt']);
        $other = $this->makeMember('New Member');

        $this->postAjax('r/credentials/update', $this->recordPayload([
            'id' => $credential->id, 'file' => null, 'contact_id' => $other->id,
        ]))->assertOk();

        $this->assertSame($other->id, $credential->fresh()->document->applicant_id);
        $this->assertSame($other->id, $credential->fresh()->document->applicant->id);
    }

    public function test_a_confirmed_delete_removes_the_credential_its_document_and_its_file(): void
    {
        $this->postAjax('r/credentials/create', $this->recordPayload(['file' => $this->sampleDocument()]))->assertOk();
        $credential = Credential::sole();
        $filename = $credential->document->filename;

        $this->postAjax('r/credentials/delete', ['id' => $credential->id])
            ->assertOk()->assertJson(['success' => true, 'message' => trans('ruby::credentials.deleted')]);

        $this->assertDatabaseCount('r_credentials', 0);
        $this->assertDatabaseCount('r_documents', 0);
        Storage::disk('local')->assertMissing('r_documents/'.$filename);
    }

    public function test_a_delete_spares_plain_documents_of_the_same_member(): void
    {
        $plain = $this->member->applicant->documents()->create(['title' => 'Plain CV', 'filename' => 'cv.txt']);
        $credential = $this->makeCredential($this->member, ['filename' => 'credential.txt']);

        $this->postAjax('r/credentials/delete', ['id' => $credential->id])->assertOk();

        $this->assertSame($plain->id, $plain->fresh()->id, 'the plain document survives (FR-007)');
        $this->assertSame(1, $this->member->applicant->documents()->count());
    }

    public function test_downloading_streams_the_stored_file(): void
    {
        $this->postAjax('r/credentials/create', $this->recordPayload())->assertOk();

        $row = $this->postAjax('r/credentials', [
            'draw' => 1, 'start' => 0, 'length' => 10,
            'columns' => [
                ['name' => 'document.applicant.contact.name', 'search' => ['value' => '']],
                ['name' => 'credential_type_id', 'search' => ['value' => '']],
                ['name' => 'document.title', 'search' => ['value' => '']],
                ['name' => 'r_credentials.starts_at', 'searchable' => false, 'search' => ['value' => '']],
                ['name' => 'r_credentials.ends_at', 'searchable' => false, 'search' => ['value' => '']],
                ['name' => 'status', 'orderable' => false, 'searchable' => false, 'search' => ['value' => '']],
                ['name' => 'actions', 'orderable' => false, 'searchable' => false, 'search' => ['value' => '']],
            ],
            'order' => [['column' => 3, 'dir' => 'desc']],
        ])->assertOk()->json('data.0');

        $this->get($row['document']['download_url'])
            ->assertOk()
            ->assertHeader('content-disposition', 'attachment; filename='.Document::sole()->filename);
    }

    public function test_the_staff_form_document_removal_cascades_the_credential(): void
    {
        // The unit rule through the existing staff-form surface: removing a
        // credential-backed document removes its credential too (research.md).
        $this->postAjax('r/contacts/create', $this->memberPayload());
        $member = Contact::whereHas('user', fn ($user) => $user->where('username', 'janedoe'))->firstOrFail();
        $this->postAjax('r/credentials/create', $this->recordPayload(['contact_id' => $member->id]))->assertOk();
        $credential = Credential::sole();

        $this->postAjax('r/contacts/update', $this->updatePayload($member, ['documents_removed' => [$credential->id]]))->assertOk();

        $this->assertDatabaseCount('r_documents', 0);
        $this->assertDatabaseCount('r_credentials', 0);
    }

    public function test_a_member_with_a_credential_refuses_permanent_removal(): void
    {
        // Documents already count in the retention rule (FR-015) - the
        // regression guard.
        $credential = $this->makeCredential($this->member, ['filename' => 'example.txt']);

        $this->postAjax('r/contacts/delete', ['id' => $this->member->id])->assertOk();

        $member = Contact::withTrashed()->find($this->member->id);
        $this->assertNotNull($member->deleted_at, 'deactivated, not permanently removed');
        $this->assertSame(1, Credential::whereKey($credential->id)->count(), 'the credential is retained');
    }

    public function test_a_missing_credential_fails_cleanly(): void
    {
        $this->postAjax('r/credentials/update', $this->recordPayload(['id' => 999]))
            ->assertStatus(422)->assertJsonValidationErrors(['id']);
        $this->postAjax('r/credentials/delete', ['id' => 999])
            ->assertStatus(422)->assertJsonValidationErrors(['id']);
    }

    public function test_validation_errors_localize_to_arabic(): void
    {
        // The locale middleware reads the session's locale (spec 003), which
        // is what the switcher persists - not a bare app locale override.
        session(['locale' => 'ar']);

        $inverted = ['starts_at' => now()->addYear()->toDateString(), 'ends_at' => now()->subDay()->toDateString()];
        $response = $this->postAjax('r/credentials/create', $this->recordPayload($inverted));

        $response->assertStatus(422);
        $this->assertSame(trans('ruby::credentials.validation_ends_after'), $response->json('errors.ends_at.0'));
    }

    /**
     * A minimal staff-form update payload for the member (the
     * ContactUpdateTest shape, trimmed to what the request requires).
     */
    private function updatePayload(Contact $member, array $overrides = []): array
    {
        return $overrides + [
            'id' => $member->id,
            'name' => $member->name,
            'job' => $member->job,
            'emails' => [
                ['address' => 'jane@example.com', 'default' => '1'],
            ],
            'phones' => [
                ['number' => '0123456789', 'default' => '1'],
            ],
            'roles' => [$this->hrRole()->id],
            'applicant_mode' => 'existing',
            'applicant_id' => $member->id,
            'username' => 'janedoe',
        ];
    }
}
