<?php

namespace Tests\Feature\Ruby;

use Illuminate\Support\Facades\Hash;
use Modules\Common\App\Models\Contact;
use Modules\Ruby\App\Models\Notice;
use Modules\Sapphire\App\Models\Role;
use Modules\Sapphire\App\Models\User;

class NoticeLifecycleTest extends StaffTestCase
{
    private Contact $manager;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAsManager();
    }

    /**
     * Signs in a contact-linked user holding the manage-notices permission.
     */
    private function actingAsManager(string $username = 'notice-manager'): Contact
    {
        $permission = \Spatie\Permission\Models\Permission::findOrCreate('manage-notices');
        $this->hrRole()->givePermissionTo($permission);

        $user = User::create(['username' => $username, 'password' => Hash::make('secret-password'), 'active' => true]);
        $user->assignRole($this->hrRole());

        $this->manager = Contact::create(['name' => 'Notice Manager', 'job' => 'HR Manager']);
        Contact::whereKey($this->manager->id)->update(['user_id' => $user->id]);
        $this->actingAs($user);

        return $this->manager;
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

    private function issuePayload(Contact $recipient, array $overrides = []): array
    {
        return $overrides + [
            'contact_id' => $recipient->id,
            'type' => 'warning',
            'content' => 'Repeated tardiness reported.',
        ];
    }

    public function test_issuing_stores_the_signed_in_contact_as_author(): void
    {
        $member = $this->makeMember('Jane Doe');

        $this->postAjax('r/notices/create', $this->issuePayload($member))->assertOk()->assertJsonPath('message', trans('ruby::notices.created'));

        $notice = Notice::firstOrFail();
        $this->assertSame($this->manager->id, $notice->author_id, 'the author is auto-recorded, never an input');
        $this->assertSame($member->id, $notice->contact_id);
        $this->assertSame('warning', $notice->type);
        $this->assertSame('Repeated tardiness reported.', $notice->content);
    }

    public function test_contactless_user_is_refused_with_a_clear_error(): void
    {
        // Switch to a user whose role holds manage-notices but who has no contact.
        $contactless = User::create(['username' => 'contactless-issuer', 'password' => 'secret-password', 'active' => true]);
        $contactless->assignRole($this->hrRole());
        $this->actingAs($contactless);

        $member = $this->makeMember('Jane Doe');

        $response = $this->postAjax('r/notices/create', $this->issuePayload($member));

        $response->assertStatus(422);
        $this->assertSame(trans('ruby::notices.no_author'), $response->json('errors.contact_id.0'));
        $this->assertSame(0, Notice::count());
    }

    public function test_edit_changes_only_recipient_type_and_content(): void
    {
        $notice = Notice::create([
            'author_id' => $this->manager->id,
            'contact_id' => ($original = $this->makeMember('Original Member'))->id,
            'type' => 'notice',
            'content' => 'Original content.',
            'created_at' => '2026-11-01 08:00:00',
        ]);
        $originalManager = $this->manager;
        $issuedAt = $notice->fresh()->created_at->format('Y-m-d H:i:s');

        // A different manager performs the correction.
        $this->actingAsManager('correcting-manager');
        $replacement = $this->makeMember('Replacement Member');

        $this->postAjax('r/notices/update', $this->issuePayload($replacement, [
            'id' => $notice->id,
            'type' => 'termination',
            'content' => 'Corrected content.',
        ]))->assertOk()->assertJsonPath('message', trans('ruby::notices.updated'));

        $notice = $notice->fresh();
        $this->assertSame($originalManager->id, $notice->author_id, 'the original author is preserved');
        $this->assertSame($issuedAt, $notice->created_at->format('Y-m-d H:i:s'), 'the original issue date is preserved');
        $this->assertSame($replacement->id, $notice->contact_id);
        $this->assertSame('termination', $notice->type);
        $this->assertSame('Corrected content.', $notice->content);
    }

    public function test_delete_permanently_removes_the_record(): void
    {
        $notice = Notice::create($this->issuePayload($this->makeMember('Doomed Member')) + ['author_id' => $this->manager->id]);

        $this->postAjax('r/notices/delete', ['id' => $notice->id])->assertOk()->assertJsonPath('message', trans('ruby::notices.deleted'));

        $this->assertSame(0, Notice::count());
    }

    public function test_write_routes_are_forbidden_without_the_permission(): void
    {
        $role = Role::findOrCreate('team-lead');
        $role->givePermissionTo(\Spatie\Permission\Models\Permission::findOrCreate('ruby'));
        $viewer = User::create(['username' => 'team-lead-viewer', 'password' => 'secret-password', 'active' => true]);
        $viewer->assignRole($role);
        $this->actingAs($viewer);

        $member = $this->makeMember('Jane Doe');

        $this->postAjax('r/notices/create', $this->issuePayload($member))->assertForbidden();
        $this->postAjax('r/notices/update', $this->issuePayload($member, ['id' => 1]))->assertForbidden();
        $this->postAjax('r/notices/delete', ['id' => 1])->assertForbidden();
    }

    public function test_validation_errors_render_in_the_active_language(): void
    {
        session(['locale' => 'ar']);

        $response = $this->postAjax('r/notices/create', $this->issuePayload($this->makeMember('Jane Doe'), [
            'contact_id' => $this->manager->id,
            'content' => '',
        ]));

        $response->assertStatus(422);
        $this->assertSame(trans('ruby::notices.validation_content'), $response->json('errors.content.0'));
    }

    public function test_inactive_recipient_is_rejected_on_create_but_unchanged_on_edit(): void
    {
        $deactivated = $this->makeMember('Deactivated Member');
        $notice = Notice::create($this->issuePayload($deactivated) + ['author_id' => $this->manager->id]);
        $deactivated->delete();

        // A new selection of the deactivated member is refused.
        $this->postAjax('r/notices/create', $this->issuePayload($deactivated))
            ->assertStatus(422)
            ->assertJsonPath('errors.contact_id.0', trans('ruby::notices.validation_contact_inactive'));

        // Keeping the existing (deactivated) recipient valid on edit.
        $this->postAjax('r/notices/update', $this->issuePayload($deactivated, ['id' => $notice->id, 'content' => 'Still concerns them.']))
            ->assertOk();
    }

    public function test_member_with_notice_as_recipient_is_never_permanently_removed(): void
    {
        $member = $this->makeMember('Anchored Member');
        Notice::create($this->issuePayload($member) + ['author_id' => $this->manager->id]);

        $response = $this->postAjax('r/contacts/delete', ['id' => $member->id]);

        $response->assertOk()->assertJsonPath('message', trans('ruby::contacts.deactivated'));
        $this->assertTrue($member->fresh()->trashed(), 'deactivated, not destroyed');
        $this->assertSame(1, Notice::count(), 'the record trail is retained');
    }

    public function test_member_with_notice_as_author_is_never_permanently_removed(): void
    {
        $member = $this->makeMember('Authoring Member');
        Notice::create([
            'author_id' => $member->id,
            'contact_id' => $this->makeMember('Concerned Member')->id,
            'type' => 'notice',
            'content' => 'Issued by the member.',
        ]);

        $this->postAjax('r/contacts/delete', ['id' => $member->id])
            ->assertOk()->assertJsonPath('message', trans('ruby::contacts.deactivated'));
        $this->assertTrue($member->fresh()->trashed());
    }

    public function test_history_free_member_is_permanently_removed(): void
    {
        $member = $this->makeMember('History Free Member');

        $this->postAjax('r/contacts/delete', ['id' => $member->id])
            ->assertOk()->assertJsonPath('message', trans('ruby::contacts.deleted'));

        $this->assertNull(Contact::withTrashed()->find($member->id));
    }
}
