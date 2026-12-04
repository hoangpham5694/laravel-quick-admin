import { usePage } from '@inertiajs/react';

export default function Home() {
    const { hostFixture } = usePage<{ hostFixture: string }>().props;

    return <h1 className="text-xl font-semibold">{hostFixture}</h1>;
}
