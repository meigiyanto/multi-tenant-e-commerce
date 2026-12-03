<?php

namespace Database\Seeders;

use App\Models\OrderItem;
use App\Models\ProductReview;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ProductReviewSeeder extends Seeder
{
    /**
     * Only these existing demo customers receive generated reviews.
     *
     * @var list<string>
     */
    private const CUSTOMER_EMAILS = [
        'pratama.andi@mailfake.com',
        'noor.stiti@mailfake.com',
        'santoso.budi@mailfake.com',
        'anggraini.dewi@mailfake.com',
    ];

    /** @var list<int> */
    private const RATINGS = [5, 4, 5, 4];

    /** @var list<string> */
    private const TITLES = [
        'Produk sesuai harapan',
        'Kualitas produk memuaskan',
        'Pengalaman belanja yang baik',
        'Produk layak direkomendasikan',
    ];

    /** @var list<string> */
    private const REVIEW_BODIES = [
        'Produk sudah saya terima dengan baik. Kondisinya sesuai dengan informasi di halaman produk dan sejauh ini saya puas dengan pembelian ini.',
        'Barang diterima dalam kondisi baik dan sesuai deskripsi. Pengemasan juga cukup rapi. Semoga kualitasnya tetap terjaga.',
        'Saya puas dengan produk yang diterima. Informasi produk membantu saya memilih, dan barang yang datang sesuai dengan yang saya pesan.',
        'Produk sampai dengan aman dan tidak ada masalah pada pesanan. Secara keseluruhan pengalaman pembeliannya memuaskan.',
    ];

    public function run(): void
    {
        $created = 0;
        $skipped = 0;

        DB::transaction(function () use (&$created, &$skipped): void {
            OrderItem::query()
                ->whereHas('order', function (Builder $query): void {
                    $query->where(function (Builder $statusQuery): void {
                        $statusQuery->where('payment_status', 'paid')
                            ->orWhereIn('status', ['completed', 'delivered']);
                    })->whereHas('customer', fn (Builder $customerQuery) => $customerQuery->whereIn('email', self::CUSTOMER_EMAILS));
                })
                ->with(['order.customer', 'product'])
                ->orderBy('id')
                ->get()
                ->each(function (OrderItem $item) use (&$created, &$skipped): void {
                    $order = $item->order;
                    $customer = $order?->customer;
                    $product = $item->product;

                    if (! $order || ! $customer || ! $product || $order->store_id !== $product->store_id
                        || ! in_array($customer->email, self::CUSTOMER_EMAILS, true)) {
                        $skipped++;
                        return;
                    }

                    $customerIndex = array_search($customer->email, self::CUSTOMER_EMAILS, true);
                    $review = ProductReview::query()->firstOrCreate(
                        [
                            'store_id' => $order->store_id,
                            'customer_id' => $customer->id,
                            'product_id' => $product->id,
                        ],
                        [
                            'order_id' => $order->id,
                            'rating' => self::RATINGS[$customerIndex],
                            'title' => self::TITLES[$customerIndex],
                            'body' => self::REVIEW_BODIES[($customerIndex + $product->id) % count(self::REVIEW_BODIES)],
                        ],
                    );

                    $review->wasRecentlyCreated ? $created++ : $skipped++;
                });
        });

        $this->command?->info("Product reviews seeded: {$created} created, {$skipped} skipped (existing reviews or invalid records).");
    }
}
