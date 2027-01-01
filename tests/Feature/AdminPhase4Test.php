<?php

namespace Tests\Feature;

use App\Models\BlogCategory;
use App\Models\BlogPost;
use App\Models\Faq;
use App\Models\GalleryItem;
use App\Models\Media;
use App\Models\Page;
use App\Models\Service;
use App\Models\Testimonial;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdminPhase4Test extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->admin = User::query()->where('email', 'admin@diamondsteamcarwash.com')->firstOrFail();
    }

    public function test_pages_search_toggle_duplicate_and_core_protection(): void
    {
        $core = Page::query()->where('slug', 'about-us')->firstOrFail();
        $this->actingAs($this->admin)->delete(route('admin.pages.destroy', $core))->assertSessionHasErrors('page');
        $this->assertDatabaseHas('pages', ['id' => $core->id]);
        $this->actingAs($this->admin)->patch(route('admin.pages.toggle', $core))->assertSessionHasErrors('page');
        $this->assertTrue($core->fresh()->is_active);
        // Slug change attempt on core page is ignored, SEO title reflects on frontend.
        $this->actingAs($this->admin)->put(route('admin.pages.update', $core), [
            'title' => $core->title, 'slug' => 'hacked-slug', 'content' => '<p>About us text</p>',
            'meta_title' => 'About Phase Four', 'is_active' => 0,
        ])->assertRedirect(route('admin.pages.index'));
        $core->refresh();
        $this->assertSame('about-us', $core->slug);
        $this->assertTrue($core->is_active);
        $this->get('/about-us')->assertOk()->assertSee('About Phase Four')->assertSee('About us text');

        $page = Page::create(['title' => 'Phase Four Page', 'slug' => 'phase-four', 'content' => '<p>Hi</p>', 'is_active' => true]);
        $this->actingAs($this->admin)->get(route('admin.pages.index', ['q' => 'Phase Four']))->assertOk()->assertSee('Phase Four Page');
        $this->actingAs($this->admin)->post(route('admin.pages.duplicate', $page))->assertRedirect();
        $this->assertDatabaseHas('pages', ['title' => 'Phase Four Page (Copy)', 'is_active' => false]);
        $this->actingAs($this->admin)->patch(route('admin.pages.toggle', $page))->assertRedirect();
        $this->assertFalse($page->fresh()->is_active);
    }

    public function test_blog_scheduled_featured_publish_duplicate_and_frontend(): void
    {
        $scheduled = BlogPost::create([
            'title' => 'Scheduled Phase Four', 'slug' => 'scheduled-p4', 'content' => '<p>x</p>', 'excerpt' => 'x',
            'status' => 'published', 'published_at' => now()->addDays(2), 'user_id' => $this->admin->id,
        ]);
        $this->get('/blog/scheduled-p4')->assertNotFound();
        $this->actingAs($this->admin)->get(route('admin.blog-posts.index', ['status' => 'scheduled']))
            ->assertOk()->assertSee('Scheduled Phase Four')->assertSee('Scheduled');

        $featured = BlogPost::create([
            'title' => 'Featured Phase Four', 'slug' => 'featured-p4', 'content' => '<p>y</p>', 'excerpt' => 'y',
            'status' => 'published', 'published_at' => now()->subDays(5), 'is_featured' => true,
            'meta_title' => 'Featured SEO P4', 'user_id' => $this->admin->id,
        ]);
        // Featured (older) post leads the blog page over newer posts.
        $html = $this->get('/blog')->assertOk()->getContent();
        $this->assertLessThan(strpos($html, 'Scheduled') ?: PHP_INT_MAX, strpos($html, 'Featured Phase Four'));
        $this->get('/blog/featured-p4')->assertOk()->assertSee('Featured SEO P4');

        // Unpublish hides, publish restores, duplicate is draft.
        $this->actingAs($this->admin)->patch(route('admin.blog-posts.toggle', $featured), ['action' => 'unpublish'])->assertRedirect();
        $this->get('/blog/featured-p4')->assertNotFound();
        $this->actingAs($this->admin)->patch(route('admin.blog-posts.toggle', $featured), ['action' => 'publish'])->assertRedirect();
        $this->get('/blog/featured-p4')->assertOk();
        $this->actingAs($this->admin)->post(route('admin.blog-posts.duplicate', $featured))->assertRedirect();
        $this->assertDatabaseHas('blog_posts', ['title' => 'Featured Phase Four (Copy)', 'status' => 'draft', 'is_featured' => false]);

        // Category rename keeps slug, reflects in admin.
        $category = BlogCategory::create(['name' => 'Old Cat P4', 'slug' => 'old-cat-p4']);
        $this->actingAs($this->admin)->put(route('admin.blog-categories.update', $category), ['name' => 'New Cat P4'])->assertRedirect();
        $this->assertSame('old-cat-p4', $category->fresh()->slug);
        $this->assertSame('New Cat P4', $category->fresh()->name);
    }

    public function test_gallery_testimonial_faq_admin_changes_reflect_on_frontend(): void
    {
        $item = GalleryItem::create([
            'title' => 'Gallery Phase Four', 'category' => 'Detailing', 'service' => 'Detailing',
            'after_image' => 'gallery/2027/01/p4.webp', 'image_alt' => 'Shiny car phase four',
            'is_active' => true, 'is_featured' => true, 'display_order' => 0,
        ]);
        $this->get('/gallery')->assertOk()->assertSee('Gallery Phase Four')->assertSee('Shiny car phase four');
        $this->actingAs($this->admin)->patch(route('admin.gallery-items.toggle', $item), ['field' => 'is_active'])->assertRedirect();
        $this->get('/gallery')->assertOk()->assertDontSee('Gallery Phase Four');
        $this->actingAs($this->admin)->post(route('admin.gallery-items.duplicate', $item))->assertRedirect();
        $this->assertDatabaseHas('gallery_items', ['title' => 'Gallery Phase Four (Copy)', 'is_active' => false]);

        $review = Testimonial::create([
            'name' => 'Reviewer Phase Four', 'review' => 'Great wash phase four', 'rating' => 5,
            'is_active' => true, 'is_featured' => true, 'display_order' => 0,
        ]);
        $this->get('/')->assertOk()->assertSee('Reviewer Phase Four');
        $this->actingAs($this->admin)->patch(route('admin.testimonials.toggle', $review), ['field' => 'is_active'])->assertRedirect();
        $this->get('/')->assertOk()->assertDontSee('Reviewer Phase Four');

        $faq = Faq::create(['question' => 'Phase four question?', 'answer' => 'Phase four answer', 'category' => 'Booking', 'display_order' => 0, 'is_active' => true]);
        $this->get('/faq')->assertOk()->assertSee('Phase four question?');
        $this->actingAs($this->admin)->get(route('admin.faqs.index', ['q' => 'Phase four']))->assertOk()->assertSee('Phase four question?');
        $this->actingAs($this->admin)->patch(route('admin.faqs.toggle', $faq))->assertRedirect();
        $this->get('/faq')->assertOk()->assertDontSee('Phase four question?');
    }

    public function test_media_search_original_name_and_in_use_delete_protection(): void
    {
        Storage::fake('public');
        $used = Media::create([
            'user_id' => $this->admin->id, 'disk' => 'public', 'path' => 'media/2027/01/used-p4.webp',
            'filename' => 'used-p4.webp', 'original_name' => 'My Car Photo.jpg', 'mime_type' => 'image/webp',
            'size' => 2048, 'alt' => 'red car', 'folder' => 'media',
        ]);
        Service::query()->firstOrFail()->update(['image' => $used->path]);
        $this->actingAs($this->admin)->get(route('admin.media.index', ['q' => 'My Car']))
            ->assertOk()->assertSee('My Car Photo.jpg')->assertSee('In use');
        $this->actingAs($this->admin)->delete(route('admin.media.destroy', $used))->assertSessionHasErrors('media');
        $this->assertDatabaseHas('media', ['id' => $used->id]);

        $free = Media::create([
            'user_id' => $this->admin->id, 'disk' => 'public', 'path' => 'media/2027/01/free-p4.webp',
            'filename' => 'free-p4.webp', 'original_name' => 'Free Photo.jpg', 'mime_type' => 'image/webp',
            'size' => 1024, 'folder' => 'media',
        ]);
        Storage::disk('public')->put($free->path, 'x');
        $this->actingAs($this->admin)->delete(route('admin.media.destroy', $free))->assertRedirect(route('admin.media.index'));
        $this->assertDatabaseMissing('media', ['id' => $free->id]);
    }

    public function test_gallery_upload_is_optimized_to_webp(): void
    {
        Storage::fake('public');
        $image = imagecreatetruecolor(2000, 1200);
        ob_start();
        imagejpeg($image, null, 95);
        $bytes = ob_get_clean();
        imagedestroy($image);
        $file = UploadedFile::fake()->createWithContent('big-photo.jpg', $bytes);

        $this->actingAs($this->admin)->post(route('admin.gallery-items.store'), [
            'title' => 'Upload Phase Four', 'category' => 'Wash', 'after_image' => $file,
            'image_alt' => 'Uploaded shiny car', 'is_active' => 1,
        ])->assertRedirect(route('admin.gallery-items.index'));

        $item = GalleryItem::query()->where('title', 'Upload Phase Four')->firstOrFail();
        $this->assertStringEndsWith('.webp', $item->after_image);
        $this->get('/gallery')->assertOk()->assertSee('Uploaded shiny car');
    }
}
