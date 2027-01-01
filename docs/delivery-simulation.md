# Simulasi pengiriman lengkap (SIMULASI/DUMMY)

Tujuan: melihat rantai pengiriman utuh secara lokal **tanpa kurir asli
dan tanpa kunci API berbayar**, termasuk bukti terima (POD) yang
membuat status menjadi `delivered`.

> Ini simulasi. Booking, AWB, peristiwa kurir, dan POD-nya contoh.
> Status `delivered` di sini **bukan** bukti paket sungguhan sampai;
> bukti asli hanya datang dari POD kurir/agregator sungguhan
> (Komerce Shipping Delivery belum pernah diuji dengan akun asli).

## Cara menjalankan (Termux/lokal)

Prasyarat: aplikasi terpasang, `.env` menunjuk database lokal,
`php artisan migrate` sudah jalan. Tidak perlu kunci Komerce/Midtrans.

```bash
# Semua langkah sekaligus pada pesanan simulasi baru:
php artisan shipping:simulate-delivery --fresh --all

# Atau bertahap, satu langkah per perintah (tanpa --all):
php artisan shipping:simulate-delivery --fresh   # booking AWB dummy
php artisan shipping:simulate-delivery           # pickup (Dijemput)
php artisan shipping:simulate-delivery           # in transit (Dikirim)
php artisan shipping:simulate-delivery           # out for delivery
php artisan shipping:simulate-delivery           # delivered + POD
```

Langkah tertentu juga bisa disebut eksplisit, misalnya
`--step=pickup`; urutan yang melompat ditolak.

## Apa yang terjadi di tiap langkah

1. **booking** — pesanan demo berbayar (`SIM-...`, toko "Toko
   SIMULASI") dibuat bila belum ada; shipment dummy ber-AWB
   `SIMAWB...` tercatat `booked`.
2. **pickup / transit / out_for_delivery** — payload contoh
   (`Dijemput`, `Dikirim`, `Sedang Diantar`) dikirim ke endpoint
   webhook Komerce yang asli di aplikasi ini, jadi status bergerak
   lewat `KomerceWebhookController` +
   `ShipmentStatusSyncService`, sama seperti peristiwa provider.
3. **delivered** — payload `Selesai` disertai POD: nama penerima,
   waktu terima, catatan, dan referensi foto contoh. Tanpa POD,
   jalur webhook menolak delivery simulasi ini. POD kedua yang
   berbeda tidak menimpa POD pertama.
4. Sesudah `delivered`, masa komplain 3 hari dibuka
   (`orders.complaint_until`) dan customer bisa menekan tombol
   **"Pesanan diterima"** di halaman akun > pesanan; konfirmasi itu
   tercatat di `orders.customer_confirmed_at`, terpisah dari POD
   kurir.

Perintah menolak berjalan di `APP_ENV=production`. Data simulasi
selalu berlabel SIMULASI (nama toko, nomor pesanan `SIM-`, AWB
`SIMAWB`, catatan shipment) agar tidak tercampur data asli.
