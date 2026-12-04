import { Link } from '@inertiajs/react';
import { ShoppingBag } from 'lucide-react';

type Props = { count: number };

export default function StorefrontCartLink({ count }: Props) {
    return (
        <Link href="/cart" aria-label={'Shopping cart, ' + count + ' items'} className="relative flex h-10 w-10 items-center justify-center text-[#333]">
            <ShoppingBag className="h-6 w-6" />
            {count > 0 ? <span className="absolute -right-0.5 -top-0.5 flex h-5 min-w-5 items-center justify-center rounded-full bg-[#fcb800] px-1 text-[10px] font-bold text-[#222]">{count}</span> : null}
        </Link>
    );
}
