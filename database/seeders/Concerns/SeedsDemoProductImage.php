<?php

namespace Database\Seeders\Concerns;

use App\Models\Product;
use App\Models\ProductImage;
use App\Models\Store;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/**
 * Demo product images without network by default: a generated local
 * SVG per product, so a fresh install seeds fast and offline.
 * Set SEED_DOWNLOAD_IMAGES=true to download the curated Unsplash
 * photo instead. Existing files/records are never replaced.
 */
trait SeedsDemoProductImage
{
    private function seedDemoProductImage(
        Store $store,
        Product $product,
        ?string $unsplashImageId,
    ): void {
        if ($product->images()->exists()) {
            return;
        }

        $disk = Storage::disk('public');
        $download = filter_var(
            config('seeders.download_images', false),
            FILTER_VALIDATE_BOOLEAN,
        );

        if ($download && $unsplashImageId) {
            $path = "products/{$store->id}/{$product->slug}.jpg";

            if (! $disk->exists($path)) {
                try {
                    $response = Http::timeout(20)->retry(2, 500)->get(
                        "https://images.unsplash.com/{$unsplashImageId}"
                        .'?auto=format&fit=crop&w=1200&q=85'
                    );
                } catch (\Throwable $exception) {
                    $this->command?->warn(
                        "Image download failed for {$product->name}: "
                        .$exception->getMessage()
                    );

                    return;
                }

                $contentType = strtolower(
                    (string) $response->header('Content-Type')
                );

                if (! $response->successful()
                    || ! str_starts_with($contentType, 'image/')
                    || $response->body() === '') {
                    $this->command?->warn(
                        "Image download skipped for {$product->name}: "
                        .'invalid image response.'
                    );

                    return;
                }

                $disk->put($path, $response->body());
            }
        } else {
            $path = "products/{$store->id}/{$product->slug}.svg";

            if (! $disk->exists($path)) {
                $disk->put($path, $this->demoImageSvg($product->name));
            }
        }

        ProductImage::query()->create([
            'store_id' => $store->id,
            'product_id' => $product->id,
            'path' => $path,
            'alt_text' => $product->name,
            'sort_order' => 0,
            'is_primary' => true,
        ]);
    }

    private function demoImageSvg(string $name): string
    {
        $colors = ['#0f766e', '#1d4ed8', '#b45309', '#be185d', '#6d28d9'];
        $color = $colors[$this->demoImageColorIndex(
            crc32($name),
            count($colors),
        )];
        $label = htmlspecialchars($name, ENT_XML1, 'UTF-8');
        $initial = htmlspecialchars(
            mb_strtoupper(mb_substr($name, 0, 1)),
            ENT_XML1,
            'UTF-8',
        );

        return <<<SVG
        <svg xmlns="http://www.w3.org/2000/svg" width="800" height="800" viewBox="0 0 800 800">
          <rect width="800" height="800" fill="{$color}"/>
          <circle cx="400" cy="340" r="130" fill="#ffffff" opacity="0.22"/>
          <text x="400" y="395" text-anchor="middle" font-family="sans-serif" font-size="150" font-weight="bold" fill="#ffffff">{$initial}</text>
          <text x="400" y="600" text-anchor="middle" font-family="sans-serif" font-size="38" fill="#ffffff">{$label}</text>
          <text x="400" y="655" text-anchor="middle" font-family="sans-serif" font-size="26" fill="#ffffff" opacity="0.8">Demo</text>
        </svg>
        SVG;
    }

    /**
     * crc32() returns a signed int, so on 32-bit PHP (e.g. Termux
     * ARM) it is often negative and a plain % yields a negative
     * array index. Normalize into 0..$count-1; unlike abs(), this
     * is also safe for PHP_INT_MIN.
     */
    private function demoImageColorIndex(int $hash, int $count): int
    {
        return (($hash % $count) + $count) % $count;
    }
}
