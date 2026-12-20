import { Form, Head, Link } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { ArrowLeft, Save } from 'lucide-react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

type NavigationItem = { label: string; url: string };
type StorefrontSettings = {
    description: string;
    logo_url: string | null;
    banner_url: string | null;
    primary_color: string;
    accent_color: string;
    navigation: NavigationItem[];
    contact: { email: string; phone: string; address: string };
};
type Props = {
    team: { id: number; name: string; slug: string };
    store: {
        id: number;
        name: string;
        slug: string;
        status: string;
        timezone: string;
        currency: string;
        storefront: StorefrontSettings;
        shipping: { origin_destination_id: number; origin_destination_name: string; pickup_name: string; pickup_phone: string; pickup_address: string };
        credentials: {
            midtrans: { configured: boolean; source: string; production: boolean };
            rajaongkir: { configured: boolean; source: string };
            komerce: { configured: boolean; source: string; webhook_secret_configured: boolean; webhook_secret_source: string };
        };
        credential_urls: { midtrans_notification: string; komerce_webhook: string };
    };
};

type ShippingDestination = { id: number; label?: string; province_name?: string; city_name?: string; district_name?: string; subdistrict_name?: string; zip_code?: string };

function destinationLabel(destination: ShippingDestination): string {
    return destination.label || [destination.subdistrict_name, destination.district_name, destination.city_name, destination.province_name, destination.zip_code].filter(Boolean).join(', ');
}

export default function StoreSettings({ team, store }: Props) {
    const baseUrl = `/settings/teams/${team.slug}/stores/${store.id}/settings`;
    const updateUrl = `/settings/teams/${team.slug}/stores/${store.id}`;
    const credentialsUrl = baseUrl + '/credentials';
    const sourceLabel = (source: string) => (source === 'store' ? 'Your store credentials' : source === 'platform' ? 'Platform fallback' : 'Not configured');
    const [destinationQuery, setDestinationQuery] = useState(store.shipping.origin_destination_name);
    const [destinations, setDestinations] = useState<ShippingDestination[]>([]);
    const [selectedDestination, setSelectedDestination] = useState({ id: store.shipping.origin_destination_id, name: store.shipping.origin_destination_name });
    const [destinationLoading, setDestinationLoading] = useState(false);
    const [destinationError, setDestinationError] = useState('');
    useEffect(() => {
        if (destinationQuery.trim().length < 3 || destinationQuery === selectedDestination.name) {
            setDestinations([]);
            return;
        }
        const controller = new AbortController();
        const timer = window.setTimeout(async () => {
            setDestinationLoading(true);
            setDestinationError('');
            try {
                const response = await fetch(baseUrl + '/shipping-destinations?search=' + encodeURIComponent(destinationQuery.trim()), {
                    headers: { Accept: 'application/json' },
                    credentials: 'same-origin',
                    signal: controller.signal,
                });
                const payload = await response.json();
                if (!response.ok) throw new Error(payload.message || 'Unable to search destinations.');
                setDestinations(Array.isArray(payload.data) ? payload.data : []);
            } catch (error) {
                if (!controller.signal.aborted) setDestinationError(error instanceof Error ? error.message : 'Unable to search destinations.');
            } finally {
                if (!controller.signal.aborted) setDestinationLoading(false);
            }
        }, 350);
        return () => {
            window.clearTimeout(timer);
            controller.abort();
        };
    }, [destinationQuery, selectedDestination.name, baseUrl]);
    const navigation = Array.from({ length: 5 }, (_, index) => store.storefront.navigation[index] ?? { label: '', url: '' });

    return (
        <>
            <Head title={'Storefront settings — ' + store.name} />
            <div className="flex flex-col m-2 gap-8">
                <div className="m-2">
                    <Button asChild variant="outline" size="sm" className="ml-0 mb-2">
                        <Link href={baseUrl}>
                            <ArrowLeft /> Go back
                        </Link>
                    </Button>
                    <Heading variant="small" title="Storefront configuration" description={'Customize the public appearance and contact details of ' + store.name + '.'} />
                </div>
                <Form action={updateUrl} method="patch" className="max-w-4xl space-y-8">
                    {({ errors, processing }) => (
                        <>
                            <section className="space-y-5 rounded-xl border p-5">
                                <div>
                                    <h2 className="font-semibold">Store identity</h2>
                                    <p className="text-sm text-muted-foreground">The name is shown in the storefront header and browser title.</p>
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="store-name">Store name</Label>
                                    <Input id="store-name" name="name" defaultValue={store.name} maxLength={255} required />
                                    <InputError message={errors.name} />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="store-slug">Store slug</Label>
                                    <Input id="store-slug" name="slug" defaultValue={store.slug} pattern="[a-z0-9]+(?:-[a-z0-9]+)*" maxLength={255} required />
                                    <p className="text-xs text-muted-foreground">Lowercase letters, numbers, and hyphens. Unique within this Team.</p>
                                    <InputError message={errors.slug} />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="description">Store description</Label>
                                    <textarea
                                        id="description"
                                        name="description"
                                        defaultValue={store.storefront.description}
                                        maxLength={1000}
                                        rows={3}
                                        className="w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs outline-none focus-visible:ring-2 focus-visible:ring-ring"
                                        placeholder="Tell customers what your store offers."
                                    />
                                    <InputError message={errors.description} />
                                </div>
                            </section>
                            <section className="space-y-5 rounded-xl border p-5">
                                <div>
                                    <h2 className="font-semibold">Brand assets</h2>
                                    <p className="text-sm text-muted-foreground">Upload a logo and a wide banner. Images are stored in the public disk.</p>
                                </div>
                                <div className="grid gap-5 sm:grid-cols-2">
                                    <div className="space-y-3">
                                        <Label htmlFor="logo">Store logo</Label>
                                        {store.storefront.logo_url ? (
                                            <img src={store.storefront.logo_url} alt="Current store logo" className="h-20 w-20 rounded-lg border object-contain p-2" />
                                        ) : (
                                            <div className="flex h-20 w-20 items-center justify-center rounded-lg border border-dashed text-xs text-muted-foreground">No logo</div>
                                        )}
                                        <Input id="logo" name="logo" type="file" accept="image/png,image/jpeg,image/webp" />
                                        <p className="text-xs text-muted-foreground">PNG, JPG, or WebP; maximum 5 MB.</p>
                                        <InputError message={errors.logo} />
                                        {store.storefront.logo_url ? (
                                            <label className="flex items-center gap-2 text-sm">
                                                <input type="checkbox" name="remove_logo" value="1" /> Remove current logo
                                            </label>
                                        ) : null}
                                    </div>
                                    <div className="space-y-3">
                                        <Label htmlFor="banner">Store banner</Label>
                                        {store.storefront.banner_url ? (
                                            <img src={store.storefront.banner_url} alt="Current store banner" className="h-20 w-full rounded-lg border object-cover" />
                                        ) : (
                                            <div className="flex h-20 items-center justify-center rounded-lg border border-dashed text-xs text-muted-foreground">No banner</div>
                                        )}
                                        <Input id="banner" name="banner" type="file" accept="image/png,image/jpeg,image/webp" />
                                        <p className="text-xs text-muted-foreground">PNG, JPG, or WebP; maximum 10 MB.</p>
                                        <InputError message={errors.banner} />
                                        {store.storefront.banner_url ? (
                                            <label className="flex items-center gap-2 text-sm">
                                                <input type="checkbox" name="remove_banner" value="1" /> Remove current banner
                                            </label>
                                        ) : null}
                                    </div>
                                </div>
                            </section>
                            <section className="space-y-5 rounded-xl border p-5">
                                <div>
                                    <h2 className="font-semibold">Theme colors</h2>
                                    <p className="text-sm text-muted-foreground">Choose the main brand color and the supporting accent color.</p>
                                </div>
                                <div className="grid gap-5 sm:grid-cols-2">
                                    <div className="grid gap-2">
                                        <Label htmlFor="primary-color">Primary color</Label>
                                        <div className="flex items-center gap-3">
                                            <Input id="primary-color" name="primary_color" type="color" defaultValue={store.storefront.primary_color} className="h-10 w-16 p-1" />
                                            <span className="text-sm text-muted-foreground">{store.storefront.primary_color}</span>
                                        </div>
                                        <InputError message={errors.primary_color} />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="accent-color">Accent color</Label>
                                        <div className="flex items-center gap-3">
                                            <Input id="accent-color" name="accent_color" type="color" defaultValue={store.storefront.accent_color} className="h-10 w-16 p-1" />
                                            <span className="text-sm text-muted-foreground">{store.storefront.accent_color}</span>
                                        </div>
                                        <InputError message={errors.accent_color} />
                                    </div>
                                </div>
                            </section>
                            <section className="space-y-5 rounded-xl border p-5">
                                <div>
                                    <h2 className="font-semibold">Navigation</h2>
                                    <p className="text-sm text-muted-foreground">Add up to five links. Use a relative path such as /about or a full HTTPS URL.</p>
                                </div>
                                {navigation.map((item, index) => (
                                    <div key={index} className="grid gap-3 sm:grid-cols-2">
                                        <div className="grid gap-2">
                                            <Label htmlFor={'nav-label-' + index}>Link {index + 1} label</Label>
                                            <Input id={'nav-label-' + index} name={'navigation[' + index + '][label]'} defaultValue={item.label} maxLength={40} placeholder="About us" />
                                            <InputError message={(errors as Record<string, string>)['navigation.' + index + '.label']} />
                                        </div>
                                        <div className="grid gap-2">
                                            <Label htmlFor={'nav-url-' + index}>Link URL</Label>
                                            <Input id={'nav-url-' + index} name={'navigation[' + index + '][url]'} defaultValue={item.url} maxLength={255} placeholder="/about" />
                                            <InputError message={(errors as Record<string, string>)['navigation.' + index + '.url']} />
                                        </div>
                                    </div>
                                ))}
                            </section>
                            <section className="space-y-5 rounded-xl border p-5">
                                <div>
                                    <h2 className="font-semibold">Shipping origin address</h2>
                                    <p className="text-sm text-muted-foreground">Select the RajaOngkir destination used as the shipping origin for this store. This is separate from the public business address.</p>
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="shipping-origin-search">Search city, district, or postal code</Label>
                                    <Input
                                        id="shipping-origin-search"
                                        value={destinationQuery}
                                        onChange={(event) => {
                                            setDestinationQuery(event.target.value);
                                            setSelectedDestination({ id: 0, name: '' });
                                        }}
                                        placeholder="Type at least 3 characters, e.g. Bandung"
                                        autoComplete="off"
                                    />
                                    {destinationLoading ? <p className="text-xs text-muted-foreground">Searching destinations…</p> : null}
                                    {destinationError ? <p className="text-sm text-destructive">{destinationError}</p> : null}
                                    {destinations.length > 0 ? (
                                        <div className="max-h-60 overflow-y-auto rounded-md border">
                                            {destinations.map((destination) => (
                                                <button
                                                    key={destination.id}
                                                    type="button"
                                                    className="block w-full border-b px-3 py-2 text-left text-sm last:border-b-0 hover:bg-muted"
                                                    onClick={() => {
                                                        const name = destinationLabel(destination);
                                                        setSelectedDestination({ id: Number(destination.id), name });
                                                        setDestinationQuery(name);
                                                        setDestinations([]);
                                                    }}>
                                                    {destinationLabel(destination)}
                                                </button>
                                            ))}
                                        </div>
                                    ) : null}
                                    <input type="hidden" name="shipping[origin_destination_id]" value={selectedDestination.id || ''} />
                                    <input type="hidden" name="shipping[origin_destination_name]" value={selectedDestination.name} />
                                    {selectedDestination.id > 0 ? (
                                        <p className="text-sm text-emerald-600">
                                            Selected shipping origin: {selectedDestination.name} (ID: {selectedDestination.id})
                                        </p>
                                    ) : (
                                        <p className="text-xs text-muted-foreground">No shipping origin selected. Shipping quotes will remain unavailable until you select a destination.</p>
                                    )}
                                    <InputError message={(errors as Record<string, string>)['shipping.origin_destination_id']} />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="shipping-pickup-name">Pickup shipper name</Label>
                                    <Input id="shipping-pickup-name" name="shipping[pickup_name]" defaultValue={store.shipping.pickup_name} maxLength={255} placeholder="Name printed on the shipping label" />
                                    <InputError message={(errors as Record<string, string>)['shipping.pickup_name']} />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="shipping-pickup-phone">Pickup phone</Label>
                                    <Input id="shipping-pickup-phone" name="shipping[pickup_phone]" defaultValue={store.shipping.pickup_phone} maxLength={30} placeholder="081234567890" />
                                    <p className="text-xs text-muted-foreground">Indonesian number starting with 0 or 62; couriers reject the +62 form.</p>
                                    <InputError message={(errors as Record<string, string>)['shipping.pickup_phone']} />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="shipping-pickup-address">Pickup address</Label>
                                    <textarea
                                        id="shipping-pickup-address"
                                        name="shipping[pickup_address]"
                                        defaultValue={store.shipping.pickup_address}
                                        maxLength={500}
                                        rows={2}
                                        className="w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs outline-none focus-visible:ring-2 focus-visible:ring-ring"
                                        placeholder="Full address where the courier picks up parcels"
                                    />
                                    <p className="text-xs text-muted-foreground">Required for automatic courier booking; manual shipment recording works without it.</p>
                                    <InputError message={(errors as Record<string, string>)['shipping.pickup_address']} />
                                </div>
                            </section>
                            <section className="space-y-5 rounded-xl border p-5">
                                <div>
                                    <h2 className="font-semibold">Contact information</h2>
                                    <p className="text-sm text-muted-foreground">Displayed in the public storefront footer.</p>
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="contact-email">Contact email</Label>
                                    <Input id="contact-email" name="contact[email]" type="email" defaultValue={store.storefront.contact.email} maxLength={255} placeholder="hello@example.com" />
                                    <InputError message={(errors as Record<string, string>)['contact.email']} />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="contact-phone">Phone / WhatsApp</Label>
                                    <Input id="contact-phone" name="contact[phone]" defaultValue={store.storefront.contact.phone} maxLength={40} placeholder="+62 812 3456 7890" />
                                    <InputError message={(errors as Record<string, string>)['contact.phone']} />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="contact-address">Business address</Label>
                                    <textarea
                                        id="contact-address"
                                        name="contact[address]"
                                        defaultValue={store.storefront.contact.address}
                                        maxLength={500}
                                        rows={2}
                                        className="w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs outline-none focus-visible:ring-2 focus-visible:ring-ring"
                                        placeholder="Street, city, province"
                                    />
                                    <InputError message={(errors as Record<string, string>)['contact.address']} />
                                </div>
                            </section>
                            <section className="space-y-5 rounded-xl border p-5">
                                <div>
                                    <h2 className="font-semibold">Regional settings</h2>
                                    <p className="text-sm text-muted-foreground">Used for store operations and currency display.</p>
                                </div>
                                <div className="grid gap-5 sm:grid-cols-2">
                                    <div className="grid gap-2">
                                        <Label htmlFor="store-timezone">Timezone</Label>
                                        <Input id="store-timezone" name="timezone" defaultValue={store.timezone} required />
                                        <InputError message={errors.timezone} />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="store-currency">Currency</Label>
                                        <Input id="store-currency" name="currency" defaultValue={store.currency} minLength={3} maxLength={3} required />
                                        <p className="text-xs text-muted-foreground">Three-letter currency code, such as IDR or USD.</p>
                                        <InputError message={errors.currency} />
                                    </div>
                                </div>
                            </section>
                            <div className="flex flex-wrap items-center gap-3">
                                <Button type="submit" disabled={processing}>
                                    <Save /> {processing ? 'Saving…' : 'Save storefront configuration'}
                                </Button>
                                <Button asChild type="button" variant="outline">
                                    <Link href={baseUrl}>Cancel</Link>
                                </Button>
                            </div>
                        </>
                    )}
                </Form>

                <section className="max-w-4xl space-y-5 rounded-xl border p-5">
                    <div>
                        <h2 className="font-semibold">Payment credentials (Midtrans)</h2>
                        <p className="text-sm text-muted-foreground">
                            Status: <span className="font-medium text-foreground">{sourceLabel(store.credentials.midtrans.source)}</span>
                            {store.credentials.midtrans.configured ? (store.credentials.midtrans.production ? ' · production keys' : ' · sandbox keys') : ''}
                        </p>
                        {store.credentials.midtrans.source === 'platform' ? (
                            <p className="mt-2 rounded-md border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-900 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-100">
                                This store has no Midtrans keys of its own, so payments settle to the <strong>platform</strong> Midtrans account, not to you. Save your own keys below to settle to your account.
                            </p>
                        ) : null}
                        <p className="mt-2 text-xs text-muted-foreground">
                            Keys are stored encrypted and are never shown again. Leave a field blank to keep the saved value; type a new key to rotate it. Set this Payment Notification URL in your Midtrans dashboard:{' '}
                            <span className="font-mono">{store.credential_urls.midtrans_notification}</span>
                        </p>
                    </div>
                    <Form action={credentialsUrl + '/midtrans'} method="patch" className="space-y-5">
                        {({ errors, processing }) => (
                            <>
                                <div className="grid gap-2">
                                    <Label htmlFor="midtrans-server-key">Server Key</Label>
                                    <Input
                                        id="midtrans-server-key"
                                        name="midtrans_server_key"
                                        type="password"
                                        autoComplete="new-password"
                                        placeholder={store.credentials.midtrans.source === 'store' ? 'Saved — leave blank to keep' : 'SB-Mid-server-… or Mid-server-…'}
                                    />
                                    <InputError message={errors.midtrans_server_key} />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="midtrans-client-key">Client Key</Label>
                                    <Input
                                        id="midtrans-client-key"
                                        name="midtrans_client_key"
                                        type="password"
                                        autoComplete="new-password"
                                        placeholder={store.credentials.midtrans.source === 'store' ? 'Saved — leave blank to keep' : 'SB-Mid-client-… or Mid-client-…'}
                                    />
                                    <InputError message={errors.midtrans_client_key} />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="midtrans-signature-secret">Signature Secret Key</Label>
                                    <Input
                                        id="midtrans-signature-secret"
                                        name="midtrans_signature_secret_key"
                                        type="password"
                                        autoComplete="new-password"
                                        placeholder={store.credentials.midtrans.source === 'store' ? 'Saved — leave blank to keep' : 'Signature secret from Midtrans Access Keys'}
                                    />
                                    <InputError message={errors.midtrans_signature_secret_key} />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="midtrans-production">Key environment</Label>
                                    <select
                                        id="midtrans-production"
                                        name="midtrans_production"
                                        defaultValue={store.credentials.midtrans.source === 'store' ? (store.credentials.midtrans.production ? '1' : '0') : ''}
                                        required
                                        className="h-9 w-full rounded-md border border-input bg-transparent px-3 py-1 text-sm shadow-xs outline-none focus-visible:ring-2 focus-visible:ring-ring">
                                        <option value="" disabled>
                                            Choose sandbox or production
                                        </option>
                                        <option value="0">Sandbox keys</option>
                                        <option value="1">Production keys</option>
                                    </select>
                                    <InputError message={errors.midtrans_production} />
                                </div>
                                <Button type="submit" disabled={processing}>
                                    <Save /> {processing ? 'Saving…' : 'Save Midtrans credentials'}
                                </Button>
                            </>
                        )}
                    </Form>
                    {store.credentials.midtrans.source === 'store' ? (
                        <Form
                            action={credentialsUrl + '/midtrans'}
                            method="delete"
                            onSubmit={(event) => {
                                if (!window.confirm('Remove your Midtrans keys? This store will fall back to the platform Midtrans account and payments will settle to the platform.')) event.preventDefault();
                            }}>
                            {({ processing }) => (
                                <Button type="submit" variant="destructive" disabled={processing}>
                                    Remove my Midtrans keys (use platform fallback)
                                </Button>
                            )}
                        </Form>
                    ) : null}
                </section>
                <section className="max-w-4xl space-y-5 rounded-xl border p-5">
                    <div>
                        <h2 className="font-semibold">Shipping credentials (RajaOngkir &amp; Komerce)</h2>
                        <p className="text-sm text-muted-foreground">
                            RajaOngkir rates: <span className="font-medium text-foreground">{sourceLabel(store.credentials.rajaongkir.source)}</span>
                            {' · '}Komerce booking: <span className="font-medium text-foreground">{sourceLabel(store.credentials.komerce.source)}</span>
                            {' · '}Webhook secret: <span className="font-medium text-foreground">{sourceLabel(store.credentials.komerce.webhook_secret_source)}</span>
                        </p>
                        {store.credentials.rajaongkir.source === 'platform' || store.credentials.komerce.source === 'platform' ? (
                            <p className="mt-2 rounded-md border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-900 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-100">
                                Groups still on the platform fallback use the <strong>platform</strong> API quota and Komerce balance. Save your own keys below so usage and courier charges are yours.
                            </p>
                        ) : null}
                        <p className="mt-2 text-xs text-muted-foreground">
                            Keys are stored encrypted and are never shown again. Leave a field blank to keep the saved value. Register this webhook URL with Komerce, replacing the placeholder with the secret you save
                            below: <span className="font-mono">{store.credential_urls.komerce_webhook}</span>
                        </p>
                    </div>
                    <Form action={credentialsUrl + '/shipping'} method="patch" className="space-y-5">
                        {({ errors, processing }) => (
                            <>
                                <div className="grid gap-2">
                                    <Label htmlFor="rajaongkir-api-key">RajaOngkir Shipping Cost API key</Label>
                                    <Input
                                        id="rajaongkir-api-key"
                                        name="rajaongkir_api_key"
                                        type="password"
                                        autoComplete="new-password"
                                        placeholder={store.credentials.rajaongkir.source === 'store' ? 'Saved — leave blank to keep' : 'Shipping Cost key from the Komerce dashboard'}
                                    />
                                    <InputError message={errors.rajaongkir_api_key} />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="komerce-api-key">Komerce Shipping Delivery API key</Label>
                                    <Input
                                        id="komerce-api-key"
                                        name="komerce_api_key"
                                        type="password"
                                        autoComplete="new-password"
                                        placeholder={store.credentials.komerce.source === 'store' ? 'Saved — leave blank to keep' : 'Shipping Delivery key (Enterprise) from the Komerce dashboard'}
                                    />
                                    <InputError message={errors.komerce_api_key} />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="komerce-webhook-secret">Komerce webhook secret (you choose it)</Label>
                                    <Input
                                        id="komerce-webhook-secret"
                                        name="komerce_webhook_secret"
                                        type="password"
                                        autoComplete="new-password"
                                        placeholder={store.credentials.komerce.webhook_secret_source === 'store' ? 'Saved — leave blank to keep' : 'At least 16 URL-safe characters'}
                                    />
                                    <p className="text-xs text-muted-foreground">This secret goes in the webhook URL path above. Keep a copy; it cannot be shown again here.</p>
                                    <InputError message={errors.komerce_webhook_secret} />
                                </div>
                                <Button type="submit" disabled={processing}>
                                    <Save /> {processing ? 'Saving…' : 'Save shipping credentials'}
                                </Button>
                            </>
                        )}
                    </Form>
                    {store.credentials.rajaongkir.source === 'store' || store.credentials.komerce.source === 'store' || store.credentials.komerce.webhook_secret_source === 'store' ? (
                        <Form
                            action={credentialsUrl + '/shipping'}
                            method="delete"
                            onSubmit={(event) => {
                                if (!window.confirm('Remove your shipping keys? This store will fall back to the platform shipping keys and Komerce balance.')) event.preventDefault();
                            }}>
                            {({ processing }) => (
                                <Button type="submit" variant="destructive" disabled={processing}>
                                    Remove my shipping keys (use platform fallback)
                                </Button>
                            )}
                        </Form>
                    ) : null}
                </section>
                <section className="max-w-4xl rounded-xl border p-5">
                    <h2 className="font-semibold">Store status</h2>
                    <p className="mt-1 text-sm text-muted-foreground">
                        Current status: <span className="font-medium capitalize text-foreground">{store.status}</span>.
                    </p>
                    <p className="mt-2 text-sm text-muted-foreground">Activation and suspension remain controlled by the Store lifecycle flow.</p>
                </section>
            </div>
        </>
    );
}

StoreSettings.layout = (props: { team: { name: string; slug: string }; store: { name: string; id: number } }) => ({
    breadcrumbs: [
        { title: 'Teams', href: '/settings/teams' },
        { title: props.team.name, href: '/settings/teams/' + props.team.slug },
        {
            title: 'Stores',
            href: '/settings/teams/' + props.team.slug + '/stores',
        },
        {
            title: props.store.name,
            href: '/settings/teams/' + props.team.slug + '/stores/' + props.store.id,
        },
        {
            title: 'Storefront',
            href: '/settings/teams/' + props.team.slug + '/stores/' + props.store.id + '/settings',
        },
    ],
});
