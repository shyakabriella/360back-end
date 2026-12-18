<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('apartment_categories', function (Blueprint $t): void {
            $t->id();
            $t->ulid('public_id')->unique();
            $t->foreignId('organization_id')->constrained()->restrictOnDelete();
            $t->foreignId('hotel_id');
            $t->foreign(['organization_id', 'hotel_id'], 'apt_property')->references(['organization_id', 'id'])->on('hotels')->restrictOnDelete();
            $t->string('import_key', 80)->nullable();
            $t->unique(['hotel_id', 'import_key']);
            $t->string('category_code', 32);
            $t->string('name');
            $t->string('slug', 180);
            foreach (['category_code', 'slug'] as $key) {
                $t->unique(['hotel_id', $key]);
            }
            $t->string('short_description', 500)->nullable();
            $t->text('description')->nullable();
            foreach (['bedrooms', 'bathrooms', 'living_rooms', 'kitchens', 'balconies', 'max_guests', 'max_adults', 'max_children'] as $key) {
                $t->unsignedSmallInteger($key)->nullable();
            }
            $t->decimal('size_sqm', 9, 2)->nullable();
            foreach (['floor_description', 'bed_configuration', 'seo_title'] as $key) {
                $t->string($key)->nullable();
            }
            $t->string('seo_description', 500)->nullable();
            foreach (['is_active', 'is_featured', 'is_published'] as $flag) {
                $t->boolean($flag)->default($flag === 'is_active');
                $t->index(['hotel_id', $flag]);
            }
            $t->unsignedInteger('display_order')->default(0);
            $t->index(['hotel_id', 'display_order']);
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('published_at')->nullable();
            $t->timestamps();
            $t->softDeletes();
        });
        Schema::create('apartment_category_images', function (Blueprint $t): void {
            $t->id();
            $t->ulid('public_id')->unique();
            $t->foreignId('apartment_category_id')->constrained()->restrictOnDelete();
            $t->string('disk', 32);
            $t->string('image_path')->unique();
            $t->string('original_filename');
            $t->string('alt_text')->nullable();
            $t->string('caption', 500)->nullable();
            $t->string('mime_type', 48);
            $t->unsignedInteger('file_size');
            $t->unsignedInteger('width');
            $t->unsignedInteger('height');
            $t->boolean('is_sample')->default(false);
            $t->char('checksum', 64);
            $t->unique(['apartment_category_id', 'checksum'], 'apt_photo_content');
            /** NULL marks non-covers so a unique constraint permits many gallery images. */
            $t->boolean('is_cover')->nullable();
            $t->unique(['apartment_category_id', 'is_cover'], 'apt_single_cover');
            $t->unsignedInteger('display_order');
            $t->index(['apartment_category_id', 'display_order'], 'apt_photo_order');
            $t->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('apartment_category_images');
        Schema::dropIfExists('apartment_categories');
    }
};
