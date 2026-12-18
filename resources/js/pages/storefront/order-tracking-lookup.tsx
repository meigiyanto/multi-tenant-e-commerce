import { Head, useForm } from '@inertiajs/react';
import { PackageSearch } from 'lucide-react';
import type { FormEvent } from 'react';

type LookupForm = { order_number: string; contact: string; lookup: string };

export default function OrderTrackingLookup() {
    const form = useForm<LookupForm>({ order_number: '', contact: '', lookup: '' });

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        form.post('/track');
    };

    return (
        <>
            <Head title="Lacak Pesanan" />
            <main className="flex min-h-screen items-center justify-center bg-[#faf9f6] px-4 py-10 text-slate-900">
                <section className="w-full max-w-md rounded-xl border border-black/10 bg-white p-6 shadow-sm sm:p-8">
                    <div className="flex items-center gap-3">
                        <PackageSearch className="h-8 w-8" />
                        <div>
                            <p className="text-xs uppercase tracking-widest text-slate-500">Nuvora</p>
                            <h1 className="text-2xl font-semibold">Lacak Pesanan</h1>
                        </div>
                    </div>
                    <p className="mt-4 text-sm leading-6 text-slate-600">
                        Masukkan kode pesanan dan email atau nomor HP yang digunakan saat checkout.
                    </p>
                    <form onSubmit={submit} className="mt-6 space-y-4">
                        <div>
                            <label htmlFor="order_number" className="mb-1.5 block text-sm font-medium">Kode pesanan</label>
                            <input
                                id="order_number"
                                name="order_number"
                                value={form.data.order_number}
                                onChange={(event) => form.setData('order_number', event.target.value)}
                                autoComplete="off"
                                required
                                maxLength={40}
                                className="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm outline-none transition focus:border-slate-500 focus:ring-2 focus:ring-slate-200"
                                placeholder="Contoh: ORD-20261208-001"
                            />
                            {form.errors.order_number ? <p className="mt-1 text-sm text-red-600">{form.errors.order_number}</p> : null}
                        </div>
                        <div>
                            <label htmlFor="contact" className="mb-1.5 block text-sm font-medium">Email atau nomor HP</label>
                            <input
                                id="contact"
                                name="contact"
                                value={form.data.contact}
                                onChange={(event) => form.setData('contact', event.target.value)}
                                autoComplete="off"
                                required
                                maxLength={180}
                                className="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm outline-none transition focus:border-slate-500 focus:ring-2 focus:ring-slate-200"
                                placeholder="Email atau nomor HP saat checkout"
                            />
                            {form.errors.contact ? <p className="mt-1 text-sm text-red-600">{form.errors.contact}</p> : null}
                        </div>
                        {form.errors.lookup ? <p role="alert" className="rounded-lg bg-red-50 p-3 text-sm text-red-700">{form.errors.lookup}</p> : null}
                        <button
                            type="submit"
                            disabled={form.processing}
                            className="w-full rounded-lg bg-slate-900 px-4 py-3 text-sm font-semibold text-white transition hover:bg-slate-700 disabled:cursor-not-allowed disabled:opacity-60"
                        >
                            {form.processing ? 'Memeriksa...' : 'Lacak Pesanan'}
                        </button>
                    </form>
                    <p className="mt-5 text-xs leading-5 text-slate-500">
                        Untuk menjaga privasi, detail pesanan hanya ditampilkan jika kode pesanan dan data kontak cocok.
                    </p>
                </section>
            </main>
        </>
    );
}
