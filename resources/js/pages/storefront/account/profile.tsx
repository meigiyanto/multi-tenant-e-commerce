import { router, useForm } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import type { FormEvent } from 'react';
import { toast } from 'sonner';
import CustomerAccountLayout from '@/layouts/storefront/customer-account-layout';

type ProfileData = { name: string; email: string };
type CustomerAddress = {
    id: number;
    label: string;
    type: 'home' | 'office';
    recipient_name: string;
    phone: string;
    address: string;
    city: string;
    province: string;
    postal_code: string | null;
    shipping_destination_id: number | null;
    shipping_destination_label: string | null;
    is_default: boolean;
};
type Destination = {
    id: number;
    label: string;
    province_name?: string;
    city_name?: string;
    province?: string;
    city?: string;
    zip_code?: string;
};
type Props = {
    store: { name: string };
    profile: ProfileData;
    avatar_url: string | null;
    addresses: CustomerAddress[];
};

const inputClass = 'h-11 w-full rounded-md border border-black/15 px-3 text-sm outline-none focus:border-slate-500';
const labelClass = 'mb-1.5 block text-sm font-medium';

export default function CustomerProfile({ store, profile, avatar_url, addresses }: Props) {
    const profileForm = useForm({
        name: profile.name,
        email: profile.email,
        avatar: null as File | null,
        current_password: '',
        password: '',
        password_confirmation: '',
    });
    const [editingAddressId, setEditingAddressId] = useState<number | null>(null);
    const [avatarPreview, setAvatarPreview] = useState<string | null>(null);
    useEffect(() => {
        if (!profileForm.data.avatar) { setAvatarPreview(null); return; }
        const previewUrl = URL.createObjectURL(profileForm.data.avatar);
        setAvatarPreview(previewUrl);
        return () => URL.revokeObjectURL(previewUrl);
    }, [profileForm.data.avatar]);
    const addressForm = useForm({
        label: '',
        type: 'home' as 'home' | 'office',
        recipient_name: profile.name,
        phone: '',
        address: '',
        city: '',
        province: '',
        postal_code: '',
        shipping_destination_id: '' as string,
        shipping_destination_label: '',
        is_default: addresses.length === 0,
    });
    const [destinationQuery, setDestinationQuery] = useState('');
    const [destinations, setDestinations] = useState<Destination[]>([]);
    const [destinationError, setDestinationError] = useState('');
    useEffect(() => {
        if (addressForm.data.shipping_destination_id || destinationQuery.trim().length < 3) {
            setDestinations([]);
            return;
        }
        const timer = window.setTimeout(async () => {
            try {
                const response = await fetch('/shipping/destinations?search=' + encodeURIComponent(destinationQuery), {
                    headers: { Accept: 'application/json' },
                });
                const payload = await response.json();
                if (!response.ok) throw new Error(payload.message || 'Failed to search destinations.');
                setDestinations(payload.data || []);
                setDestinationError('');
            } catch (error) {
                setDestinationError(error instanceof Error ? error.message : 'Failed to search destinations.');
            }
        }, 350);
        return () => window.clearTimeout(timer);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [destinationQuery, addressForm.data.shipping_destination_id]);
    const selectDestination = (destination: Destination) => {
        addressForm.setData((data) => ({
            ...data,
            shipping_destination_id: String(destination.id),
            shipping_destination_label: destination.label,
            city: destination.city_name || destination.city || data.city,
            province: destination.province_name || destination.province || data.province,
            postal_code: data.postal_code || destination.zip_code || '',
        }));
        setDestinationQuery(destination.label);
        setDestinations([]);
    };
    const submitProfile = (event: FormEvent) => {
        event.preventDefault();
        profileForm.transform((data) => ({ ...data, _method: 'patch' }));
        profileForm.post('/account/profile', {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => profileForm.reset('avatar'),
            onError: () => toast.error('Unable to update your profile. Please check the highlighted fields.'),
        });
    };
    const submitAddress = (event: FormEvent) => {
        event.preventDefault();
        const options = { preserveScroll: true, onSuccess: () => { addressForm.reset(); addressForm.setData('is_default', false); setEditingAddressId(null); setDestinationQuery(''); }, onError: () => toast.error('Unable to save this address. Please check the highlighted fields.') };
        if (editingAddressId) addressForm.patch('/account/addresses/' + editingAddressId, options);
        else addressForm.post('/account/addresses', options);
    };
    const editAddress = (address: CustomerAddress) => {
        setEditingAddressId(address.id);
        addressForm.setData({ label: address.label, type: address.type, recipient_name: address.recipient_name, phone: address.phone, address: address.address, city: address.city, province: address.province, postal_code: address.postal_code ?? '', shipping_destination_id: address.shipping_destination_id ? String(address.shipping_destination_id) : '', shipping_destination_label: address.shipping_destination_label ?? '', is_default: address.is_default });
        setDestinationQuery(address.shipping_destination_label ?? '');
    };

    return (
        <CustomerAccountLayout title="My profile" storeName={store.name}>
            <div className="space-y-7">
                <form onSubmit={submitProfile} className="space-y-5 rounded-lg border border-black/10 bg-white p-5 sm:p-7">
                    <div>
                        <h2 className="font-semibold">Personal information</h2>
                        <p className="mt-1 text-sm text-slate-500">Manage your contact details and profile photo.</p>
                    </div>
                    <div className="flex items-center gap-4">
                        {(avatarPreview || avatar_url) ? (
                            <img key={avatarPreview ?? avatar_url ?? 'avatar'} src={avatarPreview ?? avatar_url ?? undefined} alt="Profile photo" className="h-20 w-20 rounded-full border border-black/10 object-cover" />
                        ) : (
                            <div className="flex h-20 w-20 items-center justify-center rounded-full bg-slate-100 text-2xl font-semibold text-slate-500">{profile.name.slice(0, 1).toUpperCase()}</div>
                        )}
                        <div className="min-w-0 flex-1">
                            <label htmlFor="avatar" className={labelClass}>
                                Profile photo
                            </label>
                            <input
                                id="avatar"
                                type="file"
                                accept="image/jpeg,image/png,image/webp"
                                onChange={(event) => profileForm.setData('avatar', event.target.files?.[0] ?? null)}
                                className="block w-full text-sm file:mr-3 file:rounded-md file:border-0 file:bg-slate-100 file:px-3 file:py-2 file:text-sm file:font-medium"
                            />
                            <p className="mt-1 text-xs text-slate-500">JPG, PNG, or WebP. Maximum 2 MB.</p>
                            {profileForm.errors.avatar ? <p className="mt-1 text-xs text-rose-600">{profileForm.errors.avatar}</p> : null}
                        </div>
                    </div>
                    <div>
                        <label htmlFor="name" className={labelClass}>
                            Full name
                        </label>
                        <input id="name" value={profileForm.data.name} onChange={(event) => profileForm.setData('name', event.target.value)} required autoComplete="name" className={inputClass} />
                        {profileForm.errors.name ? <p className="mt-1 text-xs text-rose-600">{profileForm.errors.name}</p> : null}
                    </div>
                    <div>
                        <label htmlFor="email" className={labelClass}>
                            Email address
                        </label>
                        <input id="email" type="email" value={profileForm.data.email} onChange={(event) => profileForm.setData('email', event.target.value)} required autoComplete="email" className={inputClass} />
                        {profileForm.errors.email ? <p className="mt-1 text-xs text-rose-600">{profileForm.errors.email}</p> : null}
                    </div>
                    <div className="border-t border-black/5 pt-5">
                        <h2 className="font-semibold">Change password</h2>
                        <p className="mt-1 text-sm text-slate-500">Leave these fields blank if you do not want to change your password.</p>
                    </div>
                    <div>
                        <label htmlFor="current_password" className={labelClass}>
                            Current password
                        </label>
                        <input
                            id="current_password"
                            type="password"
                            value={profileForm.data.current_password}
                            onChange={(event) => profileForm.setData('current_password', event.target.value)}
                            autoComplete="current-password"
                            className={inputClass}
                        />
                        {profileForm.errors.current_password ? <p className="mt-1 text-xs text-rose-600">{profileForm.errors.current_password}</p> : null}
                    </div>
                    <div>
                        <label htmlFor="password" className={labelClass}>
                            New password
                        </label>
                        <input
                            id="password"
                            type="password"
                            value={profileForm.data.password}
                            onChange={(event) => profileForm.setData('password', event.target.value)}
                            autoComplete="new-password"
                            className={inputClass}
                        />
                        {profileForm.errors.password ? <p className="mt-1 text-xs text-rose-600">{profileForm.errors.password}</p> : null}
                    </div>
                    <div>
                        <label htmlFor="password_confirmation" className={labelClass}>
                            Confirm new password
                        </label>
                        <input
                            id="password_confirmation"
                            type="password"
                            value={profileForm.data.password_confirmation}
                            onChange={(event) => profileForm.setData('password_confirmation', event.target.value)}
                            autoComplete="new-password"
                            className={inputClass}
                        />
                    </div>
                    <button type="submit" disabled={profileForm.processing} className="rounded-md bg-slate-900 px-5 py-3 text-sm font-semibold text-white disabled:opacity-50">
                        {profileForm.processing ? 'Saving...' : 'Save profile'}
                    </button>
                </form>

                <section className="space-y-5 rounded-lg border border-black/10 bg-white p-5 sm:p-7">
                    <div>
                        <h2 className="font-semibold">My addresses</h2>
                        <p className="mt-1 text-sm text-slate-500">Save home and office addresses. Your default address is used for courier delivery at checkout.</p>
                    </div>
                    {addresses.length ? (
                        <div className="space-y-3">
                            {addresses.map((address) => (
                                <article key={address.id} className="rounded-md border border-black/10 p-4">
                                    <div className="flex flex-wrap items-start justify-between gap-3">
                                        <div>
                                            <div className="flex flex-wrap items-center gap-2">
                                                <h3 className="font-semibold">{address.label}</h3>
                                                <span className="rounded-full bg-slate-100 px-2.5 py-1 text-xs text-slate-600">{address.type === 'home' ? 'Home' : 'Office'}</span>
                                                {address.is_default ? <span className="rounded-full bg-emerald-50 px-2.5 py-1 text-xs font-medium text-emerald-700">Default shipping address</span> : null}
                                            </div>
                                            <p className="mt-2 text-sm font-medium">
                                                {address.recipient_name} · {address.phone}
                                            </p>
                                            <p className="mt-1 whitespace-pre-line text-sm text-slate-600">{address.address}</p>
                                            <p className="mt-1 text-sm text-slate-600">{[address.city, address.province, address.postal_code].filter(Boolean).join(', ')}</p>
                                            {address.shipping_destination_label ? <p className="mt-1 text-xs text-slate-500">Courier destination: {address.shipping_destination_label}</p> : <p className="mt-1 text-xs text-amber-700">No courier destination saved yet — you will be asked to select one at checkout.</p>}
                                        </div>
                                        <div className="flex shrink-0 flex-wrap gap-2">
                                            <button type="button" onClick={() => editAddress(address)} className="rounded-md border border-black/15 px-3 py-2 text-xs font-medium hover:bg-slate-50">Edit</button>
                                            {!address.is_default ? (
                                                <button
                                                    type="button"
                                                    onClick={() =>
                                                        router.put(
                                                            '/account/addresses/' + address.id + '/default',
                                                            {},
                                                            {
                                                                preserveScroll: true,
                                                                onError: () => toast.error('Unable to update the default address.'),
                                                            },
                                                        )
                                                    }
                                                    className="rounded-md border border-black/15 px-3 py-2 text-xs font-medium hover:bg-slate-50">
                                                    Set as default
                                                </button>
                                            ) : null}
                                            {!address.is_default ? (
                                                <button
                                                    type="button"
                                                    onClick={() => {
                                                        if (window.confirm('Delete this address?'))
                                                            router.delete('/account/addresses/' + address.id, {
                                                                preserveScroll: true,
                                                                onError: () => toast.error('Unable to delete this address.'),
                                                            });
                                                    }}
                                                    className="rounded-md border border-rose-200 px-3 py-2 text-xs font-medium text-rose-700 hover:bg-rose-50">
                                                    Delete
                                                </button>
                                            ) : null}
                                        </div>
                                    </div>
                                </article>
                            ))}
                        </div>
                    ) : (
                        <p className="rounded-md bg-slate-50 p-4 text-sm text-slate-500">No saved addresses yet. Add an address to continue to checkout.</p>
                    )}
                    <div className="border-t border-black/5 pt-5">
                        <h3 className="font-semibold">{editingAddressId ? 'Edit address' : 'Add a new address'}</h3>
                    </div>
                    <form onSubmit={submitAddress} className="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label htmlFor="address_label" className={labelClass}>
                                Address label
                            </label>
                            <input
                                id="address_label"
                                value={addressForm.data.label}
                                onChange={(event) => addressForm.setData('label', event.target.value)}
                                placeholder="For example: Home, Jakarta Office"
                                required
                                className={inputClass}
                            />
                            {addressForm.errors.label ? <p className="mt-1 text-xs text-rose-600">{addressForm.errors.label}</p> : null}
                        </div>
                        <div>
                            <label htmlFor="address_type" className={labelClass}>
                                Address type
                            </label>
                            <select id="address_type" value={addressForm.data.type} onChange={(event) => addressForm.setData('type', event.target.value as 'home' | 'office')} className={inputClass}>
                                <option value="home">Home</option>
                                <option value="office">Office</option>
                            </select>
                        </div>
                        <div>
                            <label htmlFor="recipient_name" className={labelClass}>
                                Recipient name
                            </label>
                            <input id="recipient_name" value={addressForm.data.recipient_name} onChange={(event) => addressForm.setData('recipient_name', event.target.value)} required className={inputClass} />
                            {addressForm.errors.recipient_name ? <p className="mt-1 text-xs text-rose-600">{addressForm.errors.recipient_name}</p> : null}
                        </div>
                        <div>
                            <label htmlFor="address_phone" className={labelClass}>
                                Recipient phone number
                            </label>
                            <input id="address_phone" value={addressForm.data.phone} onChange={(event) => addressForm.setData('phone', event.target.value)} required className={inputClass} />
                            {addressForm.errors.phone ? <p className="mt-1 text-xs text-rose-600">{addressForm.errors.phone}</p> : null}
                        </div>
                        <div className="sm:col-span-2">
                            <label htmlFor="street_address" className={labelClass}>
                                Full address
                            </label>
                            <textarea
                                id="street_address"
                                value={addressForm.data.address}
                                onChange={(event) => addressForm.setData('address', event.target.value)}
                                rows={3}
                                required
                                className="w-full rounded-md border border-black/15 px-3 py-2.5 text-sm outline-none focus:border-slate-500"
                                placeholder="Street name, house number, neighborhood, and district"
                            />
                            {addressForm.errors.address ? <p className="mt-1 text-xs text-rose-600">{addressForm.errors.address}</p> : null}
                        </div>
                        <div>
                            <label htmlFor="city" className={labelClass}>
                                City / Regency
                            </label>
                            <input id="city" value={addressForm.data.city} onChange={(event) => addressForm.setData('city', event.target.value)} required className={inputClass} />
                            {addressForm.errors.city ? <p className="mt-1 text-xs text-rose-600">{addressForm.errors.city}</p> : null}
                        </div>
                        <div>
                            <label htmlFor="province" className={labelClass}>
                                Province
                            </label>
                            <input id="province" value={addressForm.data.province} onChange={(event) => addressForm.setData('province', event.target.value)} required className={inputClass} />
                            {addressForm.errors.province ? <p className="mt-1 text-xs text-rose-600">{addressForm.errors.province}</p> : null}
                        </div>
                        <div className="relative sm:col-span-2">
                            <label htmlFor="shipping_destination" className={labelClass}>
                                Courier destination city / district
                            </label>
                            <input
                                id="shipping_destination"
                                value={destinationQuery}
                                onChange={(event) => {
                                    setDestinationQuery(event.target.value);
                                    addressForm.setData((data) => ({ ...data, shipping_destination_id: '', shipping_destination_label: '' }));
                                }}
                                placeholder="Search city, district, or postal code"
                                autoComplete="off"
                                className={inputClass}
                            />
                            {destinations.length ? (
                                <div className="absolute z-20 mt-1 max-h-56 w-full overflow-y-auto rounded-md border border-black/10 bg-white shadow-lg">
                                    {destinations.map((destination) => (
                                        <button key={destination.id} type="button" onClick={() => selectDestination(destination)} className="block w-full border-b border-black/5 px-3 py-2.5 text-left text-sm last:border-0 hover:bg-slate-50">
                                            {destination.label}
                                        </button>
                                    ))}
                                </div>
                            ) : null}
                            {addressForm.data.shipping_destination_id ? <p className="mt-1 text-xs text-emerald-700">Saved with this address and prefilled at checkout.</p> : <p className="mt-1 text-xs text-slate-500">Optional now; selecting it here makes checkout faster.</p>}
                            {destinationError ? <p className="mt-1 text-xs text-rose-600">{destinationError}</p> : null}
                            {addressForm.errors.shipping_destination_id ? <p className="mt-1 text-xs text-rose-600">{addressForm.errors.shipping_destination_id}</p> : null}
                        </div>
                        <div>
                            <label htmlFor="postal_code" className={labelClass}>
                                Postal code
                            </label>
                            <input id="postal_code" value={addressForm.data.postal_code} onChange={(event) => addressForm.setData('postal_code', event.target.value)} className={inputClass} />
                            {addressForm.errors.postal_code ? <p className="mt-1 text-xs text-rose-600">{addressForm.errors.postal_code}</p> : null}
                        </div>
                        <div className="flex items-center gap-2 self-end pb-2">
                            <input
                                id="is_default"
                                type="checkbox"
                                checked={addressForm.data.is_default}
                                onChange={(event) => addressForm.setData('is_default', event.target.checked)}
                                className="h-4 w-4 rounded border-slate-300"
                            />
                            <label htmlFor="is_default" className="text-sm">
                                Set as default shipping address
                            </label>
                        </div>
                        <div className="sm:col-span-2">
                            <button type="submit" disabled={addressForm.processing} className="rounded-md bg-slate-900 px-5 py-3 text-sm font-semibold text-white disabled:opacity-50">
                                {addressForm.processing ? 'Saving...' : editingAddressId ? 'Save changes' : 'Add address'}
                            </button>
                        </div>
                        {editingAddressId ? <button type="button" onClick={() => { setEditingAddressId(null); addressForm.reset(); setDestinationQuery(''); }} className="rounded-md border border-black/15 px-5 py-3 text-sm font-semibold">Cancel editing</button> : null}
                    </form>
                </section>
            </div>
        </CustomerAccountLayout>
    );
}
