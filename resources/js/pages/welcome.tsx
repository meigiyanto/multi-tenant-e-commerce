import { Head, Link, usePage } from '@inertiajs/react';
import { ArrowRight, BarChart3, Check, ChevronRight, Globe2, Layers3, LockKeyhole, Package, ShoppingBag, Store, Users, Zap } from 'lucide-react';

type WelcomePageProps = {
    auth: { user: { name: string; email: string } | null };
    currentTeam?: { slug: string; name?: string } | null;
};

const features = [
    {
        icon: Store,
        title: 'Your own online store',
        description: 'Launch a branded storefront with its own domain, products, and customer experience.',
    },
    {
        icon: Layers3,
        title: 'Multi-store management',
        description: 'Manage multiple stores and teams from one platform without mixing their data.',
    },
    {
        icon: Package,
        title: 'Products and inventory',
        description: 'Organize your catalog, manage stock, and keep product information in one place.',
    },
    {
        icon: ShoppingBag,
        title: 'Orders and payments',
        description: 'Handle customer orders, checkout, and payment workflows from your dashboard.',
    },
    {
        icon: Users,
        title: 'Team collaboration',
        description: 'Invite team members and give them access to the stores they help operate.',
    },
    {
        icon: BarChart3,
        title: 'Business overview',
        description: 'Keep track of store activity and important operations as your business grows.',
    },
];

const steps = [
    {
        number: '01',
        title: 'Create your account',
        description: 'Sign up and submit your merchant application to get started.',
    },
    {
        number: '02',
        title: 'Set up your store',
        description: 'Choose your store identity, configure its domain, and add your products.',
    },
    {
        number: '03',
        title: 'Start selling',
        description: 'Publish your storefront and manage orders from your platform dashboard.',
    },
];

export default function Welcome() {
    const { auth, currentTeam } = usePage().props as unknown as WelcomePageProps;
    const dashboardUrl = currentTeam?.slug ? `/${currentTeam.slug}/dashboard` : '/merchant/application';
    const primaryHref = auth.user ? dashboardUrl : '/register';

    return (
        <>
            <Head title="Multi-tenant commerce platform" />
            <div className="min-h-screen overflow-hidden bg-white text-slate-900">
                <header className="relative z-10 border-b border-slate-100 bg-white/95">
                    <div className="mx-auto flex h-[76px] max-w-7xl items-center justify-between px-5 sm:px-8">
                        <Link href="/" className="flex items-center gap-3" aria-label="Multi-tenant Commerce home">
                            <span className="flex h-10 w-10 items-center justify-center rounded-xl bg-indigo-600 text-white shadow-lg shadow-indigo-200">
                                <Store className="h-5 w-5" />
                            </span>
                            <span className="text-xl font-extrabold tracking-tight text-slate-950">Multi-tenant Commerce</span>
                        </Link>
                        <nav className="hidden items-center gap-8 text-sm font-semibold text-slate-600 md:flex">
                            <a href="#features" className="transition hover:text-indigo-600">
                                Features
                            </a>
                            <a href="#how-it-works" className="transition hover:text-indigo-600">
                                How it works
                            </a>
                            <a href="#platform" className="transition hover:text-indigo-600">
                                Platform
                            </a>
                        </nav>
                        <div className="flex items-center gap-3">
                            {auth.user ? (
                                <Link
                                    href={dashboardUrl}
                                    className="inline-flex items-center gap-2 rounded-lg bg-indigo-600 px-4 py-2.5 text-sm font-bold text-white shadow-md shadow-indigo-200 transition hover:bg-indigo-700">
                                    Dashboard <ArrowRight className="h-4 w-4" />
                                </Link>
                            ) : (
                                <>
                                    <Link href="/platform/login" className="hidden rounded-lg px-3 py-2.5 text-sm font-bold text-slate-600 transition hover:text-indigo-600 sm:inline-flex">
                                        Sign in
                                    </Link>
                                    <Link
                                        href="/register"
                                        className="inline-flex items-center gap-2 rounded-lg bg-indigo-600 px-4 py-2.5 text-sm font-bold text-white shadow-md shadow-indigo-200 transition hover:bg-indigo-700">
                                        Get started <ArrowRight className="h-4 w-4" />
                                    </Link>
                                </>
                            )}
                        </div>
                    </div>
                </header>

                <main>
                    <section className="relative isolate overflow-hidden bg-[#f7f8ff]">
                        <div className="absolute -right-40 -top-48 -z-10 h-[560px] w-[560px] rounded-full bg-indigo-200/40 blur-3xl" />
                        <div className="absolute -bottom-56 -left-40 -z-10 h-[500px] w-[500px] rounded-full bg-cyan-100/70 blur-3xl" />
                        <div className="mx-auto grid max-w-7xl items-center gap-14 px-5 py-20 sm:px-8 sm:py-28 lg:grid-cols-[1.02fr_.98fr] lg:gap-10">
                            <div className="max-w-2xl">
                                <div className="mb-7 inline-flex items-center gap-2 rounded-full border border-indigo-100 bg-white/80 px-3.5 py-2 text-xs font-bold uppercase tracking-[.13em] text-indigo-700 shadow-sm">
                                    <Zap className="h-3.5 w-3.5" /> Commerce, made simpler
                                </div>
                                <h1 className="text-4xl font-black leading-[1.08] tracking-tight text-slate-950 sm:text-5xl lg:text-[64px]">
                                    Every store deserves a <span className="text-indigo-600">powerful</span> place to grow.
                                </h1>
                                <p className="mt-7 max-w-xl text-base leading-8 text-slate-600 sm:text-lg">
                                    Build, launch, and manage your online stores from one multi-tenant commerce platform. Keep every storefront independent while managing your business in one place.
                                </p>
                                <div className="mt-9 flex flex-col gap-3 sm:flex-row">
                                    <Link
                                        href={primaryHref}
                                        className="inline-flex items-center justify-center gap-3 rounded-xl bg-indigo-600 px-7 py-4 text-sm font-extrabold text-white shadow-xl shadow-indigo-200 transition hover:-translate-y-0.5 hover:bg-indigo-700">
                                        {auth.user ? 'Open your dashboard' : 'Create your store'} <ArrowRight className="h-4 w-4" />
                                    </Link>
                                    <a
                                        href="#how-it-works"
                                        className="inline-flex items-center justify-center gap-2 rounded-xl border border-slate-200 bg-white px-7 py-4 text-sm font-extrabold text-slate-700 transition hover:border-indigo-200 hover:text-indigo-700">
                                        See how it works <ChevronRight className="h-4 w-4" />
                                    </a>
                                </div>
                                <div className="mt-9 flex flex-wrap items-center gap-x-6 gap-y-3 text-sm font-medium text-slate-500">
                                    <span className="inline-flex items-center gap-2">
                                        <Check className="h-4 w-4 text-emerald-500" /> Independent storefronts
                                    </span>
                                    <span className="inline-flex items-center gap-2">
                                        <Check className="h-4 w-4 text-emerald-500" /> Centralized management
                                    </span>
                                </div>
                            </div>
                            <div className="relative mx-auto w-full max-w-[590px]" id="platform">
                                <div className="absolute -inset-5 rounded-[2.5rem] bg-gradient-to-br from-indigo-200/70 to-cyan-100/60 blur-2xl" />
                                <div className="relative rounded-[1.8rem] border border-white bg-white p-3 shadow-[0_30px_90px_-30px_rgba(45,55,110,.35)] sm:p-5">
                                    <div className="flex items-center justify-between border-b border-slate-100 px-2 pb-4">
                                        <div className="flex items-center gap-2">
                                            <span className="h-2.5 w-2.5 rounded-full bg-rose-400" />
                                            <span className="h-2.5 w-2.5 rounded-full bg-amber-400" />
                                            <span className="h-2.5 w-2.5 rounded-full bg-emerald-400" />
                                        </div>
                                        <span className="text-xs font-bold text-slate-400">DASHBOARD PREVIEW</span>
                                        <span className="h-2 w-2 rounded-full bg-emerald-400" />
                                    </div>
                                    <div className="grid grid-cols-[116px_1fr] gap-4 pt-4 sm:grid-cols-[145px_1fr] sm:gap-5">
                                        <aside className="space-y-2 rounded-xl bg-slate-950 p-3 text-[10px] font-semibold text-slate-400 sm:p-4 sm:text-xs">
                                            <div className="mb-5 flex items-center gap-2 text-white">
                                                <span className="flex h-6 w-6 items-center justify-center rounded-md bg-indigo-500">
                                                    <Store className="h-3.5 w-3.5" />
                                                </span>{' '}
                                                Multi-tenant Commerce
                                            </div>
                                            {['Overview', 'My stores', 'Products', 'Orders', 'Customers', 'Team'].map((item, index) => (
                                                <div key={item} className={`rounded-lg px-2 py-2 ${index === 0 ? 'bg-indigo-500/20 text-indigo-200' : ''}`}>
                                                    {item}
                                                </div>
                                            ))}
                                        </aside>
                                        <div className="min-w-0">
                                            <div className="flex items-center justify-between">
                                                <div>
                                                    <p className="text-[10px] font-semibold text-slate-400 sm:text-xs">MONDAY, DECEMBER 2</p>
                                                    <h2 className="mt-1 text-lg font-extrabold text-slate-900 sm:text-2xl">Your stores</h2>
                                                </div>
                                                <div className="rounded-lg bg-indigo-50 px-2.5 py-2 text-[10px] font-bold text-indigo-700 sm:text-xs">+ New store</div>
                                            </div>
                                            <div className="mt-4 grid grid-cols-2 gap-2.5 sm:gap-3">
                                                {[
                                                    {
                                                        label: 'Total stores',
                                                        value: '03',
                                                        icon: Store,
                                                    },
                                                    {
                                                        label: 'Total orders',
                                                        value: '248',
                                                        icon: ShoppingBag,
                                                    },
                                                ].map((stat) => (
                                                    <div key={stat.label} className="rounded-xl border border-slate-100 p-3 sm:p-4">
                                                        <stat.icon className="h-4 w-4 text-indigo-500" />
                                                        <p className="mt-3 text-[10px] font-semibold text-slate-400 sm:text-xs">{stat.label}</p>
                                                        <p className="mt-1 text-xl font-black text-slate-900 sm:text-2xl">{stat.value}</p>
                                                    </div>
                                                ))}
                                            </div>
                                            <div className="mt-3 rounded-xl border border-slate-100 p-3 sm:p-4">
                                                <div className="mb-3 flex items-center justify-between">
                                                    <p className="text-xs font-extrabold text-slate-800 sm:text-sm">Your storefronts</p>
                                                    <span className="text-[10px] font-bold text-indigo-600 sm:text-xs">View all</span>
                                                </div>
                                                {['Store One', 'Store Two', 'Store Three'].map((name, index) => (
                                                    <div key={name} className="flex items-center gap-2.5 border-t border-slate-50 py-2.5 sm:gap-3 sm:py-3">
                                                        <span
                                                            className={`flex h-8 w-8 items-center justify-center rounded-lg text-xs font-black ${index === 0 ? 'bg-violet-100 text-violet-700' : index === 1 ? 'bg-amber-100 text-amber-700' : 'bg-emerald-100 text-emerald-700'}`}>
                                                            {name.slice(0, 1)}
                                                        </span>
                                                        <div className="min-w-0 flex-1">
                                                            <p className="truncate text-[11px] font-bold text-slate-800 sm:text-xs">{name}</p>
                                                            <p className="text-[9px] text-slate-400 sm:text-[10px]">
                                                                {name.toLowerCase().replaceAll(' ', '-')}
                                                                .storebase.com
                                                            </p>
                                                        </div>
                                                        <span className="rounded-full bg-emerald-50 px-2 py-1 text-[9px] font-bold text-emerald-600 sm:text-[10px]">Active</span>
                                                    </div>
                                                ))}
                                            </div>
                                            <div className="mt-3 flex items-center gap-2 rounded-xl bg-indigo-50/80 p-3 text-[10px] font-semibold text-indigo-700 sm:text-xs">
                                                <Globe2 className="h-4 w-4 shrink-0" /> Each store has its own storefront and customer space.
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div className="absolute -bottom-6 -left-5 hidden items-center gap-3 rounded-2xl border border-slate-100 bg-white p-4 shadow-xl sm:flex">
                                    <span className="flex h-10 w-10 items-center justify-center rounded-xl bg-emerald-50 text-emerald-600">
                                        <LockKeyhole className="h-5 w-5" />
                                    </span>
                                    <div>
                                        <p className="text-xs font-extrabold text-slate-900">Isolated store data</p>
                                        <p className="mt-0.5 text-[10px] text-slate-500">Built for multi-tenancy</p>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </section>

                    <section id="features" className="mx-auto max-w-7xl px-5 py-20 sm:px-8 sm:py-24">
                        <div className="mx-auto max-w-2xl text-center">
                            <p className="text-xs font-extrabold uppercase tracking-[.2em] text-indigo-600">One platform, more possibilities</p>
                            <h2 className="mt-4 text-3xl font-black tracking-tight text-slate-950 sm:text-4xl">Everything you need to run your stores</h2>
                            <p className="mt-4 leading-7 text-slate-500">Powerful tools for merchants, with the flexibility to operate each store independently.</p>
                        </div>
                        <div className="mt-12 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                            {features.map(({ icon: Icon, title, description }) => (
                                <article key={title} className="group rounded-2xl border border-slate-100 bg-white p-7 transition hover:-translate-y-1 hover:border-indigo-100 hover:shadow-xl hover:shadow-indigo-100/50">
                                    <span className="flex h-12 w-12 items-center justify-center rounded-xl bg-indigo-50 text-indigo-600 transition group-hover:bg-indigo-600 group-hover:text-white">
                                        <Icon className="h-5 w-5" />
                                    </span>
                                    <h3 className="mt-5 text-lg font-extrabold text-slate-900">{title}</h3>
                                    <p className="mt-2 text-sm leading-7 text-slate-500">{description}</p>
                                </article>
                            ))}
                        </div>
                    </section>

                    <section id="how-it-works" className="bg-slate-950 py-20 text-white sm:py-24">
                        <div className="mx-auto max-w-7xl px-5 sm:px-8">
                            <div className="max-w-2xl">
                                <p className="text-xs font-extrabold uppercase tracking-[.2em] text-indigo-300">Get started</p>
                                <h2 className="mt-4 text-3xl font-black tracking-tight sm:text-4xl">From first idea to live storefront</h2>
                                <p className="mt-4 leading-7 text-slate-400">A straightforward path to launching your commerce business.</p>
                            </div>
                            <div className="mt-12 grid gap-8 md:grid-cols-3">
                                {steps.map((step, index) => (
                                    <div key={step.number} className="relative border-t border-slate-700 pt-6">
                                        <span className="text-sm font-black tracking-widest text-indigo-300">{step.number}</span>
                                        <h3 className="mt-5 text-xl font-extrabold">{step.title}</h3>
                                        <p className="mt-3 max-w-sm text-sm leading-7 text-slate-400">{step.description}</p>
                                        {index < 2 && <ArrowRight className="absolute right-0 top-6 hidden h-5 w-5 text-slate-600 md:block" />}
                                    </div>
                                ))}
                            </div>
                        </div>
                    </section>

                    <section className="mx-auto max-w-7xl px-5 py-20 sm:px-8 sm:py-24">
                        <div className="flex flex-col items-start justify-between gap-8 rounded-3xl bg-indigo-600 px-7 py-10 text-white shadow-2xl shadow-indigo-200 sm:px-12 sm:py-14 lg:flex-row lg:items-center">
                            <div className="max-w-2xl">
                                <p className="text-xs font-extrabold uppercase tracking-[.2em] text-indigo-200">Ready when you are</p>
                                <h2 className="mt-4 text-3xl font-black tracking-tight sm:text-4xl">Bring your stores together. Grow without limits.</h2>
                                <p className="mt-4 leading-7 text-indigo-100">Start building your online commerce business with one connected platform.</p>
                            </div>
                            <Link
                                href={primaryHref}
                                className="inline-flex shrink-0 items-center gap-3 rounded-xl bg-white px-6 py-4 text-sm font-extrabold text-indigo-700 transition hover:-translate-y-0.5 hover:bg-indigo-50">
                                {auth.user ? 'Go to dashboard' : 'Create your account'} <ArrowRight className="h-4 w-4" />
                            </Link>
                        </div>
                    </section>
                </main>

                <footer className="border-t border-slate-100 bg-white">
                    <div className="mx-auto flex max-w-7xl flex-col gap-4 px-5 py-8 text-sm text-slate-500 sm:px-8 md:flex-row md:items-center md:justify-between">
                        <Link href="/" className="flex items-center gap-2 font-extrabold text-slate-900">
                            <span className="flex h-7 w-7 items-center justify-center rounded-lg bg-indigo-600 text-white">
                                <Store className="h-4 w-4" />
                            </span>
                            Multi-tenant Commerce
                        </Link>
                        <p>One platform for all your stores.</p>
                        <div className="flex gap-5 font-semibold">
                            <Link href="/platform/login" className="transition hover:text-indigo-600">
                                Sign in
                            </Link>
                            <Link href="/register" className="transition hover:text-indigo-600">
                                Create account
                            </Link>
                        </div>
                    </div>
                </footer>
            </div>
        </>
    );
}
