<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Inventory;
use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ProductImage;
use App\Models\Store;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class NuvoraCatalogSeeder extends Seeder
{
    public function run(): void
    {
        $store = Store::query()->where(function ($query): void {
            $query->where('name', 'Nuvora')->orWhere('slug', 'nuvora')->orWhere('slug', 'like', 'nuvora-%');
        })->orderByRaw("CASE WHEN slug = 'nuvora' THEN 0 WHEN name = 'Nuvora' THEN 1 ELSE 2 END")->first();

        if ($store === null) {
            $this->command?->warn('Nuvora catalog was not seeded: the Nuvora store could not be found.');
            return;
        }

        DB::transaction(function () use ($store): void {
            foreach ($this->catalog() as [$name, $slug, $description, $prefix, $sort, $products]) {
                $category = Category::query()->updateOrCreate(
                    ['store_id' => $store->id, 'slug' => $slug],
                    ['name' => $name, 'description' => $description, 'is_active' => true, 'sort_order' => $sort],
                );

                foreach ($products as [$productName, $productSlug, $sku, $price, $compare, $stock, $weight, $material, $color, $size, $summary, $tags]) {
                    $this->seedProduct($store, $category, [
                        'productName' => $productName, 'productSlug' => $productSlug, 'sku' => $sku,
                        'price' => $price, 'compare' => $compare, 'stock' => $stock, 'weight' => $weight,
                        'material' => $material, 'color' => $color, 'size' => $size, 'summary' => $summary, 'tags' => $tags,
                    ], $prefix);
                }
            }
        });

        $this->seedAdditionalProductImages($store);

        $this->command?->info("Nuvora catalog seeded: 10 categories and 50 products for Store #{$store->id}.");
    }

    /** @param array{productName: string, productSlug: string, sku: string, price: int, compare: int, stock: int, weight: int, material: string, color: string, size: string, summary: string, tags: list<string>} $data */
    private function seedProduct(Store $store, Category $category, array $data, string $prefix): void
    {
        $brand = 'Nuvora Essentials';
        $seoTitle = $data['productName'].' - Nuvora';
        $seoDescription = $data['summary'];
        $description = implode("\n", [
            $data['summary'], '', 'Brand: '.$brand, 'Material: '.$data['material'],
            'Color: '.$data['color'], 'Size: '.$data['size'], 'Weight: '.$data['weight'].' grams',
            'Tags: '.implode(', ', $data['tags']), 'SEO title: '.$seoTitle, 'SEO description: '.$seoDescription,
        ]);

        $product = Product::withTrashed()->firstOrNew(['store_id' => $store->id, 'slug' => $data['productSlug']]);
        if ($product->exists && $product->trashed()) {
            $product->restore();
        }
        $product->fill([
            'category_id' => $category->id, 'name' => $data['productName'], 'status' => 'active',
            'description' => $description, 'price' => $data['price'], 'compare_at_price' => $data['compare'],
            'track_inventory' => true, 'weight_grams' => $data['weight'],
        ]);
        $product->save();
        $this->seedProductImage($store, $product, $data);

        $variant = ProductVariant::query()->firstOrNew(['store_id' => $store->id, 'sku' => $prefix.'-'.$data['sku']]);
        $variant->fill([
            'product_id' => $product->id, 'name' => $data['color'].' / '.$data['size'],
            'options' => ['Color' => $data['color'], 'Size' => $data['size'], 'Material' => $data['material'], 'Brand' => $brand, 'Tags' => $data['tags']],
            'is_active' => true,
        ]);
        $variant->save();

        $inventory = Inventory::query()->firstOrCreate(
            ['store_id' => $store->id, 'product_variant_id' => $variant->id],
            ['quantity' => $data['stock'], 'reserved_quantity' => 0, 'low_stock_threshold' => 5],
        );
        if ($inventory->wasRecentlyCreated && $inventory->quantity > 0) {
            InventoryMovement::query()->create([
                'store_id' => $store->id, 'inventory_id' => $inventory->id, 'user_id' => null,
                'type' => 'initial', 'quantity' => $inventory->quantity, 'balance_after' => $inventory->quantity,
                'reference' => 'nuvora-demo-catalog-seeder', 'notes' => 'Initial stock from NuvoraCatalogSeeder.',
            ]);
        }
    }

    /**
     * Attach images to older demo products that already belong to the Nuvora store.
     */
    private function seedAdditionalProductImages(Store $store): void
    {
        foreach (['essential-pique-polo-shirt' => 'Essential Pique Polo Shirt', 'genuine-leather-belt' => 'Genuine Leather Belt'] as $slug => $name) {
            $product = Product::query()->where('store_id', $store->id)->where('slug', $slug)->first();
            if ($product !== null) {
                $this->seedProductImage($store, $product, ['productSlug' => $slug, 'productName' => $name]);
            }
        }
    }

    /**
     * Download and attach the catalog's product-specific demo image.
     * Existing product image records and files are never overwritten.
     */
    private function seedProductImage(Store $store, Product $product, array $data): void
    {
        if ($product->images()->exists()) {
            return;
        }

        $imageId = self::PRODUCT_IMAGE_IDS[$data['productSlug']] ?? null;
        if ($imageId === null) {
            $this->command?->warn("No image source configured for Nuvora product: {$data['productName']}.");
            return;
        }

        $path = "products/{$store->id}/{$product->slug}.jpg";
        $disk = Storage::disk('public');

        if (! $disk->exists($path)) {
            $url = "https://images.unsplash.com/{$imageId}?auto=format&fit=crop&w=1200&q=85";

            try {
                $response = Http::timeout(25)->retry(2, 500)->get($url);
            } catch (\Throwable $exception) {
                $this->command?->warn("Image download failed for {$product->name}: {$exception->getMessage()}");
                return;
            }

            $contentType = strtolower((string) $response->header('Content-Type'));
            if (! $response->successful() || ! str_starts_with($contentType, 'image/') || $response->body() === '') {
                $this->command?->warn("Image download skipped for {$product->name}: invalid image response.");
                return;
            }

            $disk->put($path, $response->body());
        }

        ProductImage::query()->create([
            'store_id' => $store->id,
            'product_id' => $product->id,
            'path' => $path,
            'alt_text' => $data['productName'],
            'sort_order' => 0,
            'is_primary' => true,
        ]);
    }

    /**
     * Curated Unsplash image IDs, one per Nuvora demo product.
     *
     * @var array<string, string>
     */
    private const PRODUCT_IMAGE_IDS = [
        'essential-pique-polo-shirt' => 'photo-1596755094514-f87e34085b2c',
        'genuine-leather-belt' => 'photo-1627123424574-724758594e93',
        'kaos-basic-premium' => 'photo-1521572163474-6864f9cf17ab',
        'kemeja-oxford-casual' => 'photo-1596755094514-f87e34085b2c',
        'celana-chino-slim-fit' => 'photo-1473966968600-fa801b869a1a',
        'jaket-bomber-casual' => 'photo-1551028719-00167b16eac5',
        'polo-shirt-classic' => 'photo-1596755094514-f87e34085b2c',
        'blouse-casual' => 'photo-1485230895905-ec40ba36b9bc',
        'dress-floral-midi' => 'photo-1490481651871-ab68de25d43d',
        'cardigan-knit' => 'photo-1434389677669-e08b4cac3105',
        'celana-wide-leg' => 'photo-1509631179647-0177331693ae',
        'rok-plisket' => 'photo-1541099649105-f69ad21f3246',
        'wireless-earbuds-tws' => 'photo-1590658268037-6bf12165a8df',
        'bluetooth-speaker-mini' => 'photo-1608043152269-423dbba4e7e1',
        'smartwatch-active' => 'photo-1523275335684-37898b6baf30',
        'usb-c-fast-charger-30w' => 'photo-1583863788434-e58a36330cf0',
        'power-bank-10000mah' => 'photo-1583863788434-e58a36330cf0',
        'storage-box-organizer' => 'photo-1600210492486-724fe5c67fb0',
        'lampu-meja-minimalis' => 'photo-1507473885765-e6ed057f782c',
        'rak-dinding-minimalis' => 'photo-1594620302200-9a762244a156',
        'set-wadah-makanan' => 'photo-1606787366850-de6330128bfc',
        'botol-minum-stainless' => 'photo-1602143407151-7111542de6e8',
        'hydrating-facial-serum' => 'photo-1608248543803-ba4f8c70ae0b',
        'daily-sunscreen-spf-50' => 'photo-1556229010-6c3f2c9ca5f8',
        'gentle-facial-cleanser' => 'photo-1556228720-195a672e8a03',
        'moisturizing-cream' => 'photo-1601049541289-9b1b7bbbfe19',
        'lip-tint-natural' => 'photo-1586495777744-4413f21062fa',
        'yoga-mat-non-slip' => 'photo-1544367567-0f2fcb009e0b',
        'resistance-band-set' => 'photo-1517836357463-d25dfeac3438',
        'foam-roller' => 'photo-1544367567-0f2fcb009e0b',
        'digital-thermometer' => 'photo-1584362917165-526a968579e8',
        'massage-ball' => 'photo-1518611012118-696072aa579a',
        'premium-coffee-beans-200g' => 'photo-1445116572660-236099ec97a0',
        'granola-original-250g' => 'photo-1511690743698-d9d85f2fbf38',
        'teh-melati-premium' => 'photo-1544787219-7f47ccb76574',
        'cookies-chocolate-chip' => 'photo-1499636136210-6f4ee915583e',
        'madu-murni-250ml' => 'photo-1587049352846-4a222e784d38',
        'baju-bayi-cotton-set' => 'photo-1519689680058-324335c77eba',
        'botol-susu-bayi' => 'photo-1600788886242-5c96aabe3757',
        'selimut-bayi-lembut' => 'photo-1516627145497-ae6968895b74',
        'handuk-bayi' => 'photo-1604917877934-07d8d248d396',
        'tas-perlengkapan-bayi' => 'photo-1555252333-9f8e92e65df9',
        'tas-gym-multifungsi' => 'photo-1553062407-98eeb64c6a62',
        'backpack-outdoor-25l' => 'photo-1622260614153-03223fb72052',
        'sarung-tangan-gym' => 'photo-1517836357463-d25dfeac3438',
        'running-belt' => 'photo-1476480862126-209bfaa8edc8',
        'matras-camping' => 'photo-1478131143081-80f7f84ca84d',
        'dompet-kulit-minimalis' => 'photo-1627123424574-724758594e93',
        'kacamata-sunglasses' => 'photo-1511499767150-a48a237f0083',
        'jam-tangan-casual' => 'photo-1524592094714-0f0654e20314',
        'topi-baseball-premium' => 'photo-1588850561407-ed78c282e89b',
        'tas-selempang-minimalis' => 'photo-1553062407-98eeb64c6a62',
    ];

    /**
     * Product row: name, slug, SKU, price, compare-at price, stock, weight grams,
     * material, color, size, summary, tags.
     *
     * @return list<array{0: string, 1: string, 2: string, 3: string, 4: int, 5: list<array{0: string, 1: string, 2: string, 3: int, 4: int, 5: int, 6: int, 7: string, 8: string, 9: string, 10: string, 11: list<string>}>}>
     */
    private function catalog(): array
    {
        return [
            ['Fashion Pria', 'fashion-pria', 'Pakaian pria untuk aktivitas sehari-hari, dari gaya kasual hingga semi-formal.', 'FPR', 30, [
                ['Kaos Basic Premium','kaos-basic-premium','001',89000,109000,45,220,'Cotton combed 24s','Black','S-XL','Kaos katun premium dengan potongan regular untuk penggunaan harian.',['kaos','pria','casual']],
                ['Kemeja Oxford Casual','kemeja-oxford-casual','002',179000,209000,25,320,'Cotton Oxford','Light Blue','S-XL','Kemeja Oxford serbaguna untuk tampilan kasual dan semi-formal.',['kemeja','oxford','pria']],
                ['Celana Chino Slim Fit','celana-chino-slim-fit','003',219000,249000,20,480,'Cotton twill stretch','Khaki','30-38','Celana chino dengan potongan slim fit dan bahan twill yang nyaman.',['celana','chino','pria']],
                ['Jaket Bomber Casual','jaket-bomber-casual','004',299000,349000,15,650,'Polyester with cotton lining','Olive','M-XL','Jaket bomber ringan untuk layering dan gaya kasual.',['jaket','bomber','outerwear']],
                ['Polo Shirt Classic','polo-shirt-classic','005',149000,179000,30,260,'Cotton pique','Navy','S-XXL','Polo shirt klasik dengan kerah rapi untuk gaya smart casual.',['polo','pria','smart-casual']],
            ]],
            ['Fashion Wanita', 'fashion-wanita', 'Koleksi pakaian wanita modern untuk kebutuhan kasual maupun formal.', 'FWN', 40, [
                ['Blouse Casual','blouse-casual','001',129000,159000,35,210,'Cotton rayon','Ivory','S-XL','Blouse ringan dengan siluet santai untuk aktivitas harian.',['blouse','wanita','casual']],
                ['Dress Floral Midi','dress-floral-midi','002',249000,289000,18,360,'Rayon','Rose Floral','S-XL','Dress midi bermotif floral untuk acara santai dan liburan.',['dress','floral','wanita']],
                ['Cardigan Knit','cardigan-knit','003',189000,219000,22,390,'Cotton acrylic knit','Beige','S-XL','Cardigan rajut lembut untuk pelengkap outfit dan layering.',['cardigan','knit','wanita']],
                ['Celana Wide Leg','celana-wide-leg','004',199000,229000,20,430,'Polyester rayon blend','Black','S-XL','Celana wide leg dengan potongan longgar dan tampilan rapi.',['celana','wide-leg','wanita']],
                ['Rok Plisket','rok-plisket','005',159000,189000,25,300,'Polyester chiffon','Mocca','All Size','Rok plisket ringan dengan detail lipit untuk tampilan feminin.',['rok','plisket','wanita']],
            ]],
            ['Elektronik & Gadget', 'elektronik-gadget', 'Perangkat elektronik dan aksesori digital untuk produktivitas dan hiburan.', 'ELG', 50, [
                ['Wireless Earbuds TWS','wireless-earbuds-tws','001',249000,299000,30,120,'ABS plastic and silicone','White','One Size','Earbuds nirkabel ringkas untuk mendengarkan musik dan panggilan.',['earbuds','audio','gadget']],
                ['Bluetooth Speaker Mini','bluetooth-speaker-mini','002',189000,229000,20,340,'ABS plastic and fabric mesh','Black','One Size','Speaker Bluetooth portabel untuk aktivitas di rumah dan luar ruang.',['speaker','bluetooth','audio']],
                ['Smartwatch Active','smartwatch-active','003',399000,459000,15,180,'Aluminium alloy and silicone','Black','One Size','Jam tangan pintar untuk melihat notifikasi dan aktivitas harian.',['smartwatch','wearable','gadget']],
                ['USB-C Fast Charger 30W','usb-c-fast-charger-30w','004',119000,149000,40,95,'Fire-retardant PC','White','30W','Adaptor USB-C 30W untuk perangkat yang mendukung pengisian daya USB-C.',['charger','usb-c','aksesori']],
                ['Power Bank 10000 mAh','power-bank-10000mah','005',229000,269000,25,260,'ABS plastic and lithium polymer','Black','10000 mAh','Power bank portabel untuk mengisi daya perangkat saat bepergian.',['power-bank','charging','gadget']],
            ]],
            ['Rumah Tangga', 'rumah-tangga', 'Perlengkapan rumah tangga praktis dengan desain minimalis.', 'RMT', 60, [
                ['Storage Box Organizer','storage-box-organizer','001',79000,99000,40,450,'Polypropylene','Clear','Medium','Kotak penyimpanan serbaguna untuk merapikan perlengkapan rumah.',['storage','organizer','rumah']],
                ['Lampu Meja Minimalis','lampu-meja-minimalis','002',149000,179000,20,700,'Metal and ABS','White','One Size','Lampu meja minimalis untuk meja kerja dan area baca.',['lampu','meja','dekorasi']],
                ['Rak Dinding Minimalis','rak-dinding-minimalis','003',129000,159000,25,1100,'Engineered wood and steel','Natural Oak','60 cm','Rak dinding untuk menyimpan dan memajang barang dekorasi.',['rak','dinding','dekorasi']],
                ['Set Wadah Makanan','set-wadah-makanan','004',99000,119000,35,520,'Food-grade polypropylene','Pastel Mix','Set 3 pcs','Set wadah makanan untuk menyimpan bekal dan bahan makanan.',['wadah','makanan','dapur']],
                ['Botol Minum Stainless','botol-minum-stainless','005',89000,109000,30,300,'Stainless steel 304','Sage','500 ml','Botol minum stainless untuk menemani aktivitas sehari-hari.',['botol','minum','stainless']],
            ]],
            ['Kecantikan & Perawatan', 'kecantikan-perawatan', 'Produk perawatan wajah dan kecantikan untuk rutinitas harian.', 'KCP', 70, [
                ['Hydrating Facial Serum','hydrating-facial-serum','001',119000,139000,30,80,'Water-based cosmetic formula','Clear','30 ml','Serum wajah bertekstur ringan untuk melengkapi rutinitas perawatan kulit.',['serum','skincare','wajah']],
                ['Daily Sunscreen SPF 50','daily-sunscreen-spf-50','002',89000,109000,45,70,'Cosmetic sunscreen formula','White','40 ml','Sunscreen harian SPF 50; gunakan sesuai petunjuk pada kemasan.',['sunscreen','spf50','skincare']],
                ['Gentle Facial Cleanser','gentle-facial-cleanser','003',75000,89000,40,150,'Gentle cleansing formula','White','100 ml','Pembersih wajah dengan formula lembut untuk penggunaan harian.',['cleanser','facial-wash','skincare']],
                ['Moisturizing Cream','moisturizing-cream','004',109000,129000,25,100,'Moisturizing cream formula','White','50 g','Krim pelembap untuk melengkapi rutinitas perawatan wajah.',['moisturizer','cream','skincare']],
                ['Lip Tint Natural','lip-tint-natural','005',69000,79000,35,35,'Cosmetic lip color formula','Rose','4 ml','Lip tint bernuansa natural untuk melengkapi riasan sehari-hari.',['lip-tint','makeup','beauty']],
            ]],
            ['Kesehatan & Kebugaran', 'kesehatan-kebugaran', 'Peralatan pendukung aktivitas kebugaran, olahraga ringan, dan perawatan tubuh.', 'KKB', 80, [
                ['Yoga Mat Non-Slip','yoga-mat-non-slip','001',149000,179000,20,900,'TPE foam','Purple','183 x 61 cm','Matras yoga dengan permukaan antiselip untuk latihan di rumah.',['yoga','fitness','matras']],
                ['Resistance Band Set','resistance-band-set','002',89000,109000,35,250,'Natural latex','Multicolor','Set 5 pcs','Set resistance band untuk variasi latihan kekuatan dan mobilitas.',['resistance-band','fitness','workout']],
                ['Foam Roller','foam-roller','003',119000,139000,18,650,'EVA foam','Black','33 cm','Foam roller untuk membantu rutinitas peregangan setelah olahraga.',['foam-roller','recovery','fitness']],
                ['Digital Thermometer','digital-thermometer','004',59000,69000,25,60,'ABS plastic and electronic components','White','One Size','Termometer digital untuk pengukuran suhu sesuai petunjuk penggunaan.',['thermometer','health','digital']],
                ['Massage Ball','massage-ball','005',39000,49000,40,120,'EVA rubber','Blue','6 cm','Bola pijat untuk membantu peregangan dan relaksasi otot.',['massage-ball','recovery','fitness']],
            ]],
            ['Makanan & Minuman', 'makanan-minuman', 'Pilihan makanan ringan dan minuman untuk menemani aktivitas sehari-hari.', 'MDM', 90, [
                ['Premium Coffee Beans 200g','premium-coffee-beans-200g','001',85000,99000,30,230,'Roasted arabica coffee beans','Original','200 g','Biji kopi sangrai untuk diseduh sesuai metode pilihan.',['coffee','beans','minuman']],
                ['Granola Original 250g','granola-original-250g','002',65000,75000,25,280,'Rolled oats, seeds and dried fruit','Original','250 g','Granola renyah untuk pilihan sarapan atau camilan.',['granola','snack','breakfast']],
                ['Teh Melati Premium','teh-melati-premium','003',49000,59000,40,120,'Jasmine tea leaves','Original','100 g','Teh melati dengan aroma floral untuk dinikmati hangat atau dingin.',['teh','melati','minuman']],
                ['Cookies Chocolate Chip','cookies-chocolate-chip','004',55000,65000,35,180,'Wheat flour, butter and chocolate chips','Chocolate','150 g','Cookies chocolate chip untuk camilan di rumah atau saat bekerja.',['cookies','snack','chocolate']],
                ['Madu Murni 250ml','madu-murni-250ml','005',95000,109000,20,420,'Honey','Golden','250 ml','Madu dalam kemasan 250 ml untuk kebutuhan konsumsi rumah tangga.',['madu','honey','pangan']],
            ]],
            ['Ibu & Bayi', 'ibu-bayi', 'Perlengkapan dasar ibu dan bayi untuk kebutuhan sehari-hari.', 'IBU', 100, [
                ['Baju Bayi Cotton Set','baju-bayi-cotton-set','001',99000,119000,25,180,'Cotton','Pastel Mix','0-6 months','Set pakaian bayi berbahan katun untuk pemakaian sehari-hari.',['bayi','baju','cotton']],
                ['Botol Susu Bayi','botol-susu-bayi','002',79000,95000,30,160,'BPA-free polypropylene and silicone','Clear','240 ml','Botol susu bayi dengan komponen yang mudah dibersihkan.',['botol-susu','bayi','feeding']],
                ['Selimut Bayi Lembut','selimut-bayi-lembut','003',119000,139000,20,350,'Cotton muslin','Cream','100 x 80 cm','Selimut bayi berbahan lembut untuk perlengkapan harian.',['selimut','bayi','muslin']],
                ['Handuk Bayi','handuk-bayi','004',59000,69000,35,220,'Cotton terry','White','60 x 60 cm','Handuk katun untuk mengeringkan bayi setelah mandi.',['handuk','bayi','cotton']],
                ['Tas Perlengkapan Bayi','tas-perlengkapan-bayi','005',169000,199000,15,620,'Water-resistant polyester','Sage','One Size','Tas organizer untuk membawa perlengkapan bayi saat bepergian.',['tas','bayi','travel']],
            ]],
            ['Olahraga & Outdoor', 'olahraga-outdoor', 'Peralatan olahraga dan perlengkapan outdoor untuk gaya hidup aktif.', 'OUT', 110, [
                ['Tas Gym Multifungsi','tas-gym-multifungsi','001',179000,209000,20,550,'Polyester','Black','35 L','Tas gym dengan ruang utama untuk perlengkapan olahraga.',['gym','tas','sport']],
                ['Backpack Outdoor 25L','backpack-outdoor-25l','002',299000,349000,15,780,'Ripstop polyester','Olive','25 L','Backpack outdoor untuk perjalanan singkat dan aktivitas luar ruang.',['backpack','outdoor','hiking']],
                ['Sarung Tangan Gym','sarung-tangan-gym','003',69000,85000,30,100,'Neoprene and synthetic leather','Black','M-XL','Sarung tangan gym untuk membantu kenyamanan saat latihan beban.',['gym','gloves','fitness']],
                ['Running Belt','running-belt','004',59000,69000,35,90,'Stretch polyester and spandex','Black','Adjustable','Running belt untuk membawa barang kecil saat berlari.',['running','belt','sport']],
                ['Matras Camping','matras-camping','005',199000,229000,12,850,'Closed-cell foam','Blue','180 x 50 cm','Matras camping ringan untuk alas saat kegiatan luar ruang.',['camping','matras','outdoor']],
            ]],
            ['Aksesori & Lifestyle', 'aksesori-lifestyle', 'Aksesori pelengkap penampilan dan kebutuhan lifestyle dengan desain modern.', 'AKL', 120, [
                ['Dompet Kulit Minimalis','dompet-kulit-minimalis','001',149000,179000,25,110,'Vegan leather','Brown','One Size','Dompet minimalis untuk menyimpan kartu dan uang tunai.',['dompet','wallet','aksesori']],
                ['Kacamata Sunglasses','kacamata-sunglasses','002',129000,159000,30,45,'Polycarbonate frame and lenses','Black','One Size','Kacamata sunglasses dengan desain sederhana untuk aktivitas luar ruang.',['sunglasses','kacamata','fashion']],
                ['Jam Tangan Casual','jam-tangan-casual','003',279000,329000,15,160,'Stainless steel and mineral glass','Silver','One Size','Jam tangan casual dengan desain serbaguna untuk pemakaian harian.',['jam-tangan','watch','aksesori']],
                ['Topi Baseball Premium','topi-baseball-premium','004',89000,109000,35,95,'Cotton twill','Navy','Adjustable','Topi baseball berbahan twill dengan strap yang dapat disesuaikan.',['topi','baseball','fashion']],
                ['Tas Selempang Minimalis','tas-selempang-minimalis','005',159000,189000,20,320,'Polyester and vegan leather','Black','One Size','Tas selempang minimalis untuk membawa barang esensial saat bepergian.',['tas','selempang','lifestyle']],
            ]],
        ];
    }
}
