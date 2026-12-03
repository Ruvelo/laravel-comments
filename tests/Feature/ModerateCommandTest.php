<?php

declare(strict_types=1);

namespace Ruvelo\Comments\Tests\Feature;

use Ruvelo\Comments\Models\Comment;
use Ruvelo\Comments\Tests\TestCase;

class ModerateCommandTest extends TestCase
{
    public function test_it_lists_what_is_waiting(): void
    {
        $this->artisan('comments:moderate')->expectsOutputToContain('Nothing is waiting for approval.')->assertSuccessful();

        config(['comments.require_approval' => true]);
        $post = $this->newPost(attributes: ['title' => 'Release notes']);
        $waiting = $this->comment($post, $this->user(), 'Please approve me');

        $this->artisan('comments:moderate')
            ->expectsTable(['ID', 'Author', 'On', 'Posted', 'Status', 'Comment'], [
                [$waiting->id, 'Ada Lovelace', 'Release notes', '0 seconds ago', 'pending', 'Please approve me'],
            ])
            ->expectsOutputToContain('Approve with --approve=ID')
            ->assertSuccessful();
    }

    public function test_it_lists_spam_with_the_reason(): void
    {
        $spam = Comment::factory()->on($this->newPost())->by($this->user())->body('Cheap pills')->spam('Akismet')->create();

        // One table row holds both: Laravel 12 matches each expected string
        // against a different line, so check the row as a whole.
        $this->artisan('comments:moderate', ['--status' => 'spam'])
            ->expectsTable(['ID', 'Author', 'On', 'Posted', 'Why', 'Comment'], [
                [$spam->id, 'Ada Lovelace', 'Release notes', '0 seconds ago', 'Akismet', 'Cheap pills'],
            ])
            ->assertSuccessful();

        $this->artisan('comments:moderate', ['--status' => 'nonsense'])->assertExitCode(2);
        $this->assertTrue($spam->fresh()->isSpam());
    }

    public function test_it_approves_marks_spam_and_rejects(): void
    {
        config(['comments.require_approval' => true]);
        $post = $this->newPost();
        $a = $this->comment($post, $this->user(), 'One');
        $b = $this->comment($post, $this->user('Bob Stone'), 'Two');
        $c = $this->comment($post, $this->user('Cy Mori'), 'Three');
        $d = $this->comment($post, $this->user('Dee Hart'), 'Four');

        $this->artisan('comments:moderate', ['--approve' => [$a->id.','.$b->id], '--spam' => [$c->id], '--reject' => [$d->id]])
            ->expectsOutputToContain("Approved comment {$a->id}.")
            ->expectsOutputToContain("Approved comment {$b->id}.")
            ->expectsOutputToContain("Marked comment {$c->id} as spam.")
            ->expectsOutputToContain("Rejected comment {$d->id}.")
            ->assertSuccessful();

        $this->assertTrue($a->fresh()->isApproved());
        $this->assertTrue($b->fresh()->isApproved());
        $this->assertTrue($c->fresh()->isSpam());
        $this->assertSame('Marked from the console', $c->fresh()->status_reason);
        $this->assertTrue($d->fresh()->trashed());

        $this->artisan('comments:moderate', ['--approve' => ['999']])
            ->expectsOutputToContain('Comment 999 doesn’t exist')
            ->assertFailed();
    }
}
