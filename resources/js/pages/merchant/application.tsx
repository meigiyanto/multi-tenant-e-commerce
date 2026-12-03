import { Form, Head } from '@inertiajs/react';
import { Building2, CheckCircle2, Clock3, FileText } from 'lucide-react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import AppLayout from '@/layouts/app-layout';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type { BreadcrumbItem } from '@/types';

type Application = {
    business_name: string;
    business_description: string | null;
    status: string;
    review_notes: string | null;
    reviewed_at: string | null;
} | null;

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Merchant application', href: '/merchant/application' }];

const statusStyles: Record<string, string> = {
    pending: 'border-amber-500/30 bg-amber-500/10 text-amber-700 dark:text-amber-300',
    approved: 'border-emerald-500/30 bg-emerald-500/10 text-emerald-700 dark:text-emerald-300',
    rejected: 'border-destructive/30 bg-destructive/10 text-destructive',
};

export default function MerchantApplication({ application, canApply }: { application: Application; canApply: boolean }) {
    const status = application?.status ?? null;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Merchant application" />
            <div className="flex h-full flex-1 flex-col gap-6 p-4 md:p-6">
                <div className="mx-auto w-full max-w-6xl space-y-6">
                    <div className="flex items-start gap-4">
                        <div className="hidden rounded-xl bg-primary/10 p-3 text-primary sm:block">
                            <Building2 className="size-7" />
                        </div>
                        <div className="min-w-0 flex-1">
                            <Heading title="Become a merchant" description="Submit your business details to request access to a merchant workspace and launch your own storefront." />
                        </div>
                    </div>

                    {application ? (
                        <section className="rounded-xl border bg-card p-5 shadow-sm sm:p-6">
                            <div className="flex flex-wrap items-center justify-between gap-3">
                                <div className="flex items-center gap-2">
                                    <FileText className="size-5 text-muted-foreground" />
                                    <h2 className="font-semibold">Your application</h2>
                                </div>
                                <span
                                    className={`inline-flex items-center gap-1.5 rounded-full border px-3 py-1 text-xs font-semibold capitalize ${statusStyles[status ?? ''] ?? 'border-border bg-muted text-muted-foreground'}`}>
                                    {status === 'approved' ? <CheckCircle2 className="size-3.5" /> : null}
                                    {status === 'pending' ? <Clock3 className="size-3.5" /> : null}
                                    {status}
                                </span>
                            </div>
                            <div className="mt-4 space-y-2">
                                <p className="text-lg font-semibold">{application.business_name}</p>
                                {application.business_description ? <p className="text-sm leading-6 text-muted-foreground">{application.business_description}</p> : null}
                                {application.review_notes ? (
                                    <div className="mt-4 rounded-lg border border-border/70 bg-muted/40 p-4">
                                        <p className="text-sm font-medium">Review notes</p>
                                        <p className="mt-1 text-sm text-muted-foreground">{application.review_notes}</p>
                                    </div>
                                ) : null}
                                {status === 'pending' ? (
                                    <p className="pt-2 text-sm text-muted-foreground">Your application is waiting for review by the platform team. You will be able to create a merchant workspace after approval.</p>
                                ) : null}
                                {status === 'approved' ? <p className="pt-2 text-sm text-muted-foreground">Your application has been approved. You can now create a merchant workspace and set up your store.</p> : null}
                                {status === 'rejected' ? <p className="pt-2 text-sm text-muted-foreground">Your application was not approved. Review the notes above, update your details, and submit it again.</p> : null}
                            </div>
                        </section>
                    ) : null}

                    <div className="grid gap-6 lg:grid-cols-[minmax(0,1.6fr)_minmax(260px,0.8fr)]">
                        {canApply ? (
                            <section className="rounded-xl border bg-card shadow-sm">
                                <div className="border-b px-5 py-4 sm:px-6">
                                    <h2 className="font-semibold">{application ? 'Update your application' : 'Business information'}</h2>
                                    <p className="mt-1 text-sm text-muted-foreground">Tell us a little about the business you want to operate.</p>
                                </div>
                                <Form action="/merchant/application" method="post" className="space-y-5 p-5 sm:p-6">
                                    {({ errors, processing }) => (
                                        <>
                                            <div className="grid gap-2">
                                                <Label htmlFor="business_name">Business name</Label>
                                                <Input id="business_name" name="business_name" defaultValue={application?.business_name ?? ''} placeholder="e.g. Nuvora" required />
                                                <InputError message={errors.business_name} />
                                            </div>
                                            <div className="grid gap-2">
                                                <Label htmlFor="business_description">Business description</Label>
                                                <textarea
                                                    id="business_description"
                                                    name="business_description"
                                                    defaultValue={application?.business_description ?? ''}
                                                    rows={5}
                                                    maxLength={3000}
                                                    placeholder="Describe the products or services you plan to sell, and who your customers are."
                                                    className="w-full resize-y rounded-md border border-input bg-background px-3 py-2 text-sm shadow-sm outline-none transition-colors placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-2 focus-visible:ring-ring/30"
                                                />
                                                <p className="text-xs text-muted-foreground">Up to 3,000 characters.</p>
                                                <InputError message={errors.business_description} />
                                            </div>
                                            <div className="flex flex-col-reverse gap-3 border-t pt-5 sm:flex-row sm:items-center sm:justify-between">
                                                <p className="text-xs leading-5 text-muted-foreground">Your information will be reviewed by the platform team.</p>
                                                <Button type="submit" disabled={processing}>
                                                    {processing ? 'Submitting...' : application ? 'Resubmit application' : 'Submit application'}
                                                </Button>
                                            </div>
                                        </>
                                    )}
                                </Form>
                            </section>
                        ) : (
                            <section className="flex min-h-48 flex-col justify-center rounded-xl border bg-card p-6 shadow-sm">
                                <CheckCircle2 className="size-8 text-emerald-600" />
                                <h2 className="mt-3 font-semibold">Application approved</h2>
                                <p className="mt-1 text-sm leading-6 text-muted-foreground">Your merchant access is ready. Continue to your team settings to create or manage a workspace.</p>
                            </section>
                        )}

                        <aside className="h-fit rounded-xl border bg-muted/20 p-5 sm:p-6">
                            <h2 className="font-semibold">What happens next?</h2>
                            <ol className="mt-5 space-y-5">
                                <li className="flex gap-3">
                                    <span className="flex size-7 shrink-0 items-center justify-center rounded-full bg-primary/10 text-sm font-semibold text-primary">1</span>
                                    <div>
                                        <p className="text-sm font-medium">Submit your application</p>
                                        <p className="mt-1 text-sm leading-5 text-muted-foreground">Provide your business name and a short description.</p>
                                    </div>
                                </li>
                                <li className="flex gap-3">
                                    <span className="flex size-7 shrink-0 items-center justify-center rounded-full bg-primary/10 text-sm font-semibold text-primary">2</span>
                                    <div>
                                        <p className="text-sm font-medium">Platform review</p>
                                        <p className="mt-1 text-sm leading-5 text-muted-foreground">Our platform team reviews the information you submit.</p>
                                    </div>
                                </li>
                                <li className="flex gap-3">
                                    <span className="flex size-7 shrink-0 items-center justify-center rounded-full bg-primary/10 text-sm font-semibold text-primary">3</span>
                                    <div>
                                        <p className="text-sm font-medium">Create your workspace</p>
                                        <p className="mt-1 text-sm leading-5 text-muted-foreground">Once approved, create a team, invite members, and launch your storefront.</p>
                                    </div>
                                </li>
                            </ol>
                        </aside>
                    </div>
                </div>
            </div>
        </AppLayout>
    );
}
