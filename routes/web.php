<?php

use App\Http\Controllers\BlogController;
use App\Http\Controllers\BookingCancellationController;
use App\Http\Controllers\BookingController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\FaqController;
use App\Http\Controllers\GalleryController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\PageController;
use App\Http\Controllers\RazorpayWebhookController;
use App\Http\Controllers\ServiceController;
use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\BlockedDateController;
use App\Http\Controllers\Admin\BlogPostController;
use App\Http\Controllers\Admin\BlogTaxonomyController;
use App\Http\Controllers\Admin\BookingCalendarController;
use App\Http\Controllers\Admin\BookingController as AdminBookingController;
use App\Http\Controllers\Admin\BookingSettingsController;
use App\Http\Controllers\Admin\BusinessSettingsController;
use App\Http\Controllers\Admin\ContactEnquiryController;
use App\Http\Controllers\Admin\CouponController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\EditorUploadController;
use App\Http\Controllers\Admin\FaqController as AdminFaqController;
use App\Http\Controllers\Admin\GalleryItemController;
use App\Http\Controllers\Admin\LocationController;
use App\Http\Controllers\Admin\MediaController;
use App\Http\Controllers\Admin\PageController as AdminPageController;
use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\Admin\SeoController;
use App\Http\Controllers\Admin\ServiceAddonController;
use App\Http\Controllers\Admin\ServiceCategoryController;
use App\Http\Controllers\Admin\ServiceController as AdminServiceController;
use App\Http\Controllers\Admin\ProfileController;
use App\Http\Controllers\Admin\SystemHealthController;
use App\Http\Controllers\Admin\SystemSettingsController;
use App\Http\Controllers\Admin\TestimonialController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\SitemapController;
use App\Http\Middleware\EnsureAdmin;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');

Route::get('/services', [ServiceController::class, 'index'])->name('services.index');
Route::get('/services/{slug}', [ServiceController::class, 'show'])->name('services.show');

Route::get('/blog', [BlogController::class, 'index'])->name('blog.index');
Route::get('/blog/{slug}', [BlogController::class, 'show'])->name('blog.show');

Route::get('/about-us', [PageController::class, 'about'])->name('about');
Route::get('/privacy-policy', [PageController::class, 'privacy'])->name('privacy');
Route::get('/terms-and-conditions', [PageController::class, 'terms'])->name('terms');

Route::get('/contact', [ContactController::class, 'index'])->name('contact.index');
Route::post('/contact', [ContactController::class, 'store'])->name('contact.store')->middleware('throttle:5,1');

Route::get('/book-now', [BookingController::class, 'index'])->name('booking.index');
Route::post('/book-now', [BookingController::class, 'store'])->name('booking.store')->middleware('throttle:10,1');
Route::post('/book-now/coupon', [BookingController::class, 'validateCoupon'])->name('booking.coupon')->middleware('throttle:30,1');
Route::get('/book-now/confirmation/{reference}', [BookingController::class, 'confirmation'])->name('booking.confirmation');
// Customer self-cancellation via signed link (only shown when the admin
// cancellation policy toggle is ON; the controller also enforces it).
Route::get('/book-now/cancel/{reference}', [BookingCancellationController::class, 'show'])
    ->name('booking.cancel')->middleware(['signed', 'throttle:20,1']);
Route::post('/book-now/cancel/{reference}', [BookingCancellationController::class, 'cancel'])
    ->name('booking.cancel.store')->middleware(['signed', 'throttle:10,1']);
Route::post('/book-now/payment/verify', [BookingController::class, 'verifyPayment'])->name('booking.payment.verify')->middleware('throttle:20,1');
Route::get('/api/booking/slots', [BookingController::class, 'slots'])->name('booking.slots')->middleware('throttle:60,1');

// Razorpay server-to-server webhook: authenticated by HMAC signature over
// the raw body, so it is the one CSRF-exempt route.
Route::post('/webhooks/razorpay', RazorpayWebhookController::class)
    ->name('razorpay.webhook')
    ->withoutMiddleware([ValidateCsrfToken::class]);

Route::get('/gallery', [GalleryController::class, 'index'])->name('gallery.index');

Route::get('/faq', [FaqController::class, 'index'])->name('faq.index');

Route::get('/sitemap.xml', [SitemapController::class, 'sitemap'])->name('sitemap');
Route::get('/robots.txt', [SitemapController::class, 'robots'])->name('robots');

Route::prefix('admin')->name('admin.')->group(function () {
    Route::middleware('guest')->group(function () {
        Route::get('login', [LoginController::class, 'create'])->name('login');
        Route::post('login', [LoginController::class, 'store'])->name('login.store');
    });

    Route::middleware(['auth', EnsureAdmin::class])->group(function () {
        Route::get('/', DashboardController::class)->name('dashboard');
        Route::post('logout', [LoginController::class, 'destroy'])->name('logout');

        Route::get('settings/business', [BusinessSettingsController::class, 'edit'])->name('settings.business');
        Route::put('settings/business', [BusinessSettingsController::class, 'update'])->name('settings.business.update');

        Route::get('settings/booking', [BookingSettingsController::class, 'edit'])->name('settings.booking');
        Route::put('settings/booking', [BookingSettingsController::class, 'update'])->name('settings.booking.update');

        Route::get('bookings/today', [AdminBookingController::class, 'today'])->name('bookings.today');
        Route::get('bookings/calendar', BookingCalendarController::class)->name('bookings.calendar');
        Route::get('bookings/create', [AdminBookingController::class, 'create'])->name('bookings.create');
        Route::post('bookings', [AdminBookingController::class, 'store'])->name('bookings.store');
        Route::get('bookings', [AdminBookingController::class, 'index'])->name('bookings.index');
        Route::get('bookings/{booking}', [AdminBookingController::class, 'show'])->name('bookings.show');
        Route::patch('bookings/{booking}/status', [AdminBookingController::class, 'updateStatus'])->name('bookings.status');
        Route::patch('bookings/{booking}/reschedule', [AdminBookingController::class, 'reschedule'])->name('bookings.reschedule');
        Route::post('bookings/{booking}/refund', [AdminBookingController::class, 'refund'])->name('bookings.refund');

        Route::post('editor/uploads', [EditorUploadController::class, 'store'])->name('editor.uploads.store');

        Route::patch('services/{service}/toggle', [AdminServiceController::class, 'toggle'])->name('services.toggle');
        Route::post('services/{service}/duplicate', [AdminServiceController::class, 'duplicate'])->name('services.duplicate');
        Route::post('services/bulk', [AdminServiceController::class, 'bulk'])->name('services.bulk');
        Route::resource('services', AdminServiceController::class)->except(['show']);
        Route::patch('service-categories/{serviceCategory}/toggle', [ServiceCategoryController::class, 'toggle'])->name('service-categories.toggle');
        Route::resource('service-categories', ServiceCategoryController::class)->except(['show']);
        Route::patch('service-addons/{serviceAddon}/toggle', [ServiceAddonController::class, 'toggle'])->name('service-addons.toggle');
        Route::post('service-addons/{serviceAddon}/duplicate', [ServiceAddonController::class, 'duplicate'])->name('service-addons.duplicate');
        Route::resource('service-addons', ServiceAddonController::class)->except(['show']);
        Route::patch('locations/{location}/toggle', [LocationController::class, 'toggle'])->name('locations.toggle');
        Route::resource('locations', LocationController::class)->except(['show']);
        Route::resource('blocked-dates', BlockedDateController::class)->except(['show']);

        Route::patch('faqs/{faq}/toggle', [AdminFaqController::class, 'toggle'])->name('faqs.toggle');
        Route::post('faqs/{faq}/duplicate', [AdminFaqController::class, 'duplicate'])->name('faqs.duplicate');
        Route::resource('faqs', AdminFaqController::class)->except(['show']);
        Route::patch('pages/{page}/toggle', [AdminPageController::class, 'toggle'])->name('pages.toggle');
        Route::post('pages/{page}/duplicate', [AdminPageController::class, 'duplicate'])->name('pages.duplicate');
        Route::resource('pages', AdminPageController::class)->except(['show']);
        Route::patch('blog-posts/{blogPost}/toggle', [BlogPostController::class, 'toggle'])->name('blog-posts.toggle');
        Route::post('blog-posts/{blogPost}/duplicate', [BlogPostController::class, 'duplicate'])->name('blog-posts.duplicate');
        Route::resource('blog-posts', BlogPostController::class)->except(['show']);
        Route::get('blog-taxonomies', [BlogTaxonomyController::class, 'index'])->name('blog-taxonomies.index');
        Route::post('blog-categories', [BlogTaxonomyController::class, 'storeCategory'])->name('blog-categories.store');
        Route::put('blog-categories/{blogCategory}', [BlogTaxonomyController::class, 'updateCategory'])->name('blog-categories.update');
        Route::delete('blog-categories/{blogCategory}', [BlogTaxonomyController::class, 'destroyCategory'])->name('blog-categories.destroy');
        Route::post('blog-tags', [BlogTaxonomyController::class, 'storeTag'])->name('blog-tags.store');
        Route::put('blog-tags/{blogTag}', [BlogTaxonomyController::class, 'updateTag'])->name('blog-tags.update');
        Route::delete('blog-tags/{blogTag}', [BlogTaxonomyController::class, 'destroyTag'])->name('blog-tags.destroy');
        Route::resource('media', MediaController::class)->except(['show']);
        Route::patch('gallery-items/{galleryItem}/toggle', [GalleryItemController::class, 'toggle'])->name('gallery-items.toggle');
        Route::post('gallery-items/{galleryItem}/duplicate', [GalleryItemController::class, 'duplicate'])->name('gallery-items.duplicate');
        Route::resource('gallery-items', GalleryItemController::class)->except(['show']);
        Route::patch('testimonials/{testimonial}/toggle', [TestimonialController::class, 'toggle'])->name('testimonials.toggle');
        Route::post('testimonials/{testimonial}/duplicate', [TestimonialController::class, 'duplicate'])->name('testimonials.duplicate');
        Route::resource('testimonials', TestimonialController::class)->except(['show']);

        Route::get('enquiries', [ContactEnquiryController::class, 'index'])->name('enquiries.index');
        Route::get('enquiries/{enquiry}', [ContactEnquiryController::class, 'show'])->name('enquiries.show');
        Route::patch('enquiries/{enquiry}/status', [ContactEnquiryController::class, 'updateStatus'])->name('enquiries.status');

        Route::patch('coupons/{coupon}/toggle', [CouponController::class, 'toggle'])->name('coupons.toggle');
        Route::resource('coupons', CouponController::class)->except(['show']);

        Route::get('seo', SeoController::class)->name('seo.index');

        Route::get('reports/bookings', [ReportController::class, 'bookings'])->name('reports.bookings');
        Route::get('reports/revenue', [ReportController::class, 'revenue'])->name('reports.revenue');

        Route::get('users', [UserController::class, 'index'])->name('users.index');
        Route::get('users/create', [UserController::class, 'create'])->name('users.create');
        Route::post('users', [UserController::class, 'store'])->name('users.store');
        Route::get('users/{user}/edit', [UserController::class, 'edit'])->name('users.edit');
        Route::put('users/{user}', [UserController::class, 'update'])->name('users.update');
        Route::delete('users/{user}', [UserController::class, 'destroy'])->name('users.destroy');

        Route::get('audit-logs', [AuditLogController::class, 'index'])->name('audit-logs.index');
        Route::get('audit-logs/{auditLog}', [AuditLogController::class, 'show'])->name('audit-logs.show');

        Route::get('system/health', SystemHealthController::class)->name('system.health');
        Route::get('profile', [ProfileController::class, 'edit'])->name('profile.edit');
        Route::put('profile', [ProfileController::class, 'update'])->name('profile.update');
        Route::get('system/settings', [SystemSettingsController::class, 'edit'])->name('system.settings');
        Route::put('system/settings', [SystemSettingsController::class, 'update'])->name('system.settings.update');
        Route::post('system/cache', [SystemSettingsController::class, 'clearCache'])->name('system.cache.clear');
    });
});
