import { Head } from '@inertiajs/react';
import { Clock } from 'lucide-react';
import AppLogoIcon from '@/components/app-logo-icon';

type Props = {
    title: string;
    slug: string;
    /** The last day the page was up. */
    ended_on: string | null;
};

/**
 * A free event's page past its days after the event: what guests see
 * instead (the hosts still see the page itself).
 */
export default function Expired({ title, slug, ended_on }: Props) {
    return (
        <>
            <Head title={title} />

            <div className="flex min-h-screen items-center justify-center bg-[#fbf8f3] px-4 py-16 font-sans text-[#2a211b] antialiased">
                <div className="w-full max-w-md text-center">
                    <span className="mx-auto mb-6 flex size-14 items-center justify-center rounded-full bg-amber-100 text-amber-700">
                        <Clock className="size-6" />
                    </span>
                    <h1 className="font-display text-3xl font-semibold text-balance">
                        {title}
                    </h1>
                    <p className="mt-4 text-[#6b5d52]">
                        {ended_on
                            ? `Esta página ficou no ar até ${ended_on}.`
                            : 'Esta página não está mais no ar.'}{' '}
                        Obrigado a todos que celebraram com a gente!
                    </p>

                    <div className="mt-12 rounded-3xl border border-black/5 bg-white p-6">
                        <p className="font-semibold">
                            Vai fazer uma festa também?
                        </p>
                        <p className="mt-1 text-sm text-[#6b5d52]">
                            Convite, confirmação de presença, lista de presentes
                            e fotos em um só link.
                        </p>
                        <a
                            href={`/?ref=${encodeURIComponent(slug)}`}
                            className="mt-5 inline-flex items-center gap-2 rounded-full bg-[#2a211b] px-5 py-3 text-sm font-semibold text-white hover:bg-[#3a2e25]"
                        >
                            <AppLogoIcon className="h-4 w-auto text-[#F4F1EC]" />
                            Crie a página do seu evento
                        </a>
                    </div>
                </div>
            </div>
        </>
    );
}
