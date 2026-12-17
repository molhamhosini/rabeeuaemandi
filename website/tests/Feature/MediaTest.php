<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class MediaTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private function owner(): User
    {
        return User::where('is_admin', true)->first();
    }

    public function test_owner_changes_the_video_and_sets_an_announcement(): void
    {
        $this->getJson('/api/v1/config')->assertJsonPath('hero_custom', false)->assertJsonPath('promo', null);
        $this->actingAs($this->owner())->get('/admin/media')->assertOk()->assertSee('الإعلان والفيديو');

        $this->put('/admin/media', [
            'video' => UploadedFile::fake()->create('new.mp4', 2000, 'video/mp4'),
            'promo_on' => 1, 'promo_image' => UploadedFile::fake()->image('offer.jpg', 800, 1000),
            'title_ar' => 'عرض الجمعة', 'text_ar' => 'خصم على الذبائح',
        ])->assertRedirect();

        $c = $this->getJson('/api/v1/config')->json();
        $this->assertTrue($c['hero_custom']);
        $this->assertStringContainsString('/uploads/video-', $c['hero_video']);
        $this->assertStringContainsString('/uploads/promo-', $c['promo']['image']);
        $this->assertSame('عرض الجمعة', $c['promo']['title']['ar']);
        $this->get('/')->assertSee('/uploads/video-', false);
        $id = $c['promo']['id'];
        $this->assertGreaterThan(0, $id);

        // saving again without changes keeps the same announcement (customers are not shown it twice)
        $this->put('/admin/media', ['promo_on' => 1, 'title_ar' => 'عرض الجمعة', 'text_ar' => 'خصم على الذبائح']);
        $this->assertSame($id, $this->getJson('/api/v1/config')->json('promo.id'));

        // switched off, and back to the original video
        $this->put('/admin/media', ['video_default' => 1]);
        $this->getJson('/api/v1/config')->assertJsonPath('promo', null)->assertJsonPath('hero_custom', false);
        foreach (glob(public_path('uploads/{video,promo}-*'), GLOB_BRACE) as $f) @unlink($f);
    }

    public function test_branch_account_cannot_open_it(): void
    {
        $b = User::create(['name' => 'B', 'email' => 'b@x.test', 'password' => bcrypt('x-123456'), 'is_admin' => true, 'branch_id' => \App\Models\Branch::first()->id]);
        $this->actingAs($b)->get('/admin/media')->assertRedirect()->assertSessionHasErrors();
    }
}
