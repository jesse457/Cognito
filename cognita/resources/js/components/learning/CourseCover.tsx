import { cn } from '@/lib/utils';

interface CourseCoverProps {
    title: string;
    description?: string | null;
    className?: string;
}

const COVERS = [
    {
        match: /machine learning|artificial intelligence|neural|\bai\b/i,
        src: '/images/courses/machine-learning.jpg',
    },
    {
        match: /computer science|cs50|computing|algorithm|programming/i,
        src: '/images/courses/computer-science.jpg',
    },
    {
        match: /python|data analysis|data science|statistic/i,
        src: '/images/courses/python.jpg',
    },
    {
        match: /thermodynamic|entropy|heat|turbine|power plant/i,
        src: '/images/courses/thermodynamics.jpg',
    },
    {
        match: /mechanic|momentum|force|motion|gear|newton/i,
        src: '/images/courses/mechanics.jpg',
    },
    {
        match: /physics|quantum|particle|electricity|magnet|laboratory/i,
        src: '/images/courses/physics.jpg',
    },
    {
        match: /math|algebra|calculus|vector|equation|geometry/i,
        src: '/images/courses/mathematics.jpg',
    },
    {
        match: /study|skills|revision|exam|learning|writing|notes/i,
        src: '/images/courses/study.jpg',
    },
    {
        match: /data|analytic|visuali[sz]|chart|graph|dashboard/i,
        src: '/images/courses/data.jpg',
    },
];

function coverFor(text: string | null | undefined): string | undefined {
    if (!text) {
        return undefined;
    }

    return COVERS.find((cover) => cover.match.test(text))?.src;
}

/**
 * Shows a cover photo for a course card.
 *
 * The photo is chosen by matching keywords in the course title and then
 * the course description. A default photo is used when no keyword matches.
 *
 * @param props - Course title, description, and image classes.
 * @param props.title - The course title, searched for keywords first.
 * @param props.description - The course description, searched for keywords when the title has no match.
 * @param props.className - Optional extra classes for the image.
 * @returns The cover photo image element.
 */
export default function CourseCover({ title, description, className }: CourseCoverProps) {
    const src =
        coverFor(title) ?? coverFor(description) ?? '/images/courses/default.jpg';

    return (
        <img
            src={src}
            alt=""
            loading="lazy"
            decoding="async"
            className={cn('h-full w-full object-cover', className)}
        />
    );
}
