<?php

namespace App\\Console\\Commands;

use App\\Models\\Product;
use App\\Models\\ProductImage;
use Illuminate\\Console\\Command;
use Illuminate\\Support\\Facades\\Storage;

class ReconcileProductImages extends Command
{
    protected $signature = 'products:reconcile-images {--store= : Limit reconciliation to one store ID} {--apply : Create missing product image records; without this option, run as a dry run}';

    protected $description = 'Match existing public storage product files to products across all stores';

    public function handle(): int
    {
        $disk = Storage::disk('public');
        $query = Product::query()->with('images')->orderBy('store_id')->orderBy('id');

        if ($storeId = $this->option('store')) {
            $query->where('store_id', (int) $storeId);
        }

        $checked = 0;
        $matched = 0;
        $created = 0;
        $alreadyHasImages = 0;
        $missing = 0;
        $apply = (bool) $this->option('apply');

        $query->chunkById(100, function ($products) use (
            $disk, $apply, &$checked, &$matched, &$created, &$alreadyHasImages, &$missing
        ): void {
            foreach ($products as $product) {
                $checked++;
                $path = "products/{$product->store_id}/{$product->slug}.jpg";

                if (! $disk->exists($path)) {
                    $missing++;
                    continue;
                }

                $matched++;

                // Never replace an image already associated with this product.
                if ($product->images->isNotEmpty()) {
                    $alreadyHasImages++;
                    continue;
                }

                if ($apply) {
                    ProductImage::query()->create([
                        'store_id' => $product->store_id,
                        'product_id' => $product->id,
                        'path' => $path,
                        'alt_text' => $product->name,
                        'sort_order' => 0,
                        'is_primary' => true,
                    ]);
                    $created++;
                } else {
                    $this->line("Would attach Store #{$product->store_id}: {$product->name} -> {$path}");
                }
            }
        }, 'id');

        $this->newLine();
        $this->table(['Metric', 'Count'], [
            ['Products checked', $checked],
            ['Matching files found', $matched],
            ['Image records created', $created],
            ['Products already having images (preserved)', $alreadyHasImages],
            ['Matching files not found', $missing],
        ]);

        if (! $apply) {
            $this->warn('DRY RUN: no database records were changed. Re-run with --apply to attach matching files.');
        } else {
            $this->info('Image reconciliation completed. Existing image files were not modified.');
        }

        return self::SUCCESS;
    }
}
