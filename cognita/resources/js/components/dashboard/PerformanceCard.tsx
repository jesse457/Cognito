import { cn } from '@/lib/utils';

interface PerformanceCardProps {
    title: string;
    subtitle: string;
    percent: number;
    caption: string;
    className?: string;
}

/**
 * A card with a semicircular gauge for one percentage.
 *
 * The card shows a title, a subtitle, the percentage in a semicircular
 * gauge, and a caption under the percentage.
 *
 * @param props - Card text and the percentage to show.
 * @param props.title - The card heading.
 * @param props.subtitle - The text shown under the heading. It also names the percentage for assistive technology.
 * @param props.percent - The percentage to show, from 0 to 100. Values outside this range are clamped.
 * @param props.caption - The short caption shown under the percentage.
 * @param props.className - Optional extra classes for the card.
 * @returns The performance card element.
 */
export default function PerformanceCard({ title, subtitle, percent, caption, className }: PerformanceCardProps) {
    const clamped = Math.min(100, Math.max(0, Math.round(percent)));

    return (
        <section className={cn('card flex flex-col p-5', className)} aria-label={title}>
            <div>
                <h2 className="text-[15px] font-semibold tracking-[-0.01em] text-ink">{title}</h2>
                <p className="meta mt-0.5">{subtitle}</p>
            </div>

            <div className="relative mx-auto mt-5 w-full max-w-[230px]">
                <svg viewBox="0 0 200 112" className="w-full" role="img" aria-label={`${clamped}% ${subtitle}`}>
                    <path
                        d="M 22 100 A 78 78 0 0 1 178 100"
                        fill="none"
                        strokeWidth="20"
                        strokeLinecap="round"
                        className="stroke-line"
                    />
                    <path
                        d="M 22 100 A 78 78 0 0 1 178 100"
                        fill="none"
                        strokeWidth="20"
                        strokeLinecap="round"
                        pathLength={100}
                        strokeDasharray="100"
                        strokeDashoffset={100 - clamped}
                        className="stroke-brand transition-[stroke-dashoffset] duration-700 ease-out"
                    />
                </svg>

                <div className="absolute inset-x-0 bottom-0 text-center">
                    <p className="text-[30px] leading-none font-semibold tracking-[-0.04em] text-ink tabular">
                        {clamped}%
                    </p>
                    <p className="mt-1.5 text-[9.5px] font-semibold tracking-[0.14em] text-ink-soft uppercase">
                        {caption}
                    </p>
                </div>
            </div>
        </section>
    );
}
