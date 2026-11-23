<?php

namespace App\Models;

use App\Enums\CarCategory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property array<int, string>|null $gallery_images
 * @property-read string $hero_image_url
 * @property-read array<int, string> $gallery_image_urls
 */
class Car extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'slug', 'brand', 'model_name', 'year', 'category',
        'color_name', 'color_hex', 'price', 'engine_specs',
        'dimensions', 'features', 'description',
        'hero_image_transparent', 'hero_image_alt', 'gallery_images',
        'stock_quantity', 'is_available', 'is_featured',
        'sort_order', 'view_count', 'meta_title', 'meta_description',
    ];

    protected function casts(): array
    {
        return [
            'engine_specs' => 'array',
            'dimensions' => 'array',
            'features' => 'array',
            'gallery_images' => 'array',
            'price' => 'decimal:2',
            'is_available' => 'boolean',
            'is_featured' => 'boolean',
            'category' => CarCategory::class,
        ];
    }

    // --- Scopes ---

    public function scopeAvailable(Builder $query): Builder
    {
        return $query->where('is_available', true);
    }

    public function scopeFeatured(Builder $query): Builder
    {
        return $query->where('is_featured', true);
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order');
    }

    // --- Relasi ---

    public function promos(): HasMany
    {
        return $this->hasMany(Promo::class);
    }

    public function testDrives(): HasMany
    {
        return $this->hasMany(TestDrive::class);
    }

    // --- Accessors ---

    protected function priceFormatted(): Attribute
    {
        return Attribute::make(
            get: fn () => 'Rp'.number_format((float) $this->price, 0, ',', '.'),
        );
    }

    protected function heroImageUrl(): Attribute
    {
        return Attribute::make(
            get: function (): string {
                $resolved = self::resolveImageUrl($this->hero_image_transparent);
                if ($resolved !== null) {
                    return $resolved;
                }

                $slugWebp = 'images/cars/'.$this->slug.'.webp';
                if (file_exists(public_path($slugWebp))) {
                    return asset($slugWebp);
                }

                return asset('images/cars/placeholder.svg');
            },
        );
    }

    /**
     * Daftar URL galeri yang valid dan siap tampil di publik maupun dashboard.
     *
     * @return Attribute<array<int, string>, never>
     */
    protected function galleryImageUrls(): Attribute
    {
        return Attribute::make(
            get: function (): array {
                $raw = $this->gallery_images;
                if (! is_array($raw)) {
                    return [];
                }

                $urls = [];
                foreach ($raw as $path) {
                    $resolved = self::resolveImageUrl((string) $path);
                    if ($resolved !== null) {
                        $urls[] = $resolved;
                    }
                }

                return $urls;
            },
        );
    }

    public static function resolveImageUrl(?string $path): ?string
    {
        $clean = trim((string) $path);
        if ($clean === '') {
            return null;
        }

        if (str_starts_with($clean, 'http://') || str_starts_with($clean, 'https://') || str_starts_with($clean, 'data:')) {
            return $clean;
        }

        $relative = ltrim($clean, '/');

        if (file_exists(public_path($relative))) {
            return asset($relative);
        }

        $storageRelative = str_starts_with($relative, 'storage/')
            ? substr($relative, 8)
            : $relative;

        if (file_exists(storage_path('app/public/'.$storageRelative))) {
            if (file_exists(public_path('storage/'.$storageRelative))) {
                return asset('storage/'.$storageRelative);
            }

            return route('media.public', ['path' => $storageRelative]);
        }

        return null;
    }

    // --- Route Model Binding ---

    public function getRouteKeyName(): string
    {
        return 'slug';
    }
}
