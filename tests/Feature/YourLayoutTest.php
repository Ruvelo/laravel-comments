<?php

declare(strict_types=1);

namespace Ruvelo\Comments\Tests\Feature;

use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Vite;
use Illuminate\View\ViewException;
use Ruvelo\Comments\Tests\TestCase;

final class YourLayoutTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $app['view']->addLocation(__DIR__.'/../Fixtures/views');
    }

    protected function setUp(): void
    {
        parent::setUp();

        config(['comments.require_approval' => true]);
        $this->moderators('Mod');
        $this->comment($this->newPost(), $this->user(), 'Please **approve** me');
    }

    public function test_without_a_layout_the_page_stands_on_its_own(): void
    {
        $this->actingAs($this->user('Mod'))->get('/comments/moderation')->assertOk()
            ->assertSee('<body class="ruvelo-comments">', false)
            ->assertSee('<main class="comments-shell">', false)
            ->assertSee('prefers-color-scheme', false)
            ->assertSee('<strong>approve</strong>', false)
            ->assertDontSee('ruvelo-comments--embedded');
    }

    public function test_inside_your_layout_between_your_header_and_footer(): void
    {
        config(['comments.layout.view' => 'site']);

        $html = $this->actingAs($this->user('Mod'))->get('/comments/moderation')->assertOk()
            ->assertSeeInOrder(["The site's header", 'ruvelo-comments--embedded', 'comments-bar', '<strong>approve</strong>', "The site's footer"], false)
            ->assertSee('<title>Moderation · Site</title>', false)
            ->assertSee('var(--ruvelo-accent', false)
            ->assertDontSee('<main', false)
            ->getContent();

        // It leaves your page alone: no colour scheme, no OS dark mode.
        $this->assertStringNotContainsString('color-scheme', $html);
        $this->assertStringNotContainsString('prefers-color-scheme', $html);
        $this->assertSame(1, substr_count($html, '<strong>approve</strong>'));
    }

    public function test_styles_go_in_your_head_section_when_you_name_one(): void
    {
        config(['comments.layout.view' => 'site', 'comments.layout.head_section' => 'head']);

        $this->actingAs($this->user('Mod'))->get('/comments/moderation')->assertOk()
            ->assertSeeInOrder(['<head>', '<style', '</head>', "The site's header", 'ruvelo-comments--embedded'], false);
    }

    public function test_a_layout_named_the_old_way_still_works(): void
    {
        config(['comments.layout' => 'site', 'comments.layout_section' => 'content']);

        $this->actingAs($this->user('Mod'))->get('/comments/moderation')->assertOk()
            ->assertSeeInOrder(["The site's header", 'ruvelo-comments--embedded', '<strong>approve</strong>', "The site's footer"], false);
    }

    public function test_a_moderation_view_published_before_still_works(): void
    {
        $dir = resource_path('views/vendor/comments');
        @mkdir($dir, 0777, true);
        file_put_contents($dir.'/moderation.blade.php', "@extends(config('comments.layout') ?? 'comments::layout')\n@section(config('comments.layout_section', 'content'))<p>Old published queue</p>@endsection\n");
        $this->app['view']->prependNamespace('comments', $dir); // as loadViewsFrom does when the folder exists at boot

        try {
            $this->actingAs($this->user('Mod'))->get('/comments/moderation')->assertOk()->assertSee('Old published queue');

            config(['comments.layout' => ['view' => 'site', 'section' => 'content', 'head_section' => null]]);
            $this->get('/comments/moderation')->assertOk()->assertSeeInOrder(["The site's header", 'Old published queue', "The site's footer"]);
        } finally {
            @unlink($dir.'/moderation.blade.php');
        }
    }

    public function test_the_shared_ruvelo_settings_work_and_comments_ones_win(): void
    {
        $this->assertSame('content', config('comments.layout.section'));

        putenv('RUVELO_LAYOUT=site');
        putenv('COMMENTS_SECTION=main');
        try {
            $config = require __DIR__.'/../../config/comments.php';
        } finally {
            putenv('RUVELO_LAYOUT');
            putenv('COMMENTS_SECTION');
        }

        $this->assertSame(['view' => 'site', 'section' => 'main', 'head_section' => null], $config['layout']);
    }

    public function test_a_broken_layout_still_opens_the_queue(): void
    {
        Exceptions::fake();
        config(['comments.layout.view' => 'broken']);

        $this->actingAs($this->user('Mod'))->get('/comments/moderation')->assertOk()
            ->assertSee('<body class="ruvelo-comments">', false)
            ->assertSee('<strong>approve</strong>', false);

        Exceptions::assertReported(ViewException::class);
    }

    public function test_the_style_tags_carry_the_csp_nonce_inside_your_layout(): void
    {
        config(['comments.layout.view' => 'site']);
        Vite::useCspNonce('n0nce');

        $html = (string) $this->actingAs($this->user('Mod'))->get('/comments/moderation')->assertOk()->getContent();

        $this->assertSame(substr_count($html, '<style'), substr_count($html, 'nonce="n0nce"'));
        $this->assertSame(3, substr_count($html, 'nonce="n0nce"'));
    }
}
