import { Link, usePage } from '@inertiajs/react';
import { ClipboardList, LayoutDashboard, UserRound } from 'lucide-react';
import StorefrontShell from '@/layouts/storefront/storefront-shell';
import type { ReactNode } from 'react';

type Props = { children: ReactNode; title: string; storeName: string };

const navigation = [
    { label: 'Overview', href: '/account', icon: LayoutDashboard, exact: true },
    {
        label: 'My orders',
        href: '/account/orders',
        icon: ClipboardList,
        exact: false,
    },
    {
        label: 'My profile',
        href: '/account/profile',
        icon: UserRound,
        exact: false,
    },
];

export default function CustomerAccountLayout({ children, title, storeName }: Props) {
    const page = usePage();
    const currentPath = page.url.split('?')[0];

    return (
        <StorefrontShell storeName={storeName} title={title}>
            <div className="mx-auto grid max-w-[1280px] gap-8 px-4 py-8 sm:px-6 lg:grid-cols-[240px_minmax(0,1fr)] lg:py-10">
                <aside>
                    <div className="mb-5">
                        <p className="text-xs font-semibold uppercase tracking-[0.18em] text-slate-500">Customer account</p>
                        <h1 className="mt-1 text-xl font-semibold">My account</h1>
                    </div>
                    <nav aria-label="Customer account navigation" className="flex gap-2 overflow-x-auto pb-2 lg:flex-col lg:overflow-visible">
                        {navigation.map((item) => {
                            const active = item.exact ? currentPath === item.href : currentPath.startsWith(item.href);
                            const Icon = item.icon;
                            return (
                                <Link
                                    key={item.href}
                                    href={item.href}
                                    aria-current={active ? 'page' : undefined}
                                    className={
                                        'inline-flex shrink-0 items-center gap-3 rounded-sm px-3 py-2.5 text-sm font-medium transition ' +
                                        (active ? 'bg-[#222] text-white' : 'text-slate-600 hover:bg-white hover:text-slate-950')
                                    }>
                                    <Icon className="h-4 w-4" />
                                    {item.label}
                                </Link>
                            );
                        })}
                    </nav>
                </aside>
                <main className="min-w-0">
                    <div className="mb-6">
                        <p className="text-sm text-slate-500">{storeName} / Customer account</p>
                        <h2 className="mt-1 text-2xl font-extrabold tracking-tight">{title}</h2>
                    </div>
                    {children}
                </main>
            </div>
        </StorefrontShell>
    );
}
