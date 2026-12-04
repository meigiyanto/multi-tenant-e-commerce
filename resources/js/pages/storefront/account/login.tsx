import { Form, Head, Link } from '@inertiajs/react';
import StorefrontShell from '@/layouts/storefront/storefront-shell';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import InputError from '@/components/input-error';

type Props = { store: { name: string }; status?: string };

export default function CustomerLogin({ store, status }: Props) {
    return (
        <StorefrontShell storeName={store.name}>
            <Head title={`Customer login - ${store.name}`} />
            <div className="mx-auto flex min-h-[65vh] w-full max-w-md flex-col justify-center space-y-6 px-6 py-20 sm:py-28">
                <h1 className="text-2xl font-semibold">Customer login</h1>
                {status === 'customer-email-verified' && (
                    <p role="status" className="text-sm text-green-700">
                        Your email address has been verified. You can now log in.
                    </p>
                )}
                {status === 'customer-password-reset' && (
                    <p role="status" className="text-sm">
                        Your password has been reset. You can now log in.
                    </p>
                )}
                <p className="text-sm text-muted-foreground">{store.name}</p>

                <Form action="/account/login" method="post" className="space-y-4">
                    {({ errors, processing }) => (
                        <>
                            <div className="space-y-2">
                                <Label htmlFor="email">Email</Label>
                                <Input id="email" name="email" type="email" required autoComplete="email" />
                                <InputError message={errors.email} />
                            </div>
                            <div className="space-y-2">
                                <Label htmlFor="password">Password</Label>
                                <Input id="password" name="password" type="password" required autoComplete="current-password" />
                                <InputError message={errors.password} />
                            </div>
                            <Button type="submit" disabled={processing} className="w-full">
                                Log in
                            </Button>
                        </>
                    )}
                </Form>
                <p className="text-sm">
                    <Link className="underline" href="/account/forgot-password">
                        {' '}
                        Forgot your password?
                    </Link>
                </p>
                <p className="text-sm">
                    Don't have an account?
                    <Link className="underline" href="/account/register">
                        {' '}
                        Register
                    </Link>
                </p>
            </div>
        </StorefrontShell>
    );
}
