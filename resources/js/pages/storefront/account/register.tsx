import { Head, Form, Link } from '@inertiajs/react';
import StorefrontShell from '@/layouts/storefront/storefront-shell';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import InputError from '@/components/input-error';

type Props = { store: { name: string } };

export default function CustomerRegister({ store }: Props) {
    return (
        <StorefrontShell storeName={store.name}>
            <Head title={`Create customer account - ${store.name}`} />
            <div className="mx-auto flex min-h-[65vh] w-full max-w-md flex-col justify-center space-y-6 px-6 py-20 sm:py-28">
                <h1 className="text-2xl font-semibold">Create customer account</h1>
                <p className="text-sm text-muted-foreground">{store.name}</p>
                <Form action="/account/register" method="post" className="space-y-4">
                    {({ errors, processing }) => (
                        <>
                            <div className="space-y-2">
                                <Label htmlFor="name">Name</Label>
                                <Input id="name" name="name" required autoComplete="name" />
                                <InputError message={errors.name} />
                            </div>
                            <div className="space-y-2">
                                <Label htmlFor="email">Email</Label>
                                <Input id="email" name="email" type="email" required autoComplete="email" />
                                <InputError message={errors.email} />
                            </div>
                            <div className="space-y-2">
                                <Label htmlFor="password">Password</Label>
                                <Input id="password" name="password" type="password" required autoComplete="new-password" />
                                <InputError message={errors.password} />
                            </div>
                            <div className="space-y-2">
                                <Label htmlFor="password_confirmation">Confirm password</Label>
                                <Input id="password_confirmation" name="password_confirmation" type="password" required autoComplete="new-password" />
                                <InputError message={errors.password_confirmation} />
                            </div>
                            <Button type="submit" disabled={processing} className="w-full">
                                Create account
                            </Button>
                        </>
                    )}
                </Form>
                <p className="text-sm">
                    Already have an account?{' '}
                    <Link className="underline" href="/account/login">
                        Log in
                    </Link>
                </p>
            </div>
        </StorefrontShell>
    );
}
