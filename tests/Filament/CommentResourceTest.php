<?php

declare(strict_types=1);

namespace Ruvelo\Comments\Tests\Filament;

use BladeUI\Heroicons\BladeHeroiconsServiceProvider;
use BladeUI\Icons\BladeIconsServiceProvider;
use Filament\Actions\ActionsServiceProvider;
use Filament\Facades\Filament;
use Filament\FilamentServiceProvider;
use Filament\Forms\FormsServiceProvider;
use Filament\Infolists\InfolistsServiceProvider;
use Filament\Notifications\NotificationsServiceProvider;
use Filament\Schemas\SchemasServiceProvider;
use Filament\Support\SupportServiceProvider;
use Filament\Tables\TablesServiceProvider;
use Filament\Widgets\WidgetsServiceProvider;
use Livewire\Livewire;
use Livewire\LivewireServiceProvider;
use Ruvelo\Comments\Comments;
use Ruvelo\Comments\Filament\Resources\CommentResource;
use Ruvelo\Comments\Filament\Resources\CommentResource\Pages\ListComments;
use Ruvelo\Comments\Models\Comment;
use Ruvelo\Comments\Tests\TestCase;

/**
 * Runs only where filament/filament is installed (the `filament` CI job);
 * the package itself only suggests it.
 */
class CommentResourceTest extends TestCase
{
    protected function setUp(): void
    {
        if (! class_exists(FilamentServiceProvider::class)) {
            $this->markTestSkipped('filament/filament is not installed.');
        }

        parent::setUp();

        $this->moderators('Mod');
        $this->actingAs($this->user('Mod'));
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    protected function getPackageProviders($app): array
    {
        return [
            ...parent::getPackageProviders($app),
            BladeIconsServiceProvider::class,
            BladeHeroiconsServiceProvider::class,
            LivewireServiceProvider::class,
            SupportServiceProvider::class,
            ActionsServiceProvider::class,
            FormsServiceProvider::class,
            InfolistsServiceProvider::class,
            NotificationsServiceProvider::class,
            SchemasServiceProvider::class,
            TablesServiceProvider::class,
            WidgetsServiceProvider::class,
            FilamentServiceProvider::class,
            AdminPanelProvider::class,
        ];
    }

    public function test_the_page_lists_the_queue_by_tab(): void
    {
        config(['comments.require_approval' => true]);
        $post = $this->newPost(attributes: ['title' => 'Release notes']);
        $waiting = $this->comment($post, $this->user(), 'Please approve me');
        $spam = Comment::factory()->on($post)->by($this->user('Bob Stone'))->body('Cheap pills')->spam('Akismet')->create();
        $published = Comments::approve($this->comment($post, $this->user('Cy Mori'), 'Published'));

        $this->get(CommentResource::getUrl('index'))->assertOk()->assertSee('Comments')->assertSee('Community');

        Livewire::test(ListComments::class)
            ->assertCanSeeTableRecords([$waiting])
            ->assertCanNotSeeTableRecords([$spam, $published])
            ->set('activeTab', 'spam')
            ->assertCanSeeTableRecords([$spam])
            ->assertSee('Akismet')
            ->set('activeTab', 'approved')
            ->assertCanSeeTableRecords([$published]);

        $this->assertSame('2', CommentResource::getNavigationBadge());
    }

    public function test_moderators_approve_mark_spam_and_reject(): void
    {
        config(['comments.require_approval' => true]);
        $post = $this->newPost();
        $a = $this->comment($post, $this->user(), 'One');
        $b = $this->comment($post, $this->user('Bob Stone'), 'Two');
        $c = $this->comment($post, $this->user('Cy Mori'), 'Three');

        Livewire::test(ListComments::class)
            ->callTableAction('approve', $a)
            ->callTableAction('spam', $b)
            ->callTableAction('reject', $c);

        $this->assertTrue($a->fresh()->isApproved());
        $this->assertTrue($b->fresh()->isSpam());
        $this->assertTrue($c->fresh()->trashed());

        Livewire::test(ListComments::class)
            ->set('activeTab', 'deleted')
            ->assertCanSeeTableRecords([$c]);
    }

    public function test_bulk_actions(): void
    {
        config(['comments.require_approval' => true]);
        $post = $this->newPost();
        $a = $this->comment($post, $this->user(), 'One');
        $b = $this->comment($post, $this->user('Bob Stone'), 'Two');

        Livewire::test(ListComments::class)->callTableBulkAction('approve', [$a, $b]);

        $this->assertTrue($a->fresh()->isApproved());
        $this->assertTrue($b->fresh()->isApproved());
    }

    public function test_only_moderators_get_in(): void
    {
        $this->actingAs($this->user('Bob Stone'));

        $this->assertFalse(CommentResource::canAccess());
        $this->get(CommentResource::getUrl('index'))->assertForbidden();
    }
}
