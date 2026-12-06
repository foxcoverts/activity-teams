<?php

namespace Tests\Feature\Teams;

use App\Filament\Teams\Resources\Documents\DocumentResource;
use App\Filament\Teams\Resources\Documents\Pages\CreateDocument;
use App\Filament\Teams\Resources\Documents\Pages\EditDocument;
use App\Filament\Teams\Resources\Documents\Pages\ListDocuments;
use App\Filament\Teams\Resources\Documents\Pages\ViewDocument;
use App\Models\Document;
use App\Models\Team;
use App\Models\User;
use Filament\Actions\DeleteAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class DocumentResourceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Filament::setCurrentPanel('teams');
    }

    public function test_guests_are_redirected_from_documents(): void
    {
        $team = Team::factory()->create();

        $this->get(DocumentResource::getUrl('index', panel: 'teams', tenant: $team))
            ->assertRedirect(route('filament.member.auth.login'));
    }

    public function test_a_suspended_member_cannot_open_team_documents(): void
    {
        $member = User::factory()->teamMember()->suspended()->create();
        $team = $member->teams()->first();

        Document::factory()->forTeam($team)->create();

        $this->actingAs($member);

        $this->get(DocumentResource::getUrl('index', tenant: $team))->assertForbidden();
    }

    public function test_documents_are_scoped_to_the_active_team(): void
    {
        $climbing = Team::factory()->create(['name' => 'Climbing']);
        $archery = Team::factory()->create(['name' => 'Archery']);

        $climbingDocument = Document::factory()->forTeam($climbing)->create(['title' => 'Climbing rules']);
        $archeryDocument = Document::factory()->forTeam($archery)->create(['title' => 'Archery rules']);

        $this->actingAs(User::factory()->teamMember($climbing)->create());

        $this->get(DocumentResource::getUrl('index', tenant: $climbing))
            ->assertOk()
            ->assertSee('Climbing rules')
            ->assertDontSee('Archery rules');

        $this->get(DocumentResource::getUrl('view', ['record' => $climbingDocument], tenant: $climbing))->assertSuccessful();
        $this->get(DocumentResource::getUrl('view', ['record' => $archeryDocument], tenant: $climbing))->assertNotFound();
    }

    public function test_documents_show_notes_and_can_be_downloaded_without_naming_the_uploader(): void
    {
        $climbing = Team::factory()->create(['name' => 'Climbing']);
        $manager = User::factory()->teamManager($climbing)->create(['name' => 'Zelda Uploader']);
        $document = Document::factory()->forTeam($climbing)->create([
            'title' => 'Wall procedure',
            'notes' => 'Keep **this** with the kit.',
            'uploader_id' => $manager->getKey(),
        ]);

        $this->actingAs(User::factory()->teamMember($climbing)->create());

        Livewire::test(ListDocuments::class)
            ->assertSuccessful()
            ->assertSeeText('Wall procedure')
            ->assertSeeHtml('<strong>this</strong>')
            ->assertDontSeeText('**this**')
            ->assertDontSeeText('Zelda Uploader');

        Livewire::test(ViewDocument::class, ['record' => $document->getKey()])
            ->assertSuccessful()
            ->assertSeeHtml('<strong>this</strong>')
            ->assertDontSeeText('**this**')
            ->assertDontSeeText('Zelda Uploader')
            ->callAction('download')
            ->assertSuccessful();
    }

    public function test_create_and_edit_actions_link_to_document_pages(): void
    {
        $manager = User::factory()->teamManager()->create();
        $team = $manager->managedTeams()->firstOrFail();
        $document = Document::factory()->forTeam($team)->create();

        $this->actingAs($manager);

        Livewire::test(ListDocuments::class)
            ->assertActionHasUrl(
                'create',
                DocumentResource::getUrl('create', panel: 'teams', tenant: $team),
            );

        Livewire::test(ViewDocument::class, ['record' => $document->getRouteKey()])
            ->assertActionHasUrl(
                'edit',
                DocumentResource::getUrl('edit', ['record' => $document], panel: 'teams', tenant: $team),
            );
    }

    public function test_managers_can_create_a_pdf_document_for_their_team(): void
    {
        $manager = User::factory()->teamManager()->create();
        $team = $manager->managedTeams()->first();

        $this->actingAs($manager);

        Livewire::test(CreateDocument::class)
            ->fillForm([
                'title' => 'Risk assessment',
                'notes' => 'Keep this with the kit.',
                'file_path' => UploadedFile::fake()->create('risk-assessment.pdf', 120, 'application/pdf'),
            ])
            ->call('create')
            ->assertHasNoFormErrors()
            ->assertNotified();

        $document = Document::query()->where('title', 'Risk assessment')->first();

        $this->assertNotNull($document);
        $this->assertSame($team->getKey(), $document->team_id);
        $this->assertSame($manager->getKey(), $document->uploader_id);
        $this->assertSame('risk-assessment.pdf', $document->file_name);
        $this->assertSame('Keep this with the kit.', $document->notes);
        Storage::disk('local')->assertExists($document->file_path);
        $this->assertNotNull($document->file_size);
    }

    public function test_choosing_a_file_fills_sanitised_filename_and_title(): void
    {
        $manager = User::factory()->teamManager()->create();
        $team = $manager->managedTeams()->first();

        $this->actingAs($manager);

        Livewire::test(CreateDocument::class)
            ->fillForm([
                'file_path' => UploadedFile::fake()->create('Risk (2024).pdf', 120, 'application/pdf'),
            ])
            ->assertSchemaStateSet([
                'file_name' => 'Risk 2024.pdf',
                'title' => 'Risk (2024)',
            ]);
    }

    public function test_managers_can_edit_the_download_filename(): void
    {
        $manager = User::factory()->teamManager()->create();
        $team = $manager->managedTeams()->first();
        $document = Document::factory()->forTeam($team)->create([
            'file_name' => 'document.pdf',
        ]);

        $this->actingAs($manager);

        Livewire::test(EditDocument::class, ['record' => $document->getKey()])
            ->fillForm([
                'file_name' => 'wall procedure.pdf',
            ])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertRedirect(DocumentResource::getUrl('view', ['record' => $document], tenant: $team));

        $this->assertSame('wall procedure.pdf', $document->fresh()->file_name);

        Livewire::test(EditDocument::class, ['record' => $document->getKey()])
            ->fillForm([
                'file_name' => 'bad/name.pdf',
            ])
            ->call('save')
            ->assertHasFormErrors(['file_name']);
    }

    public function test_managers_can_edit_notes_and_replacing_the_file_removes_the_old_one(): void
    {
        $manager = User::factory()->teamManager()->create();
        $team = $manager->managedTeams()->first();
        $document = Document::factory()->forTeam($team)->create([
            'uploader_id' => $manager->getKey(),
            'notes' => 'Original notes',
        ]);
        $oldPath = $document->file_path;

        $this->actingAs($manager);

        Livewire::test(EditDocument::class, ['record' => $document->getKey()])
            ->fillForm([
                'title' => $document->title,
                'notes' => 'Updated notes',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('Updated notes', $document->fresh()->notes);
        $this->assertSame($oldPath, $document->fresh()->file_path);

        $newPath = 'documents/'.$team->getKey().'/replacement.pdf';
        Storage::disk('local')->put($newPath, '%PDF-1.4 replacement');

        $document->update([
            'file_path' => $newPath,
            'file_name' => 'updated.pdf',
        ]);

        Storage::disk('local')->assertMissing($oldPath);
        Storage::disk('local')->assertExists($newPath);
        $this->assertSame('updated.pdf', $document->fresh()->file_name);
    }

    public function test_managers_can_soft_delete_restore_and_force_delete_a_document(): void
    {
        $manager = User::factory()->teamManager()->create();
        $team = $manager->managedTeams()->first();
        $document = Document::factory()->forTeam($team)->create();
        $path = $document->file_path;

        $this->actingAs($manager);

        Livewire::test(EditDocument::class, ['record' => $document->getKey()])
            ->callAction(DeleteAction::class);

        $this->assertSoftDeleted($document);
        Storage::disk('local')->assertExists($path);

        Livewire::test(EditDocument::class, ['record' => $document->getKey()])
            ->callAction(RestoreAction::class);

        $this->assertNotSoftDeleted($document);

        Livewire::test(EditDocument::class, ['record' => $document->getKey()])
            ->callAction(DeleteAction::class)
            ->callAction(ForceDeleteAction::class);

        $this->assertDatabaseMissing('documents', ['id' => $document->getKey()]);
        Storage::disk('local')->assertMissing($path);
    }

    public function test_documents_are_sorted_by_title_by_default(): void
    {
        $manager = User::factory()->teamManager()->create();
        $team = $manager->managedTeams()->first();
        $zebra = Document::factory()->forTeam($team)->create(['title' => 'Zebra']);
        $alpha = Document::factory()->forTeam($team)->create(['title' => 'Alpha']);
        $middle = Document::factory()->forTeam($team)->create(['title' => 'Middle']);

        $this->actingAs($manager);

        Livewire::test(ListDocuments::class)
            ->assertSuccessful()
            ->assertSeeInOrder(['Alpha', 'Middle', 'Zebra']);
    }

    public function test_documents_table_hides_trashed_rows_by_default(): void
    {
        $manager = User::factory()->teamManager()->create(['name' => 'Zelda Uploader']);
        $team = $manager->managedTeams()->first();

        $this->actingAs($manager);

        $documents = Document::factory()->forTeam($team)->count(3)->sequence(
            ['title' => 'Doc One'],
            ['title' => 'Doc Two'],
            ['title' => 'Doc Three'],
        )->create([
            'uploader_id' => $manager->getKey(),
        ]);
        $trashed = Document::factory()->forTeam($team)->trashed()->count(2)->sequence(
            ['title' => 'Trashed One'],
            ['title' => 'Trashed Two'],
        )->create([
            'uploader_id' => $manager->getKey(),
        ]);

        Livewire::test(ListDocuments::class)
            ->assertSuccessful()
            ->assertSeeText($documents->pluck('title')->all())
            ->assertDontSeeText($trashed->pluck('title')->all());
    }

    public function test_a_system_admin_can_view_documents_but_cannot_create_unless_they_manage_the_team(): void
    {
        $manager = User::factory()->teamManager()->create();
        $team = $manager->managedTeams()->first();
        $admin = User::factory()->systemAdmin()->create();
        $document = Document::factory()->forTeam($team)->create(['title' => 'Admin visible doc']);

        $this->actingAs($admin);

        Livewire::test(ListDocuments::class)
            ->assertSuccessful()
            ->assertSeeText('Admin visible doc');

        $this->get(DocumentResource::getUrl('create'))
            ->assertForbidden();

        Livewire::test(CreateDocument::class)
            ->assertForbidden();
    }

    public function test_pdf_validation_rejects_non_pdf_and_oversize_files(): void
    {
        $manager = User::factory()->teamManager()->create();
        $team = $manager->managedTeams()->first();

        $this->actingAs($manager);

        Livewire::test(CreateDocument::class)
            ->fillForm([
                'title' => 'Notes',
                'file_path' => UploadedFile::fake()->create('notes.txt', 10, 'text/plain'),
            ])
            ->call('create')
            ->assertHasFormErrors(['file_path']);

        Livewire::test(CreateDocument::class)
            ->fillForm([
                'title' => 'Huge',
                'file_path' => UploadedFile::fake()->create('huge.pdf', 10241, 'application/pdf'),
            ])
            ->call('create')
            ->assertHasFormErrors(['file_path']);
    }

    public function test_managers_do_not_see_another_teams_documents(): void
    {
        $manager = User::factory()->teamManager()->create();
        $team = $manager->managedTeams()->first();
        $otherTeam = Team::factory()->create();
        $own = Document::factory()->forTeam($team)->create();
        $other = Document::factory()->forTeam($otherTeam)->create();

        $this->actingAs($manager);

        Livewire::test(ListDocuments::class)
            ->assertSuccessful()
            ->assertSeeText($own->title)
            ->assertDontSeeText($other->title);

        $this->get(DocumentResource::getUrl('edit', ['record' => $other]))
            ->assertNotFound();
    }

    public function test_members_lose_documents_nav_when_the_team_has_none_and_managers_keep_it(): void
    {
        $manager = User::factory()->teamManager()->create();
        $team = $manager->managedTeams()->firstOrFail();
        $member = User::factory()->teamMember($team)->create();

        $this->actingAs($member);
        Filament::setTenant($team);
        $this->assertFalse(DocumentResource::shouldRegisterNavigation());
        $this->assertFalse($team->hasDocumentsForNavigation());

        $this->actingAs($manager);
        Filament::setTenant($team);
        $this->assertTrue(DocumentResource::shouldRegisterNavigation());

        Document::factory()->forTeam($team)->create();
        $team = $team->fresh();

        $this->actingAs($member);
        Filament::setTenant($team);
        $this->assertTrue($team->hasDocumentsForNavigation());
        $this->assertTrue(DocumentResource::shouldRegisterNavigation());
    }
}
